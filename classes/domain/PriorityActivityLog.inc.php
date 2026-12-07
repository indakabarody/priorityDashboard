<?php
/**
 * @file classes/domain/PriorityActivityLog.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityActivityLog
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief DataObject representing a curated, privacy-safe editorial activity log entry.
 */

import('lib.pkp.classes.core.DataObject');

class PriorityActivityLog extends DataObject
{
    public function getSubmissionId()
    {
        return (int) $this->getData('submissionId');
    }

    public function setSubmissionId($submissionId)
    {
        $this->setData('submissionId', (int) $submissionId);
    }

    public function getEventType()
    {
        return (string) $this->getData('eventType');
    }

    public function setEventType($eventType)
    {
        $this->setData('eventType', (string) $eventType);
    }

    public function getSourceKey()
    {
        return (string) $this->getData('sourceKey');
    }

    public function setSourceKey($sourceKey)
    {
        $this->setData('sourceKey', (string) $sourceKey);
    }

    public function getMessageKey()
    {
        return (string) $this->getData('messageKey');
    }

    public function setMessageKey($messageKey)
    {
        $this->setData('messageKey', (string) $messageKey);
    }

    public function getMessageParams()
    {
        $params = $this->getData('messageParams');
        return is_array($params) ? $params : [];
    }

    public function setMessageParams($messageParams)
    {
        $this->setData('messageParams', is_array($messageParams) ? $messageParams : []);
    }

    public function getActorUserId()
    {
        $userId = $this->getData('actorUserId');
        return $userId !== null ? (int) $userId : null;
    }

    public function setActorUserId($actorUserId)
    {
        $this->setData('actorUserId', $actorUserId !== null ? (int) $actorUserId : null);
    }

    public function getOccurredAt()
    {
        return (string) $this->getData('occurredAt');
    }

    public function setOccurredAt($occurredAt)
    {
        $this->setData('occurredAt', $occurredAt);
    }
}
