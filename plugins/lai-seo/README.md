# LAI SEO

**Version 1.0.0** · GPL-2.0-or-later

Helps people looking for an A.A. meeting near Lancaster, Ohio find LAI in search engines and AI assistants. Built to replace Rank Math SEO and LAI SEO Tweaks. Works alongside LAI FAQ Schema.

## It waits for Rank Math

While Rank Math is on, this plugin prints nothing for visitors. Its dashboard page previews what it would do, using Rank Math's settings. The first time the site runs without Rank Math, it copies the office facts and each page's title, description and "keep out of search" choice, then takes over. Rank Math's own data is never changed, so turning Rank Math back on undoes the switch.

## What visitors and search engines get

- **Titles, descriptions, sharing tags** on every page. Pages without a written description get one from their excerpt or first lines; meetings and locations get their day, time and place.
- **Structured data**: the office with its hours, the page, breadcrumbs, news posts, and on each meeting's page its next date.
- **`/sitemap_index.xml`**, at the same addresses Rank Math used. `/sitemap.xml` leads there.
- **`/llms.txt`**: a short summary for AI assistants, with the phone number, hours, every meeting by day, main pages and recent news titles. No post text.
- **Redirects**, and a list of addresses that weren't found.

Password-protected pages, and pages marked "keep out of search," get `noindex` and stay out of the sitemap and `llms.txt`.

## How it stays current

- The sitemap, `llms.txt` and meeting dates are written fresh on each request from the live site.
- Bing and other IndexNow engines are told about changed pages and meetings within a few minutes. Google uses the sitemap.
- **LAI SEO > Worth a look** lists what needs a person: office facts not confirmed in 90 days, missing descriptions, dates that have passed, pages untouched for a year, and an office address that doesn't match the meeting list.
- The same reports are available to an administrator's tools as read-only abilities: `lai-seo/freshness-check`, `lai-seo/not-found`, `lai-seo/pages`, `lai-seo/llms-txt`.

Google says `llms.txt` and special markup are not needed for its AI answers. Clear, correct, current pages matter most.

## Traditions and privacy

- The office is the author of every post in the data; no account or member is named (Tradition Twelve).
- Meeting contacts are never read into the output.
- Meetings are listed without naming LAI as their organizer (Tradition Four).
- The "not found" list keeps an address, a count and a date, and nothing about the visitor.
- What it sends out: changed page addresses, to api.indexnow.org.
