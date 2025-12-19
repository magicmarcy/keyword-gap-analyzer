<?php

/**
 * Keyword Gap Analyzer plugin for Bludit: analyzes configured keywords across content
 * and offers quick links to create missing posts.
 *
 * MIT License
 * Copyright (c) 2025 magimarcy
 *
 * Permission is hereby granted, free of charge, to any person obtaining a copy
 * of this software and associated documentation files (the "Software"), to deal
 * in the Software without restriction, including without limitation the rights
 * to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
 * copies of the Software, and to permit persons to whom the Software is
 * furnished to do so, subject to the following conditions:
 *
 * The above copyright notice and this permission notice shall be included in
 * all copies or substantial portions of the Software.
 *
 * THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
 * IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
 * FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
 * AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
 * LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
 * OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
 * THE SOFTWARE.
 */
class pluginKeywordGapAnalyzer extends Plugin
{
  /**
   * Initialize default configuration fields.
   */
  public function init()
  {
    // Plugin configuration fields
    $this->dbFields = array(
      'rawKeywords'      => '',
      'matchMode'        => 'phrase', // phrase | all | any
      'includeScheduled' => '1',      // '1' = include scheduled posts, '0' = only published
      'goodThreshold'    => '3',      // minimum hits to mark a keyword as "well covered"
      'sortMode'         => 'input'   // input | status
    );
  }

  /**
   * Add navigation link in the admin sidebar.
   *
   * @return string
   */
  public function adminSidebar()
  {
    global $L;

    $pluginName = $this->className();
    $url = HTML_PATH_ADMIN_ROOT . 'configure-plugin/' . $pluginName;

    $html  = '<a class="nav-link" href="' . $url . '">';
    $html .= '<span class="oi oi-share-boxed" aria-hidden="true"></span> ';
    $html .= $L->get('kga-sidebar-label');
    $html .= '</a>';

    // https://magicmarcy.de/admin/configure-plugin/pluginkeywordgapanalyzer
    // https://magicmarcy.de/admin/configure-plugin/pluginKeywordGapAnalyzer

    return $html;
  }

  /**
   * Prefill tags on the new-content page when a keyword was selected in the table.
   *
   * @return string JavaScript injected into the admin head
   */
  public function adminHead()
  {
    if (!isset($_GET['kga_keyword'])) {
      return '';
    }

    $rawKeyword = trim((string)$_GET['kga_keyword']);
    if ($rawKeyword === '') {
      return '';
    }

    $keywordJson = json_encode($rawKeyword);

    $script = <<<HTML
<script>
document.addEventListener('DOMContentLoaded', function () {
  // Only run on the "new content" page
  if (window.location.pathname.indexOf('new-content') === -1) {
    return;
  }

  var params = new URLSearchParams(window.location.search || '');
  if (!params.has('kga_keyword')) {
    return;
  }

  var keyword = {$keywordJson};
  var tokens = (keyword || '').split(/\\s+/).filter(function (p) {
    return p.trim() !== '';
  });

  if (!tokens.length) {
    return;
  }

  var selectors = [
    'input[name="tags"]',
    '#jstags',
    '#jsTags',
    '#jsmeta-tags',
    'input[data-role="tagsinput"]'
  ];

  var tagField = null;
  for (var i = 0; i < selectors.length; i++) {
    var candidate = document.querySelector(selectors[i]);
    if (candidate) {
      tagField = candidate;
      break;
    }
  }

  if (!tagField) {
    return;
  }

  // If a jQuery tagsinput widget is present, add tokens individually
  if (window.jQuery && typeof window.jQuery(tagField).tagsinput === 'function') {
    var existingItems = window.jQuery(tagField).tagsinput('items') || [];
    var existingLower = existingItems.map(function (item) {
      return (item || '').toString().toLowerCase();
    });

    tokens.forEach(function (t) {
      var lower = t.toLowerCase();
      if (existingLower.indexOf(lower) === -1) {
        window.jQuery(tagField).tagsinput('add', t);
        existingLower.push(lower);
      }
    });
    return;
  }

  // Fallback: populate plain input as comma-separated tags
  var current = (tagField.value || '').trim();
  var parts = current
    ? current.split(',').map(function (p) { return p.trim(); }).filter(Boolean)
    : [];

  var partsLower = parts.map(function (p) { return p.toLowerCase(); });

  tokens.forEach(function (t) {
    var lower = t.toLowerCase();
    if (partsLower.indexOf(lower) === -1) {
      parts.push(t);
      partsLower.push(lower);
    }
  });

  tagField.value = parts.join(',');

  // Trigger events so that attached UI components refresh
  tagField.dispatchEvent(new Event('input', { bubbles: true }));
  tagField.dispatchEvent(new Event('change', { bubbles: true }));
});
</script>
HTML;

    return $script;
  }

