{**
 * templates/complianceReport.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Per-Journal & Cross-Journal Priority SLA Compliance Report.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="pd-container">
	<div class="pd-topbar">
		<div>
			<h1 class="pd-title">{translate key="plugins.generic.priorityDashboard.compliance.heading"}</h1>
			<p class="pd-subtitle">{translate key="plugins.generic.priorityDashboard.compliance.subheading"}</p>
		</div>
		<div class="pd-topbar-actions">
			<a class="pd-btn pd-btn-outline" href="{url page="priorityDashboard" op="exportCsv" type="compliance" journalId=$filterJournalId enrolledFrom=$enrolledFrom enrolledTo=$enrolledTo}">
				{translate key="plugins.generic.priorityDashboard.action.exportExcelCsv"}
			</a>
			<a class="pd-btn pd-btn-outline" href="{url page="priorityDashboard" op="index"}">
				&larr; {translate key="plugins.generic.priorityDashboard.action.backToList"}
			</a>
		</div>
	</div>

	<form method="get" action="{url page="priorityDashboard" op="compliance"}" class="pd-filter-bar">
		<div class="pd-filter-group">
			<label for="rep-journal">{translate key="plugins.generic.priorityDashboard.field.journal"}</label>
			<select id="rep-journal" name="journalId">
				<option value="0">{translate key="plugins.generic.priorityDashboard.filter.allJournals"}</option>
				{foreach from=$journalsMap key="jId" item="jName"}
					<option value="{$jId|escape}" {if $filterJournalId == $jId}selected{/if}>{$jName|escape}</option>
				{/foreach}
			</select>
		</div>
		<div class="pd-filter-group">
			<label for="rep-from">{translate key="plugins.generic.priorityDashboard.compliance.periodFrom"}</label>
			<input id="rep-from" type="date" name="enrolledFrom" value="{$enrolledFrom|escape}">
		</div>
		<div class="pd-filter-group">
			<label for="rep-to">{translate key="plugins.generic.priorityDashboard.compliance.periodTo"}</label>
			<input id="rep-to" type="date" name="enrolledTo" value="{$enrolledTo|escape}">
		</div>
		<div class="pd-filter-actions">
			<button type="submit" class="pd-btn pd-btn-outline">{translate key="plugins.generic.priorityDashboard.action.filter"}</button>
			<a href="{url page="priorityDashboard" op="compliance"}" class="pd-btn pd-btn-ghost">{translate key="plugins.generic.priorityDashboard.action.reset"}</a>
		</div>
	</form>

	{* Summary Cards *}
	<div class="pd-kpi-grid pd-kpi-grid-3">
		<div class="pd-kpi-card pd-kpi-success">
			<div class="pd-kpi-label">{translate key="plugins.generic.priorityDashboard.compliance.compliantCard"}</div>
			<div class="pd-kpi-value">{$report.summary.compliantArticles|escape} ({$report.summary.complianceRate|escape}%)</div>
		</div>
		<div class="pd-kpi-card pd-kpi-danger">
			<div class="pd-kpi-label">{translate key="plugins.generic.priorityDashboard.compliance.delayedCard"}</div>
			<div class="pd-kpi-value">{$report.summary.delayedArticles|escape}</div>
		</div>
		<div class="pd-kpi-card pd-kpi-neutral">
			<div class="pd-kpi-label">{translate key="plugins.generic.priorityDashboard.compliance.avgPauseCard"}</div>
			<div class="pd-kpi-value">{$report.summary.averageAuthorPauseDays|escape} {translate key="plugins.generic.priorityDashboard.unit.days"}</div>
		</div>
	</div>

	{* Cross-Journal Summary Table *}
	<section class="pd-card pd-table-wrap">
		<h2 class="pd-section-title">{translate key="plugins.generic.priorityDashboard.compliance.journalRecapHeading"}</h2>
		<table class="pd-table">
			<thead>
				<tr>
					<th>{translate key="plugins.generic.priorityDashboard.table.journal"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.compliance.colArticles"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.status.onTrack"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.status.delayedReport"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.compliance.colRate"}</th>
				</tr>
			</thead>
			<tbody>
				{if $report.journals|@count == 0}
					<tr>
						<td colspan="5" class="pd-empty-cell">{translate key="plugins.generic.priorityDashboard.table.empty"}</td>
					</tr>
				{else}
					{foreach from=$report.journals item="jRow"}
						<tr>
							<td><strong>{$jRow.journalName|escape}</strong></td>
							<td>{$jRow.totalArticles|escape}</td>
							<td>{$jRow.compliantArticles|escape}</td>
							<td>{$jRow.delayedArticles|escape}</td>
							<td>
								<span class="pd-pill {if $jRow.complianceRate >= 85}pd-pill-on_track{elseif $jRow.complianceRate >= 70}pd-pill-approaching{else}pd-pill-overdue{/if}">
									{$jRow.complianceRate|escape}%
								</span>
							</td>
						</tr>
					{/foreach}
				{/if}
			</tbody>
		</table>
	</section>

	{* Detailed Stage Breakdown Table *}
	<section class="pd-card pd-table-wrap">
		<h2 class="pd-section-title">{translate key="plugins.generic.priorityDashboard.compliance.stageBreakdownHeading"}</h2>
		<table class="pd-table">
			<thead>
				<tr>
					<th>{translate key="plugins.generic.priorityDashboard.table.code"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.journal"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.stage"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.compliance.colTarget"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.compliance.colNetRealization"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.compliance.colAuthorPause"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.table.status"}</th>
				</tr>
			</thead>
			<tbody>
				{if $report.stageRows|@count == 0}
					<tr>
						<td colspan="7" class="pd-empty-cell">{translate key="plugins.generic.priorityDashboard.table.empty"}</td>
					</tr>
				{else}
					{foreach from=$report.stageRows item="sRow"}
						<tr>
							<td><strong>{$sRow.submissionId|escape}</strong></td>
							<td>{$sRow.journalName|escape}</td>
							<td>
								{if $sRow.stageKey == 'review' && $sRow.round > 0}
									{translate key="plugins.generic.priorityDashboard.stage.reviewRoundShort" round=$sRow.round}
								{else}
									{translate key="plugins.generic.priorityDashboard.stage.`$sRow.stageKey`"}
								{/if}
							</td>
							<td>
								{$sRow.targetDays|escape}
								{if $sRow.dayType == 'calendar'}
									{translate key="plugins.generic.priorityDashboard.unit.calendarDays"}
								{else}
									{translate key="plugins.generic.priorityDashboard.unit.workingDays"}
								{/if}
							</td>
							<td>
								{$sRow.netDays|escape}
								{if $sRow.dayType == 'calendar'}
									{translate key="plugins.generic.priorityDashboard.unit.calendarDays"}
								{else}
									{translate key="plugins.generic.priorityDashboard.unit.workingDays"}
								{/if}
							</td>
							<td>{$sRow.pausedDays|escape} {translate key="plugins.generic.priorityDashboard.unit.days"}</td>
							<td>
								<span class="pd-pill pd-pill-{$sRow.slaStatus|escape}">
									<span class="pd-status-dot" aria-hidden="true"></span>
									{translate key=$sRow.reportStatusLocaleKey}
								</span>
							</td>
						</tr>
					{/foreach}
				{/if}
			</tbody>
		</table>
		<p class="pd-footnote">{translate key="plugins.generic.priorityDashboard.compliance.netDurationFootnote"}</p>
	</section>
</div>
{/block}
