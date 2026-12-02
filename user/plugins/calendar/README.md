# Calendar — Grav plugin

Simple calendar based on ordinary Grav pages. No database, no
`.ics`, no sync and no changes to your theme.

## What it does

- Templates `calendar` and `event` are provided by the plugin.
- Blueprints provide input fields in Admin (date, time, location,
  short description, recurrence).
- `calendar_events()` in Twig returns the upcoming events, including
  expanded recurrences.
- CSS is loaded automatically (can be turned off in the plugin settings).
- Past events can be deleted automatically after a configurable number of days.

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

## Recurrence

`repeat: weekly | biweekly | monthly`, optionally with `repeat_until`.

- Weekly/biweekly: the same weekday.
- Monthly: the same day of the month; months without that day are
  skipped.

## Changing the page template

In Admin, open the page and go to the **Advanced** tab. The **Page template**
dropdown lets you switch the page to another template later. Choosing a
different template renames the page file (for example `calendar.md` to
`blog.md`), so the page is rendered with that template instead.

## Automatic cleanup

Old event pages can be deleted automatically. Set **Delete past events
after (days)** in the plugin settings; the default is 30 days. Use `0` to keep
event pages forever.

An event is removed once its last occurrence is older than the configured
number of days. For a recurring event the last occurrence comes from
`repeat_until`; a recurring event without `repeat_until` is never removed.
The cleanup runs daily through Grav's scheduler, and also at most once a day
on a normal front-end request so it works without cron.

## Configuration

`user/config/plugins/calendar.yaml` or Admin → Plugins → Calendar:

```yaml
enabled: true
load_css: true
default_limit: 10
default_horizon_days: 180
cleanup_days: 30
```

Can be overridden per calendar page with `limit` and `horizon_days`.
