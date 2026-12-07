<?php
/**
 * @file classes/services/PriorityAuthorizationService.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityAuthorizationService
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Strict RBAC service enforcing strict access rules:
 * Only OJS Site Admins and users explicitly assigned by Admin may access the Priority Dashboard.
 * Default OJS Journal Managers, Editors, Reviewers, and Authors do NOT automatically receive access.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityAuthorizationService
{
    const OJS_ROLE_SITE_ADMIN = 1; // ROLE_ID_SITE_ADMIN in OJS 3.3 (0x00000001)

    /** @var PriorityAccessDAO */
    protected $accessDao;

    /**
     * Constructor.
     * @param PriorityAccessDAO $accessDao
     */
    public function __construct($accessDao)
    {
        $this->accessDao = $accessDao;
    }

    /**
     * Check whether the given user ID holds the OJS Site Administrator role.
     *
     * @param int|null $userId
     * @return bool
     */
    public function isSiteAdmin($userId)
    {
        if (!$userId || (int) $userId <= 0) {
            return false;
        }

        if (class_exists('DAORegistry') && class_exists('Application')) {
            $roleDao = DAORegistry::getDAO('RoleDAO');
            if ($roleDao && method_exists($roleDao, 'userHasRole')) {
                $siteAdminRole = defined('ROLE_ID_SITE_ADMIN') ? ROLE_ID_SITE_ADMIN : self::OJS_ROLE_SITE_ADMIN;
                $contextNone = defined('CONTEXT_ID_NONE') ? CONTEXT_ID_NONE : 0;
                return (bool) $roleDao->userHasRole($contextNone, (int) $userId, $siteAdminRole);
            }
        }

        if (Capsule::schema()->hasTable('user_user_groups') && Capsule::schema()->hasTable('user_groups')) {
            $siteAdminRole = defined('ROLE_ID_SITE_ADMIN') ? ROLE_ID_SITE_ADMIN : self::OJS_ROLE_SITE_ADMIN;
            return Capsule::table('user_user_groups as uug')->join('user_groups as ug', 'ug.user_group_id', '=', 'uug.user_group_id')->where('uug.user_id', (int) $userId)->where('ug.role_id', (int) $siteAdminRole)->exists();
        }

        return false;
    }

    /**
     * Check whether a user has Priority Dashboard access in general (Site Admin or assigned to >=1 enabled journal).
     *
     * @param int|null $userId
     * @param int|null $contextId Specific journal context ID, or null/0 for any assigned journal
     * @param int[]|null $enabledContextIds Optional filter of journals where the plugin is enabled
     * @return bool
     */
    public function canAccessDashboard($userId, $contextId = null, $enabledContextIds = null)
    {
        if (!$userId || (int) $userId <= 0) {
            return false;
        }

        if ($this->isSiteAdmin($userId)) {
            return true;
        }

        $assignedIds = $this->accessDao->getAssignedContextIds((int) $userId);
        if (is_array($enabledContextIds)) {
            $assignedIds = array_values(array_intersect($assignedIds, array_map('intval', $enabledContextIds)));
        }

        if (empty($assignedIds)) {
            return false;
        }

        if ($contextId !== null && (int) $contextId > 0) {
            return in_array((int) $contextId, $assignedIds, true);
        }

        return true;
    }

    /**
     * Return allowed context IDs for a user:
     * - Site Admin: all enabled context IDs (or all journals if $enabledContextIds is null)
     * - Assigned User: intersection of assigned context IDs and enabled context IDs
     * - Unauthorized User: empty array []
     *
     * @param int|null $userId
     * @param int[]|null $enabledContextIds
     * @return int[]
     */
    public function getAllowedContextIds($userId, $enabledContextIds = null)
    {
        if (!$userId || (int) $userId <= 0) {
            return [];
        }

        $allEnabled = is_array($enabledContextIds) ? array_map('intval', $enabledContextIds) : $this->fetchAllJournalIds();

        if ($this->isSiteAdmin($userId)) {
            return $allEnabled;
        }

        $assigned = $this->accessDao->getAssignedContextIds((int) $userId);
        return array_values(array_intersect($assigned, $allEnabled));
    }

    /**
     * Record an unauthorized access attempt for HTTP 403 auditing.
     *
     * @param int $contextId
     * @param int|null $userId
     * @param string|null $ipAddress
     * @param string|null $requestUri
     * @return void
     */
    public function recordDeniedAttempt($contextId, $userId, $ipAddress = null, $requestUri = null)
    {
        $this->accessDao->logAccessEvent((int) $contextId, PriorityConstants::ACCESS_ACTION_DENIED_403, $userId !== null ? (int) $userId : null, null, $ipAddress, $requestUri);
    }

    /**
     * Retrieve all journal context IDs from OJS.
     * @return int[]
     */
    protected function fetchAllJournalIds()
    {
        if (!Capsule::schema()->hasTable('journals')) {
            return [];
        }
        $rows = Capsule::table('journals')
            ->orderBy('seq', 'asc')
            ->get(['journal_id']);
        $ids = [];
        foreach ($rows as $r) {
            $ids[] = (int) $r->journal_id;
        }
        return $ids;
    }
}
