<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * @internal
 */
final class Help
{
    private const int WIDTH = 100;

    public static function all(): string
    {
        $checks = array_map(fn (string $class): string => new $class()->description(), Application::CHECKS);

        return implode("\n\n", [
            'Checks a switch or router for Nagios, whoever made it, using Parley',
            'check_parley <check> --host <host> [options]',
            'The checks are:',
            self::table($checks),
            'For the options of one of them: check_parley <check> --help',
            'https://opensolutions.github.io/parley/nagios/getting-started',
        ]);
    }

    public static function check(string $name, Check $check): string
    {
        $own = $check->options();
        $common = Application::options();
        $credentials = array_map(fn (Option $option) => $option->name, Credentials::options());
        $isCredential = fn (Option $option) => in_array($option->name, $credentials, true);

        return implode("\n\n", array_filter([
            $check->description(),
            "check_parley $name --host <host> [options]",
            $own === [] ? null : "Options for this check:\n\n" . self::options($own),
            "Options for any check:\n\n" . self::options(array_values(array_filter($common, fn (Option $option) => !$isCredential($option)))),
            "How to log in:\n\n" . self::options(array_values(array_filter($common, $isCredential))),
            "A RANGE is as for any Nagios plugin: 80 is more than 80, 10: is less than 10, and 10:20 is outside of those.",
        ]));
    }

    /**
     * @param list<Option> $options
     */
    private static function options(array $options): string
    {
        $rows = [];
        foreach ($options as $option) {
            $name = ($option->short === null ? '' : "-$option->short, ") . "--$option->name" . ($option->value === null ? '' : "=$option->value");
            $rows[$name] = $option->description . ($option->default === null ? '' : (str_ends_with($option->description, '.') ? '' : '.') . " The default is $option->default.");
        }

        return self::table($rows);
    }

    /**
     * @param array<string, string> $rows
     */
    private static function table(array $rows): string
    {
        $width = max(array_map(strlen(...), array_keys($rows)));
        $lines = [];
        foreach ($rows as $name => $text) {
            $text = wordwrap($text, self::WIDTH - $width, "\n" . str_repeat(' ', $width + 6));
            $lines[] = '    ' . str_pad($name, $width) . "  $text";
        }

        return implode("\n", $lines);
    }
}
