<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * When a device's config was last changed. Anything that it does not say is null.
 */
final readonly class ConfigChange
{
    /**
     * @param string|null $user Who changed it
     * @param bool|null $isSaved Whether it would still be there after a restart
     */
    public function __construct(public ?\DateTimeImmutable $time, public ?string $user = null, public ?bool $isSaved = null)
    {
    }
}
