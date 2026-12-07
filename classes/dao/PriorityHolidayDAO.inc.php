<?php
/**
 * @file classes/dao/PriorityHolidayDAO.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityHolidayDAO
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database operations for national holidays and collective leave dates.
 */

import('lib.pkp.classes.db.DAO');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityHolidayDAO extends DAO
{
    /**
     * Retrieve holiday dates (YYYY-MM-DD => description) applicable to a journal context.
     * Includes global site-wide holidays (context_id = 0) and journal-specific holidays.
     * @param int $contextId
     * @return array<string, string>
     */
    public function getHolidayMap($contextId = 0)
    {
        $contextFilter = [0];
        if ((int) $contextId > 0) {
            $contextFilter[] = (int) $contextId;
        }

        $rows = Capsule::table('priority_holidays')->whereIn('context_id', $contextFilter)->orderBy('holiday_date', 'asc')->get();

        $holidays = [];
        foreach ($rows as $row) {
            $dateStr = date('Y-m-d', strtotime($row->holiday_date));
            $holidays[$dateStr] = (string) $row->description;
        }
        return $holidays;
    }

    /**
     * Retrieve full holiday records for administration UI.
     * @param int|null $contextId Null to retrieve global + all contexts, or specific context ID.
     * @return array
     */
    public function getHolidays($contextId = null)
    {
        $query = Capsule::table('priority_holidays');
        if ($contextId !== null) {
            $query->whereIn('context_id', [0, (int) $contextId]);
        }
        $rows = $query->orderBy('holiday_date', 'asc')->get();

        $result = [];
        foreach ($rows as $row) {
            $result[] = [
                'holidayId' => (int) $row->holiday_id,
                'contextId' => (int) $row->context_id,
                'holidayDate' => date('Y-m-d', strtotime($row->holiday_date)),
                'description' => (string) $row->description,
            ];
        }
        return $result;
    }

    /**
     * Add or update a holiday date.
     * @param string $holidayDate YYYY-MM-DD
     * @param string $description
     * @param int $contextId 0 for global national holiday
     * @return int Holiday ID
     */
    public function upsertHoliday($holidayDate, $description, $contextId = 0)
    {
        $normalizedDate = date('Y-m-d', strtotime($holidayDate));
        $existing = Capsule::table('priority_holidays')->where('context_id', (int) $contextId)->where('holiday_date', $normalizedDate)->first();

        if ($existing) {
            Capsule::table('priority_holidays')
                ->where('holiday_id', (int) $existing->holiday_id)
                ->update(['description' => (string) $description]);
            return (int) $existing->holiday_id;
        }

        return (int) Capsule::table('priority_holidays')->insertGetId(
            [
                'context_id' => (int) $contextId,
                'holiday_date' => $normalizedDate,
                'description' => (string) $description,
            ],
            'holiday_id',
        );
    }

    /**
     * Delete a holiday by ID.
     * @param int $holidayId
     * @return int
     */
    public function deleteById($holidayId)
    {
        return Capsule::table('priority_holidays')->where('holiday_id', (int) $holidayId)->delete();
    }
}
