<?php
/**
 * @file classes/domain/PriorityReminder.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityReminder
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief DataObject representing an SLA or Turnitin reminder and its JM action record.
 */

import('lib.pkp.classes.core.DataObject');

class PriorityReminder extends DataObject
{
    public function getContextId()
    {
        return (int) $this->getData('contextId');
    }

    public function setContextId($contextId)
    {
        $this->setData('contextId', (int) $contextId);
    }

    public function getSubmissionId()
    {
        return (int) $this->getData('submissionId');
    }

    public function setSubmissionId($submissionId)
    {
        $this->setData('submissionId', (int) $submissionId);
    }

    public function getStageLogId()
    {
        $id = $this->getData('stageLogId');
        return $id !== null ? (int) $id : null;
    }

    public function setStageLogId($stageLogId)
    {
        $this->setData('stageLogId', $stageLogId !== null ? (int) $stageLogId : null);
    }

    public function getReminderType()
    {
        return (string) $this->getData('reminderType');
    }

    public function setReminderType($reminderType)
    {
        $this->setData('reminderType', (string) $reminderType);
    }

    public function getReferenceDate()
    {
        return (string) $this->getData('referenceDate');
    }

    public function setReferenceDate($referenceDate)
    {
        $this->setData('referenceDate', (string) $referenceDate);
    }

    public function getSentToUserId()
    {
        $id = $this->getData('sentToUserId');
        return $id !== null ? (int) $id : null;
    }

    public function setSentToUserId($sentToUserId)
    {
        $this->setData('sentToUserId', $sentToUserId !== null ? (int) $sentToUserId : null);
    }

    public function getSentAt()
    {
        return (string) $this->getData('sentAt');
    }

    public function setSentAt($sentAt)
    {
        $this->setData('sentAt', $sentAt);
    }

    public function getAcknowledgedBy()
    {
        $id = $this->getData('acknowledgedBy');
        return $id !== null ? (int) $id : null;
    }

    public function setAcknowledgedBy($acknowledgedBy)
    {
        $this->setData('acknowledgedBy', $acknowledgedBy !== null ? (int) $acknowledgedBy : null);
    }

    public function getAcknowledgedAt()
    {
        return $this->getData('acknowledgedAt');
    }

    public function setAcknowledgedAt($acknowledgedAt)
    {
        $this->setData('acknowledgedAt', $acknowledgedAt);
    }

    public function getActionNote()
    {
        return $this->getData('actionNote');
    }

    public function setActionNote($actionNote)
    {
        $this->setData('actionNote', $actionNote);
    }
}
