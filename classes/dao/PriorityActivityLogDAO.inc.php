<?php
/**
 * @file classes/dao/PriorityActivityLogDAO.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityActivityLogDAO
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database operations for curated, privacy-safe PriorityActivityLog entries.
 */

import('lib.pkp.classes.db.DAO');
import('plugins.generic.priorityDashboard.classes.domain.PriorityActivityLog');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityActivityLogDAO extends DAO
{
    /**
     * Instantiate a new PriorityActivityLog DataObject.
     * @return PriorityActivityLog
     */
    public function newDataObject()
    {
        return new PriorityActivityLog();
    }

    /**
     * Retrieve curated activity logs for a submission ordered newest-first.
     * @param int $submissionId
     * @return PriorityActivityLog[]
     */
    public function getBySubmissionId($submissionId)
    {
        $rows = Capsule::table('priority_activity_log')->where('submission_id', (int) $submissionId)->orderBy('occurred_at', 'desc')->orderBy('activity_log_id', 'desc')->get();

        $logs = [];
        foreach ($rows as $row) {
            $logs[] = $this->_fromRow((array) $row);
        }
        return $logs;
    }

    /**
     * Record an activity log entry idempotently using sourceKey deduplication.
     * @param int $submissionId
     * @param string $eventType
     * @param string $sourceKey
     * @param string $messageKey
     * @param array $messageParams
     * @param string $occurredAt
     * @param int|null $actorUserId
     * @return int Activity log ID
     */
    public function recordEvent($submissionId, $eventType, $sourceKey, $messageKey, $messageParams = [], $occurredAt = null, $actorUserId = null)
    {
        $existing = Capsule::table('priority_activity_log')->where('submission_id', (int) $submissionId)->where('source_key', (string) $sourceKey)->first();

        $encodedParams = json_encode(is_array($messageParams) ? $messageParams : []);
        $timestamp = $occurredAt ? date('Y-m-d H:i:s', strtotime($occurredAt)) : date('Y-m-d H:i:s');

        if ($existing) {
            Capsule::table('priority_activity_log')
                ->where('activity_log_id', (int) $existing->activity_log_id)
                ->update([
                    'event_type' => (string) $eventType,
                    'message_key' => (string) $messageKey,
                    'message_params' => $encodedParams,
                    'occurred_at' => $timestamp,
                ]);
            return (int) $existing->activity_log_id;
        }

        $id = Capsule::table('priority_activity_log')->insertGetId(
            [
                'submission_id' => (int) $submissionId,
                'event_type' => (string) $eventType,
                'source_key' => (string) $sourceKey,
                'message_key' => (string) $messageKey,
                'message_params' => $encodedParams,
                'actor_user_id' => $actorUserId !== null ? (int) $actorUserId : null,
                'occurred_at' => $timestamp,
            ],
            'activity_log_id',
        );

        return (int) $id;
    }

    /**
     * Map database row to PriorityActivityLog object.
     * @param array $row
     * @return PriorityActivityLog
     */
    public function _fromRow($row)
    {
        $log = $this->newDataObject();
        $log->setId((int) $row['activity_log_id']);
        $log->setSubmissionId((int) $row['submission_id']);
        $log->setEventType($row['event_type']);
        $log->setSourceKey($row['source_key']);
        $log->setMessageKey($row['message_key']);
        $decoded = !empty($row['message_params']) ? json_decode($row['message_params'], true) : [];
        $log->setMessageParams(is_array($decoded) ? $decoded : []);
        $log->setActorUserId($row['actor_user_id'] !== null ? (int) $row['actor_user_id'] : null);
        $log->setOccurredAt($this->datetimeFromDB($row['occurred_at']));
        return $log;
    }
}
