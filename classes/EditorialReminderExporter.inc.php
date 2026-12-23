<?php
/**
 * @file plugins/generic/editorialReminderDashboard/classes/EditorialReminderExporter.inc.php
 *
 * Copyright (c) 2026 Indaka Barody
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class EditorialReminderExporter
 * @ingroup plugins_generic_editorialReminderDashboard
 *
 * @brief Generates Excel (.xlsx multi-sheet), CSV (UTF-8 with BOM), and PDF 1.4 reports
 * for both Journal Dashboard and Site-level Publishing House Dashboard.
 */

class EditorialReminderExporter {

	/**
	 * Export Journal Dashboard data in the requested format ('xlsx', 'csv', 'pdf').
	 *
	 * @param string $format 'xlsx'|'csv'|'pdf'
	 * @param array $dashboardData Output of EditorialReminderService::getJournalDashboardData()
	 * @param array $metadata {reportTitle, journalName, exportedAt, activeFiltersText, exportedBy}
	 * @return void
	 */
	public function exportJournalReport($format, $dashboardData, $metadata) {
		$items = isset($dashboardData['items']) ? $dashboardData['items'] : [];
		$safeSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '-', strtolower($metadata['journalName'] ?: 'journal'));
		$dateStamp = date('Ymd-His');

		// Sheet 1 rows: Metadata header + Article table
		$sheet1Rows = $this->_buildMetadataRows($metadata);
		$sheet1Rows[] = [];
		$sheet1Rows[] = [
			__('plugins.generic.editorialReminderDashboard.table.code'),
			__('plugins.generic.editorialReminderDashboard.table.title'),
			__('plugins.generic.editorialReminderDashboard.table.stage'),
			__('plugins.generic.editorialReminderDashboard.table.editor'),
			__('plugins.generic.editorialReminderDashboard.table.startDate'),
			__('plugins.generic.editorialReminderDashboard.table.dueDate'),
			__('plugins.generic.editorialReminderDashboard.table.timeRemaining'),
			__('plugins.generic.editorialReminderDashboard.table.status'),
			__('plugins.generic.editorialReminderDashboard.table.delayCause'),
			__('plugins.generic.editorialReminderDashboard.roundHistory.cumulativeDays'),
		];

		// Sheet 2 rows: Reviewer details
		$sheet2Rows = [
			[$metadata['reportTitle'] . ' - ' . __('plugins.generic.editorialReminderDashboard.export.reviewerSheetTitle')],
			[__('plugins.generic.editorialReminderDashboard.export.journal'), $metadata['journalName']],
			[__('plugins.generic.editorialReminderDashboard.export.exportedAt'), $metadata['exportedAt']],
			[],
			[
				__('plugins.generic.editorialReminderDashboard.table.code'),
				__('plugins.generic.editorialReminderDashboard.table.title'),
				__('plugins.generic.editorialReminderDashboard.table.stage'),
				__('plugins.generic.editorialReminderDashboard.reviewer.name'),
				__('plugins.generic.editorialReminderDashboard.reviewer.dateAssigned'),
				__('plugins.generic.editorialReminderDashboard.reviewer.dateResponseDue'),
				__('plugins.generic.editorialReminderDashboard.reviewer.dateDue'),
				__('plugins.generic.editorialReminderDashboard.reviewer.dateCompleted'),
				__('plugins.generic.editorialReminderDashboard.reviewer.status'),
				__('plugins.generic.editorialReminderDashboard.reviewer.ojsOverdue'),
			],
		];

		foreach ($items as $item) {
			$sheet1Rows[] = [
				(string) $item['id'],
				(string) $item['title'],
				(string) $item['stageLabel'],
				(string) $item['editorNames'],
				(string) ($item['startDate'] ?: '—'),
				(string) ($item['dueDate'] ?: '—'),
				(string) $item['timeRemainingText'],
				(string) ($item['statusSymbol'] . ' ' . $item['statusLabel']),
				(string) ($item['delayCauseLabel'] ?: '—'),
				(string) $item['cumulativeWorkingDays'],
			];

			if (!empty($item['reviewers'])) {
				foreach ($item['reviewers'] as $rev) {
					$sheet2Rows[] = [
						(string) $item['id'],
						(string) $item['title'],
						(string) $item['stageLabel'],
						(string) $rev['reviewerName'],
						(string) $rev['dateAssigned'],
						(string) $rev['dateResponseDue'],
						(string) $rev['dateDue'],
						(string) $rev['dateCompleted'],
						(string) $rev['statusLabel'],
						$rev['isOjsOverdue'] ? __('common.yes') : __('common.no'),
					];
				}
			}
		}

