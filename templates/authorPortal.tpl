{**
 * templates/authorPortal.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Public Author Priority Monitoring Portal.
 * Strictly omits reviewer/editor names, internal notes, correspondent email, and OJS dashboard links.
 *}
<!DOCTYPE html>
<html lang="{$currentLocale|replace:"_":"-"|escape}">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow, noarchive">
	<title>{translate key="plugins.generic.priorityDashboard.author.pageTitle"} &ndash; #{$submissionId|escape}</title>
	<link rel="stylesheet" href="{$authorPortalCssUrl|escape}">
</head>
<body class="ap-body">
	<main class="ap-shell">
		<div class="ap-card">
			<div class="ap-lang-switch">
				<a href="{$langIdUrl|escape}" class="{if $currentLocale == 'id_ID'}ap-lang-active{/if}">ID</a>
				<span>&middot;</span>
				<a href="{$langEnUrl|escape}" class="{if $currentLocale != 'id_ID'}ap-lang-active{/if}">EN</a>
			</div>

			{* Header *}
			<header class="ap-header">
				<div class="ap-header-main">
					<div class="ap-meta-line">
						{$journalName|escape} &middot; {translate key="plugins.generic.priorityDashboard.author.codeShort"} {$submissionId|escape} &middot; {translate key="plugins.generic.priorityDashboard.author.submittedOn"} {$dateSubmitted|escape}
					</div>
					<h1 class="ap-article-title">{$articleTitle|escape}</h1>
				</div>
				<div class="ap-badge-priority">
					{translate key="plugins.generic.priorityDashboard.badge.priority"}
				</div>
			</header>

			{* Current Stage Highlight Banner *}
			{if $waitingForAuthorSince}
				<section class="ap-highlight ap-highlight-warning" aria-live="polite">
					<div class="ap-highlight-left">
						<div class="ap-highlight-eyebrow">{$currentBannerTitle|escape}</div>
						<div class="ap-highlight-title">{translate key="plugins.generic.priorityDashboard.author.waitingYourRevision"}</div>
						<div class="ap-highlight-sub">
							{translate key="plugins.generic.priorityDashboard.author.waitingYourRevisionSince" since=$waitingForAuthorSince}
						</div>
					</div>
					<div class="ap-highlight-right">
						<div class="ap-highlight-eyebrow">{translate key="plugins.generic.priorityDashboard.field.slaStatus"}</div>
						<div class="ap-highlight-due">{translate key="plugins.generic.priorityDashboard.authorStatus.waitingParty"}</div>
					</div>
				</section>
			{elseif $isPublished}
				<section class="ap-highlight ap-highlight-success">
					<div class="ap-highlight-left">
						<div class="ap-highlight-eyebrow">{translate key="plugins.generic.priorityDashboard.author.youAreHere"}</div>
						<div class="ap-highlight-title">{translate key="plugins.generic.priorityDashboard.authorStatus.completed"}</div>
						{if $plottedIssueLabel}
							<div class="ap-highlight-sub">{translate key="plugins.generic.priorityDashboard.author.issueAssigned" issue=$plottedIssueLabel}</div>
						{/if}
					</div>
				</section>
			{elseif $isDeclined}
				<section class="ap-highlight ap-highlight-neutral">
					<div class="ap-highlight-left">
						<div class="ap-highlight-eyebrow">{$currentBannerTitle|escape}</div>
						<div class="ap-highlight-title">{translate key="plugins.generic.priorityDashboard.authorStatus.declined"}</div>
						<div class="ap-highlight-sub">{translate key="plugins.generic.priorityDashboard.author.decisionCompletedDesc"}</div>
					</div>
				</section>
			{else}
				<section class="ap-highlight ap-highlight-info">
					<div class="ap-highlight-left">
						<div class="ap-highlight-eyebrow">{translate key="plugins.generic.priorityDashboard.author.youAreHere"}</div>
						<div class="ap-highlight-title">{$currentBannerTitle|escape}</div>
						<div class="ap-highlight-sub">
							{if $activeReviewProgress && $activeReviewProgress.assignedCount > 0}
								{translate key="plugins.generic.priorityDashboard.author.reviewsProgress" completed=$activeReviewProgress.completedCount assigned=$activeReviewProgress.assignedCount}
							{elseif $currentStage && ($currentStage.stageKey == 'copyediting' || $currentStage.stageKey == 'production')}
								{if $plottedIssueLabel}
									{translate key="plugins.generic.priorityDashboard.author.issueAssigned" issue=$plottedIssueLabel}
								{else}
									{translate key="plugins.generic.priorityDashboard.authorStatus.followingPlot"}
								{/if}
							{else}
								{translate key="plugins.generic.priorityDashboard.author.editorialInProgress"}
							{/if}
						</div>
					</div>
					{if $currentDueFormatted}
						<div class="ap-highlight-right">
							<div class="ap-highlight-eyebrow">{translate key="plugins.generic.priorityDashboard.table.dueDate"}</div>
							<div class="ap-highlight-due">{$currentDueFormatted|escape}</div>
							{if $currentDayOfTargetText}
								<div class="ap-highlight-sub">
									{$currentDayOfTargetText|escape}
								</div>
							{/if}
						</div>
					{/if}
				</section>
			{/if}

			{* 6-Stage Stepper *}
			<nav class="ap-stepper" aria-label="{translate key="plugins.generic.priorityDashboard.author.stepperLabel"}">
				<div class="ap-step ap-step-{$stepper.submission|escape}">
					<div class="ap-step-bar"></div>
					<span class="ap-step-name">{translate key="plugins.generic.priorityDashboard.stage.submission"}</span>
				</div>
				<div class="ap-step ap-step-{$stepper.initial_screening|escape}">
					<div class="ap-step-bar"></div>
					<span class="ap-step-name">{translate key="plugins.generic.priorityDashboard.stage.initial_screening"}</span>
				</div>
				<div class="ap-step ap-step-{$stepper.review|escape}">
					<div class="ap-step-bar"></div>
					<span class="ap-step-name">{translate key="plugins.generic.priorityDashboard.stage.review"}</span>
				</div>
				<div class="ap-step ap-step-{$stepper.copyediting|escape}">
					<div class="ap-step-bar"></div>
					<span class="ap-step-name">{translate key="plugins.generic.priorityDashboard.stage.copyediting"}</span>
				</div>
				<div class="ap-step ap-step-{$stepper.production|escape}">
					<div class="ap-step-bar"></div>
					<span class="ap-step-name">{translate key="plugins.generic.priorityDashboard.stage.production"}</span>
				</div>
				<div class="ap-step ap-step-{$stepper.published|escape}">
					<div class="ap-step-bar"></div>
					<span class="ap-step-name">{translate key="plugins.generic.priorityDashboard.stage.published"}</span>
				</div>
			</nav>

			{* Stage SLA Table *}
			<section class="ap-section">
				<div class="ap-table-scroll">
					<table class="ap-table">
						<thead>
							<tr>
								<th>{translate key="plugins.generic.priorityDashboard.table.stage"}</th>
								<th>{translate key="plugins.generic.priorityDashboard.author.colStarted"}</th>
								<th>{translate key="plugins.generic.priorityDashboard.compliance.colTarget"}</th>
								<th>{translate key="plugins.generic.priorityDashboard.table.dueDate"}</th>
								<th>{translate key="plugins.generic.priorityDashboard.author.colRealization"}</th>
								<th>{translate key="plugins.generic.priorityDashboard.table.status"}</th>
							</tr>
						</thead>
						<tbody>
							{foreach from=$authorStages item="st"}
								<tr class="{if $st.isCurrent}ap-row-current{/if}">
									<td>
										<strong>{$st.label|escape}</strong>
										{if $st.pausedSince}
											<div class="ap-waiting-chip">
												{translate key="plugins.generic.priorityDashboard.author.waitingYourRevision"} ({$st.pausedSince|escape})
											</div>
										{/if}
									</td>
									<td>{$st.startedAt|escape}</td>
									<td>{$st.targetText|escape}</td>
									<td>{$st.dueAt|escape}</td>
									<td>{$st.realizationText|escape}</td>
									<td>
										<span class="ap-status ap-status-{$st.slaStatus|escape}">
											<span class="ap-dot" aria-hidden="true"></span>
											{$st.statusLabel|escape}
										</span>
										{if $st.isCurrent}
											<span class="ap-here-marker">&larr; {translate key="plugins.generic.priorityDashboard.author.hereMarker"}</span>
										{/if}
									</td>
								</tr>
							{/foreach}
						</tbody>
					</table>
				</div>
			</section>

			{* Review Round History *}
			{if $reviewRounds|@count > 0}
				<section class="ap-section">
					<h2 class="ap-section-title">{translate key="plugins.generic.priorityDashboard.author.roundHistoryHeading"}</h2>
					<div class="ap-rounds-list">
						{foreach from=$reviewRounds item="rr"}
							<div class="ap-round-chip">
								<strong>{translate key="plugins.generic.priorityDashboard.stage.reviewRound" round=$rr.round}</strong>
								<span>&middot; {$rr.netDays|escape} {translate key="plugins.generic.priorityDashboard.unit.workingDays"}</span>
								{if $rr.assignedReviews > 0}
									<span>&middot; {translate key="plugins.generic.priorityDashboard.author.reviewsCountShort" completed=$rr.completedReviews assigned=$rr.assignedReviews}</span>
								{/if}
							</div>
						{/foreach}
					</div>
				</section>
			{/if}

			{* JM Note to Author *}
			{if $authorNote}
				<section class="ap-section ap-note-box">
					<h2 class="ap-section-title">{translate key="plugins.generic.priorityDashboard.author.journalNoteHeading"}</h2>
					<p>{$authorNote|escape|nl2br}</p>
				</section>
			{/if}

			{* Chronological Curated Activity Log *}
			<section class="ap-section">
				<h2 class="ap-section-title">{translate key="plugins.generic.priorityDashboard.author.activityLogHeading"}</h2>
				{if $activityLogs|@count == 0}
					<p class="ap-muted">{translate key="plugins.generic.priorityDashboard.table.empty"}</p>
				{else}
					<ul class="ap-log-list">
						{foreach from=$activityLogs item="logItem"}
							<li>
								<span class="ap-log-time">{$logItem.occurredAtFormatted|escape}</span>
								<span class="ap-log-msg">{$logItem.translatedMessage|escape}</span>
							</li>
						{/foreach}
					</ul>
				{/if}
			</section>

			{* Contact Journal / Customer Service Button *}
			{if $contactHref}
				<footer class="ap-footer">
					<a href="{$contactHref|escape}" class="ap-btn-contact">
						{translate key="plugins.generic.priorityDashboard.author.contactButton"}
					</a>
				</footer>
			{/if}
		</div>
	</main>
</body>
</html>
