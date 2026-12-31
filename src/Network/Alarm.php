<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * An alarm that the device itself has raised, such as with a light on the front. It may not say what it is about.
 */
final readonly class Alarm
{
    /**
     * @param int|null $count How many there are of this severity
     * @param \DateTimeImmutable|null $since Null if we do not know
     */
    public function __construct(public Severity $severity, public ?int $count = null, public ?\DateTimeImmutable $since = null)
    {
    }
}
