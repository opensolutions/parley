<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * Something which can be given on the command line
 */
final readonly class Option
{
    /**
     * @param string $name Without the dashes. For example: warning
     * @param string|null $value What its value is called in the help, or null if it does not have one
     * @param string|null $default For the value. Null is that there is none.
     * @param string|null $short One letter
     */
    public function __construct(
        public string $name,
        public ?string $value,
        public string $description,
        public ?string $default = null,
        public ?string $short = null,
    ) {
    }

    public static function warning(string $description, ?string $default = null): self
    {
        return new self('warning', 'RANGE', $description, $default, 'w');
    }

    public static function critical(string $description, ?string $default = null): self
    {
        return new self('critical', 'RANGE', $description, $default, 'c');
    }

    /**
     * @param string $what For example: interfaces with a name or description
     */
    public static function ignore(string $what): self
    {
        return new self('ignore', 'REGEX', "Leave out $what which matches this");
    }

    public static function interface(): self
    {
        return new self('interface', 'REGEX', 'Only interfaces with a name or description which matches this');
    }

    /**
     * @param list<string> $names
     */
    public static function expect(array $names, string $example): self
    {
        return new self('expect', 'LIST', 'How many there should be at least, and critical if there are fewer. Any of ' . implode(', ', $names) . ". For example: $example");
    }

    /**
     * @param list<string> $names
     */
    public static function skip(array $names): self
    {
        return new self('skip', 'LIST', 'Do not check these. Any of ' . implode(', ', $names) . ', with a comma between them.');
    }
}
