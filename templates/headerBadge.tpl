{**
 * templates/headerBadge.tpl
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * Backend header reminder badge for authorized Priority Dashboard users.
 *}
<div class="app__headerAction pd-header-badge-wrap">
	<a href="{$priorityBadgeUrl|escape}" class="pd-header-badge-link" title="{translate key="plugins.generic.priorityDashboard.header.activeReminders" count=$priorityBadgeCount}">
		<span class="pd-header-badge-label">{translate key="plugins.generic.priorityDashboard.badge.priority"}</span>
		<span class="pd-header-badge-count">{$priorityBadgeCount|escape}</span>
	</a>
</div>
