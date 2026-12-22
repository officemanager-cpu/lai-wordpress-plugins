<?php
/**
 * LAI Meeting Finder: in-person meetings near Lancaster from Area 53's public meeting list.
 *
 * - Read on the server (WP-Cron, twice a day, and whenever the settings are saved), never
 *   while a visitor waits, and never from the visitor's browser.
 * - Only the fields a meeting finder needs are kept; contact names, emails and phones are dropped.
 * - Kept separately from 12 Step Meeting List, so these meetings never reach LAI's own meeting
 *   list, printable list or Meeting Guide feed.
 * - If Area 53's list can't be read, the last good copy is used and the settings page says why.
 */

if (!defined('ABSPATH')) {
    exit;
}

define('LAIM_A53_DEFAULT_URL', 'https://area53aa.org/wp-json/tsml/meetings');
define('LAIM_A53_OPTION', 'laim_a53_meetings');     // last good list (within the radius)
define('LAIM_A53_STATUS', 'laim_a53_status');       // what happened on the last read
define('LAIM_A53_HOOK', 'laim_refresh_a53');
define('LAIM_HOME_LAT', 39.7137);                   // Lancaster, Ohio
define('LAIM_HOME_LNG', -82.5993);

/** "7:00", "07:00" and "07:00:00" all become "07:00". */
function laim_hhmm($t)
{
    return preg_match('/^(\d{1,2}):(\d{2})/', (string) $t, $x) ? sprintf('%02d:%s', (int) $x[1], $x[2]) : '';
}

