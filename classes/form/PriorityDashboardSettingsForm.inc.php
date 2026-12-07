<?php
/**
 * @file classes/form/PriorityDashboardSettingsForm.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityDashboardSettingsForm
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Per-journal SLA and contact configuration modal form in Website Settings -> Plugins.
 */

import('lib.pkp.classes.form.Form');
import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

class PriorityDashboardSettingsForm extends Form
{
    /** @var PriorityDashboardPlugin */
    public $plugin;

    /**
     * Constructor.
     * @param PriorityDashboardPlugin $plugin
     */
    public function __construct($plugin)
    {
        parent::__construct($plugin->getTemplateResource('settings.tpl'));
        $this->plugin = $plugin;

        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    /**
     * @copydoc Form::initData()
     */
    public function initData()
    {
        $context = Application::get()->getRequest()->getContext();
        $contextId = $context ? $context->getId() : 0;
        $services = $this->plugin->getServices();
        $configs = $services['slaConfigDao']->getConfigByContextId($contextId);

        $this->setData('initialMinDays', $configs[PriorityConstants::SLA_KEY_INITIAL_SCREENING]['minDays']);
        $this->setData('initialTargetDays', $configs[PriorityConstants::SLA_KEY_INITIAL_SCREENING]['targetDays']);
        $this->setData('initialDayType', $configs[PriorityConstants::SLA_KEY_INITIAL_SCREENING]['dayType']);
        $this->setData('reviewRound1Days', $configs[PriorityConstants::SLA_KEY_REVIEW_ROUND_1]['targetDays']);
        $this->setData('reviewRoundNextDays', $configs[PriorityConstants::SLA_KEY_REVIEW_ROUND_NEXT]['targetDays']);
        $this->setData('approachingThresholdDays', $this->plugin->getApproachingThresholdDays($contextId));
        $this->setData('supportContact', $this->plugin->getSupportContact($contextId));
        $this->setData('workingDays', $this->plugin->getWorkingDays($contextId));

        parent::initData();
    }

    /**
     * @copydoc Form::readInputData()
     */
    public function readInputData()
    {
        $this->readUserVars(['initialMinDays', 'initialTargetDays', 'initialDayType', 'reviewRound1Days', 'reviewRoundNextDays', 'approachingThresholdDays', 'supportContact', 'workingDays']);
        parent::readInputData();
    }

    /**
     * @copydoc Form::fetch()
     */
    public function fetch($request, $template = null, $display = false)
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'pluginName' => $this->plugin->getName(),
            'dayTypeOptions' => [
                PriorityConstants::DAY_TYPE_WORKING => __('plugins.generic.priorityDashboard.unit.workingDays'),
                PriorityConstants::DAY_TYPE_CALENDAR => __('plugins.generic.priorityDashboard.unit.calendarDays'),
            ],
            'weekdayOptions' => [
                1 => __('plugins.generic.priorityDashboard.weekday.1'),
                2 => __('plugins.generic.priorityDashboard.weekday.2'),
                3 => __('plugins.generic.priorityDashboard.weekday.3'),
                4 => __('plugins.generic.priorityDashboard.weekday.4'),
                5 => __('plugins.generic.priorityDashboard.weekday.5'),
                6 => __('plugins.generic.priorityDashboard.weekday.6'),
                7 => __('plugins.generic.priorityDashboard.weekday.7'),
            ],
        ]);
        return parent::fetch($request, $template, $display);
    }

    /**
     * @copydoc Form::execute()
     */
    public function execute(...$functionArgs)
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        $contextId = $context ? $context->getId() : 0;
        $services = $this->plugin->getServices();

        $initialMin = max(1, (int) $this->getData('initialMinDays'));
        $initialTarget = max($initialMin, (int) $this->getData('initialTargetDays'));
        $initialDayType = $this->getData('initialDayType') === PriorityConstants::DAY_TYPE_CALENDAR ? PriorityConstants::DAY_TYPE_CALENDAR : PriorityConstants::DAY_TYPE_WORKING;
        $r1Days = max(1, (int) $this->getData('reviewRound1Days'));
        $rNextDays = max(1, (int) $this->getData('reviewRoundNextDays'));
        $threshold = max(0, (int) $this->getData('approachingThresholdDays'));

        $services['slaConfigDao']->upsertStageConfig($contextId, PriorityConstants::SLA_KEY_INITIAL_SCREENING, $initialMin, $initialTarget, $initialDayType, true);
        $services['slaConfigDao']->upsertStageConfig($contextId, PriorityConstants::SLA_KEY_REVIEW_ROUND_1, $r1Days, $r1Days, PriorityConstants::DAY_TYPE_WORKING, true);
        $services['slaConfigDao']->upsertStageConfig($contextId, PriorityConstants::SLA_KEY_REVIEW_ROUND_NEXT, $rNextDays, $rNextDays, PriorityConstants::DAY_TYPE_WORKING, true);

        $this->plugin->updateSetting($contextId, 'approachingThresholdDays', $threshold, 'int');
        $this->plugin->updateSetting($contextId, 'supportContact', trim((string) $this->getData('supportContact')), 'string');
        $workingDays = $this->plugin->parseWorkingDaysSetting($this->getData('workingDays'));
        $this->plugin->updateSetting($contextId, 'workingDays', implode(',', $workingDays), 'string');

        import('classes.notification.NotificationManager');
        $notificationMgr = new NotificationManager();
        $notificationMgr->createTrivialNotification($request->getUser()->getId(), NOTIFICATION_TYPE_SUCCESS, ['contents' => __('common.changesSaved')]);

        return parent::execute(...$functionArgs);
    }
}
