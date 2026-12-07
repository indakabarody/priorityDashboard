<?php
/**
 * @file classes/services/PriorityComplianceReportService.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file LICENSE.
 *
 * @class PriorityComplianceReportService
 * @ingroup plugins_generic_priorityDashboard
 *
 * @brief Generates per-journal and cross-journal SLA compliance reports.
 */

import('plugins.generic.priorityDashboard.classes.domain.PriorityConstants');

class PriorityComplianceReportService
{
    /** @var PriorityArticleDAO */
    protected $articleDao;

    /** @var PriorityWorkflowSynchronizer */
    protected $synchronizer;

    /**
     * Constructor.
     * @param PriorityArticleDAO $articleDao
     * @param PriorityWorkflowSynchronizer $synchronizer
     */
    public function __construct($articleDao, $synchronizer)
    {
        $this->articleDao = $articleDao;
        $this->synchronizer = $synchronizer;
    }

    /**
     * Build full compliance report data across allowed journals and enrollment period.
     *
     * Compliance calculation formulas:
     * - Net duration = stage total duration minus author revision pause (in working/configured days).
     * - Article is compliant iff every evaluated SLA stage completed or is running within target.
     *   Stages marked 'not_evaluated' ('Tidak dinilai') and non-SLA stages (copyediting/production) are excluded.
     * - Journal compliance rate = compliant Priority articles / total Priority articles in period.
     * - Report period follows Priority enrollment date (enrolled_at).
     *
     * @param int[] $allowedContextIds
     * @param array $filters Optional: contextId, enrolledFrom, enrolledTo, now, locale
     * @return array
     */
    public function generateReport($allowedContextIds, $filters = [])
    {
        $articles = $this->articleDao->getMany($allowedContextIds, [
            'contextId' => !empty($filters['contextId']) ? (int) $filters['contextId'] : null,
            'enrolledFrom' => $filters['enrolledFrom'] ?? null,
            'enrolledTo' => $filters['enrolledTo'] ?? null,
        ]);

        $totalArticles = 0;
        $compliantArticles = 0;
        $delayedArticles = 0;
        $totalAuthorPauseDays = 0;
        $articlesWithPauseCount = 0;

        $journalBuckets = [];
        $stageBreakdownRows = [];

        foreach ($articles as $article) {
            $snapshot = $this->synchronizer->synchronize($article, [
                'now' => $filters['now'] ?? null,
                'locale' => $filters['locale'] ?? null,
            ]);
            if (!$snapshot) {
                continue;
            }

            $totalArticles++;
            $ctxId = $snapshot['contextId'];
            if (!isset($journalBuckets[$ctxId])) {
                $journalBuckets[$ctxId] = [
                    'contextId' => $ctxId,
                    'journalName' => $snapshot['journalName'],
                    'totalArticles' => 0,
                    'compliantArticles' => 0,
                    'delayedArticles' => 0,
                    'complianceRate' => 0,
                ];
            }

            $articleIsCompliant = true;
            $articlePauseDays = 0;

            foreach ($snapshot['stageTimeline'] as $stageItem) {
                $status = $stageItem['slaStatus'];
                $articlePauseDays += (int) $stageItem['pausedDays'];

                // Exclude non-SLA stages, future pending stages, and 'not_evaluated' stages ()
                if (!$stageItem['hasSla'] || $status === PriorityConstants::SLA_STATUS_NOT_EVALUATED || $status === PriorityConstants::SLA_STATUS_PENDING || $status === PriorityConstants::SLA_STATUS_FOLLOWING_PLOT) {
                    continue;
                }

                $stageCompliant = $status !== PriorityConstants::SLA_STATUS_OVERDUE && (int) $stageItem['netDays'] <= (int) $stageItem['targetDays'];
                if (!$stageCompliant) {
                    $articleIsCompliant = false;
                }

                $stageBreakdownRows[] = [
                    'submissionId' => $snapshot['submissionId'],
                    'contextId' => $ctxId,
                    'journalName' => $snapshot['journalName'],
                    'articleTitle' => $snapshot['articleTitle'],
                    'enrolledAt' => $article->getEnrolledAt(),
                    'stageKey' => $stageItem['stageKey'],
                    'round' => $stageItem['round'],
                    'subRound' => $stageItem['subRound'],
                    'targetDays' => (int) $stageItem['targetDays'],
                    'dayType' => $stageItem['dayType'],
                    'netDays' => (int) $stageItem['netDays'],
                    'pausedDays' => (int) $stageItem['pausedDays'],
                    'slaStatus' => $stageCompliant ? PriorityConstants::SLA_STATUS_ON_TRACK : PriorityConstants::SLA_STATUS_OVERDUE,
                    'isCompliant' => $stageCompliant,
                    'reportStatusLocaleKey' => $stageCompliant ? 'plugins.generic.priorityDashboard.status.onTrack' : 'plugins.generic.priorityDashboard.status.delayedReport',
                ];
            }

            $totalAuthorPauseDays += $articlePauseDays;
            $articlesWithPauseCount++;

            $journalBuckets[$ctxId]['totalArticles']++;
            if ($articleIsCompliant) {
                $compliantArticles++;
                $journalBuckets[$ctxId]['compliantArticles']++;
            } else {
                $delayedArticles++;
                $journalBuckets[$ctxId]['delayedArticles']++;
            }
        }

        foreach ($journalBuckets as &$bucket) {
            $bucket['complianceRate'] = $bucket['totalArticles'] > 0 ? (int) round(($bucket['compliantArticles'] / $bucket['totalArticles']) * 100) : 100;
        }
        unset($bucket);

        $overallComplianceRate = $totalArticles > 0 ? (int) round(($compliantArticles / $totalArticles) * 100) : 100;

        $averageAuthorPauseDays = $totalArticles > 0 ? round($totalAuthorPauseDays / $totalArticles, 1) : 0;

        return [
            'summary' => [
                'totalArticles' => $totalArticles,
                'compliantArticles' => $compliantArticles,
                'delayedArticles' => $delayedArticles,
                'complianceRate' => $overallComplianceRate,
                'averageAuthorPauseDays' => $averageAuthorPauseDays,
            ],
            'journals' => array_values($journalBuckets),
            'stageRows' => $stageBreakdownRows,
        ];
    }
}
