<?php
/**
 * @file classes/dao/PrioritySlaConfigDAO.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PrioritySlaConfigDAO
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database operations for per-journal SLA configuration parameters.
 */

import('lib.pkp.classes.db.DAO');
import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

use Illuminate\Database\Capsule\Manager as Capsule;

class PrioritySlaConfigDAO extends DAO
{
    /**
     * Return default SLA configurations.
     * @return array
     */
    public function getDefaultConfigMap()
    {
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
    public function getConfigByContextId($contextId)
    {
        $defaults = $this->getDefaultConfigMap();
        $rows = Capsule::table('priority_sla_config')->where('context_id', (int) $contextId)->get();

        foreach ($rows as $row) {
            $key = $row->stage_key;
            $defaults[$key] = [
                'slaConfigId' => (int) $row->sla_config_id,
                'stageKey' => $key,
                'minDays' => (int) $row->min_days,
                'targetDays' => (int) $row->target_days,
                'dayType' => $row->day_type === PriorityConstants::DAY_TYPE_CALENDAR ? PriorityConstants::DAY_TYPE_CALENDAR : PriorityConstants::DAY_TYPE_WORKING,
                'hasSla' => (bool) $row->has_sla,
            ];
        }

        return $defaults;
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
    public function upsertStageConfig($contextId, $stageKey, $minDays, $targetDays, $dayType, $hasSla = true)
    {
        $existing = Capsule::table('priority_sla_config')->where('context_id', (int) $contextId)->where('stage_key', (string) $stageKey)->first();

        $payload = [
            'min_days' => max(0, (int) $minDays),
            'target_days' => max(0, (int) $targetDays),
            'day_type' => $dayType === PriorityConstants::DAY_TYPE_CALENDAR ? PriorityConstants::DAY_TYPE_CALENDAR : PriorityConstants::DAY_TYPE_WORKING,
            'has_sla' => $hasSla ? 1 : 0,
        ];

        if ($existing) {
            Capsule::table('priority_sla_config')->where('sla_config_id', (int) $existing->sla_config_id)->update($payload);
        } else {
            $payload['context_id'] = (int) $contextId;
            $payload['stage_key'] = (string) $stageKey;
            Capsule::table('priority_sla_config')->insert($payload);
        }
    }
}
