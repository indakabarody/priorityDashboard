<?php

/**
 * @file plugins/generic/priorityDashboard/classes/dao/PrioritySlaConfigDAO.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PrioritySlaConfigDAO
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database operations for per-journal SLA configuration parameters and plugin settings.
 */

import('lib.pkp.classes.db.DAO');
import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

use Illuminate\Database\Capsule\Manager as Capsule;

class PrioritySlaConfigDAO extends DAO {
	/**
	 * Return default SLA configurations.
	 * @return array
	 */
	public function getDefaultConfigMap() {
		return [
			PriorityConstants::SLA_KEY_INITIAL_SCREENING => [
				'stageKey' => PriorityConstants::SLA_KEY_INITIAL_SCREENING,
				'minDays' => PriorityConstants::DEFAULT_INITIAL_MIN_DAYS,
				'targetDays' => PriorityConstants::DEFAULT_INITIAL_TARGET_DAYS,
				'dayType' => PriorityConstants::DAY_TYPE_WORKING,
				'hasSla' => true,
			],
			PriorityConstants::SLA_KEY_REVIEW_ROUND_1 => [
				'stageKey' => PriorityConstants::SLA_KEY_REVIEW_ROUND_1,
				'minDays' => PriorityConstants::DEFAULT_REVIEW_R1_DAYS,
				'targetDays' => PriorityConstants::DEFAULT_REVIEW_R1_DAYS,
				'dayType' => PriorityConstants::DAY_TYPE_WORKING,
				'hasSla' => true,
			],
			PriorityConstants::SLA_KEY_REVIEW_ROUND_NEXT => [
				'stageKey' => PriorityConstants::SLA_KEY_REVIEW_ROUND_NEXT,
				'minDays' => PriorityConstants::DEFAULT_REVIEW_NEXT_DAYS,
				'targetDays' => PriorityConstants::DEFAULT_REVIEW_NEXT_DAYS,
				'dayType' => PriorityConstants::DAY_TYPE_WORKING,
				'hasSla' => true,
			],
			PriorityConstants::SLA_KEY_COPYEDITING => [
				'stageKey' => PriorityConstants::SLA_KEY_COPYEDITING,
				'minDays' => 0,
				'targetDays' => 0,
				'dayType' => PriorityConstants::DAY_TYPE_WORKING,
				'hasSla' => false,
			],
			PriorityConstants::SLA_KEY_PRODUCTION => [
				'stageKey' => PriorityConstants::SLA_KEY_PRODUCTION,
				'minDays' => 0,
				'targetDays' => 0,
				'dayType' => PriorityConstants::DAY_TYPE_WORKING,
				'hasSla' => false,
			],
		];
	}

	/**
	 * Retrieve merged SLA configuration map for a context (journal).
	 * @param int $contextId
	 * @return array
	 */
	public function getConfigByContextId($contextId) {
		$defaults = $this->getDefaultConfigMap();
		$rows = Capsule::table('priority_sla_config')
			->where('context_id', (int) $contextId)
			->get();

		foreach ($rows as $row) {
			$key = $row->stage_key;
			$defaults[$key] = [
				'slaConfigId' => (int) $row->sla_config_id,
				'stageKey' => $key,
				'minDays' => (int) $row->min_days,
				'targetDays' => (int) $row->target_days,
				'dayType' => $row->day_type === PriorityConstants::DAY_TYPE_CALENDAR
					? PriorityConstants::DAY_TYPE_CALENDAR
					: PriorityConstants::DAY_TYPE_WORKING,
				'hasSla' => (bool) $row->has_sla,
			];
		}

		return $defaults;
	}

	/**
	 * Retrieve configured active working days (ISO-8601: 1=Mon .. 7=Sun) for a journal.
	 * Defaults to Monday-Friday ([1, 2, 3, 4, 5]).
	 * @param int $contextId
	 * @return int[]
	 */
	public function getWorkingDaysByContextId($contextId) {
		if (!Capsule::schema()->hasTable('plugin_settings')) {
			return PriorityConstants::DEFAULT_WORKING_DAYS;
		}
		$row = Capsule::table('plugin_settings')
			->where('plugin_name', 'prioritydashboardplugin')
			->where('context_id', (int) $contextId)
			->where('setting_name', 'workingDays')
			->first();

		if (!$row || trim((string) $row->setting_value) === '') {
			return PriorityConstants::DEFAULT_WORKING_DAYS;
		}

		$days = [];
		foreach (explode(',', (string) $row->setting_value) as $part) {
			$d = (int) trim($part);
			if ($d >= 1 && $d <= 7 && !in_array($d, $days, true)) {
				$days[] = $d;
			}
		}
		sort($days);
		return !empty($days) ? $days : PriorityConstants::DEFAULT_WORKING_DAYS;
	}

	/**
	 * Retrieve configured approaching-deadline reminder threshold (in working days) for a journal.
	 * Defaults to PriorityConstants::DEFAULT_APPROACHING_THRESHOLD_DAYS (2).
	 * @param int $contextId
	 * @return int
	 */
	public function getApproachingThresholdByContextId($contextId) {
		if (!Capsule::schema()->hasTable('plugin_settings')) {
			return PriorityConstants::DEFAULT_APPROACHING_THRESHOLD_DAYS;
		}
		$row = Capsule::table('plugin_settings')
			->where('plugin_name', 'prioritydashboardplugin')
			->where('context_id', (int) $contextId)
			->where('setting_name', 'approachingThresholdDays')
			->first();

		if (!$row || $row->setting_value === null || trim((string) $row->setting_value) === '') {
			return PriorityConstants::DEFAULT_APPROACHING_THRESHOLD_DAYS;
		}

		return max(0, (int) $row->setting_value);
	}

	/**
	 * Save or update an SLA configuration row for a journal.
	 * @param int $contextId
	 * @param string $stageKey
	 * @param int $minDays
	 * @param int $targetDays
	 * @param string $dayType
	 * @param bool $hasSla
	 * @return void
	 */
	public function upsertStageConfig($contextId, $stageKey, $minDays, $targetDays, $dayType, $hasSla = true) {
		$existing = Capsule::table('priority_sla_config')
			->where('context_id', (int) $contextId)
			->where('stage_key', (string) $stageKey)
			->first();

		$payload = [
			'min_days' => max(0, (int) $minDays),
			'target_days' => max(0, (int) $targetDays),
			'day_type' => $dayType === PriorityConstants::DAY_TYPE_CALENDAR
				? PriorityConstants::DAY_TYPE_CALENDAR
				: PriorityConstants::DAY_TYPE_WORKING,
			'has_sla' => $hasSla ? 1 : 0,
		];

		if ($existing) {
			Capsule::table('priority_sla_config')
				->where('sla_config_id', (int) $existing->sla_config_id)
				->update($payload);
		} else {
			$payload['context_id'] = (int) $contextId;
			$payload['stage_key'] = (string) $stageKey;
			Capsule::table('priority_sla_config')->insert($payload);
		}
	}
}
