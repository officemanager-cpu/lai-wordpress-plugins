/*
 * LAI Site Tools: wide tables (adapted from the Area 53 Block theme).
 * Every table in the page content gets a box that scrolls sideways. Tables with five or more
 * columns also stack as one card per row on phones; each cell is labelled with its column heading.
 */
(function () {
  'use strict';

  function headings(table) {
    var row = table.tHead && table.tHead.rows[0];
    if (!row) row = table.querySelector('tr');
    if (!row) return [];
    var out = [];
    for (var i = 0; i < row.cells.length; i++) out.push(row.cells[i].textContent.trim());
    return row.cells[0] && row.cells[0].tagName === 'TH' ? out : [];
  }

  function label(table, names) {
    var bodies = table.tBodies;
    for (var b = 0; b < bodies.length; b++) {
      var rows = bodies[b].rows;
      for (var r = 0; r < rows.length; r++) {
        var cells = rows[r].cells;
        for (var c = 0; c < cells.length; c++) {
          if (names[c] && !cells[c].hasAttribute('data-label')) cells[c].setAttribute('data-label', names[c]);
        }
      }
    }
  }

  function prepare(table) {
    if (table.getAttribute('data-lai-table')) return;
    // Plugins with their own layout are left alone.
    if (table.closest('.laim, .lai-mu, .lai-gcf, .lai-meetings-list, .tsml-ui, #tsml')) return;
    table.setAttribute('data-lai-table', '1');

    var parent = table.parentNode;
    if (!parent.classList || !parent.classList.contains('lai-table-scroll')) {
      var box = document.createElement('div');
      box.className = 'lai-table-scroll';
      box.setAttribute('tabindex', '0');
      box.setAttribute('role', 'region');
      var cap = table.caption ? table.caption.textContent.trim() : '';
      box.setAttribute('aria-label', cap || 'Table');
      parent.insertBefore(box, table);
      box.appendChild(table);
    }

    var names = headings(table);
    if (names.length >= 5) {
      table.classList.add('lai-stack');
      label(table, names);
      if (window.MutationObserver) {
        new MutationObserver(function () { label(table, names); }).observe(table, { childList: true, subtree: true });
      }
    }
  }

  function run() {
    var tables = document.querySelectorAll('main table, .wp-block-post-content table');
    for (var i = 0; i < tables.length; i++) prepare(tables[i]);
  }

  if (document.readyState !== 'loading') run(); else document.addEventListener('DOMContentLoaded', run);
  window.addEventListener('load', run);
})();
