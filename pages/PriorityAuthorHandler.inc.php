<?php

/**
 * @file plugins/generic/priorityDashboard/pages/PriorityAuthorHandler.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityAuthorHandler
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Public token-based Author Monitoring Portal handler.
 * Enforces server-side correspondent email verification, rate limiting, noindex headers, no-cache freshness,
 * explicit ID/EN locale switching independent of OJS static locale caching, and strict zero-leakage
 * of reviewer/editor identities, internal notes, and correspondent emails.
 */

import('classes.handler.Handler');
import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

class PriorityAuthorHandler extends Handler {
	/** @var PriorityDashboardPlugin */
	protected static $plugin;

	/** @var string|null Dynamic token captured from /{journal}/priority/{token} URL */
	protected static $requestedToken = null;

	/** @var string Active author portal UI locale ('en_US' or 'id_ID') */
	protected $activeLocale = 'en_US';

	/**
	 * Inject plugin reference.
	 * @param PriorityDashboardPlugin $plugin
	 * @return void
	 */
	public static function setPlugin($plugin) {
		self::$plugin = $plugin;
	}

	/**
	 * Store dynamic token captured during LoadHandler hook.
	 * @param string $token
	 * @return void
	 */
	public static function setRequestedToken($token) {
		self::$requestedToken = trim((string) $token);
	}

	/**
	 * Redirect bare /priority index to expired/invalid state or view token if provided as arg.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function index($args, $request) {
		if (!empty($args[0])) {
			self::$requestedToken = trim((string) $args[0]);
			return $this->view($args, $request);
		}
		$this->sendSecurityHeaders();
		$this->applyOptionalLocaleSwitch($request);
		$this->renderExpiredOrInvalid($request, 'not_found');
	}

	/**
	 * Display either the Correspondent Email Verification Gate
	 * or the verified Author Priority Monitoring Portal.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function view($args, $request) {
		$this->sendSecurityHeaders();
		$this->applyOptionalLocaleSwitch($request);

		$plainToken = $this->resolveToken($args, $request);
		if ($plainToken === '' || strlen($plainToken) < 16) {
			$this->renderExpiredOrInvalid($request, 'not_found', null, $plainToken);
			return;
		}

		$services = self::$plugin->getServices();
		$tokenHash = $services['tokenService']->hashToken($plainToken);
		$article = $services['articleDao']->getByTokenHash($tokenHash);

		if (!$article) {
			$this->renderExpiredOrInvalid($request, 'not_found', null, $plainToken);
			return;
		}

		// Synchronize live from OJS events on every page open (fresh data, no stale cache)
		$threshold = self::$plugin->getApproachingThresholdDays($article->getContextId());
		$snap = $services['synchronizer']->synchronize($article, [
			'approachingThresholdDays' => $threshold,
			'locale' => $this->activeLocale,
		]);

		if (!$snap) {
			$this->renderExpiredOrInvalid($request, 'not_found', null, $plainToken);
			return;
		}

		// Check active flag and 3-month auto-expiration after publish/decline
		$validity = $services['tokenService']->evaluateLinkValidity($article);
		if (!$validity['isValid']) {
			$this->renderExpiredOrInvalid($request, $validity['reason'], $snap, $plainToken);
			return;
		}

		// Verify session matches the CURRENT correspondent email hash in OJS
		// (OJS author account login NEVER automatically grants access; changing correspondent email invalidates old session)
		$session = $request->getSession();
		$verifiedMap = (array) $session->getSessionVar('priorityAuthorVerified');
		$liveEmailNorm = strtolower(trim((string) ($snap['correspondentEmail'] ?? '')));
		$expectedSessionDigest = $liveEmailNorm !== '' ? hash('sha256', $tokenHash . ':' . $liveEmailNorm) : '';

		$isVerified = $expectedSessionDigest !== ''
			&& isset($verifiedMap[$tokenHash])
			&& hash_equals($expectedSessionDigest, (string) $verifiedMap[$tokenHash]);

		if (!$isVerified) {
			$errorCode = trim((string) $request->getUserVar('err'));
			$this->renderVerificationGate($request, $plainToken, $snap, $errorCode);
			return;
		}

		$this->renderAuthorPortal($request, $plainToken, $article, $snap);
	}

	/**
	 * Handle POST submission of the Correspondent Email Gate with server-side rate limiting.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return void
	 */
	public function verify($args, $request) {
		$this->sendSecurityHeaders();
		$this->applyOptionalLocaleSwitch($request);

		$plainToken = $this->resolveToken($args, $request);
		if (!$request->isPost() || $plainToken === '') {
			$request->redirect(null, 'priority', $plainToken ?: 'index');
			return;
		}

		$services = self::$plugin->getServices();
		$tokenHash = $services['tokenService']->hashToken($plainToken);
		$tokenPrefix = substr($tokenHash, 0, 16);
		$ipAddress = (string) ($request->getRemoteAddr() ?: '0.0.0.0');

		// Rate limit check: max 5 failed attempts per 15 minutes per IP + token prefix
		$recentFailures = $services['accessDao']->countRecentFailedAttempts(
			$tokenPrefix,
			$ipAddress,
			PriorityConstants::DEFAULT_RATE_LIMIT_WINDOW_MINUTES
		);
		if ($recentFailures >= PriorityConstants::DEFAULT_RATE_LIMIT_MAX_ATTEMPTS) {
			$request->redirect(null, 'priority', $plainToken, null, ['err' => 'rate_limited']);
			return;
		}

		$article = $services['articleDao']->getByTokenHash($tokenHash);
		if (!$article) {
			$services['accessDao']->logAuthorAttempt(null, $tokenPrefix, $ipAddress, false);
			$this->renderExpiredOrInvalid($request, 'not_found', null, $plainToken);
			return;
		}

		$validity = $services['tokenService']->evaluateLinkValidity($article);
		if (!$validity['isValid']) {
			$this->renderExpiredOrInvalid($request, $validity['reason'], null, $plainToken);
			return;
		}

		$threshold = self::$plugin->getApproachingThresholdDays($article->getContextId());
		$snap = $services['synchronizer']->synchronize($article, [
			'approachingThresholdDays' => $threshold,
			'locale' => $this->activeLocale,
		]);
		if (!$snap) {
			$this->renderExpiredOrInvalid($request, 'not_found', null, $plainToken);
			return;
		}

		$candidateEmail = trim((string) $request->getUserVar('correspondentEmail'));
		$matched = $services['tokenService']->verifyCorrespondentEmail($candidateEmail, $snap['correspondentEmail'] ?? null);

		$services['accessDao']->logAuthorAttempt($article->getSubmissionId(), $tokenPrefix, $ipAddress, $matched);

		if (!$matched) {
			// Generic error message — never discloses the actual correspondent email
			$request->redirect(null, 'priority', $plainToken, null, ['err' => 'invalid_email']);
			return;
		}

		$session = $request->getSession();
		$verifiedMap = (array) $session->getSessionVar('priorityAuthorVerified');
		$liveEmailNorm = strtolower(trim((string) $snap['correspondentEmail']));
		$verifiedMap[$tokenHash] = hash('sha256', $tokenHash . ':' . $liveEmailNorm);
		$session->setSessionVar('priorityAuthorVerified', $verifiedMap);

		$request->redirect(null, 'priority', $plainToken);
	}

