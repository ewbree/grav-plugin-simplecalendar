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

## Configuration

`user/config/plugins/calendar.yaml` or Admin → Plugins → Calendar:

```yaml
enabled: true
load_css: true
default_limit: 10
default_horizon_days: 180
```

Can be overridden per calendar page with `limit` and `horizon_days`.
