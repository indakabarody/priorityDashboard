<?php

/**
 * @file plugins/generic/priorityDashboard/classes/dao/PriorityStageLogDAO.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityStageLogDAO
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database operations for PriorityStageLog objects.
 */

import('lib.pkp.classes.db.DAO');
import('plugins.generic.priorityDashboard.classes.domain.PriorityStageLog');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityStageLogDAO extends DAO {
	/**
	 * Instantiate a new PriorityStageLog DataObject.
	 * @return PriorityStageLog
	 */
	public function newDataObject() {
		return new PriorityStageLog();
	}

	/**
	 * Retrieve all stage logs for a submission ordered chronologically.
	 * @param int $submissionId
	 * @return PriorityStageLog[]
	 */
	public function getBySubmissionId($submissionId) {
		$rows = Capsule::table('priority_stage_log')
			->where('submission_id', (int) $submissionId)
			->orderBy('stage_log_id', 'asc')
			->get();

		$logs = [];
		foreach ($rows as $row) {
			$logs[] = $this->_fromRow((array) $row);
		}
		return $logs;
	}

	/**
	 * Retrieve active (uncompleted) stage logs for a set of submission IDs.
	 * @param int[] $submissionIds
	 * @return PriorityStageLog[]
	 */
	public function getActiveBySubmissionIds($submissionIds) {
		if (empty($submissionIds)) {
			return [];
		}
		$rows = Capsule::table('priority_stage_log')
			->whereIn('submission_id', array_map('intval', $submissionIds))
			->whereNull('completed_at')
			->orderBy('stage_log_id', 'desc')
			->get();

		$logs = [];
		foreach ($rows as $row) {
			$logs[] = $this->_fromRow((array) $row);
		}
		return $logs;
	}

	/**
	 * Retrieve a specific stage log entry by submission, stage key, round, and sub-round.
	 * @param int $submissionId
	 * @param string $stageKey
	 * @param int $round
	 * @param int $subRound
	 * @return PriorityStageLog|null
	 */
	public function getByStageAndRound($submissionId, $stageKey, $round = 0, $subRound = 0) {
		$row = Capsule::table('priority_stage_log')
			->where('submission_id', (int) $submissionId)
			->where('stage_key', (string) $stageKey)
			->where('round', (int) $round)
			->where('sub_round', (int) $subRound)
			->first();

		return $row ? $this->_fromRow((array) $row) : null;
	}

	/**
	 * Insert or update a stage log entry.
	 * @param PriorityStageLog $stageLog
	 * @return PriorityStageLog
	 */
	public function saveObject($stageLog) {
		$existing = $this->getByStageAndRound(
			$stageLog->getSubmissionId(),
			$stageLog->getStageKey(),
			$stageLog->getRound(),
			$stageLog->getSubRound()
		);

		$payload = [
			'started_at' => $stageLog->getStartedAt(),
			'due_at' => $stageLog->getDueAt(),
			'completed_at' => $stageLog->getCompletedAt(),
			'paused_since' => $stageLog->getPausedSince(),
			'paused_days' => $stageLog->getPausedDays(),
			'net_days' => $stageLog->getNetDays(),
			'target_days' => $stageLog->getTargetDays(),
			'day_type' => $stageLog->getDayType(),
			'sla_status' => $stageLog->getSlaStatus(),
			'is_manual_transition' => $stageLog->getIsManualTransition() ? 1 : 0,
		];

		if ($existing) {
			Capsule::table('priority_stage_log')
				->where('stage_log_id', (int) $existing->getId())
				->update($payload);
			$stageLog->setId((int) $existing->getId());
		} else {
			$payload['submission_id'] = $stageLog->getSubmissionId();
			$payload['stage_key'] = $stageLog->getStageKey();
			$payload['round'] = $stageLog->getRound();
			$payload['sub_round'] = $stageLog->getSubRound();
			$id = Capsule::table('priority_stage_log')->insertGetId($payload, 'stage_log_id');
			$stageLog->setId((int) $id);
		}

		return $stageLog;
	}

	/**
	 * Delete obsolete stage log entries not present in the current active sync set.
	 * @param int $submissionId
	 * @param int[] $keepIds
	 * @return void
	 */
	public function pruneExceptIds($submissionId, $keepIds) {
		$query = Capsule::table('priority_stage_log')
			->where('submission_id', (int) $submissionId);
		if (!empty($keepIds)) {
			$query->whereNotIn('stage_log_id', array_map('intval', $keepIds));
		}
		$query->delete();
	}

	/**
	 * Map database row to PriorityStageLog object.
	 * @param array $row
	 * @return PriorityStageLog
	 */
	public function _fromRow($row) {
		$log = $this->newDataObject();
		$log->setId((int) $row['stage_log_id']);
		$log->setSubmissionId((int) $row['submission_id']);
		$log->setStageKey($row['stage_key']);
		$log->setRound((int) $row['round']);
		$log->setSubRound((int) $row['sub_round']);
		$log->setStartedAt($row['started_at'] ? $this->datetimeFromDB($row['started_at']) : null);
		$log->setDueAt($row['due_at'] ? $this->datetimeFromDB($row['due_at']) : null);
		$log->setCompletedAt($row['completed_at'] ? $this->datetimeFromDB($row['completed_at']) : null);
		$log->setPausedSince($row['paused_since'] ? $this->datetimeFromDB($row['paused_since']) : null);
		$log->setPausedDays((int) $row['paused_days']);
		$log->setNetDays((int) $row['net_days']);
		$log->setTargetDays((int) $row['target_days']);
		$log->setDayType($row['day_type']);
		$log->setSlaStatus($row['sla_status']);
		$log->setIsManualTransition((bool) $row['is_manual_transition']);
		return $log;
	}
}
