<?php
/**
 * @file classes/dao/PriorityArticleDAO.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityArticleDAO
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Database operations for PriorityArticle objects.
 */

import('lib.pkp.classes.db.DAO');
import('plugins.generic.priorityDashboard.classes.domain.PriorityArticle');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityArticleDAO extends DAO
{
    /**
     * Instantiate a new PriorityArticle DataObject.
     * @return PriorityArticle
     */
    public function newDataObject()
    {
        return new PriorityArticle();
    }

    /**
     * Retrieve a PriorityArticle by primary ID.
     * @param int $priorityArticleId
     * @return PriorityArticle|null
     */
    public function getById($priorityArticleId)
    {
        $row = Capsule::table('priority_articles')->where('priority_article_id', (int) $priorityArticleId)->first();
        return $row ? $this->_fromRow((array) $row) : null;
    }

    /**
     * Retrieve a PriorityArticle by OJS submission ID.
     * @param int $submissionId
     * @return PriorityArticle|null
     */
    public function getBySubmissionId($submissionId)
    {
        $row = Capsule::table('priority_articles')->where('submission_id', (int) $submissionId)->first();
        return $row ? $this->_fromRow((array) $row) : null;
    }

    /**
     * Retrieve a PriorityArticle by SHA-256 token hash.
     * @param string $tokenHash
     * @return PriorityArticle|null
     */
    public function getByTokenHash($tokenHash)
    {
        $row = Capsule::table('priority_articles')->where('token_hash', (string) $tokenHash)->first();
        return $row ? $this->_fromRow((array) $row) : null;
    }

    /**
     * Retrieve PriorityArticle records filtered by context IDs and optional date range.
     * @param array|null $contextIds Null for all contexts, or array of allowed context IDs.
     * @param array $filters Optional filters: contextId, isActive, enrolledFrom, enrolledTo
     * @return PriorityArticle[]
     */
    public function getMany($contextIds = null, $filters = [])
    {
        $query = Capsule::table('priority_articles');

        if (is_array($contextIds)) {
            if (empty($contextIds)) {
                return [];
            }
            $query->whereIn('context_id', array_map('intval', $contextIds));
        }

        if (!empty($filters['contextId'])) {
            $query->where('context_id', (int) $filters['contextId']);
        }

        if (isset($filters['isActive']) && $filters['isActive'] !== '' && $filters['isActive'] !== null) {
            $query->where('is_active', (int) $filters['isActive']);
        }

        if (!empty($filters['enrolledFrom'])) {
            $query->where('enrolled_at', '>=', date('Y-m-d 00:00:00', strtotime($filters['enrolledFrom'])));
        }

        if (!empty($filters['enrolledTo'])) {
            $query->where('enrolled_at', '<=', date('Y-m-d 23:59:59', strtotime($filters['enrolledTo'])));
        }

        $rows = $query->orderBy('enrolled_at', 'desc')->orderBy('priority_article_id', 'desc')->get();

        $articles = [];
        foreach ($rows as $row) {
            $articles[] = $this->_fromRow((array) $row);
        }
        return $articles;
    }

    /**
     * Insert a new PriorityArticle record.
     * @param PriorityArticle $article
     * @return int Inserted ID
     */
    public function insertObject($article)
    {
        $now = date('Y-m-d H:i:s');
        if (!$article->getEnrolledAt()) {
            $article->setEnrolledAt($now);
        }
        $article->setUpdatedAt($now);

        $id = Capsule::table('priority_articles')->insertGetId(
            [
                'context_id' => $article->getContextId(),
                'submission_id' => $article->getSubmissionId(),
                'token_hash' => $article->getTokenHash(),
                'token_seed' => $article->getTokenSeed(),
                'is_active' => $article->getIsActive() ? 1 : 0,
                'internal_note' => $article->getInternalNote(),
                'author_note' => $article->getAuthorNote(),
                'is_turnitin_waiting' => $article->getIsTurnitinWaiting() ? 1 : 0,
                'turnitin_waiting_since' => $article->getTurnitinWaitingSince(),
                'turnitin_revision_received_at' => $article->getTurnitinRevisionReceivedAt(),
                'enrolled_stage_id' => $article->getEnrolledStageId(),
                'enrolled_round' => $article->getEnrolledRound(),
                'enrolled_by' => $article->getEnrolledBy(),
                'enrolled_at' => $article->getEnrolledAt(),
                'completed_at' => $article->getCompletedAt(),
                'updated_at' => $article->getUpdatedAt(),
            ],
            'priority_article_id',
        );

        $article->setId((int) $id);
        return (int) $id;
    }

    /**
     * Update an existing PriorityArticle record.
     * @param PriorityArticle $article
     * @return int Affected rows
     */
    public function updateObject($article)
    {
        $article->setUpdatedAt(date('Y-m-d H:i:s'));
        return Capsule::table('priority_articles')
            ->where('priority_article_id', (int) $article->getId())
            ->update([
                'context_id' => $article->getContextId(),
                'submission_id' => $article->getSubmissionId(),
                'token_hash' => $article->getTokenHash(),
                'token_seed' => $article->getTokenSeed(),
                'is_active' => $article->getIsActive() ? 1 : 0,
                'internal_note' => $article->getInternalNote(),
                'author_note' => $article->getAuthorNote(),
                'is_turnitin_waiting' => $article->getIsTurnitinWaiting() ? 1 : 0,
                'turnitin_waiting_since' => $article->getTurnitinWaitingSince(),
                'turnitin_revision_received_at' => $article->getTurnitinRevisionReceivedAt(),
                'enrolled_stage_id' => $article->getEnrolledStageId(),
                'enrolled_round' => $article->getEnrolledRound(),
                'enrolled_by' => $article->getEnrolledBy(),
                'enrolled_at' => $article->getEnrolledAt(),
                'completed_at' => $article->getCompletedAt(),
                'updated_at' => $article->getUpdatedAt(),
            ]);
    }

    /**
     * Map database row to PriorityArticle object.
     * @param array $row
     * @return PriorityArticle
     */
    public function _fromRow($row)
    {
        $article = $this->newDataObject();
        $article->setId((int) $row['priority_article_id']);
        $article->setContextId((int) $row['context_id']);
        $article->setSubmissionId((int) $row['submission_id']);
        $article->setTokenHash($row['token_hash']);
        $article->setTokenSeed($row['token_seed']);
        $article->setIsActive((bool) $row['is_active']);
        $article->setInternalNote($row['internal_note']);
        $article->setAuthorNote($row['author_note']);
        $article->setIsTurnitinWaiting((bool) $row['is_turnitin_waiting']);
        $article->setTurnitinWaitingSince($row['turnitin_waiting_since'] ? $this->datetimeFromDB($row['turnitin_waiting_since']) : null);
        $article->setTurnitinRevisionReceivedAt($row['turnitin_revision_received_at'] ? $this->datetimeFromDB($row['turnitin_revision_received_at']) : null);
        $article->setEnrolledStageId((int) $row['enrolled_stage_id']);
        $article->setEnrolledRound((int) $row['enrolled_round']);
        $article->setEnrolledBy((int) $row['enrolled_by']);
        $article->setEnrolledAt($this->datetimeFromDB($row['enrolled_at']));
        $article->setCompletedAt($row['completed_at'] ? $this->datetimeFromDB($row['completed_at']) : null);
        $article->setUpdatedAt($row['updated_at'] ? $this->datetimeFromDB($row['updated_at']) : null);
        return $article;
    }
}
