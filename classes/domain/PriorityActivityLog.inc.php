<?php

/**
 * @file plugins/generic/priorityDashboard/classes/domain/PriorityActivityLog.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityActivityLog
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief DataObject representing a curated, privacy-safe editorial activity log entry.
 */

import('lib.pkp.classes.core.DataObject');

class PriorityActivityLog extends DataObject {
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
	 * Get event type identifier.
	 * @return string
	 */
	public function getEventType() {
		return (string) $this->getData('eventType');
	}

	/**
	 * Set event type identifier.
	 * @param string $eventType
	 * @return void
	 */
	public function setEventType($eventType) {
		$this->setData('eventType', (string) $eventType);
	}

	/**
	 * Get idempotent deduplication source key.
	 * @return string
	 */
	public function getSourceKey() {
		return (string) $this->getData('sourceKey');
	}

	/**
	 * Set idempotent deduplication source key.
	 * @param string $sourceKey
	 * @return void
	 */
	public function setSourceKey($sourceKey) {
		$this->setData('sourceKey', (string) $sourceKey);
	}

	/**
	 * Get localization message key.
	 * @return string
	 */
	public function getMessageKey() {
		return (string) $this->getData('messageKey');
	}

	/**
	 * Set localization message key.
	 * @param string $messageKey
	 * @return void
	 */
	public function setMessageKey($messageKey) {
		$this->setData('messageKey', (string) $messageKey);
	}

	/**
	 * Get localization interpolation parameters.
	 * @return array
	 */
	public function getMessageParams() {
		$params = $this->getData('messageParams');
		return is_array($params) ? $params : [];
	}

	/**
	 * Set localization interpolation parameters.
	 * @param array $messageParams
	 * @return void
	 */
	public function setMessageParams($messageParams) {
		$this->setData('messageParams', is_array($messageParams) ? $messageParams : []);
	}

	/**
	 * Get internal actor user ID (never exposed on the Author Portal).
	 * @return int|null
	 */
	public function getActorUserId() {
		$userId = $this->getData('actorUserId');
		return $userId !== null ? (int) $userId : null;
	}

	/**
	 * Set internal actor user ID.
	 * @param int|null $actorUserId
	 * @return void
	 */
	public function setActorUserId($actorUserId) {
		$this->setData('actorUserId', $actorUserId !== null ? (int) $actorUserId : null);
	}

	/**
	 * Get event occurrence datetime.
	 * @return string
	 */
	public function getOccurredAt() {
		return (string) $this->getData('occurredAt');
	}

	/**
	 * Set event occurrence datetime.
	 * @param string $occurredAt
	 * @return void
	 */
	public function setOccurredAt($occurredAt) {
		$this->setData('occurredAt', $occurredAt);
	}
}
