<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * What was given on the command line
 */
final readonly class Options
{
    /**
     * @param array<string, Option> $known By name
     * @param array<string, string|true> $given By name
     */
    private function __construct(private array $known, private array $given)
    {
    }

    /**
     * As in: --name value, --name=value, -n value or -nvalue
     *
     * @param list<string> $arguments
     * @param list<Option> $options
     */
    public static function parse(array $arguments, array $options): self
    {
        $known = $short = $given = [];
        foreach ($options as $option) {
            $known[$option->name] = $option;
            if ($option->short !== null) {
                $short[$option->short] = $option;
            }
        }

        while ($arguments !== []) {
            $argument = array_shift($arguments);
            // as Nagios gives for an argument which is not used
            if ($argument === '') {
                continue;
            }

            if (preg_match('/^--([a-z0-9-]+)(?:=(.*))?$/s', $argument, $m, PREG_UNMATCHED_AS_NULL) === 1) {
                $option = $known[$m[1]] ?? null;
                $value = $m[2] ?? null;
            } elseif (preg_match('/^-([a-zA-Z])(.+)?$/s', $argument, $m, PREG_UNMATCHED_AS_NULL) === 1) {
                $option = $short[$m[1]] ?? null;
                $value = $m[2] ?? null;
            } else {
                throw new UsageException("There is nothing for this to be the value of: $argument");
            }

            if ($option === null) {
                throw new UsageException('There is no option ' . explode('=', $argument)[0] . ' here');
            }
            if ($option->value === null) {
                if ($value !== null) {
                    throw new UsageException("--$option->name does not have a value");
                }
                $given[$option->name] = true;
                continue;
            }

            // one which starts with a dash can be a negative number
            if ($value === null && ($arguments === [] || str_starts_with($arguments[0], '--'))) {
                throw new UsageException("--$option->name needs a value");
            }
            $given[$option->name] = $value ?? array_shift($arguments);
        }

        return new self($known, $given);
    }

    public function has(string $name): bool
    {
        return isset($this->given[$name]);
    }

    /** Null if there is neither a value nor a default, or if the value is empty */
    public function get(string $name): ?string
    {
        $value = $this->given[$name] ?? $this->known[$name]->default ?? null;

        return $value === true || $value === '' ? null : $value;
    }

    public function range(string $name): ?Range
    {
        $value = $this->get($name);

        return $value === null ? null : Range::parse($value);
    }

    public function number(string $name): ?float
    {
        $value = $this->get($name);
        if ($value !== null && !is_numeric($value)) {
            throw new UsageException("--$name needs a number, and not $value");
        }

        return $value === null ? null : (float) $value;
    }

    /**
     * @param list<string> $allowed
     * @return list<string>
     */
    public function list(string $name, array $allowed): array
    {
        $values = array_values(array_filter(array_map(trim(...), explode(',', $this->get($name) ?? '')), fn (string $value) => $value !== ''));
        foreach ($values as $value) {
            if (!in_array($value, $allowed, true)) {
                throw new UsageException("--$name does not have $value. It can have: " . implode(', ', $allowed));
            }
        }

        return $values;
    }

    /**
     * What interfaces are for, as their descriptions have it. As in: core,transit
     *
     * @return list<string> In lower case
     */
    public function types(string $name): array
    {
        $types = [];
        foreach (explode(',', strtolower($this->get($name) ?? '')) as $type) {
            $type = trim($type);
            if ($type !== '' && preg_match('/^[a-z][a-z0-9_-]*$/', $type) !== 1) {
                throw new UsageException("--$name cannot have $type. It needs what is before the colon in descriptions, such as: core,transit");
            }
            if ($type !== '') {
                $types[] = $type;
            }
        }

        return $types;
    }

    /**
     * As in: power:2,fans:5
     *
     * @param list<string> $allowed
     * @return array<string, int> By name
     */
    public function counts(string $name, array $allowed): array
    {
        $counts = [];
        foreach (explode(',', $this->get($name) ?? '') as $item) {
            if (trim($item) === '') {
                continue;
            }
            if (preg_match('/^\s*([a-z-]+)\s*:\s*(\d+)\s*$/', $item, $m) !== 1 || !in_array($m[1], $allowed, true)) {
                throw new UsageException("--$name cannot have $item. It needs a name and a number, such as $allowed[0]:2. The names are: " . implode(', ', $allowed));
            }
            $counts[$m[1]] = (int) $m[2];
        }

        return $counts;
    }

    public function pattern(string $name): ?Pattern
    {
        $value = $this->get($name);

        return $value === null ? null : Pattern::parse($value);
    }

    /**
     * What was asked for, so that two services for the same device can be told apart
     *
     * @param list<string> $except Names
     */
    public function fingerprint(array $except): string
    {
        $given = array_diff_key($this->given, array_flip($except));
        ksort($given);

        return hash('xxh128', serialize($given));
    }
}
