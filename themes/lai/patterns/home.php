<?php
/**
 * Title: LAI homepage
 * Slug: lai/home
 * Categories: lai
 * Inserter: no
 * Description: The homepage: welcome, find a meeting, helpful links, service, support and community news.
 *
 * @package LAI
 */

$lai_logo = esc_url( get_theme_file_uri( 'assets/images/lai-logo-color.png' ) );
$lai_news = lai_category_id( 'community-news' );
?>
<!-- wp:group {"metadata":{"name":"Welcome"},"align":"full","className":"lai-home-welcome","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"},"margin":{"top":"0","bottom":"0"},"blockGap":"var:preset|spacing|40"}},"layout":{"type":"constrained","contentSize":"760px"}} -->
<div class="wp-block-group alignfull lai-home-welcome" style="margin-top:0;margin-bottom:0;padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:image {"width":"180px","height":"auto","aspectRatio":"1","linkDestination":"none","align":"center"} -->
<figure class="wp-block-image aligncenter is-resized"><img src="<?php echo $lai_logo; ?>" alt="Lancaster Area Intergroup logo" style="aspect-ratio:1;width:180px;height:auto"/></figure>
<!-- /wp:image -->

<!-- wp:heading {"textAlign":"center","level":1} -->
<h1 class="wp-block-heading has-text-align-center">Alcoholics Anonymous in Lancaster, Ohio</h1>
<!-- /wp:heading -->

<!-- wp:paragraph {"align":"center","style":{"typography":{"lineHeight":"1.45"}},"fontSize":"lead"} -->
<p class="has-text-align-center has-lead-font-size" style="line-height:1.45">Lancaster Area Intergroup provides resources to begin your journey through recovery from addiction to alcohol.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"align":"center","textColor":"ink-muted"} -->
<p class="has-text-align-center has-ink-muted-color has-text-color">Lancaster Area Intergroup (LAI) is the local service office for A.A. groups in Lancaster and Fairfield, Perry, Hocking, Athens and Vinton Counties, Ohio.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|30","left":"var:preset|spacing|30"},"margin":{"top":"var:preset|spacing|40"}}},"layout":{"type":"flex","justifyContent":"center","flexWrap":"wrap"}} -->
<div class="wp-block-buttons" style="margin-top:var(--wp--preset--spacing--40)"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/meeting-finder/">Find a Meeting</a></div>
<!-- /wp:button -->

