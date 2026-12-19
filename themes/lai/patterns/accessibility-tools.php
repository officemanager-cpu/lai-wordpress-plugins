<?php
/**
 * Title: Accessibility panel
 * Slug: lai/accessibility-tools
 * Categories: lai
 * Inserter: no
 * Description: The Accessibility button and panel in the header's purple top bar.
 *
 * @package LAI
 */
?>
<!-- wp:html -->
<div class="lai-a11y">
	<button type="button" class="lai-a11y-toggle" aria-expanded="false" aria-controls="lai-a11y-panel"><svg class="lai-a11y-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="7.2" r="1.3" fill="currentColor" stroke="none"/><path d="M7.5 10h9M12 10v4.2M12 14.2l-2.4 4M12 14.2l2.4 4"/></svg><span>Accessibility</span></button>
	<div class="lai-a11y-panel" id="lai-a11y-panel" role="dialog" aria-labelledby="lai-a11y-title" hidden>
		<p class="lai-a11y-title" id="lai-a11y-title">Accessibility</p>
		<p class="lai-a11y-note">Make this site easier to read. Your choices stay on this device.</p>
		<ul class="lai-a11y-list">
			<li><label><input type="checkbox" role="switch" data-lai-opt="text"> Larger text</label></li>
			<li><label><input type="checkbox" role="switch" data-lai-opt="contrast"> High contrast</label></li>
			<li><label><input type="checkbox" role="switch" data-lai-opt="underline"> Underline all links</label></li>
			<li><label><input type="checkbox" role="switch" data-lai-opt="calm"> Less motion</label></li>
		</ul>
		<fieldset>
			<legend>Colors</legend>
			<label><input type="radio" name="lai-a11y-scheme" value="auto" data-lai-scheme> Match my device</label>
			<label><input type="radio" name="lai-a11y-scheme" value="light" data-lai-scheme> Light</label>
			<label><input type="radio" name="lai-a11y-scheme" value="dark" data-lai-scheme> Dark</label>
		</fieldset>
		<div class="lai-a11y-actions">
			<button type="button" data-lai-close>Done</button>
			<button type="button" data-lai-reset>Reset</button>
		</div>
	</div>
</div>
<!-- /wp:html -->
