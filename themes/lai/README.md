# LAI theme

The WordPress block theme for [lancasterareaintergroup.org](https://lancasterareaintergroup.org). It is built from the LAI design system (colors, Wittgenstein font, spacing) and replaced the Portia theme in December 2026.

## Where things are

| File or folder | What it holds |
| --- | --- |
| `theme.json` | Colors, fonts, sizes, spacing and button styles: most of the look |
| `style.css` | Theme header, focus outlines, header stripe, Donate and Get Involved buttons, phone fixes, old Portia color names |
| `assets/css/color-modes.css` | Dark mode and high contrast (public site only) |
| `inc/accessibility-panel.php`, `assets/css/a11y.css`, `assets/js/a11y.js` | The Accessibility panel, added to the end of the top bar on the public site only (it doesn't show in the Site Editor); the early script that applies a visitor's choices is in `functions.php` |
| `parts/header.html`, `parts/footer.html` | Header and footer (the footer loads `patterns/footer.php`) |
| `templates/` | Homepage (`front-page.html`, which loads `patterns/home.php`), page, wide page, page without title, single post, archive, search, 404 |
| `patterns/` | Homepage, footer, "Find a meeting" and "Donate to LAI" |
| `assets/fonts/` | Wittgenstein variable font and its SIL Open Font License |
| `assets/images/` | LAI color logo |

## Things to know

- The Accessibility panel's choices are saved in each visitor's own browser (localStorage key `lai-a11y`). No cookies, nothing sent anywhere.

- The main menu is the site's existing "Navigation" menu; the theme picks it up by itself.
- The LAI Meeting Finder still reads the old Portia color names (`theme-1` to `theme-5`). `style.css` keeps those names pointing at the LAI colors. If the plugin is updated to the new names, that block can go.
- Edits made in the Site Editor are saved in WordPress, not in these files. Before installing a new version over the live theme, check Appearance > Editor for customized templates or parts, or they will hide the theme's changes.
- Wording on the homepage and footer speaks for LAI, not for A.A. as a whole. Changes to what the public sees should be reviewed by the office manager and, where needed, the Steering Committee.

## Building and installing

From the `themes/` folder:

```sh
cd themes
zip -r ../lai-theme.zip lai -x '*/README.md' '*/CHANGELOG.md'
```

Install with the WordPress.com connector the same way as the plugins, using `theme-upload-request`, `curl`, then `theme-upload` with `overwrite: true` and the zip's SHA-256. Bump `Version:` in `style.css` and `readme.txt` and add a CHANGELOG entry first. Tag releases as `lai-theme-v<version>`.
