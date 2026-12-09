<?php

/**
 * @file plugins/generic/priorityDashboard/classes/services/PriorityWorkflowSynchronizer.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityWorkflowSynchronizer
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Synchronizes Priority articles with real OJS 3.3 editorial workflow state
 * (submissions, publications, edit_decisions, review_rounds, review_assignments, submission_files, issues)
 * without exposing sensitive reviewer/editor identities.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');
import('plugins.generic.priorityDashboard.classes.services.PriorityCalendarService');
import('plugins.generic.priorityDashboard.classes.services.PrioritySlaService');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityWorkflowSynchronizer {
	// OJS 3.3 workflow stage constants (defined safely if running outside full OJS bootstrap)
	const OJS_STAGE_SUBMISSION = 1;
	const OJS_STAGE_INTERNAL_REVIEW = 2;
	const OJS_STAGE_EXTERNAL_REVIEW = 3;
	const OJS_STAGE_EDITING = 4;
	const OJS_STAGE_PRODUCTION = 5;

	// OJS 3.3 submission status constants
	const OJS_STATUS_QUEUED = 1;
	const OJS_STATUS_PUBLISHED = 3;
	const OJS_STATUS_DECLINED = 4;
	const OJS_STATUS_SCHEDULED = 5;

	// OJS 3.3 editor decision constants
	const OJS_DECISION_ACCEPT = 1;
	const OJS_DECISION_PENDING_REVISIONS = 2;
	const OJS_DECISION_RESUBMIT = 3;
	const OJS_DECISION_DECLINE = 4;
	const OJS_DECISION_SEND_TO_PRODUCTION = 7;
	const OJS_DECISION_EXTERNAL_REVIEW = 8;
	const OJS_DECISION_INITIAL_DECLINE = 9;
	const OJS_DECISION_NEW_ROUND = 16;

	// OJS 3.3 file stage constants
	const OJS_FILE_SUBMISSION = 2;
	const OJS_FILE_REVIEW_REVISION = 15;
	const OJS_FILE_QUERY = 18;
	const OJS_FILE_INTERNAL_REVIEW_REVISION = 20;

	// OJS 3.3 role constants for distinguishing author vs editorial staff file uploads
	const OJS_ROLE_SITE_ADMIN = 1;
	const OJS_ROLE_MANAGER = 16;
	const OJS_ROLE_SUB_EDITOR = 17;
	const OJS_ROLE_ASSISTANT = 4097;
	const OJS_ROLE_AUTHOR = 65536;

	/** @var PriorityArticleDAO */
	protected $articleDao;

	/** @var PriorityStageLogDAO */
	protected $stageLogDao;

	/** @var PriorityActivityLogDAO */
	protected $activityLogDao;

	/** @var PrioritySlaConfigDAO */
	protected $slaConfigDao;

	/** @var PriorityHolidayDAO */
	protected $holidayDao;

	/** @var PriorityCalendarService */
	protected $calendarService;

	/** @var PrioritySlaService */
	protected $slaService;

	/**
	 * Constructor.
	 *
	 * @param PriorityArticleDAO $articleDao
	 * @param PriorityStageLogDAO $stageLogDao
	 * @param PriorityActivityLogDAO $activityLogDao
	 * @param PrioritySlaConfigDAO $slaConfigDao
	 * @param PriorityHolidayDAO $holidayDao
	 * @param PriorityCalendarService|null $calendarService
	 * @param PrioritySlaService|null $slaService
	 */
	public function __construct(
		$articleDao,
		$stageLogDao,
		$activityLogDao,
		$slaConfigDao,
		$holidayDao,
		$calendarService = null,
		$slaService = null
	) {
		$this->articleDao = $articleDao;
		$this->stageLogDao = $stageLogDao;
		$this->activityLogDao = $activityLogDao;
		$this->slaConfigDao = $slaConfigDao;
		$this->holidayDao = $holidayDao;
		$this->calendarService = $calendarService ?: new PriorityCalendarService();
		$this->slaService = $slaService ?: new PrioritySlaService($this->calendarService);
	}

	/**
	 * Synchronize a PriorityArticle with OJS 3.3 tables and return a rich, privacy-filtered snapshot
	 * suitable for both the JM Dashboard and the Author Portal.
	 *
	 * @param PriorityArticle $priorityArticle
	 * @param array $options Optional keys: now, locale, approachingThresholdDays, workingDays
	 * @return array|null Null if underlying OJS submission no longer exists
	 */
	public function synchronize($priorityArticle, $options = []) {
		$now = !empty($options['now']) ? $options['now'] : date('Y-m-d H:i:s');
		$locale = !empty($options['locale']) ? $options['locale'] : $this->detectLocale();

		$submissionId = $priorityArticle->getSubmissionId();
		$subRow = Capsule::table('submissions')->where('submission_id', $submissionId)->first();
		if (!$subRow) {
			return null;
		}

		$contextId = (int) $subRow->context_id;
		$approachingThreshold = isset($options['approachingThresholdDays'])
			? (int) $options['approachingThresholdDays']
			: $this->slaConfigDao->getApproachingThresholdByContextId($contextId);
		$slaConfigs = $this->slaConfigDao->getConfigByContextId($contextId);
		$holidayMap = $this->holidayDao->getHolidayMap($contextId);
		$workingDays = !empty($options['workingDays']) && is_array($options['workingDays'])
			? $options['workingDays']
			: $this->slaConfigDao->getWorkingDaysByContextId($contextId);

		$journalInfo = $this->fetchJournalInfo($contextId, $locale);
		$pubInfo = $this->fetchPublicationAndCorrespondent($subRow, $locale);
		$decisions = $this->fetchDecisions($submissionId);
		$reviewRounds = $this->fetchReviewRounds($submissionId);
		$reviewAssignments = $this->fetchReviewAssignments($submissionId);
		$submissionFiles = $this->fetchSubmissionFiles($submissionId);

		$enrolledStageId = $priorityArticle->getEnrolledStageId();
		$enrolledRound = $priorityArticle->getEnrolledRound();
		$dateSubmitted = $subRow->date_submitted ?: $priorityArticle->getEnrolledAt();

		// Record enrollment and manuscript submission events
		if ($dateSubmitted) {
			$this->activityLogDao->recordEvent(
				$submissionId,
				'submission_submitted',
				'submission:' . $submissionId,
				'plugins.generic.priorityDashboard.log.manuscriptSubmitted',
				[],
				$dateSubmitted
			);
		}
		$this->activityLogDao->recordEvent(
			$submissionId,
			'priority_enrolled',
			'enrolled:' . $priorityArticle->getId(),
			'plugins.generic.priorityDashboard.log.priorityEnrolled',
			[],
			$priorityArticle->getEnrolledAt(),
			$priorityArticle->getEnrolledBy()
		);

		$keptStageLogIds = [];
		$stageTimeline = [];

		// 1. Submission Stage (always completed once submitted)
		$subStageLog = $this->stageLogDao->newDataObject();
		$subStageLog->setSubmissionId($submissionId);
		$subStageLog->setStageKey(PriorityConstants::STAGE_SUBMISSION);
		$subStageLog->setRound(0);
		$subStageLog->setSubRound(0);
		$subStageLog->setStartedAt($dateSubmitted);
		$subStageLog->setCompletedAt($dateSubmitted);
		$subStageLog->setSlaStatus(PriorityConstants::SLA_STATUS_COMPLETED);
		$subStageLog->setDayType(PriorityConstants::DAY_TYPE_WORKING);
		$this->stageLogDao->saveObject($subStageLog);
		$keptStageLogIds[] = $subStageLog->getId();

		// 2. Initial Screening Stage
		$initialNotEvaluated = ($enrolledStageId > self::OJS_STAGE_SUBMISSION);
		$initialExitDecision = $this->findInitialScreeningExitDecision($decisions);
		$initialCompletedAt = $initialExitDecision ? $initialExitDecision['dateDecided'] : null;
		$initialManualTransition = false;

		if (
			!$initialCompletedAt
			&& (
				(int) $subRow->stage_id > self::OJS_STAGE_SUBMISSION
				|| (int) $subRow->status === self::OJS_STATUS_PUBLISHED
				|| (int) $subRow->status === self::OJS_STATUS_DECLINED
			)
		) {
			$initialManualTransition = true;
			$initialCompletedAt = $this->inferFirstPostInitialTimestamp($reviewAssignments, $decisions, $subRow, $now);
			$this->activityLogDao->recordEvent(
				$submissionId,
				'manual_stage_transition',
				'manual_exit_initial:' . $submissionId,
				'plugins.generic.priorityDashboard.log.manualStageTransition',
				['stageKey' => PriorityConstants::STAGE_REVIEW],
				$initialCompletedAt
			);
		}

		// Auto-resume Turnitin wait when an author uploads a revision file during Initial Screening wait
		if ($priorityArticle->getIsTurnitinWaiting() && !$initialCompletedAt) {
			$waitingSince = $priorityArticle->getTurnitinWaitingSince();
			$uploadedAfterWait = $this->findAuthorFileAfter(
				$submissionFiles,
				$waitingSince,
				[
					self::OJS_FILE_SUBMISSION,
					self::OJS_FILE_QUERY,
					self::OJS_FILE_REVIEW_REVISION,
				],
				null,
				$submissionId,
				$contextId
			);
			if ($uploadedAfterWait) {
				$this->resumeTurnitinWait(
					$priorityArticle,
					$uploadedAfterWait['updatedAt'],
					$slaConfigs,
					$holidayMap,
					null,
					$workingDays
				);
			}
		} elseif ($priorityArticle->getIsTurnitinWaiting() && $initialCompletedAt) {
			$priorityArticle->setIsTurnitinWaiting(false);
			$priorityArticle->setTurnitinWaitingSince(null);
			$priorityArticle->setTurnitinRevisionReceivedAt(null);
			$this->articleDao->updateObject($priorityArticle);
		}

		$existingInitialLog = $this->stageLogDao->getByStageAndRound($submissionId, PriorityConstants::STAGE_INITIAL_SCREENING, 0, 0);
		$initialAccumulatedPaused = $existingInitialLog ? $existingInitialLog->getPausedDays() : 0;
		$initialPausedSince = (!$initialCompletedAt && $priorityArticle->getIsTurnitinWaiting())
			? $priorityArticle->getTurnitinWaitingSince()
			: null;

		$initialCfg = $slaConfigs[PriorityConstants::SLA_KEY_INITIAL_SCREENING];
		$initialEval = $this->slaService->evaluateStage([
			'startedAt' => $dateSubmitted,
			'completedAt' => $initialCompletedAt,
			'pausedSince' => $initialPausedSince,
			'accumulatedPausedDays' => $initialAccumulatedPaused,
			'targetDays' => $initialCfg['targetDays'],
			'dayType' => $initialCfg['dayType'],
			'hasSla' => $initialCfg['hasSla'],
			'isNotEvaluated' => $initialNotEvaluated,
			'approachingThresholdDays' => $approachingThreshold,
			'holidayMap' => $holidayMap,
			'workingDays' => $workingDays,
			'now' => $now,
		]);

		$initialStageLog = $this->persistStageLog(
			$submissionId,
			PriorityConstants::STAGE_INITIAL_SCREENING,
			0,
			0,
			$dateSubmitted,
			$initialCompletedAt,
			$initialPausedSince,
			$initialAccumulatedPaused,
			$initialCfg['targetDays'],
			$initialCfg['dayType'],
			$initialEval,
			$initialManualTransition
		);
		$keptStageLogIds[] = $initialStageLog->getId();
		$stageTimeline[] = $this->buildTimelineItem(
			$initialStageLog,
			$initialEval,
			$initialCfg,
			((int) $subRow->stage_id === self::OJS_STAGE_SUBMISSION && (int) $subRow->status === self::OJS_STATUS_QUEUED),
			null
		);

		if ($initialExitDecision) {
			$this->recordDecisionActivity($submissionId, $initialExitDecision);
		}

		// 3. Review Rounds & Post-Revision Checks
		$reviewRoundSummaries = [];
		$activeWaitingForAuthorSince = $initialPausedSince ? $initialPausedSince : null;
		$activeReviewProgress = null;

		$inOrPastReview = (
			!empty($reviewRounds)
			|| (int) $subRow->stage_id === self::OJS_STAGE_INTERNAL_REVIEW
			|| (int) $subRow->stage_id === self::OJS_STAGE_EXTERNAL_REVIEW
		);

		if ($inOrPastReview) {
			$roundsToProcess = !empty($reviewRounds) ? $reviewRounds : [[
				'reviewRoundId' => 0,
				'stageId' => self::OJS_STAGE_EXTERNAL_REVIEW,
				'round' => 1,
				'status' => 6,
			]];

			foreach ($roundsToProcess as $idx => $roundRow) {
				$roundNum = (int) $roundRow['round'];
				$roundId = (int) $roundRow['reviewRoundId'];
				$nextRoundExists = isset($roundsToProcess[$idx + 1]);

				$roundNotEvaluated = (
					$enrolledStageId > self::OJS_STAGE_EXTERNAL_REVIEW
					|| (
						($enrolledStageId === self::OJS_STAGE_EXTERNAL_REVIEW || $enrolledStageId === self::OJS_STAGE_INTERNAL_REVIEW)
						&& $roundNum < $enrolledRound
					)
				);

				$roundCfg = ($roundNum === 1)
					? $slaConfigs[PriorityConstants::SLA_KEY_REVIEW_ROUND_1]
					: $slaConfigs[PriorityConstants::SLA_KEY_REVIEW_ROUND_NEXT];

				$roundAssignments = $this->filterAssignmentsForRound($reviewAssignments, $roundId, $roundNum);
				$roundStats = $this->summarizeReviewAssignments($submissionId, $roundAssignments, $roundNum);

				$roundDecisions = $this->filterDecisionsForRound($decisions, $roundId, $roundNum, $roundRow['stageId']);
				foreach ($roundDecisions as $dec) {
					$this->recordDecisionActivity($submissionId, $dec);
				}

				$roundStartAt = $this->determineRoundStartDate(
					$roundNum,
					$roundStats,
					$decisions,
					$submissionFiles,
					$initialCompletedAt,
					$dateSubmitted,
					$submissionId,
					$contextId
				);
				$firstRoundDecision = !empty($roundDecisions) ? $roundDecisions[0] : null;
				$roundCompletedAt = $firstRoundDecision ? $firstRoundDecision['dateDecided'] : null;
				$roundManual = false;

				if (
					!$roundCompletedAt
					&& (
						$nextRoundExists
						|| (int) $subRow->stage_id >= self::OJS_STAGE_EDITING
						|| (int) $subRow->status === self::OJS_STATUS_DECLINED
						|| (int) $subRow->status === self::OJS_STATUS_PUBLISHED
					)
				) {
					$roundManual = true;
					$roundCompletedAt = $this->inferRoundManualEndDate($decisions, $subRow, $roundStartAt, $now);
				}

				$isThisSubStageCurrent = (
					!$roundCompletedAt
					&& ((int) $subRow->stage_id === self::OJS_STAGE_EXTERNAL_REVIEW || (int) $subRow->stage_id === self::OJS_STAGE_INTERNAL_REVIEW)
					&& (int) $subRow->status === self::OJS_STATUS_QUEUED
				);

				$roundEval = $this->slaService->evaluateStage([
					'startedAt' => $roundStartAt,
					'completedAt' => $roundCompletedAt,
					'pausedSince' => null,
					'accumulatedPausedDays' => 0,
					'targetDays' => $roundCfg['targetDays'],
					'dayType' => $roundCfg['dayType'],
					'hasSla' => $roundCfg['hasSla'],
					'isNotEvaluated' => $roundNotEvaluated,
					'approachingThresholdDays' => $approachingThreshold,
					'holidayMap' => $holidayMap,
					'workingDays' => $workingDays,
					'now' => $now,
				]);

				$roundStageLog = $this->persistStageLog(
					$submissionId,
					PriorityConstants::STAGE_REVIEW,
					$roundNum,
					0,
					$roundStartAt,
					$roundCompletedAt,
					null,
					0,
					$roundCfg['targetDays'],
					$roundCfg['dayType'],
					$roundEval,
					$roundManual
				);
				$keptStageLogIds[] = $roundStageLog->getId();

				if ($isThisSubStageCurrent) {
					$activeReviewProgress = $roundStats;
				}

				$stageTimeline[] = $this->buildTimelineItem(
					$roundStageLog,
					$roundEval,
					$roundCfg,
					$isThisSubStageCurrent,
					$roundStats
				);

				$roundNetTotal = $roundEval['netDays'];
				$roundAuthorPauseTotal = 0;

				// Process revision decisions within this round (Pending Revisions / Resubmit for Review)
				$revisionCycles = $this->processRoundRevisionDecisions(
					$submissionId,
					$contextId,
					$roundNum,
					$roundDecisions,
					$submissionFiles,
					$nextRoundExists,
					$subRow,
					$slaConfigs[PriorityConstants::SLA_KEY_REVIEW_ROUND_NEXT],
					$roundNotEvaluated,
					$approachingThreshold,
					$holidayMap,
					$now,
					$workingDays
				);

				foreach ($revisionCycles as $cycle) {
					$keptStageLogIds[] = $cycle['stageLog']->getId();
					$stageTimeline[] = $cycle['timelineItem'];
					$roundNetTotal += $cycle['eval']['netDays'];
					$roundAuthorPauseTotal += $cycle['eval']['pausedDays'];
					if ($cycle['waitingSince']) {
						$activeWaitingForAuthorSince = $cycle['waitingSince'];
					}
				}

				$lastCycle = !empty($revisionCycles) ? end($revisionCycles) : null;
				$reviewRoundSummaries[] = [
					'round' => $roundNum,
					'startedAt' => $roundStartAt,
					'completedAt' => $lastCycle ? $lastCycle['stageLog']->getCompletedAt() : $roundCompletedAt,
					'netDays' => $roundNetTotal,
					'pausedDays' => $roundAuthorPauseTotal,
					'dayType' => $roundCfg['dayType'],
					'assignedReviews' => $roundStats['assignedCount'],
					'completedReviews' => $roundStats['completedCount'],
					'slaStatus' => $lastCycle ? $lastCycle['eval']['slaStatus'] : $roundEval['slaStatus'],
				];
			}
		}

		// 4. Copyediting Stage
		$acceptDecision = $this->findDecisionByTypes($decisions, [self::OJS_DECISION_ACCEPT]);
		$sendToProdDecision = $this->findDecisionByTypes($decisions, [self::OJS_DECISION_SEND_TO_PRODUCTION]);

		$inOrPastCopyediting = (
			$acceptDecision !== null
			|| (int) $subRow->stage_id >= self::OJS_STAGE_EDITING
			|| (int) $subRow->status === self::OJS_STATUS_PUBLISHED
		);
		$copyCfg = $slaConfigs[PriorityConstants::SLA_KEY_COPYEDITING];

		if ($inOrPastCopyediting && (int) $subRow->status !== self::OJS_STATUS_DECLINED) {
			$copyStartedAt = $acceptDecision ? $acceptDecision['dateDecided'] : ($subRow->last_modified ?: $now);
			$copyCompletedAt = $sendToProdDecision
				? $sendToProdDecision['dateDecided']
				: (((int) $subRow->stage_id >= self::OJS_STAGE_PRODUCTION || (int) $subRow->status === self::OJS_STATUS_PUBLISHED)
					? ($subRow->last_modified ?: $now)
					: null);
			$copyManual = (!$acceptDecision && (int) $subRow->stage_id >= self::OJS_STAGE_EDITING);
			if ($copyManual) {
				$this->activityLogDao->recordEvent(
					$submissionId,
					'manual_stage_transition',
					'manual_enter_copyedit:' . $submissionId,
					'plugins.generic.priorityDashboard.log.manualStageTransition',
					['stageKey' => PriorityConstants::STAGE_COPYEDITING],
					$copyStartedAt
				);
			}
			$copyEval = $this->slaService->evaluateStage([
				'startedAt' => $copyStartedAt,
				'completedAt' => $copyCompletedAt,
				'targetDays' => 0,
				'dayType' => $copyCfg['dayType'],
				'hasSla' => $copyCfg['hasSla'],
				'isNotEvaluated' => ($enrolledStageId > self::OJS_STAGE_EDITING),
				'holidayMap' => $holidayMap,
				'workingDays' => $workingDays,
				'now' => $now,
			]);
			$copyLog = $this->persistStageLog(
				$submissionId,
				PriorityConstants::STAGE_COPYEDITING,
				0,
				0,
				$copyStartedAt,
				$copyCompletedAt,
				null,
				0,
				0,
				$copyCfg['dayType'],
				$copyEval,
				$copyManual
			);
			$keptStageLogIds[] = $copyLog->getId();
			$stageTimeline[] = $this->buildTimelineItem(
				$copyLog,
				$copyEval,
				$copyCfg,
				((int) $subRow->stage_id === self::OJS_STAGE_EDITING && (int) $subRow->status === self::OJS_STATUS_QUEUED),
				null
			);
		} else {
			$stageTimeline[] = $this->buildPendingTimelineItem(PriorityConstants::STAGE_COPYEDITING, $copyCfg);
		}

		// 5. Production Stage
		$inOrPastProduction = (
			$sendToProdDecision !== null
			|| (int) $subRow->stage_id >= self::OJS_STAGE_PRODUCTION
			|| (int) $subRow->status === self::OJS_STATUS_PUBLISHED
			|| (int) $subRow->status === self::OJS_STATUS_SCHEDULED
		);
		$prodCfg = $slaConfigs[PriorityConstants::SLA_KEY_PRODUCTION];

		if ($inOrPastProduction && (int) $subRow->status !== self::OJS_STATUS_DECLINED) {
			$prodStartedAt = $sendToProdDecision ? $sendToProdDecision['dateDecided'] : ($subRow->last_modified ?: $now);
			$prodCompletedAt = ((int) $subRow->status === self::OJS_STATUS_PUBLISHED)
				? ($pubInfo['datePublished'] ? $pubInfo['datePublished'] . ' 00:00:00' : ($subRow->last_modified ?: $now))
				: null;
			$prodManual = (!$sendToProdDecision && (int) $subRow->stage_id >= self::OJS_STAGE_PRODUCTION);
			if ($prodManual) {
				$this->activityLogDao->recordEvent(
					$submissionId,
					'manual_stage_transition',
					'manual_enter_production:' . $submissionId,
					'plugins.generic.priorityDashboard.log.manualStageTransition',
					['stageKey' => PriorityConstants::STAGE_PRODUCTION],
					$prodStartedAt
				);
			}
			$prodEval = $this->slaService->evaluateStage([
				'startedAt' => $prodStartedAt,
				'completedAt' => $prodCompletedAt,
				'targetDays' => 0,
				'dayType' => $prodCfg['dayType'],
				'hasSla' => $prodCfg['hasSla'],
				'isNotEvaluated' => false,
				'holidayMap' => $holidayMap,
				'workingDays' => $workingDays,
				'now' => $now,
			]);
			$prodLog = $this->persistStageLog(
				$submissionId,
				PriorityConstants::STAGE_PRODUCTION,
				0,
				0,
				$prodStartedAt,
				$prodCompletedAt,
				null,
				0,
				0,
				$prodCfg['dayType'],
				$prodEval,
				$prodManual
			);
			$keptStageLogIds[] = $prodLog->getId();
			$stageTimeline[] = $this->buildTimelineItem(
				$prodLog,
				$prodEval,
				$prodCfg,
				(
					(int) $subRow->stage_id === self::OJS_STAGE_PRODUCTION
					&& ((int) $subRow->status === self::OJS_STATUS_QUEUED || (int) $subRow->status === self::OJS_STATUS_SCHEDULED)
				),
				null
			);
		} else {
			$stageTimeline[] = $this->buildPendingTimelineItem(PriorityConstants::STAGE_PRODUCTION, $prodCfg);
		}

		// Issue plotting check (only expose issue once accepted and assigned to an issue)
		$isAcceptedOrLater = (
			$acceptDecision !== null
			|| (int) $subRow->stage_id >= self::OJS_STAGE_EDITING
			|| (int) $subRow->status === self::OJS_STATUS_PUBLISHED
			|| (int) $subRow->status === self::OJS_STATUS_SCHEDULED
		);
		$plottedIssueLabel = ($isAcceptedOrLater && !empty($pubInfo['issueLabel'])) ? $pubInfo['issueLabel'] : null;
		if ($plottedIssueLabel && !empty($pubInfo['issueId'])) {
			$this->activityLogDao->recordEvent(
				$submissionId,
				'issue_plotted',
				'issue_plotted:' . (int) $pubInfo['issueId'],
				'plugins.generic.priorityDashboard.log.issueAssigned',
				['issue' => $plottedIssueLabel],
				$subRow->last_modified ?: $now
			);
		}

		// 6. Terminal statuses: Published or Declined (sets completed_at for 3-month archive link expiration)
		$isPublished = ((int) $subRow->status === self::OJS_STATUS_PUBLISHED);
		$isDeclined = ((int) $subRow->status === self::OJS_STATUS_DECLINED);

		if ($isPublished) {
			$pubTimestamp = !empty($pubInfo['datePublished'])
				? date('Y-m-d H:i:s', strtotime($pubInfo['datePublished']))
				: ($subRow->last_modified ?: $now);
			$this->activityLogDao->recordEvent(
				$submissionId,
				'article_published',
				'published:' . $submissionId,
				'plugins.generic.priorityDashboard.log.articlePublished',
				[],
				$pubTimestamp
			);
			if (!$priorityArticle->getCompletedAt()) {
				$priorityArticle->setCompletedAt($pubTimestamp);
				$this->articleDao->updateObject($priorityArticle);
			}
		} elseif ($isDeclined) {
			$declineDecision = $this->findDecisionByTypes($decisions, [self::OJS_DECISION_DECLINE, self::OJS_DECISION_INITIAL_DECLINE]);
			$declineTimestamp = $declineDecision ? $declineDecision['dateDecided'] : ($subRow->last_modified ?: $now);
			$this->activityLogDao->recordEvent(
				$submissionId,
				'article_declined',
				'declined:' . $submissionId,
				'plugins.generic.priorityDashboard.log.articleDeclined',
				[],
				$declineTimestamp
			);
			if (!$priorityArticle->getCompletedAt()) {
				$priorityArticle->setCompletedAt($declineTimestamp);
				$this->articleDao->updateObject($priorityArticle);
			}
		} elseif ($priorityArticle->getCompletedAt()) {
			$priorityArticle->setCompletedAt(null);
			$this->articleDao->updateObject($priorityArticle);
		}

		$this->stageLogDao->pruneExceptIds($submissionId, $keptStageLogIds);

		// Determine current active timeline item and Turnitin 3-working-day reminder status
		$currentTimelineItem = $this->resolveCurrentStageItem($stageTimeline, $isPublished, $isDeclined, (int) $subRow->stage_id);
		$turnitinRecheckInfo = $this->evaluateTurnitinRecheck($priorityArticle, $subRow, $holidayMap, $now, $workingDays);
		$activityLogs = $this->formatActivityLogs($this->activityLogDao->getBySubmissionId($submissionId), $locale);
		$stepper = $this->buildStepper($subRow, $inOrPastReview, $inOrPastCopyediting, $inOrPastProduction, $isPublished, $isDeclined);

		return [
			'priorityArticle' => $priorityArticle,
			'submissionId' => $submissionId,
			'contextId' => $contextId,
			'journalName' => $journalInfo['name'],
			'journalPath' => $journalInfo['path'],
			'journalContactEmail' => $journalInfo['contactEmail'],
			'articleTitle' => $pubInfo['title'],
			'correspondentEmail' => $pubInfo['correspondentEmail'],
			'correspondentName' => $pubInfo['correspondentName'],
			'dateSubmitted' => $dateSubmitted,
			'stageId' => (int) $subRow->stage_id,
			'submissionStatus' => (int) $subRow->status,
			'isPublished' => $isPublished,
			'isDeclined' => $isDeclined,
			'plottedIssueLabel' => $plottedIssueLabel,
			'waitingForAuthorSince' => $activeWaitingForAuthorSince,
			'activeReviewProgress' => $activeReviewProgress,
			'turnitinRecheck' => $turnitinRecheckInfo,
			'currentStage' => $currentTimelineItem,
			'stepper' => $stepper,
			'stageTimeline' => $stageTimeline,
			'reviewRounds' => $reviewRoundSummaries,
			'activityLogs' => $activityLogs,
		];
	}

	/**
	 * Mark Initial Screening as waiting for author Turnitin revision.
	 *
	 * @param PriorityArticle $priorityArticle
	 * @param int $actorUserId
	 * @param string|null $now
	 * @return void
	 */
	public function markTurnitinWaitingForAuthor($priorityArticle, $actorUserId, $now = null) {
		$timestamp = $now ?: date('Y-m-d H:i:s');
		$priorityArticle->setIsTurnitinWaiting(true);
		$priorityArticle->setTurnitinWaitingSince($timestamp);
		$priorityArticle->setTurnitinRevisionReceivedAt(null);
		$this->articleDao->updateObject($priorityArticle);

		// Record curated public log WITHOUT exposing JM user name
		$this->activityLogDao->recordEvent(
			$priorityArticle->getSubmissionId(),
			'turnitin_revision_requested',
			'turnitin_wait:' . strtotime($timestamp),
			'plugins.generic.priorityDashboard.log.turnitinRevisionRequested',
			[],
			$timestamp,
			(int) $actorUserId
		);
	}

	/**
	 * Mark Initial Screening Turnitin author revision as received.
	 *
	 * @param PriorityArticle $priorityArticle
	 * @param int|null $actorUserId
	 * @param string|null $now
	 * @return void
	 */
	public function markTurnitinRevisionReceived($priorityArticle, $actorUserId = null, $now = null) {
		$timestamp = $now ?: date('Y-m-d H:i:s');
		$slaConfigs = $this->slaConfigDao->getConfigByContextId($priorityArticle->getContextId());
		$holidayMap = $this->holidayDao->getHolidayMap($priorityArticle->getContextId());
		$workingDays = $this->slaConfigDao->getWorkingDaysByContextId($priorityArticle->getContextId());

		$this->resumeTurnitinWait($priorityArticle, $timestamp, $slaConfigs, $holidayMap, $actorUserId, $workingDays);
	}

	/**
	 * Internal helper to finalize Turnitin pause interval and start the 3-working-day Turnitin re-check cycle.
	 *
	 * @param PriorityArticle $priorityArticle
	 * @param string $receivedAt
	 * @param array $slaConfigs
	 * @param array $holidayMap
	 * @param int|null $actorUserId
	 * @param int[]|null $workingDays
	 * @return void
	 */
	protected function resumeTurnitinWait($priorityArticle, $receivedAt, $slaConfigs, $holidayMap, $actorUserId = null, $workingDays = null) {
		$submissionId = $priorityArticle->getSubmissionId();
		$waitingSince = $priorityArticle->getTurnitinWaitingSince();
		$initialCfg = $slaConfigs[PriorityConstants::SLA_KEY_INITIAL_SCREENING];

		$existingLog = $this->stageLogDao->getByStageAndRound($submissionId, PriorityConstants::STAGE_INITIAL_SCREENING, 0, 0);
		$addedPause = 0;
		if ($waitingSince) {
			$addedPause = max(0, $this->calendarService->countDaysBetween(
				$waitingSince,
				$receivedAt,
				$initialCfg['dayType'],
				$holidayMap,
				$workingDays
			));
		}

		if ($existingLog) {
			$existingLog->setPausedDays($existingLog->getPausedDays() + $addedPause);
			$existingLog->setPausedSince(null);
			$this->stageLogDao->saveObject($existingLog);
		}

		$priorityArticle->setIsTurnitinWaiting(false);
		$priorityArticle->setTurnitinWaitingSince(null);
		$priorityArticle->setTurnitinRevisionReceivedAt($receivedAt);
		$this->articleDao->updateObject($priorityArticle);

		$this->activityLogDao->recordEvent(
			$submissionId,
			'turnitin_revision_received',
			'turnitin_received:' . strtotime($receivedAt),
			'plugins.generic.priorityDashboard.log.turnitinRevisionReceived',
			[],
			$receivedAt,
			$actorUserId
		);
	}

	/**
	 * Evaluate whether Initial Screening requires a repeating 3-working-day Turnitin re-check reminder.
	 *
	 * @param PriorityArticle $priorityArticle
	 * @param object $subRow
	 * @param array $holidayMap
	 * @param string $now
	 * @param int[]|null $workingDays
	 * @return array
	 */
	protected function evaluateTurnitinRecheck($priorityArticle, $subRow, $holidayMap, $now, $workingDays = null) {
		$receivedAt = $priorityArticle->getTurnitinRevisionReceivedAt();
		if (
			!$receivedAt
			|| $priorityArticle->getIsTurnitinWaiting()
			|| (int) $subRow->stage_id !== self::OJS_STAGE_SUBMISSION
			|| (int) $subRow->status !== self::OJS_STATUS_QUEUED
		) {
			return [
				'isDue' => false,
				'daysSinceRevision' => 0,
				'intervalDays' => PriorityConstants::DEFAULT_TURNITIN_RECHECK_DAYS,
				'cycleIndex' => 0,
				'cycleMilestoneDate' => null,
				'revisionReceivedAt' => null,
			];
		}

		$daysElapsed = max(0, $this->calendarService->countDaysBetween(
			$receivedAt,
			$now,
			PriorityConstants::DAY_TYPE_WORKING,
			$holidayMap,
			$workingDays
		));

		$interval = PriorityConstants::DEFAULT_TURNITIN_RECHECK_DAYS;
		$cycleIndex = intdiv($daysElapsed, $interval);
		$isDue = ($cycleIndex >= 1);
		$cycleMilestoneDate = null;
		if ($isDue) {
			$milestoneDateTime = $this->calendarService->addDays(
				$receivedAt,
				$cycleIndex * $interval,
				PriorityConstants::DAY_TYPE_WORKING,
				$holidayMap,
				$workingDays
			);
			$cycleMilestoneDate = date('Y-m-d', strtotime($milestoneDateTime));
		}

		return [
			'isDue' => $isDue,
			'daysSinceRevision' => $daysElapsed,
			'intervalDays' => $interval,
			'cycleIndex' => $cycleIndex,
			'cycleMilestoneDate' => $cycleMilestoneDate,
			'revisionReceivedAt' => $receivedAt,
		];
	}

	/**
	 * Process revision requests and post-revision verification sub-rounds within a review round.
	 *
	 * @param int $submissionId
	 * @param int $contextId
	 * @param int $roundNum
	 * @param array $roundDecisions
	 * @param array $submissionFiles
	 * @param bool $nextRoundExists
	 * @param object $subRow
	 * @param array $nextRoundCfg
	 * @param bool $roundNotEvaluated
	 * @param int $approachingThreshold
	 * @param array $holidayMap
	 * @param string $now
	 * @param int[]|null $workingDays
	 * @return array
	 */
	protected function processRoundRevisionDecisions(
		$submissionId,
		$contextId,
		$roundNum,
		$roundDecisions,
		$submissionFiles,
		$nextRoundExists,
		$subRow,
		$nextRoundCfg,
		$roundNotEvaluated,
		$approachingThreshold,
		$holidayMap,
		$now,
		$workingDays = null
	) {
		$cycles = [];
		$subRoundIndex = 0;

		foreach ($roundDecisions as $idx => $dec) {
			$decisionCode = (int) $dec['decision'];
			if ($decisionCode !== self::OJS_DECISION_PENDING_REVISIONS && $decisionCode !== self::OJS_DECISION_RESUBMIT) {
				continue;
			}

			$nextDecisionInSameRound = isset($roundDecisions[$idx + 1]) ? $roundDecisions[$idx + 1] : null;
			$windowEnd = $nextDecisionInSameRound ? $nextDecisionInSameRound['dateDecided'] : null;

			$revisionFile = $this->findAuthorFileAfter(
				$submissionFiles,
				$dec['dateDecided'],
				[self::OJS_FILE_REVIEW_REVISION, self::OJS_FILE_INTERNAL_REVIEW_REVISION],
				$windowEnd,
				$submissionId,
				$contextId
			);

			if ($revisionFile) {
				$this->activityLogDao->recordEvent(
					$submissionId,
					'author_revision_uploaded',
					'rev_file:' . $revisionFile['submissionFileId'] . ':' . strtotime($revisionFile['updatedAt']),
					'plugins.generic.priorityDashboard.log.authorRevisionUploaded',
					['round' => $roundNum],
					$revisionFile['updatedAt']
				);

				$pauseDays = max(0, $this->calendarService->countDaysBetween(
					$dec['dateDecided'],
					$revisionFile['updatedAt'],
					$nextRoundCfg['dayType'],
					$holidayMap,
					$workingDays
				));

				if (!$nextRoundExists || $nextDecisionInSameRound) {
					$subRoundIndex++;
					$subCompletedAt = $nextDecisionInSameRound
						? $nextDecisionInSameRound['dateDecided']
						: (((int) $subRow->stage_id >= self::OJS_STAGE_EDITING || (int) $subRow->status === self::OJS_STATUS_DECLINED || (int) $subRow->status === self::OJS_STATUS_PUBLISHED)
							? ($subRow->last_modified ?: $now)
							: null);

					$eval = $this->slaService->evaluateStage([
						'startedAt' => $revisionFile['updatedAt'],
						'completedAt' => $subCompletedAt,
						'pausedSince' => null,
						'accumulatedPausedDays' => 0,
						'targetDays' => $nextRoundCfg['targetDays'],
						'dayType' => $nextRoundCfg['dayType'],
						'hasSla' => $nextRoundCfg['hasSla'],
						'isNotEvaluated' => $roundNotEvaluated,
						'approachingThresholdDays' => $approachingThreshold,
						'holidayMap' => $holidayMap,
						'workingDays' => $workingDays,
						'now' => $now,
					]);
					$eval['pausedDays'] = $pauseDays;

					$stageLog = $this->persistStageLog(
						$submissionId,
						PriorityConstants::STAGE_REVIEW,
						$roundNum,
						$subRoundIndex,
						$revisionFile['updatedAt'],
						$subCompletedAt,
						null,
						$pauseDays,
						$nextRoundCfg['targetDays'],
						$nextRoundCfg['dayType'],
						$eval,
						false
					);

					$isCurrent = (
						!$subCompletedAt
						&& ((int) $subRow->stage_id === self::OJS_STAGE_EXTERNAL_REVIEW || (int) $subRow->stage_id === self::OJS_STAGE_INTERNAL_REVIEW)
						&& (int) $subRow->status === self::OJS_STATUS_QUEUED
					);
					$cycles[] = [
						'stageLog' => $stageLog,
						'eval' => $eval,
						'waitingSince' => null,
						'timelineItem' => $this->buildTimelineItem($stageLog, $eval, $nextRoundCfg, $isCurrent, null),
					];
				}
			} elseif (
				!$nextDecisionInSameRound
				&& !$nextRoundExists
				&& ((int) $subRow->stage_id === self::OJS_STAGE_EXTERNAL_REVIEW || (int) $subRow->stage_id === self::OJS_STAGE_INTERNAL_REVIEW)
				&& (int) $subRow->status === self::OJS_STATUS_QUEUED
			) {
				// Currently waiting for author to upload revisions; pause SLA clock
				$subRoundIndex++;
				$eval = $this->slaService->evaluateStage([
					'startedAt' => $dec['dateDecided'],
					'completedAt' => null,
					'pausedSince' => $dec['dateDecided'],
					'accumulatedPausedDays' => 0,
					'targetDays' => $nextRoundCfg['targetDays'],
					'dayType' => $nextRoundCfg['dayType'],
					'hasSla' => $nextRoundCfg['hasSla'],
					'isNotEvaluated' => $roundNotEvaluated,
					'approachingThresholdDays' => $approachingThreshold,
					'holidayMap' => $holidayMap,
					'workingDays' => $workingDays,
					'now' => $now,
				]);

				$stageLog = $this->persistStageLog(
					$submissionId,
					PriorityConstants::STAGE_REVIEW,
					$roundNum,
					$subRoundIndex,
					$dec['dateDecided'],
					null,
					$dec['dateDecided'],
					$eval['pausedDays'],
					$nextRoundCfg['targetDays'],
					$nextRoundCfg['dayType'],
					$eval,
					false
				);

				$cycles[] = [
					'stageLog' => $stageLog,
					'eval' => $eval,
					'waitingSince' => $dec['dateDecided'],
					'timelineItem' => $this->buildTimelineItem($stageLog, $eval, $nextRoundCfg, true, null),
				];
			}
		}

		return $cycles;
	}

	/**
	 * Fetch journal metadata safely via Capsule.
	 *
	 * @param int $contextId
	 * @param string $locale
	 * @return array
	 */
	protected function fetchJournalInfo($contextId, $locale) {
		$journal = Capsule::table('journals')->where('journal_id', (int) $contextId)->first();
		$path = $journal ? (string) $journal->path : 'index';
		$primaryLocale = ($journal && !empty($journal->primary_locale)) ? $journal->primary_locale : 'en_US';

		$settings = Capsule::table('journal_settings')
			->where('journal_id', (int) $contextId)
			->whereIn('setting_name', ['name', 'acronym', 'contactEmail'])
			->get();

		$names = [];
		$acronyms = [];
		$contactEmail = null;
		foreach ($settings as $s) {
			if ($s->setting_name === 'name' && $s->setting_value !== '') {
				$names[$s->locale] = $s->setting_value;
			} elseif ($s->setting_name === 'acronym' && $s->setting_value !== '') {
				$acronyms[$s->locale] = $s->setting_value;
			} elseif ($s->setting_name === 'contactEmail' && $s->setting_value !== '') {
				$contactEmail = $s->setting_value;
			}
		}

		$name = $names[$locale] ?? ($names[$primaryLocale] ?? (reset($names) ?: ($acronyms[$primaryLocale] ?? $path)));
		return [
			'name' => (string) $name,
			'path' => $path,
			'contactEmail' => $contactEmail,
		];
	}

	/**
	 * Fetch publication title, live correspondent (primary_contact_id) email, and issue plotting details.
	 *
	 * @param object $subRow
	 * @param string $locale
	 * @return array
	 */
	protected function fetchPublicationAndCorrespondent($subRow, $locale) {
		$pubQuery = Capsule::table('publications');
		if (!empty($subRow->current_publication_id)) {
			$pub = $pubQuery->where('publication_id', (int) $subRow->current_publication_id)->first();
		} else {
			$pub = $pubQuery->where('submission_id', (int) $subRow->submission_id)
				->orderBy('publication_id', 'desc')
				->first();
		}

		if (!$pub) {
			return [
				'title' => '#' . (int) $subRow->submission_id,
				'correspondentEmail' => null,
				'correspondentName' => null,
				'issueId' => null,
				'issueLabel' => null,
				'datePublished' => null,
			];
		}

		$pubId = (int) $pub->publication_id;
		$pubLocale = !empty($pub->locale) ? $pub->locale : ($subRow->locale ?: 'en_US');

		$pubSettings = Capsule::table('publication_settings')
			->where('publication_id', $pubId)
			->whereIn('setting_name', ['title', 'prefix', 'subtitle', 'issueId'])
			->get();

		$titles = [];
		$prefixes = [];
		$subtitles = [];
		$issueId = null;

		foreach ($pubSettings as $s) {
			if ($s->setting_name === 'title' && $s->setting_value !== '') {
				$titles[$s->locale] = $s->setting_value;
			} elseif ($s->setting_name === 'prefix' && $s->setting_value !== '') {
				$prefixes[$s->locale] = $s->setting_value;
			} elseif ($s->setting_name === 'subtitle' && $s->setting_value !== '') {
				$subtitles[$s->locale] = $s->setting_value;
			} elseif ($s->setting_name === 'issueId' && $s->setting_value !== '' && $s->setting_value !== null) {
				$issueId = (int) $s->setting_value;
			}
		}

		$chosenLocale = isset($titles[$locale]) ? $locale : (isset($titles[$pubLocale]) ? $pubLocale : key($titles));
		$title = $chosenLocale ? $titles[$chosenLocale] : ('#' . (int) $subRow->submission_id);
		if ($chosenLocale && !empty($prefixes[$chosenLocale])) {
			$title = trim($prefixes[$chosenLocale] . ' ' . $title);
		}
		if ($chosenLocale && !empty($subtitles[$chosenLocale])) {
			$title .= ': ' . $subtitles[$chosenLocale];
		}

		// Strictly resolve Primary Contact / Correspondent Author ONLY (co-author emails NOT permitted)
		$correspondentEmail = null;
		$correspondentName = null;
		if (!empty($pub->primary_contact_id)) {
			$primaryAuthor = Capsule::table('authors')
				->where('author_id', (int) $pub->primary_contact_id)
				->where('publication_id', $pubId)
				->first();
			if ($primaryAuthor) {
				$correspondentEmail = trim((string) $primaryAuthor->email);
				$authorSettings = Capsule::table('author_settings')
					->where('author_id', (int) $primaryAuthor->author_id)
					->whereIn('setting_name', ['givenName', 'familyName'])
					->get();
				$given = [];
				$family = [];
				foreach ($authorSettings as $as) {
					if ($as->setting_name === 'givenName' && $as->setting_value !== '') {
						$given[$as->locale] = $as->setting_value;
					} elseif ($as->setting_name === 'familyName' && $as->setting_value !== '') {
						$family[$as->locale] = $as->setting_value;
					}
				}
				$gName = $given[$locale] ?? ($given[$pubLocale] ?? (reset($given) ?: ''));
				$fName = $family[$locale] ?? ($family[$pubLocale] ?? (reset($family) ?: ''));
				$correspondentName = trim($gName . ' ' . $fName);
			}
		}

		$issueLabel = $issueId ? $this->fetchIssueLabel($issueId, $locale, $pubLocale) : null;

		return [
			'title' => strip_tags((string) $title),
			'correspondentEmail' => $correspondentEmail,
			'correspondentName' => $correspondentName,
			'issueId' => $issueId,
			'issueLabel' => $issueLabel,
			'datePublished' => $pub->date_published,
		];
	}

	/**
	 * Format Issue label (Vol, Number, Year, Title) when plotted to an issue using localized labels.
	 *
	 * @param int $issueId
	 * @param string $locale
	 * @param string $fallbackLocale
	 * @return string|null
	 */
	protected function fetchIssueLabel($issueId, $locale, $fallbackLocale) {
		if (!Capsule::schema()->hasTable('issues')) {
			return null;
		}
		$issue = Capsule::table('issues')->where('issue_id', (int) $issueId)->first();
		if (!$issue) {
			return null;
		}

		$parts = [];
		if (!empty($issue->show_volume) && !empty($issue->volume)) {
			$parts[] = $this->translateSafe('plugins.generic.priorityDashboard.issue.volume', ['volume' => $issue->volume], $locale);
		}
		if (!empty($issue->show_number) && !empty($issue->number)) {
			$parts[] = $this->translateSafe('plugins.generic.priorityDashboard.issue.number', ['number' => $issue->number], $locale);
		}
		if (!empty($issue->show_year) && !empty($issue->year)) {
			$parts[] = '(' . $issue->year . ')';
		}

		if (Capsule::schema()->hasTable('issue_settings')) {
			$titleRows = Capsule::table('issue_settings')
				->where('issue_id', (int) $issueId)
				->where('setting_name', 'title')
				->get();
			$titles = [];
			foreach ($titleRows as $tr) {
				if ($tr->setting_value !== '') {
					$titles[$tr->locale] = $tr->setting_value;
				}
			}
			$issueTitle = $titles[$locale] ?? ($titles[$fallbackLocale] ?? reset($titles));
			if (!empty($issueTitle) && (!isset($issue->show_title) || $issue->show_title)) {
				$parts[] = (!empty($parts) ? ': ' : '') . $issueTitle;
			}
		}

		$formatted = trim(implode(' ', $parts));
		$formatted = str_replace(' :', ':', $formatted);
		return $formatted !== '' ? $formatted : ('#' . (int) $issueId);
	}

	/**
	 * Fetch all editorial decisions for a submission ordered chronologically.
	 *
	 * @param int $submissionId
	 * @return array
	 */
	protected function fetchDecisions($submissionId) {
		if (!Capsule::schema()->hasTable('edit_decisions')) {
			return [];
		}
		$rows = Capsule::table('edit_decisions')
			->where('submission_id', (int) $submissionId)
			->orderBy('date_decided', 'asc')
			->orderBy('edit_decision_id', 'asc')
			->get();

		$list = [];
		foreach ($rows as $r) {
			$list[] = [
				'editDecisionId' => (int) $r->edit_decision_id,
				'reviewRoundId' => (int) $r->review_round_id,
				'stageId' => (int) $r->stage_id,
				'round' => (int) $r->round,
				'decision' => (int) $r->decision,
				'dateDecided' => date('Y-m-d H:i:s', strtotime($r->date_decided)),
			];
		}
		return $list;
	}

	/**
	 * Fetch all review rounds for a submission ordered by stage and round number.
	 *
	 * @param int $submissionId
	 * @return array
	 */
	protected function fetchReviewRounds($submissionId) {
		if (!Capsule::schema()->hasTable('review_rounds')) {
			return [];
		}
		$rows = Capsule::table('review_rounds')
			->where('submission_id', (int) $submissionId)
			->orderBy('stage_id', 'asc')
			->orderBy('round', 'asc')
			->get();

		$list = [];
		foreach ($rows as $r) {
			$list[] = [
				'reviewRoundId' => (int) $r->review_round_id,
				'stageId' => (int) $r->stage_id,
				'round' => (int) $r->round,
				'status' => (int) $r->status,
			];
		}
		return $list;
	}

	/**
	 * Fetch all review assignments for a submission without exposing reviewer identities.
	 *
	 * @param int $submissionId
	 * @return array
	 */
	protected function fetchReviewAssignments($submissionId) {
		if (!Capsule::schema()->hasTable('review_assignments')) {
			return [];
		}
		$rows = Capsule::table('review_assignments')
			->where('submission_id', (int) $submissionId)
			->orderBy('date_assigned', 'asc')
			->orderBy('review_id', 'asc')
			->get();

		$list = [];
		foreach ($rows as $r) {
			$list[] = [
				'reviewId' => (int) $r->review_id,
				'reviewRoundId' => (int) $r->review_round_id,
				'stageId' => (int) $r->stage_id,
				'round' => (int) $r->round,
				'declined' => (int) $r->declined,
				'cancelled' => (int) $r->cancelled,
				'dateAssigned' => $r->date_assigned ? date('Y-m-d H:i:s', strtotime($r->date_assigned)) : null,
				'dateCompleted' => $r->date_completed ? date('Y-m-d H:i:s', strtotime($r->date_completed)) : null,
				'dateDue' => $r->date_due ? date('Y-m-d H:i:s', strtotime($r->date_due)) : null,
			];
		}
		return $list;
	}

	/**
	 * Fetch submission file timestamps and uploader IDs for author revision detection.
	 *
	 * @param int $submissionId
	 * @return array
	 */
	protected function fetchSubmissionFiles($submissionId) {
		if (!Capsule::schema()->hasTable('submission_files')) {
			return [];
		}
		$rows = Capsule::table('submission_files')
			->where('submission_id', (int) $submissionId)
			->orderBy('updated_at', 'asc')
			->orderBy('submission_file_id', 'asc')
			->get();

		$list = [];
		foreach ($rows as $r) {
			$list[] = [
				'submissionFileId' => (int) $r->submission_file_id,
				'fileStage' => (int) $r->file_stage,
				'uploaderUserId' => isset($r->uploader_user_id) && $r->uploader_user_id !== null ? (int) $r->uploader_user_id : null,
				'createdAt' => $r->created_at ? date('Y-m-d H:i:s', strtotime($r->created_at)) : null,
				'updatedAt' => $r->updated_at ? date('Y-m-d H:i:s', strtotime($r->updated_at)) : null,
			];
		}
		return $list;
	}

	/**
	 * Find the first editorial decision that exits Initial Screening.
	 *
	 * @param array $decisions
	 * @return array|null
	 */
	protected function findInitialScreeningExitDecision($decisions) {
		foreach ($decisions as $d) {
			if (
				(int) $d['stageId'] === self::OJS_STAGE_SUBMISSION
				&& in_array((int) $d['decision'], [
					self::OJS_DECISION_EXTERNAL_REVIEW,
					self::OJS_DECISION_ACCEPT,
					self::OJS_DECISION_DECLINE,
					self::OJS_DECISION_INITIAL_DECLINE,
				], true)
			) {
				return $d;
			}
		}
		return null;
	}

	/**
	 * Find the first decision matching any of the given OJS decision constants.
	 *
	 * @param array $decisions
	 * @param int[] $types
	 * @return array|null
	 */
	protected function findDecisionByTypes($decisions, $types) {
		foreach ($decisions as $d) {
			if (in_array((int) $d['decision'], $types, true)) {
				return $d;
			}
		}
		return null;
	}

	/**
	 * Infer the Initial Screening exit timestamp when a manuscript was moved manually.
	 *
	 * @param array $reviewAssignments
	 * @param array $decisions
	 * @param object $subRow
	 * @param string $now
	 * @return string
	 */
	protected function inferFirstPostInitialTimestamp($reviewAssignments, $decisions, $subRow, $now) {
		foreach ($reviewAssignments as $ra) {
			if (!empty($ra['dateAssigned'])) {
				return $ra['dateAssigned'];
			}
		}
		if (!empty($decisions)) {
			return $decisions[0]['dateDecided'];
		}
		return $subRow->last_modified ?: $now;
	}

	/**
	 * Find the earliest author file upload after a given timestamp within allowed file stages.
	 * When uploader_user_id is present, excludes uploads made solely by editorial staff
	 * (such as JM uploading a Turnitin report into a discussion) so author SLA pauses are preserved.
	 *
	 * @param array $submissionFiles
	 * @param string $afterDateTime
	 * @param int[] $allowedFileStages
	 * @param string|null $beforeDateTime
	 * @param int|null $submissionId
	 * @param int|null $contextId
	 * @return array|null
	 */
	protected function findAuthorFileAfter(
		$submissionFiles,
		$afterDateTime,
		$allowedFileStages,
		$beforeDateTime = null,
		$submissionId = null,
		$contextId = null
	) {
		if (!$afterDateTime) {
			return null;
		}
		$afterTs = strtotime($afterDateTime);
		$beforeTs = $beforeDateTime ? strtotime($beforeDateTime) : null;

		foreach ($submissionFiles as $f) {
			if (!in_array((int) $f['fileStage'], $allowedFileStages, true)) {
				continue;
			}
			$fileTs = strtotime($f['updatedAt'] ?: $f['createdAt']);
			if ($fileTs > $afterTs && ($beforeTs === null || $fileTs <= $beforeTs)) {
				$uploaderId = $f['uploaderUserId'] ?? null;
				if ($uploaderId && !$this->isLikelyAuthorUploader($uploaderId, $submissionId, $contextId)) {
					continue;
				}
				return $f;
			}
		}
		return null;
	}

	/**
	 * Determine whether the user who uploaded a submission file is acting as an Author
	 * rather than solely as editorial staff (Site Admin, Journal Manager, Section Editor, Assistant).
	 *
	 * @param int $userId
	 * @param int|null $submissionId
	 * @param int|null $contextId
	 * @return bool
	 */
	protected function isLikelyAuthorUploader($userId, $submissionId = null, $contextId = null) {
		if (!Capsule::schema()->hasTable('user_groups')) {
			return true;
		}

		if ($submissionId && Capsule::schema()->hasTable('stage_assignments')) {
			$stageRoles = Capsule::table('stage_assignments as sa')
				->join('user_groups as ug', 'ug.user_group_id', '=', 'sa.user_group_id')
				->where('sa.submission_id', (int) $submissionId)
				->where('sa.user_id', (int) $userId)
				->pluck('ug.role_id')
				->all();

			if (!empty($stageRoles)) {
				$stageRoles = array_map('intval', $stageRoles);
				return in_array(self::OJS_ROLE_AUTHOR, $stageRoles, true);
			}
		}

		if (Capsule::schema()->hasTable('user_user_groups')) {
			$query = Capsule::table('user_user_groups as uug')
				->join('user_groups as ug', 'ug.user_group_id', '=', 'uug.user_group_id')
				->where('uug.user_id', (int) $userId);
			if ($contextId) {
				$query->whereIn('ug.context_id', [0, (int) $contextId]);
			}
			$roles = array_map('intval', $query->pluck('ug.role_id')->all());
			if (!empty($roles)) {
				$staffRoles = [
					self::OJS_ROLE_SITE_ADMIN,
					self::OJS_ROLE_MANAGER,
					self::OJS_ROLE_SUB_EDITOR,
					self::OJS_ROLE_ASSISTANT,
				];
				$hasAuthor = in_array(self::OJS_ROLE_AUTHOR, $roles, true);
				$hasStaff = !empty(array_intersect($roles, $staffRoles));
				if ($hasStaff && !$hasAuthor) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Filter review assignments belonging to a specific review round.
	 *
	 * @param array $reviewAssignments
	 * @param int $roundId
	 * @param int $roundNum
	 * @return array
	 */
	protected function filterAssignmentsForRound($reviewAssignments, $roundId, $roundNum) {
		$items = [];
		foreach ($reviewAssignments as $ra) {
			if (($roundId > 0 && (int) $ra['reviewRoundId'] === $roundId) || ($roundId === 0 && (int) $ra['round'] === $roundNum)) {
				$items[] = $ra;
			}
		}
		return $items;
	}

	/**
	 * Summarize active/completed reviews for a round and record privacy-safe public log entries.
	 * Never records reviewer names, comments, or recommendations.
	 *
	 * @param int $submissionId
	 * @param array $roundAssignments
	 * @param int $roundNum
	 * @return array
	 */
	protected function summarizeReviewAssignments($submissionId, $roundAssignments, $roundNum) {
		$assignedCount = 0;
		$completedCount = 0;
		$firstAssignedAt = null;
		$completedDates = [];

		foreach ($roundAssignments as $ra) {
			if ((int) $ra['declined'] === 1 || (int) $ra['cancelled'] === 1) {
				continue;
			}
			$assignedCount++;
			if ($ra['dateAssigned'] && ($firstAssignedAt === null || $ra['dateAssigned'] < $firstAssignedAt)) {
				$firstAssignedAt = $ra['dateAssigned'];
			}
			if (!empty($ra['dateCompleted'])) {
				$completedCount++;
				$completedDates[] = [
					'reviewId' => $ra['reviewId'],
					'dateCompleted' => $ra['dateCompleted'],
				];
			}
		}

		if ($firstAssignedAt) {
			$this->activityLogDao->recordEvent(
				$submissionId,
				'review_started',
				'round_started:' . $roundNum,
				'plugins.generic.priorityDashboard.log.reviewStarted',
				['round' => $roundNum],
				$firstAssignedAt
			);
		}

		usort($completedDates, function ($a, $b) {
			return strcmp($a['dateCompleted'], $b['dateCompleted']);
		});

		foreach ($completedDates as $idx => $comp) {
			$seq = $idx + 1;
			$this->activityLogDao->recordEvent(
				$submissionId,
				'review_completed',
				'review_done:' . $comp['reviewId'],
				'plugins.generic.priorityDashboard.log.reviewReceived',
				['index' => $seq, 'round' => $roundNum],
				$comp['dateCompleted']
			);
		}

		return [
			'assignedCount' => $assignedCount,
			'completedCount' => $completedCount,
			'firstAssignedAt' => $firstAssignedAt,
		];
	}

	/**
	 * Filter editorial decisions belonging to a specific review round and stage.
	 *
	 * @param array $decisions
	 * @param int $roundId
	 * @param int $roundNum
	 * @param int $stageId
	 * @return array
	 */
	protected function filterDecisionsForRound($decisions, $roundId, $roundNum, $stageId) {
		$items = [];
		foreach ($decisions as $d) {
			if ((int) $d['stageId'] !== (int) $stageId) {
				continue;
			}
			if (($roundId > 0 && (int) $d['reviewRoundId'] === $roundId) || ((int) $d['round'] === $roundNum)) {
				$items[] = $d;
			}
		}
		return $items;
	}

	/**
	 * Determine the SLA start timestamp for a review round.
	 *
	 * @param int $roundNum
	 * @param array $roundStats
	 * @param array $decisions
	 * @param array $submissionFiles
	 * @param string|null $initialCompletedAt
	 * @param string $dateSubmitted
	 * @param int|null $submissionId
	 * @param int|null $contextId
	 * @return string|null
	 */
	protected function determineRoundStartDate(
		$roundNum,
		$roundStats,
		$decisions,
		$submissionFiles,
		$initialCompletedAt,
		$dateSubmitted,
		$submissionId = null,
		$contextId = null
	) {
		if ($roundNum === 1) {
			if (!empty($roundStats['firstAssignedAt'])) {
				return $roundStats['firstAssignedAt'];
			}
			$sendToReview = $this->findDecisionByTypes($decisions, [self::OJS_DECISION_EXTERNAL_REVIEW]);
			if ($sendToReview) {
				return $sendToReview['dateDecided'];
			}
			return $initialCompletedAt ?: $dateSubmitted;
		}

		// Round 2+: starts when author revision is received and new round created
		$prevRoundDecision = null;
		foreach ($decisions as $d) {
			if (
				(int) $d['round'] === ($roundNum - 1)
				&& in_array((int) $d['decision'], [
					self::OJS_DECISION_RESUBMIT,
					self::OJS_DECISION_PENDING_REVISIONS,
					self::OJS_DECISION_NEW_ROUND,
				], true)
			) {
				$prevRoundDecision = $d;
			}
		}

		if ($prevRoundDecision) {
			$revFile = $this->findAuthorFileAfter(
				$submissionFiles,
				$prevRoundDecision['dateDecided'],
				[
					self::OJS_FILE_REVIEW_REVISION,
					self::OJS_FILE_INTERNAL_REVIEW_REVISION,
				],
				null,
				$submissionId,
				$contextId
			);
			if ($revFile) {
				return $revFile['updatedAt'];
			}
			if (!empty($roundStats['firstAssignedAt'])) {
				return $roundStats['firstAssignedAt'];
			}
			return $prevRoundDecision['dateDecided'];
		}

		return $roundStats['firstAssignedAt'] ?: ($initialCompletedAt ?: $dateSubmitted);
	}

	/**
	 * Infer a review round completion timestamp when transitioned manually without a recorded decision.
	 *
	 * @param array $decisions
	 * @param object $subRow
	 * @param string|null $roundStartAt
	 * @param string $now
	 * @return string
	 */
	protected function inferRoundManualEndDate($decisions, $subRow, $roundStartAt, $now) {
		foreach ($decisions as $d) {
			if ($roundStartAt && $d['dateDecided'] >= $roundStartAt && (int) $d['stageId'] >= self::OJS_STAGE_EDITING) {
				return $d['dateDecided'];
			}
		}
		return $subRow->last_modified ?: $now;
	}

	/**
	 * Record a sanitized public activity log entry for an editorial decision.
	 *
	 * @param int $submissionId
	 * @param array $dec
	 * @return void
	 */
	protected function recordDecisionActivity($submissionId, $dec) {
		$code = (int) $dec['decision'];
		$sourceKey = 'decision:' . (int) $dec['editDecisionId'];
		$round = max(1, (int) $dec['round']);

		switch ($code) {
			case self::OJS_DECISION_EXTERNAL_REVIEW:
				$this->activityLogDao->recordEvent(
					$submissionId,
					'decision_send_to_review',
					$sourceKey,
					'plugins.generic.priorityDashboard.log.sentToReview',
					[],
					$dec['dateDecided']
				);
				break;
			case self::OJS_DECISION_PENDING_REVISIONS:
			case self::OJS_DECISION_RESUBMIT:
				$this->activityLogDao->recordEvent(
					$submissionId,
					'decision_revisions_requested',
					$sourceKey,
					'plugins.generic.priorityDashboard.log.revisionsRequested',
					['round' => $round],
					$dec['dateDecided']
				);
				break;
			case self::OJS_DECISION_NEW_ROUND:
				$this->activityLogDao->recordEvent(
					$submissionId,
					'decision_new_round',
					$sourceKey,
					'plugins.generic.priorityDashboard.log.newReviewRoundOpened',
					['round' => $round + 1],
					$dec['dateDecided']
				);
				break;
			case self::OJS_DECISION_ACCEPT:
				$this->activityLogDao->recordEvent(
					$submissionId,
					'decision_accepted',
					$sourceKey,
					'plugins.generic.priorityDashboard.log.acceptedForCopyediting',
					[],
					$dec['dateDecided']
				);
				break;
			case self::OJS_DECISION_SEND_TO_PRODUCTION:
				$this->activityLogDao->recordEvent(
					$submissionId,
					'decision_send_to_production',
					$sourceKey,
					'plugins.generic.priorityDashboard.log.sentToProduction',
					[],
					$dec['dateDecided']
				);
				break;
			case self::OJS_DECISION_DECLINE:
			case self::OJS_DECISION_INITIAL_DECLINE:
				$this->activityLogDao->recordEvent(
					$submissionId,
					'decision_declined',
					$sourceKey,
					'plugins.generic.priorityDashboard.log.articleDeclined',
					[],
					$dec['dateDecided']
				);
				break;
		}
	}

	/**
	 * Persist a synchronized stage SLA evaluation into priority_stage_log.
	 *
	 * @param int $submissionId
	 * @param string $stageKey
	 * @param int $round
	 * @param int $subRound
	 * @param string|null $startedAt
	 * @param string|null $completedAt
	 * @param string|null $pausedSince
	 * @param int $pausedDays
	 * @param int $targetDays
	 * @param string $dayType
	 * @param array $eval
	 * @param bool $isManual
	 * @return PriorityStageLog
	 */
	protected function persistStageLog(
		$submissionId,
		$stageKey,
		$round,
		$subRound,
		$startedAt,
		$completedAt,
		$pausedSince,
		$pausedDays,
		$targetDays,
		$dayType,
		$eval,
		$isManual
	) {
		$log = $this->stageLogDao->newDataObject();
		$log->setSubmissionId($submissionId);
		$log->setStageKey($stageKey);
		$log->setRound($round);
		$log->setSubRound($subRound);
		$log->setStartedAt($startedAt);
		$log->setDueAt($eval['dueAt']);
		$log->setCompletedAt($completedAt);
		$log->setPausedSince($pausedSince);
		$log->setPausedDays($pausedSince ? $pausedDays : $eval['pausedDays']);
		$log->setNetDays($eval['netDays']);
		$log->setTargetDays($targetDays);
		$log->setDayType($dayType);
		$log->setSlaStatus($eval['slaStatus']);
		$log->setIsManualTransition($isManual);

		return $this->stageLogDao->saveObject($log);
	}

	/**
	 * Build a structured timeline entry from a persisted stage log and SLA evaluation.
	 *
	 * @param PriorityStageLog $stageLog
	 * @param array $eval
	 * @param array $cfg
	 * @param bool $isCurrent
	 * @param array|null $reviewStats
	 * @return array
	 */
	protected function buildTimelineItem($stageLog, $eval, $cfg, $isCurrent, $reviewStats = null) {
		$stageKey = $stageLog->getStageKey();
		$round = $stageLog->getRound();
		$subRound = $stageLog->getSubRound();

		return [
			'stageLogId' => $stageLog->getId(),
			'stageKey' => $stageKey,
			'round' => $round,
			'subRound' => $subRound,
			'hasSla' => (bool) $cfg['hasSla'],
			'minDays' => (int) $cfg['minDays'],
			'targetDays' => (int) $cfg['targetDays'],
			'dayType' => $cfg['dayType'],
			'startedAt' => $stageLog->getStartedAt(),
			'dueAt' => $eval['dueAt'],
			'completedAt' => $stageLog->getCompletedAt(),
			'pausedSince' => $stageLog->getPausedSince(),
			'pausedDays' => $eval['pausedDays'],
			'netDays' => $eval['netDays'],
			'currentDayNumber' => $eval['currentDayNumber'],
			'remainingDays' => $eval['remainingDays'],
			'overdueDays' => $eval['overdueDays'],
			'slaStatus' => $eval['slaStatus'],
			'isCompliant' => $eval['isCompliant'],
			'isCurrent' => (bool) $isCurrent,
			'isCompleted' => ($stageLog->getCompletedAt() !== null),
			'reviewStats' => $reviewStats,
			'managerStatusLocaleKey' => $this->slaService->getManagerStatusLocaleKey($eval['slaStatus'], false),
			'reportStatusLocaleKey' => $this->slaService->getManagerStatusLocaleKey($eval['slaStatus'], true),
			'authorStatusLocaleKey' => $this->slaService->getAuthorStatusLocaleKey($eval['slaStatus']),
		];
	}

	/**
	 * Build a placeholder timeline entry for an upcoming (not yet reached) editorial stage.
	 *
	 * @param string $stageKey
	 * @param array $cfg
	 * @return array
	 */
	protected function buildPendingTimelineItem($stageKey, $cfg) {
		return [
			'stageLogId' => null,
			'stageKey' => $stageKey,
			'round' => 0,
			'subRound' => 0,
			'hasSla' => (bool) $cfg['hasSla'],
			'minDays' => (int) $cfg['minDays'],
			'targetDays' => (int) $cfg['targetDays'],
			'dayType' => $cfg['dayType'],
			'startedAt' => null,
			'dueAt' => null,
			'completedAt' => null,
			'pausedSince' => null,
			'pausedDays' => 0,
			'netDays' => 0,
			'currentDayNumber' => 0,
			'remainingDays' => null,
			'overdueDays' => 0,
			'slaStatus' => PriorityConstants::SLA_STATUS_PENDING,
			'isCompliant' => true,
			'isCurrent' => false,
			'isCompleted' => false,
			'reviewStats' => null,
			'managerStatusLocaleKey' => $this->slaService->getManagerStatusLocaleKey(PriorityConstants::SLA_STATUS_PENDING, false),
			'reportStatusLocaleKey' => $this->slaService->getManagerStatusLocaleKey(PriorityConstants::SLA_STATUS_PENDING, true),
			'authorStatusLocaleKey' => $this->slaService->getAuthorStatusLocaleKey(PriorityConstants::SLA_STATUS_PENDING),
		];
	}

	/**
	 * Resolve the single active/current stage item from the full stage timeline.
	 *
	 * @param array $stageTimeline
	 * @param bool $isPublished
	 * @param bool $isDeclined
	 * @param int $stageId
	 * @return array|null
	 */
	protected function resolveCurrentStageItem($stageTimeline, $isPublished, $isDeclined, $stageId = 1) {
		if ($isPublished) {
			return [
				'stageLogId' => null,
				'stageKey' => PriorityConstants::STAGE_PUBLISHED,
				'round' => 0,
				'subRound' => 0,
				'slaStatus' => PriorityConstants::SLA_STATUS_COMPLETED,
				'dueAt' => null,
				'overdueDays' => 0,
				'currentDayNumber' => 0,
				'targetDays' => 0,
				'dayType' => PriorityConstants::DAY_TYPE_WORKING,
				'managerStatusLocaleKey' => 'plugins.generic.priorityDashboard.status.completed',
				'authorStatusLocaleKey' => 'plugins.generic.priorityDashboard.authorStatus.completed',
			];
		}

		if ($isDeclined) {
			$declinedStageKey = PriorityConstants::STAGE_INITIAL_SCREENING;
			$declinedRound = 0;
			if ($stageId === self::OJS_STAGE_INTERNAL_REVIEW || $stageId === self::OJS_STAGE_EXTERNAL_REVIEW) {
				$declinedStageKey = PriorityConstants::STAGE_REVIEW;
			} elseif ($stageId === self::OJS_STAGE_EDITING) {
				$declinedStageKey = PriorityConstants::STAGE_COPYEDITING;
			} elseif ($stageId === self::OJS_STAGE_PRODUCTION) {
				$declinedStageKey = PriorityConstants::STAGE_PRODUCTION;
			}
			foreach (array_reverse($stageTimeline) as $item) {
				if (!empty($item['startedAt'])) {
					$declinedStageKey = $item['stageKey'];
					$declinedRound = (int) ($item['round'] ?? 0);
					break;
				}
			}

			return [
				'stageLogId' => null,
				'stageKey' => $declinedStageKey,
				'round' => $declinedRound,
				'subRound' => 0,
				'slaStatus' => PriorityConstants::SLA_STATUS_COMPLETED,
				'dueAt' => null,
				'overdueDays' => 0,
				'currentDayNumber' => 0,
				'targetDays' => 0,
				'dayType' => PriorityConstants::DAY_TYPE_WORKING,
				'managerStatusLocaleKey' => 'plugins.generic.priorityDashboard.status.declined',
				'authorStatusLocaleKey' => 'plugins.generic.priorityDashboard.authorStatus.declined',
			];
		}

		foreach (array_reverse($stageTimeline) as $item) {
			if (!empty($item['isCurrent'])) {
				return $item;
			}
		}

		return $stageTimeline[0] ?? null;
	}

	/**
	 * Build the 6-step visual workflow stepper state for the Author Portal.
	 *
	 * @param object $subRow
	 * @param bool $inOrPastReview
	 * @param bool $inOrPastCopyediting
	 * @param bool $inOrPastProduction
	 * @param bool $isPublished
	 * @param bool $isDeclined
	 * @return array
	 */
	protected function buildStepper($subRow, $inOrPastReview, $inOrPastCopyediting, $inOrPastProduction, $isPublished, $isDeclined) {
		$stageId = (int) $subRow->stage_id;
		$steps = [
			PriorityConstants::STAGE_SUBMISSION => 'completed',
			PriorityConstants::STAGE_INITIAL_SCREENING => 'pending',
			PriorityConstants::STAGE_REVIEW => 'pending',
			PriorityConstants::STAGE_COPYEDITING => 'pending',
			PriorityConstants::STAGE_PRODUCTION => 'pending',
			PriorityConstants::STAGE_PUBLISHED => 'pending',
		];

		if ($isPublished) {
			foreach (array_keys($steps) as $k) {
				$steps[$k] = 'completed';
			}
			return $steps;
		}

		if ($isDeclined) {
			$steps[PriorityConstants::STAGE_INITIAL_SCREENING] = ($stageId === self::OJS_STAGE_SUBMISSION) ? 'current' : 'completed';
			if ($inOrPastReview) {
				$steps[PriorityConstants::STAGE_REVIEW] = 'current';
			}
			return $steps;
		}

		if ($stageId === self::OJS_STAGE_SUBMISSION) {
			$steps[PriorityConstants::STAGE_INITIAL_SCREENING] = 'current';
		} elseif ($stageId === self::OJS_STAGE_INTERNAL_REVIEW || $stageId === self::OJS_STAGE_EXTERNAL_REVIEW) {
			$steps[PriorityConstants::STAGE_INITIAL_SCREENING] = 'completed';
			$steps[PriorityConstants::STAGE_REVIEW] = 'current';
		} elseif ($stageId === self::OJS_STAGE_EDITING) {
			$steps[PriorityConstants::STAGE_INITIAL_SCREENING] = 'completed';
			$steps[PriorityConstants::STAGE_REVIEW] = $inOrPastReview ? 'completed' : 'skipped';
			$steps[PriorityConstants::STAGE_COPYEDITING] = 'current';
		} elseif ($stageId === self::OJS_STAGE_PRODUCTION) {
			$steps[PriorityConstants::STAGE_INITIAL_SCREENING] = 'completed';
			$steps[PriorityConstants::STAGE_REVIEW] = $inOrPastReview ? 'completed' : 'skipped';
			$steps[PriorityConstants::STAGE_COPYEDITING] = $inOrPastCopyediting ? 'completed' : 'skipped';
			$steps[PriorityConstants::STAGE_PRODUCTION] = 'current';
		}

		return $steps;
	}

	/**
	 * Format persisted activity log records into localized chronological public entries.
	 * Resolves stageKey dynamically so switching language reflects the active locale immediately.
	 *
	 * @param PriorityActivityLog[] $activityLogObjects
	 * @param string|null $locale
	 * @return array
	 */
	protected function formatActivityLogs($activityLogObjects, $locale = null) {
		$items = [];
		foreach ($activityLogObjects as $logObj) {
			$params = $logObj->getMessageParams();
			if (!empty($params['stageKey']) && empty($params['stage'])) {
				$params['stage'] = $this->translateStageName($params['stageKey'], $locale);
			}
			$items[] = [
				'activityLogId' => $logObj->getId(),
				'eventType' => $logObj->getEventType(),
				'messageKey' => $logObj->getMessageKey(),
				'messageParams' => $params,
				'occurredAt' => $logObj->getOccurredAt(),
				'translatedMessage' => $this->translateSafe($logObj->getMessageKey(), $params, $locale),
			];
		}
		return $items;
	}

	/**
	 * Translate a stage key into its localized display label.
	 *
	 * @param string $stageKey
	 * @param string|null $locale
	 * @return string
	 */
	protected function translateStageName($stageKey, $locale = null) {
		return $this->translateSafe('plugins.generic.priorityDashboard.stage.' . $stageKey, [], $locale);
	}

	/**
	 * Safely translate a locale key using OJS localization with optional explicit locale override.
	 *
	 * @param string $key
	 * @param array $params
	 * @param string|null $locale
	 * @return string
	 */
	protected function translateSafe($key, $params = [], $locale = null) {
		if (class_exists('AppLocale') && method_exists('AppLocale', 'translate')) {
			return AppLocale::translate($key, $params, $locale);
		}
		if (function_exists('__')) {
			return __($key, $params, $locale);
		}
		return $key;
	}

	/**
	 * Detect the current OJS locale, falling back to en_US.
	 *
	 * @return string
	 */
	protected function detectLocale() {
		if (class_exists('AppLocale')) {
			return AppLocale::getLocale();
		}
		return 'en_US';
	}
}
