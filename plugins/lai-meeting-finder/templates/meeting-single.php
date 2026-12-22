<?php
/**
 * LAI Meeting Finder: one meeting's own page (/meetings/<slug>/).
 * Drawn on the server, so it reads fine with JavaScript off. The small script
 * (assets/lai-meeting-single.js) only adds the map, "Add to calendar", "Copy link" and "Print".
 * Never shows contact details: everything comes from laim_single_view().
 */
if (!defined('ABSPATH')) {
    exit;
}
$laims = laim_single_view(get_queried_object_id());
if (!$laims) {
    require __DIR__ . '/meetings-page.php';
    return;
}
wp_enqueue_style('laim-single', LAIM_URL . 'assets/css/lai-meeting-single.css', [], LAIM_VERSION);
wp_enqueue_script('laim-single', LAIM_URL . 'assets/lai-meeting-single.js', [], LAIM_VERSION, ['in_footer' => true, 'strategy' => 'defer']);
function_exists('tsml_header') ? tsml_header() : get_header();

$laims_pin = '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-6.5-5.6-6.5-11a6.5 6.5 0 0 1 13 0c0 5.4-6.5 11-6.5 11z"/><circle cx="12" cy="10" r="2.3"/></svg>';
$laims_go = '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M21 3 10.5 13.5M21 3l-6.5 18-4-7.5L3 9.5z"/></svg>';
$laims_days = count(array_unique(wp_list_pluck($laims['week'], 'day')));
$laims_place = trim($laims['location'] . ($laims['town'] !== '' ? ', ' . $laims['town'] : ''), ', ');
?>
<main id="laim-main" class="laims" tabindex="-1"
    data-day="<?php echo esc_attr($laims['day']); ?>"
    data-time="<?php echo esc_attr($laims['time']); ?>"
    data-end="<?php echo esc_attr($laims['end_time']); ?>"
    data-tz="<?php echo esc_attr($laims['tz']); ?>"
    data-name="<?php echo esc_attr($laims['name']); ?>"
    data-where="<?php echo esc_attr($laims['in_person'] ? trim($laims['location'] . ', ' . $laims['address'], ', ') : 'Online'); ?>"
    data-meetings="<?php echo esc_url($laims['meetings_url']); ?>">

    <div class="laims-hero">
        <div class="laims-wrap">
            <a class="laims-back" href="<?php echo esc_url($laims['meetings_url']); ?>" data-laims-back><span aria-hidden="true">&larr;</span> All meetings</a>
            <h1 class="laims-title"><?php echo esc_html($laims['name']); ?></h1>

            <?php if ($laims['week']) { ?>
                <p class="laims-lede">
                    <?php
                    echo esc_html($laims_days >= 7 ? 'Meets every day' : 'Meets ' . $laims_days . ' days a week');
                    echo esc_html($laims_place !== '' ? ' at ' . $laims_place . '.' : '.');
                    ?>
                </p>
                <nav aria-label="Days this group meets">
                    <ul class="laims-week">
                        <?php foreach ($laims['week'] as $laims_d) { ?>
                            <li>
                                <?php if ($laims_d['current'] || $laims_d['url'] === '') { ?>
                                    <a class="laims-day<?php echo $laims_d['current'] ? ' is-current' : ''; ?>" <?php echo $laims_d['current'] ? 'aria-current="page" href="#laim-main"' : ''; ?>>
                                <?php } else { ?>
                                    <a class="laims-day" href="<?php echo esc_url($laims_d['url']); ?>">
                                <?php } ?>
                                    <span class="laims-day-name"><span class="laims-day-short" aria-hidden="true"><?php echo esc_html($laims_d['short']); ?></span><span class="screen-reader-text"><?php echo esc_html($laims_d['day']); ?></span></span>
                                    <span class="laims-day-time"><?php echo esc_html($laims_d['time']); ?></span>
                                    <?php if ($laims_d['current']) { ?><span class="laims-day-here">This page</span><?php } ?>
                                    <?php if ($laims_d['types'] !== '' || $laims_d['notes'] !== '') { ?>
                                        <span class="laims-day-sub"><?php echo esc_html($laims_d['types']); ?><?php echo $laims_d['types'] !== '' && $laims_d['notes'] !== '' ? '<br>' : ''; ?><?php echo esc_html($laims_d['notes']); ?></span>
                                    <?php } ?>
                                </a>
                            </li>
                        <?php } ?>
                    </ul>
                </nav>
            <?php } else { ?>
                <p class="laims-when"><?php echo esc_html($laims['when']); ?></p>
                <p class="laims-badges">
                    <?php if ($laims['att'] !== '') { ?><span class="laims-badge"><?php echo $laims_pin; // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html($laims['att']); ?></span><?php } ?>
                    <?php if ($laims['next'] !== '') { ?><span class="laims-chip laims-next" data-laims-next><?php echo esc_html($laims['next']); ?></span><?php } ?>
                </p>
            <?php } ?>
        </div>
    </div>

    <div class="laims-wrap laims-body">
        <?php if ($laims['week']) { ?>
            <div class="laims-row">
                <p class="laims-when"><?php echo esc_html($laims['when']); ?></p>
                <p class="laims-badges">
                    <?php if ($laims['att'] !== '') { ?><span class="laims-badge"><?php echo $laims_pin; // phpcs:ignore WordPress.Security.EscapeOutput ?><?php echo esc_html($laims['att']); ?></span><?php } ?>
                    <?php if ($laims['next'] !== '') { ?><span class="laims-chip laims-next" data-laims-next><?php echo esc_html($laims['next']); ?></span><?php } ?>
                </p>
            </div>
        <?php } ?>

        <div class="laims-grid">
            <section class="laims-card" aria-labelledby="laims-where">
                <h2 id="laims-where">Where</h2>
                <?php if ($laims['in_person']) { ?>
                    <?php if ($laims['lat'] !== null) { ?>
                        <div class="laims-map" hidden data-laims-map
                            data-lat="<?php echo esc_attr($laims['lat']); ?>" data-lng="<?php echo esc_attr($laims['lng']); ?>"
                            data-style="<?php echo esc_url(apply_filters('laim_map_style_url', 'https://tiles.openfreemap.org/styles/positron')); ?>"
                            data-style-dark="<?php echo esc_url(apply_filters('laim_map_style_dark_url', 'https://tiles.openfreemap.org/styles/dark')); ?>"
                            data-js="<?php echo esc_url(LAIM_URL . 'assets/vendor/maplibre/maplibre-gl.js?ver=5.24.1'); ?>"
                            data-css="<?php echo esc_url(LAIM_URL . 'assets/vendor/maplibre/maplibre-gl.css?ver=5.24.1'); ?>"
                            role="img" aria-label="<?php echo esc_attr('Map showing ' . $laims['address']); ?>"></div>
                    <?php } ?>
                    <p class="laims-place">
                        <?php if ($laims['location'] !== '') { ?><strong><?php echo esc_html($laims['location']); ?></strong><br><?php } ?>
                        <?php echo esc_html($laims['street']); ?><?php if ($laims['rest'] !== '') { ?><br><?php echo esc_html($laims['rest']); ?><?php } ?>
                    </p>
                    <?php if ($laims['approximate']) { ?><p class="laims-soft">This location is approximate. Please check with the group before you go.</p><?php } ?>
                    <?php if ($laims['location_notes'] !== '') { ?>
                        <p class="laims-note"><span class="laims-soft">Note about this location</span><br><strong><?php echo nl2br(esc_html($laims['location_notes'])); ?></strong></p>
                    <?php } ?>
                    <?php if ($laims['join'] !== '') { ?><p class="laims-soft">You can also join this meeting online.</p><?php } ?>
                <?php } elseif ($laims['online']) { ?>
                    <p class="laims-place"><strong>This meeting is online.</strong></p>
                    <?php if ($laims['join'] === '') { ?><p class="laims-soft">The listing has no link to join. The LAI office may be able to help.</p><?php } ?>
                <?php } else { ?>
                    <p class="laims-soft">The listing has no address for this meeting. The LAI office may be able to help.</p>
                <?php } ?>
            </section>

            <div class="laims-col">
                <section class="laims-card" aria-labelledby="laims-expect">
                    <h2 id="laims-expect"><?php echo esc_html($laims['week'] ? 'What to expect on ' . $laims['day_name'] . 's' : 'What to expect'); ?></h2>
                    <?php if ($laims['noted']) { ?>
                        <dl class="laims-types">
                            <?php foreach ($laims['noted'] as $laims_t) { ?>
                                <div><dt class="laims-chip"><?php echo esc_html($laims_t['label']); ?></dt><dd><?php echo esc_html($laims_t['note']); ?></dd></div>
                            <?php } ?>
                        </dl>
                    <?php } ?>
                    <?php if ($laims['chips']) { ?>
                        <p class="laims-chips"><span class="screen-reader-text">Format: </span><?php foreach ($laims['chips'] as $laims_c) { ?><span class="laims-chip"><?php echo esc_html($laims_c); ?></span> <?php } ?></p>
                    <?php } ?>
                    <?php if ($laims['notes'] !== '') { ?>
                        <p class="laims-groupnote"><span class="laims-soft">Note from the group</span><br><strong><?php echo nl2br(esc_html($laims['notes'])); ?></strong></p>
                    <?php } ?>
                    <?php if (!$laims['noted'] && !$laims['chips'] && $laims['notes'] === '') { ?>
                        <p class="laims-soft">The listing doesn't say more about this meeting's format.</p>
                    <?php } ?>
                </section>

                <div class="laims-actions">
                    <?php if ($laims['join'] !== '') { ?>
                        <a class="laims-btn is-primary laims-wide" href="<?php echo esc_url($laims['join']); ?>" target="_blank" rel="noopener">Join online</a>
                    <?php } ?>
                    <?php if ($laims['in_person'] && $laims['google'] !== '') { ?>
                        <p class="laims-label" id="laims-dir">Get directions</p>
                        <div class="laims-pair" role="group" aria-labelledby="laims-dir">
                            <a class="laims-btn<?php echo $laims['join'] === '' ? ' is-primary' : ''; ?>" href="<?php echo esc_url($laims['google']); ?>" target="_blank" rel="noopener" aria-label="Get directions in Google Maps"><?php echo $laims_go; // phpcs:ignore WordPress.Security.EscapeOutput ?>Google Maps</a>
                            <a class="laims-btn" href="<?php echo esc_url($laims['apple']); ?>" target="_blank" rel="noopener" aria-label="Get directions in Apple Maps"><?php echo $laims_go; // phpcs:ignore WordPress.Security.EscapeOutput ?>Apple Maps</a>
                        </div>
                    <?php } ?>
                    <div class="laims-tools" hidden data-laims-tools>
                        <button type="button" class="laims-btn laims-wide" data-laims-ics>Add to calendar</button>
                        <div class="laims-pair">
                            <button type="button" class="laims-btn" data-laims-copy>Copy link</button>
                            <button type="button" class="laims-btn" data-laims-print>Print</button>
                        </div>
                        <p class="laims-status" role="status" aria-live="polite" data-laims-status></p>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($laims['place_cards']) { ?>
            <section aria-labelledby="laims-also">
                <h2 id="laims-also"><?php echo esc_html($laims['place_same_day'] ? 'More ' . $laims['day_name'] . ' meetings at ' . ($laims['location'] !== '' ? $laims['location'] : 'this location') : 'Also at this location'); ?></h2>
                <ul class="laims-list">
                    <?php foreach ($laims['place_cards'] as $laims_c) { ?>
                        <li class="laims-item">
                            <h3><?php if ($laims_c['url'] !== '') { ?><a href="<?php echo esc_url($laims_c['url']); ?>"><?php echo esc_html($laims_c['name']); ?></a><?php } else { echo esc_html($laims_c['name']); } ?></h3>
                            <p class="laims-item-when"><?php echo esc_html($laims_c['when']); ?></p>
                            <?php if ($laims_c['types'] !== '') { ?><p class="laims-soft"><?php echo esc_html($laims_c['types']); ?></p><?php } ?>
                        </li>
                    <?php } ?>
                </ul>
                <?php if ($laims['place_total'] > count($laims['place_cards'])) { ?>
                    <p><a class="laims-more" href="<?php echo esc_url($laims['place_url']); ?>"><?php echo esc_html('See all ' . $laims['place_total'] . ' other meetings at ' . ($laims['location'] !== '' ? $laims['location'] : 'this location')); ?></a></p>
                <?php } ?>
            </section>
        <?php } ?>

        <?php if ($laims['near_cards']) { ?>
            <section aria-labelledby="laims-near">
                <h2 id="laims-near"><?php echo esc_html('Nearby on ' . $laims['day_name'] . 's'); ?></h2>
                <ul class="laims-cards">
                    <?php foreach ($laims['near_cards'] as $laims_c) { ?>
                        <li class="laims-item">
                            <p class="laims-item-when"><?php echo esc_html($laims_c['when']); ?></p>
                            <h3><?php if ($laims_c['url'] !== '') { ?><a href="<?php echo esc_url($laims_c['url']); ?>"><?php echo esc_html($laims_c['name']); ?></a><?php } else { echo esc_html($laims_c['name']); } ?></h3>
                            <p class="laims-soft"><?php echo esc_html($laims_c['location']); ?><?php echo $laims_c['location'] !== '' ? '<br>' : ''; ?><?php echo esc_html($laims_c['miles'] . ' · ' . $laims_c['att']); ?></p>
                        </li>
                    <?php } ?>
                </ul>
            </section>
        <?php } ?>

        <aside class="laims-new" aria-labelledby="laims-new">
            <div>
                <h2 id="laims-new">New to A.A.?</h2>
                <p>You are welcome just as you are. You can just listen, and there is no cost.</p>
            </div>
            <p class="laims-new-links">
                <a href="<?php echo esc_url($laims['newcomer_url']); ?>">A place to start</a>
                <a href="tel:<?php echo esc_attr(LAIM_PHONE_TEL); ?>">Call LAI: <?php echo esc_html(LAIM_PHONE); ?></a>
            </p>
        </aside>

        <p class="laims-source">
            Lancaster Area Intergroup keeps this meeting list.
            <?php if ($laims['own_change'] !== '') { ?>
                <a href="<?php echo esc_url($laims['own_change']); ?>">Suggest a change to this listing</a>.
            <?php } elseif ($laims['change_url'] !== '') { ?>
                Is this your group? <a href="<?php echo esc_url($laims['change_url']); ?>">Update this listing</a>.
            <?php } ?>
            Times are shown in Eastern time.
        </p>
    </div>
</main>
<?php
function_exists('tsml_footer') ? tsml_footer() : get_footer();
