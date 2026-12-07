{**
 * templates/settings.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Per-journal Priority SLA configuration modal in Website Settings -> Plugins.
 *}
<script>
	$(function () {ldelim}
		$('#priorityDashboardSettings').pkpHandler('$.pkp.controllers.form.AjaxFormHandler');
	{rdelim});
</script>

<form
	class="pkp_form"
	id="priorityDashboardSettings"
	method="POST"
	action="{url router=$smarty.const.ROUTE_COMPONENT op="manage" category="generic" plugin=$pluginName verb="settings" save=true}"
>
	{csrf}

	{fbvFormArea id="priorityDashboardSlaSettingsArea"}
		{fbvFormSection title="plugins.generic.priorityDashboard.settings.initialMinDays"}
			{fbvElement type="text" id="initialMinDays" value=$initialMinDays size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.priorityDashboard.settings.initialTargetDays"}
			{fbvElement type="text" id="initialTargetDays" value=$initialTargetDays size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.priorityDashboard.settings.initialDayType"}
			{fbvElement type="select" id="initialDayType" from=$dayTypeOptions selected=$initialDayType translate=false size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.priorityDashboard.settings.reviewRound1Days"}
			{fbvElement type="text" id="reviewRound1Days" value=$reviewRound1Days size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.priorityDashboard.settings.reviewRoundNextDays"}
			{fbvElement type="text" id="reviewRoundNextDays" value=$reviewRoundNextDays size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.priorityDashboard.settings.approachingThresholdDays"}
			{fbvElement type="text" id="approachingThresholdDays" value=$approachingThresholdDays size=$fbvStyles.size.SMALL}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.priorityDashboard.settings.workingDays" description="plugins.generic.priorityDashboard.settings.workingDaysDesc" list=true}
			{foreach from=$weekdayOptions key="dayNum" item="dayLabel"}
				{assign var="isWorkingDayChecked" value=in_array($dayNum, $workingDays)}
				{fbvElement type="checkbox" id="workingDays-`$dayNum`" name="workingDays[]" value=$dayNum checked=$isWorkingDayChecked label=$dayLabel translate=false}
			{/foreach}
		{/fbvFormSection}
		{fbvFormSection title="plugins.generic.priorityDashboard.settings.supportContact" description="plugins.generic.priorityDashboard.settings.supportContactDesc"}
			{fbvElement type="text" id="supportContact" value=$supportContact}
		{/fbvFormSection}
	{/fbvFormArea}

	{fbvFormButtons submitText="common.save"}
</form>
