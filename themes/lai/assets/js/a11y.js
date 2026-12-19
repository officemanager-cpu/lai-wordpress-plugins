/*
 * LAI Accessibility panel: open and close it, and save the visitor's choices.
 * The choices are applied by window.laiA11y (printed early in the page head by
 * functions.php) and kept in this browser only (localStorage). No cookies.
 * Adapted from the Area 53 Block theme's header tools.
 */
(function () {
  'use strict';
  var api = window.laiA11y;
  var wrap = document.querySelector('.lai-a11y');
  if (!api || !wrap) return;
  var btn = wrap.querySelector('.lai-a11y-toggle');
  var panel = wrap.querySelector('.lai-a11y-panel');
  if (!btn || !panel) return;

  function sync() {
    var p = api.read();
    var opts = wrap.querySelectorAll('[data-lai-opt]');
    for (var i = 0; i < opts.length; i++) opts[i].checked = !!p[opts[i].getAttribute('data-lai-opt')];
    var s = p.scheme === 'light' || p.scheme === 'dark' ? p.scheme : 'auto';
    var radios = wrap.querySelectorAll('[data-lai-scheme]');
    for (var j = 0; j < radios.length; j++) radios[j].checked = radios[j].value === s;
  }

  function save(p) { api.write(p); api.apply(p); sync(); }

  function onDocDown(e) { if (!wrap.contains(e.target)) close(false); }
  function onKey(e) { if (e.key === 'Escape' || e.key === 'Esc') { e.preventDefault(); close(true); } }

  function open() {
    sync();
    panel.hidden = false;
    btn.setAttribute('aria-expanded', 'true');
    var first = panel.querySelector('input');
    if (first) first.focus();
    document.addEventListener('mousedown', onDocDown, true);
    document.addEventListener('touchstart', onDocDown, true);
    document.addEventListener('keydown', onKey, true);
  }

  function close(returnFocus) {
    if (panel.hidden) return;
    panel.hidden = true;
    btn.setAttribute('aria-expanded', 'false');
    document.removeEventListener('mousedown', onDocDown, true);
    document.removeEventListener('touchstart', onDocDown, true);
    document.removeEventListener('keydown', onKey, true);
    if (returnFocus) btn.focus();
  }

  btn.addEventListener('click', function () { if (panel.hidden) open(); else close(true); });

  wrap.addEventListener('change', function (e) {
    var t = e.target, p = api.read();
    if (t.hasAttribute('data-lai-opt')) p[t.getAttribute('data-lai-opt')] = t.checked;
    else if (t.hasAttribute('data-lai-scheme')) p.scheme = t.value;
    else return;
    save(p);
  });

  var reset = wrap.querySelector('[data-lai-reset]');
  if (reset) reset.addEventListener('click', function () { save({}); });
  var done = wrap.querySelector('[data-lai-close]');
  if (done) done.addEventListener('click', function () { close(true); });

  // Close when keyboard focus moves out of the panel.
  wrap.addEventListener('focusout', function (e) {
    if (!panel.hidden && e.relatedTarget && !wrap.contains(e.relatedTarget)) close(false);
  });

  sync();
})();
