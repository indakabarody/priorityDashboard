{**
 * templates/dashboard.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Main Priority Manager Dashboard panel.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="pd-container">
	<div class="pd-topbar">
		<div>
			<h1 class="pd-title">{translate key="plugins.generic.priorityDashboard.dashboard.heading"}</h1>
			<p class="pd-subtitle">{translate key="plugins.generic.priorityDashboard.dashboard.subheading"}</p>
		</div>
		<div class="pd-topbar-actions">
			<a class="pd-btn pd-btn-outline" href="{url page="priorityDashboard" op="compliance"}">
				{translate key="plugins.generic.priorityDashboard.nav.complianceReport"}
			</a>
			<a class="pd-btn pd-btn-outline" href="{url page="priorityDashboard" op="administration"}">
				{translate key="plugins.generic.priorityDashboard.nav.administration"}
			</a>
			<a class="pd-btn pd-btn-outline" href="{url page="priorityDashboard" op="exportCsv" type="articles" journalId=$filterJournalId stage=$filterStage slaStatus=$filterStatus}">
				{translate key="plugins.generic.priorityDashboard.action.exportExcelCsv"}
			</a>
			<button type="button" class="pd-btn pd-btn-primary" data-pd-toggle="pd-enroll-panel">
				+ {translate key="plugins.generic.priorityDashboard.action.addArticle"}
			</button>
		</div>
	</div>

	{if $flashNotice}
		<div class="pd-alert pd-alert-success" role="status">
			<span>&#10003; {$flashNotice|escape}</span>
		</div>
	{/if}

	{* KPI Summary Cards *}
	<div class="pd-kpi-grid">
		<div class="pd-kpi-card pd-kpi-neutral">
			<div class="pd-kpi-label">{translate key="plugins.generic.priorityDashboard.kpi.active"}</div>
			<div class="pd-kpi-value">{$kpi.active|escape}</div>
		</div>
		<div class="pd-kpi-card pd-kpi-success">
			<div class="pd-kpi-label">{translate key="plugins.generic.priorityDashboard.status.onTrack"}</div>
			<div class="pd-kpi-value">{$kpi.onTrack|escape}</div>
		</div>
		<div class="pd-kpi-card pd-kpi-warning">
			<div class="pd-kpi-label">{translate key="plugins.generic.priorityDashboard.status.approaching"}</div>
			<div class="pd-kpi-value">{$kpi.approaching|escape}</div>
		</div>
		<div class="pd-kpi-card pd-kpi-danger">
			<div class="pd-kpi-label">{translate key="plugins.generic.priorityDashboard.status.overdue"}</div>
			<div class="pd-kpi-value">{$kpi.overdue|escape}</div>
		</div>
		<div class="pd-kpi-card pd-kpi-info">
			<div class="pd-kpi-label">{translate key="plugins.generic.priorityDashboard.status.waitingAuthor"}</div>
			<div class="pd-kpi-value">{$kpi.waitingAuthor|escape}</div>
		</div>
	</div>

	{* Collapsible Add Priority Article Form *}
	<section id="pd-enroll-panel" class="pd-card pd-collapsible pd-hidden" aria-label="{translate key="plugins.generic.priorityDashboard.enroll.heading"}">
		<h2 class="pd-section-title">{translate key="plugins.generic.priorityDashboard.enroll.heading"}</h2>
		<form method="post" action="{url page="priorityDashboard" op="enroll"}" class="pd-form-grid">
			<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
			<div class="pd-field">
				<label for="pd-context-id">{translate key="plugins.generic.priorityDashboard.field.journal"} *</label>
				<select id="pd-context-id" name="contextId" required>
					{foreach from=$journalsMap key="jId" item="jName"}
						<option value="{$jId|escape}" {if $jId == $currentContextId}selected{/if}>{$jName|escape}</option>
					{/foreach}
				</select>
			</div>
			<div class="pd-field">
				<label for="pd-submission-id">{translate key="plugins.generic.priorityDashboard.field.submissionId"} *</label>
				<input id="pd-submission-id" type="number" min="1" name="submissionId" required placeholder="{translate key="plugins.generic.priorityDashboard.field.submissionIdPlaceholder"}">
			</div>
			<div class="pd-field pd-field-full">
				<label for="pd-internal-note">{translate key="plugins.generic.priorityDashboard.field.internalNote"}</label>
				<textarea id="pd-internal-note" name="internalNote" rows="2" placeholder="{translate key="plugins.generic.priorityDashboard.field.optionalPlaceholder"}"></textarea>
			</div>
			<div class="pd-field pd-field-full">
				<label for="pd-author-note">{translate key="plugins.generic.priorityDashboard.field.authorNote"}</label>
				<textarea id="pd-author-note" name="authorNote" rows="2" placeholder="{translate key="plugins.generic.priorityDashboard.field.optionalPlaceholder"}"></textarea>
			</div>
			<div class="pd-field pd-field-full pd-checkbox-row">
				<label>
					<input type="checkbox" name="sendEmailNow" value="1">
					{translate key="plugins.generic.priorityDashboard.enroll.sendEmailImmediately"}
				</label>
				<span class="pd-hint">{translate key="plugins.generic.priorityDashboard.enroll.correspondentAutoHint"}</span>
			</div>
			<div class="pd-field pd-field-full pd-form-actions">
				<button type="submit" class="pd-btn pd-btn-primary">
					{translate key="plugins.generic.priorityDashboard.enroll.submitButton"}
				</button>
			</div>
		</form>
	</section>

	{* Active Reminder Alert Banners + Quick JM Action Note *}
	{if $alerts|@count > 0}
		<div class="pd-alerts-stack">
			{foreach from=$alerts item="alert"}
				<div class="pd-alert pd-alert-{$alert.severity|escape}">
					<div class="pd-alert-main">
						{if $alert.type == 'overdue'}
							<strong>&#9888;</strong>
							{translate key="plugins.generic.priorityDashboard.alert.overdueBanner" submissionId=$alert.submissionId journalName=$alert.journalName days=$alert.overdueDays}
						{elseif $alert.type == 'approaching'}
							<strong>&#9200;</strong>
							{translate key="plugins.generic.priorityDashboard.alert.approachingBanner" submissionId=$alert.submissionId journalName=$alert.journalName days=$alert.remainingDays}
						{elseif $alert.type == 'turnitin_recheck'}
							<strong>&#128269;</strong>
							{translate key="plugins.generic.priorityDashboard.alert.turnitinBanner" submissionId=$alert.submissionId journalName=$alert.journalName days=$alert.daysSinceRevision}
						{/if}
						{if $alert.acknowledged && $alert.actionNote}
							<span class="pd-ack-tag">&#10003; {translate key="plugins.generic.priorityDashboard.reminder.actionRecorded"}: {$alert.actionNote|escape}</span>
						{/if}
					</div>
					<form method="post" action="{url page="priorityDashboard" op="acknowledgeReminder"}" class="pd-inline-action-form">
						<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
						<input type="hidden" name="submissionId" value="{$alert.submissionId|escape}">
						<input type="hidden" name="stageLogId" value="{$alert.stageLogId|escape}">
						<input type="hidden" name="reminderType" value="{$alert.type|escape}">
						<input type="text" name="actionNote" required placeholder="{translate key="plugins.generic.priorityDashboard.reminder.actionPlaceholder"}" value="{$alert.actionNote|escape}">
						<button type="submit" class="pd-btn pd-btn-sm pd-btn-outline">
							{translate key="plugins.generic.priorityDashboard.reminder.saveAction"}
						</button>
					</form>
				</div>
			{/foreach}
		</div>
	{/if}

	{* Filter Bar *}
	<form method="get" action="{url page="priorityDashboard" op="index"}" class="pd-filter-bar">
		<div class="pd-filter-group">
			<label for="filter-journal">{translate key="plugins.generic.priorityDashboard.field.journal"}</label>
			<select id="filter-journal" name="journalId">
				<option value="0">{translate key="plugins.generic.priorityDashboard.filter.allJournals"}</option>
				{foreach from=$journalsMap key="jId" item="jName"}
					<option value="{$jId|escape}" {if $filterJournalId == $jId}selected{/if}>{$jName|escape}</option>
				{/foreach}
			</select>
		</div>
		<div class="pd-filter-group">
			<label for="filter-stage">{translate key="plugins.generic.priorityDashboard.field.stage"}</label>
			<select id="filter-stage" name="stage">
				<option value="">{translate key="plugins.generic.priorityDashboard.filter.allStages"}</option>
				<option value="initial_screening" {if $filterStage == 'initial_screening'}selected{/if}>{translate key="plugins.generic.priorityDashboard.stage.initial_screening"}</option>
				<option value="review" {if $filterStage == 'review'}selected{/if}>{translate key="plugins.generic.priorityDashboard.stage.review"}</option>
				<option value="copyediting" {if $filterStage == 'copyediting'}selected{/if}>{translate key="plugins.generic.priorityDashboard.stage.copyediting"}</option>
				<option value="production" {if $filterStage == 'production'}selected{/if}>{translate key="plugins.generic.priorityDashboard.stage.production"}</option>
				<option value="published" {if $filterStage == 'published'}selected{/if}>{translate key="plugins.generic.priorityDashboard.stage.published"}</option>
			</select>
		</div>
		<div class="pd-filter-group">
			<label for="filter-status">{translate key="plugins.generic.priorityDashboard.field.slaStatus"}</label>
			<select id="filter-status" name="slaStatus">
				<option value="">{translate key="plugins.generic.priorityDashboard.filter.allStatuses"}</option>
				<option value="on_track" {if $filterStatus == 'on_track'}selected{/if}>{translate key="plugins.generic.priorityDashboard.status.onTrack"}</option>
				<option value="approaching" {if $filterStatus == 'approaching'}selected{/if}>{translate key="plugins.generic.priorityDashboard.status.approaching"}</option>
				<option value="overdue" {if $filterStatus == 'overdue'}selected{/if}>{translate key="plugins.generic.priorityDashboard.status.overdue"}</option>
				<option value="waiting_party" {if $filterStatus == 'waiting_party'}selected{/if}>{translate key="plugins.generic.priorityDashboard.status.waitingParty"}</option>
			</select>
		</div>
		<div class="pd-filter-actions">
			<button type="submit" class="pd-btn pd-btn-outline">{translate key="plugins.generic.priorityDashboard.action.filter"}</button>
			<a href="{url page="priorityDashboard" op="index"}" class="pd-btn pd-btn-ghost">{translate key="plugins.generic.priorityDashboard.action.reset"}</a>
		</div>
	</form>

	{* Priority Articles Table *}
	<div class="pd-card pd-table-wrap">
		<table class="pd-table">
			<thead>
				<tr>
					<th>{translate key="plugins.generic.priorityDashboard.table.code"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.journal"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.title"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.stage"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.dueDate"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.status"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.actions"}</th>
				</tr>
			</thead>
			<tbody>
				{if $articleRows|@count == 0}
					<tr>
						<td colspan="7" class="pd-empty-cell">{translate key="plugins.generic.priorityDashboard.table.empty"}</td>
					</tr>
				{else}
					{foreach from=$articleRows item="row"}
						<tr>
							<td><strong>{$row.submissionId|escape}</strong></td>
							<td>{$row.journalName|escape}</td>
							<td class="pd-title-cell">
								<div class="pd-article-title">{$row.articleTitle|escape}</div>
								{if !$row.isLinkValid}
									<span class="pd-pill pd-pill-muted">{$row.linkStatusLabel|escape}</span>
								{/if}
							</td>
							<td>{$row.currentStageLabel|escape}</td>
							<td>{$row.dueDateFormatted|escape}</td>
							<td>
								<span class="pd-pill pd-pill-{$row.currentSlaStatus|escape}">
									<span class="pd-status-dot" aria-hidden="true"></span>
									{$row.managerStatusLabel|escape}
								</span>
							</td>
							<td class="pd-actions-cell">
								<a class="pd-action-link" href="{url page="priorityDashboard" op="result" path=$row.priorityArticleId}">
									{translate key="plugins.generic.priorityDashboard.action.linkAndQr"}
								</a>
								<span class="pd-sep">&middot;</span>
								<button type="button" class="pd-link-btn" data-pd-toggle="pd-notes-{$row.priorityArticleId|escape}">
									{translate key="plugins.generic.priorityDashboard.action.notes"}
								</button>
								{if $row.isInitialStage}
									<span class="pd-sep">&middot;</span>
									<form method="post" action="{url page="priorityDashboard" op="turnitinAction"}" class="pd-inline-form">
										<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
										<input type="hidden" name="priorityArticleId" value="{$row.priorityArticleId|escape}">
										{if $row.isTurnitinWaiting}
											<input type="hidden" name="mode" value="revision_received">
											<button type="submit" class="pd-link-btn pd-link-accent">
												{translate key="plugins.generic.priorityDashboard.action.markRevisionReceived"}
											</button>
										{else}
											<input type="hidden" name="mode" value="wait_author">
											<button type="submit" class="pd-link-btn">
												{translate key="plugins.generic.priorityDashboard.action.markTurnitinWait"}
											</button>
										{/if}
									</form>
								{/if}
							</td>
						</tr>
						<tr id="pd-notes-{$row.priorityArticleId|escape}" class="pd-notes-drawer pd-hidden">
							<td colspan="7">
								<form method="post" action="{url page="priorityDashboard" op="updateNotes"}" class="pd-notes-form">
									<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
									<input type="hidden" name="priorityArticleId" value="{$row.priorityArticleId|escape}">
									<div class="pd-notes-cols">
										<div>
											<label>{translate key="plugins.generic.priorityDashboard.field.internalNote"}</label>
											<textarea name="internalNote" rows="2">{$row.internalNote|escape}</textarea>
										</div>
										<div>
											<label>{translate key="plugins.generic.priorityDashboard.field.authorNote"}</label>
											<textarea name="authorNote" rows="2">{$row.authorNote|escape}</textarea>
										</div>
									</div>
									<div class="pd-notes-footer">
										<button type="submit" class="pd-btn pd-btn-sm pd-btn-primary">
											{translate key="common.save"}
										</button>
									</div>
								</form>
							</td>
						</tr>
					{/foreach}
				{/if}
			</tbody>
		</table>
	</div>
</div>
{/block}