<!-- wp:button {"className":"is-style-outline"} -->
<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="tel:7406534869">Call (740) 653-4869</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Helpful links"},"align":"full","style":{"spacing":{"padding":{"top":"0","bottom":"var:preset|spacing|60"},"margin":{"top":"0","bottom":"0"}}},"layout":{"type":"constrained","contentSize":"1100px"}} -->
<div class="wp-block-group alignfull" style="margin-top:0;margin-bottom:0;padding-top:0;padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:columns {"className":"lai-text-links","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|40","left":"var:preset|spacing|40"}}}} -->
<div class="wp-block-columns lai-text-links"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:group {"className":"lai-card","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50","left":"var:preset|spacing|50","right":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|30"}},"backgroundColor":"surface","layout":{"type":"default"}} -->
<div class="wp-block-group lai-card has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50);padding-left:var(--wp--preset--spacing--50)"><!-- wp:heading -->
<h2 class="wp-block-heading">New to A.A.?</h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li><a href="/new-to-alcoholics-anonymous/">New to A.A.? A place to start</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/aa-for-everyone/">A.A. is for everyone</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/faqs-about-lai-and-aa/">FAQs about LAI and A.A.</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/safety-in-a-a/">Safety in A.A.</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="https://sites.google.com/view/deafaa/home">A.A. for Deaf people</a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:group --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:group {"className":"lai-card","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50","left":"var:preset|spacing|50","right":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|30"}},"backgroundColor":"surface","layout":{"type":"default"}} -->
<div class="wp-block-group lai-card has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50);padding-left:var(--wp--preset--spacing--50)"><!-- wp:heading -->
<h2 class="wp-block-heading">Stay connected</h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li><a href="/lai-newsletter/">LAI Newsletter</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/lai-and-aa-community-news/">LAI and A.A. Community News</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/events/">Events</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="https://lancaster-area-intergroup.square.site/">LAI Bookstore</a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:group --></div>
<!-- /wp:column -->

<!-- wp:column -->
<div class="wp-block-column"><!-- wp:group {"className":"lai-card","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50","left":"var:preset|spacing|50","right":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|30"}},"backgroundColor":"surface","layout":{"type":"default"}} -->
<div class="wp-block-group lai-card has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--50);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50);padding-left:var(--wp--preset--spacing--50)"><!-- wp:heading -->
<h2 class="wp-block-heading">For groups</h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li><a href="/igr-welcome/">Welcome, IGRs</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/info-for-meetings/">Info for meetings</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="/update-your-meeting/">Update your meeting</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="https://www.area53aa.org">Area 53 website</a></li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li><a href="https://www.aa.org">Alcoholics Anonymous (aa.org)</a></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Service"},"align":"full","className":"lai-text-links","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"},"margin":{"top":"0","bottom":"0"},"blockGap":"var:preset|spacing|40"}},"backgroundColor":"surface","layout":{"type":"constrained","contentSize":"760px"}} -->
<div class="wp-block-group alignfull lai-text-links has-surface-background-color has-background" style="margin-top:0;margin-bottom:0;padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:paragraph {"align":"center","className":"lai-eyebrow"} -->
<p class="has-text-align-center lai-eyebrow">Recovery, Unity, Service</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"align":"center","style":{"typography":{"lineHeight":"1.45"}},"fontSize":"lead"} -->
<p class="has-text-align-center has-lead-font-size" style="line-height:1.45">We are responsible to the member groups we serve, and we follow the practice and spirit of A.A.’s Three Legacies of <em>Recovery, Unity, and Service</em>.</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph {"align":"center"} -->
<p class="has-text-align-center"><strong>New: the LAI Help Line.</strong> When the office is closed, calls now ring a local member instead of a recording. Give a few hours a week from your own phone and help the next alcoholic find someone there.</p>
<!-- /wp:paragraph -->

<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"}} -->
<div class="wp-block-buttons"><!-- wp:button -->
<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="/help-line/">Answer the LAI Help Line</a></div>
<!-- /wp:button --></div>
<!-- /wp:buttons -->

<!-- wp:paragraph {"align":"center"} -->
<p class="has-text-align-center">Four Advisory Board seats are open for June 2027. You’re welcome to <a href="https://forms.gle/pDJykgAzpqgUSf5Z9">sign up to volunteer at the LAI office</a>, or <a href="/get-involved-in-service/">see all the ways to get involved in service</a>.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->

<!-- wp:group {"metadata":{"name":"Community news"},"align":"full","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"},"margin":{"top":"0","bottom":"0"},"blockGap":"var:preset|spacing|40"}},"layout":{"type":"constrained","contentSize":"760px"}} -->
<div class="wp-block-group alignfull" style="margin-top:0;margin-bottom:0;padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)"><!-- wp:heading {"textAlign":"center"} -->
<h2 class="wp-block-heading has-text-align-center">Community news</h2>
<!-- /wp:heading -->

<!-- wp:query {"queryId":21,"query":{"perPage":3,"pages":0,"offset":0,"postType":"post","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":false,"taxQuery":{"category":[<?php echo (int) $lai_news; ?>]}},"className":"lai-post-list"} -->
<div class="wp-block-query lai-post-list"><!-- wp:post-template {"style":{"spacing":{"blockGap":"var:preset|spacing|40"}}} -->
<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"default"}} -->
<div class="wp-block-group"><!-- wp:post-date /-->

<!-- wp:post-title {"level":3,"isLink":true,"style":{"typography":{"fontWeight":"400","lineHeight":"1.3"}},"fontSize":"lead"} /-->

<!-- wp:post-excerpt {"excerptLength":30,"moreText":""} /--></div>
<!-- /wp:group -->
<!-- /wp:post-template -->

<!-- wp:query-no-results -->
<!-- wp:paragraph {"align":"center"} -->
<p class="has-text-align-center">No news right now. Please check back soon.</p>
<!-- /wp:paragraph -->
<!-- /wp:query-no-results --></div>
<!-- /wp:query -->

<!-- wp:paragraph {"align":"center"} -->
<p class="has-text-align-center"><a href="/lai-and-aa-community-news/">See all community news</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
