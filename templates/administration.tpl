{**
 * templates/administration.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Administration screen for Per-Journal SLA Parameters, Holidays, and User Access Control.
 *}
{extends file="layouts/backend.tpl"}

{block name="page"}
<div class="pd-container">
	<div class="pd-topbar">
		<div>
			<h1 class="pd-title">{translate key="plugins.generic.priorityDashboard.admin.pageTitle"}</h1>
			<p class="pd-subtitle">{translate key="plugins.generic.priorityDashboard.admin.subheading"}</p>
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

	{* 1. Per-Journal SLA Configuration *}
	{if $selectedJournalId > 0}
	<section class="pd-card">
		<div class="pd-section-header">
			<h2 class="pd-section-title">{translate key="plugins.generic.priorityDashboard.admin.slaHeading"}</h2>
			<form method="get" action="{url page="priorityDashboard" op="administration"}" class="pd-inline-form">
				<select name="journalId" onchange="this.form.submit()">
					{foreach from=$journalsMap key="jId" item="jName"}
						<option value="{$jId|escape}" {if $selectedJournalId == $jId}selected{/if}>{$jName|escape}</option>
					{/foreach}
				</select>
			</form>
		</div>

		{if !$isSiteAdmin}
			<p class="pd-hint">{translate key="plugins.generic.priorityDashboard.admin.slaReadOnlyHint"}</p>
		{/if}

		<form method="post" action="{url page="priorityDashboard" op="saveSlaConfig"}" class="pd-form-grid">
			<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
			<input type="hidden" name="contextId" value="{$selectedJournalId|escape}">

			<div class="pd-field">
				<label>{translate key="plugins.generic.priorityDashboard.settings.initialMinDays"}</label>
				<input type="number" min="1" name="initialMinDays" value="{$slaConfigs.initial_screening.minDays|escape}" {if !$isSiteAdmin}disabled{/if}>
			</div>
			<div class="pd-field">
				<label>{translate key="plugins.generic.priorityDashboard.settings.initialTargetDays"}</label>
				<input type="number" min="1" name="initialTargetDays" value="{$slaConfigs.initial_screening.targetDays|escape}" {if !$isSiteAdmin}disabled{/if}>
			</div>
			<div class="pd-field">
				<label>{translate key="plugins.generic.priorityDashboard.settings.initialDayType"}</label>
				<select name="initialDayType" {if !$isSiteAdmin}disabled{/if}>
					<option value="working" {if $slaConfigs.initial_screening.dayType == 'working'}selected{/if}>{translate key="plugins.generic.priorityDashboard.unit.workingDays"}</option>
					<option value="calendar" {if $slaConfigs.initial_screening.dayType == 'calendar'}selected{/if}>{translate key="plugins.generic.priorityDashboard.unit.calendarDays"}</option>
				</select>
			</div>
			<div class="pd-field">
				<label>{translate key="plugins.generic.priorityDashboard.settings.reviewRound1Days"}</label>
				<input type="number" min="1" name="reviewRound1Days" value="{$slaConfigs.review_round_1.targetDays|escape}" {if !$isSiteAdmin}disabled{/if}>
			</div>
			<div class="pd-field">
				<label>{translate key="plugins.generic.priorityDashboard.settings.reviewRoundNextDays"}</label>
				<input type="number" min="1" name="reviewRoundNextDays" value="{$slaConfigs.review_round_next.targetDays|escape}" {if !$isSiteAdmin}disabled{/if}>
			</div>
			<div class="pd-field">
				<label>{translate key="plugins.generic.priorityDashboard.settings.approachingThresholdDays"}</label>
				<input type="number" min="0" name="approachingThresholdDays" value="{$approachingThreshold|escape}" {if !$isSiteAdmin}disabled{/if}>
			</div>
			<div class="pd-field pd-field-full">
				<label>{translate key="plugins.generic.priorityDashboard.settings.workingDays"}</label>
				<div class="pd-weekday-grid">
					{foreach from=$weekdayOptions key="dayNum" item="dayLabel"}
						<label class="pd-weekday-option">
							<input type="checkbox" name="workingDays[]" value="{$dayNum|escape}" {if in_array($dayNum, $workingDays)}checked{/if} {if !$isSiteAdmin}disabled{/if}>
							<span>{$dayLabel|escape}</span>
						</label>
					{/foreach}
				</div>
				<small class="pd-hint">{translate key="plugins.generic.priorityDashboard.settings.workingDaysDesc"}</small>
			</div>
			<div class="pd-field pd-field-full">
				<label>{translate key="plugins.generic.priorityDashboard.settings.supportContact"}</label>
				<input type="text" name="supportContact" value="{$supportContact|escape}" placeholder="{translate key="plugins.generic.priorityDashboard.settings.supportContactPlaceholder"}" {if !$isSiteAdmin}disabled{/if}>
			</div>
			{if $isSiteAdmin}
				<div class="pd-field pd-field-full">
					<button type="submit" class="pd-btn pd-btn-primary">{translate key="common.save"}</button>
				</div>
			{/if}
		</form>
	</section>
	{/if}

	{* 2. National Holidays & Collective Leave (Site Admin management, read-only for assigned JMs) *}
	<section class="pd-card">
		<h2 class="pd-section-title">{translate key="plugins.generic.priorityDashboard.admin.holidaysHeading"}</h2>
		{if $isSiteAdmin}
			<form method="post" action="{url page="priorityDashboard" op="saveHoliday"}" class="pd-filter-bar">
				<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
				<input type="hidden" name="holidayContextId" value="0">
				<div class="pd-filter-group">
					<label>{translate key="plugins.generic.priorityDashboard.admin.holidayDate"}</label>
					<input type="date" name="holidayDate" required>
				</div>
				<div class="pd-filter-group pd-flex-grow">
					<label>{translate key="plugins.generic.priorityDashboard.admin.holidayDescription"}</label>
					<input type="text" name="description" required placeholder="{translate key="plugins.generic.priorityDashboard.admin.holidayPlaceholder"}">
				</div>
				<div class="pd-filter-actions">
					<button type="submit" class="pd-btn pd-btn-primary">{translate key="plugins.generic.priorityDashboard.admin.addHoliday"}</button>
				</div>
			</form>
		{/if}

		<table class="pd-table">
			<thead>
				<tr>
					<th>{translate key="plugins.generic.priorityDashboard.admin.holidayDate"}</th>
					<th>{translate key="plugins.generic.priorityDashboard.admin.holidayDescription"}</th>
					{if $isSiteAdmin}<th>{translate key="plugins.generic.priorityDashboard.table.actions"}</th>{/if}
				</tr>
			</thead>
			<tbody>
				{if $holidays|@count == 0}
					<tr>
						<td colspan="{if $isSiteAdmin}3{else}2{/if}" class="pd-empty-cell">{translate key="plugins.generic.priorityDashboard.admin.noHolidays"}</td>
					</tr>
				{else}
					{foreach from=$holidays item="h"}
						<tr>
							<td><strong>{$h.holidayDate|escape}</strong></td>
							<td>{$h.description|escape}</td>
							{if $isSiteAdmin}
								<td>
									<form method="post" action="{url page="priorityDashboard" op="deleteHoliday"}" class="pd-inline-form">
										<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
										<input type="hidden" name="holidayId" value="{$h.holidayId|escape}">
										<button type="submit" class="pd-link-btn pd-link-danger">{translate key="common.delete"}</button>
									</form>
								</td>
							{/if}
						</tr>
					{/foreach}
				{/if}
			</tbody>
		</table>
	</section>

	{* 3. User Access Control & Audit Log (Site Admin Only) *}
	{if $isSiteAdmin}
		<section class="pd-card">
			<h2 class="pd-section-title">{translate key="plugins.generic.priorityDashboard.admin.accessHeading"}</h2>
			<p class="pd-hint">{translate key="plugins.generic.priorityDashboard.admin.accessDesc"}</p>

			<form method="post" action="{url page="priorityDashboard" op="grantAccess"}" class="pd-form-grid">
				<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
				<div class="pd-field">
					<label>{translate key="plugins.generic.priorityDashboard.admin.selectUser"}</label>
					<select name="targetUserId" required>
						{foreach from=$allUsers key="uId" item="uLabel"}
							<option value="{$uId|escape}">{$uLabel|escape}</option>
						{/foreach}
					</select>
				</div>
				<div class="pd-field">
					<label>{translate key="plugins.generic.priorityDashboard.admin.selectJournals"}</label>
					<select name="contextIds[]" multiple size="4" required>
						{foreach from=$allJournalsMap key="jId" item="jName"}
							<option value="{$jId|escape}">{$jName|escape}</option>
						{/foreach}
					</select>
				</div>
				<div class="pd-field pd-field-full">
					<button type="submit" class="pd-btn pd-btn-primary">{translate key="plugins.generic.priorityDashboard.admin.grantButton"}</button>
				</div>
			</form>

			<table class="pd-table pd-mt">
				<thead>
					<tr>
						<th>{translate key="plugins.generic.priorityDashboard.admin.colUser"}</th>
						<th>{translate key="plugins.generic.priorityDashboard.table.journal"}</th>
						<th>{translate key="plugins.generic.priorityDashboard.admin.colAssignedBy"}</th>
						<th>{translate key="plugins.generic.priorityDashboard.admin.colAssignedAt"}</th>
						<th>{translate key="plugins.generic.priorityDashboard.table.actions"}</th>
					</tr>
				</thead>
				<tbody>
					{if $assignments|@count == 0}
						<tr>
							<td colspan="5" class="pd-empty-cell">{translate key="plugins.generic.priorityDashboard.admin.noAssignments"}</td>
						</tr>
					{else}
						{foreach from=$assignments item="asg"}
							<tr>
								<td><strong>{$asg.userLabel|escape}</strong></td>
								<td>{$asg.journalName|escape}</td>
								<td>{$asg.assignedByLabel|escape}</td>
								<td>{$asg.assignedAt|escape}</td>
								<td>
									<form method="post" action="{url page="priorityDashboard" op="revokeAccess"}" class="pd-inline-form">
										<input type="hidden" name="csrfToken" value="{$csrfToken|escape}">
										<input type="hidden" name="targetUserId" value="{$asg.userId|escape}">
										<input type="hidden" name="contextId" value="{$asg.contextId|escape}">
										<button type="submit" class="pd-link-btn pd-link-danger">{translate key="plugins.generic.priorityDashboard.admin.revokeButton"}</button>
									</form>
								</td>
							</tr>
						{/foreach}
					{/if}
				</tbody>
			</table>
		</section>

		<section class="pd-card">
			<h2 class="pd-section-title">{translate key="plugins.generic.priorityDashboard.admin.auditHeading"}</h2>
			<table class="pd-table">
				<thead>
					<tr>
						<th>{translate key="plugins.generic.priorityDashboard.admin.colTimestamp"}</th>
						<th>{translate key="plugins.generic.priorityDashboard.admin.colAction"}</th>
						<th>{translate key="plugins.generic.priorityDashboard.admin.colActor"}</th>
						<th>{translate key="plugins.generic.priorityDashboard.admin.colUser"}</th>
						<th>{translate key="plugins.generic.priorityDashboard.table.journal"}</th>
					</tr>
				</thead>
				<tbody>
					{if $accessLogs|@count == 0}
						<tr>
							<td colspan="5" class="pd-empty-cell">{translate key="plugins.generic.priorityDashboard.table.empty"}</td>
						</tr>
					{else}
						{foreach from=$accessLogs item="log"}
							<tr>
								<td>{$log.createdAt|escape}</td>
								<td>{translate key="plugins.generic.priorityDashboard.audit.`$log.actionType`"}</td>
								<td>{$log.actorLabel|escape}</td>
								<td>{$log.targetLabel|escape}</td>
								<td>{$log.journalName|escape}</td>
							</tr>
						{/foreach}
					{/if}
				</tbody>
			</table>
		</section>
	{/if}
</div>
{/block}