  /**
   * Render the admin configuration form and the keyword analysis table.
   *
   * @return string
   */
  public function form()
  {
    global $L;

    // Load current settings
    $rawKeywords = $this->getValue('rawKeywords');
    $matchMode   = $this->getValue('matchMode');
    if (empty($matchMode)) {
      $matchMode = 'phrase';
    }

    $includeScheduled = $this->getValue('includeScheduled');
    if ($includeScheduled === '') {
      $includeScheduled = '1';
    }

    $goodThreshold = (int)$this->getValue('goodThreshold');
    if ($goodThreshold <= 0) {
      $goodThreshold = 3;
    }

    $sortMode = $this->getValue('sortMode');
    if ($sortMode === '') {
      $sortMode = 'input';
    }

    // Build layout container
    $html = '<div class="kga-layout">';
    $html .= '<div class="kga-column kga-column-left">';

    // Sorting mode selection
    $html .= '<label><strong>' . $L->get('kga-sort-label') . '</strong></label>';
    $html .= '<label><input type="radio" name="sortMode" value="input"' . ($sortMode === 'input' ? ' checked' : '') . '> ' . $L->get('kga-sort-input') . '</label>';
    $html .= '<label><input type="radio" name="sortMode" value="status"' . ($sortMode === 'status' ? ' checked' : '') . '> ' . $L->get('kga-sort-status') . '</label>';

    // Two-column layout above the results table
    $html .= '<style>
        .kga-layout {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            margin-top: 10px;
        }
        .kga-column {
            box-sizing: border-box;
        }
        .kga-column-left {
            flex: 1 1 340px;
            max-width: 45%;
        }
        .kga-column-right {
            flex: 1 1 260px;
            max-width: 55%;
        }
        .button-area {
            margin-top:15px;
        }
        @media (max-width: 900px) {
            .kga-column-left,
            .kga-column-right {
                max-width: 100%;
            }
        }
    </style>';

    

    // ------------------------------------------------------
    // Left column: input / configuration
    // ------------------------------------------------------
    

    $html .= '<p><label for="matchMode"><strong>' . $L->get('kga-matchmode-label') . '</strong></label>';
    $html .= '<select name="matchMode" id="matchMode">';
    $html .= '<option value="phrase"' . ($matchMode === 'phrase' ? ' selected' : '') . '>' . $L->get('kga-matchmode-phrase') . '</option>';
    $html .= '<option value="all"'    . ($matchMode === 'all'    ? ' selected' : '') . '>' . $L->get('kga-matchmode-all') . '</option>';
    $html .= '<option value="any"'    . ($matchMode === 'any'    ? ' selected' : '') . '>' . $L->get('kga-matchmode-any') . '</option>';
    $html .= '</select></p>';

    // Restrict which posts are analyzed
    $html .= '<label><strong>' . $L->get('kga-include-label') . '</strong></label>';
    $html .= '<label><input type="checkbox" name="includeScheduled" value="1"' . ($includeScheduled === '1' ? ' checked' : '') . '> ' . $L->get('kga-include-scheduled') . '</label>';

    // Threshold for "well covered"
    $html .= '<p><label for="goodThreshold"><strong>' . $L->get('kga-threshold-label') . '</strong></label><br>';
    $html .= '<input type="number" min="1" id="goodThreshold" name="goodThreshold" value="' . $goodThreshold . '" style="width:80px;"> ' . $L->get('kga-threshold-help');
    $html .= '</p>';

    $html .= '<hr/>';

    $html .= '<p>' . $L->get('kga-help-one-per-line') . '</p>';
    $html .= '<p>' . $L->get('kga-help-groups') . '</p>';
    $html .= '<p>' . $L->get('kga-help-priority') . '</p>';

    // Textarea for the keyword list
    $html .= '<textarea name="rawKeywords" id="rawKeywords" ';
    $html .= 'style="width:100%;height:174px;">';
    $html .= htmlspecialchars($rawKeywords, ENT_QUOTES, 'UTF-8');
    $html .= '</textarea>';

    // Import / Export buttons
    $html .= '<div class="button-area">';
    $html .= '<p>';
    $html .= '<button type="button" class="btn btn-secondary" id="kgaExportBtn">' . $L->get('kga-export') . '</button> ';
    $html .= '<button type="button" class="btn btn-secondary" id="kgaImportBtn">' . $L->get('kga-import') . '</button>';
    $html .= '<input type="file" id="kgaImportFile" accept=".txt,.cfg,.kga" style="display:none;">';
    $html .= '</p>';
    $html .= '</div>';

    $html .= '</div>'; // End left column

    // ------------------------------------------------------
    // Right column: description / explanation
    // ------------------------------------------------------
    $html .= '<div class="kga-column kga-column-right" style="padding: 0 10px; background-color: #f5f3f3; border-radius: 6px;">';
    $html .= '<label><strong>' . $L->get('kga-desc-title') . '</strong></label>';
    $html .= '<p>' . $L->get('kga-desc-p1') . '</p>';
    $html .= '<p>' . $L->get('kga-desc-p2') . '</p>';
    $html .= '<p>' . $L->get('kga-desc-p3') . '</p>';
    $html .= '<p>' . $L->get('kga-desc-p4') . '</p>';
    $html .= '<p>' . $L->get('kga-desc-p5') . '</p>';
    $html .= '<p>' . $L->get('kga-desc-p6') . '</p>';
    $html .= '</div>'; // End right column
    $html .= '</div>'; // End .kga-layout (two-column container)

    // ------------------------------------------------------
    // Analysis / table below the two columns
    // ------------------------------------------------------

    // Parse keywords and groups
    $parsed      = $this->parseKeywords($rawKeywords);
    $keywords    = $parsed['keywords'];
    $groups      = $parsed['groups'];
    $priorities  = isset($parsed['priorities']) ? $parsed['priorities'] : array();
    $orders      = isset($parsed['order']) ? $parsed['order'] : array();
    $groupOrder  = isset($parsed['groupOrder']) ? $parsed['groupOrder'] : array();

    // Only analyze when keywords exist
    if (!empty($keywords)) {
      $results = $this->analyzeKeywords($keywords, $matchMode);
      $html   .= $this->renderResultsTable($results, $groups, $orders, $groupOrder, $priorities);
    } else {
      $html .= '<p><em>' . $L->get('kga-no-keywords') . '</em></p>';
    }

    // JavaScript for import / export
    $importAlert = json_encode($L->get('kga-import-alert'));
    $html .= '<script>
        (function() {
            var exportBtn = document.getElementById("kgaExportBtn");
            var importBtn = document.getElementById("kgaImportBtn");
            var importFile = document.getElementById("kgaImportFile");
            var textarea = document.getElementById("rawKeywords");
            var importAlert = ' . $importAlert . ';

            if (exportBtn && textarea) {
                exportBtn.addEventListener("click", function() {
                    var content = textarea.value || "";
                    var blob = new Blob([content], { type: "text/plain;charset=utf-8" });
                    var url = URL.createObjectURL(blob);

                    var a = document.createElement("a");
                    a.href = url;

                    var date = new Date();
                    var y = date.getFullYear();
                    var m = ("0" + (date.getMonth() + 1)).slice(-2);
                    var d = ("0" + date.getDate()).slice(-2);

                    a.download = "keyword-gap-config-" + y + "-" + m + "-" + d + ".txt";
                    document.body.appendChild(a);
                    a.click();
                    document.body.removeChild(a);
                    URL.revokeObjectURL(url);
                });
            }

            if (importBtn && importFile && textarea) {
                importBtn.addEventListener("click", function() {
                    importFile.click();
                });

                importFile.addEventListener("change", function(e) {
                    var file = e.target.files && e.target.files[0] ? e.target.files[0] : null;
                    if (!file) {
                        return;
                    }

                    var reader = new FileReader();
                    reader.onload = function(evt) {
                        var text = evt.target.result || "";
                        textarea.value = text;
                        alert(importAlert);
                    };
                    reader.readAsText(file, "UTF-8");
                });
            }
        })();
    </script>';

    return $html;
  }

