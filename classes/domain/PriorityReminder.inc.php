<?php

/**
 * @file plugins/generic/priorityDashboard/classes/domain/PriorityReminder.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityReminder
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief DataObject representing an SLA or Turnitin reminder and its JM action record.
 */

import('lib.pkp.classes.core.DataObject');

class PriorityReminder extends DataObject {
	/**
	 * Get context (journal) ID.
	 * @return int
	 */
	public function getContextId() {
		return (int) $this->getData('contextId');
	}

	/**
	 * Set context (journal) ID.
	 * @param int $contextId
	 * @return void
	 */
	public function setContextId($contextId) {
		$this->setData('contextId', (int) $contextId);
	}

	/**
	 * Get OJS submission ID.
	 * @return int
	 */
	public function getSubmissionId() {
		return (int) $this->getData('submissionId');
	}

	/**
	 * Set OJS submission ID.
	 * @param int $submissionId
	 * @return void
	 */
	public function setSubmissionId($submissionId) {
		$this->setData('submissionId', (int) $submissionId);
	}

	/**
	 * Get associated stage log ID.
	 * @return int|null
	 */
	public function getStageLogId() {
		$id = $this->getData('stageLogId');
		return $id !== null ? (int) $id : null;
	}

	/**
	 * Set associated stage log ID.
	 * @param int|null $stageLogId
	 * @return void
	 */
	public function setStageLogId($stageLogId) {
		$this->setData('stageLogId', $stageLogId !== null ? (int) $stageLogId : null);
	}

	/**
	 * Get reminder type constant.
	 * @return string
	 */
	public function getReminderType() {
		return (string) $this->getData('reminderType');
	}

	/**
	 * Set reminder type constant.
	 * @param string $reminderType
	 * @return void
	 */
	public function setReminderType($reminderType) {
		$this->setData('reminderType', (string) $reminderType);
	}

	/**
	 * Get reference working date (YYYY-MM-DD).
	 * @return string
	 */
	public function getReferenceDate() {
		return (string) $this->getData('referenceDate');
	}

	/**
	 * Set reference working date (YYYY-MM-DD).
	 * @param string $referenceDate
	 * @return void
	 */
	public function setReferenceDate($referenceDate) {
		$this->setData('referenceDate', (string) $referenceDate);
	}

	/**
	 * Get recipient user ID.
	 * @return int|null
	 */
	public function getSentToUserId() {
		$id = $this->getData('sentToUserId');
		return $id !== null ? (int) $id : null;
	}

	/**
	 * Set recipient user ID.
	 * @param int|null $sentToUserId
	 * @return void
	 */
	public function setSentToUserId($sentToUserId) {
		$this->setData('sentToUserId', $sentToUserId !== null ? (int) $sentToUserId : null);
	}

	/**
	 * Get datetime when the reminder was sent.
	 * @return string
	 */
	public function getSentAt() {
		return (string) $this->getData('sentAt');
	}

	/**
	 * Set datetime when the reminder was sent.
	 * @param string $sentAt
	 * @return void
	 */
	public function setSentAt($sentAt) {
		$this->setData('sentAt', $sentAt);
	}

	/**
	 * Get user ID of the JM who acknowledged the reminder.
	 * @return int|null
	 */
	public function getAcknowledgedBy() {
		$id = $this->getData('acknowledgedBy');
		return $id !== null ? (int) $id : null;
	}

	/**
	 * Set user ID of the JM who acknowledged the reminder.
	 * @param int|null $acknowledgedBy
	 * @return void
	 */
	public function setAcknowledgedBy($acknowledgedBy) {
		$this->setData('acknowledgedBy', $acknowledgedBy !== null ? (int) $acknowledgedBy : null);
	}

	/**
	 * Get acknowledgement datetime.
	 * @return string|null
	 */
	public function getAcknowledgedAt() {
		return $this->getData('acknowledgedAt');
	}

	/**
	 * Set acknowledgement datetime.
	 * @param string|null $acknowledgedAt
	 * @return void
	 */
	public function setAcknowledgedAt($acknowledgedAt) {
		$this->setData('acknowledgedAt', $acknowledgedAt);
	}

	/**
	 * Get JM action note recorded on this reminder.
	 * @return string|null
	 */
	public function getActionNote() {
		return $this->getData('actionNote');
	}

	/**
	 * Set JM action note recorded on this reminder.
	 * @param string|null $actionNote
	 * @return void
	 */
	public function setActionNote($actionNote) {
		$this->setData('actionNote', $actionNote);
	}
}