		$fmt = strtolower(trim((string) $format));
		if ($fmt === 'csv') {
			$this->_sendCsvDownload('editorial-reminder-' . $safeSlug . '-' . $dateStamp . '.csv', $sheet1Rows);
		} elseif ($fmt === 'pdf') {
			$this->_sendPdfDownload(
				'editorial-reminder-' . $safeSlug . '-' . $dateStamp . '.pdf',
				$metadata,
				$dashboardData['summary'],
				[
					__('plugins.generic.editorialReminderDashboard.table.code'),
					__('plugins.generic.editorialReminderDashboard.table.title'),
					__('plugins.generic.editorialReminderDashboard.table.stage'),
					__('plugins.generic.editorialReminderDashboard.table.editor'),
					__('plugins.generic.editorialReminderDashboard.table.startDate'),
					__('plugins.generic.editorialReminderDashboard.table.dueDate'),
					__('plugins.generic.editorialReminderDashboard.table.timeRemaining'),
					__('plugins.generic.editorialReminderDashboard.table.status'),
					__('plugins.generic.editorialReminderDashboard.table.delayCause'),
				],
				array_map(function ($it) {
					return [
						(string) $it['id'],
						$this->_truncate($it['title'], 48),
						(string) $it['stageLabel'],
						$this->_truncate($it['editorNames'], 22),
						(string) $it['startDateFormatted'],
						(string) $it['dueDateFormatted'],
						(string) $it['timeRemainingText'],
						(string) $it['statusLabel'],
						$this->_truncate($it['delayCauseLabel'] ?: '—', 26),
					];
				}, $items),
				[38, 175, 85, 85, 48, 48, 72, 68, 115]
			);
		} else {
			$sheets = [
				[
					'name' => __('plugins.generic.editorialReminderDashboard.export.articlesSheetTitle'),
					'rows' => $sheet1Rows,
					'headerRowIndex' => 6,
				],
				[
					'name' => __('plugins.generic.editorialReminderDashboard.export.reviewerSheetTitle'),
					'rows' => $sheet2Rows,
					'headerRowIndex' => 4,
				],
			];
			$this->_sendXlsxDownload('editorial-reminder-' . $safeSlug . '-' . $dateStamp . '.xlsx', $sheets);
		}
	}

	/**
	 * Export Site-level Publishing House report in 'xlsx', 'csv', or 'pdf' format.
	 *
	 * @param string $format 'xlsx'|'csv'|'pdf'
	 * @param array $siteData Output of EditorialReminderService::getSiteDashboardData()
	 * @param array $metadata {reportTitle, journalName, exportedAt, activeFiltersText, exportedBy}
	 * @param array|null $slaData Optional output of EditorialReminderService::getSiteSlaReportData()
	 * @return void
	 */
	public function exportSiteReport($format, $siteData, $metadata, $slaData = null) {
		$dateStamp = date('Ymd-His');
		$journalRows = isset($siteData['journalRows']) ? $siteData['journalRows'] : [];
		$allItems = isset($siteData['allItems']) ? $siteData['allItems'] : [];

		$recapSheetRows = $this->_buildMetadataRows($metadata);
		$recapSheetRows[] = [];
		$recapSheetRows[] = [
			__('plugins.generic.editorialReminderDashboard.siteTable.journal'),
			__('plugins.generic.editorialReminderDashboard.siteTable.articles'),
			__('plugins.generic.editorialReminderDashboard.status.normal'),
			__('plugins.generic.editorialReminderDashboard.status.almostDue'),
			__('plugins.generic.editorialReminderDashboard.status.overdue'),
			__('plugins.generic.editorialReminderDashboard.status.noTarget'),
		];

		foreach ($journalRows as $jr) {
			$recapSheetRows[] = [
				(string) $jr['name'],
				(string) $jr['total'],
				(string) $jr['normal'],
				(string) $jr['almostDue'],
				(string) $jr['overdue'],
				(string) $jr['noTarget'],
			];
		}

		$detailSheetRows = $this->_buildMetadataRows($metadata);
		$detailSheetRows[] = [];
		$detailSheetRows[] = [
			__('plugins.generic.editorialReminderDashboard.siteTable.journal'),
			__('plugins.generic.editorialReminderDashboard.table.code'),
			__('plugins.generic.editorialReminderDashboard.table.title'),
			__('plugins.generic.editorialReminderDashboard.table.stage'),
			__('plugins.generic.editorialReminderDashboard.table.editor'),
			__('plugins.generic.editorialReminderDashboard.table.startDate'),
			__('plugins.generic.editorialReminderDashboard.table.dueDate'),
			__('plugins.generic.editorialReminderDashboard.table.timeRemaining'),
			__('plugins.generic.editorialReminderDashboard.table.status'),
			__('plugins.generic.editorialReminderDashboard.table.delayCause'),
		];

		foreach ($allItems as $item) {
			$detailSheetRows[] = [
				(string) $item['journalName'],
				(string) $item['id'],
				(string) $item['title'],
				(string) $item['stageLabel'],
				(string) $item['editorNames'],
				(string) ($item['startDate'] ?: '—'),
				(string) ($item['dueDate'] ?: '—'),
				(string) $item['timeRemainingText'],
				(string) ($item['statusSymbol'] . ' ' . $item['statusLabel']),
				(string) ($item['delayCauseLabel'] ?: '—'),
			];
		}

		$fmt = strtolower(trim((string) $format));
		if ($fmt === 'csv') {
			// All articles detail (CSV) for publishing house dashboard
			$this->_sendCsvDownload('editorial-reminder-all-journals-detail-' . $dateStamp . '.csv', $detailSheetRows);
		} elseif ($fmt === 'pdf') {
			$this->_sendPdfDownload(
				'editorial-reminder-site-recap-' . $dateStamp . '.pdf',
				$metadata,
				$siteData['summary'],
				[
					__('plugins.generic.editorialReminderDashboard.siteTable.journal'),
					__('plugins.generic.editorialReminderDashboard.siteTable.articles'),
					__('plugins.generic.editorialReminderDashboard.status.normal'),
					__('plugins.generic.editorialReminderDashboard.status.almostDue'),
					__('plugins.generic.editorialReminderDashboard.status.overdue'),
					__('plugins.generic.editorialReminderDashboard.status.noTarget'),
				],
				array_map(function ($jr) {
					return [
						$this->_truncate($jr['name'], 52),
						(string) $jr['total'],
						(string) $jr['normal'],
						(string) $jr['almostDue'],
						(string) $jr['overdue'],
						(string) $jr['noTarget'],
					];
				}, $journalRows),
				[260, 90, 95, 95, 95, 95]
			);
		} else {
			$sheets = [
				[
					'name' => __('plugins.generic.editorialReminderDashboard.export.siteRecapSheetTitle'),
					'rows' => $recapSheetRows,
					'headerRowIndex' => 6,
				],
			];

			if (is_array($slaData)) {
				$sheets[] = $this->_buildSlaSummarySheet($slaData);
				$sheets[] = $this->_buildSlaArticlesSheet($slaData);
				$sheets[] = $this->_buildSlaStagesSheet($slaData);
			}

			$sheets[] = [
				'name' => __('plugins.generic.editorialReminderDashboard.export.articlesSheetTitle'),
				'rows' => $detailSheetRows,
				'headerRowIndex' => 6,
			];

			if (is_array($slaData)) {
				$sheets[] = $this->_buildSlaSettingsSheet($slaData);
			}

			$this->_sendXlsxDownload('editorial-reminder-site-recap-' . $dateStamp . '.xlsx', $sheets);
		}
	}

	/**
	 * Build the "SLA Summary" sheet with live formulas referencing 'SLA Stages'.
	 *
	 * @param array $slaData
	 * @return array
	 */
	protected function _buildSlaSummarySheet($slaData) {
		$sheetName = __('plugins.generic.editorialReminderDashboard.export.slaSummarySheetTitle');
		$stagesName = $this->_sheetRef(__('plugins.generic.editorialReminderDashboard.export.slaStagesSheetTitle'));
		$stages = isset($slaData['slaStages']) ? $slaData['slaStages'] : [];
		$lastStageRow = max(3, count($stages) + 2);
		$journalNames = isset($slaData['journalNames']) ? $slaData['journalNames'] : [];
		$kpiMonthSerial = $this->_ymdToExcelSerial($slaData['kpiMonth']);

		$rows = [];
		$rows[] = [$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.summaryBanner'), 1)];
		$rows[] = [];
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.kpiMonth'), 1),
			$this->_dateCell($kpiMonthSerial, 11),
		];
		$rows[] = [];
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.completedIncluded'), 1),
			$this->_cell(__('common.yes'), 6),
		];
		$rows[] = [];
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colKpi'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colNumerator'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colDenominator'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colActual'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colTarget'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colWeight'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colScore'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colBacklog'), 4),
		];

		$yesStr = __('common.yes');
		$incompleteStr = __('plugins.generic.editorialReminderDashboard.sla.incomplete');
		$overdueOngoingStr = __('plugins.generic.editorialReminderDashboard.sla.statusOverdueOngoing');

		// Row 8: 1. Regular SLA
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.kpiRegular'), 3),
			$this->_formulaCell("SUMIFS({$stagesName}!\$O\$3:\$O\${$lastStageRow},{$stagesName}!\$C\$3:\$C\${$lastStageRow},\"<>{$yesStr}\",{$stagesName}!\$M\$3:\$M\${$lastStageRow},\$B\$3)", 7),
			$this->_formulaCell("SUMIFS({$stagesName}!\$N\$3:\$N\${$lastStageRow},{$stagesName}!\$C\$3:\$C\${$lastStageRow},\"<>{$yesStr}\",{$stagesName}!\$M\$3:\$M\${$lastStageRow},\$B\$3)", 7),
			$this->_formulaCell("IF(\$B\$5<>\"{$yesStr}\",\"{$incompleteStr}\",IF(C8=0,\"-\",B8/C8))", 12),
			$this->_numCell(0.9, 13),
			$this->_numCell(0.25, 13),
			$this->_formulaCell("IF(ISNUMBER(D8),MIN(D8/E8,1)*F8*100,\"-\")", 14),
			$this->_formulaCell("COUNTIFS({$stagesName}!\$C\$3:\$C\${$lastStageRow},\"<>{$yesStr}\",{$stagesName}!\$L\$3:\$L\${$lastStageRow},\"{$overdueOngoingStr}\",{$stagesName}!\$H\$3:\$H\${$lastStageRow},\"<\"&\$B\$3)", 7),
		];

		// Row 9: 2. Priority SLA
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.kpiPriority'), 3),
			$this->_formulaCell("SUMIFS({$stagesName}!\$O\$3:\$O\${$lastStageRow},{$stagesName}!\$C\$3:\$C\${$lastStageRow},\"{$yesStr}\",{$stagesName}!\$M\$3:\$M\${$lastStageRow},\$B\$3)", 7),
			$this->_formulaCell("SUMIFS({$stagesName}!\$N\$3:\$N\${$lastStageRow},{$stagesName}!\$C\$3:\$C\${$lastStageRow},\"{$yesStr}\",{$stagesName}!\$M\$3:\$M\${$lastStageRow},\$B\$3)", 7),
			$this->_formulaCell("IF(\$B\$5<>\"{$yesStr}\",\"{$incompleteStr}\",IF(C9=0,\"-\",B9/C9))", 12),
			$this->_numCell(0.95, 13),
			$this->_numCell(0.20, 13),
			$this->_formulaCell("IF(ISNUMBER(D9),MIN(D9/E9,1)*F9*100,\"-\")", 14),
			$this->_formulaCell("COUNTIFS({$stagesName}!\$C\$3:\$C\${$lastStageRow},\"{$yesStr}\",{$stagesName}!\$L\$3:\$L\${$lastStageRow},\"{$overdueOngoingStr}\",{$stagesName}!\$H\$3:\$H\${$lastStageRow},\"<\"&\$B\$3)", 7),
		];

		$rows[] = [];
		$rows[] = [$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.summaryNote1'), 0)];
		$rows[] = [$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.summaryNote2'), 0)];
		$rows[] = [];

		// Row 14: Per-journal breakdown header
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colJournal'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colRegOnTime'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colRegTotal'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colRegPct'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colPriOnTime'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colPriTotal'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colPriPct'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colBacklogShort'), 4),
		];

		$rNum = 15;
		foreach ($journalNames as $jName) {
			$rows[] = [
				$this->_cell($jName, 3),
				$this->_formulaCell("SUMIFS({$stagesName}!\$O\$3:\$O\${$lastStageRow},{$stagesName}!\$B\$3:\$B\${$lastStageRow},\$A{$rNum},{$stagesName}!\$C\$3:\$C\${$lastStageRow},\"<>{$yesStr}\",{$stagesName}!\$M\$3:\$M\${$lastStageRow},\$B\$3)", 7),
				$this->_formulaCell("SUMIFS({$stagesName}!\$N\$3:\$N\${$lastStageRow},{$stagesName}!\$B\$3:\$B\${$lastStageRow},\$A{$rNum},{$stagesName}!\$C\$3:\$C\${$lastStageRow},\"<>{$yesStr}\",{$stagesName}!\$M\$3:\$M\${$lastStageRow},\$B\$3)", 7),
				$this->_formulaCell("IF(OR(\$B\$5<>\"{$yesStr}\",C{$rNum}=0),\"-\",B{$rNum}/C{$rNum})", 15),
				$this->_formulaCell("SUMIFS({$stagesName}!\$O\$3:\$O\${$lastStageRow},{$stagesName}!\$B\$3:\$B\${$lastStageRow},\$A{$rNum},{$stagesName}!\$C\$3:\$C\${$lastStageRow},\"{$yesStr}\",{$stagesName}!\$M\$3:\$M\${$lastStageRow},\$B\$3)", 7),
				$this->_formulaCell("SUMIFS({$stagesName}!\$N\$3:\$N\${$lastStageRow},{$stagesName}!\$B\$3:\$B\${$lastStageRow},\$A{$rNum},{$stagesName}!\$C\$3:\$C\${$lastStageRow},\"{$yesStr}\",{$stagesName}!\$M\$3:\$M\${$lastStageRow},\$B\$3)", 7),
				$this->_formulaCell("IF(OR(\$B\$5<>\"{$yesStr}\",F{$rNum}=0),\"-\",E{$rNum}/F{$rNum})", 15),
				$this->_formulaCell("COUNTIFS({$stagesName}!\$B\$3:\$B\${$lastStageRow},\$A{$rNum},{$stagesName}!\$L\$3:\$L\${$lastStageRow},\"{$overdueOngoingStr}\",{$stagesName}!\$H\$3:\$H\${$lastStageRow},\"<\"&\$B\$3)", 7),
			];
			$rNum++;
		}

		return [
			'name' => $sheetName,
			'customRows' => $rows,
			'colWidths' => [46, 18, 22, 16, 14, 16, 14, 22],
		];
	}

	/**
	 * Build the "SLA Articles" sheet with Initial, Round 1, Round 2, Round 3,
	 * Copyediting & Publication, Delay Cause, and NO Editor column.
	 *
	 * @param array $slaData
	 * @return array
	 */
	protected function _buildSlaArticlesSheet($slaData) {
		$sheetName = __('plugins.generic.editorialReminderDashboard.export.slaArticlesSheetTitle');
		$settingsRef = $this->_sheetRef(__('plugins.generic.editorialReminderDashboard.export.slaSettingsSheetTitle'));
		$articles = isset($slaData['slaArticles']) ? $slaData['slaArticles'] : [];
		$holidayCount = max(1, count(isset($slaData['holidays']) ? $slaData['holidays'] : []));
		$holidayRange = "{$settingsRef}!\$A\$8:\$A\$" . (7 + max(30, $holidayCount));
		$yesStr = __('common.yes');
		$monthLabel = !empty($slaData['submissionMonth']) ? $slaData['submissionMonth'] : __('plugins.generic.editorialReminderDashboard.sla.allMonths');

		$rows = [];
		// Row 1: Title banner
		$rows[] = [$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.articlesBanner', ['date' => $slaData['dataAsOf'], 'month' => $monthLabel]), 1)];

		// Row 2: Grouped headers
		// A-H (8 cols): Article | I-P (8 cols): SLA Summary | Q-R (2 cols): Initial | S-X (6 cols): Round 1 | Y-AD (6 cols): Round 2 | AE-AJ (6 cols): Round 3 | AK-AO (5 cols): Copyediting & Publication
		$groupRow = array_fill(0, 41, $this->_cell('', 5));
		$groupRow[0] = $this->_cell(__('plugins.generic.editorialReminderDashboard.sla.groupArticle'), 5);
		$groupRow[8] = $this->_cell(__('plugins.generic.editorialReminderDashboard.sla.groupSlaSummary'), 5);
		$groupRow[16] = $this->_cell(__('plugins.generic.editorialReminderDashboard.sla.groupInitial'), 5);
		$groupRow[18] = $this->_cell(__('plugins.generic.editorialReminderDashboard.sla.groupRound1'), 5);
		$groupRow[24] = $this->_cell(__('plugins.generic.editorialReminderDashboard.sla.groupRound2'), 5);
		$groupRow[30] = $this->_cell(__('plugins.generic.editorialReminderDashboard.sla.groupRound3'), 5);
		$groupRow[36] = $this->_cell(__('plugins.generic.editorialReminderDashboard.sla.groupCopyediting'), 5);
		$rows[] = $groupRow;

		// Row 3: Column headers (41 columns A..AO, NO Editor column!)
		$headers = [
			__('plugins.generic.editorialReminderDashboard.sla.colCode'),             // A (0)
			__('plugins.generic.editorialReminderDashboard.sla.colJournal'),          // B (1)
			__('plugins.generic.editorialReminderDashboard.sla.colTitle'),            // C (2)
			__('plugins.generic.editorialReminderDashboard.sla.colApc'),              // D (3)
			__('plugins.generic.editorialReminderDashboard.sla.colPriority'),         // E (4)
			__('plugins.generic.editorialReminderDashboard.sla.colCurrentStage'),     // F (5)
			__('plugins.generic.editorialReminderDashboard.sla.colWaitingOn'),        // G (6)
			__('plugins.generic.editorialReminderDashboard.table.delayCause'),        // H (7)
			__('plugins.generic.editorialReminderDashboard.sla.colInitial'),          // I (8)
			__('plugins.generic.editorialReminderDashboard.sla.colR1'),               // J (9)
			__('plugins.generic.editorialReminderDashboard.sla.colR2'),               // K (10)
			__('plugins.generic.editorialReminderDashboard.sla.colR3'),               // L (11)
			__('plugins.generic.editorialReminderDashboard.sla.colStagesEvaluated'),  // M (12)
			__('plugins.generic.editorialReminderDashboard.sla.colWithinSla'),        // N (13)
			__('plugins.generic.editorialReminderDashboard.sla.colOverdueSla'),       // O (14)
			__('plugins.generic.editorialReminderDashboard.sla.colPublished'),        // P (15)
			__('plugins.generic.editorialReminderDashboard.sla.colSubmitted'),        // Q (16)
			__('plugins.generic.editorialReminderDashboard.sla.colInitialAction'),    // R (17)
			__('plugins.generic.editorialReminderDashboard.sla.colR1Start'),          // S (18)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewerInvited'),  // T (19)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewerAccepted'), // U (20)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewCompleted'),  // V (21)
			__('plugins.generic.editorialReminderDashboard.sla.colRoundAction'),      // W (22)
			__('plugins.generic.editorialReminderDashboard.sla.colAuthorRevision'),   // X (23)
			__('plugins.generic.editorialReminderDashboard.sla.colR2Start'),          // Y (24)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewerInvited'),  // Z (25)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewerAccepted'), // AA (26)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewCompleted'),  // AB (27)
			__('plugins.generic.editorialReminderDashboard.sla.colRoundAction'),      // AC (28)
			__('plugins.generic.editorialReminderDashboard.sla.colAuthorRevision'),   // AD (29)
			__('plugins.generic.editorialReminderDashboard.sla.colR3Start'),          // AE (30)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewerInvited'),  // AF (31)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewerAccepted'), // AG (32)
			__('plugins.generic.editorialReminderDashboard.sla.colReviewCompleted'),  // AH (33)
			__('plugins.generic.editorialReminderDashboard.sla.colRoundAction'),      // AI (34)
			__('plugins.generic.editorialReminderDashboard.sla.colAuthorRevision'),   // AJ (35)
			__('plugins.generic.editorialReminderDashboard.sla.colCeStart'),          // AK (36)
			__('plugins.generic.editorialReminderDashboard.sla.colCeSentAuthor'),     // AL (37)
			__('plugins.generic.editorialReminderDashboard.sla.colCeAuthorReply'),    // AM (38)
			__('plugins.generic.editorialReminderDashboard.sla.colCeEnd'),            // AN (39)
			__('plugins.generic.editorialReminderDashboard.sla.colDatePublished'),    // AO (40)
		];
		$rows[] = array_map(function ($h) {
			return $this->_cell($h, 4);
		}, $headers);

		$r = 4;
		foreach ($articles as $art) {
			$r1 = $art['rounds'][1];
			$r2 = $art['rounds'][2];
			$r3 = $art['rounds'][3];

			$fInit = "IF(Q{$r}=\"\",\"-\",MAX(0,NETWORKDAYS(Q{$r},IF(R{$r}=\"\",{$settingsRef}!\$B\$5,R{$r}),{$holidayRange})-1)&\"/\"&IF(IF(E{$r}=\"{$yesStr}\",{$settingsRef}!B\$3,{$settingsRef}!B\$2)=\"\",\"?\",IF(E{$r}=\"{$yesStr}\",{$settingsRef}!B\$3,{$settingsRef}!B\$2)))";
			$fR1 = "IF(S{$r}=\"\",\"-\",MAX(0,NETWORKDAYS(S{$r},IF(W{$r}=\"\",{$settingsRef}!\$B\$5,W{$r}),{$holidayRange})-1)&\"/\"&IF(IF(E{$r}=\"{$yesStr}\",{$settingsRef}!C\$3,{$settingsRef}!C\$2)=\"\",\"?\",IF(E{$r}=\"{$yesStr}\",{$settingsRef}!C\$3,{$settingsRef}!C\$2)))";
			$fR2 = "IF(Y{$r}=\"\",\"-\",MAX(0,NETWORKDAYS(Y{$r},IF(AC{$r}=\"\",{$settingsRef}!\$B\$5,AC{$r}),{$holidayRange})-1)&\"/\"&IF(IF(E{$r}=\"{$yesStr}\",{$settingsRef}!D\$3,{$settingsRef}!D\$2)=\"\",\"?\",IF(E{$r}=\"{$yesStr}\",{$settingsRef}!D\$3,{$settingsRef}!D\$2)))";
			$fR3 = "IF(AE{$r}=\"\",\"-\",MAX(0,NETWORKDAYS(AE{$r},IF(AI{$r}=\"\",{$settingsRef}!\$B\$5,AI{$r}),{$holidayRange})-1)&\"/\"&IF(IF(E{$r}=\"{$yesStr}\",{$settingsRef}!E\$3,{$settingsRef}!E\$2)=\"\",\"?\",IF(E{$r}=\"{$yesStr}\",{$settingsRef}!E\$3,{$settingsRef}!E\$2)))";

			$fWithin = "IF(R{$r}=\"\",0,IFERROR(--(VALUE(LEFT(I{$r},FIND(\"/\",I{$r})-1))<=VALUE(MID(I{$r},FIND(\"/\",I{$r})+1,9))),0))"
				. "+IF(W{$r}=\"\",0,IFERROR(--(VALUE(LEFT(J{$r},FIND(\"/\",J{$r})-1))<=VALUE(MID(J{$r},FIND(\"/\",J{$r})+1,9))),0))"
				. "+IF(AC{$r}=\"\",0,IFERROR(--(VALUE(LEFT(K{$r},FIND(\"/\",K{$r})-1))<=VALUE(MID(K{$r},FIND(\"/\",K{$r})+1,9))),0))"
				. "+IF(AI{$r}=\"\",0,IFERROR(--(VALUE(LEFT(L{$r},FIND(\"/\",L{$r})-1))<=VALUE(MID(L{$r},FIND(\"/\",L{$r})+1,9))),0))";

			$fOver = "IF(AND(R{$r}=\"\",G{$r}=\"Author\"),0,IFERROR(--(VALUE(LEFT(I{$r},FIND(\"/\",I{$r})-1))>VALUE(MID(I{$r},FIND(\"/\",I{$r})+1,9))),0))"
				. "+IF(AND(W{$r}=\"\",G{$r}=\"Author\"),0,IFERROR(--(VALUE(LEFT(J{$r},FIND(\"/\",J{$r})-1))>VALUE(MID(J{$r},FIND(\"/\",J{$r})+1,9))),0))"
				. "+IF(AND(AC{$r}=\"\",G{$r}=\"Author\"),0,IFERROR(--(VALUE(LEFT(K{$r},FIND(\"/\",K{$r})-1))>VALUE(MID(K{$r},FIND(\"/\",K{$r})+1,9))),0))"
				. "+IF(AND(AI{$r}=\"\",G{$r}=\"Author\"),0,IFERROR(--(VALUE(LEFT(L{$r},FIND(\"/\",L{$r})-1))>VALUE(MID(L{$r},FIND(\"/\",L{$r})+1,9))),0))";

			$rows[] = [
				$this->_numOrStrCell((string) $art['code'], 3),
				$this->_cell($art['journal'], 3),
				$this->_cell($art['title'], 3),
				$this->_numOrStrCell((string) $art['apc'], 3),
				$this->_cell($art['priorityLabel'], 6),
				$this->_cell($art['currentStage'], 3),
				$this->_cell($art['waitingOn'], 3),
				$this->_cell($art['delayCause'], 3),
				$this->_formulaCell($fInit, 7),
				$this->_formulaCell($fR1, 7),
				$this->_formulaCell($fR2, 7),
				$this->_formulaCell($fR3, 7),
				$this->_formulaCell("N{$r}+O{$r}", 7),
				$this->_formulaCell($fWithin, 7),
				$this->_formulaCell($fOver, 7),
				$this->_cell($art['publishedLabel'], 3),
				$this->_dateOrEmptyCell($art['initialStart'], 9),
				$this->_dateOrEmptyCell($art['initialEnd'], 9),
				$this->_dateOrEmptyCell($r1['start'], 9),
				$this->_dateOrEmptyCell($r1['invited'], 9),
				$this->_dateOrEmptyCell($r1['accepted'], 9),
				$this->_dateOrEmptyCell($r1['reviewCompleted'], 9),
				$this->_dateOrEmptyCell($r1['decision'], 9),
				$this->_dateOrEmptyCell($r1['authorRevision'], 9),
				$this->_dateOrEmptyCell($r2['start'], 9),
				$this->_dateOrEmptyCell($r2['invited'], 9),
				$this->_dateOrEmptyCell($r2['accepted'], 9),
				$this->_dateOrEmptyCell($r2['reviewCompleted'], 9),
				$this->_dateOrEmptyCell($r2['decision'], 9),
				$this->_dateOrEmptyCell($r2['authorRevision'], 9),
				$this->_dateOrEmptyCell($r3['start'], 9),
				$this->_dateOrEmptyCell($r3['invited'], 9),
				$this->_dateOrEmptyCell($r3['accepted'], 9),
				$this->_dateOrEmptyCell($r3['reviewCompleted'], 9),
				$this->_dateOrEmptyCell($r3['decision'], 9),
				$this->_dateOrEmptyCell($r3['authorRevision'], 9),
				$this->_dateOrEmptyCell($art['ceStart'], 9),
				$this->_dateOrEmptyCell($art['ceSentToAuthor'], 9),
				$this->_dateOrEmptyCell($art['ceAuthorReply'], 9),
				$this->_dateOrEmptyCell($art['ceEnd'], 9),
				$this->_dateOrEmptyCell($art['datePublished'], 9),
			];
			$r++;
		}

		$lastDataRow = max(3, $r - 1);
		return [
			'name' => $sheetName,
			'customRows' => $rows,
			'merges' => ['A2:H2', 'I2:P2', 'Q2:R2', 'S2:X2', 'Y2:AD2', 'AE2:AJ2', 'AK2:AO2'],
			'frozenRows' => 3,
			'frozenCols' => 3,
			'autoFilter' => "A3:AO{$lastDataRow}",
			'colWidths' => [
				10, 34, 42, 12, 11, 18, 12, 28,
				10, 10, 10, 10, 13, 11, 11, 10,
				12, 14,
				12, 13, 13, 14, 14, 13,
				12, 13, 13, 14, 14, 13,
				12, 13, 13, 14, 14, 13,
				13, 13, 13, 13, 13,
			],
		];
	}

	/**
	 * Build the "SLA Stages" sheet (one row per stage: Initial, Round 1, Round 2, Round 3)
	 * with live Excel formulas feeding 'SLA Summary'.
	 *
	 * @param array $slaData
	 * @return array
	 */
	protected function _buildSlaStagesSheet($slaData) {
		$sheetName = __('plugins.generic.editorialReminderDashboard.export.slaStagesSheetTitle');
		$articlesRef = $this->_sheetRef(__('plugins.generic.editorialReminderDashboard.export.slaArticlesSheetTitle'));
		$settingsRef = $this->_sheetRef(__('plugins.generic.editorialReminderDashboard.export.slaSettingsSheetTitle'));
		$stages = isset($slaData['slaStages']) ? $slaData['slaStages'] : [];
		$holidayCount = max(1, count(isset($slaData['holidays']) ? $slaData['holidays'] : []));
		$holidayRange = "{$settingsRef}!\$A\$8:\$A\$" . (7 + max(30, $holidayCount));

		$yesStr = __('common.yes');
		$stNoTarget = __('plugins.generic.editorialReminderDashboard.sla.statusNoTarget');
		$stOnTime = __('plugins.generic.editorialReminderDashboard.sla.statusOnTime');
		$stLate = __('plugins.generic.editorialReminderDashboard.sla.statusCompletedLate');
		$stExcluded = __('plugins.generic.editorialReminderDashboard.sla.statusExcluded');
		$stOverdueOngoing = __('plugins.generic.editorialReminderDashboard.sla.statusOverdueOngoing');
		$stInProgress = __('plugins.generic.editorialReminderDashboard.sla.statusInProgress');

		$rows = [];
		$rows[] = [$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.stagesBanner', ['date' => $slaData['dataAsOf']]), 1)];
		$rows[] = array_map(function ($h) {
			return $this->_cell($h, 4);
		}, [
			__('plugins.generic.editorialReminderDashboard.sla.colCode'),
			__('plugins.generic.editorialReminderDashboard.sla.colJournal'),
			__('plugins.generic.editorialReminderDashboard.sla.colPriorityShort'),
			__('plugins.generic.editorialReminderDashboard.sla.colStage'),
			__('plugins.generic.editorialReminderDashboard.sla.colRound'),
			__('plugins.generic.editorialReminderDashboard.sla.colStartDate'),
			__('plugins.generic.editorialReminderDashboard.sla.colRecapDue'),
			__('plugins.generic.editorialReminderDashboard.sla.colKpiDue'),
			__('plugins.generic.editorialReminderDashboard.sla.colCompletedDate'),
			__('plugins.generic.editorialReminderDashboard.sla.colWaitingOn'),
			__('plugins.generic.editorialReminderDashboard.table.delayCause'),
			__('plugins.generic.editorialReminderDashboard.sla.colSlaStatus'),
			__('plugins.generic.editorialReminderDashboard.sla.kpiMonth'),
			__('plugins.generic.editorialReminderDashboard.sla.colInDenominator'),
			__('plugins.generic.editorialReminderDashboard.sla.colInNumerator'),
		]);

		$r = 3;
		foreach ($stages as $st) {
			$artRow = (int) $st['articleRowIndex'];
			$fPriority = "IF({$articlesRef}!E{$artRow}=\"\",\"\",{$articlesRef}!E{$artRow})";
			$fTargetPri = "IF(D{$r}=\"Initial\",{$settingsRef}!\$B\$3,IF(E{$r}=1,{$settingsRef}!\$C\$3,IF(E{$r}=2,{$settingsRef}!\$D\$3,{$settingsRef}!\$E\$3)))";
			$fTargetReg = "IF(D{$r}=\"Initial\",{$settingsRef}!\$B\$2,IF(E{$r}=1,{$settingsRef}!\$C\$2,IF(E{$r}=2,{$settingsRef}!\$D\$2,{$settingsRef}!\$E\$2)))";
			$fKpiDue = "IF(C{$r}=\"{$yesStr}\",IF(F{$r}=\"\",\"\",WORKDAY(F{$r},{$fTargetPri},{$holidayRange})),IF(G{$r}<>\"\",G{$r},IF(OR(F{$r}=\"\",{$fTargetReg}=\"\"),\"\",WORKDAY(F{$r},{$fTargetReg},{$holidayRange}))))";
			$fStatus = "IF(H{$r}=\"\",\"{$stNoTarget}\",IF(I{$r}<>\"\",IF(I{$r}<=H{$r},\"{$stOnTime}\",\"{$stLate}\"),IF(J{$r}=\"Author\",\"{$stExcluded}\",IF({$settingsRef}!\$B\$5>H{$r},\"{$stOverdueOngoing}\",\"{$stInProgress}\"))))";
			$fMonth = "IF(OR(L{$r}=\"{$stOnTime}\",L{$r}=\"{$stLate}\",L{$r}=\"{$stOverdueOngoing}\"),DATE(YEAR(MIN(H{$r},I{$r})),MONTH(MIN(H{$r},I{$r})),1),\"\")";
			$fDenom = "IF(M{$r}=\"\",0,1)";
			$fNumer = "IF(L{$r}=\"{$stOnTime}\",1,0)";

			$rows[] = [
				$this->_numOrStrCell((string) $st['code'], 3),
				$this->_cell($st['journal'], 3),
				$this->_formulaCell($fPriority, 7),
				$this->_cell($st['stage'], 3),
				$this->_numCell((int) $st['round'], 3),
				$this->_dateOrEmptyCell($st['startDate'], 10),
				$this->_dateOrEmptyCell($st['dueDate'], 10),
				$this->_formulaCell($fKpiDue, 16),
				$this->_dateOrEmptyCell($st['completedDate'], 10),
				$this->_cell($st['waitingOn'], 3),
				$this->_cell($st['delayCause'], 3),
				$this->_formulaCell($fStatus, 7),
				$this->_formulaCell($fMonth, 17),
				$this->_formulaCell($fDenom, 7),
				$this->_formulaCell($fNumer, 7),
			];
			$r++;
		}

		$lastDataRow = max(2, $r - 1);
		return [
			'name' => $sheetName,
			'customRows' => $rows,
			'frozenRows' => 2,
			'frozenCols' => 2,
			'autoFilter' => "A2:O{$lastDataRow}",
			'colWidths' => [10, 38, 11, 11, 8, 13, 13, 13, 14, 11, 28, 18, 13, 14, 14],
		];
	}

	/**
	 * Build the "Settings" sheet containing Regular/Priority SLA limits and merged Holidays.
	 *
	 * @param array $slaData
	 * @return array
	 */
	protected function _buildSlaSettingsSheet($slaData) {
		$sheetName = __('plugins.generic.editorialReminderDashboard.export.slaSettingsSheetTitle');
		$reg = $slaData['regularDefaults'];
		$pri = $slaData['priorityDefaults'];
		$holidays = isset($slaData['holidays']) ? $slaData['holidays'] : [];

		$rows = [];
		// Row 1: Header
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.settingsType'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colInitial'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colR1'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colR2'), 4),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.colR3'), 4),
			$this->_cell('', 0),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.settingsNotes'), 4),
		];
		// Row 2: Regular
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.typeRegular'), 3),
			$this->_numCell((int) $reg['initialLimit'], 8),
			$this->_numCell((int) $reg['round1Limit'], 8),
			$this->_numCell((int) $reg['round2Limit'], 8),
			$this->_numCell((int) $reg['round3Limit'], 8),
			$this->_cell('', 0),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.settingsNoteRegular'), 0),
		];
		// Row 3: Priority
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.typePriority'), 3),
			$this->_numCell((int) $pri['initialLimit'], 8),
			$this->_numCell((int) $pri['round1Limit'], 8),
			$this->_numCell((int) $pri['round2Limit'], 8),
			$this->_numCell((int) $pri['round3Limit'], 8),
			$this->_cell('', 0),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.settingsNotePriority'), 0),
		];
		// Row 4: Blank / Note
		$rows[] = [
			$this->_cell('', 0),
			$this->_cell('', 0),
			$this->_cell('', 0),
			$this->_cell('', 0),
			$this->_cell('', 0),
			$this->_cell('', 0),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.settingsNoteStage'), 0),
		];
		// Row 5: Data As Of
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.dataAsOf'), 1),
			$this->_dateOrEmptyCell($slaData['dataAsOf'], 10),
			$this->_cell('', 0),
			$this->_cell('', 0),
			$this->_cell('', 0),
			$this->_cell('', 0),
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.settingsNoteConnection') . ': ' . (!empty($slaData['hasPriorityDashboard']) ? __('common.yes') : __('common.no')), 0),
		];
		// Row 6: Blank
		$rows[] = [];
		// Row 7: Holidays heading
		$rows[] = [
			$this->_cell(__('plugins.generic.editorialReminderDashboard.sla.holidaysHeading'), 1),
			$this->_cell(__('common.description'), 1),
		];
		// Row 8+: Holidays
		foreach ($holidays as $hDate => $hDesc) {
			$rows[] = [
				$this->_dateOrEmptyCell($hDate, 10),
				$this->_cell((string) $hDesc, 3),
			];
		}

		return [
			'name' => $sheetName,
			'customRows' => $rows,
			'colWidths' => [20, 14, 12, 12, 12, 4, 62],
		];
	}

	/**
	 * Build standard report metadata header rows.
	 *
	 * @param array $metadata
	 * @return array
	 */
	protected function _buildMetadataRows($metadata) {
		return [
			[__('plugins.generic.editorialReminderDashboard.export.reportTitle'), (string) $metadata['reportTitle']],
			[__('plugins.generic.editorialReminderDashboard.export.journal'), (string) $metadata['journalName']],
			[__('plugins.generic.editorialReminderDashboard.export.exportedAt'), (string) $metadata['exportedAt']],
			[__('plugins.generic.editorialReminderDashboard.export.activeFilters'), (string) $metadata['activeFiltersText']],
			[__('plugins.generic.editorialReminderDashboard.export.exportedBy'), (string) $metadata['exportedBy']],
		];
	}

	/**
	 * Output UTF-8 CSV with BOM for seamless opening in Excel and LibreOffice.
	 *
	 * @param string $filename
	 * @param array $rows
	 * @return void
	 */
	protected function _sendCsvDownload($filename, $rows) {
		if (!headers_sent()) {
			header('Content-Type: text/csv; charset=UTF-8');
			header('Content-Disposition: attachment; filename="' . addslashes($filename) . '"');
			header('Cache-Control: private, max-age=0, must-revalidate');
			header('Pragma: public');
		}

		$out = fopen('php://output', 'w');
		// Write UTF-8 BOM
		fwrite($out, "\xEF\xBB\xBF");
		foreach ($rows as $row) {
			fputcsv($out, $row);
		}
		fclose($out);
		exit;
	}

	/**
	 * Generate a standards-compliant multi-sheet OpenXML (.xlsx) file via ZipArchive.
	 *
	 * @param string $filename
	 * @param array $sheets Array of ['name' => string, 'rows' => array, 'headerRowIndex' => int]
	 * @return void
	 */
	protected function _sendXlsxDownload($filename, $sheets) {
		if (!class_exists('ZipArchive')) {
			// Fallback to CSV if ZipArchive is unavailable
			$firstRows = !empty($sheets[0]['rows']) ? $sheets[0]['rows'] : [];
			$this->_sendCsvDownload(preg_replace('/\.xlsx$/i', '.csv', $filename), $firstRows);
			return;
		}

		$tmpFile = tempnam(sys_get_temp_dir(), 'er_xlsx_');
		$zip = new ZipArchive();
		if ($zip->open($tmpFile, ZipArchive::OVERWRITE) !== true) {
			$firstRows = !empty($sheets[0]['rows']) ? $sheets[0]['rows'] : [];
			$this->_sendCsvDownload(preg_replace('/\.xlsx$/i', '.csv', $filename), $firstRows);
			return;
		}

		// 1. [Content_Types].xml
		$contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
			. '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
			. '<Default Extension="xml" ContentType="application/xml"/>'
			. '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
			. '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';

		foreach ($sheets as $idx => $sh) {
			$sheetNum = $idx + 1;
			$contentTypes .= '<Override PartName="/xl/worksheets/sheet' . $sheetNum . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
		}
		$contentTypes .= '</Types>';
		$zip->addFromString('[Content_Types].xml', $contentTypes);

		// 2. _rels/.rels
		$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
			. '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
			. '</Relationships>';
		$zip->addFromString('_rels/.rels', $rels);

		// 3. xl/workbook.xml & xl/_rels/workbook.xml.rels
		$workbookXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
			. '<sheets>';
		$wbRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

		foreach ($sheets as $idx => $sh) {
			$sheetNum = $idx + 1;
			$safeSheetName = mb_substr(preg_replace('/[\[\]\*\/\\\\\?\:]+/', ' ', $sh['name']), 0, 31);
			if ($safeSheetName === '') {
				$safeSheetName = 'Sheet' . $sheetNum;
			}
			$workbookXml .= '<sheet name="' . $this->_xmlEscape($safeSheetName) . '" sheetId="' . $sheetNum . '" r:id="rId' . $sheetNum . '"/>';
			$wbRelsXml .= '<Relationship Id="rId' . $sheetNum . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $sheetNum . '.xml"/>';
		}
		$styleRelId = count($sheets) + 1;
		$workbookXml .= '</sheets></workbook>';
		$wbRelsXml .= '<Relationship Id="rId' . $styleRelId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
			. '</Relationships>';

		$zip->addFromString('xl/workbook.xml', $workbookXml);
		$zip->addFromString('xl/_rels/workbook.xml.rels', $wbRelsXml);

		// 4. xl/styles.xml
		// Style 0: normal
		// Style 1: bold label
		// Style 2: dark teal table header (#0F3443)
		// Style 3: bordered normal data cell
		// Style 4: dark navy SLA header (#1F3864)
		// Style 5: medium blue group header (#2F5496)
		// Style 6: yellow editable input cell (#FFF2CC)
		// Style 7: gray calculated formula cell (#EDEDED)
		// Style 8: yellow editable number cell (#FFF2CC)
		// Style 9: bordered short date (DD-MM-YY)
		// Style 10: bordered full date (DD-MM-YYYY)
		// Style 11: yellow KPI month (MMM YYYY)
		// Style 12: gray % (0.0%)
		// Style 13: bordered % (0%)
		// Style 14: gray decimal (0.0)
		// Style 15: gray % (0%)
		// Style 16: gray full date (DD-MM-YYYY)
		// Style 17: gray KPI month (MMM YYYY)
		$stylesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<numFmts count="5">'
			. '<numFmt numFmtId="164" formatCode="dd-mm-yy"/>'
			. '<numFmt numFmtId="165" formatCode="dd-mm-yyyy"/>'
			. '<numFmt numFmtId="166" formatCode="mmm yyyy"/>'
			. '<numFmt numFmtId="167" formatCode="0.0%"/>'
			. '<numFmt numFmtId="168" formatCode="0.0"/>'
			. '</numFmts>'
			. '<fonts count="3">'
			. '<font><sz val="10"/><name val="Calibri"/></font>'
			. '<font><b/><sz val="10"/><name val="Calibri"/></font>'
			. '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
			. '</fonts>'
			. '<fills count="7">'
			. '<fill><patternFill patternType="none"/></fill>'
			. '<fill><patternFill patternType="gray125"/></fill>'
			. '<fill><patternFill patternType="solid"><fgColor rgb="FF0F3443"/><bgColor indexed="64"/></patternFill></fill>'
			. '<fill><patternFill patternType="solid"><fgColor rgb="FF1F3864"/><bgColor indexed="64"/></patternFill></fill>'
			. '<fill><patternFill patternType="solid"><fgColor rgb="FF2F5496"/><bgColor indexed="64"/></patternFill></fill>'
			. '<fill><patternFill patternType="solid"><fgColor rgb="FFFFF2CC"/><bgColor indexed="64"/></patternFill></fill>'
			. '<fill><patternFill patternType="solid"><fgColor rgb="FFEDEDED"/><bgColor indexed="64"/></patternFill></fill>'
			. '</fills>'
			. '<borders count="2">'
			. '<border><left/><right/><top/><bottom/><diagonal/></border>'
			. '<border>'
			. '<left style="thin"><color rgb="FFD1D5DB"/></left>'
			. '<right style="thin"><color rgb="FFD1D5DB"/></right>'
			. '<top style="thin"><color rgb="FFD1D5DB"/></top>'
			. '<bottom style="thin"><color rgb="FFD1D5DB"/></bottom>'
			. '<diagonal/>'
			. '</border>'
			. '</borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="18">'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
			. '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
			. '<xf numFmtId="0" fontId="2" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"/>'
			. '<xf numFmtId="0" fontId="2" fillId="3" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="0" fontId="2" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
			. '<xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="0" fontId="0" fillId="6" borderId="1" xfId="0" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="0" fontId="0" fillId="5" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center"/></xf>'
			. '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
			. '<xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
			. '<xf numFmtId="166" fontId="1" fillId="5" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="167" fontId="0" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="9" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1"/>'
			. '<xf numFmtId="168" fontId="0" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="9" fontId="0" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="165" fontId="0" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"/>'
			. '<xf numFmtId="166" fontId="0" fillId="6" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1"/>'
			. '</cellXfs>'
			. '</styleSheet>';
		$zip->addFromString('xl/styles.xml', $stylesXml);

		// 5. Worksheets
		foreach ($sheets as $idx => $sh) {
			$sheetNum = $idx + 1;
			if (isset($sh['customRows'])) {
				$wsXml = $this->_buildCustomWorksheetXml($sh);
			} else {
				$headerIdx = isset($sh['headerRowIndex']) ? (int) $sh['headerRowIndex'] : 6;
				$wsXml = $this->_buildWorksheetXml($sh['rows'], $headerIdx);
			}
			$zip->addFromString('xl/worksheets/sheet' . $sheetNum . '.xml', $wsXml);
		}

		$zip->close();

		if (!headers_sent()) {
			header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
			header('Content-Disposition: attachment; filename="' . addslashes($filename) . '"');
			header('Content-Length: ' . filesize($tmpFile));
			header('Cache-Control: private, max-age=0, must-revalidate');
			header('Pragma: public');
		}

		readfile($tmpFile);
		@unlink($tmpFile);
		exit;
	}

	/**
	 * Build OpenXML worksheet content from structured cell definitions (supports formulas, dates, merges, freeze panes, autoFilter).
	 *
	 * @param array $sheetSpec
	 * @return string
	 */
	protected function _buildCustomWorksheetXml($sheetSpec) {
		$rows = isset($sheetSpec['customRows']) ? $sheetSpec['customRows'] : [];
		$colWidths = isset($sheetSpec['colWidths']) ? $sheetSpec['colWidths'] : [];
		$merges = isset($sheetSpec['merges']) ? $sheetSpec['merges'] : [];
		$frozenRows = isset($sheetSpec['frozenRows']) ? (int) $sheetSpec['frozenRows'] : 0;
		$frozenCols = isset($sheetSpec['frozenCols']) ? (int) $sheetSpec['frozenCols'] : 0;
		$autoFilter = isset($sheetSpec['autoFilter']) ? (string) $sheetSpec['autoFilter'] : '';

		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">';

		if ($frozenRows > 0 || $frozenCols > 0) {
			$topLeftCell = $this->_colIndexToLetter($frozenCols) . ($frozenRows + 1);
			$xml .= '<sheetViews><sheetView workbookViewId="0">'
				. '<pane'
				. ($frozenCols > 0 ? ' xSplit="' . $frozenCols . '"' : '')
				. ($frozenRows > 0 ? ' ySplit="' . $frozenRows . '"' : '')
				. ' topLeftCell="' . $topLeftCell . '" activePane="bottomRight" state="frozen"/>'
				. '</sheetView></sheetViews>';
		}

		if (!empty($colWidths)) {
			$xml .= '<cols>';
			foreach ($colWidths as $cIdx => $w) {
				$colNum = $cIdx + 1;
				$xml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . (float) $w . '" customWidth="1"/>';
			}
			$xml .= '</cols>';
		}

		$xml .= '<sheetData>';
		foreach ($rows as $rIdx => $row) {
			$excelRowNum = $rIdx + 1;
			if (empty($row)) {
				$xml .= '<row r="' . $excelRowNum . '"/>';
				continue;
			}
			$xml .= '<row r="' . $excelRowNum . '">';
			foreach (array_values($row) as $cIdx => $cell) {
				$colRef = $this->_colIndexToLetter($cIdx) . $excelRowNum;
				if (!is_array($cell)) {
					$cell = $this->_cell((string) $cell, 0);
				}
				$styleId = isset($cell['s']) ? (int) $cell['s'] : 0;
				$type = isset($cell['t']) ? $cell['t'] : 'str';
				$val = isset($cell['v']) ? $cell['v'] : '';

				if ($type === 'f') {
					$xml .= '<c r="' . $colRef . '" s="' . $styleId . '"><f>' . $this->_xmlEscape((string) $val) . '</f></c>';
				} elseif ($type === 'n') {
					$xml .= '<c r="' . $colRef . '" s="' . $styleId . '" t="n"><v>' . $val . '</v></c>';
				} elseif ($type === 'empty') {
					$xml .= '<c r="' . $colRef . '" s="' . $styleId . '"/>';
				} else {
					$xml .= '<c r="' . $colRef . '" s="' . $styleId . '" t="inlineStr"><is><t xml:space="preserve">'
						. $this->_xmlEscape((string) $val)
						. '</t></is></c>';
				}
			}
			$xml .= '</row>';
		}
		$xml .= '</sheetData>';

		if ($autoFilter !== '') {
			$xml .= '<autoFilter ref="' . $this->_xmlEscape($autoFilter) . '"/>';
		}

		if (!empty($merges)) {
			$xml .= '<mergeCells count="' . count($merges) . '">';
			foreach ($merges as $ref) {
				$xml .= '<mergeCell ref="' . $this->_xmlEscape($ref) . '"/>';
			}
			$xml .= '</mergeCells>';
		}

		$xml .= '</worksheet>';
		return $xml;
	}

	protected function _cell($value, $styleId = 0) {
		return ['t' => 'str', 'v' => (string) $value, 's' => (int) $styleId];
	}

	protected function _numCell($value, $styleId = 0) {
		return ['t' => 'n', 'v' => $value, 's' => (int) $styleId];
	}

	protected function _numOrStrCell($value, $styleId = 0) {
		$valStr = trim((string) $value);
		if ($valStr === '') {
			return ['t' => 'empty', 'v' => '', 's' => (int) $styleId];
		}
		if (ctype_digit($valStr) && strlen($valStr) < 12) {
			return ['t' => 'n', 'v' => $valStr, 's' => (int) $styleId];
		}
		return ['t' => 'str', 'v' => $valStr, 's' => (int) $styleId];
	}

	protected function _formulaCell($formula, $styleId = 7) {
		return ['t' => 'f', 'v' => (string) $formula, 's' => (int) $styleId];
	}

	protected function _dateCell($excelSerial, $styleId = 10) {
		return ['t' => 'n', 'v' => (int) $excelSerial, 's' => (int) $styleId];
	}

	protected function _dateOrEmptyCell($ymd, $styleId = 10) {
		if (empty($ymd)) {
			return ['t' => 'empty', 'v' => '', 's' => (int) $styleId];
		}
		$serial = $this->_ymdToExcelSerial($ymd);
		if ($serial === null) {
			return ['t' => 'empty', 'v' => '', 's' => (int) $styleId];
		}
		return ['t' => 'n', 'v' => $serial, 's' => (int) $styleId];
	}

	/**
	 * Convert a 'YYYY-MM-DD' date string into an Excel serial date integer (1900 date system).
	 *
	 * @param string $ymd
	 * @return int|null
	 */
	protected function _ymdToExcelSerial($ymd) {
		$s = substr(trim((string) $ymd), 0, 10);
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m)) {
			return null;
		}
		$utc = gmmktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
		if ($utc === false) {
			return null;
		}
		$epoch = gmmktime(0, 0, 0, 12, 30, 1899);
		return (int) round(($utc - $epoch) / 86400);
	}

	/**
	 * Quote a sheet name safely for use inside Excel formulas.
	 *
	 * @param string $name
	 * @return string
	 */
	protected function _sheetRef($name) {
		$safe = mb_substr(preg_replace('/[\[\]\*\/\\\\\?\:]+/', ' ', (string) $name), 0, 31);
		$escaped = str_replace("'", "''", $safe);
		return "'{$escaped}'";
	}

	/**
	 * Build OpenXML worksheet content.
	 *
	 * @param array $rows
	 * @param int $headerRowIndex 0-based row index of the table header
	 * @return string
	 */
	protected function _buildWorksheetXml($rows, $headerRowIndex = 6) {
		$xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
			. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<cols>'
			. '<col min="1" max="1" width="16" customWidth="1"/>'
			. '<col min="2" max="2" width="46" customWidth="1"/>'
			. '<col min="3" max="10" width="22" customWidth="1"/>'
			. '</cols>'
			. '<sheetData>';

		foreach ($rows as $rIdx => $row) {
			$excelRowNum = $rIdx + 1;
			$xml .= '<row r="' . $excelRowNum . '">';
			foreach (array_values($row) as $cIdx => $cellVal) {
				$colRef = $this->_colIndexToLetter($cIdx) . $excelRowNum;
				$styleId = 0;
				if ($rIdx < $headerRowIndex && $cIdx === 0) {
					$styleId = 1; // Bold metadata label
				} elseif ($rIdx === $headerRowIndex) {
					$styleId = 2; // Table header
				} elseif ($rIdx > $headerRowIndex) {
					$styleId = 3; // Bordered data cell
				}

				$valStr = (string) $cellVal;
				if (ctype_digit($valStr) && strlen($valStr) < 10) {
					$xml .= '<c r="' . $colRef . '" s="' . $styleId . '" t="n"><v>' . $valStr . '</v></c>';
				} else {
					$xml .= '<c r="' . $colRef . '" s="' . $styleId . '" t="inlineStr"><is><t xml:space="preserve">'
						. $this->_xmlEscape($valStr)
						. '</t></is></c>';
				}
			}
			$xml .= '</row>';
		}

		$xml .= '</sheetData></worksheet>';
		return $xml;
	}

	/**
	 * Generate a standalone PDF 1.4 Landscape A4 report with metadata header, summary, and table.
	 *
	 * @param string $filename
	 * @param array $metadata
	 * @param array $summary
	 * @param array $headers
	 * @param array $rows
	 * @param array $colWidths
	 * @return void
	 */
	protected function _sendPdfDownload($filename, $metadata, $summary, $headers, $rows, $colWidths) {
		$pdfBytes = $this->_generatePdfDocument($metadata, $summary, $headers, $rows, $colWidths);

		if (!headers_sent()) {
			header('Content-Type: application/pdf');
			header('Content-Disposition: attachment; filename="' . addslashes($filename) . '"');
			header('Content-Length: ' . strlen($pdfBytes));
			header('Cache-Control: private, max-age=0, must-revalidate');
			header('Pragma: public');
		}

		echo $pdfBytes;
		exit;
	}

	/**
	 * Build valid PDF 1.4 binary string (A4 Landscape: 842 x 595 pt).
	 *
	 * @param array $metadata
	 * @param array $summary
	 * @param array $headers
	 * @param array $rows
	 * @param array $colWidths
	 * @return string
	 */
	protected function _generatePdfDocument($metadata, $summary, $headers, $rows, $colWidths) {
		$pageWidth = 842;
		$pageHeight = 595;
		$marginLeft = 36;
		$rowHeight = 18;
		$rowsPerFirstPage = 19;
		$rowsPerSubsequentPage = 25;

		// Split rows into pages
		$pages = [];
		if (empty($rows)) {
			$pages[] = [];
		} else {
			$pages[] = array_slice($rows, 0, $rowsPerFirstPage);
			$remaining = array_slice($rows, $rowsPerFirstPage);
			while (!empty($remaining)) {
				$pages[] = array_slice($remaining, 0, $rowsPerSubsequentPage);
				$remaining = array_slice($remaining, $rowsPerSubsequentPage);
			}
		}

		$pageStreams = [];
		$totalPages = count($pages);

		foreach ($pages as $pIdx => $pageRows) {
			$ops = [];
			$y = $pageHeight - 38;

			// Top Banner
			$ops[] = "0.06 0.20 0.26 rg";
			$ops[] = sprintf("%d %d %d %d re f", $marginLeft, $y - 24, $pageWidth - ($marginLeft * 2), 30);
			$ops[] = "1 1 1 rg";
			$ops[] = $this->_pdfText($marginLeft + 10, $y - 13, $metadata['reportTitle'] . ' - ' . $metadata['journalName'], 'F2', 12);
			$ops[] = $this->_pdfText($pageWidth - 130, $y - 13, __('plugins.generic.editorialReminderDashboard.export.page') . ' ' . ($pIdx + 1) . ' / ' . $totalPages, 'F1', 9);
			$y -= 40;

			if ($pIdx === 0) {
				// Metadata Box
				$ops[] = "0.96 0.97 0.98 rg";
				$ops[] = sprintf("%d %d %d %d re f", $marginLeft, $y - 46, $pageWidth - ($marginLeft * 2), 50);
				$ops[] = "0.15 0.18 0.22 rg";
				$ops[] = $this->_pdfText($marginLeft + 8, $y - 12, __('plugins.generic.editorialReminderDashboard.export.exportedAt') . ': ' . $metadata['exportedAt'], 'F1', 8.5);
				$ops[] = $this->_pdfText($marginLeft + 290, $y - 12, __('plugins.generic.editorialReminderDashboard.export.exportedBy') . ': ' . $metadata['exportedBy'], 'F1', 8.5);
				$ops[] = $this->_pdfText($marginLeft + 8, $y - 26, __('plugins.generic.editorialReminderDashboard.export.activeFilters') . ': ' . $metadata['activeFiltersText'], 'F1', 8.5);

				$summaryLine = sprintf(
					"%s: %d   |   %s: %d   |   %s: %d   |   %s: %d   |   %s: %d",
					__('plugins.generic.editorialReminderDashboard.export.total'),
					isset($summary['total']) ? (int) $summary['total'] : 0,
					__('plugins.generic.editorialReminderDashboard.status.normal'),
					isset($summary['normal']) ? (int) $summary['normal'] : 0,
					__('plugins.generic.editorialReminderDashboard.status.almostDue'),
					isset($summary['almostDue']) ? (int) $summary['almostDue'] : 0,
					__('plugins.generic.editorialReminderDashboard.status.overdue'),
					isset($summary['overdue']) ? (int) $summary['overdue'] : 0,
					__('plugins.generic.editorialReminderDashboard.status.noTarget'),
					isset($summary['noTarget']) ? (int) $summary['noTarget'] : 0
				);
				$ops[] = $this->_pdfText($marginLeft + 8, $y - 40, $summaryLine, 'F2', 8.5);
				$y -= 58;
			}

			// Table Header
			$tableWidth = array_sum($colWidths);
			$ops[] = "0.12 0.25 0.32 rg";
			$ops[] = sprintf("%d %d %d %d re f", $marginLeft, $y - $rowHeight, $tableWidth, $rowHeight);
			$ops[] = "1 1 1 rg";
			$cx = $marginLeft;
			foreach ($headers as $hIdx => $hText) {
				$ops[] = $this->_pdfText($cx + 4, $y - 12, $hText, 'F2', 8);
				$cx += isset($colWidths[$hIdx]) ? $colWidths[$hIdx] : 80;
			}
			$y -= $rowHeight;

			// Table Rows
			if (empty($pageRows)) {
				$ops[] = "0.35 0.38 0.42 rg";
				$ops[] = $this->_pdfText($marginLeft + 8, $y - 14, __('common.noItemsFound'), 'F1', 9);
			} else {
				foreach ($pageRows as $rIdx => $rCells) {
					if ($rIdx % 2 === 1) {
						$ops[] = "0.97 0.98 0.99 rg";
						$ops[] = sprintf("%d %d %d %d re f", $marginLeft, $y - $rowHeight, $tableWidth, $rowHeight);
					}
					// Row bottom border
					$ops[] = "0.86 0.88 0.90 RG 0.5 w";
					$ops[] = sprintf("%d %d m %d %d l S", $marginLeft, $y - $rowHeight, $marginLeft + $tableWidth, $y - $rowHeight);

					$ops[] = "0.12 0.14 0.17 rg";
					$cx = $marginLeft;
					foreach ($rCells as $cIdx => $cText) {
						$ops[] = $this->_pdfText($cx + 4, $y - 12, (string) $cText, 'F1', 7.8);
						$cx += isset($colWidths[$cIdx]) ? $colWidths[$cIdx] : 80;
					}
					$y -= $rowHeight;
				}
			}

			// Footer
			$ops[] = "0.45 0.48 0.52 rg";
			$ops[] = $this->_pdfText($marginLeft, 20, 'Editorial Reminder Dashboard - OJS 3.3 Plugin | Copyright (c) 2026 Indaka Barody', 'F1', 7.5);

			$pageStreams[] = implode("\n", $ops);
		}

		// Assemble PDF objects
		// 1: Catalog, 2: Pages, 3: Font Helvetica (F1), 4: Font Helvetica-Bold (F2)
		// 5..N: Page & Content objects
		$objects = [];
		$objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
		$objects[3] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>";
		$objects[4] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>";

		$kids = [];
		$nextObjId = 5;
		foreach ($pageStreams as $streamData) {
			$pageObjId = $nextObjId++;
			$contentObjId = $nextObjId++;
			$kids[] = $pageObjId . " 0 R";

			$objects[$pageObjId] = sprintf(
				"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %d %d] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>",
				$pageWidth,
				$pageHeight,
				$contentObjId
			);
			$objects[$contentObjId] = sprintf(
				"<< /Length %d >>\nstream\n%s\nendstream",
				strlen($streamData),
				$streamData
			);
		}

		$objects[2] = sprintf("<< /Type /Pages /Kids [%s] /Count %d >>", implode(' ', $kids), count($kids));
		ksort($objects);

		$pdf = "%PDF-1.4\n";
		$offsets = [];
		foreach ($objects as $id => $body) {
			$offsets[$id] = strlen($pdf);
			$pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xrefOffset = strlen($pdf);
		$totalObj = count($objects) + 1;
		$pdf .= "xref\n0 " . $totalObj . "\n";
		$pdf .= "0000000000 65535 f \n";
		for ($i = 1; $i < $totalObj; $i++) {
			$pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
		}
		$pdf .= "trailer\n<< /Size " . $totalObj . " /Root 1 0 R >>\n";
		$pdf .= "startxref\n" . $xrefOffset . "\n%%EOF";

		return $pdf;
	}

	/**
	 * Format a PDF text drawing command with sanitized WinAnsi text.
	 *
	 * @param float $x
	 * @param float $y
	 * @param string $text
	 * @param string $fontRef
	 * @param float $size
	 * @return string
	 */
	protected function _pdfText($x, $y, $text, $fontRef = 'F1', $size = 9) {
		$clean = str_replace(
			['—', '–', '·', '●', '▲', '■', '◆'],
			['-', '-', '-', '*', '!', '#', '?'],
			(string) $text
		);
		if (function_exists('iconv')) {
			$converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $clean);
			if ($converted !== false) {
				$clean = $converted;
			}
		}
		$escaped = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $clean);
		return sprintf("BT /%s %.1f Tf %.1f %.1f Td (%s) Tj ET", $fontRef, $size, $x, $y, $escaped);
	}

	/**
	 * Convert 0-based column index to Excel column letter (A, B, ..., Z, AA...).
	 *
	 * @param int $index
	 * @return string
	 */
	protected function _colIndexToLetter($index) {
		$n = (int) $index;
		$letter = '';
		while ($n >= 0) {
			$letter = chr(($n % 26) + 65) . $letter;
			$n = (int) floor($n / 26) - 1;
		}
		return $letter;
	}

	/**
	 * Escape string for XML inclusion.
	 *
	 * @param string $str
	 * @return string
	 */
	protected function _xmlEscape($str) {
		$clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', (string) $str);
		return htmlspecialchars($clean, ENT_XML1 | ENT_QUOTES, 'UTF-8');
	}

	/**
	 * Truncate text for PDF cells.
	 *
	 * @param string $str
	 * @param int $maxLen
	 * @return string
	 */
	protected function _truncate($str, $maxLen = 40) {
		$s = trim((string) $str);
		if (mb_strlen($s) <= $maxLen) {
			return $s;
		}
		return mb_substr($s, 0, $maxLen - 3) . '...';
	}
}

