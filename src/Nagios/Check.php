<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * One of the things that can be checked
 */
interface Check
{
    /** What it is for, in one line */
    public function description(): string;

    /**
     * @return list<Option> Those which are only for this check
     */
    public function options(): array;

    /** Adds what it finds to the report */
    public function run(Context $context): void;
}
