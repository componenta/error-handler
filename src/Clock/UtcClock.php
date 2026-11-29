<?php

declare(strict_types=1);

namespace Componenta\Error\Clock;

use Componenta\Clock\Clock;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/** Compatibility adapter for the public UTC clock class. */
final readonly class UtcClock implements ClockInterface
{
    private Clock $clock;

    public function __construct()
    {
        $this->clock = new Clock();
    }

    public function now(): DateTimeImmutable
    {
        return $this->clock->now();
    }
}
