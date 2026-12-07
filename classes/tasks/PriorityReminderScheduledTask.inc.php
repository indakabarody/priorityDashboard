<?php
/**
 * @file classes/tasks/PriorityReminderScheduledTask.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityReminderScheduledTask
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief OJS 3.3 ScheduledTask executing daily SLA calculation, missed-task catch-up digest reminders,
 * and 12-month access log retention cleanup.
 */

import('lib.pkp.classes.scheduledTask.ScheduledTask');

class PriorityReminderScheduledTask extends ScheduledTask
{
    /**
     * @copydoc ScheduledTask::getName()
     */
    public function getName()
    {
        return __('plugins.generic.priorityDashboard.task.name');
    }

    /**
     * @copydoc ScheduledTask::executeActions()
     */
    protected function executeActions()
    {
        $plugin = PluginRegistry::getPlugin('generic', 'prioritydashboardplugin');
        if (!$plugin) {
            PluginRegistry::loadCategory('generic');
            $plugin = PluginRegistry::getPlugin('generic', 'prioritydashboardplugin');
        }
        if (!$plugin) {
            import('plugins.generic.priorityDashboard.PriorityDashboardPlugin');
            $plugin = new PriorityDashboardPlugin();
            $plugin->addLocaleData();
        }

        $plugin->ensureSchemaInstalled();
        $services = $plugin->getServices();
        $enabledContextIds = $plugin->getEnabledContextIds();

        if (empty($enabledContextIds)) {
            $this->addExecutionLogEntry(__('plugins.generic.priorityDashboard.task.noEnabledJournals'));
            return true;
        }

        $lastRunDate = $plugin->getSetting(0, 'lastScheduledRunDate');
        $baseUrl = rtrim((string) Config::getVar('general', 'base_url'), '/') . '/index.php/index/priorityDashboard';

        $result = $services['notificationService']->dispatchScheduledDigests($enabledContextIds, $baseUrl, $lastRunDate ?: null);

        // Enforce 12-month retention policy on access verification attempts
        $purgedRows = $services['accessDao']->purgeExpiredAccessAttempts(PriorityConstants::DEFAULT_ACCESS_LOG_RETENTION_MONTHS);

        $plugin->updateSetting(0, 'lastScheduledRunDate', date('Y-m-d'), 'string');

        $this->addExecutionLogEntry(
            __('plugins.generic.priorityDashboard.task.completedSummary', [
                'digestsSent' => $result['digestsSent'],
                'remindersLogged' => $result['remindersLogged'],
                'purgedRows' => $purgedRows,
            ]),
        );

        return true;
    }
}
