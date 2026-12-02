# Calendar — Grav plugin

One plugin, no theme changes, no `.ics`, no database.

This directory is a copy of the Grav structure:

```
calendar-plugin/
├── README.md
├── calendar-plugin-1.0.2.zip          ← ready-to-use plugin zip
└── user/
    ├── plugins/calendar/              ← the plugin itself
    │   ├── blueprints.yaml
    │   ├── calendar.yaml
    │   ├── calendar.php
    │   ├── blueprints/event.yaml
    │   ├── blueprints/calendar.yaml
    │   ├── templates/calendar.html.twig
    │   ├── templates/event.html.twig
    │   └── assets/agenda.css
    └── pages/03.calendar/             ← example content
        ├── calendar.md
        ├── club-night/event.md
        └── 2027-04-10-spring-festival/event.md
```

## Installing

1. **Plugin**: copy `user/plugins/calendar/` to `user/plugins/calendar/`
   on your site.
   Or: `mkdir -p user/plugins/calendar && unzip calendar-plugin-1.0.2.zip -d user/plugins/calendar`
   (or Admin → Plugins → Install).
2. **Content**: copy `user/pages/03.calendar/` to `user/pages/03.calendar/`.
   You may change the number `03`; the directory name does not matter.
3. **Clear the cache**: `bin/grav cache`.
4. **Check**: Admin → Plugins → Calendar is listed there and active.
5. **Disable OpenCalendar** (Admin → Plugins → OpenCalendar). After that you
   may delete `user/data/opencalendar/`.

Your theme is left untouched: the templates and blueprints come from the plugin.

## What you should see

The example page `/calendar` shows 10 rows: nine club nights
(Thu 3 Dec through Thu 28 Jan) and the Spring Festival on 10 April.

## Adding an activity

**Via Admin**: Pages → Calendar → New → template **Event**. You get
fields for title, start, end, location, short description, and recurrence.

**Or by hand**: create a directory in `03.calendar/`, e.g.
`2027-05-03-open-day/`, containing an `event.md`:

```yaml
---
title: Open day
date: 2027-05-03 14:00
end: 2027-05-03 17:00
location: Clubhouse
summary: Short line for the list.
visible: false
---
Extended description in Markdown.
```

Put files that belong to the activity (PDF, photo, programme) in the same
directory. They appear as download links on the detail page.

Recurring:

```yaml
---
title: Club night
date: 2026-04-02 19:30
end: 2026-04-02 22:00
repeat: weekly          # weekly | biweekly | monthly
repeat_until: 2027-01-28
location: Clubhouse
summary: Every Thursday.
visible: false
---
```

## Settings

Per calendar page (or via Admin):

```yaml
limit: 10            # maximum number of rows to show
horizon_days: 180    # how far ahead to search
```

Defaults for all calendar pages: Admin → Plugins → Calendar
(`default_limit`, `default_horizon_days`, `load_css`).

Past events are deleted automatically after a configurable number of days
(`cleanup_days`, default 30). Set it to `0` to keep event pages forever. The
last occurrence of a recurring event comes from `repeat_until`; a recurring
event without `repeat_until` is never deleted.

## Changing a page template

Open the page in Admin and use the **Advanced** tab → **Page template**
dropdown. This is the standard Grav template selector: changing it renames
the page file (for example `calendar.md`), so the page uses another template
from then on.

## How it works

The plugin provides the `calendar` and `event` templates and their
blueprints. When rendering, it walks forward day by day (up to
`horizon_days`) and checks for each activity whether it falls on that day —
once on its own date, or according to `repeat`. The first `limit` matches are
shown. This happens in PHP, not in the template, so the list is always
up to date without cache settings.

## Limitations (by design)

- **Monthly** = the same day of the month. Months without that day are
  skipped; "last Friday of the month" is not possible.
- **No exceptions**: to cancel a week, remove it from the template or create
  it as a separate page.
- Anything further ahead than `horizon_days` only appears in the list later.
- No subscription feed (`.ics`) — visitors read the page.

## Cleaning up

You can delete the earlier `calendar/` directory (the version with theme
templates); this plugin fully replaces it.

To remove: disable the plugin in Admin, delete `user/plugins/calendar/`, and
optionally `user/config/plugins/calendar.yaml`. The pages remain.

## Before publishing

`user/plugins/calendar/blueprints.yaml` contains `author.name: Your name`.
Change that if you share the plugin.
