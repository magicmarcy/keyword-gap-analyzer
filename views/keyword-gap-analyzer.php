<?php
/**
 * Backend view for Keyword Gap Analyzer.
 *
 * Variables provided via extract():
 * @var Language $L
 * @var string   $rawKeywords
 * @var string   $matchMode
 * @var string   $includeScheduled
 * @var int      $goodThreshold
 * @var string   $sortMode
 * @var array    $keywords
 * @var array    $tableData
 * @var string   $importAlert
 */

$rows        = isset($tableData['rows']) ? $tableData['rows'] : array();
$groupStats  = isset($tableData['groupStats']) ? $tableData['groupStats'] : array();
$tableLabels = isset($tableData['labels']) ? $tableData['labels'] : array();
$hasKeywords = !empty($keywords);
?>

<div class="kga-layout">
  <div class="kga-column kga-column-left">
    <label><strong><?php echo $L->get('kga-sort-label'); ?></strong></label>
    <label>
      <input type="radio" name="sortMode" value="input"<?php echo ($sortMode === 'input') ? ' checked' : ''; ?>>
      <?php echo $L->get('kga-sort-input'); ?>
    </label>
    <label>
      <input type="radio" name="sortMode" value="status"<?php echo ($sortMode === 'status') ? ' checked' : ''; ?>>
      <?php echo $L->get('kga-sort-status'); ?>
    </label>

    <p>
      <label for="matchMode"><strong><?php echo $L->get('kga-matchmode-label'); ?></strong></label>
      <select name="matchMode" id="matchMode">
        <option value="phrase"<?php echo ($matchMode === 'phrase') ? ' selected' : ''; ?>><?php echo $L->get('kga-matchmode-phrase'); ?></option>
        <option value="all"<?php echo ($matchMode === 'all') ? ' selected' : ''; ?>><?php echo $L->get('kga-matchmode-all'); ?></option>
        <option value="any"<?php echo ($matchMode === 'any') ? ' selected' : ''; ?>><?php echo $L->get('kga-matchmode-any'); ?></option>
      </select>
    </p>

    <label><strong><?php echo $L->get('kga-include-label'); ?></strong></label>
    <label>
      <input type="checkbox" name="includeScheduled" value="1"<?php echo ($includeScheduled === '1') ? ' checked' : ''; ?>>
      <?php echo $L->get('kga-include-scheduled'); ?>
    </label>

    <p>
      <label for="goodThreshold"><strong><?php echo $L->get('kga-threshold-label'); ?></strong></label><br>
      <input type="number" min="1" id="goodThreshold" name="goodThreshold" value="<?php echo (int)$goodThreshold; ?>" class="kga-threshold-input">
      <?php echo $L->get('kga-threshold-help'); ?>
    </p>

    <hr/>

    <p><?php echo $L->get('kga-help-one-per-line'); ?></p>
    <p><?php echo $L->get('kga-help-groups'); ?></p>
    <p><?php echo $L->get('kga-help-priority'); ?></p>

    <textarea name="rawKeywords" id="rawKeywords" class="kga-keyword-textarea"><?php echo htmlspecialchars($rawKeywords, ENT_QUOTES, 'UTF-8'); ?></textarea>

    <div class="button-area">
      <p>
        <button type="button" class="btn btn-secondary" id="kgaExportBtn"><?php echo $L->get('kga-export'); ?></button>
        <button type="button" class="btn btn-secondary" id="kgaImportBtn"><?php echo $L->get('kga-import'); ?></button>
        <input type="file" id="kgaImportFile" accept=".txt,.cfg,.kga" class="kga-import-file" data-import-alert="<?php echo htmlspecialchars($importAlert, ENT_QUOTES, 'UTF-8'); ?>">
      </p>
    </div>
  </div>

  <div class="kga-column kga-column-right kga-info-panel">
    <label><strong><?php echo $L->get('kga-desc-title'); ?></strong></label>
    <p><?php echo $L->get('kga-desc-p1'); ?></p>
    <p><?php echo $L->get('kga-desc-p2'); ?></p>
    <p><?php echo $L->get('kga-desc-p3'); ?></p>
    <p><?php echo $L->get('kga-desc-p4'); ?></p>
    <p><?php echo $L->get('kga-desc-p5'); ?></p>
    <p><?php echo $L->get('kga-desc-p6'); ?></p>
  </div>
</div>

