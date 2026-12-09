<?php

/**
 * @file plugins/generic/priorityDashboard/classes/domain/PriorityStageLog.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityStageLog
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief DataObject representing SLA tracking state for a submission stage or review round.
 */

import('lib.pkp.classes.core.DataObject');

class PriorityStageLog extends DataObject {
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
	 * Get stage key identifier.
	 * @return string
	 */
	public function getStageKey() {
		return (string) $this->getData('stageKey');
	}

	/**
	 * Set stage key identifier.
	 * @param string $stageKey
	 * @return void
	 */
	public function setStageKey($stageKey) {
		$this->setData('stageKey', (string) $stageKey);
	}

	/**
	 * Get review round number.
	 * @return int
	 */
	public function getRound() {
		return (int) $this->getData('round');
	}

	/**
	 * Set review round number.
	 * @param int $round
	 * @return void
	 */
	public function setRound($round) {
		$this->setData('round', (int) $round);
	}

	/**
	 * Get post-revision verification sub-round index.
	 * @return int
	 */
	public function getSubRound() {
		return (int) $this->getData('subRound');
	}

	/**
	 * Set post-revision verification sub-round index.
	 * @param int $subRound
	 * @return void
	 */
	public function setSubRound($subRound) {
		$this->setData('subRound', (int) $subRound);
	}

	/**
	 * Get stage start datetime.
	 * @return string|null
	 */
	public function getStartedAt() {
		return $this->getData('startedAt');
	}

	/**
	 * Set stage start datetime.
	 * @param string|null $startedAt
	 * @return void
	 */
	public function setStartedAt($startedAt) {
		$this->setData('startedAt', $startedAt);
	}

	/**
	 * Get SLA due datetime.
	 * @return string|null
	 */
	public function getDueAt() {
		return $this->getData('dueAt');
	}

	/**
	 * Set SLA due datetime.
	 * @param string|null $dueAt
	 * @return void
	 */
	public function setDueAt($dueAt) {
		$this->setData('dueAt', $dueAt);
	}

	/**
	 * Get stage completion datetime.
	 * @return string|null
	 */
	public function getCompletedAt() {
		return $this->getData('completedAt');
	}

	/**
	 * Set stage completion datetime.
	 * @param string|null $completedAt
	 * @return void
	 */
	public function setCompletedAt($completedAt) {
		$this->setData('completedAt', $completedAt);
	}

	/**
	 * Get active author-wait pause start datetime.
	 * @return string|null
	 */
	public function getPausedSince() {
		return $this->getData('pausedSince');
	}

	/**
	 * Set active author-wait pause start datetime.
	 * @param string|null $pausedSince
	 * @return void
	 */
	public function setPausedSince($pausedSince) {
		$this->setData('pausedSince', $pausedSince);
	}

	/**
	 * Get accumulated author-wait paused days.
	 * @return int
	 */
	public function getPausedDays() {
		return (int) $this->getData('pausedDays');
	}

	/**
	 * Set accumulated author-wait paused days.
	 * @param int $pausedDays
	 * @return void
	 */
	public function setPausedDays($pausedDays) {
		$this->setData('pausedDays', (int) $pausedDays);
	}

	/**
	 * Get net elapsed days excluding author pauses.
	 * @return int
	 */
	public function getNetDays() {
		return (int) $this->getData('netDays');
	}

	/**
	 * Set net elapsed days excluding author pauses.
	 * @param int $netDays
	 * @return void
	 */
	public function setNetDays($netDays) {
		$this->setData('netDays', (int) $netDays);
	}

	/**
	 * Get configured SLA target days.
	 * @return int
	 */
	public function getTargetDays() {
		return (int) $this->getData('targetDays');
	}

	/**
	 * Set configured SLA target days.
	 * @param int $targetDays
	 * @return void
	 */
	public function setTargetDays($targetDays) {
		$this->setData('targetDays', (int) $targetDays);
	}

	/**
	 * Get day calculation type ('working' or 'calendar').
	 * @return string
	 */
	public function getDayType() {
		return (string) $this->getData('dayType');
	}

	/**
	 * Set day calculation type ('working' or 'calendar').
	 * @param string $dayType
	 * @return void
	 */
	public function setDayType($dayType) {
		$this->setData('dayType', (string) $dayType);
	}

	/**
	 * Get evaluated SLA status constant.
	 * @return string
	 */
	public function getSlaStatus() {
		return (string) $this->getData('slaStatus');
	}

	/**
	 * Set evaluated SLA status constant.
	 * @param string $slaStatus
	 * @return void
	 */
	public function setSlaStatus($slaStatus) {
		$this->setData('slaStatus', (string) $slaStatus);
	}

	/**
	 * Check whether the stage transition occurred manually without a recorded editorial decision.
	 * @return bool
	 */
	public function getIsManualTransition() {
		return (bool) $this->getData('isManualTransition');
	}

	/**
	 * Set manual transition flag.
	 * @param bool $isManualTransition
	 * @return void
	 */
	public function setIsManualTransition($isManualTransition) {
		$this->setData('isManualTransition', $isManualTransition ? 1 : 0);
	}
}
