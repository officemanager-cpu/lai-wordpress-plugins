<?php
/**
 * LAI Meeting Finder: the data for one meeting's own page (templates/meeting-single.php).
 * Adapted from Area 53 Meeting Finder 0.7.1 (Area 53 web team), GPL-2.0-or-later.
 *
 * Everything here reads the same public list the finder uses (laim_get_payload), which never
 * holds contact details. Only meetings on LAI's own list have a page here; Area 53 listings
 * keep their page on area53aa.org.
 */

if (!defined('ABSPATH')) {
    exit;
}

function laim_weekdays()
{
    return ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
}

/** One meeting's row from the payload, by post ID. */
function laim_single_find($id)
{
    $payload = laim_get_payload();
    if (!$payload || empty($payload['meetings'])) {
        return null;
    }
    foreach ($payload['meetings'] as $m) {
        if (isset($m['id']) && (int) $m['id'] === (int) $id) {
            return $m;
        }
    }
    return null;
}

/** "17:45" becomes "5:45 PM" (Noon and Midnight by name, like the finder). */
function laim_fmt_time($t)
{
    if (!is_string($t) || !preg_match('/^(\d{1,2}):(\d{2})/', $t, $x)) {
        return '';
    }
    $h = (int) $x[1];
    $min = $x[2];
    if ($h === 0 && $min === '00') {
        return 'Midnight';
    }
    if ($h === 12 && $min === '00') {
        return 'Noon';
    }
    return (($h % 12) ?: 12) . ':' . $min . ' ' . ($h < 12 ? 'AM' : 'PM');
}

/** "8:00 to 9:00 AM", "11:30 AM to 12:30 PM", or the start time alone when there is no end time. */
function laim_time_range($start, $end)
{
    $a = laim_fmt_time($start);
    $b = laim_fmt_time($end);
    if ($a === '' || $b === '') {
        return $a;
    }
    $sa = substr($a, -3);
    if (($sa === ' AM' || $sa === ' PM') && $sa === substr($b, -3)) {
        $a = substr($a, 0, -3);
    }
    return $a . ' to ' . $b;
}

/** "Sundays, 8:00 to 9:00 AM" or "Sundays at 5:45 PM". */
function laim_single_when($m)
{
    $days = laim_weekdays();
    $day = isset($days[(int) $m['day']]) ? $days[(int) $m['day']] . 's' : '';
    $range = laim_time_range($m['time'], isset($m['end_time']) ? $m['end_time'] : '');
    return !empty($m['end_time']) ? $day . ', ' . $range : $day . ' at ' . $range;
}

function laim_minutes($t)
{
    return preg_match('/^(\d{1,2}):(\d{2})/', (string) $t, $x) ? ((int) $x[1]) * 60 + (int) $x[2] : 0;
}

/**
 * "Next: today at 5:45 PM", worked out in the site's time zone. The page's script works it
 * out again in the browser, so a stored copy of the page never shows an old answer for long.
 */
function laim_single_next($m, $tz_name)
{
    try {
        $now = new DateTimeImmutable('now', new DateTimeZone($tz_name ?: 'UTC'));
    } catch (Exception $e) {
        return '';
    }
    $days = laim_weekdays();
    $today = (int) $now->format('w');
    $mins = (int) $now->format('G') * 60 + (int) $now->format('i');
    $start = laim_minutes($m['time']);
    $end = !empty($m['end_time']) ? laim_minutes($m['end_time']) : $start + 60;
    if ($end <= $start) {
        $end += 1440;
    }
    $ahead = ((int) $m['day'] - $today + 7) % 7;
    if ($ahead === 0 && $mins >= $start && $mins < $end) {
        return !empty($m['end_time']) ? 'Happening now, until ' . laim_fmt_time($m['end_time']) : 'Happening now';
    }
    if ($ahead === 0 && $mins >= $end) {
        $ahead = 7;
    }
    $at = laim_fmt_time($m['time']);
    if ($ahead === 0) {
        return 'Next: today at ' . $at;
    }
    if ($ahead === 1) {
        return 'Next: tomorrow at ' . $at;
    }
    return 'Next: ' . $days[(int) $m['day']] . ' at ' . $at;
}

/**
 * Short plain-language notes for the meeting types that most need one.
 * Open and Closed paraphrase A.A.'s "The Difference Between Open and Closed A.A. Meetings".
 * Filter laim_type_notes to change the wording, or return [] to show the type names alone.
 */
function laim_type_notes()
{
    return (array) apply_filters('laim_type_notes', [
        'O' => 'Anyone interested in A.A.\'s program of recovery from alcoholism is welcome. Nonalcoholics may attend as observers.',
        'C' => 'For A.A. members, or anyone who has a drinking problem and a desire to stop drinking.',
        'X' => 'The meeting space can be reached by wheelchair.',
    ]);
}

