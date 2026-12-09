<?php

/**
 * @file plugins/generic/priorityDashboard/classes/dao/PriorityReminderDAO.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityReminderDAO
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database operations for SLA/Turnitin reminders and JM action acknowledgements.
 */

import('lib.pkp.classes.db.DAO');
import('plugins.generic.priorityDashboard.classes.domain.PriorityReminder');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityReminderDAO extends DAO {
	/**
	 * Instantiate a new PriorityReminder DataObject.
	 * @return PriorityReminder
	 */
	public function newDataObject() {
		return new PriorityReminder();
	}

	/**
	 * Retrieve a reminder by ID.
	 * @param int $reminderId
	 * @return PriorityReminder|null
	 */
	public function getById($reminderId) {
		$row = Capsule::table('priority_reminders')
			->where('reminder_id', (int) $reminderId)
			->first();
		return $row ? $this->_fromRow((array) $row) : null;
	}

	/**
	 * Check whether a reminder has already been sent for a given submission, type, and reference date.
	 * @param int $submissionId
	 * @param int|null $stageLogId
	 * @param string $reminderType
	 * @param string $referenceDate
	 * @param int|null $sentToUserId
	 * @return bool
	 */
	public function hasBeenSent($submissionId, $stageLogId, $reminderType, $referenceDate, $sentToUserId = null) {
		$query = Capsule::table('priority_reminders')
			->where('submission_id', (int) $submissionId)
			->where('reminder_type', (string) $reminderType)
			->where('reference_date', (string) $referenceDate);

		if ($stageLogId !== null) {
			$query->where('stage_log_id', (int) $stageLogId);
		}
		if ($sentToUserId !== null) {
			$query->where('sent_to_user_id', (int) $sentToUserId);
		}

		return $query->exists();
	}

	/**
	 * Check whether a reminder has already been sent on or after a cycle milestone date.
	 * Used for Turnitin 3-working-day cycles so missed-cron catch-up fires once per cycle without duplicates.
	 * @param int $submissionId
	 * @param int|null $stageLogId
	 * @param string $reminderType
	 * @param string $sinceDate YYYY-MM-DD
	 * @param int|null $sentToUserId
	 * @return bool
	 */
	public function hasBeenSentOnOrAfter($submissionId, $stageLogId, $reminderType, $sinceDate, $sentToUserId = null) {
		$query = Capsule::table('priority_reminders')
			->where('submission_id', (int) $submissionId)
			->where('reminder_type', (string) $reminderType)
			->where('reference_date', '>=', (string) $sinceDate);

		if ($stageLogId !== null) {
			$query->where('stage_log_id', (int) $stageLogId);
		}
		if ($sentToUserId !== null) {
			$query->where('sent_to_user_id', (int) $sentToUserId);
		}

		return $query->exists();
	}

	/**
	 * Check whether a Journal Manager has already acknowledged/logged an action on a stage reminder.
	 * Repeating overdue reminders pause once the JM marks an action on that stage.
	 * @param int $submissionId
	 * @param int|null $stageLogId
	 * @param string $reminderType
	 * @return PriorityReminder|null
	 */
	public function getAcknowledgedAction($submissionId, $stageLogId, $reminderType) {
		$query = Capsule::table('priority_reminders')
			->where('submission_id', (int) $submissionId)
			->where('reminder_type', (string) $reminderType)
			->whereNotNull('acknowledged_at');

		if ($stageLogId !== null) {
			$query->where('stage_log_id', (int) $stageLogId);
		}

		$row = $query->orderBy('acknowledged_at', 'desc')->first();
		return $row ? $this->_fromRow((array) $row) : null;
	}

	/**
	 * Insert a new reminder record.
	 * @param PriorityReminder $reminder
	 * @return int Inserted ID
	 */
	public function insertObject($reminder) {
		$id = Capsule::table('priority_reminders')->insertGetId(
			[
				'context_id' => $reminder->getContextId(),
				'submission_id' => $reminder->getSubmissionId(),
				'stage_log_id' => $reminder->getStageLogId(),
				'reminder_type' => $reminder->getReminderType(),
				'reference_date' => $reminder->getReferenceDate(),
				'sent_to_user_id' => $reminder->getSentToUserId(),
				'sent_at' => $reminder->getSentAt() ?: date('Y-m-d H:i:s'),
				'acknowledged_by' => $reminder->getAcknowledgedBy(),
				'acknowledged_at' => $reminder->getAcknowledgedAt(),
				'action_note' => $reminder->getActionNote(),
			],
			'reminder_id'
		);

		$reminder->setId((int) $id);
		return (int) $id;
	}

	/**
	 * Record a JM action note against an active stage reminder.
	 * @param int $contextId
	 * @param int $submissionId
	 * @param int|null $stageLogId
	 * @param string $reminderType
	 * @param int $userId
	 * @param string $actionNote
	 * @return PriorityReminder
	 */
	public function recordAction($contextId, $submissionId, $stageLogId, $reminderType, $userId, $actionNote) {
		$now = date('Y-m-d H:i:s');
		$query = Capsule::table('priority_reminders')
			->where('submission_id', (int) $submissionId)
			->where('reminder_type', (string) $reminderType);
		if ($stageLogId !== null) {
			$query->where('stage_log_id', (int) $stageLogId);
		}
		$latest = $query->orderBy('reminder_id', 'desc')->first();

		if ($latest) {
			Capsule::table('priority_reminders')
				->where('reminder_id', (int) $latest->reminder_id)
				->update([
					'acknowledged_by' => (int) $userId,
					'acknowledged_at' => $now,
					'action_note' => (string) $actionNote,
				]);
			return $this->getById((int) $latest->reminder_id);
		}

		$reminder = $this->newDataObject();
		$reminder->setContextId((int) $contextId);
		$reminder->setSubmissionId((int) $submissionId);
		$reminder->setStageLogId($stageLogId);
		$reminder->setReminderType($reminderType);
		$reminder->setReferenceDate(date('Y-m-d'));
		$reminder->setSentToUserId((int) $userId);
		$reminder->setSentAt($now);
		$reminder->setAcknowledgedBy((int) $userId);
		$reminder->setAcknowledgedAt($now);
		$reminder->setActionNote((string) $actionNote);
		$this->insertObject($reminder);
		return $reminder;
	}

	/**
	 * Retrieve recent reminder and action logs for a submission or context list.
	 * @param array|null $contextIds
	 * @param int|null $submissionId
	 * @param int $limit
	 * @return PriorityReminder[]
	 */
	public function getRecent($contextIds = null, $submissionId = null, $limit = 50) {
		$query = Capsule::table('priority_reminders');
		if (is_array($contextIds)) {
			if (empty($contextIds)) {
				return [];
			}
			$query->whereIn('context_id', array_map('intval', $contextIds));
		}
		if ($submissionId !== null) {
			$query->where('submission_id', (int) $submissionId);
		}
		$rows = $query->orderBy('sent_at', 'desc')
			->orderBy('reminder_id', 'desc')
			->limit((int) $limit)
			->get();

		$items = [];
		foreach ($rows as $row) {
			$items[] = $this->_fromRow((array) $row);
		}
		return $items;
	}

	/**
	 * Map database row to PriorityReminder object.
	 * @param array $row
	 * @return PriorityReminder
	 */
	public function _fromRow($row) {
		$item = $this->newDataObject();
		$item->setId((int) $row['reminder_id']);
		$item->setContextId((int) $row['context_id']);
		$item->setSubmissionId((int) $row['submission_id']);
		$item->setStageLogId($row['stage_log_id'] !== null ? (int) $row['stage_log_id'] : null);
		$item->setReminderType($row['reminder_type']);
		$item->setReferenceDate($row['reference_date']);
		$item->setSentToUserId($row['sent_to_user_id'] !== null ? (int) $row['sent_to_user_id'] : null);
		$item->setSentAt($this->datetimeFromDB($row['sent_at']));
		$item->setAcknowledgedBy($row['acknowledged_by'] !== null ? (int) $row['acknowledged_by'] : null);
		$item->setAcknowledgedAt($row['acknowledged_at'] ? $this->datetimeFromDB($row['acknowledged_at']) : null);
		$item->setActionNote($row['action_note']);
		return $item;
	}
}
