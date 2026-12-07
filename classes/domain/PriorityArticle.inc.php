<?php
/**
 * @file classes/domain/PriorityArticle.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityArticle
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief DataObject representing an article enrolled in the Priority track.
 */

import('lib.pkp.classes.core.DataObject');

class PriorityArticle extends DataObject
{
    /**
     * Get context (journal) ID.
     * @return int
     */
    public function getContextId()
    {
        return (int) $this->getData('contextId');
    }

    /**
     * Set context (journal) ID.
     * @param int $contextId
     */
    public function setContextId($contextId)
    {
        $this->setData('contextId', (int) $contextId);
    }

    /**
     * Get OJS submission ID.
     * @return int
     */
    public function getSubmissionId()
    {
        return (int) $this->getData('submissionId');
    }

    /**
     * Set OJS submission ID.
     * @param int $submissionId
     */
    public function setSubmissionId($submissionId)
    {
        $this->setData('submissionId', (int) $submissionId);
    }

    /**
     * Get SHA-256 token hash.
     * @return string
     */
    public function getTokenHash()
    {
        return (string) $this->getData('tokenHash');
    }

    /**
     * Set SHA-256 token hash.
     * @param string $tokenHash
     */
    public function setTokenHash($tokenHash)
    {
        $this->setData('tokenHash', (string) $tokenHash);
    }

    /**
     * Get server-side token derivation seed.
     * @return string
     */
    public function getTokenSeed()
    {
        return (string) $this->getData('tokenSeed');
    }

    /**
     * Set server-side token derivation seed.
     * @param string $tokenSeed
     */
    public function setTokenSeed($tokenSeed)
    {
        $this->setData('tokenSeed', (string) $tokenSeed);
    }

    /**
     * Check whether the link is active.
     * @return bool
     */
    public function getIsActive()
    {
        return (bool) $this->getData('isActive');
    }

    /**
     * Set link active state.
     * @param bool $isActive
     */
    public function setIsActive($isActive)
    {
        $this->setData('isActive', $isActive ? 1 : 0);
    }

    /**
     * Get internal note (never exposed to author).
     * @return string|null
     */
    public function getInternalNote()
    {
        return $this->getData('internalNote');
    }

    /**
     * Set internal note.
     * @param string|null $internalNote
     */
    public function setInternalNote($internalNote)
    {
        $this->setData('internalNote', $internalNote);
    }

    /**
     * Get note visible to author.
     * @return string|null
     */
    public function getAuthorNote()
    {
        return $this->getData('authorNote');
    }

    /**
     * Set note visible to author.
     * @param string|null $authorNote
     */
    public function setAuthorNote($authorNote)
    {
        $this->setData('authorNote', $authorNote);
    }

    /**
     * Check whether JM manually flagged Initial Screening as waiting for Turnitin author revision.
     * @return bool
     */
    public function getIsTurnitinWaiting()
    {
        return (bool) $this->getData('isTurnitinWaiting');
    }

    /**
     * Set Turnitin waiting flag.
     * @param bool $isTurnitinWaiting
     */
    public function setIsTurnitinWaiting($isTurnitinWaiting)
    {
        $this->setData('isTurnitinWaiting', $isTurnitinWaiting ? 1 : 0);
    }

    /**
     * Get timestamp when Turnitin revision pause started.
     * @return string|null
     */
    public function getTurnitinWaitingSince()
    {
        return $this->getData('turnitinWaitingSince');
    }

    /**
     * Set timestamp when Turnitin revision pause started.
     * @param string|null $turnitinWaitingSince
     */
    public function setTurnitinWaitingSince($turnitinWaitingSince)
    {
        $this->setData('turnitinWaitingSince', $turnitinWaitingSince);
    }

    /**
     * Get timestamp when Turnitin author revision was received.
     * @return string|null
     */
    public function getTurnitinRevisionReceivedAt()
    {
        return $this->getData('turnitinRevisionReceivedAt');
    }

    /**
     * Set timestamp when Turnitin author revision was received.
     * @param string|null $turnitinRevisionReceivedAt
     */
    public function setTurnitinRevisionReceivedAt($turnitinRevisionReceivedAt)
    {
        $this->setData('turnitinRevisionReceivedAt', $turnitinRevisionReceivedAt);
    }

    /**
     * Get workflow stage ID when enrolled as Priority.
     * @return int
     */
    public function getEnrolledStageId()
    {
        return (int) $this->getData('enrolledStageId');
    }

    /**
     * Set workflow stage ID when enrolled as Priority.
     * @param int $enrolledStageId
     */
    public function setEnrolledStageId($enrolledStageId)
    {
        $this->setData('enrolledStageId', (int) $enrolledStageId);
    }

    /**
     * Get review round number when enrolled as Priority.
     * @return int
     */
    public function getEnrolledRound()
    {
        return (int) $this->getData('enrolledRound');
    }

    /**
     * Set review round number when enrolled as Priority.
     * @param int $enrolledRound
     */
    public function setEnrolledRound($enrolledRound)
    {
        $this->setData('enrolledRound', (int) $enrolledRound);
    }

    /**
     * Get user ID who enrolled the article.
     * @return int
     */
    public function getEnrolledBy()
    {
        return (int) $this->getData('enrolledBy');
    }

    /**
     * Set user ID who enrolled the article.
     * @param int $enrolledBy
     */
    public function setEnrolledBy($enrolledBy)
    {
        $this->setData('enrolledBy', (int) $enrolledBy);
    }

    /**
     * Get enrollment datetime.
     * @return string
     */
    public function getEnrolledAt()
    {
        return (string) $this->getData('enrolledAt');
    }

    /**
     * Set enrollment datetime.
     * @param string $enrolledAt
     */
    public function setEnrolledAt($enrolledAt)
    {
        $this->setData('enrolledAt', $enrolledAt);
    }

    /**
     * Get completion datetime (published or declined).
     * @return string|null
     */
    public function getCompletedAt()
    {
        return $this->getData('completedAt');
    }

    /**
     * Set completion datetime (published or declined).
     * @param string|null $completedAt
     */
    public function setCompletedAt($completedAt)
    {
        $this->setData('completedAt', $completedAt);
    }

    /**
     * Get last updated datetime.
     * @return string|null
     */
    public function getUpdatedAt()
    {
        return $this->getData('updatedAt');
    }

    /**
     * Set last updated datetime.
     * @param string|null $updatedAt
     */
    public function setUpdatedAt($updatedAt)
    {
        $this->setData('updatedAt', $updatedAt);
    }
}
