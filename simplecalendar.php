<?php

namespace Grav\Plugin;

use Grav\Common\Filesystem\Folder;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Common\Plugin;
use RocketTheme\Toolbox\Event\Event;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * Calendar — simple, page-based calendar.
 *
 * No database and no .ics: every event is an ordinary Grav page with a date.
 * Recurring events are expanded here and passed to the templates as the
 * Twig function `calendar_events()`.
 */
class SimpleCalendarPlugin extends Plugin
{
    private const REPEAT_VALUES = ['weekly', 'biweekly', 'monthly'];
    private const MAX_CLEANUP_DAYS = 36500;

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onPluginsInitialized' => ['onPluginsInitialized', 0],
        ];
    }

    public function onPluginsInitialized(): void
    {
        // Do not put this behind isAdmin(): Admin2/API requests do not register
        // an 'admin' service, which would mean the templates and blueprints no
        // longer appear in the template list of the new Admin.
        $this->enable([
            'onGetPageBlueprints' => ['onGetPageBlueprints', 0],
            'onGetPageTemplates' => ['onGetPageTemplates', 0],
            'onTwigTemplatePaths' => ['onTwigTemplatePaths', 0],
            'onTwigInitialized' => ['onTwigInitialized', 0],
            'onTwigSiteVariables' => ['onTwigSiteVariables', 0],
            'onPagesInitialized' => ['onPagesInitialized', 0],
            'onSchedulerInitialized' => ['onSchedulerInitialized', 0],
            'onAdminSave' => ['onAdminSave', 0],
            'onFlexObjectBeforeSave' => ['onFlexObjectBeforeSave', 0],
        ]);
    }

    public function onGetPageBlueprints(Event $event): void
    {
        $types = $this->eventTypes($event);

        if ($types !== null) {
            $types->scanBlueprints('plugin://simplecalendar/blueprints');
        }
    }

    public function onGetPageTemplates(Event $event): void
    {
        $types = $this->eventTypes($event);

        if ($types !== null) {
            $types->scanTemplates('plugin://simplecalendar/templates');
        }
    }

    /**
     * Grav 2 uses TypesEvent with a public $types property; the ArrayAccess
     * of Event only reads its internal $items. Hence the property first, with
     * array access as a fallback for older versions.
     *
     * @return mixed
     */
    private function eventTypes(Event $event)
    {
        if (isset($event->types)) {
            return $event->types;
        }

        return $event instanceof \ArrayAccess ? ($event['types'] ?? null) : null;
    }

    public function onTwigTemplatePaths(): void
    {
        $this->grav['twig']->twig_paths[] = __DIR__ . '/templates';
    }

    public function onTwigInitialized(): void
    {
        $twig = $this->grav['twig']->twig;
        $twig->addFunction(
            new TwigFunction('calendar_events', [$this, 'getEvents'])
        );
        $twig->addFilter(
            new TwigFilter('calendar_time', [$this, 'formatTime'])
        );
    }

    public function onTwigSiteVariables(): void
    {
        if (!isset($this->grav['assets'])) {
            return;
        }

        if (!$this->config->get('plugins.simplecalendar.load_css', true)) {
            return;
        }

        $page = $this->grav['page'] ?? null;

        if (!$page instanceof PageInterface || !in_array($page->template(), ['calendar', 'event'], true)) {
            return;
        }

        $this->grav['assets']->addCss('plugin://simplecalendar/assets/agenda.css');
    }

    /**
     * Deletes stale event pages at most once a day on front-end requests.
     *
     * Cleanup is opt-in (`cleanup_days` must be greater than 0). The cache is
     * also the daily guard: without it the front-end fallback would scan every
     * page on every hit, so in that case only the scheduler job runs.
     */
    public function onPagesInitialized(): void
    {
        $days = $this->cleanupDays();

        if ($days <= 0 || $this->isAdminRequest()) {
            return;
        }

        if (!$this->grav['config']->get('system.cache.enabled', true)) {
            return;
        }

        $cache = $this->grav['cache'] ?? null;

        if ($cache === null) {
            return;
        }

        try {
            $last = (int) $cache->fetch('calendar-cleanup-last');
        } catch (\Throwable $e) {
            $this->logError('Calendar cleanup: cannot read the last-run timestamp: ' . $e->getMessage());
            return;
        }

        if ($last > time() - 86400) {
            return;
        }

        $this->cleanupStaleEvents();
    }

    /**
     * Admin2/API requests do not always register Grav's admin service, so the
     * plain isAdmin() check is not enough for the cleanup guard.
     */
    private function isAdminRequest(): bool
    {
        if ($this->isAdmin() || $this->isCli()) {
            return true;
        }

        $uri = $this->grav['uri'] ?? null;
        $route = trim((string)($uri !== null ? $uri->path() : ''), '/');

        foreach (['plugins.admin.route' => 'admin', 'plugins.api.route' => 'api'] as $key => $default) {
            $prefix = $this->grav['config']->get($key, $default);

            if (!is_string($prefix)) {
                continue;
            }

            $prefix = trim($prefix, '/');

            if ($prefix !== '' && ($route === $prefix || strpos($route, $prefix . '/') === 0)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Registers the daily cleanup job with the Grav scheduler.
     */
    public function onSchedulerInitialized(Event $event): void
    {
        if ($this->cleanupDays() <= 0) {
            return;
        }

        $scheduler = $event['scheduler'] ?? null;

        if ($scheduler === null) {
            return;
        }

        $job = $scheduler->addFunction([$this, 'cleanupStaleEvents'], [], 'calendar-cleanup');
        $job->at('15 3 * * *');
        $job->output('logs/calendar-cleanup.out');
        $job->backlink('/plugins/calendar');
    }

    /**
     * Rejects invalid event dates while a page is saved in Admin.
     */
    public function onAdminSave(Event $event): void
    {
        $page = $event['page'] ?? $event['object'] ?? null;
        $this->validateEventPage($page);
    }

    /**
     * Rejects invalid event dates for Flex pages saved through Admin2/API.
     */
    public function onFlexObjectBeforeSave(Event $event): void
    {
        $this->validateEventPage($event['object'] ?? null);
    }

    /**
     * Permanently deletes event pages whose last occurrence is older than the
     * configured number of days. Returns the number of deleted pages.
     */
    public function cleanupStaleEvents(): int
    {
        $days = $this->cleanupDays();

        if ($days <= 0) {
            return 0;
        }

        $pages = $this->grav['pages'] ?? null;

        if ($pages === null) {
            return 0;
        }

        $cache = $this->grav['cache'] ?? null;
        $lock = $this->acquireCleanupLock();

        if ($lock === false || $lock === null) {
            // Another run holds the lock, or the lock cannot be created. Mark
            // the attempt so a broken lock does not retry on every request.
            $this->markCleanupDone($cache);
            return 0;
        }

        $deleted = 0;

        try {
            $tz = $this->timezone();
            $cutoff = (new \DateTimeImmutable('now', $tz))
                ->modify("-{$days} days")
                ->setTime(0, 0);

            foreach ($pages->all() as $page) {
                if (!$page instanceof PageInterface) {
                    continue;
                }

                try {
                    if (!$this->isEventPage($page) || !$page->published() || !$this->isStaleEvent($page, $cutoff, $tz)) {
                        continue;
                    }

                    $path = $page->path();

                    if (!is_string($path) || $path === '') {
                        continue;
                    }

                    if (Folder::delete($path)) {
                        $deleted++;
                        $this->logInfo(sprintf('Calendar cleanup deleted stale event page: %s', $path));
                    }
                } catch (\Throwable $e) {
                    $path = $page->path();
                    $this->logError(sprintf(
                        'Calendar cleanup failed for %s: %s',
                        is_string($path) && $path !== '' ? $path : 'unknown page',
                        $e->getMessage()
                    ));
                }
            }

        } catch (\Throwable $e) {
            $this->logError('Calendar cleanup aborted: ' . $e->getMessage());
        } finally {
            if ($deleted > 0 && $cache !== null) {
                try {
                    $cache->clear();
                } catch (\Throwable $e) {
                    $this->logError('Calendar cleanup: could not clear the cache: ' . $e->getMessage());
                }
            }

            $this->markCleanupDone($cache);
            $this->releaseCleanupLock($lock);
        }

        return $deleted;
    }

    /**
     * Determines whether an event's last occurrence lies before the cutoff.
     */
    private function isStaleEvent(PageInterface $page, \DateTimeImmutable $cutoff, \DateTimeZone $tz): bool
    {
        $header = $page->header();
        $rawStart = $this->headerValue($header, 'date');

        // An event without a valid explicit start date is never deleted. This
        // avoids falling back to the file modification time.
        if (!$this->hasValue($rawStart)) {
            return false;
        }

        $rawStartDate = $this->toDate($rawStart, $tz);

        if ($rawStartDate === null) {
            return false;
        }

        // Use Grav's parsed page date so display and cleanup agree, but let
        // the explicit header date veto an earlier fallback date.
        $start = $this->toDate($page->date(), $tz);

        if ($start === null || $rawStartDate > $cutoff || $start > $cutoff) {
            return false;
        }

        $rawEnd = $this->headerValue($header, 'end');
        $end = $this->toDate($rawEnd, $tz);

        if ($this->hasValue($rawEnd) && $end === null) {
            return false;
        }

        $duration = $end !== null ? max(0, $end->getTimestamp() - $start->getTimestamp()) : 0;
        $last = $end !== null && $end > $start ? $end : $start;

        $repeat = $this->headerValue($header, 'repeat');

        if ($repeat && !in_array($repeat, self::REPEAT_VALUES, true)) {
            return false;
        }

        if ($repeat) {
            $until = $this->toDate($this->headerValue($header, 'repeat_until'), $tz);

            // A series without an end date keeps recurring; never delete it.
            if ($until === null) {
                return false;
            }

            // Never let the calculated last occurrence precede the start.
            if ($until->setTime(0, 0) < $start->setTime(0, 0)) {
                $until = $start;
            }

            $last = $until->setTime((int) $start->format('H'), (int) $start->format('i'));

            if ($duration > 0) {
                $extended = $last->modify("+{$duration} seconds");

                if ($extended !== false) {
                    $last = $extended;
                }
            }
        }

        if ($last < $start) {
            return false;
        }

        return $last < $cutoff;
    }

    /**
     * Validates the date fields of an event page before it is saved.
     *
     * @param mixed $page
     */
    private function validateEventPage($page): void
    {
        if (!$page instanceof PageInterface || $page->template() !== 'event') {
            return;
        }

        $header = $page->header();
        $tz = $this->timezone();

        $rawStart = $this->headerValue($header, 'date');
        if ($this->hasValue($rawStart) && $this->toDate($rawStart, $tz) === null) {
            throw new \RuntimeException('Calendar: the event start date is invalid.');
        }

        $rawEnd = $this->headerValue($header, 'end');
        if ($this->hasValue($rawEnd) && $this->toDate($rawEnd, $tz) === null) {
            throw new \RuntimeException('Calendar: the event end date is invalid.');
        }

        $repeat = $this->headerValue($header, 'repeat');

        if ($repeat && !in_array($repeat, self::REPEAT_VALUES, true)) {
            throw new \RuntimeException('Calendar: "Repeats" must be weekly, biweekly, or monthly.');
        }

        if ($repeat) {
            $rawUntil = $this->headerValue($header, 'repeat_until');
            $until = $this->toDate($rawUntil, $tz);

            if ($this->hasValue($rawUntil) && $until === null) {
                throw new \RuntimeException('Calendar: the "Repeat until" date is invalid.');
            }

            if ($until !== null) {
                // Use the header being saved, not Page::date(): the latter may
                // still hold the pre-save value at this point.
                $start = $this->hasValue($rawStart)
                    ? $this->toDate($rawStart, $tz)
                    : $this->toDate($page->date(), $tz);

                // Compare calendar dates: a date-only repeat end on the start
                // date is allowed and means "only this occurrence".
                if ($start !== null && $until->setTime(0, 0) < $start->setTime(0, 0)) {
                    throw new \RuntimeException('Calendar: "Repeat until" cannot be earlier than the event start date.');
                }
            }
        }
    }

    /**
     * Upcoming events of the current page (its children).
     *
     * @param mixed $limit
     * @param mixed $horizon
     * @return array<int, array<string, mixed>>
     */
    public function getEvents($limit = null, $horizon = null): array
    {
        $page = $this->grav['page'] ?? null;

        if (!$page instanceof PageInterface) {
            return [];
        }

        $config = $this->grav['config'];
        $header = $page->header();

        $limit = $limit ?? $this->headerValue(
            $header,
            'limit',
            $config->get('plugins.simplecalendar.default_limit', 10)
        );
        $horizon = $horizon ?? $this->headerValue(
            $header,
            'horizon_days',
            $config->get('plugins.simplecalendar.default_horizon_days', 180)
        );

        $limit = max(0, min($this->toInt($limit, 10), 200));
        $horizon = max(0, min($this->toInt($horizon, 180), 3650));

        if ($limit === 0) {
            return [];
        }

        $tz = $this->timezone();
        $now = new \DateTimeImmutable('now', $tz);
        $today = $now->setTime(0, 0);

        try {
            $children = $page->collection([
                'items' => '@self.children',
                'order' => ['by' => 'date', 'dir' => 'asc'],
            ]);
        } catch (\Throwable $e) {
            $this->logError('Calendar: could not load child pages: ' . $e->getMessage());
            return [];
        }

        $rows = [];

        for ($d = 0; $d <= $horizon; $d++) {
            $day = $today->modify("+{$d} days");
            $dayRows = [];

            foreach ($children as $event) {
                if (!$event instanceof PageInterface) {
                    continue;
                }

                try {
                    if (!$this->isEventPage($event)) {
                        continue;
                    }

                    $row = $this->occurrenceOn($event, $day, $now, $horizon, $tz);
                } catch (\Throwable $e) {
                    $this->logError(sprintf(
                        'Calendar: could not evaluate event page %s: %s',
                        $event->path() ?? $event->title(),
                        $e->getMessage()
                    ));
                    continue;
                }

                if ($row !== null) {
                    $dayRows[] = $row;
                }
            }

            if ($dayRows === []) {
                continue;
            }

            usort($dayRows, static function (array $a, array $b): int {
                return $a['start'] <=> $b['start'];
            });

            foreach ($dayRows as $row) {
                $rows[] = $row;

                if (count($rows) >= $limit) {
                    return $rows;
                }
            }
        }

        return $rows;
    }

    /**
     * Determines whether an event falls on this day and returns the row.
     *
     * @return array<string, mixed>|null
     */
    private function occurrenceOn(
        PageInterface $event,
        \DateTimeImmutable $day,
        \DateTimeImmutable $now,
        int $horizon,
        \DateTimeZone $tz
    ): ?array {
        $start = $this->toDate($event->date(), $tz);

        if ($start === null) {
            return null;
        }

        $header = $event->header();
        $repeat = $this->headerValue($header, 'repeat');

        if (!in_array($repeat, self::REPEAT_VALUES, true)) {
            $repeat = null;
        }

        $rawUntil = $this->headerValue($header, 'repeat_until');
        $until = $this->toDate($rawUntil, $tz);

        if ($repeat !== null) {
            if ($this->hasValue($rawUntil) && $until === null) {
                // An invalid series end must not hide the event itself.
                $repeat = null;
            } elseif ($until === null) {
                $until = $now->modify("+{$horizon} days")->setTime(23, 59, 59);
            } elseif ($until->setTime(0, 0) < $start->setTime(0, 0)) {
                // An invalid series end must not hide the event itself.
                $repeat = null;
            }
        }

        if ($repeat === null) {
            if ($day->format('Y-m-d') !== $start->format('Y-m-d')) {
                return null;
            }
        } else {
            $seriesDay = $start->setTime(0, 0);

            if ($day < $seriesDay || $day > $until->setTime(0, 0)) {
                return null;
            }

            $sameWeekday = $day->format('N') === $start->format('N');
            $diffDays = (int) $seriesDay->diff($day)->format('%r%a');

            switch ($repeat) {
                case 'weekly':
                    if (!$sameWeekday) {
                        return null;
                    }
                    break;

                case 'biweekly':
                    if (!$sameWeekday || $diffDays % 14 !== 0) {
                        return null;
                    }
                    break;

                case 'monthly':
                    if ($day->format('j') !== $start->format('j')) {
                        return null;
                    }
                    break;

                default:
                    return null;
            }
        }

        $occ = $day->setTime((int) $start->format('H'), (int) $start->format('i'));

        if ($occ < $now) {
            return null;
        }

        $end = $this->toDate($this->headerValue($header, 'end'), $tz);
        $duration = $end !== null ? max(0, $end->getTimestamp() - $start->getTimestamp()) : 0;
        $endTime = null;

        if ($duration > 0) {
            $endTime = $occ->modify("+{$duration} seconds");

            if ($endTime === false) {
                $endTime = null;
            }
        }

        return [
            'start' => $occ,
            'end' => $endTime,
            'title' => $event->title(),
            'url' => $event->url(),
            'location' => $this->headerValue($header, 'location'),
            'summary' => $this->headerValue($header, 'summary'),
            'recurring' => $repeat !== null,
            'page' => $event,
        ];
    }

    /**
     * Formats a date-like value as a time, returning an empty string when the
     * value is missing or cannot be parsed. Used by the event template so an
     * invalid `end` field cannot throw a Twig runtime error.
     *
     * @param mixed $value
     */
    public function formatTime($value): string
    {
        if (!$this->hasValue($value)) {
            return '';
        }

        $date = $this->toDate($value, $this->timezone());

        return $date !== null ? $date->format('H:i') : '';
    }

    /**
     * Reads a header field in the same way from classic pages (stdClass)
     * and Flex pages (Header, ArrayAccess).
     *
     * @param mixed $header
     * @param mixed $default
     * @return mixed
     */
    private function headerValue($header, string $key, $default = null)
    {
        if ($header instanceof \ArrayAccess || is_array($header)) {
            return $header[$key] ?? $default;
        }

        return is_object($header) ? ($header->{$key} ?? $default) : $default;
    }

    /**
     * @param mixed $value
     */
    private function hasValue($value): bool
    {
        return $value !== null && $value !== '' && $value !== false && $value !== [];
    }

    /**
     * @param mixed $value
     */
    private function toInt($value, int $default): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value) && is_finite($value)) {
            return (int) $value;
        }

        if (is_string($value) && is_numeric(trim($value))) {
            return (int) trim($value);
        }

        return $default;
    }

    private function toDate($value, \DateTimeZone $tz): ?\DateTimeImmutable
    {
        try {
            if ($value instanceof \DateTimeInterface) {
                return (new \DateTimeImmutable('@' . $value->getTimestamp()))->setTimezone($tz);
            }

            if (is_int($value) || (is_float($value) && is_finite($value))) {
                return (new \DateTimeImmutable('@' . (int) $value))->setTimezone($tz);
            }

            if (is_string($value)) {
                $value = trim($value);

                if ($value === '') {
                    return null;
                }

                // Accept Unix timestamps, but not short numeric strings such
                // as "2027", which are dates/years rather than timestamps.
                if (preg_match('/^-?\d{9,}$/', $value)) {
                    return (new \DateTimeImmutable('@' . (int) $value))->setTimezone($tz);
                }

                return (new \DateTimeImmutable($value, $tz))->setTimezone($tz);
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    private function timezone(): \DateTimeZone
    {
        $name = $this->grav['config']->get('system.timezone', 'UTC');

        try {
            return new \DateTimeZone(is_string($name) && $name !== '' ? $name : 'UTC');
        } catch (\Throwable $e) {
            $this->logError('Calendar: invalid system timezone, using UTC: ' . $e->getMessage());
            return new \DateTimeZone('UTC');
        }
    }

    private function cleanupDays(): int
    {
        $days = $this->toInt(
            $this->config->get('plugins.simplecalendar.cleanup_days', 0),
            0
        );

        return max(0, min(self::MAX_CLEANUP_DAYS, $days));
    }

    private function isEventPage(PageInterface $page): bool
    {
        return $page->isPage() && $page->template() === 'event';
    }

    /**
     * @return resource|false|null Resource on success, false when another run
     *                              holds the lock, null when the lock cannot be created.
     */
    private function acquireCleanupLock()
    {
        $locator = $this->grav['locator'] ?? null;

        if ($locator === null) {
            $this->logError('Calendar cleanup: resource locator is unavailable.');
            return null;
        }

        try {
            $dir = $locator->findResource('user://data/calendar', true, true);
        } catch (\Throwable $e) {
            $this->logError('Calendar cleanup: cannot prepare the lock directory: ' . $e->getMessage());
            return null;
        }

        if (!is_string($dir) || $dir === '') {
            $this->logError('Calendar cleanup: cannot resolve the lock directory.');
            return null;
        }

        $path = rtrim($dir, '/\\') . '/cleanup.lock';
        $handle = @fopen($path, 'c');

        if ($handle === false) {
            $this->logError('Calendar cleanup: cannot open the lock file: ' . $path);
            return null;
        }

        if (!@flock($handle, LOCK_EX | LOCK_NB)) {
            fclose($handle);
            return false;
        }

        return $handle;
    }

    /**
     * @param resource|false|null $handle
     */
    private function releaseCleanupLock($handle): void
    {
        if (is_resource($handle)) {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /**
     * @param mixed $cache
     */
    private function markCleanupDone($cache): void
    {
        if ($cache === null) {
            return;
        }

        try {
            $cache->save('calendar-cleanup-last', time(), 0);
        } catch (\Throwable $e) {
            $this->logError('Calendar cleanup: cannot save the last-run timestamp: ' . $e->getMessage());
        }
    }

    private function logError(string $message): void
    {
        $log = $this->grav['log'] ?? null;

        if (is_object($log) && method_exists($log, 'error')) {
            try {
                $log->error('[Calendar] ' . $message);
                return;
            } catch (\Throwable $e) {
                // Fall through to error_log().
            }
        }

        error_log('[Calendar] ' . $message);
    }

    private function logInfo(string $message): void
    {
        $log = $this->grav['log'] ?? null;

        if (is_object($log) && method_exists($log, 'info')) {
            try {
                $log->info('[Calendar] ' . $message);
            } catch (\Throwable $e) {
                // Logging must never break cleanup.
            }
        }
    }
}
