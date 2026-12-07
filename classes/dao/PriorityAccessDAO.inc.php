<?php
/**
 * @file classes/dao/PriorityAccessDAO.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityAccessDAO
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database operations for assigned Priority users, access audit logs, and author verification rate limiting.
 */

import('lib.pkp.classes.db.DAO');
import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityAccessDAO extends DAO
{
    /**
     * Check whether a user is explicitly assigned to a specific journal context.
     * @param int $userId
     * @param int $contextId
     * @return bool
     */
    public function isUserAssignedToContext($userId, $contextId)
    {
        return Capsule::table('priority_user_access')->where('user_id', (int) $userId)->where('context_id', (int) $contextId)->exists();
    }

    /**
     * Get all journal context IDs assigned to a user.
     * @param int $userId
     * @return int[]
     */
    public function getAssignedContextIds($userId)
    {
        $rows = Capsule::table('priority_user_access')
            ->where('user_id', (int) $userId)
            ->orderBy('context_id', 'asc')
            ->get(['context_id']);

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row->context_id;
        }
        return $ids;
    }

    /**
     * Get all assigned user IDs for a specific journal context.
     * @param int $contextId
     * @return int[]
     */
    public function getAssignedUserIdsByContext($contextId)
    {
        $rows = Capsule::table('priority_user_access')
            ->where('context_id', (int) $contextId)
            ->orderBy('user_id', 'asc')
            ->get(['user_id']);

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row->user_id;
        }
        return $ids;
    }

    /**
     * Retrieve all user access assignments across journals.
     * @param int|null $contextId Optional journal filter
     * @return array
     */
    public function getAssignments($contextId = null)
    {
        $query = Capsule::table('priority_user_access');
        if ($contextId !== null) {
            $query->where('context_id', (int) $contextId);
        }
        $rows = $query->orderBy('assigned_at', 'desc')->get();

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'accessId' => (int) $row->access_id,
                'contextId' => (int) $row->context_id,
                'userId' => (int) $row->user_id,
                'assignedBy' => (int) $row->assigned_by,
                'assignedAt' => $this->datetimeFromDB($row->assigned_at),
            ];
        }
        return $items;
    }

    /**
     * Grant Priority Dashboard access to a user for a journal and record audit history.
     * @param int $contextId
     * @param int $targetUserId
     * @param int $actorUserId
     * @param string|null $ipAddress
     * @return bool True if newly granted, false if already assigned
     */
    public function grantAccess($contextId, $targetUserId, $actorUserId, $ipAddress = null)
    {
        if ($this->isUserAssignedToContext($targetUserId, $contextId)) {
            return false;
        }
        $now = date('Y-m-d H:i:s');
        Capsule::table('priority_user_access')->insert([
            'context_id' => (int) $contextId,
            'user_id' => (int) $targetUserId,
            'assigned_by' => (int) $actorUserId,
            'assigned_at' => $now,
        ]);
        $this->logAccessEvent((int) $contextId, PriorityConstants::ACCESS_ACTION_GRANT, (int) $actorUserId, (int) $targetUserId, $ipAddress);
        return true;
    }

    /**
     * Revoke Priority Dashboard access from a user for a journal and record audit history.
     * @param int $contextId
     * @param int $targetUserId
     * @param int $actorUserId
     * @param string|null $ipAddress
     * @return bool
     */
    public function revokeAccess($contextId, $targetUserId, $actorUserId, $ipAddress = null)
    {
        $deleted = Capsule::table('priority_user_access')->where('context_id', (int) $contextId)->where('user_id', (int) $targetUserId)->delete();

        if ($deleted) {
            $this->logAccessEvent((int) $contextId, PriorityConstants::ACCESS_ACTION_REVOKE, (int) $actorUserId, (int) $targetUserId, $ipAddress);
            return true;
        }
        return false;
    }

    /**
     * Record an access audit event (grant, revoke, or HTTP 403 unauthorized attempt).
     * @param int $contextId
     * @param string $actionType
     * @param int|null $actorUserId
     * @param int|null $targetUserId
     * @param string|null $ipAddress
     * @param string|null $requestUri
     * @return void
     */
    public function logAccessEvent($contextId, $actionType, $actorUserId = null, $targetUserId = null, $ipAddress = null, $requestUri = null)
    {
        Capsule::table('priority_access_logs')->insert([
            'context_id' => (int) $contextId,
            'target_user_id' => $targetUserId !== null ? (int) $targetUserId : null,
            'actor_user_id' => $actorUserId !== null ? (int) $actorUserId : null,
            'action_type' => (string) $actionType,
            'ip_address' => $ipAddress ? substr((string) $ipAddress, 0, 45) : null,
            'request_uri' => $requestUri ? substr((string) $requestUri, 0, 255) : null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Retrieve recent access change and security audit logs.
     * @param int $limit
     * @return array
     */
    public function getAccessLogs($limit = 100)
    {
        $rows = Capsule::table('priority_access_logs')->orderBy('created_at', 'desc')->orderBy('access_log_id', 'desc')->limit((int) $limit)->get();

        $logs = [];
        foreach ($rows as $row) {
            $logs[] = [
                'accessLogId' => (int) $row->access_log_id,
                'contextId' => (int) $row->context_id,
                'targetUserId' => $row->target_user_id !== null ? (int) $row->target_user_id : null,
                'actorUserId' => $row->actor_user_id !== null ? (int) $row->actor_user_id : null,
                'actionType' => (string) $row->action_type,
                'ipAddress' => $row->ip_address,
                'requestUri' => $row->request_uri,
                'createdAt' => $this->datetimeFromDB($row->created_at),
            ];
        }
        return $logs;
    }

    /**
     * Record an author portal email verification attempt (successful or failed).
     * @param int|null $submissionId
     * @param string $tokenHashPrefix
     * @param string $ipAddress
     * @param bool $isSuccess
     * @param string|null $attemptedAt
     * @return void
     */
    public function logAuthorAttempt($submissionId, $tokenHashPrefix, $ipAddress, $isSuccess, $attemptedAt = null)
    {
        Capsule::table('priority_access_attempts')->insert([
            'submission_id' => $submissionId !== null ? (int) $submissionId : null,
            'token_hash_prefix' => substr((string) $tokenHashPrefix, 0, 16),
            'ip_address' => substr((string) $ipAddress, 0, 45),
            'is_success' => $isSuccess ? 1 : 0,
            'attempted_at' => $attemptedAt ?: date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Count failed author verification attempts within the rate-limiting window.
     * @param string $tokenHashPrefix
     * @param string $ipAddress
     * @param int $windowMinutes
     * @param string|null $now
     * @return int
     */
    public function countRecentFailedAttempts($tokenHashPrefix, $ipAddress, $windowMinutes = 15, $now = null)
    {
        $refTs = $now ? strtotime($now) : time();
        $threshold = date('Y-m-d H:i:s', $refTs - (int) $windowMinutes * 60);

        return (int) Capsule::table('priority_access_attempts')->where('token_hash_prefix', substr((string) $tokenHashPrefix, 0, 16))->where('ip_address', substr((string) $ipAddress, 0, 45))->where('is_success', 0)->where('attempted_at', '>=', $threshold)->count();
    }

    /**
     * Purge author verification attempts and denied 403 logs older than retention months (12 months).
     * Preserves grant/revoke administrative audit history while cleaning access attempt logs.
     * @param int $retentionMonths
     * @param string|null $now
     * @return int Deleted rows count
     */
    public function purgeExpiredAccessAttempts($retentionMonths = 12, $now = null)
    {
        $refTs = $now ? strtotime($now) : time();
        $cutoff = date('Y-m-d H:i:s', strtotime('-' . (int) $retentionMonths . ' months', $refTs));

        $deletedAttempts = Capsule::table('priority_access_attempts')->where('attempted_at', '<', $cutoff)->delete();

        $deleted403 = Capsule::table('priority_access_logs')->where('action_type', PriorityConstants::ACCESS_ACTION_DENIED_403)->where('created_at', '<', $cutoff)->delete();

        return (int) $deletedAttempts + (int) $deleted403;
    }
}
