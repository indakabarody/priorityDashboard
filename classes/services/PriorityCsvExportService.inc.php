<?php

/**
 * @file plugins/generic/priorityDashboard/classes/services/PriorityCsvExportService.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityCsvExportService
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Generates UTF-8 BOM Excel-compatible CSV exports for the Priority list
 * and SLA Compliance Reports using localized column headers.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

class PriorityCsvExportService {
	/**
	 * Build CSV string (with UTF-8 BOM for direct Excel compatibility) for Priority articles list.
	 * @param array $rows Prepared dashboard article rows
	 * @return string
	 */
	public function exportArticlesCsv($rows) {
		$stream = fopen('php://temp', 'r+');
		fwrite($stream, "\xEF\xBB\xBF");

		fputcsv($stream, [
			$this->t('plugins.generic.priorityDashboard.csv.submissionId'),
			$this->t('plugins.generic.priorityDashboard.csv.journal'),
			$this->t('plugins.generic.priorityDashboard.csv.articleTitle'),
			$this->t('plugins.generic.priorityDashboard.csv.currentStage'),
			$this->t('plugins.generic.priorityDashboard.csv.dueDate'),
			$this->t('plugins.generic.priorityDashboard.csv.slaStatus'),
			$this->t('plugins.generic.priorityDashboard.csv.enrolledAt'),
			$this->t('plugins.generic.priorityDashboard.csv.linkStatus'),
		]);

		foreach ($rows as $r) {
			fputcsv($stream, [
				$r['submissionId'],
				$r['journalName'],
				$r['articleTitle'],
				$r['currentStageLabel'],
				$r['dueDateFormatted'] ?: '-',
				$r['managerStatusLabel'],
				$r['enrolledAt'],
				$r['linkStatusLabel'],
			]);
		}

		rewind($stream);
		$csv = stream_get_contents($stream);
		fclose($stream);
		return $csv;
	}

	/**
	 * Build CSV string (with UTF-8 BOM for direct Excel compatibility) for SLA Compliance Report.
	 * @param array $report Output from PriorityComplianceReportService::generateReport()
	 * @return string
	 */
	public function exportComplianceReportCsv($report) {
		$stream = fopen('php://temp', 'r+');
		fwrite($stream, "\xEF\xBB\xBF");

		// Section 1: Journal summary
		fputcsv($stream, [
			$this->t('plugins.generic.priorityDashboard.csv.journal'),
			$this->t('plugins.generic.priorityDashboard.csv.totalArticles'),
			$this->t('plugins.generic.priorityDashboard.csv.compliantArticles'),
			$this->t('plugins.generic.priorityDashboard.csv.delayedArticles'),
			$this->t('plugins.generic.priorityDashboard.csv.complianceRate'),
		]);

		foreach ($report['journals'] as $j) {
			fputcsv($stream, [
				$j['journalName'],
				$j['totalArticles'],
				$j['compliantArticles'],
				$j['delayedArticles'],
				$j['complianceRate'] . '%',
			]);
		}

		fputcsv($stream, []);

		// Section 2: Detailed stage breakdown
		fputcsv($stream, [
			$this->t('plugins.generic.priorityDashboard.csv.submissionId'),
			$this->t('plugins.generic.priorityDashboard.csv.journal'),
			$this->t('plugins.generic.priorityDashboard.csv.stage'),
			$this->t('plugins.generic.priorityDashboard.csv.dayType'),
			$this->t('plugins.generic.priorityDashboard.csv.targetDays'),
			$this->t('plugins.generic.priorityDashboard.csv.netRealizationDays'),
			$this->t('plugins.generic.priorityDashboard.csv.authorPauseDays'),
			$this->t('plugins.generic.priorityDashboard.csv.slaStatus'),
		]);

		foreach ($report['stageRows'] as $sr) {
			$stageLabel = $sr['stageKey'] === PriorityConstants::STAGE_REVIEW && $sr['round'] > 0
				? $this->t('plugins.generic.priorityDashboard.stage.reviewRound', ['round' => $sr['round']])
				: $this->t('plugins.generic.priorityDashboard.stage.' . $sr['stageKey']);

			$dayTypeLabel = ($sr['dayType'] ?? PriorityConstants::DAY_TYPE_WORKING) === PriorityConstants::DAY_TYPE_CALENDAR
				? $this->t('plugins.generic.priorityDashboard.unit.calendarDays')
				: $this->t('plugins.generic.priorityDashboard.unit.workingDays');

			fputcsv($stream, [
				$sr['submissionId'],
				$sr['journalName'],
				$stageLabel,
				$dayTypeLabel,
				$sr['targetDays'],
				$sr['netDays'],
				$sr['pausedDays'],
				$this->t($sr['reportStatusLocaleKey']),
			]);
		}

		rewind($stream);
		$csv = stream_get_contents($stream);
		fclose($stream);
		return $csv;
	}

	/**
	 * Translate a locale key using OJS localization when available.
	 * @param string $key
	 * @param array $params
	 * @return string
	 */
	protected function t($key, $params = []) {
		if (function_exists('__')) {
			return __($key, $params);
		}
		return $key;
	}
}