    // ---------------------------------------------------------------------
    // Helper functions
    // ---------------------------------------------------------------------

  /**
   * Convert the raw textarea content into a sorted, unique keyword list and assign groups.
   *
   * Syntax:
   * [Group name]
   * keyword one
   * keyword two
   *
   * @param string $raw Raw textarea input
   * @return array{keywords:array,groups:array,priorities:array,order:array,groupOrder:array}
   */
  private function parseKeywords($raw)
  {
    $lines = preg_split('/\R/', (string)$raw);

    $keywords    = array();
    $groups      = array();
    $priorities  = array();
    $order       = array();
    $groupOrder  = array();

    $currentGroup  = 'Allgemein';
    $orderCounter  = 0;
    $groupCounter  = 0;

    foreach ($lines as $line) {
      $lineTrimmed = trim($line);
      if ($lineTrimmed === '') {
        continue;
      }

      // Group definition lines look like [Name]
      if ($lineTrimmed[0] === '[' && substr($lineTrimmed, -1) === ']') {
        $groupName = trim(substr($lineTrimmed, 1, -1));
        if ($groupName === '') {
          $groupName = 'Allgemein';
        }
        if (!isset($groupOrder[$groupName])) {
          $groupOrder[$groupName] = $groupCounter++;
        }
        $currentGroup = $groupName;
        continue;
      }

      // Detect priority: leading "!" marks high priority
      $priority = 'normal';
      if ($lineTrimmed[0] === '!') {
        $priority    = 'high';
        $lineTrimmed = ltrim(substr($lineTrimmed, 1));
        if ($lineTrimmed === '') {
          // Ignore lines that are only "!"
          continue;
        }
      }

      // Normal keyword
      $keyword = strtolower($lineTrimmed);

      if (!in_array($keyword, $keywords, true)) {
        $keywords[]           = $keyword;
        $groups[$keyword]     = $currentGroup;
        $priorities[$keyword] = $priority;
        $order[$keyword]      = $orderCounter++;

        if (!isset($groupOrder[$currentGroup])) {
          $groupOrder[$currentGroup] = $groupCounter++;
        }
      } else {
        // Duplicate entry: high priority wins
        if ($priority === 'high') {
          $priorities[$keyword] = 'high';
        }
      }
    }

    // Keep existing behavior: alphabetical list for display/validation
    sort($keywords);

    return array(
      'keywords'   => $keywords,
      'groups'     => $groups,
      'priorities' => $priorities,
      'order'      => $order,
      'groupOrder' => $groupOrder
    );
  }

