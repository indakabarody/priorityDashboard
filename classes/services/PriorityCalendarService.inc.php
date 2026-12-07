<?php
/**
 * @file classes/services/PriorityCalendarService.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityCalendarService
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Working-day and calendar-day date arithmetic accounting for weekends and configured holidays.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

class PriorityCalendarService
{
    /**
     * Determine whether a given YYYY-MM-DD date is a working day (within configured working days and not a holiday).
     *
     * @param string $dateStr Date string parseable by strtotime
     * @param array<string, mixed> $holidayMap Map of 'YYYY-MM-DD' => description (or list of 'YYYY-MM-DD')
     * @param int[]|null $workingDays ISO-8601 weekday numbers (1=Mon .. 7=Sun); defaults to Mon-Fri
     * @return bool
     */
    public function isWorkingDay($dateStr, $holidayMap = [], $workingDays = null)
    {
        $ts = strtotime(date('Y-m-d', strtotime($dateStr)));
        $normalizedWorkingDays = $this->normalizeWorkingDays($workingDays);
        $normalizedHolidays = $this->normalizeHolidays($holidayMap);
        return $this->isTimestampWorkingDay($ts, $normalizedHolidays, $normalizedWorkingDays);
    }

    /**
     * Add N working days or calendar days to a starting datetime, preserving time-of-day.
     * Follows working-day SLA progression (e.g. Thu 05 Nov 2026 + 8 working days = Tue 17 Nov 2026).
     *
     * @param string $startDateTime
     * @param int $daysToAdd
     * @param string $dayType 'working' or 'calendar'
     * @param array $holidayMap
     * @param int[]|null $workingDays ISO-8601 weekday numbers (1=Mon .. 7=Sun); defaults to Mon-Fri
     * @return string Formatted 'Y-m-d H:i:s'
     */
    public function addDays($startDateTime, $daysToAdd, $dayType = PriorityConstants::DAY_TYPE_WORKING, $holidayMap = [], $workingDays = null)
    {
        $daysToAdd = max(0, (int) $daysToAdd);
        $startTs = strtotime($startDateTime);
        $timePart = date('H:i:s', $startTs);
        $cursorTs = strtotime(date('Y-m-d', $startTs) . ' 12:00:00');

        if ($dayType === PriorityConstants::DAY_TYPE_CALENDAR) {
            $targetTs = strtotime('+' . $daysToAdd . ' days', $cursorTs);
            return date('Y-m-d', $targetTs) . ' ' . $timePart;
        }

        $normalizedHolidays = $this->normalizeHolidays($holidayMap);
        $normalizedWorkingDays = $this->normalizeWorkingDays($workingDays);

        // If start date falls on a non-working day/holiday and daysToAdd === 0, roll to next working day
        if ($daysToAdd === 0) {
            while (!$this->isTimestampWorkingDay($cursorTs, $normalizedHolidays, $normalizedWorkingDays)) {
                $cursorTs = strtotime('+1 day', $cursorTs);
            }
            return date('Y-m-d', $cursorTs) . ' ' . $timePart;
        }

        $added = 0;
        while ($added < $daysToAdd) {
            $cursorTs = strtotime('+1 day', $cursorTs);
            if ($this->isTimestampWorkingDay($cursorTs, $normalizedHolidays, $normalizedWorkingDays)) {
                $added++;
            }
        }

        return date('Y-m-d', $cursorTs) . ' ' . $timePart;
    }

    /**
     * Count elapsed working days or calendar days between two datetimes (signed if end < start).
     * Same calendar date returns 0; next working day returns 1.
     *
     * @param string $startDateTime
     * @param string $endDateTime
     * @param string $dayType 'working' or 'calendar'
     * @param array $holidayMap
     * @param int[]|null $workingDays ISO-8601 weekday numbers (1=Mon .. 7=Sun); defaults to Mon-Fri
     * @return int
     */
    public function countDaysBetween($startDateTime, $endDateTime, $dayType = PriorityConstants::DAY_TYPE_WORKING, $holidayMap = [], $workingDays = null)
    {
        $startDate = date('Y-m-d', strtotime($startDateTime));
        $endDate = date('Y-m-d', strtotime($endDateTime));

        if ($startDate === $endDate) {
            return 0;
        }

        $sign = 1;
        if ($endDate < $startDate) {
            $sign = -1;
            $tmp = $startDate;
            $startDate = $endDate;
            $endDate = $tmp;
        }

        $startTs = strtotime($startDate . ' 12:00:00');
        $endTs = strtotime($endDate . ' 12:00:00');

        if ($dayType === PriorityConstants::DAY_TYPE_CALENDAR) {
            $diffDays = (int) round(($endTs - $startTs) / 86400);
            return $sign * $diffDays;
        }

        $normalizedHolidays = $this->normalizeHolidays($holidayMap);
        $normalizedWorkingDays = $this->normalizeWorkingDays($workingDays);
        $count = 0;
        $cursorTs = $startTs;
        while ($cursorTs < $endTs) {
            $cursorTs = strtotime('+1 day', $cursorTs);
            if ($this->isTimestampWorkingDay($cursorTs, $normalizedHolidays, $normalizedWorkingDays)) {
                $count++;
            }
        }

        return $sign * $count;
    }

    /**
     * List all working dates ('YYYY-MM-DD') in an inclusive [fromDate, toDate] range.
     * Used by the scheduled task catch-up mechanism when cron misses one or more days.
     *
     * @param string $fromDate
     * @param string $toDate
     * @param array $holidayMap
     * @param int[]|null $workingDays ISO-8601 weekday numbers (1=Mon .. 7=Sun); defaults to Mon-Fri
     * @return string[]
     */
    public function getWorkingDatesInRange($fromDate, $toDate, $holidayMap = [], $workingDays = null)
    {
        $startTs = strtotime(date('Y-m-d', strtotime($fromDate)) . ' 12:00:00');
        $endTs = strtotime(date('Y-m-d', strtotime($toDate)) . ' 12:00:00');
        if ($endTs < $startTs) {
            return [];
        }

        $normalizedHolidays = $this->normalizeHolidays($holidayMap);
        $normalizedWorkingDays = $this->normalizeWorkingDays($workingDays);
        $dates = [];
        $cursorTs = $startTs;
        while ($cursorTs <= $endTs) {
            if ($this->isTimestampWorkingDay($cursorTs, $normalizedHolidays, $normalizedWorkingDays)) {
                $dates[] = date('Y-m-d', $cursorTs);
            }
            $cursorTs = strtotime('+1 day', $cursorTs);
        }
        return $dates;
    }

    /**
     * Normalize holiday input into an associative lookup map ['YYYY-MM-DD' => true].
     *
     * @param array $holidayMap
     * @return array<string, bool>
     */
    protected function normalizeHolidays($holidayMap)
    {
        $normalized = [];
        if (!is_array($holidayMap)) {
            return $normalized;
        }
        foreach ($holidayMap as $key => $val) {
            if (is_int($key)) {
                $dateKey = date('Y-m-d', strtotime((string) $val));
            } else {
                $dateKey = date('Y-m-d', strtotime((string) $key));
            }
            $normalized[$dateKey] = true;
        }
        return $normalized;
    }

    /**
     * Normalize working-day configuration into a lookup map [isoWeekday => true].
     * Falls back to Monday-Friday (1..5) if empty or invalid to guarantee termination.
     *
     * @param int[]|null $workingDays
     * @return array<int, bool>
     */
    public function normalizeWorkingDays($workingDays = null)
    {
        $map = [];
        if (is_array($workingDays)) {
            foreach ($workingDays as $day) {
                $d = (int) $day;
                if ($d >= 1 && $d <= 7) {
                    $map[$d] = true;
                }
            }
        }
        if (empty($map)) {
            foreach (PriorityConstants::DEFAULT_WORKING_DAYS as $d) {
                $map[$d] = true;
            }
        }
        return $map;
    }

    /**
     * Internal helper checking timestamp against configured working days and normalized holiday map.
     *
     * @param int $ts
     * @param array<string, bool> $normalizedHolidays
     * @param array<int, bool>|null $normalizedWorkingDays
     * @return bool
     */
    protected function isTimestampWorkingDay($ts, $normalizedHolidays, $normalizedWorkingDays = null)
    {
        $workingMap = $normalizedWorkingDays ?: $this->normalizeWorkingDays(null);
        $dayOfWeek = (int) date('N', $ts);
        if (!isset($workingMap[$dayOfWeek])) {
            return false;
        }
        $dateKey = date('Y-m-d', $ts);
        return !isset($normalizedHolidays[$dateKey]);
    }
}