function laim_miles($lat1, $lon1, $lat2, $lon2)
{
    $r = M_PI / 180;
    $dLat = ($lat2 - $lat1) * $r;
    $dLon = ($lon2 - $lon1) * $r;
    $a = sin($dLat / 2) ** 2 + cos($lat1 * $r) * cos($lat2 * $r) * sin($dLon / 2) ** 2;
    return 3958.8 * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/** The address the list is read from. A second, older TSML address is tried if the first fails. */
function laim_a53_urls($url)
{
    $urls = [$url];
    $parts = wp_parse_url($url);
    if (!empty($parts['host']) && strpos($url, '/wp-json/tsml/meetings') !== false) {
        $urls[] = 'https://' . $parts['host'] . '/wp-admin/admin-ajax.php?action=meetings';
    }
    return $urls;
}

/**
 * Turn one feed record (12 Step Meeting List or Meeting Guide format) into the finder's shape.
 * Returns a list, because the Meeting Guide format allows one record for several days.
 */
function laim_a53_normalize($m)
{
    if (!is_array($m) || empty($m['name']) || !isset($m['day']) || empty($m['time'])) {
        return [];
    }
    $att = isset($m['attendance_option']) ? (string) $m['attendance_option'] : '';
    if ($att === 'inactive' || $att === 'online') {
        return []; // in-person meetings only; online-only meetings have no place on a local map
    }
    $lat = isset($m['latitude']) ? (float) $m['latitude'] : 0.0;
    $lng = isset($m['longitude']) ? (float) $m['longitude'] : 0.0;
    if (!$lat || !$lng) {
        return [];
    }
    $time = laim_hhmm($m['time']);
    if ($time === '') {
        return [];
    }
    $addr = '';
    if (!empty($m['formatted_address'])) {
        $addr = (string) $m['formatted_address'];
    } else {
        $addr = implode(', ', array_filter([
            isset($m['address']) ? $m['address'] : '',
            isset($m['city']) ? $m['city'] : '',
            trim((isset($m['state']) ? $m['state'] : '') . ' ' . (isset($m['postal_code']) ? $m['postal_code'] : '')),
        ]));
    }
    $city = isset($m['city']) ? (string) $m['city'] : '';
    if ($city === '' && preg_match('/(?:^|, )([^,]+), [A-Z]{2}(?: \d{5}(?:-\d{4})?)?(?:, (?:USA|United States))?$/', $addr, $cm)) {
        $city = $cm[1];
    }
    $types = isset($m['types']) && is_array($m['types']) ? array_values(array_map('strval', $m['types'])) : [];
    $url = isset($m['url']) ? esc_url_raw((string) $m['url'], ['https', 'http']) : '';
    $row = [
        'name' => wp_strip_all_tags((string) $m['name']),
        'slug' => isset($m['slug']) ? sanitize_title((string) $m['slug']) : '',
        'time' => $time,
        'end_time' => isset($m['end_time']) ? laim_hhmm($m['end_time']) : '',
        'attendance_option' => $att === 'hybrid' ? 'hybrid' : 'in_person',
        'types' => $types,
        'location' => isset($m['location']) ? wp_strip_all_tags((string) $m['location']) : '',
        'formatted_address' => wp_strip_all_tags($addr),
        'city' => wp_strip_all_tags($city),
        'group' => isset($m['group']) ? wp_strip_all_tags((string) $m['group']) : '',
        'notes' => isset($m['notes']) ? wp_strip_all_tags((string) $m['notes']) : '',
        'location_notes' => isset($m['location_notes']) ? wp_strip_all_tags((string) $m['location_notes']) : '',
        'latitude' => round($lat, 6),
        'longitude' => round($lng, 6),
        'url' => $url,
        'src' => 'a53',
    ];
    if ($att === 'hybrid') {
        foreach (['conference_url', 'conference_url_notes', 'conference_phone', 'conference_phone_notes'] as $k) {
            if (!empty($m[$k])) {
                $row[$k] = wp_strip_all_tags((string) $m[$k]);
            }
        }
    }
    $row = array_filter($row, function ($v) { return $v !== '' && $v !== []; });
    $days = is_array($m['day']) ? $m['day'] : [$m['day']];
    $base = isset($m['id']) ? (string) $m['id'] : substr(md5($row['name'] . $addr . $time), 0, 10);
    $out = [];
    foreach ($days as $d) {
        if (!is_numeric($d) || (int) $d < 0 || (int) $d > 6) {
            continue;
        }
        $out[] = $row + ['id' => 'a53-' . preg_replace('/[^a-z0-9]/i', '', $base) . (count($days) > 1 ? '-' . (int) $d : ''), 'day' => (int) $d];
    }
    return $out;
}

/** Read Area 53's list now. Keeps the last good copy if anything goes wrong. */
function laim_refresh_external()
{
    $s = laim_settings();
    if (!$s['a53']) {
        return;
    }
    $error = '';
    $data = null;
    foreach (laim_a53_urls($s['a53_url']) as $url) {
        $res = wp_remote_get($url, ['timeout' => 25, 'user-agent' => 'LAI Meeting Finder/' . LAIM_VERSION . '; ' . home_url('/'), 'headers' => ['Accept' => 'application/json']]);
        if (is_wp_error($res)) {
            $error = $res->get_error_message();
            continue;
        }
        $code = wp_remote_retrieve_response_code($res);
        $body = json_decode(wp_remote_retrieve_body($res), true);
        if ($code !== 200) {
            $error = 'Area 53 answered ' . $code . (is_array($body) && !empty($body['code']) ? ' (' . sanitize_text_field($body['code']) . ')' : '');
            continue;
        }
        if (!is_array($body) || ($body && !isset($body[0]))) {
            $error = 'Area 53 sent something that is not a meeting list';
            continue;
        }
        $data = $body;
        break;
    }

    $status = ['time' => time(), 'ok' => false, 'error' => $error];
    if ($data !== null) {
        $kept = [];
        $total = 0;
        foreach ($data as $m) {
            foreach (laim_a53_normalize($m) as $row) {
                $total++;
                if (laim_miles(LAIM_HOME_LAT, LAIM_HOME_LNG, $row['latitude'], $row['longitude']) <= $s['a53_miles']) {
                    $kept[] = $row;
                }
            }
        }
        update_option(LAIM_A53_OPTION, ['time' => time(), 'miles' => $s['a53_miles'], 'meetings' => $kept], false);
        $status = ['time' => time(), 'ok' => true, 'total' => $total, 'kept' => count($kept), 'error' => ''];
    }
    update_option(LAIM_A53_STATUS, $status, false);
}
add_action(LAIM_A53_HOOK, 'laim_refresh_external');

/** Twice a day while switched on; stops when switched off or the plugin is deactivated. */
add_action('init', function () {
    $on = laim_settings()['a53'];
    $next = wp_next_scheduled(LAIM_A53_HOOK);
    if ($on && !$next) {
        wp_schedule_event(time() + 60, 'twicedaily', LAIM_A53_HOOK);
    } elseif (!$on && $next) {
        wp_clear_scheduled_hook(LAIM_A53_HOOK);
    }
});
register_deactivation_hook(dirname(__DIR__) . '/lai-meeting-finder.php', function () {
    wp_clear_scheduled_hook(LAIM_A53_HOOK);
});

/** Saving the settings reads the list again straight away. */
add_action('load-settings_page_laim', function () {
    if (!empty($_GET['settings-updated']) && current_user_can('manage_options')) { // phpcs:ignore WordPress.Security.NonceVerification
        laim_refresh_external();
    }
});

/**
 * The Area 53 meetings to add to the page: within the current radius, and not already
 * listed by LAI (same day and start time at the same place, or the same name).
 */
function laim_external_for_page($lai_meetings)
{
    $s = laim_settings();
    if (!$s['a53']) {
        return [];
    }
    $saved = get_option(LAIM_A53_OPTION);
    if (!is_array($saved) || empty($saved['meetings'])) {
        return []; // not read yet: the scheduled read (a minute after switching on) fills this in
    }
    $norm = function ($n) { return preg_replace('/[^a-z0-9]/', '', strtolower(preg_replace('/\b(the|group|aa|a\.a\.)\b/i', '', (string) $n))); };
    $index = [];
    foreach ((array) $lai_meetings as $m) {
        if (!isset($m['day'], $m['time'])) {
            continue;
        }
        $index[(int) $m['day'] . '|' . laim_hhmm($m['time'])][] = $m;
    }
    $out = [];
    foreach ($saved['meetings'] as $x) {
        if (laim_miles(LAIM_HOME_LAT, LAIM_HOME_LNG, $x['latitude'], $x['longitude']) > $s['a53_miles']) {
            continue;
        }
        $dupe = false;
        foreach (isset($index[$x['day'] . '|' . $x['time']]) ? $index[$x['day'] . '|' . $x['time']] : [] as $m) {
            $near = !empty($m['latitude']) && !empty($m['longitude']) && laim_miles((float) $m['latitude'], (float) $m['longitude'], $x['latitude'], $x['longitude']) < 0.25;
            if ($near || ($norm($m['name']) !== '' && $norm($m['name']) === $norm($x['name']))) {
                $dupe = true;
                break;
            }
        }
        if (!$dupe) {
            $out[] = $x;
        }
    }
    return $out;
}

/** One line for the settings page. */
function laim_external_status_text()
{
    $s = laim_settings();
    if (!$s['a53']) {
        return 'Switched off.';
    }
    $st = get_option(LAIM_A53_STATUS);
    $saved = get_option(LAIM_A53_OPTION);
    if (!is_array($st)) {
        return 'Not read yet.';
    }
    $when = wp_date('M j, g:i a', $st['time']);
    if (!empty($st['ok'])) {
        $p = laim_get_payload();
        $shown = count(laim_external_for_page($p ? $p['meetings'] : []));
        return sprintf('Last read %s: %d Area 53 meetings, %d within %d miles, %d shown after skipping meetings LAI already lists.', $when, $st['total'], $st['kept'], $s['a53_miles'], $shown);
    }
    $old = is_array($saved) && !empty($saved['time']) ? ' Still showing the copy from ' . wp_date('M j', $saved['time']) . '.' : ' No Area 53 meetings are shown until it can be read.';
    return sprintf('Could not read Area 53\'s list on %s (%s).%s', $when, $st['error'] ?: 'no answer', $old);
}