	/**
	 * Render Correspondent Email Verification Gate.
	 * @param PKPRequest $request
	 * @param string $plainToken
	 * @param array $snap
	 * @param string $errorCode
	 * @return void
	 */
	protected function renderVerificationGate($request, $plainToken, $snap, $errorCode = '') {
		$templateMgr = $this->preparePublicTemplate($request);
		$router = $request->getRouter();

		$errorMessage = null;
		if ($errorCode === 'rate_limited') {
			$errorMessage = $this->translate('plugins.generic.priorityDashboard.authorGate.errorRateLimited');
		} elseif ($errorCode === 'invalid_email') {
			$errorMessage = $this->translate('plugins.generic.priorityDashboard.authorGate.errorInvalidEmail');
		}

		$supportContact = self::$plugin->getSupportContact($snap['contextId']) ?: ($snap['journalContactEmail'] ?? null);

		$templateMgr->assign([
			'journalName' => $snap['journalName'],
			'submissionId' => $snap['submissionId'],
			'verifyUrl' => $router->url($request, null, 'priority', 'verify', [$plainToken]),
			'langEnUrl' => $router->url($request, null, 'priority', $plainToken, null, ['locale' => 'en_US']),
			'langIdUrl' => $router->url($request, null, 'priority', $plainToken, null, ['locale' => 'id_ID']),
			'currentLocale' => $this->activeLocale,
			'errorMessage' => $errorMessage,
			'contactHref' => $this->formatContactHref($supportContact),
		]);

		$templateMgr->display(self::$plugin->getTemplateResource('authorGate.tpl'));
	}

