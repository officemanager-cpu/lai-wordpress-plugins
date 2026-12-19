=== LAI ===
Version: 1.0.2
Requires at least: 6.6
Tested up to: 7.2
License: GPLv2 or later

A simple, warm block theme for Lancaster Area Intergroup (LAI),
lancasterareaintergroup.org. Built from the LAI design system.

== What's inside ==
* theme.json ........ colors, fonts, sizes and spacing (the design system)
* style.css ......... focus outlines, header stripe, Donate and Get Involved
                      buttons, phone fixes, and the old Portia color names
* assets/css/dark-mode.css ... dark mode, following the visitor's device
* parts/ ............ Header and Footer
* templates/ ........ Homepage, Pages, Wide page, Page without title,
                      Single post, Archive/category, Search, 404
* patterns/ ......... Homepage, Footer, "Find a meeting" and "Donate to LAI"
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

== Notes ==
* The main menu is the existing "Navigation" menu; the theme picks it up.
* The LAI Meeting Finder still reads the old Portia color names
  (theme-1 ... theme-5). style.css maps them to the LAI colors.
* In dark mode, the Meeting Finder and the Meeting Update Form sit on
  their own light panel, because those plugins were built for a light page.
