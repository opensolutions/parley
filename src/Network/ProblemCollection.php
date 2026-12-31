<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * What is wrong with a device. For example:
 *
 *     $switch->problems()->critical()->isNotEmpty();
 *
 * @extends Collection<int, Problem>
 */
final readonly class ProblemCollection extends Collection
{
    /**
     * @param array<Problem> $problems
     * @internal
     */
    public function __construct(array $problems)
    {
        parent::__construct(array_values($problems));
    }

    public function critical(): self
    {
        return $this->filter(fn (Problem $problem) => $problem->severity === Severity::Critical);
    }

    /** Those of any of these kinds */
    public function ofKind(ProblemKind ...$kinds): self
    {
        return $this->filter(fn (Problem $problem) => in_array($problem->kind, $kinds, true));
    }

    /** Those of this interface itself. For a LAG, this does not include those of its members. */
    public function onInterface(NetworkInterface $interface): self
    {
        return $this->filter(fn (Problem $problem) => $problem->interface === $interface);
    }
}
