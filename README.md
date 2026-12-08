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
  short description, recurrence).
- `calendar_events()` in Twig returns the upcoming events, including
  expanded recurrences.
- CSS is loaded automatically (can be turned off in the plugin settings).
- Past events can optionally be deleted automatically; cleanup is off by default.

## Adding an event

**Via Admin**: Pages → Calendar → New → template **Event**. You get fields
for title, start, end, location, short description, and recurrence.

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

Put files that belong to the activity (PDF, photo, programme) in the same
directory. They appear as download links on the detail page.

## Recurrence

`repeat: weekly | biweekly | monthly`, optionally with `repeat_until`:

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

- Weekly/biweekly: the same weekday.
- Monthly: the same day of the month; months without that day are
  skipped.
- `repeat_until` must be on or after the event start date. Admin rejects a
  page where it is earlier. An earlier value already in a page is treated as
  a one-time event; an unparseable value is never auto-deleted.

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

`row` contains: `start`, `end`, `title`, `url`, `location`, `summary`,
`recurring`, `page`.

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
deleted**, including `event.md` and every media/PDF file in it. Only published,
real pages with the `event` template and a valid explicit `date` header are
considered; undated event pages are never deleted, and unpublishing is a safe
way to archive an event. For a recurring event the last occurrence comes from
`repeat_until`; a recurring event without `repeat_until` is never removed.

Cleanup runs daily through Grav's scheduler. When caching is enabled, it also
runs at most once a day on a normal front-end request, so it works without
cron. A lock prevents concurrent runs. With caching disabled, only the
scheduler runs it. Treat this as permanent deletion and keep backups if you
archive old events.

## Security: trusted authors

The templates render page body content with `|raw` so that Markdown and HTML
(links, headings, embeds) keep working. This is safe only when page authors
are trusted.

The plugin has no front-end editing, comments, or upload form. Page creation
and editing are handled by Grav Admin and its ACL. Only grant page
create/update permissions to trusted, authenticated accounts, and do not
expose Admin or a page editor to untrusted users. If you must accept
untrusted HTML, sanitize it before saving.

## Changing the page template

In Admin, open the page and go to the **Advanced** tab. The **Page template**
dropdown lets you switch the page to another template later. Choosing a
different template renames the page file (for example `calendar.md` to
`blog.md`), so the page is rendered with that template instead.

## Limitations (by design)

- **Monthly** = the same day of the month. Months without that day are
  skipped; "last Friday of the month" is not possible.
- **No exceptions**: to cancel a week, remove it from the template or create
  it as a separate page.
- Anything further ahead than `horizon_days` only appears in the list later.
- No subscription feed (`.ics`) — visitors read the page.

## Uninstalling

Disable the plugin in Admin, delete `user/plugins/simplecalendar/`, and
optionally `user/config/plugins/simplecalendar.yaml`. The pages remain.

## License

MIT, see [LICENSE](LICENSE).
