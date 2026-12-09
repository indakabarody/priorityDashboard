<?php

/**
 * @file plugins/generic/priorityDashboard/pages/PriorityDashboardHandler.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityDashboardHandler
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Backend request handler for the OJS 3.3 Priority Dashboard (JM Panel, Enrollment,
 * QR/Link Distribution, Turnitin Manual Controls, Compliance Report, CSV Export, and Admin Access/SLA Config).
 */

import('classes.handler.Handler');
import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

use Illuminate\Database\Capsule\Manager as Capsule;

class PriorityDashboardHandler extends Handler {
	/** @var PriorityDashboardPlugin */
	protected static $plugin;

	/** @var bool Marks this handler as an OJS 3.3 backend page so backend.tpl layout is used */
	public $_isBackendPage = true;

	/** @var string[] Whitelist of valid flash notice keys */
	protected static $validNoticeKeys = [
		'enrolledSuccess',
		'enrolledAndEmailed',
		'invalidSubmission',
		'submissionNotFoundInJournal',
		'alreadyEnrolled',
		'emailSentSuccess',
		'emailSendFailed',
		'notesSaved',
		'linkUpdated',
		'turnitinUpdated',
		'reminderActionSaved',
		'slaSaved',
		'holidaySaved',
		'holidayDeleted',
		'accessGranted',
		'accessRevoked',
	];

	/**
	 * Inject plugin reference.
	 * @param PriorityDashboardPlugin $plugin
	 * @return void
	 */
	public static function setPlugin($plugin) {
		self::$plugin = $plugin;
	}

	/**
	 * Enforce strict RBAC on every operation:
	 * - Unauthenticated users redirect to OJS login.
	 * - Users who are neither Site Admin nor explicitly assigned in priority_user_access
	 *   receive HTTP 403 Forbidden and their attempt is logged.
	 *
	 * @param PKPRequest $request
	 * @param bool $requireSiteAdmin True when endpoint requires Site Admin role
	 * @return array{user: User, services: array, allowedContextIds: int[], isSiteAdmin: bool}
	 */
	protected function guardAccess($request, $requireSiteAdmin = false) {
		$user = $request->getUser();
		if (!$user) {
			Validation::redirectLogin();
		}

		$services = self::$plugin->getServices();
		$enabledIds = self::$plugin->getEnabledContextIds();
		$context = $request->getContext();
		$contextId = $context ? (int) $context->getId() : 0;

		$isSiteAdmin = $services['authService']->isSiteAdmin($user->getId());
		$canAccess = $services['authService']->canAccessDashboard(
			$user->getId(),
			$contextId > 0 ? $contextId : null,
			$enabledIds
		);

		if (!$canAccess || ($requireSiteAdmin && !$isSiteAdmin)) {
			$services['authService']->recordDeniedAttempt(
				$contextId,
				$user->getId(),
				$request->getRemoteAddr(),
				$_SERVER['REQUEST_URI'] ?? '/priorityDashboard'
			);
			$deniedTitle = htmlspecialchars(__('plugins.generic.priorityDashboard.error.accessDeniedTitle'), ENT_QUOTES, 'UTF-8');
			$deniedMsg = htmlspecialchars(__('plugins.generic.priorityDashboard.error.accessDenied'), ENT_QUOTES, 'UTF-8');
			header('HTTP/1.0 403 Forbidden');
			echo '<!DOCTYPE html><html><head><meta charset="utf-8"><title>' . $deniedTitle . '</title></head><body><h1>' . $deniedTitle . '</h1><p>' . $deniedMsg . '</p></body></html>';
			exit();
		}

		$allowedContextIds = $services['authService']->getAllowedContextIds($user->getId(), $enabledIds);

		return [
			'user' => $user,
			'services' => $services,
			'allowedContextIds' => $allowedContextIds,
			'isSiteAdmin' => $isSiteAdmin,
		];
	}

