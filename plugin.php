<?php

class pluginKeywordGapAnalyzer extends Plugin
{
  public function init()
  {
    // Konfigurationsfelder des Plugins
    $this->dbFields = array(
      'rawKeywords'      => '',
      'matchMode'        => 'phrase', // phrase | all | any
      'includeScheduled' => '1',      // '1' = geplante Beitraege mitzaehlen, '0' = nur veroefentlichte
      'goodThreshold'    => '3',      // ab wie vielen Treffern gilt ein Keyword als "Gut abgedeckt"
      'sortMode'         => 'input'   // input | status
    );
  }

  // Add link in the admin sidebar
  public function adminSidebar()
  {
    global $L;

    $pluginName = $this->className();
    $url = HTML_PATH_ADMIN_ROOT . 'configure-plugin/' . $pluginName;

    $html  = '<a class="nav-link" href="' . $url . '">';
    $html .= '<span class="oi oi-share-boxed" aria-hidden="true"></span> ';
    $html .= 'Keyword Gap Analyzer';
    $html .= '</a>';

    // https://magicmarcy.de/admin/configure-plugin/pluginkeywordgapanalyzer
    // https://magicmarcy.de/admin/configure-plugin/pluginKeywordGapAnalyzer

    return $html;
  }

  public function form()
  {
    // Aktuell gespeicherte Werte holen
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

    // Schwellwert fuer "Gut abgedeckt"
    $html = '<div class="kga-layout">';
    $html .= '<div class="kga-column kga-column-left">';
    $html .= '<label for="goodThreshold"><strong>Schwellwert "Gut abgedeckt":</strong></label>';
    $html .= '<input type="number" min="1" id="goodThreshold" name="goodThreshold" value="' . $goodThreshold . '" style="width:80px;"> Treffer oder mehr gelten als <em>Gut abgedeckt</em>.';

    // Sortiermodus fuer die Analyse
    $html .= '<label><strong>Sortierung der Analyse:</strong></label>';
    $html .= '<label><input type="radio" name="sortMode" value="input"' . ($sortMode === 'input' ? ' checked' : '') . '> Reihenfolge wie in der Keyword-Liste</label>';
    $html .= '<label><input type="radio" name="sortMode" value="status"' . ($sortMode === 'status' ? ' checked' : '') . '> Nach Themenbereich / Status sortieren</label>';

    // Grund-Layout: zwei Spalten oberhalb der Tabelle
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
        @media (max-width: 900px) {
            .kga-column-left,
            .kga-column-right {
                max-width: 100%;
            }
        }
    </style>';

    

    // ------------------------------------------------------
    // Linke Spalte: Eingabe / Konfiguration
    // ------------------------------------------------------
    

    $html .= '<p><label for="matchMode"><strong>Matching-Modus:</strong></label>';
    $html .= '<select name="matchMode" id="matchMode">';
    $html .= '<option value="phrase"' . ($matchMode === 'phrase' ? ' selected' : '') . '>Exakte Phrase (Standard)</option>';
    $html .= '<option value="all"'    . ($matchMode === 'all'    ? ' selected' : '') . '>Alle Woerter muessen vorkommen (AND)</option>';
    $html .= '<option value="any"'    . ($matchMode === 'any'    ? ' selected' : '') . '>Mindestens ein Wort reicht (OR)</option>';
    $html .= '</select></p>';

    // Einschraenkung der analysierten Beitraege
    $html .= '<label><strong>Einbezogene Beitraege:</strong></label>';
    $html .= '<label><input type="checkbox" name="includeScheduled" value="1"' . ($includeScheduled === '1' ? ' checked' : '') . '> Geplante Beitraege mit analysieren</label>';

    // Schwellwert fuer "Gut abgedeckt"
    $html .= '<p><label for="goodThreshold"><strong>Schwellwert "Gut abgedeckt":</strong></label><br>';
    $html .= '<input type="number" min="1" id="goodThreshold" name="goodThreshold" value="' . $goodThreshold . '" style="width:80px;"> Treffer oder mehr gelten als <em>Gut abgedeckt</em>.';
    $html .= '</p>';

    // Import / Export Buttons
    $html .= '<p>';
    $html .= '<button type="button" class="btn btn-secondary" id="kgaExportBtn">Exportieren</button> ';
    $html .= '<button type="button" class="btn btn-secondary" id="kgaImportBtn">Importieren</button>';
    $html .= '<input type="file" id="kgaImportFile" accept=".txt,.cfg,.kga" style="display:none;">';
    $html .= '</p>';

    $html .= '<hr/>';

    $html .= '<p>Ein Keyword pro Zeile. Leere Zeilen werden ignoriert.</p>';
    $html .= '<p>Mit Zeilen wie <code>[Java Grundlagen]</code> kannst du Themenbereiche definieren.</p>';
    $html .= '<p>Mit einem vorangestellten Ausrufezeichen setzt du ein Keyword auf hohe Prioritaet, z.B. <code>! java interviewfragen</code>.</p>';

    // Textarea fuer die Keywordliste
    $html .= '<textarea name="rawKeywords" id="rawKeywords" ';
    $html .= 'style="width:100%;height:174px;">';
    $html .= htmlspecialchars($rawKeywords, ENT_QUOTES, 'UTF-8');
    $html .= '</textarea>';

    $html .= '</div>'; // Ende linke Spalte

    // ------------------------------------------------------
    // Rechte Spalte: Beschreibung / Erklaerung
    // ------------------------------------------------------
    $html .= '<div class="kga-column kga-column-right" style="padding: 0 10px; background-color: #f5f3f3; border-radius: 6px;">';

    $html .= '<label><strong>Beschreibung:</strong></label>';

    $html .= '<p>'
      . 'Mit diesem Plugin kannst du schnell erkennen, welche Themen auf deinem Blog bereits gut abgedeckt sind '
      . 'und wo noch Inhalte fehlen. Du definierst dafür eigene <strong>Themenbereiche</strong> und '
      . '<strong>Keywords</strong> – jeder Bereich beginnt mit einer Zeile wie '
      . '<code>[Java Grundlagen]</code>, gefolgt von den zugehörigen Keywords (jeweils eine Zeile).'
      . '</p>';

    $html .= '<p>'
      . 'Der <strong>Matching-Modus</strong> bestimmt, wie das Plugin nach Keywords sucht:<br>'
      . '• <strong>Exakte Phrase</strong> – sucht den vollständigen Ausdruck<br>'
      . '• <strong>Alle Wörter (AND)</strong> – alle Teile müssen vorkommen<br>'
      . '• <strong>Mindestens ein Wort (OR)</strong> – ein Wort genügt'
      . '</p>';

    $html .= '<p>'
      . 'Über <strong>Import</strong> und <strong>Export</strong> kannst du deine Keyword-Liste sichern '
      . 'oder zwischen Installationen übertragen.'
      . '</p>';

    $html .= '<p>'
      . 'Nach dem Speichern analysiert das Plugin alle veröffentlichten und – sofern oben aktiviert – geplanten Beitraege und zeigt dir pro Keyword:<br>'
      . '• den <strong>Status</strong> (Gap, Unterabgedeckt, Gut abgedeckt)<br>'
      . '• die Anzahl gefundener Beitraege<br>'
      . '• Beispiele passender Artikel (max. 5 Artikel werden angezeigt)'
      . '</p>';

    $html .= '<p>'
      . 'Die Ergebnisse sind nach Themenbereichen gruppiert, farblich markiert und bieten mit '
      . '<strong>"Beitrag anlegen"</strong> eine schnelle Möglichkeit, direkt neue Inhalte zu erstellen.'
      . '</p>';

    $html .= '<p>'
      . '<strong>Gewichtung und Auswertung:</strong><br>'
      . 'Für jedes Keyword wird gezählt, in wie vielen veröffentlichten Beiträgen es vorkommt. '
      . 'Die Erkennung richtet sich dabei nach dem eingestellten Matching-Modus. '
      . 'Auf Basis dieser Trefferzahl wird der Status bestimmt:'
      . '</p>';

    $html .= '<p>'
      . '• <strong>Gap</strong>: 0 Treffer – das Keyword kommt in keinem Beitrag vor.<br>'
      . '• <strong>Unterabgedeckt</strong>: 1–2 Treffer – Thema ist vorhanden, aber dünn vertreten.<br>'
      . '• <strong>Gut abgedeckt</strong>: ab 3 Treffern – das Keyword ist umfassend behandelt.'
      . '</p>';

    $html .= '<p>'
      . 'Diese Werte werden zusätzlich je Themenbereich in der Gruppenüberschrift zusammengefasst '
      . '(Keywords, Gaps, Unterabgedeckt, Gut abgedeckt).'
      . '</p>';

    $html .= '<p>'
      . 'Hinweis: Bei der Analyse wird der sichtbare Tag-Name (z.B. "Java EE"), nicht der technische Slug '
      . '(z.B. "java-ee") verwendet.'
      . '</p>';

    $html .= '</div>'; // Ende rechte Spalte

    $html .= '</div>'; // Ende .kga-layout (Zweispalten-Container)

    // ------------------------------------------------------
    // Analyse / Tabelle unterhalb der beiden Spalten
    // ------------------------------------------------------

    // Keywords und Gruppen parsen
    $parsed      = $this->parseKeywords($rawKeywords);
    $keywords    = $parsed['keywords'];
    $groups      = $parsed['groups'];
    $priorities  = isset($parsed['priorities']) ? $parsed['priorities'] : array();
    $orders      = isset($parsed['order']) ? $parsed['order'] : array();
    $groupOrder  = isset($parsed['groupOrder']) ? $parsed['groupOrder'] : array();

    // Nur analysieren, wenn ueberhaupt Keywords da sind
    if (!empty($keywords)) {
      $results = $this->analyzeKeywords($keywords, $matchMode);
      $html   .= $this->renderResultsTable($results, $groups, $orders, $groupOrder, $priorities);
    } else {
      $html .= '<p><em>Keine Keywords eingetragen – keine Analyse moeglich.</em></p>';
    }

    // JavaScript fuer Import / Export
    $html .= '<script>
        (function() {
            var exportBtn = document.getElementById("kgaExportBtn");
            var importBtn = document.getElementById("kgaImportBtn");
            var importFile = document.getElementById("kgaImportFile");
            var textarea = document.getElementById("rawKeywords");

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
                        alert("Import abgeschlossen. Bitte Speichern nicht vergessen, damit die Änderungen übernommen werden.");
                    };
                    reader.readAsText(file, "UTF-8");
                });
            }
        })();
    </script>';

    return $html;
  }

    // ---------------------------------------------------------------------
    // Hilfsfunktionen
    // ---------------------------------------------------------------------

  /**
   * Wandelt den rohen Text aus der Textarea in eine sortierte, eindeutige
   * Keyword-Liste um und weist jedem Keyword einen Themenbereich zu.
   *
   * Syntax:
   * [Bereichsname]
   * keyword eins
   * keyword zwei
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

      // Bereichsdefinition? Zeilen der Form [Name]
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

      // Prioritaet erkennen: fuehrendes "!" bedeutet hohe Prioritaet
      $priority = 'normal';
      if ($lineTrimmed[0] === '!') {
        $priority    = 'high';
        $lineTrimmed = ltrim(substr($lineTrimmed, 1));
        if ($lineTrimmed === '') {
          // reine "!"-Zeile ignorieren
          continue;
        }
      }

      // Normales Keyword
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
        // Mehrfacheintrag: hohe Prioritaet gewinnt
        if ($priority === 'high') {
          $priorities[$keyword] = 'high';
        }
      }
    }

    // Bestehendes Verhalten: alphabetische Liste fuer Anzeige / Validierung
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
   * Analysiert fuer jedes Keyword, in wie vielen Seiten es vorkommt.
   */
  private function analyzeKeywords($keywords, $matchMode = 'phrase')
  {
    // Ergebnis-Struktur vorbereiten: fuer jedes Keyword einen Zaehler und eine Seitenliste
    $results = array();

    foreach ($keywords as $keyword) {
      $results[$keyword] = array(
        'count' => 0,
        'pages' => array() // hier speichern wir spaeter title + permalink + status
      );
    }

    // Alle relevanten Seiten (published + scheduled, ohne Drafts/Autosaves)
    // werden ueber die Hilfsfunktion geladen
    $pagesMeta = $this->loadPagesForKeywordAnalysis();

    foreach ($pagesMeta as $pageMeta) {
      if (!isset($pageMeta['key'])) {
        continue;
      }

      $key = $pageMeta['key'];

      // Seite ueber Bludit-API aufbauen, damit Titel, Permalink etc. sicher stimmen
      $page = buildPage($key);
      if (!($page instanceof Page)) {
        continue;
      }

      // Nur veroefentlichte bzw. optional geplante Beitraege werten
      $includeScheduled = ($this->getValue('includeScheduled') !== '0');
      $isPublished      = $page->published();
      $isScheduled      = $page->scheduled();

      if (!$isPublished && !($includeScheduled && $isScheduled)) {
        continue;
      }

      $title       = strtolower((string)$page->title());
      $content     = strtolower((string)$page->content());
      $description = strtolower((string)$page->description());

      // Tags als Klartext hinzunehmen
      $tagsText  = '';
      $tagsArray = $page->tags(true);
      if (is_array($tagsArray)) {
        $tagsText = strtolower(implode(' ', array_values($tagsArray)));
      }

      // Alles in einen grossen Text zusammenfassen
      $text = $title . ' ' . $description . ' ' . $content . ' ' . $tagsText;

      // Keyword-Suche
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

    // Erste Zeile mit PHP-Schutz entfernen, Rest ist JSON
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

      // Datum auslesen
      if (!isset($row['date'])) {
        continue;
      }

      $dateRaw = $row['date'];
      $timestamp = strtotime($dateRaw);
      if ($timestamp === false) {
        $timestamp = null;
      }

      // Felder fuer Status und Draft-Flag
      $statusField = isset($row['status']) ? (string)$row['status'] : '';
      $typeField   = isset($row['type']) ? (string)$row['type'] : '';
      $draftFlag   = isset($row['draft']) ? $row['draft'] : null;

      // Draft-Erkennung (wie im Kalender-Plugin)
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

      // Drafts komplett ignorieren
      if ($isDraft) {
        continue;
      }

      // Titel
      $title = isset($row['title']) ? (string)$row['title'] : (string)$key;

      // Autosave-Versionen ausfiltern (wie im Kalender-Plugin)
      if (
        strpos($title, '[Automatische Speicherung]') !== false
        || strpos($key, 'autosave') !== false
      ) {
        continue;
      }

      // Scheduled vs. published bestimmen (gleiches Prinzip wie Datei 1)
      $isExplicitScheduled = ($statusField === 'scheduled' || $typeField === 'scheduled');
      $isScheduled = $isExplicitScheduled
        || ($timestamp !== null && $timestamp >= $todayMidnight);

      $status = $isScheduled ? 'scheduled' : 'published';

      // Inhalt und weitere Felder fuer deine Analyse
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
        'status'      => $status // 'scheduled' oder 'published'
      );
    }

    return $result;
  }

  /**
   * Prueft, ob ein Keyword im Text vorkommt, basierend auf dem gewaehlten Modus.
   *
   * $mode:
   * - phrase: exakte Phrase
   * - all   : alle Woerter muessen vorkommen (AND)
   * - any   : mindestens ein Wort reicht (OR)
   */
  private function matchesKeyword($text, $keyword, $mode)
  {
    $text    = (string)$text;
    $keyword = trim((string)$keyword);

    if ($keyword === '') {
      return false;
    }

    // Sicherstellen, dass alles klein ist
    $text    = strtolower($text);
    $keyword = strtolower($keyword);

    // Exakte Phrase
    if ($mode === 'phrase') {
      return (strpos($text, $keyword) !== false);
    }

    // In Woerter splitten (einfach nach Leerzeichen)
    $words = preg_split('/\s+/', $keyword);
    $words = array_filter($words, function ($w) {
      return $w !== '';
    });

    if (empty($words)) {
      return false;
    }

    if ($mode === 'all') {
      // Alle Woerter muessen vorkommen (AND)
      foreach ($words as $word) {
        if (strpos($text, $word) === false) {
          return false;
        }
      }
      return true;
    }

    if ($mode === 'any') {
      // Mindestens ein Wort reicht (OR)
      foreach ($words as $word) {
        if (strpos($text, $word) !== false) {
          return true;
        }
      }
      return false;
    }

    // Fallback: wie phrase
    return (strpos($text, $keyword) !== false);
  }

  /**
   * Baut eine HTML-Tabelle mit den Analyseergebnissen inklusive Status
   * (Gap / Unterabgedeckt / Gut abgedeckt), einfacher Farbmarkierung
   * und Gruppierung nach Themenbereich.
   */
  private function renderResultsTable($results, $groups = array(), $orders = array(), $groupOrder = array(), $priorities = array())
  {
    if (empty($results)) {
      return '';
    }

    // Ergebnisse in eine Liste mit Gruppen-, Reihenfolge- und Prioritaetsinfo ueberfuehren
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

    // Sortierung:
    // - sortMode = input  -> Reihenfolge wie in der Textarea (Gruppen- und Keyword-Reihenfolge)
    // - sortMode = status -> bisheriges Verhalten (Gruppe alphabetisch, dann Treffer, dann Keyword)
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

    // Erste Runde: Status bestimmen und Gruppen-Statistiken aufbauen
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

      // Status bestimmen
      if ($count === 0) {
        $status   = 'Gap';
        $rowClass = 'kga-gap';
        $statKey  = 'gap';
      } elseif ($count < $goodThreshold) {
        $status   = 'Unterabgedeckt';
        $rowClass = 'kga-under';
        $statKey  = 'under';
      } else {
        $status   = 'Gut abgedeckt';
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

    // Wrapper fuer etwas Abstand zum Rest
    $html = '<hr/>';

    $html .= '<div class="kga-wrapper" style="margin-top:20px;">';

    $html .= '<h3 style="margin-bottom:10px;">Analyse</h3>';
    $html .= '<p style="margin-bottom:12px;"><strong>Legende:</strong> ';
    $html .= '<span class="kga-badge kga-badge-gap">Gap</span> ';
    $html .= '<span class="kga-badge kga-badge-under">Unterabgedeckt</span> ';
    $html .= '<span class="kga-badge kga-badge-good">Gut abgedeckt</span> ';
    $html .= '<span class="kga-badge kga-badge-prio">Prioritaet !</span>';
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
    $html .= '<th style="width:28%;">Keyword</th>';
    $html .= '<th style="width:8%;">Prio</th>';
    $html .= '<th style="width:15%;">Status</th>';
    $html .= '<th style="width:8%;">Treffer</th>';
    $html .= '<th>Beispiele</th>';
    $html .= '<th style="width:12%;">Aktion</th>';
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

      // Gruppen-Ueberschrift mit Zusammenfassung und Prozent-Badge
      if ($group !== $currentGroup) {
        $currentGroup = $group;

        $stats = isset($groupStats[$group]) ? $groupStats[$group] : array(
          'total' => 0,
          'gap'   => 0,
          'under' => 0,
          'good'  => 0
        );

        // Prozentuale Abdeckung: Anteil der Keywords, die als "Gut abgedeckt" gelten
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

        $summaryText = ' Keywords: ' . $stats['total'];
        $summaryText .= ' | Gaps: ' . $stats['gap'];
        $summaryText .= ' | Unterabgedeckt: ' . $stats['under'];
        $summaryText .= ' | Gut abgedeckt: ' . $stats['good'];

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

      // Beispiele
      if (!empty($pagesForKeyword)) {
        $titlesHtml = '<ul class="kga-examples">';
        // Maximal 5 Beispiele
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
        $titlesHtml = '<em style="color:#777;">Keine</em>';
      }

      // URL fuer "Beitrag anlegen"
      $createUrl = DOMAIN_ADMIN . 'new-content?kga_keyword=' . urlencode($keyword);

      // Prioritaetsanzeige
      if ($priority === 'high') {
        $prioHtml = '<span class="kga-badge kga-badge-prio">!</span>';
      } else {
        $prioHtml = '<span class="kga-badge" style="background-color:#f0f0f0;border-color:#d0d0d0;color:#888;">-</span>';
      }

      $trClass = trim($rowClass . ' ' . $priorityClass);

      // Keywordzeile
      $html .= '<tr class="' . $trClass . '">';
      $html .= '<td>' . htmlspecialchars($keyword, ENT_QUOTES, 'UTF-8') . '</td>';
      $html .= '<td>' . $prioHtml . '</td>';
      $html .= '<td>' . htmlspecialchars($status, ENT_QUOTES, 'UTF-8') . '</td>';
      $html .= '<td>' . $count . '</td>';
      $html .= '<td>' . $titlesHtml . '</td>';
      $html .= '<td><a href="' . $createUrl . '" class="kga-btn">Beitrag anlegen</a></td>';
      $html .= '</tr>';
    }

    $html .= '</tbody></table>';
    $html .= '</div>';

    return $html;
  }
}
