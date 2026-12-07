<?php
/**
 * @file classes/domain/PriorityConstants.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityConstants
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Domain constants for stages, SLA statuses, day types, and reminder types.
 */

class PriorityConstants
{
    // Editorial stages tracked by Priority Dashboard
    const STAGE_SUBMISSION = 'submission';
    const STAGE_INITIAL_SCREENING = 'initial_screening';
    const STAGE_REVIEW = 'review';
    const STAGE_COPYEDITING = 'copyediting';
    const STAGE_PRODUCTION = 'production';
    const STAGE_PUBLISHED = 'published';

    // SLA configuration keys
    const SLA_KEY_INITIAL_SCREENING = 'initial_screening';
    const SLA_KEY_REVIEW_ROUND_1 = 'review_round_1';
    const SLA_KEY_REVIEW_ROUND_NEXT = 'review_round_next';
    const SLA_KEY_COPYEDITING = 'copyediting';
    const SLA_KEY_PRODUCTION = 'production';

    // Day calculation types
    const DAY_TYPE_WORKING = 'working';
    const DAY_TYPE_CALENDAR = 'calendar';

    // SLA evaluation statuses
    const SLA_STATUS_ON_TRACK = 'on_track';
    const SLA_STATUS_APPROACHING = 'approaching';
    const SLA_STATUS_OVERDUE = 'overdue';
    const SLA_STATUS_WAITING_PARTY = 'waiting_party';
    const SLA_STATUS_NOT_EVALUATED = 'not_evaluated';
    const SLA_STATUS_FOLLOWING_PLOT = 'following_plot';
    const SLA_STATUS_PENDING = 'pending';
    const SLA_STATUS_COMPLETED = 'completed';

    // Reminder types
    const REMINDER_ENROLLMENT = 'enrollment';
    const REMINDER_APPROACHING = 'approaching';
    const REMINDER_OVERDUE = 'overdue';
    const REMINDER_TURNITIN_RECHECK = 'turnitin_recheck';

    // Access audit actions
    const ACCESS_ACTION_GRANT = 'grant';
    const ACCESS_ACTION_REVOKE = 'revoke';
    const ACCESS_ACTION_DENIED_403 = 'denied_403';

    // Default configuration thresholds
    const DEFAULT_INITIAL_MIN_DAYS = 1;
    const DEFAULT_INITIAL_TARGET_DAYS = 3;
    const DEFAULT_REVIEW_R1_DAYS = 8;
    const DEFAULT_REVIEW_NEXT_DAYS = 3;
    const DEFAULT_APPROACHING_THRESHOLD_DAYS = 2;
    const DEFAULT_TURNITIN_RECHECK_DAYS = 3;
    const DEFAULT_LINK_EXPIRY_MONTHS = 3;
    const DEFAULT_ACCESS_LOG_RETENTION_MONTHS = 12;
    const DEFAULT_RATE_LIMIT_MAX_ATTEMPTS = 5;
    const DEFAULT_RATE_LIMIT_WINDOW_MINUTES = 15;
    const DEFAULT_WORKING_DAYS = [1, 2, 3, 4, 5]; // ISO-8601: 1 (Monday) .. 7 (Sunday)
}