	/**
	 * Main JM / Admin Priority Dashboard list, KPI summary, alerts, and enrollment form.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function index($args, $request) {
		$guard = $this->guardAccess($request);
		$services = $guard['services'];
		$allowedContextIds = $guard['allowedContextIds'];

		$filterJournalId = (int) $request->getUserVar('journalId');
		$filterStage = trim((string) $request->getUserVar('stage'));
		$filterStatus = trim((string) $request->getUserVar('slaStatus'));

		$journalsMap = $this->fetchJournalsMap($allowedContextIds);
		$articles = $services['articleDao']->getMany($allowedContextIds, [
			'contextId' => $filterJournalId > 0 && in_array($filterJournalId, $allowedContextIds, true) ? $filterJournalId : null,
		]);

		$allSnapshots = [];
		$rows = [];
		$kpi = [
			'active' => 0,
			'onTrack' => 0,
			'approaching' => 0,
			'overdue' => 0,
			'waitingAuthor' => 0,
		];

		foreach ($articles as $art) {
			$threshold = self::$plugin->getApproachingThresholdDays($art->getContextId());
			$snap = $services['synchronizer']->synchronize($art, ['approachingThresholdDays' => $threshold]);
			if (!$snap) {
				continue;
			}
			$allSnapshots[] = $snap;

			$row = $this->formatDashboardRow($request, $snap, $services);

			// Aggregate KPI metrics across active (unpublished and undeclined) Priority articles
			if (!$snap['isPublished'] && !$snap['isDeclined'] && $row['isLinkValid']) {
				$kpi['active']++;
				switch ($row['currentSlaStatus']) {
					case PriorityConstants::SLA_STATUS_ON_TRACK:
					case PriorityConstants::SLA_STATUS_FOLLOWING_PLOT:
						$kpi['onTrack']++;
						break;
					case PriorityConstants::SLA_STATUS_APPROACHING:
						$kpi['approaching']++;
						break;
					case PriorityConstants::SLA_STATUS_OVERDUE:
						$kpi['overdue']++;
						break;
					case PriorityConstants::SLA_STATUS_WAITING_PARTY:
						$kpi['waitingAuthor']++;
						break;
				}
			}

			if (!$this->matchesDashboardFilters($row, $filterStage, $filterStatus)) {
				continue;
			}

			$rows[] = $row;
		}

		$alertSummary = $services['notificationService']->collectDashboardAlerts($allSnapshots);

		$templateMgr = $this->prepareBackendTemplate($request, __('plugins.generic.priorityDashboard.nav.menuTitle'));
		$templateMgr->assign([
			'isSiteAdmin' => $guard['isSiteAdmin'],
			'journalsMap' => $journalsMap,
			'currentContextId' => $request->getContext() ? (int) $request->getContext()->getId() : 0,
			'filterJournalId' => $filterJournalId,
			'filterStage' => $filterStage,
			'filterStatus' => $filterStatus,
			'kpi' => $kpi,
			'alerts' => $alertSummary['alerts'],
			'articleRows' => $rows,
			'flashNotice' => $this->resolveFlashNotice($request),
			'csrfToken' => $request->getSession()->getCSRFToken(),
		]);

		$templateMgr->display(self::$plugin->getTemplateResource('dashboard.tpl'));
	}

	/**
	 * Enroll a submission into the Priority track.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function enroll($args, $request) {
		$guard = $this->guardAccess($request);
		$this->requirePostWithCsrf($request);

		$services = $guard['services'];
		$allowedContextIds = $guard['allowedContextIds'];

		$targetContextId = (int) $request->getUserVar('contextId');
		$submissionId = (int) $request->getUserVar('submissionId');
		$internalNote = trim((string) $request->getUserVar('internalNote'));
		$authorNote = trim((string) $request->getUserVar('authorNote'));
		$sendEmailNow = (bool) $request->getUserVar('sendEmailNow');

		if (!in_array($targetContextId, $allowedContextIds, true) || $submissionId <= 0) {
			$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'invalidSubmission']);
			return;
		}

		// Validate submission exists in the selected journal and is a completed submission
		$subRow = Capsule::table('submissions')
			->where('submission_id', $submissionId)
			->where('context_id', $targetContextId)
			->first();

		if (!$subRow || (int) $subRow->submission_progress > 0) {
			$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'submissionNotFoundInJournal']);
			return;
		}

		if ($services['articleDao']->getBySubmissionId($submissionId)) {
			$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'alreadyEnrolled']);
			return;
		}

		// Determine current round at enrollment time so earlier stages/rounds are marked 'not_evaluated'
		$currentRound = 0;
		if (Capsule::schema()->hasTable('review_rounds')) {
			$maxRound = Capsule::table('review_rounds')->where('submission_id', $submissionId)->max('round');
			$currentRound = $maxRound ? (int) $maxRound : 0;
		}

		$tokenBundle = $services['tokenService']->generateTokenBundle($submissionId);

		$article = $services['articleDao']->newDataObject();
		$article->setContextId($targetContextId);
		$article->setSubmissionId($submissionId);
		$article->setTokenHash($tokenBundle['tokenHash']);
		$article->setTokenSeed($tokenBundle['seed']);
		$article->setIsActive(true);
		$article->setInternalNote($internalNote !== '' ? $internalNote : null);
		$article->setAuthorNote($authorNote !== '' ? $authorNote : null);
		$article->setEnrolledStageId((int) $subRow->stage_id);
		$article->setEnrolledRound($currentRound);
		$article->setEnrolledBy((int) $guard['user']->getId());
		$article->setEnrolledAt(date('Y-m-d H:i:s'));

		$services['articleDao']->insertObject($article);

		$threshold = self::$plugin->getApproachingThresholdDays($targetContextId);
		$snap = $services['synchronizer']->synchronize($article, ['approachingThresholdDays' => $threshold]);

		$emailSent = false;
		if ($snap) {
			$router = $request->getRouter();
			$dashboardUrl = $router->url($request, $snap['journalPath'] ?: null, 'priorityDashboard', 'index');
			$trackingUrl = $this->buildAuthorTrackingUrl($request, $snap['journalPath'], $tokenBundle['plainToken']);

			// Notify assigned JMs of new Priority article
			$services['notificationService']->notifyAssignedUsersOnEnrollment($snap, $dashboardUrl);

			if ($sendEmailNow) {
				$emailSent = $services['notificationService']->sendAuthorTrackingLinkEmail($snap, $trackingUrl);
			}
		}

		$request->redirect(
			null,
			'priorityDashboard',
			'result',
			[$article->getId()],
			['notice' => $emailSent ? 'enrolledAndEmailed' : 'enrolledSuccess']
		);
	}

	/**
	 * Display Link and QR Code distribution screen for an enrolled Priority article.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function result($args, $request) {
		$guard = $this->guardAccess($request);
		$services = $guard['services'];

		$priorityArticleId = isset($args[0]) ? (int) $args[0] : (int) $request->getUserVar('id');
		$article = $services['articleDao']->getById($priorityArticleId);
		if (!$article || !in_array($article->getContextId(), $guard['allowedContextIds'], true)) {
			$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'invalidSubmission']);
			return;
		}

		$threshold = self::$plugin->getApproachingThresholdDays($article->getContextId());
		$snap = $services['synchronizer']->synchronize($article, ['approachingThresholdDays' => $threshold]);
		if (!$snap) {
			$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'submissionNotFoundInJournal']);
			return;
		}

		$plainToken = $services['tokenService']->derivePlainToken($article->getSubmissionId(), $article->getTokenSeed());
		$trackingUrl = $this->buildAuthorTrackingUrl($request, $snap['journalPath'], $plainToken);
		$qrSvg = $services['qrGenerator']->generateSvg($trackingUrl, 5, 4);
		$validity = $services['tokenService']->evaluateLinkValidity($article);

		$templateMgr = $this->prepareBackendTemplate($request, __('plugins.generic.priorityDashboard.result.pageTitle'));
		$templateMgr->assign([
			'priorityArticle' => $article,
			'snapshot' => $snap,
			'trackingUrl' => $trackingUrl,
			'qrSvgDataUri' => 'data:image/svg+xml;base64,' . base64_encode($qrSvg),
			'isLinkValid' => $validity['isValid'],
			'linkReason' => $validity['reason'],
			'expiresAtFormatted' => $validity['expiresAt'] ? $this->formatLocalizedDate($validity['expiresAt']) : null,
			'flashNotice' => $this->resolveFlashNotice($request),
			'csrfToken' => $request->getSession()->getCSRFToken(),
		]);

		$templateMgr->display(self::$plugin->getTemplateResource('enrollResult.tpl'));
	}

	/**
	 * Download QR code as PNG or SVG file attachment.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function downloadQr($args, $request) {
		$guard = $this->guardAccess($request);
		$services = $guard['services'];

		$priorityArticleId = isset($args[0]) ? (int) $args[0] : (int) $request->getUserVar('id');
		$format = strtolower((string) $request->getUserVar('format')) === 'svg' ? 'svg' : 'png';

		$article = $services['articleDao']->getById($priorityArticleId);
		if (!$article || !in_array($article->getContextId(), $guard['allowedContextIds'], true)) {
			$request->redirect(null, 'priorityDashboard', 'index');
			return;
		}

		$threshold = self::$plugin->getApproachingThresholdDays($article->getContextId());
		$snap = $services['synchronizer']->synchronize($article, ['approachingThresholdDays' => $threshold]);
		if (!$snap) {
			$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'submissionNotFoundInJournal']);
			return;
		}

		$plainToken = $services['tokenService']->derivePlainToken($article->getSubmissionId(), $article->getTokenSeed());
		$trackingUrl = $this->buildAuthorTrackingUrl($request, $snap['journalPath'], $plainToken);
		$filename = 'priority-qr-' . $article->getSubmissionId() . '.' . $format;

		if ($format === 'svg') {
			$svg = $services['qrGenerator']->generateSvg($trackingUrl, 8, 4);
			header('Content-Type: image/svg+xml; charset=utf-8');
			header('Content-Disposition: attachment; filename="' . $filename . '"');
			echo $svg;
			exit();
		}

		$png = $services['qrGenerator']->generatePng($trackingUrl, 8, 4);
		header('Content-Type: image/png');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		echo $png;
		exit();
	}

	/**
	 * Send or resend Priority tracking link email to the article's live correspondent email.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function sendAuthorEmail($args, $request) {
		$guard = $this->guardAccess($request);
		$this->requirePostWithCsrf($request);
		$services = $guard['services'];

		$priorityArticleId = (int) $request->getUserVar('priorityArticleId');
		$article = $services['articleDao']->getById($priorityArticleId);
		if (!$article || !in_array($article->getContextId(), $guard['allowedContextIds'], true)) {
			$request->redirect(null, 'priorityDashboard', 'index');
			return;
		}

		$threshold = self::$plugin->getApproachingThresholdDays($article->getContextId());
		$snap = $services['synchronizer']->synchronize($article, ['approachingThresholdDays' => $threshold]);
		if (!$snap) {
			$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'submissionNotFoundInJournal']);
			return;
		}

		$plainToken = $services['tokenService']->derivePlainToken($article->getSubmissionId(), $article->getTokenSeed());
		$trackingUrl = $this->buildAuthorTrackingUrl($request, $snap['journalPath'], $plainToken);

		$ok = $services['notificationService']->sendAuthorTrackingLinkEmail($snap, $trackingUrl);
		$request->redirect(
			null,
			'priorityDashboard',
			'result',
			[$article->getId()],
			['notice' => $ok ? 'emailSentSuccess' : 'emailSendFailed']
		);
	}

	/**
	 * Update separate internal note and author-facing note.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function updateNotes($args, $request) {
		$guard = $this->guardAccess($request);
		$this->requirePostWithCsrf($request);
		$services = $guard['services'];

		$priorityArticleId = (int) $request->getUserVar('priorityArticleId');
		$article = $services['articleDao']->getById($priorityArticleId);
		if ($article && in_array($article->getContextId(), $guard['allowedContextIds'], true)) {
			$internalNote = trim((string) $request->getUserVar('internalNote'));
			$authorNote = trim((string) $request->getUserVar('authorNote'));
			$article->setInternalNote($internalNote !== '' ? $internalNote : null);
			$article->setAuthorNote($authorNote !== '' ? $authorNote : null);
			$services['articleDao']->updateObject($article);
		}

		$returnTo = $request->getUserVar('returnTo') === 'result' ? 'result' : 'index';
		$request->redirect(
			null,
			'priorityDashboard',
			$returnTo,
			$returnTo === 'result' ? [$priorityArticleId] : null,
			['notice' => 'notesSaved']
		);
	}

	/**
	 * Deactivate, reactivate, or regenerate tracking token/link.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function linkAction($args, $request) {
		$guard = $this->guardAccess($request);
		$this->requirePostWithCsrf($request);
		$services = $guard['services'];

		$priorityArticleId = (int) $request->getUserVar('priorityArticleId');
		$action = trim((string) $request->getUserVar('linkOp'));
		$article = $services['articleDao']->getById($priorityArticleId);

		if ($article && in_array($article->getContextId(), $guard['allowedContextIds'], true)) {
			if ($action === 'deactivate') {
				$article->setIsActive(false);
				$services['articleDao']->updateObject($article);
			} elseif ($action === 'activate') {
				$article->setIsActive(true);
				$services['articleDao']->updateObject($article);
			} elseif ($action === 'regenerate') {
				$bundle = $services['tokenService']->generateTokenBundle($article->getSubmissionId());
				$article->setTokenSeed($bundle['seed']);
				$article->setTokenHash($bundle['tokenHash']);
				$article->setIsActive(true);
				$services['articleDao']->updateObject($article);
			}
		}

		$request->redirect(null, 'priorityDashboard', 'result', [$priorityArticleId], ['notice' => 'linkUpdated']);
	}

	/**
	 * Manual JM Turnitin status marking during Initial Screening.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function turnitinAction($args, $request) {
		$guard = $this->guardAccess($request);
		$this->requirePostWithCsrf($request);
		$services = $guard['services'];

		$priorityArticleId = (int) $request->getUserVar('priorityArticleId');
		$mode = trim((string) $request->getUserVar('mode'));
		$article = $services['articleDao']->getById($priorityArticleId);

		if ($article && in_array($article->getContextId(), $guard['allowedContextIds'], true)) {
			if ($mode === 'wait_author') {
				$services['synchronizer']->markTurnitinWaitingForAuthor($article, (int) $guard['user']->getId());
			} elseif ($mode === 'revision_received') {
				$services['synchronizer']->markTurnitinRevisionReceived($article, (int) $guard['user']->getId());
			}
			$threshold = self::$plugin->getApproachingThresholdDays($article->getContextId());
			$services['synchronizer']->synchronize($article, ['approachingThresholdDays' => $threshold]);
		}

		$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'turnitinUpdated']);
	}

	/**
	 * Record JM action note on a reminder to acknowledge it and pause overdue repeat emails.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function acknowledgeReminder($args, $request) {
		$guard = $this->guardAccess($request);
		$this->requirePostWithCsrf($request);
		$services = $guard['services'];

		$submissionId = (int) $request->getUserVar('submissionId');
		$stageLogId = $request->getUserVar('stageLogId') !== '' ? (int) $request->getUserVar('stageLogId') : null;
		$reminderType = trim((string) $request->getUserVar('reminderType'));
		$actionNote = trim((string) $request->getUserVar('actionNote'));

		$article = $services['articleDao']->getBySubmissionId($submissionId);
		if ($article && in_array($article->getContextId(), $guard['allowedContextIds'], true) && $actionNote !== '') {
			$services['reminderDao']->recordAction(
				$article->getContextId(),
				$submissionId,
				$stageLogId,
				$reminderType ?: PriorityConstants::REMINDER_OVERDUE,
				(int) $guard['user']->getId(),
				$actionNote
			);
		}

		$request->redirect(null, 'priorityDashboard', 'index', null, ['notice' => 'reminderActionSaved']);
	}

	/**
	 * Render SLA Compliance Report and Cross-Journal Recap.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function compliance($args, $request) {
		$guard = $this->guardAccess($request);
		$services = $guard['services'];
		$allowedContextIds = $guard['allowedContextIds'];

		$filterJournalId = (int) $request->getUserVar('journalId');
		$enrolledFrom = trim((string) $request->getUserVar('enrolledFrom'));
		$enrolledTo = trim((string) $request->getUserVar('enrolledTo'));

		$journalsMap = $this->fetchJournalsMap($allowedContextIds);
		$report = $services['reportService']->generateReport($allowedContextIds, [
			'contextId' => $filterJournalId > 0 && in_array($filterJournalId, $allowedContextIds, true) ? $filterJournalId : null,
			'enrolledFrom' => $enrolledFrom !== '' ? $enrolledFrom : null,
			'enrolledTo' => $enrolledTo !== '' ? $enrolledTo : null,
		]);

		$templateMgr = $this->prepareBackendTemplate($request, __('plugins.generic.priorityDashboard.compliance.pageTitle'));
		$templateMgr->assign([
			'isSiteAdmin' => $guard['isSiteAdmin'],
			'journalsMap' => $journalsMap,
			'filterJournalId' => $filterJournalId,
			'enrolledFrom' => $enrolledFrom,
			'enrolledTo' => $enrolledTo,
			'report' => $report,
		]);

		$templateMgr->display(self::$plugin->getTemplateResource('complianceReport.tpl'));
	}

	/**
	 * Export Priority Articles list or Compliance Report as UTF-8 BOM CSV for Excel.
	 * Respects all active dashboard filters (journal, stage, SLA status) and per-journal thresholds.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function exportCsv($args, $request) {
		$guard = $this->guardAccess($request);
		$services = $guard['services'];
		$allowedContextIds = $guard['allowedContextIds'];
		$exportType = trim((string) $request->getUserVar('type'));
		$filterJournalId = (int) $request->getUserVar('journalId');
		$filterStage = trim((string) $request->getUserVar('stage'));
		$filterStatus = trim((string) $request->getUserVar('slaStatus'));

		if ($exportType === 'compliance') {
			$report = $services['reportService']->generateReport($allowedContextIds, [
				'contextId' => $filterJournalId > 0 && in_array($filterJournalId, $allowedContextIds, true) ? $filterJournalId : null,
				'enrolledFrom' => $request->getUserVar('enrolledFrom') ?: null,
				'enrolledTo' => $request->getUserVar('enrolledTo') ?: null,
			]);
			$csv = $services['csvExportService']->exportComplianceReportCsv($report);
			$filename = 'priority-compliance-' . date('Ymd-His') . '.csv';
		} else {
			$articles = $services['articleDao']->getMany($allowedContextIds, [
				'contextId' => $filterJournalId > 0 && in_array($filterJournalId, $allowedContextIds, true) ? $filterJournalId : null,
			]);
			$rows = [];
			foreach ($articles as $art) {
				$threshold = self::$plugin->getApproachingThresholdDays($art->getContextId());
				$snap = $services['synchronizer']->synchronize($art, ['approachingThresholdDays' => $threshold]);
				if (!$snap) {
					continue;
				}
				$row = $this->formatDashboardRow($request, $snap, $services);
				if (!$this->matchesDashboardFilters($row, $filterStage, $filterStatus)) {
					continue;
				}
				$rows[] = $row;
			}
			$csv = $services['csvExportService']->exportArticlesCsv($rows);
			$filename = 'priority-articles-' . date('Ymd-His') . '.csv';
		}

		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="' . $filename . '"');
		echo $csv;
		exit();
	}

	/**
	 * Administration and Configuration screen:
	 * - Per-journal SLA parameters, National Holidays, User Access Control, and Audit History (editable by Site Admin only, read-only SLA/Holidays overview for assigned users).
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function administration($args, $request) {
		$guard = $this->guardAccess($request);
		$services = $guard['services'];
		$allowedContextIds = $guard['allowedContextIds'];
		$journalsMap = $this->fetchJournalsMap($allowedContextIds);

		$selectedJournalId = (int) $request->getUserVar('journalId');
		if ($selectedJournalId <= 0 || !isset($journalsMap[$selectedJournalId])) {
			$keys = array_keys($journalsMap);
			$selectedJournalId = !empty($keys) ? (int) $keys[0] : 0;
		}

		$slaConfigs = $selectedJournalId > 0 ? $services['slaConfigDao']->getConfigByContextId($selectedJournalId) : [];
		$approachingThreshold = $selectedJournalId > 0 ? self::$plugin->getApproachingThresholdDays($selectedJournalId) : 2;
		$supportContact = $selectedJournalId > 0 ? self::$plugin->getSupportContact($selectedJournalId) : '';
		$workingDays = $selectedJournalId > 0 ? self::$plugin->getWorkingDays($selectedJournalId) : PriorityConstants::DEFAULT_WORKING_DAYS;

		$holidays = $services['holidayDao']->getHolidays($guard['isSiteAdmin'] ? null : $selectedJournalId);
		$assignments = [];
		$accessLogs = [];
		$allUsers = [];
		$allJournalsMap = $journalsMap;

		if ($guard['isSiteAdmin']) {
			$allJournalsMap = $this->fetchJournalsMap(null);
			$rawAssignments = $services['accessDao']->getAssignments();
			$userMap = $this->fetchUsersMap();
			$allUsers = $userMap;

			foreach ($rawAssignments as $a) {
				$a['journalName'] = $allJournalsMap[$a['contextId']] ?? ('#' . $a['contextId']);
				$a['userLabel'] = $userMap[$a['userId']]
					?? __('plugins.generic.priorityDashboard.admin.userFallback', ['id' => $a['userId']]);
				$a['assignedByLabel'] = $userMap[$a['assignedBy']]
					?? __('plugins.generic.priorityDashboard.admin.userFallback', ['id' => $a['assignedBy']]);
				$assignments[] = $a;
			}

			foreach ($services['accessDao']->getAccessLogs(80) as $log) {
				$log['journalName'] = $log['contextId'] > 0
					? ($allJournalsMap[$log['contextId']] ?? ('#' . $log['contextId']))
					: '-';
				$log['actorLabel'] = $log['actorUserId']
					? ($userMap[$log['actorUserId']] ?? __('plugins.generic.priorityDashboard.admin.userFallback', ['id' => $log['actorUserId']]))
					: '-';
				$log['targetLabel'] = $log['targetUserId']
					? ($userMap[$log['targetUserId']] ?? __('plugins.generic.priorityDashboard.admin.userFallback', ['id' => $log['targetUserId']]))
					: '-';
				$accessLogs[] = $log;
			}
		}

		$templateMgr = $this->prepareBackendTemplate($request, __('plugins.generic.priorityDashboard.admin.pageTitle'));
		$templateMgr->assign([
			'isSiteAdmin' => $guard['isSiteAdmin'],
			'journalsMap' => $journalsMap,
			'allJournalsMap' => $allJournalsMap,
			'selectedJournalId' => $selectedJournalId,
			'slaConfigs' => $slaConfigs,
			'approachingThreshold' => $approachingThreshold,
			'supportContact' => $supportContact,
			'workingDays' => $workingDays,
			'weekdayOptions' => [
				1 => __('plugins.generic.priorityDashboard.weekday.1'),
				2 => __('plugins.generic.priorityDashboard.weekday.2'),
				3 => __('plugins.generic.priorityDashboard.weekday.3'),
				4 => __('plugins.generic.priorityDashboard.weekday.4'),
				5 => __('plugins.generic.priorityDashboard.weekday.5'),
				6 => __('plugins.generic.priorityDashboard.weekday.6'),
				7 => __('plugins.generic.priorityDashboard.weekday.7'),
			],
			'holidays' => $holidays,
			'assignments' => $assignments,
			'accessLogs' => $accessLogs,
			'allUsers' => $allUsers,
			'flashNotice' => $this->resolveFlashNotice($request),
			'csrfToken' => $request->getSession()->getCSRFToken(),
		]);

		$templateMgr->display(self::$plugin->getTemplateResource('administration.tpl'));
	}

	/**
	 * Save per-journal SLA configuration parameters (Site Admin only per BRD Section 4.1).
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function saveSlaConfig($args, $request) {
		$guard = $this->guardAccess($request, true);
		$this->requirePostWithCsrf($request);
		$services = $guard['services'];

		$contextId = (int) $request->getUserVar('contextId');
		if (!in_array($contextId, $guard['allowedContextIds'], true)) {
			$request->redirect(null, 'priorityDashboard', 'administration');
			return;
		}

		$initialMin = max(1, (int) $request->getUserVar('initialMinDays'));
		$initialTarget = max($initialMin, (int) $request->getUserVar('initialTargetDays'));
		$initialDayType = $request->getUserVar('initialDayType') === PriorityConstants::DAY_TYPE_CALENDAR
			? PriorityConstants::DAY_TYPE_CALENDAR
			: PriorityConstants::DAY_TYPE_WORKING;
		$r1Days = max(1, (int) $request->getUserVar('reviewRound1Days'));
		$rNextDays = max(1, (int) $request->getUserVar('reviewRoundNextDays'));
		$threshold = max(0, (int) $request->getUserVar('approachingThresholdDays'));
		$supportContact = trim((string) $request->getUserVar('supportContact'));
		$workingDays = self::$plugin->parseWorkingDaysSetting($request->getUserVar('workingDays'));

		$services['slaConfigDao']->upsertStageConfig(
			$contextId,
			PriorityConstants::SLA_KEY_INITIAL_SCREENING,
			$initialMin,
			$initialTarget,
			$initialDayType,
			true
		);
		$services['slaConfigDao']->upsertStageConfig(
			$contextId,
			PriorityConstants::SLA_KEY_REVIEW_ROUND_1,
			$r1Days,
			$r1Days,
			PriorityConstants::DAY_TYPE_WORKING,
			true
		);
		$services['slaConfigDao']->upsertStageConfig(
			$contextId,
			PriorityConstants::SLA_KEY_REVIEW_ROUND_NEXT,
			$rNextDays,
			$rNextDays,
			PriorityConstants::DAY_TYPE_WORKING,
			true
		);

		self::$plugin->updateSetting($contextId, 'approachingThresholdDays', $threshold, 'int');
		self::$plugin->updateSetting($contextId, 'supportContact', $supportContact, 'string');
		self::$plugin->updateSetting($contextId, 'workingDays', implode(',', $workingDays), 'string');

		$request->redirect(null, 'priorityDashboard', 'administration', null, [
			'journalId' => $contextId,
			'notice' => 'slaSaved',
		]);
	}

	/**
	 * Add a national holiday or collective leave date (Site Admin only).
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function saveHoliday($args, $request) {
		$guard = $this->guardAccess($request, true);
		$this->requirePostWithCsrf($request);

		$holidayDate = trim((string) $request->getUserVar('holidayDate'));
		$description = trim((string) $request->getUserVar('description'));
		$contextId = (int) $request->getUserVar('holidayContextId');

		if ($holidayDate !== '' && strtotime($holidayDate) !== false && $description !== '') {
			$guard['services']['holidayDao']->upsertHoliday($holidayDate, $description, max(0, $contextId));
		}

		$request->redirect(null, 'priorityDashboard', 'administration', null, ['notice' => 'holidaySaved']);
	}

	/**
	 * Delete a configured holiday (Site Admin only).
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function deleteHoliday($args, $request) {
		$guard = $this->guardAccess($request, true);
		$this->requirePostWithCsrf($request);

		$holidayId = (int) $request->getUserVar('holidayId');
		if ($holidayId > 0) {
			$guard['services']['holidayDao']->deleteById($holidayId);
		}

		$request->redirect(null, 'priorityDashboard', 'administration', null, ['notice' => 'holidayDeleted']);
	}

	/**
	 * Assign user access to one or more journals (Site Admin only).
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function grantAccess($args, $request) {
		$guard = $this->guardAccess($request, true);
		$this->requirePostWithCsrf($request);

		$targetUserId = (int) $request->getUserVar('targetUserId');
		$contextIds = (array) $request->getUserVar('contextIds');
		if (empty($contextIds) && $request->getUserVar('contextId')) {
			$contextIds = [(int) $request->getUserVar('contextId')];
		}

		if ($targetUserId > 0) {
			foreach ($contextIds as $ctxId) {
				if ((int) $ctxId > 0) {
					$guard['services']['accessDao']->grantAccess(
						(int) $ctxId,
						$targetUserId,
						(int) $guard['user']->getId(),
						$request->getRemoteAddr()
					);
				}
			}
		}

		$request->redirect(null, 'priorityDashboard', 'administration', null, ['notice' => 'accessGranted']);
	}

	/**
	 * Revoke user access from a journal (Site Admin only).
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function revokeAccess($args, $request) {
		$guard = $this->guardAccess($request, true);
		$this->requirePostWithCsrf($request);

		$targetUserId = (int) $request->getUserVar('targetUserId');
		$contextId = (int) $request->getUserVar('contextId');
		if ($targetUserId > 0 && $contextId > 0) {
			$guard['services']['accessDao']->revokeAccess(
				$contextId,
				$targetUserId,
				(int) $guard['user']->getId(),
				$request->getRemoteAddr()
			);
		}

		$request->redirect(null, 'priorityDashboard', 'administration', null, ['notice' => 'accessRevoked']);
	}

	/**
	 * Common backend template setup with plugin stylesheet and script.
	 * @param PKPRequest $request
	 * @param string $pageTitle
	 * @return TemplateManager
	 */
	protected function prepareBackendTemplate($request, $pageTitle) {
		AppLocale::requireComponents(LOCALE_COMPONENT_PKP_COMMON, LOCALE_COMPONENT_APP_COMMON, LOCALE_COMPONENT_PKP_MANAGER);
		$this->setupTemplate($request);

		$templateMgr = TemplateManager::getManager($request);
		$baseUrl = $request->getBaseUrl() . '/' . self::$plugin->getPluginPath();

		$templateMgr->addStyleSheet('priorityDashboardBackendCss', $baseUrl . '/styles/priorityDashboard.css', ['contexts' => 'backend']);
		$templateMgr->addJavaScript('priorityDashboardBackendJs', $baseUrl . '/js/priorityDashboard.js', ['contexts' => 'backend']);

		$templateMgr->assign('pageTitle', $pageTitle);
		return $templateMgr;
	}

