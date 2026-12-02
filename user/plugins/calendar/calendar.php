<?php

namespace Grav\Plugin;

use Grav\Common\Filesystem\Folder;
use Grav\Common\Page\Interfaces\PageInterface;
use Grav\Common\Plugin;
use RocketTheme\Toolbox\Event\Event;
use Twig\TwigFunction;

/**
 * Calendar — simple, page-based calendar.
 *
 * No database and no .ics: every event is an ordinary Grav page with a date.
 * Recurring events are expanded here and passed to the templates as the
 * Twig function `calendar_events()`.
 */
class CalendarPlugin extends Plugin
{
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
        ]);
    }

    public function onGetPageBlueprints(Event $event): void
    {
        $types = $this->eventTypes($event);

        if ($types !== null) {
            $types->scanBlueprints('plugin://calendar/blueprints');
        }
    }

    public function onGetPageTemplates(Event $event): void
    {
        $types = $this->eventTypes($event);

        if ($types !== null) {
            $types->scanTemplates('plugin://calendar/templates');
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
        $this->grav['twig']->twig->addFunction(
            new TwigFunction('calendar_events', [$this, 'getEvents'])
        );
    }

    public function onTwigSiteVariables(): void
    {
        if (!isset($this->grav['assets'])) {
            return;
        }

        if (!$this->config->get('plugins.calendar.load_css', true)) {
            return;
        }

        $page = $this->grav['page'] ?? null;

        if (!$page instanceof PageInterface || !in_array($page->template(), ['calendar', 'event'], true)) {
            return;
        }

        $this->grav['assets']->addCss('plugin://calendar/assets/agenda.css');
    }

    /**
     * Deletes stale event pages at most once a day on front-end requests.
     *
     * This makes the cleanup work without cron; the scheduler job below is the
     * preferred route when Grav's scheduler is installed.
     */
    public function onPagesInitialized(): void
    {
        $days = $this->cleanupDays();

        if ($days <= 0 || $this->isAdmin()) {
            return;
        }

        $cache = $this->grav['cache'] ?? null;

        if ($cache === null) {
            return;
        }

        $last = (int) $cache->fetch('calendar-cleanup-last');

        if ($last > time() - 86400) {
            return;
        }

        $this->cleanupStaleEvents();

        $cache->save('calendar-cleanup-last', time(), 0);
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

        $tz = new \DateTimeZone($this->grav['config']->get('system.timezone', 'UTC'));
        $cutoff = (new \DateTimeImmutable('now', $tz))
            ->modify("-{$days} days")
            ->setTime(0, 0);

        $deleted = 0;

        foreach ($pages->all() as $page) {
            if (!$page instanceof PageInterface || $page->template() !== 'event') {
                continue;
            }

            if (!$this->isStaleEvent($page, $cutoff, $tz)) {
                continue;
            }

            $path = $page->path();

            if (is_string($path) && $path !== '' && Folder::delete($path)) {
                $deleted++;
            }
        }

        if ($deleted > 0) {
            $cache = $this->grav['cache'] ?? null;

            if ($cache !== null) {
                $cache->clear();
            }
        }

        return $deleted;
    }

    /**
     * Determines whether an event's last occurrence lies before the cutoff.
     */
    private function isStaleEvent(PageInterface $page, \DateTimeImmutable $cutoff, \DateTimeZone $tz): bool
    {
        $header = $page->header();
        $start = $this->toDate($this->headerValue($header, 'date', $page->date()), $tz);

        if ($start === null) {
            return false;
        }

        $end = $this->toDate($this->headerValue($header, 'end'), $tz);
        $duration = $end !== null ? max(0, $end->getTimestamp() - $start->getTimestamp()) : 0;
        $last = $end !== null && $end > $start ? $end : $start;

        if ($this->headerValue($header, 'repeat')) {
            $until = $this->toDate($this->headerValue($header, 'repeat_until'), $tz);

            // A series without an end date keeps recurring; never delete it.
            if ($until === null) {
                return false;
            }

            $last = $until->setTime((int) $start->format('H'), (int) $start->format('i'));

            if ($duration > 0) {
                $last = $last->modify("+{$duration} seconds");
            }
        }

        return $last < $cutoff;
    }

    private function cleanupDays(): int
    {
        return max(0, (int) $this->config->get('plugins.calendar.cleanup_days', 0));
    }

    /**
     * Upcoming events of the current page (its children).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEvents(?int $limit = null, ?int $horizon = null): array
    {
        $page = $this->grav['page'] ?? null;

        if (!$page instanceof PageInterface) {
            return [];
        }

        $config = $this->grav['config'];
        $header = $page->header();

        $limit = $limit ?? (int) $this->headerValue($header, 'limit', $config->get('plugins.calendar.default_limit', 10));
        $horizon = $horizon ?? (int) $this->headerValue($header, 'horizon_days', $config->get('plugins.calendar.default_horizon_days', 180));

        $limit = max(0, min($limit, 200));
        $horizon = max(0, min($horizon, 3650));

        if ($limit === 0) {
            return [];
        }

        $tz = new \DateTimeZone($config->get('system.timezone', 'UTC'));
        $now = new \DateTimeImmutable('now', $tz);
        $today = $now->setTime(0, 0);

        $children = $page->collection([
            'items' => '@self.children',
            'order' => ['by' => 'date', 'dir' => 'asc'],
        ]);

        $rows = [];

        for ($d = 0; $d <= $horizon; $d++) {
            $day = $today->modify("+{$d} days");
            $dayRows = [];

            foreach ($children as $event) {
                $row = $this->occurrenceOn($event, $day, $now, $horizon, $tz);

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
        $until = $this->toDate($this->headerValue($header, 'repeat_until'), $tz)
            ?? $now->modify("+{$horizon} days")->setTime(23, 59, 59);

        if (!$repeat) {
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

        return [
            'start' => $occ,
            'end' => $duration > 0 ? $occ->modify("+{$duration} seconds") : null,
            'title' => $event->title(),
            'url' => $event->url(),
            'location' => $this->headerValue($header, 'location'),
            'summary' => $this->headerValue($header, 'summary'),
            'recurring' => (bool) $repeat,
            'page' => $event,
        ];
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

    private function toDate($value, \DateTimeZone $tz): ?\DateTimeImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return (new \DateTimeImmutable('@' . $value->getTimestamp()))->setTimezone($tz);
        }

        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            return (new \DateTimeImmutable('@' . (int) $value))->setTimezone($tz);
        }

        if (is_string($value) && $value !== '') {
            try {
                return new \DateTimeImmutable($value, $tz);
            } catch (\Exception $e) {
                return null;
            }
        }

        return null;
    }
}