  /**
   * Count how often each keyword appears across relevant pages.
   *
   * @param array  $keywords  List of normalized keywords
   * @param string $matchMode Matching mode (phrase|all|any)
   * @return array
   */
  private function analyzeKeywords($keywords, $matchMode = 'phrase')
  {
    // Prepare result structure: counter and page list per keyword
    $results = array();

    foreach ($keywords as $keyword) {
      $results[$keyword] = array(
        'count' => 0,
        'pages' => array() // will hold title + permalink (+status for context)
      );
    }

    // Load all relevant pages (published + optional scheduled, excluding drafts/autosaves)
    $pagesMeta = $this->loadPagesForKeywordAnalysis();

    foreach ($pagesMeta as $pageMeta) {
      if (!isset($pageMeta['key'])) {
        continue;
      }

      $key = $pageMeta['key'];

      // Build Page object via Bludit API so title, permalink etc. are authoritative
      $page = buildPage($key);
      if (!($page instanceof Page)) {
        continue;
      }

      // Only consider published pages or, if enabled, scheduled ones
      $includeScheduled = ($this->getValue('includeScheduled') !== '0');
      $isPublished      = $page->published();
      $isScheduled      = $page->scheduled();

      if (!$isPublished && !($includeScheduled && $isScheduled)) {
        continue;
      }

      $title       = strtolower((string)$page->title());
      $content     = strtolower((string)$page->content());
      $description = strtolower((string)$page->description());

      // Include tags as plain text
      $tagsText  = '';
      $tagsArray = $page->tags(true);
      if (is_array($tagsArray)) {
        $tagsText = strtolower(implode(' ', array_values($tagsArray)));
      }

      // Aggregate everything into one large text blob
      $text = $title . ' ' . $description . ' ' . $content . ' ' . $tagsText;

      // Keyword matching
      foreach ($keywords as $keyword) {
        if ($this->matchesKeyword($text, $keyword, $matchMode)) {
          $results[$keyword]['count']++;
          $results[$keyword]['pages'][] = array(
            'title'     => $page->title(),
            'permalink' => $page->scheduled()
              ? (DOMAIN_ADMIN . 'edit-content/' . $page->key())
              : $page->permalink()
          );
        }
      }
    }

    return $results;
  }

