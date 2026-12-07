<?php
/**
 * @file pages/PriorityAuthorHandler.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityAuthorHandler
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Public token-based Author Monitoring Portal handler.
 * Enforces server-side correspondent email verification, rate limiting, noindex headers, no-cache freshness,
 * and strict zero-leakage of reviewer/editor identities, internal notes, and correspondent emails.
 */

import('classes.handler.Handler');
import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

class PriorityAuthorHandler extends Handler
{
    /** @var PriorityDashboardPlugin */
    protected static $plugin;

    /** @var string|null Dynamic token captured from /{journal}/priority/{token} URL */
    protected static $requestedToken = null;

    /**
     * Inject plugin reference.
     * @param PriorityDashboardPlugin $plugin
     */
    public static function setPlugin($plugin)
    {
        self::$plugin = $plugin;
    }

    /**
     * Store dynamic token captured during LoadHandler hook.
     * @param string $token
     */
    public static function setRequestedToken($token)
    {
        self::$requestedToken = trim((string) $token);
    }

    /**
     * Redirect bare /priority index to 404 or expired state.
     *
     * @param array $args
     * @param PKPRequest $request
     * @return void
     */
    public function index($args, $request)
    {
        if (!empty($args[0])) {
            self::$requestedToken = trim((string) $args[0]);
            return $this->view($args, $request);
        }
        $this->sendSecurityHeaders();
        $this->renderExpiredOrInvalid($request, 'not_found');
    }

    /**
     * Display either the Correspondent Email Verification Gate
     * or the verified Author Priority Monitoring Portal.
     */
    public function view($args, $request)
    {
        $this->sendSecurityHeaders();
        $this->applyOptionalLocaleSwitch($request);

        $plainToken = $this->resolveToken($args, $request);
        if ($plainToken === '' || strlen($plainToken) < 16) {
            $this->renderExpiredOrInvalid($request, 'not_found');
            return;
        }

        $services = self::$plugin->getServices();
        $tokenHash = $services['tokenService']->hashToken($plainToken);
        $article = $services['articleDao']->getByTokenHash($tokenHash);

        if (!$article) {
            $this->renderExpiredOrInvalid($request, 'not_found');
            return;
        }

        // Synchronize live from OJS events on every page open (fresh data, no stale cache)
        $threshold = self::$plugin->getApproachingThresholdDays($article->getContextId());
        $snap = $services['synchronizer']->synchronize($article, [
            'approachingThresholdDays' => $threshold,
            'locale' => AppLocale::getLocale(),
        ]);

        if (!$snap) {
            $this->renderExpiredOrInvalid($request, 'not_found');
            return;
        }

        // Check active flag and 3-month auto-expiration after publish/decline
        $validity = $services['tokenService']->evaluateLinkValidity($article);
        if (!$validity['isValid']) {
            $this->renderExpiredOrInvalid($request, $validity['reason'], $snap);
            return;
        }

        // Verify session matches the CURRENT correspondent email hash in OJS
        // (OJS author account login NEVER automatically grants access; changing correspondent email in OJS invalidates old session)
        $session = $request->getSession();
        $verifiedMap = (array) $session->getSessionVar('priorityAuthorVerified');
        $liveEmailNorm = strtolower(trim((string) ($snap['correspondentEmail'] ?? '')));
        $expectedSessionDigest = $liveEmailNorm !== '' ? hash('sha256', $tokenHash . ':' . $liveEmailNorm) : '';

        $isVerified = $expectedSessionDigest !== '' && isset($verifiedMap[$tokenHash]) && hash_equals($expectedSessionDigest, (string) $verifiedMap[$tokenHash]);

        if (!$isVerified) {
            $errorCode = trim((string) $request->getUserVar('err'));
            $this->renderVerificationGate($request, $plainToken, $snap, $errorCode);
            return;
        }

        $this->renderAuthorPortal($request, $plainToken, $article, $snap);
    }

