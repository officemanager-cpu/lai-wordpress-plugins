<?php
/**
 * Title: LAI footer
 * Slug: lai/footer
 * Categories: footer, lai
 * Block Types: core/template-part/footer
 * Description: Logo, address, bylaws link, office hours, phone, email, Facebook and newsletter sign-up.
 *
 * @package LAI
 */

$lai_logo = esc_url( get_theme_file_uri( 'assets/images/lai-logo-color.png' ) );
?>
<!-- wp:group {"metadata":{"name":"Footer"},"align":"full","className":"lai-footer","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|50","left":"var:preset|spacing|40","right":"var:preset|spacing|40"},"margin":{"top":"0","bottom":"0"},"blockGap":"var:preset|spacing|50"}},"backgroundColor":"surface","layout":{"type":"constrained","contentSize":"1100px"}} -->
<div class="wp-block-group alignfull lai-footer has-surface-background-color has-background" style="margin-top:0;margin-bottom:0;padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--40);padding-bottom:var(--wp--preset--spacing--50);padding-left:var(--wp--preset--spacing--40)"><!-- wp:columns {"style":{"spacing":{"blockGap":{"top":"var:preset|spacing|50","left":"var:preset|spacing|50"}}}} -->
<div class="wp-block-columns"><!-- wp:column {"width":"35%"} -->
<div class="wp-block-column" style="flex-basis:35%"><!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|40"}},"layout":{"type":"flex","flexWrap":"nowrap","verticalAlignment":"top"}} -->
<div class="wp-block-group"><!-- wp:image {"width":"96px","height":"auto","aspectRatio":"1","linkDestination":"none","style":{"layout":{"flexSize":"96px","selfStretch":"fixed"}}} -->
<figure class="wp-block-image is-resized"><img src="<?php echo $lai_logo; ?>" alt="Lancaster Area Intergroup logo" style="aspect-ratio:1;width:96px;height:auto"/></figure>
<!-- /wp:image -->

<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"flex","orientation":"vertical"}} -->
<div class="wp-block-group"><!-- wp:paragraph {"style":{"typography":{"lineHeight":"1.3"}},"fontSize":"lead"} -->
<p class="has-lead-font-size" style="line-height:1.3">Lancaster Area Intergroup</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>723 Slocum St.<br>Lancaster, Ohio 43130</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><a href="/steering-committee/">Bylaws and Standing Rules</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:group --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"25%"} -->
<div class="wp-block-column" style="flex-basis:25%"><!-- wp:heading {"level":2,"className":"is-style-default","style":{"typography":{"fontSize":"1rem","fontWeight":"500","letterSpacing":"0.2em","textTransform":"uppercase"}}} -->
<h2 class="wp-block-heading is-style-default" style="font-size:1rem;font-weight:500;letter-spacing:0.2em;text-transform:uppercase">Office hours</h2>
<!-- /wp:heading -->

<!-- wp:group {"style":{"spacing":{"blockGap":"0.35rem","margin":{"top":"var:preset|spacing|30"}}},"layout":{"type":"flex","orientation":"vertical"}} -->
<div class="wp-block-group" style="margin-top:var(--wp--preset--spacing--30)"><!-- wp:paragraph -->
<p><strong>Saturday &amp; Sunday</strong> 10 am–3 pm</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><strong>Monday</strong> 5–7 pm</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><strong>Tuesday &amp; Thursday</strong> 11 am–4 pm</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><strong>Wednesday</strong> 11 am–7 pm</p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><strong>Friday</strong> 11 am–4 pm</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"40%"} -->
<div class="wp-block-column" style="flex-basis:40%"><!-- wp:heading {"level":2,"style":{"typography":{"fontSize":"1rem","fontWeight":"500","letterSpacing":"0.2em","textTransform":"uppercase"}}} -->
<h2 class="wp-block-heading" style="font-size:1rem;font-weight:500;letter-spacing:0.2em;text-transform:uppercase">Contact</h2>
<!-- /wp:heading -->

<!-- wp:group {"style":{"spacing":{"blockGap":"0.35rem","margin":{"top":"var:preset|spacing|30"}}},"layout":{"type":"flex","orientation":"vertical"}} -->
<div class="wp-block-group" style="margin-top:var(--wp--preset--spacing--30)"><!-- wp:paragraph -->
<p>Phone: <a href="tel:+17406534869">740-653-4869</a></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p>Email: <a href="mailto:officemanager@lancasterareaintergroup.org">officemanager@lancasterareaintergroup.org</a></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><a href="https://www.facebook.com/profile.php?id=61561726949012">LAI on Facebook</a></p>
<!-- /wp:paragraph -->

<!-- wp:paragraph -->
<p><a href="https://docs.google.com/forms/d/14grr3OHSwHD3FUmglziQtbEvnxzT_PY_ohPnSo7hNnQ/viewform">Subscribe to the LAI Newsletter</a></p>
<!-- /wp:paragraph --></div>
<!-- /wp:group --></div>
<!-- /wp:column --></div>
<!-- /wp:columns -->

<!-- wp:paragraph {"align":"center","textColor":"ink-muted","style":{"typography":{"fontSize":"0.875rem"},"spacing":{"padding":{"top":"var:preset|spacing|40"}},"border":{"top":{"color":"var:preset|color|hairline","width":"1px"}}}} -->
<p class="has-text-align-center has-ink-muted-color has-text-color" style="border-top-color:var(--wp--preset--color--hairline);border-top-width:1px;padding-top:var(--wp--preset--spacing--40);font-size:0.875rem">Lancaster Area Intergroup serves the A.A. groups of Fairfield, Perry, Hocking, Athens and Vinton Counties.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:group -->
