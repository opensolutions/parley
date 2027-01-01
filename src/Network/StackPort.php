<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * A port which joins the switches in a stack
 */
final readonly class StackPort
{
    /**
     * @param int|null $member The ID of the switch that this is part of
     * @param bool|null $isEnabled Whether it is not shut down in the config
     */
    public function __construct(public string $name, public ?int $member, public bool $isUp, public ?bool $isEnabled = null)
    {
    }
}