    /**
     * Handle POST submission of the Correspondent Email Gate with server-side rate limiting.
     */
    public function verify($args, $request)
    {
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
        $recentFailures = $services['accessDao']->countRecentFailedAttempts($tokenPrefix, $ipAddress, PriorityConstants::DEFAULT_RATE_LIMIT_WINDOW_MINUTES);
        if ($recentFailures >= PriorityConstants::DEFAULT_RATE_LIMIT_MAX_ATTEMPTS) {
            $request->redirect(null, 'priority', $plainToken, null, ['err' => 'rate_limited']);
            return;
        }

        $article = $services['articleDao']->getByTokenHash($tokenHash);
        if (!$article) {
            $services['accessDao']->logAuthorAttempt(null, $tokenPrefix, $ipAddress, false);
            $this->renderExpiredOrInvalid($request, 'not_found');
            return;
        }

        $validity = $services['tokenService']->evaluateLinkValidity($article);
        if (!$validity['isValid']) {
            $this->renderExpiredOrInvalid($request, $validity['reason']);
            return;
        }

        $snap = $services['synchronizer']->synchronize($article);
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
     */
    protected function renderVerificationGate($request, $plainToken, $snap, $errorCode = '')
    {
        $templateMgr = $this->preparePublicTemplate($request);
        $router = $request->getRouter();

        $errorMessage = null;
        if ($errorCode === 'rate_limited') {
            $errorMessage = __('plugins.generic.priorityDashboard.authorGate.errorRateLimited');
        } elseif ($errorCode === 'invalid_email') {
            $errorMessage = __('plugins.generic.priorityDashboard.authorGate.errorInvalidEmail');
        }

        $supportContact = self::$plugin->getSupportContact($snap['contextId']) ?: $snap['journalContactEmail'] ?? null;

        $templateMgr->assign([
            'journalName' => $snap['journalName'],
            'submissionId' => $snap['submissionId'],
            'verifyUrl' => $router->url($request, null, 'priority', 'verify', [$plainToken]),
            'langEnUrl' => $router->url($request, null, 'priority', $plainToken, null, ['locale' => 'en_US']),
            'langIdUrl' => $router->url($request, null, 'priority', $plainToken, null, ['locale' => 'id_ID']),
            'currentLocale' => AppLocale::getLocale(),
            'errorMessage' => $errorMessage,
            'contactHref' => $this->formatContactHref($supportContact),
        ]);

        $templateMgr->display(self::$plugin->getTemplateResource('authorGate.tpl'));
    }

    /**
     * Render the verified Author Priority Monitoring Portal.
     * Strictly omits correspondentEmail, internalNote, reviewer/editor names, and OJS dashboard links.
     */
    protected function renderAuthorPortal($request, $plainToken, $article, $snap)
    {
        $templateMgr = $this->preparePublicTemplate($request);
        $router = $request->getRouter();

        $supportContact = self::$plugin->getSupportContact($snap['contextId']) ?: $snap['journalContactEmail'] ?? null;

        // Build sanitized stage rows with Author-only terminology ('Past Target' instead of 'Overdue')
        $authorStages = [];
        foreach ($snap['stageTimeline'] as $item) {
            if ($item['stageKey'] === PriorityConstants::STAGE_REVIEW && $item['round'] > 0) {
                $label = $item['subRound'] > 0 ? __('plugins.generic.priorityDashboard.stage.reviewRevisionCheck', ['round' => $item['round']]) : __('plugins.generic.priorityDashboard.stage.reviewRound', ['round' => $item['round']]);
            } else {
                $label = __('plugins.generic.priorityDashboard.stage.' . $item['stageKey']);
            }

            if (!$item['hasSla']) {
                $targetText = !empty($snap['plottedIssueLabel']) ? __('plugins.generic.priorityDashboard.author.issueAssigned', ['issue' => $snap['plottedIssueLabel']]) : __('plugins.generic.priorityDashboard.authorStatus.followingPlot');
            } elseif ($item['minDays'] > 0 && $item['minDays'] < $item['targetDays']) {
                $unitKey = $item['dayType'] === PriorityConstants::DAY_TYPE_CALENDAR ? 'plugins.generic.priorityDashboard.unit.days' : 'plugins.generic.priorityDashboard.unit.workingDays';
                $targetText = $item['minDays'] . '–' . $item['targetDays'] . ' ' . __($unitKey);
            } else {
                $unitKey = $item['dayType'] === PriorityConstants::DAY_TYPE_CALENDAR ? 'plugins.generic.priorityDashboard.unit.days' : 'plugins.generic.priorityDashboard.unit.workingDays';
                $targetText = $item['targetDays'] . ' ' . __($unitKey);
            }

            if ($item['slaStatus'] === PriorityConstants::SLA_STATUS_PENDING || !$item['startedAt']) {
                $realizationText = '-';
            } elseif (!$item['hasSla']) {
                $realizationText = $item['isCompleted'] ? __('plugins.generic.priorityDashboard.authorStatus.completed') : ($item['isCurrent'] ? __('plugins.generic.priorityDashboard.author.inProgress') : '-');
            } elseif ($item['isCompleted']) {
                $unitKey = $item['dayType'] === PriorityConstants::DAY_TYPE_CALENDAR ? 'plugins.generic.priorityDashboard.unit.days' : 'plugins.generic.priorityDashboard.unit.workingDays';
                $realizationText = $item['netDays'] . ' ' . __($unitKey);
            } else {
                $realizationText = __('plugins.generic.priorityDashboard.author.dayNumber', [
                    'current' => $item['currentDayNumber'],
                ]);
            }

            $authorStages[] = [
                'label' => $label,
                'startedAt' => $item['startedAt'] ? date('d M Y', strtotime($item['startedAt'])) : '-',
                'dueAt' => $item['dueAt'] ? date('d M Y', strtotime($item['dueAt'])) : '-',
                'targetText' => $targetText,
                'realizationText' => $realizationText,
                'slaStatus' => $item['slaStatus'],
                'statusLabel' => __($item['authorStatusLocaleKey']),
                'isCurrent' => $item['isCurrent'],
                'pausedSince' => $item['pausedSince'] ? date('d M Y', strtotime($item['pausedSince'])) : null,
            ];
        }

        $current = $snap['currentStage'];
        $currentBannerTitle = __('plugins.generic.priorityDashboard.stage.' . ($current['stageKey'] ?? 'initial_screening'));
        if (!empty($current['round']) && $current['stageKey'] === PriorityConstants::STAGE_REVIEW) {
            $currentBannerTitle = __('plugins.generic.priorityDashboard.stage.reviewRound', ['round' => $current['round']]);
        }

        $templateMgr->assign([
            'journalName' => $snap['journalName'],
            'submissionId' => $snap['submissionId'],
            'articleTitle' => $snap['articleTitle'],
            'dateSubmitted' => $snap['dateSubmitted'] ? date('d M Y', strtotime($snap['dateSubmitted'])) : '-',
            'isPublished' => $snap['isPublished'],
            'isDeclined' => $snap['isDeclined'],
            'plottedIssueLabel' => $snap['plottedIssueLabel'],
            'waitingForAuthorSince' => $snap['waitingForAuthorSince'] ? date('d M Y H:i', strtotime($snap['waitingForAuthorSince'])) : null,
            'activeReviewProgress' => $snap['activeReviewProgress'],
            'currentBannerTitle' => $currentBannerTitle,
            'currentStage' => $current,
            'currentDueFormatted' => !empty($current['dueAt']) ? date('d M Y', strtotime($current['dueAt'])) : null,
            'stepper' => $snap['stepper'],
            'authorStages' => $authorStages,
            'reviewRounds' => $snap['reviewRounds'],
            'authorNote' => $article->getAuthorNote(),
            'activityLogs' => $snap['activityLogs'],
            'contactHref' => $this->formatContactHref($supportContact),
            'langEnUrl' => $router->url($request, null, 'priority', $plainToken, null, ['locale' => 'en_US']),
            'langIdUrl' => $router->url($request, null, 'priority', $plainToken, null, ['locale' => 'id_ID']),
            'currentLocale' => AppLocale::getLocale(),
        ]);

        $templateMgr->display(self::$plugin->getTemplateResource('authorPortal.tpl'));
    }

    /**
     * Render clear localized message when link is expired (3 months post publish/decline) or deactivated.
     */
    protected function renderExpiredOrInvalid($request, $reason, $snap = null)
    {
        $templateMgr = $this->preparePublicTemplate($request);
        $supportContact = $snap ? (self::$plugin->getSupportContact($snap['contextId']) ?: $snap['journalContactEmail'] ?? null) : null;

        $templateMgr->assign([
            'reason' => $reason,
            'journalName' => $snap['journalName'] ?? null,
            'submissionId' => $snap['submissionId'] ?? null,
            'contactHref' => $this->formatContactHref($supportContact),
        ]);

        $templateMgr->display(self::$plugin->getTemplateResource('authorExpired.tpl'));
    }

    /**
     * Send anti-indexing and no-cache HTTP headers.
     */
    protected function sendSecurityHeaders()
    {
        if (!headers_sent()) {
            header('X-Robots-Tag: noindex, nofollow, noarchive');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }
    }

    /**
     * Support explicit English / Bahasa Indonesia UI switching for domestic and international authors.
     */
    protected function applyOptionalLocaleSwitch($request)
    {
        $requestedLocale = trim((string) $request->getUserVar('locale'));
        $session = $request->getSession();
        if (in_array($requestedLocale, ['en_US', 'id_ID'], true)) {
            $session->setSessionVar('priorityAuthorLocale', $requestedLocale);
        }
        $activeLocale = $session->getSessionVar('priorityAuthorLocale');
        if (in_array($activeLocale, ['en_US', 'id_ID'], true)) {
            AppLocale::registerLocaleFile($activeLocale, self::$plugin->getPluginPath() . '/locale/' . $activeLocale . '/locale.po');
            $session->setSessionVar('currentLocale', $activeLocale);
        }
    }

    /**
     * Prepare standalone public Smarty TemplateManager without any OJS backend/dashboard links.
     *
     * @param PKPRequest $request
     * @return TemplateManager
     */
    protected function preparePublicTemplate($request)
    {
        AppLocale::requireComponents(LOCALE_COMPONENT_PKP_COMMON, LOCALE_COMPONENT_APP_COMMON);
        $templateMgr = TemplateManager::getManager($request);
        $cssUrl = $request->getBaseUrl() . '/' . self::$plugin->getPluginPath() . '/styles/authorPortal.css';
        $templateMgr->assign([
            'authorPortalCssUrl' => $cssUrl,
        ]);
        return $templateMgr;
    }

    /**
     * Resolve the plain tracking token from the URL path, handler args, or request parameters.
     *
     * @param array $args
     * @param PKPRequest $request
     * @return string
     */
    protected function resolveToken($args, $request)
    {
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
     *
     * @param string|null $contact
     * @return string|null
     */
    protected function formatContactHref($contact)
    {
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