  /**
   * Load page metadata directly from the database file for keyword analysis.
   *
   * @return array
   */
  private function loadPagesForKeywordAnalysis()
  {
    $result = array();
    $dbFile = PATH_DATABASES . 'pages.php';

    if (!file_exists($dbFile) || !is_readable($dbFile)) {
      return $result;
    }

    $lines = file($dbFile, FILE_IGNORE_NEW_LINES);
    if ($lines === false || count($lines) <= 1) {
      return $result;
    }

    // Remove the PHP guard line; the remaining content is JSON
    array_shift($lines);
    $json = implode("\n", $lines);
    $data = json_decode($json, true);

    if (!is_array($data)) {
      return $result;
    }

    $todayMidnight = strtotime('today');

    foreach ($data as $key => $row) {
      if (!is_array($row)) {
        continue;
      }

      // Read date field
      if (!isset($row['date'])) {
        continue;
      }

      $dateRaw = $row['date'];
      $timestamp = strtotime($dateRaw);
      if ($timestamp === false) {
        $timestamp = null;
      }

      // Fields used to detect status and draft state
      $statusField = isset($row['status']) ? (string)$row['status'] : '';
      $typeField   = isset($row['type']) ? (string)$row['type'] : '';
      $draftFlag   = isset($row['draft']) ? $row['draft'] : null;

      // Draft detection (mirrors calendar plugin)
      $isDraft = false;

      if ($statusField === 'draft' || $typeField === 'draft') {
        $isDraft = true;
      } elseif ($draftFlag !== null) {
        if (
          $draftFlag === true
          || $draftFlag === 1
          || $draftFlag === '1'
          || $draftFlag === 'true'
        ) {
          $isDraft = true;
        }
      }

      // Skip drafts entirely
      if ($isDraft) {
        continue;
      }

      // Title
      $title = isset($row['title']) ? (string)$row['title'] : (string)$key;

      // Filter autosave versions (same approach as calendar plugin)
      if (
        strpos($title, '[Automatische Speicherung]') !== false
        || strpos($key, 'autosave') !== false
      ) {
        continue;
      }

      // Derive scheduled vs. published (same principle as file-based logic)
      $isExplicitScheduled = ($statusField === 'scheduled' || $typeField === 'scheduled');
      $isScheduled = $isExplicitScheduled
        || ($timestamp !== null && $timestamp >= $todayMidnight);

      $status = $isScheduled ? 'scheduled' : 'published';

      // Content and other fields relevant for the analysis
      $content     = isset($row['content']) ? (string)$row['content'] : '';
      $description = isset($row['description']) ? (string)$row['description'] : '';
      $tags        = (isset($row['tags']) && is_array($row['tags']))
        ? $row['tags']
        : array();

      $result[] = array(
        'key'         => $key,
        'title'       => $title,
        'content'     => $content,
        'description' => $description,
        'tags'        => $tags,
        'date'        => $dateRaw,
        'timestamp'   => $timestamp,
        'status'      => $status // 'scheduled' or 'published'
      );
    }

    return $result;
  }

  /**
   * Check whether a keyword occurs in text using the configured mode.
   *
   * $mode:
   * - phrase: exact phrase
   * - all   : all words must be present (AND)
   * - any   : at least one word is enough (OR)
   *
   * @param string $text
   * @param string $keyword
   * @param string $mode
   * @return bool
   */
  private function matchesKeyword($text, $keyword, $mode)
  {
    $text    = (string)$text;
    $keyword = trim((string)$keyword);

    if ($keyword === '') {
      return false;
    }

    // Normalize to lowercase
    $text    = strtolower($text);
    $keyword = strtolower($keyword);

    // Exact phrase
    if ($mode === 'phrase') {
      return (strpos($text, $keyword) !== false);
    }

    // Split into words (simple whitespace)
    $words = preg_split('/\s+/', $keyword);
    $words = array_filter($words, function ($w) {
      return $w !== '';
    });

    if (empty($words)) {
      return false;
    }

    if ($mode === 'all') {
      // All words must appear (AND)
      foreach ($words as $word) {
        if (strpos($text, $word) === false) {
          return false;
        }
      }
      return true;
    }

    if ($mode === 'any') {
      // Any word is sufficient (OR)
      foreach ($words as $word) {
        if (strpos($text, $word) !== false) {
          return true;
        }
      }
      return false;
    }

    // Fallback: behave like phrase
    return (strpos($text, $keyword) !== false);
  }

