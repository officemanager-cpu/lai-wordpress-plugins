=== LAI ===
Version: 1.1.1
Requires at least: 6.6
Tested up to: 7.2
License: GPLv2 or later

A simple, warm block theme for Lancaster Area Intergroup (LAI),
lancasterareaintergroup.org. Built from the LAI design system.

== What's inside ==
* theme.json ........ colors, fonts, sizes and spacing (the design system)
* style.css ......... focus outlines, header stripe, Donate and Get Involved
                      buttons, phone fixes, and the old Portia color names
* assets/css/color-modes.css . dark mode (follows the visitor's device unless
                      they pick Light or Dark) and high contrast
* assets/css/a11y.css, assets/js/a11y.js ... the Accessibility panel
* parts/ ............ Header and Footer
* templates/ ........ Homepage, Pages, Wide page, Page without title,
                      Single post, Archive/category, Search, 404
* patterns/ ......... Homepage, Footer, "Find a meeting" and "Donate to LAI"
* inc/accessibility-panel.php ... adds the Accessibility button to the top bar
                      on the public site (not shown in the Site Editor)
* assets/fonts/ ..... Wittgenstein (SIL Open Font License, see OFL.txt)
* assets/images/ .... LAI color logo

== Button styles ==
Select a Button block, open Styles, and pick:
* Fill (default) - deep purple
* Outline
* Donate (red) - only for donation links. The header already has one,
  so most pages need no other.
* Get Involved (green)
Any button linking to the Square donations page turns red by itself.

== Accessibility panel ==
The "Accessibility" button in the purple top bar opens a panel with:
Larger text, High contrast, Underline all links, Less motion, and
Colors: Match my device / Light / Dark. Choices are kept in the visitor's
own browser (no cookies, nothing sent anywhere). Without scripts the
button is hidden and dark mode still follows the device.

== Notes ==
* The main menu is the existing "Navigation" menu; the theme picks it up.
* The LAI Meeting Finder still reads the old Portia color names
  (theme-1 ... theme-5). style.css maps them to the LAI colors.
* In dark mode, the Meeting Finder and the Meeting Update Form sit on
  their own light panel, because those plugins were built for a light page.