	/**
	 * Evaluate whether a formatted dashboard row matches stage and SLA status filters.
	 * Keeps on_track filter consistent with KPI card counting (includes following_plot stages).
	 * @param array $row
	 * @param string $filterStage
	 * @param string $filterStatus
	 * @return bool
	 */
	protected function matchesDashboardFilters($row, $filterStage, $filterStatus) {
		if ($filterStage !== '' && $row['currentStageKey'] !== $filterStage) {
			return false;
		}
		if ($filterStatus !== '') {
			if ($filterStatus === PriorityConstants::SLA_STATUS_ON_TRACK) {
				if (
					$row['currentSlaStatus'] !== PriorityConstants::SLA_STATUS_ON_TRACK
					&& $row['currentSlaStatus'] !== PriorityConstants::SLA_STATUS_FOLLOWING_PLOT
				) {
					return false;
				}
			} elseif ($row['currentSlaStatus'] !== $filterStatus) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Resolve a whitelisted flash notice message from the request query parameter.
	 * @param PKPRequest $request
	 * @return string|null
	 */
	protected function resolveFlashNotice($request) {
		$flashKey = trim((string) $request->getUserVar('notice'));
		if ($flashKey !== '' && in_array($flashKey, self::$validNoticeKeys, true)) {
			return __('plugins.generic.priorityDashboard.notice.' . $flashKey);
		}
		return null;
	}

	/**
	 * Format a synchronized snapshot into a flat view model for the JM Dashboard table and CSV export.
	 * @param PKPRequest $request
	 * @param array $snap
	 * @param array $services
	 * @return array
	 */
	protected function formatDashboardRow($request, $snap, $services) {
		$article = $snap['priorityArticle'];
		$current = $snap['currentStage'];
		$stageKey = $current ? $current['stageKey'] : PriorityConstants::STAGE_INITIAL_SCREENING;
		$round = $current ? (int) ($current['round'] ?? 0) : 0;
		$slaStatus = $current ? $current['slaStatus'] : PriorityConstants::SLA_STATUS_ON_TRACK;
		$overdueDays = $current ? (int) ($current['overdueDays'] ?? 0) : 0;

		if ($stageKey === PriorityConstants::STAGE_REVIEW && $round > 0) {
			$stageLabel = __('plugins.generic.priorityDashboard.stage.reviewRoundShort', ['round' => $round]);
		} else {
			$stageLabel = __('plugins.generic.priorityDashboard.stage.' . $stageKey);
		}

		if ($slaStatus === PriorityConstants::SLA_STATUS_OVERDUE && $overdueDays > 0) {
			$statusLabel = __('plugins.generic.priorityDashboard.status.overdueWithDays', ['days' => $overdueDays]);
		} else {
			$statusLabel = __($current['managerStatusLocaleKey'] ?? 'plugins.generic.priorityDashboard.status.onTrack');
		}

		if ($slaStatus === PriorityConstants::SLA_STATUS_WAITING_PARTY) {
			$dueFormatted = __('plugins.generic.priorityDashboard.status.pausedShort');
		} elseif (!empty($current['dueAt'])) {
			$dueFormatted = $this->formatLocalizedDate($current['dueAt']);
		} else {
			$dueFormatted = '-';
		}

		$validity = $services['tokenService']->evaluateLinkValidity($article);
		$plainToken = $services['tokenService']->derivePlainToken($article->getSubmissionId(), $article->getTokenSeed());
		$trackingUrl = $this->buildAuthorTrackingUrl($request, $snap['journalPath'], $plainToken);

		return [
			'priorityArticleId' => $article->getId(),
			'submissionId' => $snap['submissionId'],
			'contextId' => $snap['contextId'],
			'journalName' => $snap['journalName'],
			'articleTitle' => $snap['articleTitle'],
			'currentStageKey' => $stageKey,
			'currentStageLogId' => $current['stageLogId'] ?? null,
			'currentStageLabel' => $stageLabel,
			'currentSlaStatus' => $slaStatus,
			'overdueDays' => $overdueDays,
			'managerStatusLabel' => $statusLabel,
			'dueDateFormatted' => $dueFormatted,
			'isInitialStage' => (int) $snap['stageId'] === 1 && !$snap['isPublished'] && !$snap['isDeclined'],
			'isTurnitinWaiting' => $article->getIsTurnitinWaiting(),
			'internalNote' => $article->getInternalNote(),
			'authorNote' => $article->getAuthorNote(),
			'enrolledAt' => date('Y-m-d', strtotime($article->getEnrolledAt())),
			'isLinkValid' => $validity['isValid'],
			'isActiveFlag' => $article->getIsActive(),
			'linkStatusLabel' => $validity['isValid']
				? __('plugins.generic.priorityDashboard.link.active')
				: __('plugins.generic.priorityDashboard.link.inactive'),
			'trackingUrl' => $trackingUrl,
		];
	}

	/**
	 * Format a date string using localized short month names.
	 * @param string $dateStr
	 * @return string
	 */
	protected function formatLocalizedDate($dateStr) {
		$ts = strtotime($dateStr);
		if ($ts === false) {
			return (string) $dateStr;
		}
		$monthNum = (int) date('n', $ts);
		$monthName = __('plugins.generic.priorityDashboard.monthShort.' . $monthNum);
		return date('d', $ts) . ' ' . $monthName . ' ' . date('Y', $ts);
	}

	/**
	 * Build public author portal URL /{journalPath}/priority/{token}.
	 * @param PKPRequest $request
	 * @param string|null $journalPath
	 * @param string $plainToken
	 * @return string
	 */
	protected function buildAuthorTrackingUrl($request, $journalPath, $plainToken) {
		$router = $request->getRouter();
		return $router->url($request, $journalPath ?: null, 'priority', $plainToken);
	}

	/**
	 * Require POST method and valid CSRF token.
	 * @param PKPRequest $request
	 * @return void
	 */
	protected function requirePostWithCsrf($request) {
		if (!$request->isPost() || !$request->checkCSRF()) {
			header('HTTP/1.0 403 Forbidden');
			exit();
		}
	}

	/**
	 * Fetch map of context_id => localized journal name.
	 * @param int[]|null $allowedContextIds
	 * @return array<int, string>
	 */
	protected function fetchJournalsMap($allowedContextIds = null) {
		if (!Capsule::schema()->hasTable('journals')) {
			return [];
		}
		$query = Capsule::table('journals')->orderBy('seq', 'asc');
		if (is_array($allowedContextIds)) {
			if (empty($allowedContextIds)) {
				return [];
			}
			$query->whereIn('journal_id', array_map('intval', $allowedContextIds));
		}
		$journals = $query->get();
		$locale = AppLocale::getLocale();

		$map = [];
		foreach ($journals as $j) {
			$jId = (int) $j->journal_id;
			$settings = Capsule::table('journal_settings')
				->where('journal_id', $jId)
				->where('setting_name', 'name')
				->get();
			$names = [];
			foreach ($settings as $s) {
				if ($s->setting_value !== '') {
					$names[$s->locale] = $s->setting_value;
				}
			}
			$map[$jId] = $names[$locale] ?? ($names[$j->primary_locale] ?? (reset($names) ?: $j->path));
		}
		return $map;
	}

	/**
	 * Fetch map of all active user_id => "username (email)" for Admin assignment selector without arbitrary row cap.
	 * @return array<int, string>
	 */
	protected function fetchUsersMap() {
		if (!Capsule::schema()->hasTable('users')) {
			return [];
		}
		$users = Capsule::table('users')
			->where('disabled', 0)
			->orderBy('username', 'asc')
			->get(['user_id', 'username', 'email']);

		$map = [];
		foreach ($users as $u) {
			$map[(int) $u->user_id] = $u->username . ' (' . $u->email . ')';
		}
		return $map;
	}
}