  /**
   * Render the analysis table including status, grouping, and priority markers.
   *
   * @param array $results     Keyword counts and page lists
   * @param array $groups      Keyword => group map
   * @param array $orders      Keyword => input order
   * @param array $groupOrder  Group => input order
   * @param array $priorities  Keyword => priority
   * @return string
   */
  private function renderResultsTable($results, $groups = array(), $orders = array(), $groupOrder = array(), $priorities = array())
  {
    global $L;

    if (empty($results)) {
      return '';
    }

    // Localized labels used throughout the table
    $statusGap       = $L->get('kga-status-gap');
    $statusUnder     = $L->get('kga-status-under');
    $statusGood      = $L->get('kga-status-good');
    $legendLabel     = $L->get('kga-legend-label');
    $legendGap       = $L->get('kga-legend-gap');
    $legendUnder     = $L->get('kga-legend-under');
    $legendGood      = $L->get('kga-legend-good');
    $legendPrio      = $L->get('kga-legend-prio');
    $colKeyword      = $L->get('kga-table-header-keyword');
    $colPrio         = $L->get('kga-table-header-prio');
    $colStatus       = $L->get('kga-table-header-status');
    $colCount        = $L->get('kga-table-header-count');
    $colExamples     = $L->get('kga-table-header-examples');
    $colAction       = $L->get('kga-table-header-action');
    $analysisHead    = $L->get('kga-analysis-title');
    $summaryKeywords = $L->get('kga-summary-keywords');
    $summaryGaps     = $L->get('kga-summary-gaps');
    $summaryUnder    = $L->get('kga-summary-under');
    $summaryGood     = $L->get('kga-summary-good');
    $noExamples      = $L->get('kga-no-examples');
    $createLabel     = $L->get('kga-create-post');

    // Map associative results to list with grouping/order/priority metadata
    $rows = array();
    foreach ($results as $keyword => $data) {
      $groupName       = isset($groups[$keyword]) ? $groups[$keyword] : 'Allgemein';
      $orderIndex      = isset($orders[$keyword]) ? (int)$orders[$keyword] : 0;
      $groupOrderIndex = isset($groupOrder[$groupName]) ? (int)$groupOrder[$groupName] : 0;
      $priority        = isset($priorities[$keyword]) ? $priorities[$keyword] : 'normal';

      $rows[] = array(
        'keyword'     => $keyword,
        'group'       => $groupName,
        'order'       => $orderIndex,
        'groupOrder'  => $groupOrderIndex,
        'priority'    => $priority,
        'count'       => (int)$data['count'],
        'pages'       => isset($data['pages']) && is_array($data['pages']) ? $data['pages'] : array()
      );
    }

    $sortMode = $this->getValue('sortMode');
    if ($sortMode === '') {
      $sortMode = 'input';
    }

    // Sorting modes:
    // - input  -> keep group/keyword order from textarea
    // - status -> previous behavior: group alphabetically, then hits, then keyword
    usort($rows, function ($a, $b) use ($sortMode) {
      if ($sortMode === 'input') {
        if ($a['groupOrder'] === $b['groupOrder']) {
          if ($a['order'] === $b['order']) {
            return 0;
          }
          return ($a['order'] < $b['order']) ? -1 : 1;
        }
        return ($a['groupOrder'] < $b['groupOrder']) ? -1 : 1;
      } else {
        if ($a['group'] === $b['group']) {
          if ($a['count'] == $b['count']) {
            return strcmp($a['keyword'], $b['keyword']);
          }
          return ($a['count'] < $b['count']) ? -1 : 1;
        }
        return strcmp($a['group'], $b['group']);
      }
    });

    // First pass: derive status and build group statistics
    $rowsEnhanced = array();
    $groupStats   = array();

    $goodThreshold = (int)$this->getValue('goodThreshold');
    if ($goodThreshold <= 1) {
      $goodThreshold = 3;
    }

    foreach ($rows as $row) {
      $group    = $row['group'];
      $count    = $row['count'];
      $priority = isset($row['priority']) ? $row['priority'] : 'normal';

      // Determine status
      if ($count === 0) {
        $status   = $statusGap;
        $rowClass = 'kga-gap';
        $statKey  = 'gap';
      } elseif ($count < $goodThreshold) {
        $status   = $statusUnder;
        $rowClass = 'kga-under';
        $statKey  = 'under';
      } else {
        $status   = $statusGood;
        $rowClass = 'kga-good';
        $statKey  = 'good';
      }

      if (!isset($groupStats[$group])) {
        $groupStats[$group] = array(
          'total' => 0,
          'gap'   => 0,
          'under' => 0,
          'good'  => 0
        );
      }

      $groupStats[$group]['total']++;
      $groupStats[$group][$statKey]++;

      $row['status']        = $status;
      $row['rowClass']      = $rowClass;
      $row['priorityClass'] = ($priority === 'high') ? 'kga-prio-high' : '';
      $row['priority']      = $priority;

      $rowsEnhanced[] = $row;
    }

    // Wrapper to add spacing to the rest of the form
    $html = '<hr/>';

    $html .= '<div class="kga-wrapper" style="margin-top:20px;">';

    $html .= '<h3 style="margin-bottom:10px;">' . htmlspecialchars($analysisHead, ENT_QUOTES, 'UTF-8') . '</h3>';
    $html .= '<p style="margin-bottom:12px;"><strong>' . htmlspecialchars($legendLabel, ENT_QUOTES, 'UTF-8') . '</strong> ';
    $html .= '<span class="kga-badge kga-badge-gap">' . htmlspecialchars($legendGap, ENT_QUOTES, 'UTF-8') . '</span> ';
    $html .= '<span class="kga-badge kga-badge-under">' . htmlspecialchars($legendUnder, ENT_QUOTES, 'UTF-8') . '</span> ';
    $html .= '<span class="kga-badge kga-badge-good">' . htmlspecialchars($legendGood, ENT_QUOTES, 'UTF-8') . '</span> ';
    $html .= '<span class="kga-badge kga-badge-prio">' . htmlspecialchars($legendPrio, ENT_QUOTES, 'UTF-8') . '</span>';
    $html .= '</p>';

    // CSS
    $html .= '<style>
      .kga-wrapper {
          font-size: 14px;
      }
      table.kga-table {
          width: 100%;
          border-collapse: separate;
          border-spacing: 0;
          margin-top: 8px;
          border-radius: 6px;
          overflow: hidden;
          background-color: #ffffff;
          box-shadow: 0 1px 3px rgba(0,0,0,0.08);
      }
      table.kga-table thead {
          background-color: #f7f7f7;
      }
      table.kga-table th,
      table.kga-table td {
          padding: 6px 10px;
          border-bottom: 1px solid #e0e0e0;
          vertical-align: top;
      }
      table.kga-table th {
          font-weight: 600;
          font-size: 13px;
          color: #555;
      }
      table.kga-table tr.kga-gap td {
          background-color: #ffecec;
      }
      table.kga-table tr.kga-under td {
          background-color: #fff9e1;
      }
      table.kga-table tr.kga-good td {
          background-color: #eaf9ea;
      }
      table.kga-table tr.kga-group-row td {
          font-weight: 600;
          font-size: 13px;
          border-bottom: 1px solid #d0d0d0;
          padding-top: 20px;
          padding-bottom: 8px;
      }
      table.kga-table tr.kga-group-row:not(:first-child) td {
          border-top: 3px solid #c0c0c0;
      }
      table.kga-table tbody tr:hover td {
          background-color: #f5f7fa;
      }
      table.kga-table tr.kga-gap:hover td {
          background-color: #ffdede;
      }
      table.kga-table tr.kga-under:hover td {
          background-color: #fff3c7;
      }
      table.kga-table tr.kga-good:hover td {
          background-color: #e0f3e0;
      }
      table.kga-table tr.kga-prio-high td:first-child {
          border-left: 3px solid #ff9800;
      }
      .kga-examples {
          margin: 0;
          padding-left: 18px;
          font-size: 12px;
          color: #555;
      }
      .kga-examples li {
          max-width: 300px;
          white-space: nowrap;
          overflow: hidden;
          text-overflow: ellipsis;
          margin-left: -20px;
      }
      .kga-badge {
          display: inline-block;
          padding: 2px 8px;
          border-radius: 10px;
          font-size: 11px;
          border: 1px solid transparent;
      }
      .kga-badge-gap {
          background-color: #ffecec;
          border-color: #f5b5b5;
      }
      .kga-badge-under {
          background-color: #fff9e1;
          border-color: #f1dc9b;
      }
      .kga-badge-good {
          background-color: #eaf9ea;
          border-color: #a7d6a7;
      }
      .kga-badge-prio {
          background-color: #ffe0b2;
          border-color: #ff9800;
          color: #8a4b00;
      }
      .kga-btn {
          font-size: 0.9em;
          font-style: italic;
      }
      .kga-group-header {
          display: flex;
          flex-direction: column;
          gap: 4px;
      }
      .kga-group-header-main {
          display: flex;
          align-items: center;
          justify-content: space-between;
          gap: 12px;
      }
      .kga-group-circle-wrapper {
          display: flex;
          align-items: center;
          gap: 6px;
      }
      .kga-circle-badge {
          display: inline-flex;
          align-items: center;
          justify-content: center;
          width: 34px;
          height: 34px;
          border-radius: 50%;
          font-size: 12px;
          font-weight: 600;
          border: 2px solid transparent;
          box-sizing: border-box;
      }
      .kga-circle-gap {
          background-color: #ffecec;
          border-color: #f5b5b5;
          color: #b71c1c;
      }
      .kga-circle-under {
          background-color: #fff9e1;
          border-color: #f1dc9b;
          color: #996c00;
      }
      .kga-circle-good {
          background-color: #eaf9ea;
          border-color: #a7d6a7;
          color: #2e7d32;
      }
      .kga-group-summary {
          font-size: 12px;
          color: #555;
      }
  </style>';

    $html .= '<table class="table kga-table">';
    $html .= '<thead><tr>';
    $html .= '<th style="width:28%;">' . htmlspecialchars($colKeyword, ENT_QUOTES, 'UTF-8') . '</th>';
    $html .= '<th style="width:8%;">' . htmlspecialchars($colPrio, ENT_QUOTES, 'UTF-8') . '</th>';
    $html .= '<th style="width:15%;">' . htmlspecialchars($colStatus, ENT_QUOTES, 'UTF-8') . '</th>';
    $html .= '<th style="width:8%;">' . htmlspecialchars($colCount, ENT_QUOTES, 'UTF-8') . '</th>';
    $html .= '<th>' . htmlspecialchars($colExamples, ENT_QUOTES, 'UTF-8') . '</th>';
    $html .= '<th style="width:12%;">' . htmlspecialchars($colAction, ENT_QUOTES, 'UTF-8') . '</th>';
    $html .= '</tr></thead><tbody>';

    $currentGroup = null;

    foreach ($rowsEnhanced as $row) {
      $keyword         = $row['keyword'];
      $group           = $row['group'];
      $count           = $row['count'];
      $status          = $row['status'];
      $rowClass        = $row['rowClass'];
      $priority        = isset($row['priority']) ? $row['priority'] : 'normal';
      $priorityClass   = isset($row['priorityClass']) ? $row['priorityClass'] : '';
      $pagesForKeyword = isset($row['pages']) && is_array($row['pages']) ? $row['pages'] : array();

      // Group header with summary and percentage badge
      if ($group !== $currentGroup) {
        $currentGroup = $group;

        $stats = isset($groupStats[$group]) ? $groupStats[$group] : array(
          'total' => 0,
          'gap'   => 0,
          'under' => 0,
          'good'  => 0
        );

        // Percentage coverage: share of keywords marked as "well covered"
        $totalKeywords  = max(1, (int)$stats['total']);
        $goodKeywords   = (int)$stats['good'];
        if ($goodKeywords < 0) {
          $goodKeywords = 0;
        }
        $percentCoverage = (int)round(($goodKeywords * 100) / $totalKeywords);

        if ($percentCoverage >= 67) {
          $coverageClass = 'good';
        } elseif ($percentCoverage >= 34) {
          $coverageClass = 'under';
        } else {
          $coverageClass = 'gap';
        }

        $circleClass   = 'kga-circle-badge kga-circle-' . $coverageClass;
        $coverageBadge = '<span class="' . $circleClass . '">' . $percentCoverage . '%</span>';

        $summaryHeader = $group;

        $summaryText = ' ' . $summaryKeywords . ' ' . $stats['total'];
        $summaryText .= ' | ' . $summaryGaps . ' ' . $stats['gap'];
        $summaryText .= ' | ' . $summaryUnder . ' ' . $stats['under'];
        $summaryText .= ' | ' . $summaryGood . ' ' . $stats['good'];

        $html .= '<tr class="kga-group-row">';
        $html .= '<td colspan="6">';
        $html .= '<div class="kga-group-header">';
        $html .= '<div class="kga-group-header-main">';
        $html .= '<h4 style="margin:0;">' . htmlspecialchars($summaryHeader, ENT_QUOTES, 'UTF-8') . '</h4>';
        $html .= '<div class="kga-group-circle-wrapper">' . $coverageBadge . '</div>';
        $html .= '</div>';
        $html .= '<div class="kga-group-summary">' . htmlspecialchars($summaryText, ENT_QUOTES, 'UTF-8') . '</div>';
        $html .= '</div>';
        $html .= '</td>';
        $html .= '</tr>';
      }

      // Examples
      if (!empty($pagesForKeyword)) {
        $titlesHtml = '<ul class="kga-examples">';
        // Limit to 5 examples
        $examples = array_slice($pagesForKeyword, 0, 5);
        foreach ($examples as $p) {
          $title = isset($p['title']) ? $p['title'] : '';
          $link  = isset($p['permalink']) ? $p['permalink'] : '#';

          $titlesHtml .= '<li>- '
            . '<a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '" '
            . 'target="_blank" rel="noopener">'
            . htmlspecialchars($title, ENT_QUOTES, 'UTF-8')
            . '</a>'
            . '</li>';
        }
        $titlesHtml .= '</ul>';
      } else {
        $titlesHtml = '<em style="color:#777;">' . htmlspecialchars($noExamples, ENT_QUOTES, 'UTF-8') . '</em>';
      }

      // URL for "Beitrag anlegen"
      $createUrl = DOMAIN_ADMIN . 'new-content?kga_keyword=' . urlencode($keyword);

      // Priority indicator
      if ($priority === 'high') {
        $prioHtml = '<span class="kga-badge kga-badge-prio">!</span>';
      } else {
        $prioHtml = '<span class="kga-badge" style="background-color:#f0f0f0;border-color:#d0d0d0;color:#888;">-</span>';
      }

      $trClass = trim($rowClass . ' ' . $priorityClass);

      // Keyword row
      $html .= '<tr class="' . $trClass . '">';
      $html .= '<td>' . htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') . '</td>';
      $html .= '<td>' . $prioHtml . '</td>';
      $html .= '<td>' . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</td>';
      $html .= '<td>' . $count . '</td>';
      $html .= '<td>' . $titlesHtml . '</td>';
      $html .= '<td><a href="' . $createUrl . '" class="kga-btn">' . htmlspecialchars($createLabel, ENT_QUOTES, 'UTF-8') . '</a></td>';
      $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    $html .= '</div>';

    return $html;
  }
}
