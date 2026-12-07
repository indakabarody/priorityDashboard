<?php
/**
 * @file classes/services/PrioritySlaService.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PrioritySlaService
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief SLA evaluation engine calculating due dates, pause offsets, net working days,
 * and strict JM-vs-Author localized status labels.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');
import('plugins.generic.priorityDashboard.classes.services.PriorityCalendarService');

class PrioritySlaService
{
    /** @var PriorityCalendarService */
    protected $calendarService;

    /**
     * Constructor.
     * @param PriorityCalendarService|null $calendarService
     */
    public function __construct($calendarService = null)
    {
        $this->calendarService = $calendarService ?: new PriorityCalendarService();
    }

    /**
     * Evaluate SLA metrics for a stage or review round.
     *
     * @param array $params {
     *   @type string|null $startedAt
     *   @type string|null $completedAt
     *   @type string|null $pausedSince Active pause start datetime if currently waiting for author
     *   @type int $accumulatedPausedDays Completed author-wait pause days so far
     *   @type int $targetDays Configured SLA target days
     *   @type string $dayType 'working' or 'calendar'
     *   @type bool $hasSla False for copyediting/production
     *   @type bool $isNotEvaluated True if stage occurred prior to Priority enrollment
     *   @type int $approachingThresholdDays Default 2 working days
     *   @type array $holidayMap
     *   @type int[]|null $workingDays ISO-8601 weekday numbers (1=Mon .. 7=Sun); defaults to Mon-Fri
     *   @type string|null $now Reference datetime
     * }
     * @return array{
     *   dueAt: string|null,
     *   netDays: int,
     *   pausedDays: int,
     *   remainingDays: int|null,
     *   overdueDays: int,
     *   currentDayNumber: int,
     *   slaStatus: string,
     *   isCompliant: bool
     * }
     */
    public function evaluateStage($params)
    {
        $now = !empty($params['now']) ? $params['now'] : date('Y-m-d H:i:s');
        $dayType = !empty($params['dayType']) ? $params['dayType'] : PriorityConstants::DAY_TYPE_WORKING;
        $holidayMap = isset($params['holidayMap']) && is_array($params['holidayMap']) ? $params['holidayMap'] : [];
        $workingDays = isset($params['workingDays']) && is_array($params['workingDays']) ? $params['workingDays'] : null;
        $targetDays = isset($params['targetDays']) ? max(0, (int) $params['targetDays']) : 0;
        $hasSla = isset($params['hasSla']) ? (bool) $params['hasSla'] : true;
        $isNotEvaluated = !empty($params['isNotEvaluated']);
        $approachingThreshold = isset($params['approachingThresholdDays']) ? max(0, (int) $params['approachingThresholdDays']) : PriorityConstants::DEFAULT_APPROACHING_THRESHOLD_DAYS;

        $startedAt = !empty($params['startedAt']) ? $params['startedAt'] : null;
        $completedAt = !empty($params['completedAt']) ? $params['completedAt'] : null;
        $pausedSince = !empty($params['pausedSince']) ? $params['pausedSince'] : null;
        $accumulatedPausedDays = isset($params['accumulatedPausedDays']) ? max(0, (int) $params['accumulatedPausedDays']) : 0;

        if ($isNotEvaluated) {
            $netDays = 0;
            if ($startedAt && $completedAt) {
                $total = max(0, $this->calendarService->countDaysBetween($startedAt, $completedAt, $dayType, $holidayMap, $workingDays));
                $netDays = max(0, $total - $accumulatedPausedDays);
            }
            return [
                'dueAt' => null,
                'netDays' => $netDays,
                'pausedDays' => $accumulatedPausedDays,
                'remainingDays' => null,
                'overdueDays' => 0,
                'currentDayNumber' => $netDays,
                'slaStatus' => PriorityConstants::SLA_STATUS_NOT_EVALUATED,
                'isCompliant' => true,
            ];
        }

        if (!$hasSla) {
            $netDays = $startedAt ? max(0, $this->calendarService->countDaysBetween($startedAt, $completedAt ?: $now, $dayType, $holidayMap, $workingDays)) : 0;
            return [
                'dueAt' => null,
                'netDays' => $netDays,
                'pausedDays' => 0,
                'remainingDays' => null,
                'overdueDays' => 0,
                'currentDayNumber' => $netDays,
                'slaStatus' => PriorityConstants::SLA_STATUS_FOLLOWING_PLOT,
                'isCompliant' => true,
            ];
        }

        if (!$startedAt) {
            return [
                'dueAt' => null,
                'netDays' => 0,
                'pausedDays' => 0,
                'remainingDays' => null,
                'overdueDays' => 0,
                'currentDayNumber' => 0,
                'slaStatus' => PriorityConstants::SLA_STATUS_PENDING,
                'isCompliant' => true,
            ];
        }

        // Calculate active pause days if currently waiting for author revision
        $activePauseDays = 0;
        if ($pausedSince && !$completedAt) {
            $activePauseDays = max(0, $this->calendarService->countDaysBetween($pausedSince, $now, $dayType, $holidayMap, $workingDays));
        }
        $totalPausedDays = $accumulatedPausedDays + $activePauseDays;

        // Effective due date shifts forward by totalPausedDays
        $effectiveTargetSpan = $targetDays + $totalPausedDays;
        $dueAt = $this->calendarService->addDays($startedAt, $effectiveTargetSpan, $dayType, $holidayMap, $workingDays);

        $endPoint = $completedAt ?: ($pausedSince ?: $now);
        $grossDaysToEnd = max(0, $this->calendarService->countDaysBetween($startedAt, $endPoint, $dayType, $holidayMap, $workingDays));
        $netDays = max(0, $grossDaysToEnd - $accumulatedPausedDays);
        $currentDayNumber = $completedAt ? $netDays : $netDays + 1;

        // Determine SLA status
        if ($completedAt) {
            $overdueDays = max(0, $netDays - $targetDays);
            $isCompliant = $netDays <= $targetDays;
            $slaStatus = $isCompliant ? PriorityConstants::SLA_STATUS_ON_TRACK : PriorityConstants::SLA_STATUS_OVERDUE;

            return [
                'dueAt' => $dueAt,
                'netDays' => $netDays,
                'pausedDays' => $totalPausedDays,
                'remainingDays' => 0,
                'overdueDays' => $overdueDays,
                'currentDayNumber' => $currentDayNumber,
                'slaStatus' => $slaStatus,
                'isCompliant' => $isCompliant,
            ];
        }

        if ($pausedSince) {
            return [
                'dueAt' => null,
                'netDays' => $netDays,
                'pausedDays' => $totalPausedDays,
                'remainingDays' => max(0, $targetDays - $netDays),
                'overdueDays' => 0,
                'currentDayNumber' => max(1, $netDays),
                'slaStatus' => PriorityConstants::SLA_STATUS_WAITING_PARTY,
                'isCompliant' => $netDays <= $targetDays,
            ];
        }

        // Active unpaused stage: compare current date against dueAt
        $remainingDays = $this->calendarService->countDaysBetween($now, $dueAt, $dayType, $holidayMap, $workingDays);
        $todayDate = date('Y-m-d', strtotime($now));
        $dueDate = date('Y-m-d', strtotime($dueAt));

        if ($todayDate > $dueDate) {
            $overdueDays = max(1, abs($remainingDays));
            $slaStatus = PriorityConstants::SLA_STATUS_OVERDUE;
            $isCompliant = false;
        } elseif ($remainingDays <= $approachingThreshold) {
            $overdueDays = 0;
            $slaStatus = PriorityConstants::SLA_STATUS_APPROACHING;
            $isCompliant = true;
        } else {
            $overdueDays = 0;
            $slaStatus = PriorityConstants::SLA_STATUS_ON_TRACK;
            $isCompliant = true;
        }

        return [
            'dueAt' => $dueAt,
            'netDays' => $netDays,
            'pausedDays' => $totalPausedDays,
            'remainingDays' => $remainingDays,
            'overdueDays' => $overdueDays,
            'currentDayNumber' => $currentDayNumber,
            'slaStatus' => $slaStatus,
            'isCompliant' => $isCompliant,
        ];
    }

    /**
     * Return locale key for JM Dashboard & Compliance Report status badge.
     * Uses 'Overdue' / 'Delayed' ONLY on the Journal Manager dashboard and compliance reports.
     *
     * @param string $slaStatus
     * @param bool $forComplianceReport
     * @return string Locale key
     */
    public function getManagerStatusLocaleKey($slaStatus, $forComplianceReport = false)
    {
        switch ($slaStatus) {
            case PriorityConstants::SLA_STATUS_ON_TRACK:
                return 'plugins.generic.priorityDashboard.status.onTrack';
            case PriorityConstants::SLA_STATUS_APPROACHING:
                return 'plugins.generic.priorityDashboard.status.approaching';
            case PriorityConstants::SLA_STATUS_OVERDUE:
                return $forComplianceReport ? 'plugins.generic.priorityDashboard.status.delayedReport' : 'plugins.generic.priorityDashboard.status.overdue';
            case PriorityConstants::SLA_STATUS_WAITING_PARTY:
                return 'plugins.generic.priorityDashboard.status.waitingAuthor';
            case PriorityConstants::SLA_STATUS_NOT_EVALUATED:
                return 'plugins.generic.priorityDashboard.status.notEvaluated';
            case PriorityConstants::SLA_STATUS_FOLLOWING_PLOT:
                return 'plugins.generic.priorityDashboard.status.followingPlot';
            case PriorityConstants::SLA_STATUS_COMPLETED:
                return 'plugins.generic.priorityDashboard.status.completed';
            default:
                return 'plugins.generic.priorityDashboard.status.pending';
        }
    }

    /**
     * Return locale key for Public Author Portal status badge.
     * Strictly maps overdue to 'Past Target' and approaching to 'Needs Attention',
     * never exposing 'Overdue' or 'Delayed' terminology on the Author page.
     *
     * @param string $slaStatus
     * @return string Locale key
     */
    public function getAuthorStatusLocaleKey($slaStatus)
    {
        switch ($slaStatus) {
            case PriorityConstants::SLA_STATUS_ON_TRACK:
                return 'plugins.generic.priorityDashboard.authorStatus.onTrack';
            case PriorityConstants::SLA_STATUS_APPROACHING:
                return 'plugins.generic.priorityDashboard.authorStatus.needsAttention';
            case PriorityConstants::SLA_STATUS_OVERDUE:
                return 'plugins.generic.priorityDashboard.authorStatus.pastTarget';
            case PriorityConstants::SLA_STATUS_WAITING_PARTY:
                return 'plugins.generic.priorityDashboard.authorStatus.waitingParty';
            case PriorityConstants::SLA_STATUS_NOT_EVALUATED:
                return 'plugins.generic.priorityDashboard.authorStatus.notEvaluated';
            case PriorityConstants::SLA_STATUS_FOLLOWING_PLOT:
                return 'plugins.generic.priorityDashboard.authorStatus.followingPlot';
            case PriorityConstants::SLA_STATUS_COMPLETED:
                return 'plugins.generic.priorityDashboard.authorStatus.completed';
            default:
                return 'plugins.generic.priorityDashboard.authorStatus.pending';
        }
    }
}