/** The address without the country, as [street, rest]. */
function laim_addr_lines($m)
{
    $addr = !empty($m['formatted_address']) ? $m['formatted_address'] : (isset($m['address']) ? $m['address'] : '');
    $addr = trim(preg_replace('/,\s*(USA|United States)$/', '', (string) $addr));
    if ($addr === '') {
        return ['', '', ''];
    }
    $parts = explode(',', $addr, 2);
    return [trim($parts[0]), isset($parts[1]) ? trim($parts[1]) : '', $addr];
}

/** A meeting's own page address, only when it is on this site. */
function laim_single_link($m)
{
    $url = !empty($m['url']) ? $m['url'] : '';
    if ($url === '' || wp_parse_url($url, PHP_URL_HOST) !== wp_parse_url(home_url(), PHP_URL_HOST)) {
        return '';
    }
    return $url;
}

/** A card for another meeting: name, when, a short line of types, and its page. */
function laim_single_card($m, $types, $with_day = true)
{
    $days = laim_weekdays();
    $labels = [];
    foreach (isset($m['types']) ? (array) $m['types'] : [] as $t) {
        if (!in_array($t, ['ONL', 'TC', 'EN'], true) && isset($types[$t])) {
            $labels[] = $types[$t];
        }
    }
    $range = laim_time_range($m['time'], isset($m['end_time']) ? $m['end_time'] : '');
    return [
        'name' => isset($m['name']) ? $m['name'] : '',
        'url' => laim_single_link($m),
        'when' => $with_day ? laim_single_when($m) : $days[(int) $m['day']] . ', ' . $range,
        'types' => implode(' · ', array_slice($labels, 0, 4)),
        'location' => isset($m['location']) ? $m['location'] : '',
    ];
}

/**
 * Everything the single meeting template shows, already worked out. Null when the meeting is
 * not in the public list (then the old page is used).
 */