<?php if ($hasKeywords): ?>
  <hr/>
  <div class="kga-wrapper">
    <h3 class="kga-analysis-title"><?php echo $tableLabels['analysisHead']; ?></h3>
    <p class="kga-legend">
      <strong><?php echo $tableLabels['legendLabel']; ?></strong>
      <span class="kga-badge kga-badge-gap"><?php echo $tableLabels['legendGap']; ?></span>
      <span class="kga-badge kga-badge-under"><?php echo $tableLabels['legendUnder']; ?></span>
      <span class="kga-badge kga-badge-good"><?php echo $tableLabels['legendGood']; ?></span>
      <span class="kga-badge kga-badge-prio"><?php echo $tableLabels['legendPrio']; ?></span>
    </p>

    <table class="table kga-table">
      <thead>
        <tr>
          <th class="kga-col-keyword"><?php echo $tableLabels['colKeyword']; ?></th>
          <th class="kga-col-prio"><?php echo $tableLabels['colPrio']; ?></th>
          <th class="kga-col-status"><?php echo $tableLabels['colStatus']; ?></th>
          <th class="kga-col-count"><?php echo $tableLabels['colCount']; ?></th>
          <th><?php echo $tableLabels['colExamples']; ?></th>
          <th class="kga-col-action"><?php echo $tableLabels['colAction']; ?></th>
        </tr>
      </thead>
      <tbody>
        <?php
        $currentGroup = null;
        foreach ($rows as $row):
          $group = isset($row['group']) ? $row['group'] : '';
          $pagesForKeyword = isset($row['pages']) && is_array($row['pages']) ? $row['pages'] : array();

          if ($group !== $currentGroup) {
            $currentGroup = $group;
            $stats = isset($groupStats[$group]) ? $groupStats[$group] : array(
              'total' => 0,
              'gap'   => 0,
              'under' => 0,
              'good'  => 0
            );

            $totalKeywords   = max(1, (int)$stats['total']);
            $goodKeywords    = max(0, (int)$stats['good']);
            $percentCoverage = (int)round(($goodKeywords * 100) / $totalKeywords);

            if ($percentCoverage >= 67) {
              $coverageClass = 'good';
            } elseif ($percentCoverage >= 34) {
              $coverageClass = 'under';
            } else {
              $coverageClass = 'gap';
            }

            $summaryText  = ' ' . $tableLabels['summaryKeywords'] . ' ' . (int)$stats['total'];
            $summaryText .= ' | ' . $tableLabels['summaryGaps'] . ' ' . (int)$stats['gap'];
            $summaryText .= ' | ' . $tableLabels['summaryUnder'] . ' ' . (int)$stats['under'];
            $summaryText .= ' | ' . $tableLabels['summaryGood'] . ' ' . (int)$stats['good'];
            ?>
            <tr class="kga-group-row">
              <td colspan="6">
                <div class="kga-group-header">
                  <div class="kga-group-header-main">
                    <h4 class="kga-group-title"><?php echo htmlspecialchars($group, ENT_QUOTES, 'UTF-8'); ?></h4>
                    <div class="kga-group-circle-wrapper">
                      <span class="kga-circle-badge kga-circle-<?php echo $coverageClass; ?>"><?php echo $percentCoverage; ?>%</span>
                    </div>
                  </div>
                  <div class="kga-group-summary"><?php echo $summaryText; ?></div>
                </div>
              </td>
            </tr>
            <?php
          }

          $priority      = isset($row['priority']) ? $row['priority'] : 'normal';
          $priorityClass = isset($row['priorityClass']) ? $row['priorityClass'] : '';
          $rowClass      = isset($row['rowClass']) ? $row['rowClass'] : '';
          $trClass       = trim($rowClass . ' ' . $priorityClass);

          $examples = array_slice($pagesForKeyword, 0, 5);
          ?>
          <tr class="<?php echo htmlspecialchars($trClass, ENT_QUOTES, 'UTF-8'); ?>">
            <td><?php echo htmlspecialchars($row['keyword'], ENT_QUOTES, 'UTF-8'); ?></td>
            <td>
              <?php if ($priority === 'high'): ?>
                <span class="kga-badge kga-badge-prio">!</span>
              <?php else: ?>
                <span class="kga-badge kga-badge-neutral">-</span>
              <?php endif; ?>
            </td>
            <td><?php echo $row['statusLabel']; ?></td>
            <td><?php echo (int)$row['count']; ?></td>
            <td>
              <?php if (!empty($examples)): ?>
                <ul class="kga-examples">
                  <?php foreach ($examples as $p):
                    $title = isset($p['title']) ? $p['title'] : '';
                    $link  = isset($p['permalink']) ? $p['permalink'] : '#';
                    ?>
                    <li>- <a href="<?php echo htmlspecialchars($link, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener"><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></a></li>
                  <?php endforeach; ?>
                </ul>
              <?php else: ?>
                <em class="kga-no-examples"><?php echo $tableLabels['noExamples']; ?></em>
              <?php endif; ?>
            </td>
            <td>
              <a href="<?php echo DOMAIN_ADMIN . 'new-content?kga_keyword=' . urlencode($row['keyword']); ?>" class="kga-btn">
                <?php echo $tableLabels['createLabel']; ?>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php else: ?>
  <p><em><?php echo $L->get('kga-no-keywords'); ?></em></p>
<?php endif; ?>
