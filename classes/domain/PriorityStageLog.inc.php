<?php
/**
 * @file classes/domain/PriorityStageLog.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityStageLog
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief DataObject representing SLA tracking state for a submission stage or review round.
 */

import('lib.pkp.classes.core.DataObject');

class PriorityStageLog extends DataObject
{
    public function getSubmissionId()
    {
        return (int) $this->getData('submissionId');
    }

    public function setSubmissionId($submissionId)
    {
        $this->setData('submissionId', (int) $submissionId);
    }

    public function getStageKey()
    {
        return (string) $this->getData('stageKey');
    }

    public function setStageKey($stageKey)
    {
        $this->setData('stageKey', (string) $stageKey);
    }

    public function getRound()
    {
        return (int) $this->getData('round');
    }

    public function setRound($round)
    {
        $this->setData('round', (int) $round);
    }

    public function getSubRound()
    {
        return (int) $this->getData('subRound');
    }

    public function setSubRound($subRound)
    {
        $this->setData('subRound', (int) $subRound);
    }

    public function getStartedAt()
    {
        return $this->getData('startedAt');
    }

    public function setStartedAt($startedAt)
    {
        $this->setData('startedAt', $startedAt);
    }

    public function getDueAt()
    {
        return $this->getData('dueAt');
    }

    public function setDueAt($dueAt)
    {
        $this->setData('dueAt', $dueAt);
    }

    public function getCompletedAt()
    {
        return $this->getData('completedAt');
    }

    public function setCompletedAt($completedAt)
    {
        $this->setData('completedAt', $completedAt);
    }

    public function getPausedSince()
    {
        return $this->getData('pausedSince');
    }

    public function setPausedSince($pausedSince)
    {
        $this->setData('pausedSince', $pausedSince);
    }

    public function getPausedDays()
    {
        return (int) $this->getData('pausedDays');
    }

    public function setPausedDays($pausedDays)
    {
        $this->setData('pausedDays', (int) $pausedDays);
    }

    public function getNetDays()
    {
        return (int) $this->getData('netDays');
    }

    public function setNetDays($netDays)
    {
        $this->setData('netDays', (int) $netDays);
    }

    public function getTargetDays()
    {
        return (int) $this->getData('targetDays');
    }

    public function setTargetDays($targetDays)
    {
        $this->setData('targetDays', (int) $targetDays);
    }

    public function getDayType()
    {
        return (string) $this->getData('dayType');
    }

    public function setDayType($dayType)
    {
        $this->setData('dayType', (string) $dayType);
    }

    public function getSlaStatus()
    {
        return (string) $this->getData('slaStatus');
    }

    public function setSlaStatus($slaStatus)
    {
        $this->setData('slaStatus', (string) $slaStatus);
    }

    public function getIsManualTransition()
    {
        return (bool) $this->getData('isManualTransition');
    }

    public function setIsManualTransition($isManualTransition)
    {
        $this->setData('isManualTransition', $isManualTransition ? 1 : 0);
    }
}