	/**
	 * Render the verified Author Priority Monitoring Portal.
	 * Strictly omits correspondentEmail, internalNote, reviewer/editor names, and OJS dashboard links.
	 * @param PKPRequest $request
	 * @param string $plainToken
	 * @param PriorityArticle $article
	 * @param array $snap
	 * @return void
	 */
	protected function renderAuthorPortal($request, $plainToken, $article, $snap) {
		$templateMgr = $this->preparePublicTemplate($request);
		$router = $request->getRouter();

		$supportContact = self::$plugin->getSupportContact($snap['contextId']) ?: ($snap['journalContactEmail'] ?? null);

		// Build sanitized stage rows with Author-only terminology ('Past Target' instead of 'Overdue')
		$authorStages = [];
		foreach ($snap['stageTimeline'] as $item) {
			if ($item['stageKey'] === PriorityConstants::STAGE_REVIEW && $item['round'] > 0) {
				$label = $item['subRound'] > 0
					? $this->translate('plugins.generic.priorityDashboard.stage.reviewRevisionCheck', ['round' => $item['round']])
					: $this->translate('plugins.generic.priorityDashboard.stage.reviewRound', ['round' => $item['round']]);
			} else {
				$label = $this->translate('plugins.generic.priorityDashboard.stage.' . $item['stageKey']);
			}

			$unitKey = $item['dayType'] === PriorityConstants::DAY_TYPE_CALENDAR
				? 'plugins.generic.priorityDashboard.unit.days'
				: 'plugins.generic.priorityDashboard.unit.workingDays';

			if (!$item['hasSla']) {
				$targetText = !empty($snap['plottedIssueLabel'])
					? $this->translate('plugins.generic.priorityDashboard.author.issueAssigned', ['issue' => $snap['plottedIssueLabel']])
					: $this->translate('plugins.generic.priorityDashboard.authorStatus.followingPlot');
			} elseif ($item['minDays'] > 0 && $item['minDays'] < $item['targetDays']) {
				$targetText = $item['minDays'] . '–' . $item['targetDays'] . ' ' . $this->translate($unitKey);
			} else {
				$targetText = $item['targetDays'] . ' ' . $this->translate($unitKey);
			}

			if ($item['slaStatus'] === PriorityConstants::SLA_STATUS_PENDING || !$item['startedAt']) {
				$realizationText = '-';
			} elseif (!$item['hasSla']) {
				$realizationText = $item['isCompleted']
					? $this->translate('plugins.generic.priorityDashboard.authorStatus.completed')
					: ($item['isCurrent'] ? $this->translate('plugins.generic.priorityDashboard.author.inProgress') : '-');
			} elseif ($item['isCompleted']) {
				$realizationText = $item['netDays'] . ' ' . $this->translate($unitKey);
			} else {
				$realizationText = $this->translate('plugins.generic.priorityDashboard.author.dayNumber', [
					'current' => $item['currentDayNumber'],
				]);
			}

			$authorStages[] = [
				'label' => $label,
				'startedAt' => $item['startedAt'] ? $this->formatLocalizedDate($item['startedAt']) : '-',
				'dueAt' => $item['dueAt'] ? $this->formatLocalizedDate($item['dueAt']) : '-',
				'targetText' => $targetText,
				'realizationText' => $realizationText,
				'slaStatus' => $item['slaStatus'],
				'statusLabel' => $this->translate($item['authorStatusLocaleKey']),
				'isCurrent' => $item['isCurrent'],
				'pausedSince' => $item['pausedSince'] ? $this->formatLocalizedDate($item['pausedSince']) : null,
			];
		}

		$current = $snap['currentStage'];
		$currentBannerTitle = $this->translate('plugins.generic.priorityDashboard.stage.' . ($current['stageKey'] ?? 'initial_screening'));
		if (!empty($current['round']) && $current['stageKey'] === PriorityConstants::STAGE_REVIEW) {
			$currentBannerTitle = $this->translate('plugins.generic.priorityDashboard.stage.reviewRound', ['round' => $current['round']]);
		}

		$currentUnitKey = (($current['dayType'] ?? PriorityConstants::DAY_TYPE_WORKING) === PriorityConstants::DAY_TYPE_CALENDAR)
			? 'plugins.generic.priorityDashboard.unit.calendarDays'
			: 'plugins.generic.priorityDashboard.unit.workingDays';

		$currentDayOfTargetText = (!empty($current['targetDays']) && (int) $current['targetDays'] > 0)
			? $this->translate('plugins.generic.priorityDashboard.author.dayOfTarget', [
				'current' => $current['currentDayNumber'] ?? 0,
				'target' => $current['targetDays'],
				'unit' => $this->translate($currentUnitKey),
			])
			: null;

		$formattedLogs = [];
		foreach ($snap['activityLogs'] as $logItem) {
			$logItem['occurredAtFormatted'] = $this->formatLocalizedDate($logItem['occurredAt'], true);
			$formattedLogs[] = $logItem;
		}

		$templateMgr->assign([
			'journalName' => $snap['journalName'],
			'submissionId' => $snap['submissionId'],
			'articleTitle' => $snap['articleTitle'],
			'dateSubmitted' => $snap['dateSubmitted'] ? $this->formatLocalizedDate($snap['dateSubmitted']) : '-',
			'isPublished' => $snap['isPublished'],
			'isDeclined' => $snap['isDeclined'],
			'plottedIssueLabel' => $snap['plottedIssueLabel'],
			'waitingForAuthorSince' => $snap['waitingForAuthorSince'] ? $this->formatLocalizedDate($snap['waitingForAuthorSince'], true) : null,
			'activeReviewProgress' => $snap['activeReviewProgress'],
			'currentBannerTitle' => $currentBannerTitle,
			'currentStage' => $current,
			'currentDueFormatted' => !empty($current['dueAt']) ? $this->formatLocalizedDate($current['dueAt']) : null,
			'currentDayOfTargetText' => $currentDayOfTargetText,
			'stepper' => $snap['stepper'],
			'authorStages' => $authorStages,
			'reviewRounds' => $snap['reviewRounds'],
			'authorNote' => $article->getAuthorNote(),
			'activityLogs' => $formattedLogs,
			'contactHref' => $this->formatContactHref($supportContact),
			'langEnUrl' => $router->url($request, null, 'priority', $plainToken, null, ['locale' => 'en_US']),
			'langIdUrl' => $router->url($request, null, 'priority', $plainToken, null, ['locale' => 'id_ID']),
			'currentLocale' => $this->activeLocale,
		]);

		$templateMgr->display(self::$plugin->getTemplateResource('authorPortal.tpl'));
	}

