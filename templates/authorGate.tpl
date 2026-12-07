{**
 * templates/authorGate.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Correspondent Email Verification Gate for Author Priority Monitoring.
 *}
<!DOCTYPE html>
<html lang="{$currentLocale|replace:"_":"-"|escape}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow, noarchive">
	<title>{translate key="plugins.generic.priorityDashboard.authorGate.pageTitle"} &ndash; #{$submissionId|escape}</title>
	<link rel="stylesheet" href="{$authorPortalCssUrl|escape}">
</head>
<body class="ap-body ap-gate-body">
	<main class="ap-gate-card">
		<div class="ap-lang-switch">
			<a href="{$langIdUrl|escape}" class="{if $currentLocale == 'id_ID'}ap-lang-active{/if}">ID</a>
			<span>&middot;</span>
			<a href="{$langEnUrl|escape}" class="{if $currentLocale != 'id_ID'}ap-lang-active{/if}">EN</a>
		</div>

		<div class="ap-meta-line">
			{$journalName|escape} &middot; {translate key="plugins.generic.priorityDashboard.author.articleCode"} {$submissionId|escape}
		</div>
		<h1 class="ap-gate-title">{translate key="plugins.generic.priorityDashboard.authorGate.heading"}</h1>
		<p class="ap-gate-desc">{translate key="plugins.generic.priorityDashboard.authorGate.instructions"}</p>

		{if $errorMessage}
			<div class="ap-alert ap-alert-error" role="alert">
				{$errorMessage|escape}
			</div>
		{/if}

		<form method="post" action="{$verifyUrl|escape}" class="ap-gate-form">
			<label for="ap-correspondent-email">{translate key="plugins.generic.priorityDashboard.authorGate.emailLabel"}</label>
			<input
				id="ap-correspondent-email"
				type="email"
				name="correspondentEmail"
				required
				autocomplete="email"
				placeholder="{translate key="plugins.generic.priorityDashboard.authorGate.emailPlaceholder"}"
			>
			<button type="submit" class="ap-btn-primary">
				{translate key="plugins.generic.priorityDashboard.authorGate.submitButton"}
			</button>
		</form>

		<div class="ap-gate-footer">
			{if $contactHref}
				<a href="{$contactHref|escape}" class="ap-support-link">
					{translate key="plugins.generic.priorityDashboard.authorGate.contactHelp"}
				</a>
			{else}
				<span>{translate key="plugins.generic.priorityDashboard.authorGate.contactHelpPlain"}</span>
			{/if}
		</div>
	</main>
</body>
</html>
