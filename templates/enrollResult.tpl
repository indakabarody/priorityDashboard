{**
 * templates/enrollResult.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Priority Link & QR Code distribution and token lifecycle screen.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="pd-container">
	<div class="pd-topbar">
		<div>
			<h1 class="pd-title">
				{translate key="plugins.generic.priorityDashboard.result.heading" submissionId=$snapshot.submissionId}
			</h1>
			<p class="pd-subtitle">{$snapshot.journalName|escape} &middot; {$snapshot.articleTitle|escape}</p>
		</div>
		<div class="pd-topbar-actions">
			<a class="pd-btn pd-btn-outline" href="{url page="priorityDashboard" op="index"}">
				&larr; {translate key="plugins.generic.priorityDashboard.action.backToList"}
			</a>
		</div>
	</div>

	{if $flashNotice}
		<div class="pd-alert pd-alert-success" role="status">
			<span>&#10003; {$flashNotice|escape}</span>
		</div>
	{/if}

	<div class="pd-result-grid">
		<section class="pd-card pd-qr-panel">
			<div class="pd-qr-header">
				<span class="pd-pill {if $isLinkValid}pd-pill-on_track{else}pd-pill-overdue{/if}">
					<span class="pd-status-dot" aria-hidden="true"></span>
					{if $isLinkValid}
						{translate key="plugins.generic.priorityDashboard.link.active"}
					{else}
						{translate key="plugins.generic.priorityDashboard.link.inactive"}
					{/if}
				</span>
				{if $expiresAt}
					<span class="pd-hint">{translate key="plugins.generic.priorityDashboard.result.expiresOn" date=$expiresAt|date_format:"%d %b %Y"}</span>
				{/if}
			</div>

			<div class="pd-qr-box">
				<img src="{$qrSvgDataUri}" alt="{translate key="plugins.generic.priorityDashboard.result.qrAlt"}" class="pd-qr-img">
			</div>

			<div class="pd-field">
				<label for="pd-tracking-url">{translate key="plugins.generic.priorityDashboard.result.authorTrackingLink"}</label>
				<div class="pd-copy-group">
					<input id="pd-tracking-url" type="text" readonly value="{$trackingUrl|escape}">
					<button
						type="button"
						class="pd-btn pd-btn-outline"
						data-pd-copy-target="pd-tracking-url"
						data-pd-copied-label="{translate key="plugins.generic.priorityDashboard.action.copied"}"
					>
						{translate key="plugins.generic.priorityDashboard.action.copyLink"}
					</button>
				</div>
			</div>

			<div class="pd-download-row">
				<a class="pd-btn pd-btn-outline" href="{url page="priorityDashboard" op="downloadQr" path=$priorityArticle->getId() format="png"}">
					{translate key="plugins.generic.priorityDashboard.action.downloadQrPng"}
				</a>
				<a class="pd-btn pd-btn-outline" href="{url page="priorityDashboard" op="downloadQr" path=$priorityArticle->getId() format="svg"}">
					{translate key="plugins.generic.priorityDashboard.action.downloadQrSvg"}
				</a>
			</div>

			<form method="post" action="{url page="priorityDashboard" op="sendAuthorEmail"}" class="pd-send-email-box">
				<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
				<input type="hidden" name="priorityArticleId" value="{$priorityArticle->getId()|escape}">
				<button type="submit" class="pd-btn pd-btn-primary pd-btn-block" {if !$snapshot.correspondentEmail}disabled{/if}>
					{translate key="plugins.generic.priorityDashboard.action.sendToCorrespondent"}
				</button>
				<div class="pd-hint">
					{if $snapshot.correspondentEmail}
						{translate key="plugins.generic.priorityDashboard.result.correspondentDestination"}: <strong>{$snapshot.correspondentEmail|escape}</strong>
					{else}
						{translate key="plugins.generic.priorityDashboard.result.noCorrespondentEmail"}
					{/if}
				</div>
			</form>
		</section>

		<section class="pd-card">
			<h2 class="pd-section-title">{translate key="plugins.generic.priorityDashboard.result.manageLinkAndNotes"}</h2>

			<div class="pd-token-controls">
				<form method="post" action="{url page="priorityDashboard" op="linkAction"}" class="pd-inline-form">
					<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
					<input type="hidden" name="priorityArticleId" value="{$priorityArticle->getId()|escape}">
					{if $priorityArticle->getIsActive()}
						<input type="hidden" name="linkOp" value="deactivate">
						<button type="submit" class="pd-btn pd-btn-outline">
							{translate key="plugins.generic.priorityDashboard.action.deactivateLink"}
						</button>
					{else}
						<input type="hidden" name="linkOp" value="activate">
						<button type="submit" class="pd-btn pd-btn-outline">
							{translate key="plugins.generic.priorityDashboard.action.activateLink"}
						</button>
					{/if}
				</form>

				<form method="post" action="{url page="priorityDashboard" op="linkAction"}" class="pd-inline-form">
					<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
					<input type="hidden" name="priorityArticleId" value="{$priorityArticle->getId()|escape}">
					<input type="hidden" name="linkOp" value="regenerate">
					<button
						type="submit"
						class="pd-btn pd-btn-danger-outline"
						data-pd-confirm="{translate key="plugins.generic.priorityDashboard.confirm.regenerateToken"}"
					>
						{translate key="plugins.generic.priorityDashboard.action.regenerateToken"}
					</button>
				</form>
			</div>

			<hr class="pd-divider">

			<form method="post" action="{url page="priorityDashboard" op="updateNotes"}" class="pd-form-stack">
				<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
				<input type="hidden" name="priorityArticleId" value="{$priorityArticle->getId()|escape}">
				<input type="hidden" name="returnTo" value="result">

				<div class="pd-field">
					<label for="res-internal-note">{translate key="plugins.generic.priorityDashboard.field.internalNote"}</label>
					<textarea id="res-internal-note" name="internalNote" rows="3">{$priorityArticle->getInternalNote()|escape}</textarea>
				</div>

				<div class="pd-field">
					<label for="res-author-note">{translate key="plugins.generic.priorityDashboard.field.authorNote"}</label>
					<textarea id="res-author-note" name="authorNote" rows="3">{$priorityArticle->getAuthorNote()|escape}</textarea>
				</div>

				<button type="submit" class="pd-btn pd-btn-primary">{translate key="common.save"}</button>
			</form>
		</section>
	</div>
</div>
{/block}
