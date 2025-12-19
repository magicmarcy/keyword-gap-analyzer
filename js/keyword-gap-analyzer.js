(function () {
  document.addEventListener('DOMContentLoaded', function () {
    handleKeywordPrefill();
    handleImportExport();
  });

  function handleKeywordPrefill() {
    if (window.location.pathname.indexOf('new-content') === -1) {
      return;
    }

    var params = new URLSearchParams(window.location.search || '');
    if (!params.has('kga_keyword')) {
      return;
    }

    var keyword = params.get('kga_keyword') || '';
    var tokens = (keyword || '').split(/\s+/).filter(function (p) {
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
  }

  function handleImportExport() {
    var exportBtn = document.getElementById('kgaExportBtn');
    var importBtn = document.getElementById('kgaImportBtn');
    var importFile = document.getElementById('kgaImportFile');
    var textarea = document.getElementById('rawKeywords');
    var importAlert = importFile ? importFile.getAttribute('data-import-alert') || '' : '';

    if (exportBtn && textarea) {
      exportBtn.addEventListener('click', function () {
        var content = textarea.value || '';
        var blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
        var url = URL.createObjectURL(blob);

        var a = document.createElement('a');
        a.href = url;

        var date = new Date();
        var y = date.getFullYear();
        var m = ('0' + (date.getMonth() + 1)).slice(-2);
        var d = ('0' + date.getDate()).slice(-2);

        a.download = 'keyword-gap-config-' + y + '-' + m + '-' + d + '.txt';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(url);
      });
    }

    if (importBtn && importFile && textarea) {
      importBtn.addEventListener('click', function () {
        importFile.click();
      });

      importFile.addEventListener('change', function (e) {
        var file = e.target.files && e.target.files[0] ? e.target.files[0] : null;
        if (!file) {
          return;
        }

        var reader = new FileReader();
        reader.onload = function (evt) {
          var text = evt.target.result || '';
          textarea.value = text;
          if (importAlert) {
            alert(importAlert);
          }
        };
        reader.readAsText(file, 'UTF-8');
      });
    }
  }
})();
