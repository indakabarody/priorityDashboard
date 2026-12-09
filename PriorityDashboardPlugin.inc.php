<?php

/**
 * @file plugins/generic/priorityDashboard/PriorityDashboardPlugin.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityDashboardPlugin
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Main GenericPlugin class for the OJS 3.3 Priority Dashboard plugin.
 */

import('lib.pkp.classes.plugins.GenericPlugin');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityDashboardPlugin extends GenericPlugin {
	/** @var array<int, bool> Queued submission IDs awaiting post-persistence synchronization */
	protected $pendingSyncSubmissionIds = [];

	/** @var bool Whether the shutdown flush callback has been registered for this request */
	protected $shutdownSyncRegistered = false;

	/**
	 * @copydoc Plugin::register()
	 */
	public function register($category, $path, $mainContextId = null) {
		$success = parent::register($category, $path, $mainContextId);
		if (!$success) {
			return false;
		}

		// Always register Acron crontab hook so scheduled reminders execute across all enabled journals
		HookRegistry::register('AcronPlugin::parseCronTab', [$this, 'callbackParseCronTab']);

		if (!Config::getVar('general', 'installed') || defined('RUNNING_UPGRADE')) {
			return true;
		}

		$isEnabledInContext = $this->getEnabled($mainContextId);
		$enabledContextIds = $this->getEnabledContextIds();

		if ($isEnabledInContext || !empty($enabledContextIds)) {
			$this->ensureSchemaInstalled();
			$this->registerDaos();

			// Route handler for backend dashboard (/priorityDashboard) and author portal (/priority/{token})
			HookRegistry::register('LoadHandler', [$this, 'callbackLoadHandler']);
		}

		if ($isEnabledInContext) {
			// Inject backend navigation menu and top header reminder badge for authorized users only
			HookRegistry::register('TemplateManager::setupBackendPage', [$this, 'callbackSetupBackendPage']);
			HookRegistry::register('Template::Layout::Backend::HeaderActions', [$this, 'callbackHeaderActions']);

			// Real-time editorial workflow hooks (deferred to post-persistence shutdown sync)
			HookRegistry::register('EditorAction::recordDecision', [$this, 'callbackEditorialSubmissionEvent']);
			HookRegistry::register('EditorAction::addReviewer', [$this, 'callbackEditorialSubmissionEvent']);
			HookRegistry::register('EditorAction::clearReview', [$this, 'callbackEditorialSubmissionEvent']);
			HookRegistry::register('EditorAction::reinstateReview', [$this, 'callbackEditorialSubmissionEvent']);
			HookRegistry::register('ReviewerAction::confirmReview', [$this, 'callbackReviewerConfirmEvent']);
			HookRegistry::register('reviewerreviewstep3form::execute', [$this, 'callbackReviewCompletedEvent']);
			HookRegistry::register('SubmissionFile::add', [$this, 'callbackSubmissionFileEvent']);
			HookRegistry::register('SubmissionFile::edit', [$this, 'callbackSubmissionFileEvent']);
			HookRegistry::register('Submission::edit', [$this, 'callbackSubmissionModifiedEvent']);
			HookRegistry::register('Submission::updateStatus', [$this, 'callbackSubmissionStatusEvent']);
			HookRegistry::register('Publication::publish', [$this, 'callbackPublicationPublishedEvent']);
			HookRegistry::register('Publication::edit', [$this, 'callbackPublicationEditedEvent']);
		}

		return true;
	}

	/**
	 * @copydoc Plugin::getDisplayName()
	 */
	public function getDisplayName() {
		return __('plugins.generic.priorityDashboard.displayName');
	}

	/**
	 * @copydoc Plugin::getDescription()
	 */
	public function getDescription() {
		return __('plugins.generic.priorityDashboard.description');
	}

	/**
	 * @copydoc Plugin::getInstallMigration()
	 */
	public function getInstallMigration() {
		$this->import('PriorityDashboardSchemaMigration');
		return new PriorityDashboardSchemaMigration();
	}

	/**
	 * @copydoc LazyLoadPlugin::setEnabled()
	 */
	public function setEnabled($enabled) {
		if ($enabled) {
			$this->ensureSchemaInstalled();
		}
		parent::setEnabled($enabled);
	}

	/**
	 * Ensure database tables exist even when plugin is installed via manual directory copy.
	 * @return void
	 */
	public function ensureSchemaInstalled() {
		try {
			if (!Capsule::schema()->hasTable('priority_articles')) {
				$migration = $this->getInstallMigration();
				$migration->up();
			}
		} catch (Exception $e) {
			error_log('PriorityDashboardPlugin schema check error: ' . $e->getMessage());
		}
	}

	/**
	 * Register plugin DAOs in OJS DAORegistry safely without triggering unrecognized-DAO fatalError.
	 * @return void
	 */
	public function registerDaos() {
		$daos =& DAORegistry::getDAOs();
		if (isset($daos['PriorityArticleDAO'])) {
			return;
		}
		$this->import('classes.domain.PriorityConstants');
		$this->import('classes.dao.PriorityArticleDAO');
		$this->import('classes.dao.PrioritySlaConfigDAO');
		$this->import('classes.dao.PriorityStageLogDAO');
		$this->import('classes.dao.PriorityActivityLogDAO');
		$this->import('classes.dao.PriorityReminderDAO');
		$this->import('classes.dao.PriorityHolidayDAO');
		$this->import('classes.dao.PriorityAccessDAO');

		DAORegistry::registerDAO('PriorityArticleDAO', new PriorityArticleDAO());
		DAORegistry::registerDAO('PrioritySlaConfigDAO', new PrioritySlaConfigDAO());
		DAORegistry::registerDAO('PriorityStageLogDAO', new PriorityStageLogDAO());
		DAORegistry::registerDAO('PriorityActivityLogDAO', new PriorityActivityLogDAO());
		DAORegistry::registerDAO('PriorityReminderDAO', new PriorityReminderDAO());
		DAORegistry::registerDAO('PriorityHolidayDAO', new PriorityHolidayDAO());
		DAORegistry::registerDAO('PriorityAccessDAO', new PriorityAccessDAO());
	}

	/**
	 * Build and return the service container used by handlers and scheduled tasks.
	 * @return array
	 */
	public function getServices() {
		$this->registerDaos();
		$this->import('classes.services.PriorityCalendarService');
		$this->import('classes.services.PrioritySlaService');
		$this->import('classes.services.PriorityTokenService');
		$this->import('classes.services.PriorityWorkflowSynchronizer');
		$this->import('classes.services.PriorityAuthorizationService');
		$this->import('classes.services.PriorityComplianceReportService');
		$this->import('classes.services.PriorityNotificationService');
		$this->import('classes.services.PriorityCsvExportService');
		$this->import('classes.qr.PriorityQrCodeGenerator');

		$articleDao = DAORegistry::getDAO('PriorityArticleDAO');
		$slaConfigDao = DAORegistry::getDAO('PrioritySlaConfigDAO');
		$stageLogDao = DAORegistry::getDAO('PriorityStageLogDAO');
		$activityLogDao = DAORegistry::getDAO('PriorityActivityLogDAO');
		$reminderDao = DAORegistry::getDAO('PriorityReminderDAO');
		$holidayDao = DAORegistry::getDAO('PriorityHolidayDAO');
		$accessDao = DAORegistry::getDAO('PriorityAccessDAO');

		$calendarService = new PriorityCalendarService();
		$slaService = new PrioritySlaService($calendarService);
		$tokenService = new PriorityTokenService();
		$synchronizer = new PriorityWorkflowSynchronizer(
			$articleDao,
			$stageLogDao,
			$activityLogDao,
			$slaConfigDao,
			$holidayDao,
			$calendarService,
			$slaService
		);
		$authService = new PriorityAuthorizationService($accessDao);
		$reportService = new PriorityComplianceReportService($articleDao, $synchronizer);
		$notificationService = new PriorityNotificationService(
			$articleDao,
			$reminderDao,
			$accessDao,
			$holidayDao,
			$synchronizer,
			$calendarService,
			null,
			$slaConfigDao,
			$stageLogDao
		);
		$csvExportService = new PriorityCsvExportService();
		$qrGenerator = new PriorityQrCodeGenerator();

		return [
			'articleDao' => $articleDao,
			'slaConfigDao' => $slaConfigDao,
			'stageLogDao' => $stageLogDao,
			'activityLogDao' => $activityLogDao,
			'reminderDao' => $reminderDao,
			'holidayDao' => $holidayDao,
			'accessDao' => $accessDao,
			'calendarService' => $calendarService,
			'slaService' => $slaService,
			'tokenService' => $tokenService,
			'synchronizer' => $synchronizer,
			'authService' => $authService,
			'reportService' => $reportService,
			'notificationService' => $notificationService,
			'csvExportService' => $csvExportService,
			'qrGenerator' => $qrGenerator,
		];
	}

	/**
	 * Retrieve all journal context IDs where this plugin is currently enabled.
	 * @return int[]
	 */
	public function getEnabledContextIds() {
		try {
			if (!Capsule::schema()->hasTable('plugin_settings')) {
				return [];
			}
			$rows = Capsule::table('plugin_settings')
				->where('plugin_name', strtolower($this->getName()))
				->where('setting_name', 'enabled')
				->where('context_id', '>', 0)
				->get(['context_id', 'setting_value']);

			$ids = [];
			foreach ($rows as $row) {
				if ((bool) $row->setting_value) {
					$ids[] = (int) $row->context_id;
				}
			}
			return $ids;
		} catch (Exception $e) {
			return [];
		}
	}

	/**
	 * Get configured approaching deadline reminder threshold (default: 2 working days) for a journal.
	 * @param int $contextId
	 * @return int
	 */
	public function getApproachingThresholdDays($contextId) {
		$val = $this->getSetting((int) $contextId, 'approachingThresholdDays');
		if ($val === null || $val === '') {
			return PriorityConstants::DEFAULT_APPROACHING_THRESHOLD_DAYS;
		}
		return max(0, (int) $val);
	}

	/**
	 * Get optional custom support contact URL/email for the Author Portal button.
	 * @param int $contextId
	 * @return string|null
	 */
	public function getSupportContact($contextId) {
		$val = $this->getSetting((int) $contextId, 'supportContact');
		return $val !== null && trim((string) $val) !== '' ? trim((string) $val) : null;
	}

	/**
	 * Get configured working days (ISO-8601: 1=Mon .. 7=Sun) for a journal.
	 * Defaults to Monday-Friday ([1, 2, 3, 4, 5]).
	 * @param int $contextId
	 * @return int[]
	 */
	public function getWorkingDays($contextId) {
		$raw = $this->getSetting((int) $contextId, 'workingDays');
		return $this->parseWorkingDaysSetting($raw);
	}

	/**
	 * Parse and validate a working-days setting value (array or comma-separated string).
	 * @param mixed $raw
	 * @return int[]
	 */
	public function parseWorkingDaysSetting($raw) {
		$days = [];
		if (is_array($raw)) {
			$items = $raw;
		} elseif (is_string($raw) && trim($raw) !== '') {
			$items = explode(',', $raw);
		} else {
			return PriorityConstants::DEFAULT_WORKING_DAYS;
		}

		foreach ($items as $item) {
			$d = (int) trim((string) $item);
			if ($d >= 1 && $d <= 7 && !in_array($d, $days, true)) {
				$days[] = $d;
			}
		}
		sort($days);
		return !empty($days) ? $days : PriorityConstants::DEFAULT_WORKING_DAYS;
	}

	/**
	 * @copydoc Plugin::getActions()
	 */
	public function getActions($request, $actionArgs) {
		$actions = parent::getActions($request, $actionArgs);
		if (!$this->getEnabled()) {
			return $actions;
		}

		$router = $request->getRouter();
		$dispatcher = $request->getDispatcher();
		$user = $request->getUser();
		$context = $request->getContext();
		$services = $this->getServices();

		import('lib.pkp.classes.linkAction.LinkAction');
		import('lib.pkp.classes.linkAction.request.AjaxModal');
		import('lib.pkp.classes.linkAction.request.RedirectAction');

		if (!$user) {
			return $actions;
		}

		$isSiteAdmin = $services['authService']->isSiteAdmin($user->getId());
		$canAccess = $services['authService']->canAccessDashboard(
			$user->getId(),
			$context ? $context->getId() : null,
			$this->getEnabledContextIds()
		);

		if ($isSiteAdmin) {
			$settingsAction = new LinkAction(
				'settings',
				new AjaxModal(
					$router->url($request, null, null, 'manage', null, [
						'verb' => 'settings',
						'plugin' => $this->getName(),
						'category' => 'generic',
					]),
					$this->getDisplayName()
				),
				__('manager.plugins.settings'),
				null
			);
			array_unshift($actions, $settingsAction);
		}

		if ($canAccess) {
			$dashboardUrl = $dispatcher->url($request, ROUTE_PAGE, null, 'priorityDashboard', 'index');
			$dashboardAction = new LinkAction(
				'openDashboard',
				new RedirectAction($dashboardUrl),
				__('plugins.generic.priorityDashboard.nav.menuTitle'),
				null
			);
			array_unshift($actions, $dashboardAction);
		}

		return $actions;
	}

	/**
	 * @copydoc Plugin::manage()
	 */
	public function manage($args, $request) {
		switch ($request->getUserVar('verb')) {
			case 'settings':
				import('lib.pkp.classes.core.JSONMessage');
				$user = $request->getUser();
				$services = $this->getServices();
				if (!$user || !$services['authService']->isSiteAdmin($user->getId())) {
					return new JSONMessage(false, __('plugins.generic.priorityDashboard.error.accessDenied'));
				}

				$this->import('classes.form.PriorityDashboardSettingsForm');
				$form = new PriorityDashboardSettingsForm($this);

				if (!$request->getUserVar('save')) {
					$form->initData();
					return new JSONMessage(true, $form->fetch($request));
				}

				$form->readInputData();
				if ($form->validate()) {
					$form->execute();
					return new JSONMessage(true);
				}
				return new JSONMessage(true, $form->fetch($request));
		}
		return parent::manage($args, $request);
	}

	/**
	 * Register scheduledTasks.xml with AcronPlugin.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackParseCronTab($hookName, $args) {
		$taskFilesPath = &$args[0];
		$taskFilesPath[] = $this->getPluginPath() . DIRECTORY_SEPARATOR . 'scheduledTasks.xml';
		return false;
	}

	/**
	 * Route /priorityDashboard/* and /priority/{token} requests to custom handlers.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackLoadHandler($hookName, $args) {
		$page = &$args[0];
		$op = &$args[1];
		$sourceFile = &$args[2];

		if ($page === 'priorityDashboard') {
			define('HANDLER_CLASS', 'PriorityDashboardHandler');
			$this->import('pages.PriorityDashboardHandler');
			PriorityDashboardHandler::setPlugin($this);
			return true;
		}

		if ($page === 'priority') {
			define('HANDLER_CLASS', 'PriorityAuthorHandler');
			$this->import('pages.PriorityAuthorHandler');
			PriorityAuthorHandler::setPlugin($this);

			// Support clean URLs /{journal}/priority/{token} where $op is the dynamic token string
			$reservedOps = ['index', 'view', 'verify', 'logout'];
			if (!empty($op) && !in_array($op, $reservedOps, true)) {
				PriorityAuthorHandler::setRequestedToken($op);
				$op = 'view';
			}
			return true;
		}

		return false;
	}

	/**
	 * Inject 'Priority Dashboard' into the OJS 3.3 backend sidebar ONLY for Site Admins and Assigned Users,
	 * and register backend CSS so the header reminder badge renders properly on all backend pages.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackSetupBackendPage($hookName, $args) {
		$request = Application::get()->getRequest();
		$user = $request->getUser();
		if (!$user) {
			return false;
		}

		$context = $request->getContext();
		$contextId = $context ? $context->getId() : null;
		$services = $this->getServices();
		$enabledContextIds = $this->getEnabledContextIds();

		if (!$services['authService']->canAccessDashboard($user->getId(), $contextId, $enabledContextIds)) {
			return false;
		}

		$templateMgr = TemplateManager::getManager($request);
		$dispatcher = $request->getDispatcher();
		$router = $request->getRouter();
		$menu = (array) $templateMgr->getState('menu');

		// Ensure plugin stylesheet is available across all backend pages for the header badge
		$cssUrl = $request->getBaseUrl() . '/' . $this->getPluginPath() . '/styles/priorityDashboard.css';
		$templateMgr->addStyleSheet('priorityDashboardBackendCss', $cssUrl, ['contexts' => 'backend']);

		$menu['priorityDashboard'] = [
			'name' => __('plugins.generic.priorityDashboard.nav.menuTitle'),
			'url' => $dispatcher->url($request, ROUTE_PAGE, null, 'priorityDashboard', 'index'),
			'isCurrent' => $router->getRequestedPage($request) === 'priorityDashboard',
		];

		// Ensure sidebar navigation renders even for assigned users who otherwise have only 1 default menu item
		if (count($menu) === 1) {
			$menu['profileShortcut'] = [
				'name' => __('user.profile'),
				'url' => $dispatcher->url($request, ROUTE_PAGE, null, 'user', 'profile'),
				'isCurrent' => false,
			];
		}

		$templateMgr->setState(['menu' => $menu]);
		return false;
	}

	/**
	 * Display active Priority reminder counter badge in OJS backend header for authorized users.
	 * Uses lightweight read-only stage log evaluation to avoid heavy write-sync on every backend click.
	 * @param string $hookName
	 * @param array $params
	 * @return bool
	 */
	public function callbackHeaderActions($hookName, $params) {
		$smarty = $params[1];
		$output = &$params[2];

		$request = Application::get()->getRequest();
		$user = $request->getUser();
		$context = $request->getContext();
		if (!$user || !$context) {
			return false;
		}

		$services = $this->getServices();
		$enabledIds = $this->getEnabledContextIds();
		if (!$services['authService']->canAccessDashboard($user->getId(), $context->getId(), $enabledIds)) {
			return false;
		}

		$badgeCount = $services['notificationService']->countUnacknowledgedAlertsForContext($context->getId());
		if ($badgeCount <= 0) {
			return false;
		}

		$dispatcher = $request->getDispatcher();
		$smarty->assign([
			'priorityBadgeUrl' => $dispatcher->url($request, ROUTE_PAGE, null, 'priorityDashboard', 'index'),
			'priorityBadgeCount' => $badgeCount,
		]);
		$output .= $smarty->fetch($this->getTemplateResource('headerBadge.tpl'));
		return false;
	}

	/**
	 * Queue Priority synchronization when an editor decision or reviewer assignment hook fires.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackEditorialSubmissionEvent($hookName, $args) {
		$submission = $args[0] ?? null;
		if ($submission && is_object($submission) && method_exists($submission, 'getId')) {
			$this->queueSubmissionSync((int) $submission->getId());
		}
		return false;
	}

	/**
	 * Queue Priority synchronization when a reviewer confirms or declines a review request.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackReviewerConfirmEvent($hookName, $args) {
		$submission = $args[1] ?? null;
		if ($submission && is_object($submission) && method_exists($submission, 'getId')) {
			$this->queueSubmissionSync((int) $submission->getId());
		}
		return false;
	}

	/**
	 * Queue Priority synchronization when a reviewer submits a completed review.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackReviewCompletedEvent($hookName, $args) {
		$form = $args[0] ?? null;
		if ($form && is_object($form) && method_exists($form, 'getReviewAssignment')) {
			$reviewAssignment = $form->getReviewAssignment();
			if ($reviewAssignment && method_exists($reviewAssignment, 'getSubmissionId')) {
				$this->queueSubmissionSync((int) $reviewAssignment->getSubmissionId());
			}
		}
		return false;
	}

	/**
	 * Queue Priority synchronization when a submission file is uploaded or updated.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackSubmissionFileEvent($hookName, $args) {
		$submissionFile = $args[0] ?? null;
		if ($submissionFile && is_object($submissionFile) && method_exists($submissionFile, 'getData')) {
			$subId = (int) $submissionFile->getData('submissionId');
			if ($subId > 0) {
				$this->queueSubmissionSync($subId);
			}
		}
		return false;
	}

	/**
	 * Queue Priority synchronization when a submission stage or metadata is updated.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackSubmissionModifiedEvent($hookName, $args) {
		$newSubmission = $args[0] ?? null;
		if ($newSubmission && is_object($newSubmission) && method_exists($newSubmission, 'getId')) {
			$this->queueSubmissionSync((int) $newSubmission->getId());
		}
		return false;
	}

	/**
	 * Queue Priority synchronization when submission status updates.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackSubmissionStatusEvent($hookName, $args) {
		$submission = $args[1] ?? null;
		if ($submission && is_object($submission) && method_exists($submission, 'getId')) {
			$this->queueSubmissionSync((int) $submission->getId());
		}
		return false;
	}

	/**
	 * Queue Priority synchronization when a publication is published.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackPublicationPublishedEvent($hookName, $args) {
		$submission = $args[2] ?? null;
		if ($submission && is_object($submission) && method_exists($submission, 'getId')) {
			$this->queueSubmissionSync((int) $submission->getId());
		}
		return false;
	}

	/**
	 * Queue Priority synchronization when publication metadata (such as issueId plotting) changes.
	 * @param string $hookName
	 * @param array $args
	 * @return bool
	 */
	public function callbackPublicationEditedEvent($hookName, $args) {
		$newPublication = $args[0] ?? null;
		if ($newPublication && is_object($newPublication) && method_exists($newPublication, 'getData')) {
			$subId = (int) $newPublication->getData('submissionId');
			if ($subId > 0) {
				$this->queueSubmissionSync($subId);
			}
		}
		return false;
	}

	/**
	 * Defer submission synchronization until request shutdown so OJS 3.3 pre-write hooks
	 * (EditorAction::recordDecision, addReviewer, Submission::edit, etc.) have persisted to DB first.
	 * @param int $submissionId
	 * @return void
	 */
	protected function queueSubmissionSync($submissionId) {
		$submissionId = (int) $submissionId;
		if ($submissionId <= 0) {
			return;
		}
		$this->pendingSyncSubmissionIds[$submissionId] = true;
		if (!$this->shutdownSyncRegistered) {
			$this->shutdownSyncRegistered = true;
			register_shutdown_function([$this, 'flushPendingSyncs']);
		}
	}

	/**
	 * Flush all queued post-persistence submission synchronizations.
	 * @return void
	 */
	public function flushPendingSyncs() {
		if (empty($this->pendingSyncSubmissionIds)) {
			return;
		}
		$ids = array_keys($this->pendingSyncSubmissionIds);
		$this->pendingSyncSubmissionIds = [];
		foreach ($ids as $submissionId) {
			$this->syncSubmissionIfPriority($submissionId);
		}
	}

	/**
	 * Helper to synchronize a submission only if it is registered as a Priority article.
	 * @param int $submissionId
	 * @return void
	 */
	protected function syncSubmissionIfPriority($submissionId) {
		try {
			$services = $this->getServices();
			$priorityArticle = $services['articleDao']->getBySubmissionId((int) $submissionId);
			if ($priorityArticle) {
				$threshold = $this->getApproachingThresholdDays($priorityArticle->getContextId());
				$services['synchronizer']->synchronize($priorityArticle, [
					'approachingThresholdDays' => $threshold,
				]);
			}
		} catch (Exception $e) {
			error_log('PriorityDashboardPlugin sync hook error: ' . $e->getMessage());
		}
	}
}
