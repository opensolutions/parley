<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * A regular expression, as someone would write one in a config file: without delimiters, and where capitals do not matter
 */
final readonly class Pattern
{
    private function __construct(private string $regex)
    {
    }

    public static function parse(string $text): self
    {
        $regex = '~' . str_replace('~', '\~', $text) . '~iu';
        if (@preg_match($regex, '') === false) {
            throw new UsageException("This is not a regular expression: $text");
        }

        return new self($regex);
    }

    /** Whether any of these do */
    public function matches(?string ...$texts): bool
    {
        // descriptions are not always valid UTF-8, and would then never match
        return array_any($texts, fn (?string $text) => $text !== null && preg_match($this->regex, Text::clean($text)) === 1);
    }
}
