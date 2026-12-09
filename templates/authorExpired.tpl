{**
 * templates/authorExpired.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Public message displayed when a Priority tracking link has expired (3 months post publish/decline)
 * or has been deactivated.
 *}
<!DOCTYPE html>
<html lang="{$currentLocale|replace:"_":"-"|escape}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow, noarchive">
	<title>{translate key="plugins.generic.priorityDashboard.expired.pageTitle"}</title>
	<link rel="stylesheet" href="{$authorPortalCssUrl|escape}">
</head>
<body class="ap-body ap-gate-body">
	<main class="ap-gate-card">
		{if $langIdUrl && $langEnUrl}
			<div class="ap-lang-switch">
				<a href="{$langIdUrl|escape}" class="{if $currentLocale == 'id_ID'}ap-lang-active{/if}">ID</a>
				<span>&middot;</span>
				<a href="{$langEnUrl|escape}" class="{if $currentLocale != 'id_ID'}ap-lang-active{/if}">EN</a>
			</div>
		{/if}
		{if $journalName}
			<div class="ap-meta-line">{$journalName|escape}{if $submissionId} &middot; #{$submissionId|escape}{/if}</div>
		{/if}
		<h1 class="ap-gate-title">{translate key="plugins.generic.priorityDashboard.expired.heading"}</h1>
		<p class="ap-gate-desc">
			{if $reason == 'expired'}
				{translate key="plugins.generic.priorityDashboard.expired.messageThreeMonths"}
			{elseif $reason == 'deactivated'}
				{translate key="plugins.generic.priorityDashboard.expired.messageDeactivated"}
			{else}
				{translate key="plugins.generic.priorityDashboard.expired.messageInvalid"}
			{/if}
		</p>
		{if $contactHref}
			<div class="ap-gate-footer">
				<a href="{$contactHref|escape}" class="ap-btn-contact">
					{translate key="plugins.generic.priorityDashboard.author.contactButton"}
				</a>
			</div>
		{/if}
	</main>
</body>
</html>
