<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Discovery;

use OpenSolutions\Parley\Network\Media;

/**
 * From: show interfaces status
 *
 * @internal
 */
final class EapiMedia implements Media
{
    /** Copper can be a list of speeds, such as 10/100/1000 */
    public ?string $type {
        get => preg_match('/^\d+(?:\.\d+)?G?BASE-\S+$/', $this->rawType ?? '') === 1 ? $this->rawType : null;
    }

    public ?string $rawType {
        get => in_array($this->output['interfaceType'] ?? '', ['', 'N/A', 'Not Present'], true) ? null : $this->output['interfaceType'];
    }

    public null $status {
        get => null;
    }

    public null $available {
        get => null;
    }

    public null $jack {
        get => null;
    }

    public null $autoNegotiationSupported {
        get => null;
    }

    public ?bool $autoNegotiationEnabled {
        get => $this->output['autoNegotiateActive'] ?? null;
    }

    /**
     * @param array<string, mixed> $output
     */
    public function __construct(private readonly array $output)
    {
    }
}
