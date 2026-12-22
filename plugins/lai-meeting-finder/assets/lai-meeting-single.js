/* LAI Meeting Finder: one meeting's own page. Adapted from Area 53 Meeting Finder 0.7.1. Vanilla JS, no dependencies.
   The page is complete without this file. It adds: a fresh "Next: ..." line, the map,
   Add to calendar, Copy link, Print, and "All meetings" going back to the visitor's own search.
   Text is only ever placed with textContent (never innerHTML). */
(function () {
  'use strict';

  var root = document.getElementById('laim-main');
  if (!root || !root.classList.contains('laims')) return;

  var DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var day = parseInt(root.getAttribute('data-day'), 10);
  var time = root.getAttribute('data-time') || '';
  var end = root.getAttribute('data-end') || '';
  var tz = root.getAttribute('data-tz') || '';
  var name = root.getAttribute('data-name') || '';
  var where = root.getAttribute('data-where') || '';

  function mins(t) { var p = String(t || '0:0').split(':'); return (+p[0]) * 60 + (+p[1] || 0); }
  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function fmtTime(t) {
    var p = String(t).split(':'), h = +p[0], m = p[1] || '00';
    if (h === 0 && m === '00') return 'Midnight';
    if (h === 12 && m === '00') return 'Noon';
    return ((h % 12) || 12) + ':' + m + ' ' + (h < 12 ? 'AM' : 'PM');
  }
  // the date and time right now in the site's time zone
  function nowIn(zone) {
    try {
      var parts = new Intl.DateTimeFormat('en-US', { timeZone: zone, weekday: 'long', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false }).formatToParts(new Date());
      var o = {}; parts.forEach(function (p) { o[p.type] = p.value; });
      return { day: DAYS.indexOf(o.weekday), minutes: (+o.hour % 24) * 60 + (+o.minute), y: +o.year, m: +o.month, d: +o.day };
    } catch (e) {
      var d = new Date();
      return { day: d.getDay(), minutes: d.getHours() * 60 + d.getMinutes(), y: d.getFullYear(), m: d.getMonth() + 1, d: d.getDate() };
    }
  }
  // days until the next time this meeting starts (0 = later today), and whether it is on now
  function upcoming() {
    var now = nowIn(tz), start = mins(time), stop = end ? mins(end) : start + 60;
    if (stop <= start) stop += 1440;
    var ahead = (day - now.day + 7) % 7;
    if (ahead === 0 && now.minutes >= start && now.minutes < stop) return { now: now, ahead: 0, on: true };
    if (ahead === 0 && now.minutes >= stop) ahead = 7;
    return { now: now, ahead: ahead, on: false };
  }

  // "Next: today at 5:45 PM", worked out again here in case the page was stored for a while
  if (!isNaN(day) && time) {
    var u = upcoming(), text;
    if (u.on) text = end ? 'Happening now, until ' + fmtTime(end) : 'Happening now';
    else if (u.ahead === 0) text = 'Next: today at ' + fmtTime(time);
    else if (u.ahead === 1) text = 'Next: tomorrow at ' + fmtTime(time);
    else text = 'Next: ' + DAYS[day] + ' at ' + fmtTime(time);
    Array.prototype.forEach.call(root.querySelectorAll('[data-laims-next]'), function (el) { el.textContent = text; });
  }

  // "All meetings" goes back to the visitor's own search (their filters are in that address)
  var back = root.querySelector('[data-laims-back]');
  var meetingsUrl = root.getAttribute('data-meetings') || '';
  if (back && meetingsUrl && document.referrer) {
    try {
      var ref = new URL(document.referrer), list = new URL(meetingsUrl, location.href);
      if (ref.origin === location.origin && ref.pathname === list.pathname && ref.search) back.href = ref.href;
    } catch (e) { /* keep the plain link */ }
  }

  // Add to calendar, Copy link, Print
  var tools = root.querySelector('[data-laims-tools]');
  var status = root.querySelector('[data-laims-status]');
  function say(msg) { if (status) { status.textContent = ''; window.setTimeout(function () { status.textContent = msg; }, 50); } }
  function icsText(s) { return String(s).replace(/\\/g, '\\\\').replace(/;/g, '\\;').replace(/,/g, '\\,').replace(/\r?\n/g, '\\n'); }

  if (tools) {
    tools.hidden = false;
    var ics = tools.querySelector('[data-laims-ics]');
    if (ics && (isNaN(day) || !time || !window.Blob || !window.URL || !URL.createObjectURL)) ics.hidden = true;
    if (ics) ics.addEventListener('click', function () {
      var up = upcoming();
      // the first date: the next time it starts (today if it is on now)
      var first = new Date(Date.UTC(up.now.y, up.now.m - 1, up.now.d + up.ahead));
      var ymd = first.getUTCFullYear() + pad(first.getUTCMonth() + 1) + pad(first.getUTCDate());
      var start = mins(time), stop = end ? mins(end) : start + 60;
      var endDate = first;
      if (stop <= start) { endDate = new Date(first.getTime() + 86400000); }
      var ymdEnd = endDate.getUTCFullYear() + pad(endDate.getUTCMonth() + 1) + pad(endDate.getUTCDate());
      var hm = function (t) { return pad(Math.floor((t % 1440) / 60)) + pad(t % 60) + '00'; };
      var stamp = new Date().toISOString().replace(/[-:]/g, '').replace(/\.\d+Z$/, 'Z');
      var zone = tz ? ';TZID=' + tz : '';
      var lines = [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Lancaster Area Intergroup//Meeting Finder//EN', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
        'UID:laim-' + (location.pathname.replace(/[^a-z0-9]+/gi, '-')) + '@' + location.hostname,
        'DTSTAMP:' + stamp,
        'DTSTART' + zone + ':' + ymd + 'T' + hm(start),
        'DTEND' + zone + ':' + ymdEnd + 'T' + hm(stop),
        'RRULE:FREQ=WEEKLY',
        'SUMMARY:' + icsText(name),
        'LOCATION:' + icsText(where),
        'URL:' + location.origin + location.pathname,
        'END:VEVENT', 'END:VCALENDAR'
      ];
      var url = URL.createObjectURL(new Blob([lines.join('\r\n') + '\r\n'], { type: 'text/calendar;charset=utf-8' }));
      var a = document.createElement('a');
      a.href = url; a.download = (location.pathname.replace(/^\/+|\/+$/g, '').split('/').pop() || 'meeting') + '.ics';
      document.body.appendChild(a); a.click(); a.remove();
      window.setTimeout(function () { URL.revokeObjectURL(url); }, 2000);
      say('Calendar file saved. Open it to add this meeting to your calendar.');
    });

    var copy = tools.querySelector('[data-laims-copy]');
    if (copy && !(navigator.clipboard && navigator.clipboard.writeText)) copy.hidden = true;
    if (copy) copy.addEventListener('click', function () {
      navigator.clipboard.writeText(location.origin + location.pathname).then(function () { say('Link copied.'); }, function () { say('The link could not be copied. You can copy it from the address bar.'); });
    });

    var print = tools.querySelector('[data-laims-print]');
    if (print) print.addEventListener('click', function () { window.print(); });
  }

  // Map: MapLibre is only downloaded when the map box comes near the screen
  var box = root.querySelector('[data-laims-map]');
  if (box && box.getAttribute('data-js') && box.getAttribute('data-style')) {
    box.hidden = false;
    var started = false;
    // Dark or light: the theme's own Light / Dark choice first (it marks <html>), then the device
    var docEl = document.documentElement;
    var isDark = function () {
      // the LAI theme marks <html> with lai-is-dark, and shows its Light / Dark choice as [data-lai-scheme]
      if (docEl.classList.contains('lai-is-dark')) return true;
      if (document.querySelector('[data-lai-scheme]')) return false;
      return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches);
    };
    var styleFor = function (dark) { return (dark && box.getAttribute('data-style-dark')) || box.getAttribute('data-style'); };
    var draw = function () {
      if (!window.maplibregl) { box.hidden = true; return; }
      try {
        var lat = parseFloat(box.getAttribute('data-lat')), lng = parseFloat(box.getAttribute('data-lng'));
        var shownDark = isDark();
        var map = new window.maplibregl.Map({
          container: box,
          style: styleFor(shownDark),
          center: [lng, lat], zoom: 14.5, cooperativeGestures: true,
          attributionControl: { compact: true }
        });
        map.addControl(new window.maplibregl.NavigationControl({ showCompass: false }), 'top-right');
        // the pin's shape sits inside the marker, because MapLibre moves the marker itself with a transform
        var pin = document.createElement('div'); pin.className = 'laims-pin';
        pin.appendChild(document.createElement('span'));
        new window.maplibregl.Marker({ element: pin, anchor: 'bottom' }).setLngLat([lng, lat]).addTo(map);
        // follow the visitor when they switch Light / Dark after the map is drawn
        var follow = function () {
          var dark = isDark();
          if (dark === shownDark) return;
          shownDark = dark;
          try { map.setStyle(styleFor(dark)); } catch (e) { /* keep the map as it is */ }
        };
        if (window.MutationObserver) new MutationObserver(follow).observe(docEl, { attributes: true, attributeFilter: ['class'] });
        if (window.matchMedia) {
          var mq = window.matchMedia('(prefers-color-scheme: dark)');
          if (mq.addEventListener) mq.addEventListener('change', follow);
        }
        map.on('error', function () { /* the address and directions links are still on the page */ });
      } catch (e) { box.hidden = true; }
    };
    var load = function () {
      if (started) return; started = true;
      if (box.getAttribute('data-css')) {
        var l = document.createElement('link'); l.rel = 'stylesheet'; l.href = box.getAttribute('data-css'); document.head.appendChild(l);
      }
      if (window.maplibregl) { draw(); return; }
      var s = document.createElement('script'); s.src = box.getAttribute('data-js'); s.async = true;
      s.onload = draw; s.onerror = function () { box.hidden = true; };
      document.head.appendChild(s);
    };
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        if (entries.some(function (en) { return en.isIntersecting; })) { io.disconnect(); load(); }
      }, { rootMargin: '300px' });
      io.observe(box);
    } else { load(); }
  }
})();
