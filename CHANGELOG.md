# 0.1.1
## 2026-12-25

1. [](#bugfix)
    * Bare numbers in a `date` header, such as `date: 2027`, are no longer read as Unix timestamps, so cleanup cannot delete such events
    * The scheduler job links back to the SimpleCalendar plugin page
    * Events need a `date`: Admin rejects one without it, and the calendar no longer lists pages that lack one
2. [](#improved)
    * Admin limits for rows and horizon match the values the plugin uses
    * The demo club night is dated 2077, so it stays in the future
    * Documented that cleanup deletes the whole event folder, including nested pages
    * Documented a known issue: unpublished events may still appear in the calendar (fix planned for 0.1.2)

# 0.1.0
## 2026-12-08

1. [](#new)
    * Simple, page-based calendar: one Grav page per event, no database and no .ics files
    * `calendar` and `event` templates with Admin blueprints
    * `calendar_events()` Twig function and `calendar_time` filter
    * Optional automatic cleanup of past events (off by default)
    * Grav 2.0 support
