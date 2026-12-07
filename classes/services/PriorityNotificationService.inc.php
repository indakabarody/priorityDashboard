<?php
/**
 * @file classes/services/PriorityNotificationService.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityNotificationService
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Handles correspondent link emails, enrollment notifications,
 * active dashboard reminder alerts, and consolidated daily Journal Manager digests
 * with missed-task catch-up logic.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityNotificationService
{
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

    /**
     * Constructor.
     */
    public function __construct($articleDao, $reminderDao, $accessDao, $holidayDao, $synchronizer, $calendarService, $mailTransport = null)
    {
        $this->articleDao = $articleDao;
        $this->reminderDao = $reminderDao;
        $this->accessDao = $accessDao;
        $this->holidayDao = $holidayDao;
        $this->synchronizer = $synchronizer;
        $this->calendarService = $calendarService;
        $this->mailTransport = $mailTransport;
    }

    /**
     * Send the Priority tracking link email to the article's correspondent email.
     *
     * @param array $snapshot Synchronized article snapshot
     * @param string $trackingUrl Public token URL
     * @return bool
     */
    public function sendAuthorTrackingLinkEmail($snapshot, $trackingUrl)
    {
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

        return $this->deliverEmail($recipientEmail, $recipientName, $subject, $body, $snapshot['journalContactEmail'] ?? null, $snapshot['journalName'] ?? '');
    }

    /**
     * Notify assigned users on the journal when a new article is enrolled as Priority.
     *
     * @param array $snapshot
     * @param string $dashboardUrl
     * @param string|null $now
     * @return int Number of recipients notified
     */
    public function notifyAssignedUsersOnEnrollment($snapshot, $dashboardUrl, $now = null)
    {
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
     * Respects Journal Manager action acknowledgements on overdue stages.
     *
     * @param array $snapshots List of synchronized article snapshots
     * @return array{alerts: array, unacknowledgedCount: int}
     */
    public function collectDashboardAlerts($snapshots)
    {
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
                $ack = $this->reminderDao->getAcknowledgedAction($submissionId, $current['stageLogId'] ?? null, PriorityConstants::REMINDER_OVERDUE);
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
                $ack = $this->reminderDao->getAcknowledgedAction($submissionId, $current['stageLogId'] ?? null, PriorityConstants::REMINDER_APPROACHING);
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

            // 3. Initial screening Turnitin 3-working-day re-check alert
            if (!empty($snap['turnitinRecheck']['isDue'])) {
                $ack = $this->reminderDao->getAcknowledgedAction($submissionId, $current['stageLogId'] ?? null, PriorityConstants::REMINDER_TURNITIN_RECHECK);
                $revReceivedAt = $snap['turnitinRecheck']['revisionReceivedAt'] ?? null;
                $ackStillValid = $ack && $revReceivedAt && strtotime($ack->getAcknowledgedAt()) >= strtotime($revReceivedAt);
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
     * Process scheduled reminders and send consolidated daily Journal Manager digests.
     * Includes missed-task catch-up: if the previous run missed working day(s) and today is either a working day
     * or catching up on a missed working day, evaluates and sends one consolidated digest per assigned user
     * for the latest due working date without sending duplicate emails.
     *
     * @param int[] $enabledContextIds
     * @param string $baseDashboardUrl
     * @param string|null $lastRunDate Optional YYYY-MM-DD of previous scheduled execution
     * @param string|null $now Optional reference datetime
     * @return array{digestsSent: int, remindersLogged: int, effectiveWorkingDate: string|null}
     */
    public function dispatchScheduledDigests($enabledContextIds, $baseDashboardUrl, $lastRunDate = null, $now = null)
    {
        if (empty($enabledContextIds)) {
            return ['digestsSent' => 0, 'remindersLogged' => 0, 'effectiveWorkingDate' => null];
        }

        $nowStr = $now ?: date('Y-m-d H:i:s');
        $todayDate = date('Y-m-d', strtotime($nowStr));
        $articles = $this->articleDao->getMany($enabledContextIds, ['isActive' => 1]);

        // Group actionable items per assigned user across their assigned journals
        $userDigestBuckets = [];
        $latestEffectiveDate = null;
        foreach ($articles as $article) {
            $contextId = $article->getContextId();
            $contextHolidays = $this->holidayDao->getHolidayMap($contextId);
            $contextWorkingDays = $this->fetchWorkingDaysForContext($contextId);

            // Determine effective working date per journal (today if working day, or latest missed working day)
            $effectiveWorkingDate = null;
            if ($this->calendarService->isWorkingDay($todayDate, $contextHolidays, $contextWorkingDays)) {
                $effectiveWorkingDate = $todayDate;
            } elseif ($lastRunDate) {
                $missedDates = $this->calendarService->getWorkingDatesInRange(date('Y-m-d', strtotime('+1 day', strtotime($lastRunDate))), $todayDate, $contextHolidays, $contextWorkingDays);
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
                foreach ($itemsForArticle as $item) {
                    if ($this->reminderDao->hasBeenSent($snap['submissionId'], $item['stageLogId'], $item['reminderType'], $effectiveWorkingDate, $uid)) {
                        continue;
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
            $lines = [];
            $turnitinLines = [];
            $waitingAuthorLines = [];

            foreach ($items as $it) {
                if ($it['reminderType'] === PriorityConstants::REMINDER_OVERDUE) {
                    $overdueCount++;
                    $lines[] = sprintf('- [%s] #%d (%s) | %s | %s (+%d)', $it['journalName'], $it['submissionId'], $it['stageLabel'], $it['dueDateFormatted'], $this->translate('plugins.generic.priorityDashboard.status.overdue'), $it['overdueDays']);
                } elseif ($it['reminderType'] === PriorityConstants::REMINDER_APPROACHING) {
                    $approachingCount++;
                    $lines[] = sprintf('- [%s] #%d (%s) | %s | %s', $it['journalName'], $it['submissionId'], $it['stageLabel'], $it['dueDateFormatted'], $this->translate('plugins.generic.priorityDashboard.status.approaching'));
                } elseif ($it['reminderType'] === PriorityConstants::REMINDER_TURNITIN_RECHECK) {
                    $turnitinLines[] = sprintf('- [%s] #%d | %s (%d %s)', $it['journalName'], $it['submissionId'], $this->translate('plugins.generic.priorityDashboard.reminder.turnitinRecheckShort'), $it['daysSinceRevision'], $this->translate('plugins.generic.priorityDashboard.unit.workingDays'));
                } elseif ($it['reminderType'] === 'waiting_author_info') {
                    $waitingAuthorLines[] = sprintf('- [%s] #%d (%s)', $it['journalName'], $it['submissionId'], $this->translate('plugins.generic.priorityDashboard.status.waitingAuthor'));
                }
            }

            // Only send digest when there is at least one actionable reminder (overdue, approaching, or Turnitin re-check)
            $hasActionable = $overdueCount > 0 || $approachingCount > 0 || !empty($turnitinLines);
            if (!$hasActionable) {
                continue;
            }

            $subject = $this->translate('plugins.generic.priorityDashboard.email.dailyDigest.subject', [
                'date' => $digestDate,
                'overdueCount' => $overdueCount,
                'approachingCount' => $approachingCount,
            ]);

            $summaryBlock = implode("\n", array_merge($lines, $turnitinLines, $waitingAuthorLines));
            $body = $this->translate('plugins.generic.priorityDashboard.email.dailyDigest.body', [
                'recipientName' => $userRow['fullName'],
                'date' => $digestDate,
                'overdueCount' => $overdueCount,
                'approachingCount' => $approachingCount,
                'itemsList' => $summaryBlock,
                'dashboardUrl' => $baseDashboardUrl,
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
    protected function extractDigestItemsForArticle($snap, $effectiveWorkingDate)
    {
        $items = [];
        $submissionId = (int) $snap['submissionId'];
        $contextId = (int) $snap['contextId'];
        $current = $snap['currentStage'];

        if ($current) {
            $stageLabel = $this->formatStageLabel($current['stageKey'], $current['round'] ?? 0);
            $dueFormatted = !empty($current['dueAt']) ? date('Y-m-d', strtotime($current['dueAt'])) : '-';

            if ($current['slaStatus'] === PriorityConstants::SLA_STATUS_OVERDUE) {
                // Suppress repeating overdue reminder once JM has acknowledged/marked action on this stage
                $ack = $this->reminderDao->getAcknowledgedAction($submissionId, $current['stageLogId'] ?? null, PriorityConstants::REMINDER_OVERDUE);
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
                $ack = $this->reminderDao->getAcknowledgedAction($submissionId, $current['stageLogId'] ?? null, PriorityConstants::REMINDER_APPROACHING);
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

        // Initial screening Turnitin 3-working-day repeating reminder
        if (!empty($snap['turnitinRecheck']['isDue'])) {
            $daysSince = (int) $snap['turnitinRecheck']['daysSinceRevision'];
            $interval = (int) ($snap['turnitinRecheck']['intervalDays'] ?? PriorityConstants::DEFAULT_TURNITIN_RECHECK_DAYS);
            if ($daysSince >= $interval && $daysSince % $interval === 0) {
                $items[] = [
                    'contextId' => $contextId,
                    'submissionId' => $submissionId,
                    'journalName' => $snap['journalName'],
                    'stageLogId' => $current['stageLogId'] ?? null,
                    'stageLabel' => $this->formatStageLabel(PriorityConstants::STAGE_INITIAL_SCREENING, 0),
                    'dueDateFormatted' => '-',
                    'daysSinceRevision' => $daysSince,
                    'overdueDays' => 0,
                    'reminderType' => PriorityConstants::REMINDER_TURNITIN_RECHECK,
                ];
            }
        }

        return $items;
    }

    /**
     * Fetch user contact details (email, username, and localized full name) by user ID.
     *
     * @param int $userId
     * @return array{userId: int, email: string, username: string, fullName: string}|null
     */
    protected function fetchUserContact($userId)
    {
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
     * Fetch configured working days (ISO-8601: 1=Mon .. 7=Sun) for a journal from plugin_settings.
     *
     * @param int $contextId
     * @return int[]
     */
    protected function fetchWorkingDaysForContext($contextId)
    {
        if (!Capsule::schema()->hasTable('plugin_settings')) {
            return PriorityConstants::DEFAULT_WORKING_DAYS;
        }
        $row = Capsule::table('plugin_settings')->where('plugin_name', 'prioritydashboardplugin')->where('context_id', (int) $contextId)->where('setting_name', 'workingDays')->first();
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
     * Deliver an email using OJS 3.3's native Mail class (or test transport override).
     *
     * @param string $toEmail
     * @param string $toName
     * @param string $subject
     * @param string $body
     * @param string|null $fromEmail
     * @param string $fromName
     * @return bool
     */
    protected function deliverEmail($toEmail, $toName, $subject, $body, $fromEmail = null, $fromName = '')
    {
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
            $mail->setBody($body);
            return (bool) $mail->send();
        }

        return false;
    }

    /**
     * Format a localized stage label, including review round number when applicable.
     *
     * @param string $stageKey
     * @param int $round
     * @return string
     */
    protected function formatStageLabel($stageKey, $round = 0)
    {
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
    protected function translate($key, $params = [])
    {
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
