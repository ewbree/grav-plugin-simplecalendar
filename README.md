# SimpleCalendar — Grav plugin

Simple calendar based on ordinary Grav pages. No database, no
`.ics`, no sync and no changes to your theme.

## Installation

- **GPM** (after the first release): `bin/gpm install simplecalendar`,
  or Admin → Plugins → Add.
- **Manually**: copy this directory to `user/plugins/simplecalendar/`.

Then clear the cache with `bin/grav cache`. Admin → Plugins should list
SimpleCalendar as enabled.

### Demo content

`_demo/pages/03.calendar/` contains an example calendar with a few events.
Copy it to `user/pages/03.calendar/` to try the plugin. You can change the
`03` prefix; the directory name does not matter. GPM offers to copy this
during installation; the Admin install does not.

## What it does

- Templates `calendar` and `event` are provided by the plugin.
- Blueprints provide input fields in Admin (date, time, location,
  short description).
- `calendar_events()` in Twig returns the upcoming events.
- CSS is loaded automatically (can be turned off in the plugin settings).

## Adding an event

**Via Admin**: Pages → Calendar → New → template **Event**. You get fields
for title, start, end, location, and short description.

**Or by hand**: create a directory in your calendar page folder, e.g.
`user/pages/03.calendar/2027-05-03-open-day/`, containing an `event.md`:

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

Every event needs a `date`. Admin will not save an event without one, and the
calendar only lists events with an explicit `date`.

An event is a folder. Keep other pages out of it: with automatic cleanup
enabled, the whole folder is deleted, including any pages nested inside it.

Put files that belong to the activity (PDF, photo, programme) in the same
directory. They appear as download links on the detail page.

### Changing the page template

In Admin, open the page and go to the **Advanced** tab. The **Page template**
dropdown lets you switch the page to another template later. Choosing a
different template renames the page file (for example `calendar.md` to
`blog.md`), so the page is rendered with that template instead.

## Twig

```twig
{% for row in calendar_events() %}
  {{ row.start|date('d-m-Y H:i') }} — {{ row.title }}
{% endfor %}
```

Or with custom values:

```twig
{% set rows = calendar_events(5, 365) %}
```

The arguments are the maximum number of rows (capped at 200) and the horizon
in days. Omit them to use the page or plugin defaults.

`row` contains: `start`, `end`, `title`, `url`, `location`, `summary`,
`page`.

The `calendar_time` filter formats a date-like value as `H:i` and returns an
empty string for missing or invalid values, so templates can safely render an
optional end time:

```twig
{{ page.header.end|calendar_time }}
```

## Configuration

Per calendar page (or via Admin):

```yaml
limit: 10            # maximum number of rows to show
horizon_days: 180    # how far ahead to search
```

Defaults for all calendar pages: `user/config/plugins/simplecalendar.yaml`
or Admin → Plugins → SimpleCalendar:

```yaml
enabled: true
load_css: true
default_limit: 10
default_horizon_days: 180
cleanup_days: 0
```

## Automatic cleanup (opt-in)

Cleanup is **off by default**. Set **Delete past events after (days)** to a
positive number to enable it; `0` keeps event pages forever.

When enabled, an event page is permanently deleted once its last occurrence is
older than the configured number of days. The **entire page folder is
deleted**, including `event.md`, all media and PDF files, and any pages nested
inside it. Only
published event pages with a valid explicit `date` header are considered.
Undated pages are never deleted, and unpublishing an event is a safe way to
archive it.

Cleanup runs daily through Grav's scheduler. With caching enabled, it can also
run on a normal front-end request, so no cron is needed. With caching disabled,
only the scheduler runs it. Treat this as permanent deletion and keep backups
if you archive old events.

## Security: trusted authors

The templates render page body content with `|raw` so that Markdown and HTML
(links, headings, embeds) keep working. This is safe only when page authors
are trusted.

The plugin has no front-end editing, comments, or upload form. Page creation
and editing are handled by Grav Admin and its ACL. Only grant page
create/update permissions to trusted, authenticated accounts, and do not
expose Admin or a page editor to untrusted users. If you must accept
untrusted HTML, sanitize it before saving.

## Limitations (by design)

- Anything further ahead than `horizon_days` only appears in the list later.
- No subscription feed (`.ics`) — visitors read the page.

## Known issues

- Unpublished events may still appear in `calendar_events()`. Unpublishing does
  not reliably hide an event from the calendar yet. A fix is planned for 0.1.2.

## Uninstalling

Disable the plugin in Admin, delete `user/plugins/simplecalendar/`, and
optionally `user/config/plugins/simplecalendar.yaml`. The pages remain.

## License

MIT, see [LICENSE](LICENSE).