	/**
	 * Render clear localized message when link is expired (3 months post publish/decline) or deactivated.
	 * @param PKPRequest $request
	 * @param string $reason
	 * @param array|null $snap
	 * @param string $plainToken
	 * @return void
	 */
	protected function renderExpiredOrInvalid($request, $reason, $snap = null, $plainToken = '') {
		$templateMgr = $this->preparePublicTemplate($request);
		$router = $request->getRouter();
		$supportContact = $snap
			? (self::$plugin->getSupportContact($snap['contextId']) ?: ($snap['journalContactEmail'] ?? null))
			: null;

		$opForSwitch = $plainToken !== '' ? $plainToken : 'index';
		$templateMgr->assign([
			'reason' => $reason,
			'journalName' => $snap['journalName'] ?? null,
			'submissionId' => $snap['submissionId'] ?? null,
			'contactHref' => $this->formatContactHref($supportContact),
			'currentLocale' => $this->activeLocale,
			'langEnUrl' => $router->url($request, null, 'priority', $opForSwitch, null, ['locale' => 'en_US']),
			'langIdUrl' => $router->url($request, null, 'priority', $opForSwitch, null, ['locale' => 'id_ID']),
		]);

		$templateMgr->display(self::$plugin->getTemplateResource('authorExpired.tpl'));
	}

	/**
	 * Send anti-indexing and no-cache HTTP headers.
	 * @return void
	 */
	protected function sendSecurityHeaders() {
		if (!headers_sent()) {
			header('X-Robots-Tag: noindex, nofollow, noarchive');
			header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
			header('Pragma: no-cache');
		}
	}