function laim_single_view($post_id)
{
    $m = laim_single_find($post_id);
    if (!$m) {
        return null;
    }
    $payload = laim_get_payload();
    $types = isset($payload['types']) ? (array) $payload['types'] : [];
    $days = laim_weekdays();
    $att = isset($m['attendance_option']) ? $m['attendance_option'] : '';
    $in_person = $att !== 'online';
    list($street, $rest, $addr) = laim_addr_lines($m);

    // type chips, and notes for the few types that have one
    $notes = laim_type_notes();
    $chips = [];
    $noted = [];
    foreach (isset($m['types']) ? (array) $m['types'] : [] as $t) {
        if (in_array($t, ['ONL', 'TC'], true) || !isset($types[$t])) {
            continue;
        }
        if (isset($notes[$t]) && $notes[$t] !== '') {
            $noted[] = ['label' => $types[$t], 'note' => $notes[$t]];
        } else {
            $chips[] = $types[$t];
        }
    }

    // the same group on other days: same name at the same address
    $same_group = [];
    $same_place = [];
    $near = [];
    $name_key = strtolower(trim((string) $m['name']));
    $has_point = $in_person && !empty($m['latitude']) && !empty($m['longitude']);
    foreach ($payload['meetings'] as $o) {
        if ((int) $o['id'] === (int) $m['id'] || (isset($o['attendance_option']) && $o['attendance_option'] === 'inactive')) {
            continue;
        }
        $o_addr = isset($o['formatted_address']) ? $o['formatted_address'] : '';
        $here = $addr !== '' && $in_person && $o_addr === (isset($m['formatted_address']) ? $m['formatted_address'] : '');
        if ($here && strtolower(trim((string) $o['name'])) === $name_key) {
            $same_group[] = $o;
        } elseif ($here) {
            $same_place[] = $o;
        } elseif ($has_point && (int) $o['day'] === (int) $m['day'] && !empty($o['latitude']) && !empty($o['longitude'])
            && isset($o['attendance_option']) && in_array($o['attendance_option'], ['in_person', 'hybrid'], true)) {
            $d = laim_miles((float) $m['latitude'], (float) $m['longitude'], (float) $o['latitude'], (float) $o['longitude']);
            if ($d <= 10) {
                $o['_miles'] = $d;
                $near[] = $o;
            }
        }
    }
    $by_time = function ($a, $b) {
        return [(int) $a['day'], laim_minutes($a['time'])] <=> [(int) $b['day'], laim_minutes($b['time'])];
    };

    // the week: this meeting and the same group's other days, as tabs
    $week = [];
    if ($same_group) {
        $all = array_merge([$m], $same_group);
        usort($all, $by_time);
        foreach ($all as $o) {
            $sub = [];
            foreach (isset($o['types']) ? (array) $o['types'] : [] as $t) {
                if (!in_array($t, ['O', 'C', 'X', 'XB', 'EN', 'ONL', 'TC'], true) && isset($types[$t])) {
                    $sub[] = $types[$t];
                }
            }
            $week[] = [
                'day' => $days[(int) $o['day']],
                'short' => substr($days[(int) $o['day']], 0, 3),
                'time' => laim_fmt_time($o['time']),
                'types' => implode(' · ', array_slice($sub, 0, 2)),
                'notes' => isset($o['notes']) ? wp_strip_all_tags(html_entity_decode((string) $o['notes'], ENT_QUOTES)) : '',
                'url' => laim_single_link($o),
                'current' => (int) $o['id'] === (int) $m['id'],
            ];
        }
    }

    // other meetings at this place: the same day first, at most four cards
    usort($same_place, $by_time);
    $place_cards = [];
    $same_day = array_values(array_filter($same_place, function ($o) use ($m) {
        return (int) $o['day'] === (int) $m['day'];
    }));
    $pick = $same_day ? $same_day : $same_place;
    foreach (array_slice($pick, 0, 4) as $o) {
        $place_cards[] = laim_single_card($o, $types);
    }

    usort($near, function ($a, $b) {
        return $a['_miles'] <=> $b['_miles'];
    });
    $near_cards = [];
    foreach (array_slice($near, 0, 3) as $o) {
        $card = laim_single_card($o, $types, false);
        $card['miles'] = $o['_miles'] < 0.1 ? 'Nearby' : number_format($o['_miles'], 1) . ' miles away';
        $card['att'] = $o['attendance_option'] === 'hybrid' ? 'In person + online' : 'In person';
        $near_cards[] = $card;
    }

    $meetings_url = function_exists('tsml_meetings_url') ? tsml_meetings_url() : home_url('/meetings/');
    $join = '';
    if (($att === 'online' || $att === 'hybrid') && !empty($m['conference_url'])
        && in_array(wp_parse_url($m['conference_url'], PHP_URL_SCHEME), ['http', 'https'], true)) {
        $join = $m['conference_url'];
    }
    $own_change = !empty($m['feedback_url']) && in_array(wp_parse_url($m['feedback_url'], PHP_URL_SCHEME), ['http', 'https'], true) ? $m['feedback_url'] : '';
    $att_labels = ['in_person' => 'In person', 'hybrid' => 'In person + online', 'online' => 'Online'];
    $tz = !empty($payload['timezone']) ? $payload['timezone'] : wp_timezone_string();
    // the town: the list's own city when it has one, else the part of the address before the state
    $town = !empty($m['city']) ? (string) $m['city'] : '';
    if ($town === '' && $rest !== '') {
        $bits = array_map('trim', explode(',', $rest));
        $town = count($bits) > 1 ? $bits[0] : $street;
    }

    return [
        'id' => (int) $m['id'],
        'name' => (string) $m['name'],
        'when' => laim_single_when($m),
        'day_name' => $days[(int) $m['day']],
        'next' => laim_single_next($m, $tz),
        'tz' => $tz,
        'day' => (int) $m['day'],
        'time' => (string) $m['time'],
        'end_time' => isset($m['end_time']) ? (string) $m['end_time'] : '',
        'att' => isset($att_labels[$att]) ? $att_labels[$att] : '',
        'in_person' => $in_person && $addr !== '',
        'online' => $att === 'online',
        'noted' => $noted,
        'chips' => $chips,
        'notes' => isset($m['notes']) ? wp_strip_all_tags(html_entity_decode((string) $m['notes'], ENT_QUOTES)) : '',
        'location' => isset($m['location']) ? (string) $m['location'] : '',
        'street' => $street,
        'rest' => $rest,
        'town' => $town,
        'address' => $addr,
        'location_notes' => isset($m['location_notes']) ? wp_strip_all_tags(html_entity_decode((string) $m['location_notes'], ENT_QUOTES)) : '',
        'approximate' => isset($m['approximate']) && $m['approximate'] === 'yes',
        'lat' => $has_point ? (float) $m['latitude'] : null,
        'lng' => $has_point ? (float) $m['longitude'] : null,
        'google' => $addr !== '' ? 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($addr) : '',
        'apple' => $addr !== '' ? 'https://maps.apple.com/?daddr=' . rawurlencode($addr) : '',
        'join' => $join,
        'week' => $week,
        'place_cards' => $place_cards,
        'place_same_day' => (bool) $same_day,
        'place_total' => count($same_place),
        'place_url' => !empty($m['location']) ? add_query_arg(['laiq' => rawurlencode($m['location']), 'laiday' => 'any'], $meetings_url) : $meetings_url,
        'near_cards' => $near_cards,
        'own_change' => $own_change,
        'change_url' => laim_change_url(),
        'meetings_url' => $meetings_url,
        'newcomer_url' => (string) apply_filters('laim_newcomer_url', home_url('/new-to-alcoholics-anonymous/')),
    ];
}
