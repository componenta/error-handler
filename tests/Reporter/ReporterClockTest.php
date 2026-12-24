<?php

declare(strict_types=1);

namespace Componenta\Error\Tests\Reporter;

use Componenta\Error\ErrorOccurrence;
use Componenta\Error\Context\CliContext;
use Componenta\Error\Event\ErrorEventInterface;
use Componenta\Error\Event\ErrorListener;
use Componenta\Error\Event\Provider\ArrayErrorListenerProvider;
use Componenta\Error\Reporter\ErrorReporter;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use RuntimeException;

final class ReporterClockTest extends TestCase
{
    public function testReporterUsesTheInjectedClockAndSharesOneTimestamp(): void
    {
        $instant = new DateTimeImmutable('2026-02-03T04:05:06.123456+03:00');
        $clock = $this->createMock(ClockInterface::class);
        $clock->expects(self::once())->method('now')->willReturn($instant);
        $listeners = [];
        $events = [];
        for ($i = 0; $i < 2; ++$i) {
            $listeners[] = ErrorListener::createFrom(
                static function (ErrorEventInterface $event) use (&$events): void {
                    $events[] = $event;
                },
            );
        }

        (new ErrorReporter(new ArrayErrorListenerProvider([\Throwable::class => $listeners]), clock: $clock))->report(new ErrorOccurrence(new RuntimeException(), 'ERR-test'), CliContext::fromArgv());
        self::assertCount(2, $events);
        self::assertSame($events[0], $events[1]);
        self::assertSame($instant, $events[0]->timestamp);
    }

    public function testDefaultReporterTimestampsEventsInUtcRegardlessOfTheProcessTimezone(): void
    {
        $now = null;
        $listener = ErrorListener::createFrom(static function (ErrorEventInterface $event) use (&$now): void {
            $now = $event->timestamp;
        });
        $timezone = date_default_timezone_get();
        try {
            date_default_timezone_set('Asia/Tokyo');
            $before = time();
            $reporter = new ErrorReporter(new ArrayErrorListenerProvider([\Throwable::class => [$listener]]));
            $reporter->report(new ErrorOccurrence(new RuntimeException(), 'ERR-utc'), CliContext::fromArgv());
        } finally {
            date_default_timezone_set($timezone);
        }

        self::assertInstanceOf(DateTimeImmutable::class, $now);
        self::assertSame('UTC', $now->getTimezone()->getName());
        self::assertGreaterThanOrEqual($before, $now->getTimestamp());
        self::assertLessThanOrEqual(time(), $now->getTimestamp());
    }
}