	/**
	 * Resolve and register explicit English / Bahasa Indonesia UI switching for domestic and international authors,
	 * independent of OJS PKPLocale::getLocale()'s request-level static cache and journal supportedLocales.
	 * @param PKPRequest $request
	 * @return void
	 */
	protected function applyOptionalLocaleSwitch($request) {
		$requestedLocale = trim((string) $request->getUserVar('locale'));
		$session = $request->getSession();
		if (in_array($requestedLocale, ['en_US', 'id_ID'], true)) {
			$session->setSessionVar('priorityAuthorLocale', $requestedLocale);
		}

		$sessionLocale = $session->getSessionVar('priorityAuthorLocale');
		if (in_array($sessionLocale, ['en_US', 'id_ID'], true)) {
			$this->activeLocale = $sessionLocale;
		} else {
			$ojsLocale = class_exists('AppLocale') ? AppLocale::getLocale() : 'en_US';
			$this->activeLocale = ($ojsLocale === 'id_ID') ? 'id_ID' : 'en_US';
		}

		$localeFilePath = self::$plugin->getPluginPath() . '/locale/' . $this->activeLocale . '/locale.po';
		if (file_exists($localeFilePath)) {
			AppLocale::registerLocaleFile($this->activeLocale, $localeFilePath);
		}
	}

	/**
	 * Prepare standalone public Smarty TemplateManager without any OJS backend/dashboard links,
	 * binding Smarty's {translate} function to the author's active locale for this standalone view.
	 * @param PKPRequest $request
	 * @return TemplateManager
	 */
	protected function preparePublicTemplate($request) {
		AppLocale::requireComponents(LOCALE_COMPONENT_PKP_COMMON, LOCALE_COMPONENT_APP_COMMON);
		$templateMgr = TemplateManager::getManager($request);

		$activeLocale = $this->activeLocale;
		$templateMgr->unregisterPlugin('function', 'translate');
		$templateMgr->registerPlugin('function', 'translate', function ($params, $smarty) use ($activeLocale) {
			if (empty($params['key'])) {
				return '';
			}
			$key = $params['key'];
			unset($params['key']);
			if (isset($params['params']) && is_array($params['params'])) {
				$params = array_merge($params, $params['params']);
				unset($params['params']);
			}
			return AppLocale::translate($key, $params, $activeLocale);
		});

		$cssUrl = $request->getBaseUrl() . '/' . self::$plugin->getPluginPath() . '/styles/authorPortal.css';
		$templateMgr->assign([
			'authorPortalCssUrl' => $cssUrl,
		]);
		return $templateMgr;
	}

	/**
	 * Translate a locale key in the author's active locale.
	 * @param string $key
	 * @param array $params
	 * @return string
	 */
	protected function translate($key, $params = []) {
		return AppLocale::translate($key, $params, $this->activeLocale);
	}

	/**
	 * Format a datetime string using localized short month names for en_US and id_ID.
	 * @param string $dateTimeStr
	 * @param bool $includeTime
	 * @return string
	 */
	protected function formatLocalizedDate($dateTimeStr, $includeTime = false) {
		$ts = strtotime($dateTimeStr);
		if ($ts === false) {
			return (string) $dateTimeStr;
		}
		$monthNum = (int) date('n', $ts);
		$monthName = $this->translate('plugins.generic.priorityDashboard.monthShort.' . $monthNum);
		$formatted = date('d', $ts) . ' ' . $monthName . ' ' . date('Y', $ts);
		if ($includeTime) {
			$formatted .= ' ' . date('H:i', $ts);
		}
		return $formatted;
	}

	/**
	 * Resolve the plain tracking token from the URL path, handler args, or request parameters.
	 * @param array $args
	 * @param PKPRequest $request
	 * @return string
	 */
	protected function resolveToken($args, $request) {
		if (!empty(self::$requestedToken)) {
			return self::$requestedToken;
		}
		if (!empty($args[0])) {
			return trim((string) $args[0]);
		}
		return trim((string) $request->getUserVar('token'));
	}

	/**
	 * Format a support contact value (URL or email address) into a safe anchor href.
	 * @param string|null $contact
	 * @return string|null
	 */
	protected function formatContactHref($contact) {
		if (!$contact) {
			return null;
		}
		if (strpos($contact, 'http://') === 0 || strpos($contact, 'https://') === 0 || strpos($contact, 'mailto:') === 0) {
			return $contact;
		}
		if (filter_var($contact, FILTER_VALIDATE_EMAIL)) {
			return 'mailto:' . $contact;
		}
		return null;
	}
}
