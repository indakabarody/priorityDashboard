<?php

/**
 * @file plugins/generic/priorityDashboard/classes/services/PriorityNotificationService.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityNotificationService
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Handles correspondent link emails, enrollment notifications,
 * active dashboard reminder alerts, lightweight header badge counting,
 * and consolidated daily Journal Manager digests with missed-task catch-up logic.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityNotificationService {
	/** @var PriorityArticleDAO */
	protected $articleDao;

	/** @var PriorityReminderDAO */
	protected $reminderDao;

	/** @var PriorityAccessDAO */
	protected $accessDao;

	/** @var PriorityHolidayDAO */
	protected $holidayDao;

	/** @var PriorityWorkflowSynchronizer */
	protected $synchronizer;

	/** @var PriorityCalendarService */
	protected $calendarService;

	/** @var callable|null Optional custom mail transport callback for testing */
	protected $mailTransport;

	/** @var PrioritySlaConfigDAO|null */
	protected $slaConfigDao;

	/** @var PriorityStageLogDAO|null */
	protected $stageLogDao;

	/**
	 * Constructor.
	 *
	 * @param PriorityArticleDAO $articleDao
	 * @param PriorityReminderDAO $reminderDao
	 * @param PriorityAccessDAO $accessDao
	 * @param PriorityHolidayDAO $holidayDao
	 * @param PriorityWorkflowSynchronizer $synchronizer
	 * @param PriorityCalendarService $calendarService
	 * @param callable|null $mailTransport
	 * @param PrioritySlaConfigDAO|null $slaConfigDao
	 * @param PriorityStageLogDAO|null $stageLogDao
	 */
	public function __construct(
		$articleDao,
		$reminderDao,
		$accessDao,
		$holidayDao,
		$synchronizer,
		$calendarService,
		$mailTransport = null,
		$slaConfigDao = null,
		$stageLogDao = null
	) {
		$this->articleDao = $articleDao;
		$this->reminderDao = $reminderDao;
		$this->accessDao = $accessDao;
		$this->holidayDao = $holidayDao;
		$this->synchronizer = $synchronizer;
		$this->calendarService = $calendarService;
		$this->mailTransport = $mailTransport;
		$this->slaConfigDao = $slaConfigDao;
		$this->stageLogDao = $stageLogDao;
	}

	/**
	 * Send the Priority tracking link email to the article's correspondent email.
	 *
	 * @param array $snapshot Synchronized article snapshot
	 * @param string $trackingUrl Public token URL
	 * @return bool
	 */
	public function sendAuthorTrackingLinkEmail($snapshot, $trackingUrl) {
		$recipientEmail = $snapshot['correspondentEmail'] ?? null;
		if (empty($recipientEmail) || !filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
			return false;
		}

		$recipientName = $snapshot['correspondentName'] ?: $recipientEmail;
		$subject = $this->translate('plugins.generic.priorityDashboard.email.authorLink.subject', [
			'submissionId' => $snapshot['submissionId'],
		]);
		$body = $this->translate('plugins.generic.priorityDashboard.email.authorLink.body', [
			'correspondentName' => $recipientName,
			'articleTitle' => $snapshot['articleTitle'],
			'journalName' => $snapshot['journalName'],
			'trackingUrl' => $trackingUrl,
		]);

		return $this->deliverEmail(
			$recipientEmail,
			$recipientName,
			$subject,
			$body,
			$snapshot['journalContactEmail'] ?? null,
			$snapshot['journalName'] ?? ''
		);
	}

	/**
	 * Notify assigned users on the journal when a new article is enrolled as Priority.
	 *
	 * @param array $snapshot
	 * @param string $dashboardUrl
	 * @param string|null $now
	 * @return int Number of recipients notified
	 */
	public function notifyAssignedUsersOnEnrollment($snapshot, $dashboardUrl, $now = null) {
		$contextId = (int) $snapshot['contextId'];
		$submissionId = (int) $snapshot['submissionId'];
		$userIds = $this->accessDao->getAssignedUserIdsByContext($contextId);
		if (empty($userIds)) {
			return 0;
		}

		$refDate = date('Y-m-d', $now ? strtotime($now) : time());
		$sentCount = 0;

		foreach ($userIds as $userId) {
			$userRow = $this->fetchUserContact($userId);
			if (!$userRow || empty($userRow['email'])) {
				continue;
			}
			if ($this->reminderDao->hasBeenSent($submissionId, null, PriorityConstants::REMINDER_ENROLLMENT, $refDate, $userId)) {
				continue;
			}

			$subject = $this->translate('plugins.generic.priorityDashboard.email.enrolledNotify.subject', [
				'submissionId' => $submissionId,
				'journalName' => $snapshot['journalName'],
			]);
			$body = $this->translate('plugins.generic.priorityDashboard.email.enrolledNotify.body', [
				'recipientName' => $userRow['fullName'],
				'submissionId' => $submissionId,
				'articleTitle' => $snapshot['articleTitle'],
				'journalName' => $snapshot['journalName'],
				'dashboardUrl' => $dashboardUrl,
			]);

			if ($this->deliverEmail($userRow['email'], $userRow['fullName'], $subject, $body)) {
				$rem = $this->reminderDao->newDataObject();
				$rem->setContextId($contextId);
				$rem->setSubmissionId($submissionId);
				$rem->setStageLogId(null);
				$rem->setReminderType(PriorityConstants::REMINDER_ENROLLMENT);
				$rem->setReferenceDate($refDate);
				$rem->setSentToUserId($userId);
				$rem->setSentAt($now ?: date('Y-m-d H:i:s'));
				$this->reminderDao->insertObject($rem);
				$sentCount++;
			}
		}

		return $sentCount;
	}

	/**
	 * Collect active dashboard alert banners for authorized contexts.
	 * Respects Journal Manager action acknowledgements on overdue stages and per-cycle Turnitin reminders.
	 *
	 * @param array $snapshots List of synchronized article snapshots
	 * @return array{alerts: array, unacknowledgedCount: int}
	 */
	public function collectDashboardAlerts($snapshots) {
		$alerts = [];
		$unacknowledgedCount = 0;

		foreach ($snapshots as $snap) {
			if ($snap['isPublished'] || $snap['isDeclined']) {
				continue;
			}
			$submissionId = (int) $snap['submissionId'];
			$current = $snap['currentStage'];

			// 1. Overdue stage alert
			if ($current && $current['slaStatus'] === PriorityConstants::SLA_STATUS_OVERDUE) {
				$ack = $this->reminderDao->getAcknowledgedAction(
					$submissionId,
					$current['stageLogId'] ?? null,
					PriorityConstants::REMINDER_OVERDUE
				);
				if (!$ack) {
					$unacknowledgedCount++;
				}
				$alerts[] = [
					'type' => PriorityConstants::REMINDER_OVERDUE,
					'severity' => 'danger',
					'submissionId' => $submissionId,
					'contextId' => $snap['contextId'],
					'journalName' => $snap['journalName'],
					'stageLogId' => $current['stageLogId'] ?? null,
					'stageKey' => $current['stageKey'],
					'round' => $current['round'] ?? 0,
					'overdueDays' => $current['overdueDays'] ?? 1,
					'dueAt' => $current['dueAt'] ?? null,
					'acknowledged' => $ack !== null,
					'actionNote' => $ack ? $ack->getActionNote() : null,
				];
			}

			// 2. Approaching deadline alert
			if ($current && $current['slaStatus'] === PriorityConstants::SLA_STATUS_APPROACHING) {
				$ack = $this->reminderDao->getAcknowledgedAction(
					$submissionId,
					$current['stageLogId'] ?? null,
					PriorityConstants::REMINDER_APPROACHING
				);
				if (!$ack) {
					$unacknowledgedCount++;
				}
				$alerts[] = [
					'type' => PriorityConstants::REMINDER_APPROACHING,
					'severity' => 'warning',
					'submissionId' => $submissionId,
					'contextId' => $snap['contextId'],
					'journalName' => $snap['journalName'],
					'stageLogId' => $current['stageLogId'] ?? null,
					'stageKey' => $current['stageKey'],
					'round' => $current['round'] ?? 0,
					'remainingDays' => $current['remainingDays'] ?? 0,
					'dueAt' => $current['dueAt'] ?? null,
					'acknowledged' => $ack !== null,
					'actionNote' => $ack ? $ack->getActionNote() : null,
				];
			}

			// 3. Initial screening Turnitin 3-working-day repeating re-check alert
			if (!empty($snap['turnitinRecheck']['isDue'])) {
				$ack = $this->reminderDao->getAcknowledgedAction(
					$submissionId,
					$current['stageLogId'] ?? null,
					PriorityConstants::REMINDER_TURNITIN_RECHECK
				);
				$milestoneAnchor = $snap['turnitinRecheck']['cycleMilestoneDate']
					?? ($snap['turnitinRecheck']['revisionReceivedAt'] ?? null);
				$ackStillValid = $ack
					&& $milestoneAnchor
					&& strtotime($ack->getAcknowledgedAt()) >= strtotime($milestoneAnchor);
				if (!$ackStillValid) {
					$unacknowledgedCount++;
				}
				$alerts[] = [
					'type' => PriorityConstants::REMINDER_TURNITIN_RECHECK,
					'severity' => 'info',
					'submissionId' => $submissionId,
					'contextId' => $snap['contextId'],
					'journalName' => $snap['journalName'],
					'stageLogId' => $current['stageLogId'] ?? null,
					'stageKey' => PriorityConstants::STAGE_INITIAL_SCREENING,
					'round' => 0,
					'daysSinceRevision' => $snap['turnitinRecheck']['daysSinceRevision'],
					'dueAt' => null,
					'acknowledged' => $ackStillValid,
					'actionNote' => $ackStillValid ? $ack->getActionNote() : null,
				];
			}
		}

		return [
			'alerts' => $alerts,
			'unacknowledgedCount' => $unacknowledgedCount,
		];
	}

	/**
	 * Lightweight, read-only unacknowledged alert counter for the OJS backend header badge.
	 * Avoids performing heavy write-synchronization across all Priority articles on every backend page click.
	 *
	 * @param int $contextId
	 * @param string|null $now
	 * @return int
	 */
	public function countUnacknowledgedAlertsForContext($contextId, $now = null) {
		$contextId = (int) $contextId;
		$articles = $this->articleDao->getMany([$contextId], ['isActive' => 1]);
		if (empty($articles)) {
			return 0;
		}

		$nowStr = $now ?: date('Y-m-d H:i:s');
		$todayDate = date('Y-m-d', strtotime($nowStr));
		$holidayMap = $this->holidayDao->getHolidayMap($contextId);
		$workingDays = $this->getWorkingDaysForContext($contextId);
		$threshold = $this->getApproachingThresholdForContext($contextId);

		$activeArticles = [];
		$submissionIds = [];
		foreach ($articles as $art) {
			if ($art->getCompletedAt()) {
				continue;
			}
			$subId = $art->getSubmissionId();
			$activeArticles[$subId] = $art;
			$submissionIds[] = $subId;
		}

		if (empty($submissionIds)) {
			return 0;
		}

		// Load latest uncompleted stage logs in a single query
		$latestStageBySubmission = [];
		if ($this->stageLogDao) {
			foreach ($this->stageLogDao->getActiveBySubmissionIds($submissionIds) as $log) {
				$subId = $log->getSubmissionId();
				if (!isset($latestStageBySubmission[$subId])) {
					$latestStageBySubmission[$subId] = $log;
				}
			}
		}

		$count = 0;
		foreach ($activeArticles as $subId => $art) {
			$stageLog = $latestStageBySubmission[$subId] ?? null;
			$stageLogId = $stageLog ? $stageLog->getId() : null;

			if ($stageLog && !$stageLog->getPausedSince() && $stageLog->getDueAt()) {
				$dayType = $stageLog->getDayType() ?: PriorityConstants::DAY_TYPE_WORKING;
				$dueAt = $stageLog->getDueAt();
				$dueDate = date('Y-m-d', strtotime($dueAt));

				if ($todayDate > $dueDate) {
					if (!$this->reminderDao->getAcknowledgedAction($subId, $stageLogId, PriorityConstants::REMINDER_OVERDUE)) {
						$count++;
					}
				} else {
					$remaining = $this->calendarService->countDaysBetween($nowStr, $dueAt, $dayType, $holidayMap, $workingDays);
					if ($remaining <= $threshold) {
						if (!$this->reminderDao->getAcknowledgedAction($subId, $stageLogId, PriorityConstants::REMINDER_APPROACHING)) {
							$count++;
						}
					}
				}
			}

			// Check repeating 3-working-day Turnitin re-check reminder
			$revReceivedAt = $art->getTurnitinRevisionReceivedAt();
			if (
				$revReceivedAt
				&& !$art->getIsTurnitinWaiting()
				&& (!$stageLog || $stageLog->getStageKey() === PriorityConstants::STAGE_INITIAL_SCREENING)
			) {
				$daysElapsed = max(0, $this->calendarService->countDaysBetween(
					$revReceivedAt,
					$nowStr,
					PriorityConstants::DAY_TYPE_WORKING,
					$holidayMap,
					$workingDays
				));
				$interval = PriorityConstants::DEFAULT_TURNITIN_RECHECK_DAYS;
				$cycleIndex = intdiv($daysElapsed, $interval);
				if ($cycleIndex >= 1) {
					$milestone = $this->calendarService->addDays(
						$revReceivedAt,
						$cycleIndex * $interval,
						PriorityConstants::DAY_TYPE_WORKING,
						$holidayMap,
						$workingDays
					);
					$ack = $this->reminderDao->getAcknowledgedAction($subId, $stageLogId, PriorityConstants::REMINDER_TURNITIN_RECHECK);
					if (!$ack || strtotime($ack->getAcknowledgedAt()) < strtotime(date('Y-m-d', strtotime($milestone)))) {
						$count++;
					}
				}
			}
		}

		return $count;
	}

	/**
	 * Process scheduled reminders and send consolidated daily Journal Manager digests.
	 * Includes missed-task catch-up and per-journal approaching thresholds and journal-scoped URLs.
	 *
	 * @param int[] $enabledContextIds
	 * @param string|null $baseDashboardUrl Optional fixed dashboard URL override; if null, builds journal-scoped URL
	 * @param string|null $lastRunDate Optional YYYY-MM-DD of previous scheduled execution
	 * @param string|null $now Optional reference datetime
	 * @return array{digestsSent: int, remindersLogged: int, effectiveWorkingDate: string|null}
	 */
	public function dispatchScheduledDigests($enabledContextIds, $baseDashboardUrl = null, $lastRunDate = null, $now = null) {
		if (empty($enabledContextIds)) {
			return ['digestsSent' => 0, 'remindersLogged' => 0, 'effectiveWorkingDate' => null];
		}

		$nowStr = $now ?: date('Y-m-d H:i:s');
		$todayDate = date('Y-m-d', strtotime($nowStr));
		$articles = $this->articleDao->getMany($enabledContextIds, ['isActive' => 1]);

		// Group actionable items per assigned user across their assigned journals
		$userDigestBuckets = [];
		$userPrimaryJournalPath = [];
		$latestEffectiveDate = null;

		foreach ($articles as $article) {
			$contextId = $article->getContextId();
			$contextHolidays = $this->holidayDao->getHolidayMap($contextId);
			$contextWorkingDays = $this->getWorkingDaysForContext($contextId);
			$contextThreshold = $this->getApproachingThresholdForContext($contextId);

			// Determine effective working date per journal (today if working day, or latest missed working day)
			$effectiveWorkingDate = null;
			if ($this->calendarService->isWorkingDay($todayDate, $contextHolidays, $contextWorkingDays)) {
				$effectiveWorkingDate = $todayDate;
			} elseif ($lastRunDate) {
				$missedDates = $this->calendarService->getWorkingDatesInRange(
					date('Y-m-d', strtotime('+1 day', strtotime($lastRunDate))),
					$todayDate,
					$contextHolidays,
					$contextWorkingDays
				);
				if (!empty($missedDates)) {
					$effectiveWorkingDate = end($missedDates);
				}
			}

			if (!$effectiveWorkingDate) {
				continue;
			}
			if ($latestEffectiveDate === null || $effectiveWorkingDate > $latestEffectiveDate) {
				$latestEffectiveDate = $effectiveWorkingDate;
			}

			$snap = $this->synchronizer->synchronize($article, [
				'now' => $nowStr,
				'workingDays' => $contextWorkingDays,
				'approachingThresholdDays' => $contextThreshold,
			]);
			if (!$snap || $snap['isPublished'] || $snap['isDeclined']) {
				continue;
			}

			$assignedUsers = $this->accessDao->getAssignedUserIdsByContext($contextId);
			if (empty($assignedUsers)) {
				continue;
			}

			$itemsForArticle = $this->extractDigestItemsForArticle($snap, $effectiveWorkingDate);
			if (empty($itemsForArticle)) {
				continue;
			}

			foreach ($assignedUsers as $uid) {
				if (!isset($userPrimaryJournalPath[$uid]) && !empty($snap['journalPath'])) {
					$userPrimaryJournalPath[$uid] = $snap['journalPath'];
				}
				foreach ($itemsForArticle as $item) {
					if ($item['reminderType'] === PriorityConstants::REMINDER_TURNITIN_RECHECK) {
						$milestoneDate = $item['cycleMilestoneDate'] ?? $effectiveWorkingDate;
						if ($this->reminderDao->hasBeenSentOnOrAfter(
							$snap['submissionId'],
							$item['stageLogId'],
							PriorityConstants::REMINDER_TURNITIN_RECHECK,
							$milestoneDate,
							$uid
						)) {
							continue;
						}
					} elseif ($item['reminderType'] !== 'waiting_author_info') {
						if ($this->reminderDao->hasBeenSent(
							$snap['submissionId'],
							$item['stageLogId'],
							$item['reminderType'],
							$effectiveWorkingDate,
							$uid
						)) {
							continue;
						}
					}
					$item['effectiveWorkingDate'] = $effectiveWorkingDate;
					$userDigestBuckets[$uid][] = $item;
				}
			}
		}

		$digestsSent = 0;
		$remindersLogged = 0;
		$digestDate = $latestEffectiveDate ?: $todayDate;

		foreach ($userDigestBuckets as $uid => $items) {
			if (empty($items)) {
				continue;
			}
			$userRow = $this->fetchUserContact($uid);
			if (!$userRow || empty($userRow['email'])) {
				continue;
			}

			$overdueCount = 0;
			$approachingCount = 0;
			$overdueLines = [];
			$approachingLines = [];
			$turnitinLines = [];
			$waitingAuthorLines = [];

			foreach ($items as $it) {
				if ($it['reminderType'] === PriorityConstants::REMINDER_OVERDUE) {
					$overdueCount++;
					$overdueLines[] = sprintf(
						'- [%s] #%d (%s) | %s | %s (+%d)',
						$it['journalName'],
						$it['submissionId'],
						$it['stageLabel'],
						$it['dueDateFormatted'],
						$this->translate('plugins.generic.priorityDashboard.status.overdue'),
						$it['overdueDays']
					);
				} elseif ($it['reminderType'] === PriorityConstants::REMINDER_APPROACHING) {
					$approachingCount++;
					$approachingLines[] = sprintf(
						'- [%s] #%d (%s) | %s | %s',
						$it['journalName'],
						$it['submissionId'],
						$it['stageLabel'],
						$it['dueDateFormatted'],
						$this->translate('plugins.generic.priorityDashboard.status.approaching')
					);
				} elseif ($it['reminderType'] === PriorityConstants::REMINDER_TURNITIN_RECHECK) {
					$turnitinLines[] = sprintf(
						'- [%s] #%d | %s (%d %s)',
						$it['journalName'],
						$it['submissionId'],
						$this->translate('plugins.generic.priorityDashboard.reminder.turnitinRecheckShort'),
						$it['daysSinceRevision'],
						$this->translate('plugins.generic.priorityDashboard.unit.workingDays')
					);
				} elseif ($it['reminderType'] === 'waiting_author_info') {
					$waitingAuthorLines[] = sprintf(
						'- [%s] #%d (%s)',
						$it['journalName'],
						$it['submissionId'],
						$this->translate('plugins.generic.priorityDashboard.status.waitingAuthor')
					);
				}
			}

			// Only send digest when there is at least one actionable reminder (overdue, approaching, or Turnitin re-check)
			$hasActionable = $overdueCount > 0 || $approachingCount > 0 || !empty($turnitinLines);
			if (!$hasActionable) {
				continue;
			}

			$sections = [];
			if (!empty($overdueLines)) {
				$sections[] = '[' . $this->translate('plugins.generic.priorityDashboard.status.overdue') . "]\n" . implode("\n", $overdueLines);
			}
			if (!empty($approachingLines)) {
				$sections[] = '[' . $this->translate('plugins.generic.priorityDashboard.status.approaching') . "]\n" . implode("\n", $approachingLines);
			}
			if (!empty($turnitinLines)) {
				$sections[] = '[' . $this->translate('plugins.generic.priorityDashboard.reminder.turnitinRecheckShort') . "]\n" . implode("\n", $turnitinLines);
			}
			if (!empty($waitingAuthorLines)) {
				$sections[] = '[' . $this->translate('plugins.generic.priorityDashboard.status.waitingAuthor') . "]\n" . implode("\n", $waitingAuthorLines);
			}

			$recipientDashboardUrl = $baseDashboardUrl ?: $this->buildJournalDashboardUrl($userPrimaryJournalPath[$uid] ?? 'index');

			$subject = $this->translate('plugins.generic.priorityDashboard.email.dailyDigest.subject', [
				'date' => $digestDate,
				'overdueCount' => $overdueCount,
				'approachingCount' => $approachingCount,
			]);

			$body = $this->translate('plugins.generic.priorityDashboard.email.dailyDigest.body', [
				'recipientName' => $userRow['fullName'],
				'date' => $digestDate,
				'overdueCount' => $overdueCount,
				'approachingCount' => $approachingCount,
				'itemsList' => implode("\n\n", $sections),
				'dashboardUrl' => $recipientDashboardUrl,
			]);

			if ($this->deliverEmail($userRow['email'], $userRow['fullName'], $subject, $body)) {
				$digestsSent++;
				foreach ($items as $it) {
					if ($it['reminderType'] === 'waiting_author_info') {
						continue;
					}
					$rem = $this->reminderDao->newDataObject();
					$rem->setContextId($it['contextId']);
					$rem->setSubmissionId($it['submissionId']);
					$rem->setStageLogId($it['stageLogId']);
					$rem->setReminderType($it['reminderType']);
					$rem->setReferenceDate($it['effectiveWorkingDate'] ?? $digestDate);
					$rem->setSentToUserId($uid);
					$rem->setSentAt($nowStr);
					$this->reminderDao->insertObject($rem);
					$remindersLogged++;
				}
			}
		}

		return [
			'digestsSent' => $digestsSent,
			'remindersLogged' => $remindersLogged,
			'effectiveWorkingDate' => $latestEffectiveDate,
		];
	}

	/**
	 * Extract actionable digest entries for a single synchronized article snapshot.
	 *
	 * @param array $snap
	 * @param string $effectiveWorkingDate
	 * @return array
	 */
	protected function extractDigestItemsForArticle($snap, $effectiveWorkingDate) {
		$items = [];
		$submissionId = (int) $snap['submissionId'];
		$contextId = (int) $snap['contextId'];
		$current = $snap['currentStage'];

		if ($current) {
			$stageLabel = $this->formatStageLabel($current['stageKey'], $current['round'] ?? 0);
			$dueFormatted = !empty($current['dueAt']) ? date('Y-m-d', strtotime($current['dueAt'])) : '-';

			if ($current['slaStatus'] === PriorityConstants::SLA_STATUS_OVERDUE) {
				// Suppress repeating overdue reminder once JM has acknowledged/marked action on this stage
				$ack = $this->reminderDao->getAcknowledgedAction(
					$submissionId,
					$current['stageLogId'] ?? null,
					PriorityConstants::REMINDER_OVERDUE
				);
				if (!$ack) {
					$items[] = [
						'contextId' => $contextId,
						'submissionId' => $submissionId,
						'journalName' => $snap['journalName'],
						'stageLogId' => $current['stageLogId'] ?? null,
						'stageLabel' => $stageLabel,
						'dueDateFormatted' => $dueFormatted,
						'overdueDays' => $current['overdueDays'] ?? 1,
						'reminderType' => PriorityConstants::REMINDER_OVERDUE,
					];
				}
			} elseif ($current['slaStatus'] === PriorityConstants::SLA_STATUS_APPROACHING) {
				$ack = $this->reminderDao->getAcknowledgedAction(
					$submissionId,
					$current['stageLogId'] ?? null,
					PriorityConstants::REMINDER_APPROACHING
				);
				if (!$ack) {
					$items[] = [
						'contextId' => $contextId,
						'submissionId' => $submissionId,
						'journalName' => $snap['journalName'],
						'stageLogId' => $current['stageLogId'] ?? null,
						'stageLabel' => $stageLabel,
						'dueDateFormatted' => $dueFormatted,
						'overdueDays' => 0,
						'reminderType' => PriorityConstants::REMINDER_APPROACHING,
					];
				}
			} elseif ($current['slaStatus'] === PriorityConstants::SLA_STATUS_WAITING_PARTY) {
				$items[] = [
					'contextId' => $contextId,
					'submissionId' => $submissionId,
					'journalName' => $snap['journalName'],
					'stageLogId' => $current['stageLogId'] ?? null,
					'stageLabel' => $stageLabel,
					'dueDateFormatted' => '-',
					'overdueDays' => 0,
					'reminderType' => 'waiting_author_info',
				];
			}
		}

		// Initial screening Turnitin 3-working-day repeating reminder (missed-cron catch-up safe via cycleMilestoneDate)
		if (!empty($snap['turnitinRecheck']['isDue']) && !empty($snap['turnitinRecheck']['cycleMilestoneDate'])) {
			$daysSince = (int) $snap['turnitinRecheck']['daysSinceRevision'];
			$milestoneDate = $snap['turnitinRecheck']['cycleMilestoneDate'];
			$ack = $this->reminderDao->getAcknowledgedAction(
				$submissionId,
				$current['stageLogId'] ?? null,
				PriorityConstants::REMINDER_TURNITIN_RECHECK
			);
			$ackForThisCycle = $ack && strtotime($ack->getAcknowledgedAt()) >= strtotime($milestoneDate);
			if (!$ackForThisCycle) {
				$items[] = [
					'contextId' => $contextId,
					'submissionId' => $submissionId,
					'journalName' => $snap['journalName'],
					'stageLogId' => $current['stageLogId'] ?? null,
					'stageLabel' => $this->formatStageLabel(PriorityConstants::STAGE_INITIAL_SCREENING, 0),
					'dueDateFormatted' => '-',
					'daysSinceRevision' => $daysSince,
					'cycleMilestoneDate' => $milestoneDate,
					'overdueDays' => 0,
					'reminderType' => PriorityConstants::REMINDER_TURNITIN_RECHECK,
				];
			}
		}

		return $items;
	}

	/**
	 * Build a journal-scoped Priority Dashboard URL compatible with <lazy-load>1</lazy-load>,
	 * restful_urls, and per-journal base_url[path] overrides in OJS 3.3 config.inc.php.
	 *
	 * @param string $journalPath
	 * @return string
	 */
	public function buildJournalDashboardUrl($journalPath) {
		$path = trim((string) $journalPath, '/');
		if ($path === '') {
			$path = 'index';
		}

		if (class_exists('Config')) {
			$override = Config::getVar('general', 'base_url[' . $path . ']');
			if (!empty($override)) {
				return rtrim((string) $override, '/') . '/priorityDashboard';
			}
			$baseUrl = rtrim((string) Config::getVar('general', 'base_url'), '/');
			$restful = (bool) Config::getVar('general', 'restful_urls');
			if ($restful) {
				return $baseUrl . '/' . rawurlencode($path) . '/priorityDashboard';
			}
			return $baseUrl . '/index.php/' . rawurlencode($path) . '/priorityDashboard';
		}

		return '/' . rawurlencode($path) . '/priorityDashboard';
	}

	/**
	 * Retrieve configured working days for a journal via shared PrioritySlaConfigDAO.
	 *
	 * @param int $contextId
	 * @return int[]
	 */
	protected function getWorkingDaysForContext($contextId) {
		if ($this->slaConfigDao) {
			return $this->slaConfigDao->getWorkingDaysByContextId($contextId);
		}
		if (class_exists('DAORegistry')) {
			$daos =& DAORegistry::getDAOs();
			if (isset($daos['PrioritySlaConfigDAO'])) {
				return $daos['PrioritySlaConfigDAO']->getWorkingDaysByContextId($contextId);
			}
		}
		return PriorityConstants::DEFAULT_WORKING_DAYS;
	}

	/**
	 * Retrieve configured approaching-deadline threshold for a journal via shared PrioritySlaConfigDAO.
	 *
	 * @param int $contextId
	 * @return int
	 */
	protected function getApproachingThresholdForContext($contextId) {
		if ($this->slaConfigDao) {
			return $this->slaConfigDao->getApproachingThresholdByContextId($contextId);
		}
		if (class_exists('DAORegistry')) {
			$daos =& DAORegistry::getDAOs();
			if (isset($daos['PrioritySlaConfigDAO'])) {
				return $daos['PrioritySlaConfigDAO']->getApproachingThresholdByContextId($contextId);
			}
		}
		return PriorityConstants::DEFAULT_APPROACHING_THRESHOLD_DAYS;
	}

	/**
	 * Fetch user contact details (email, username, and localized full name) by user ID.
	 *
	 * @param int $userId
	 * @return array{userId: int, email: string, username: string, fullName: string}|null
	 */
	protected function fetchUserContact($userId) {
		if (!Capsule::schema()->hasTable('users')) {
			return null;
		}
		$u = Capsule::table('users')->where('user_id', (int) $userId)->first();
		if (!$u) {
			return null;
		}
		$fullName = $u->username;
		if (Capsule::schema()->hasTable('user_settings')) {
			$settings = Capsule::table('user_settings')
				->where('user_id', (int) $userId)
				->whereIn('setting_name', ['givenName', 'familyName'])
				->get();
			$given = '';
			$family = '';
			foreach ($settings as $s) {
				if ($s->setting_name === 'givenName' && $given === '' && $s->setting_value !== '') {
					$given = $s->setting_value;
				} elseif ($s->setting_name === 'familyName' && $family === '' && $s->setting_value !== '') {
					$family = $s->setting_value;
				}
			}
			if (trim($given . ' ' . $family) !== '') {
				$fullName = trim($given . ' ' . $family);
			}
		}

		return [
			'userId' => (int) $u->user_id,
			'email' => trim((string) $u->email),
			'username' => (string) $u->username,
			'fullName' => $fullName,
		];
	}

	/**
	 * Deliver an email using OJS 3.3's native Mail class (or test transport override).
	 * Formats plain-text body into clean HTML for OJS 3.3's HTML-by-default Mail::send()
	 * while preserving plain-text structure for PHPMailer's AltBody.
	 *
	 * @param string $toEmail
	 * @param string $toName
	 * @param string $subject
	 * @param string $body
	 * @param string|null $fromEmail
	 * @param string $fromName
	 * @return bool
	 */
	protected function deliverEmail($toEmail, $toName, $subject, $body, $fromEmail = null, $fromName = '') {
		if (is_callable($this->mailTransport)) {
			return (bool) call_user_func($this->mailTransport, [
				'toEmail' => $toEmail,
				'toName' => $toName,
				'subject' => $subject,
				'body' => $body,
				'fromEmail' => $fromEmail,
				'fromName' => $fromName,
			]);
		}

		if (function_exists('import')) {
			import('lib.pkp.classes.mail.Mail');
		}
		if (class_exists('Mail')) {
			$mail = new Mail();
			$senderEmail = $fromEmail ?: (class_exists('Config') ? Config::getVar('email', 'default_envelope_sender') : null);
			if ($senderEmail) {
				$mail->setFrom($senderEmail, $fromName);
			}
			$mail->addRecipient($toEmail, $toName);
			$mail->setSubject($subject);
			$mail->setBody($this->formatEmailBodyAsHtml($body));
			return (bool) $mail->send();
		}

		return false;
	}

	/**
	 * Convert a plain-text localized email body into safe HTML preserving line breaks and clickable URLs.
	 *
	 * @param string $plainBody
	 * @return string
	 */
	public function formatEmailBodyAsHtml($plainBody) {
		$escaped = htmlspecialchars((string) $plainBody, ENT_QUOTES, 'UTF-8');
		$linked = preg_replace(
			'#(https?://[^\s<>"\']+)#i',
			'<a href="$1">$1</a>',
			$escaped
		);
		$paragraphs = preg_split('/\r?\n\r?\n/', trim($linked));
		$htmlParts = [];
		foreach ($paragraphs as $para) {
			$htmlParts[] = '<p>' . nl2br($para, false) . '</p>';
		}
		return implode("\n", $htmlParts);
	}

	/**
	 * Format a localized stage label, including review round number when applicable.
	 *
	 * @param string $stageKey
	 * @param int $round
	 * @return string
	 */
	protected function formatStageLabel($stageKey, $round = 0) {
		if ($stageKey === PriorityConstants::STAGE_REVIEW && $round > 0) {
			return $this->translate('plugins.generic.priorityDashboard.stage.reviewRound', ['round' => $round]);
		}
		return $this->translate('plugins.generic.priorityDashboard.stage.' . $stageKey);
	}

	/**
	 * Translate a locale key with optional interpolation parameters.
	 *
	 * @param string $key
	 * @param array $params
	 * @return string
	 */
	protected function translate($key, $params = []) {
		if (function_exists('__')) {
			return __($key, $params);
		}
		$out = $key;
		foreach ($params as $k => $v) {
			$out .= ' ' . $k . '=' . $v;
		}
		return $out;
	}
}
