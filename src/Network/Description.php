<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * An interface's description, if it is written in the way that LibreNMS and Observium use. For example:
 *
 * Core: router2 [10G] (By the east route) {CCT-1234}
 */
final readonly class Description
{
    /**
     * @param string $type What is before the colon, in lower case. Usually core, transit, peering or cust, but it can be any word.
     * @param string|null $name What it is connected to
     * @param string|null $speed From [ ], which can also be the kind of service
     * @param string|null $note From ( )
     * @param string|null $circuit From { }, which is the ID of the circuit
     */
    public function __construct(
        public string $type,
        public ?string $name,
        public ?string $speed = null,
        public ?string $note = null,
        public ?string $circuit = null,
    ) {
    }

    /** Null if it does not start with a word and a colon */
    public static function parse(?string $text): ?self
    {
        if ($text === null || preg_match('/^\s*([a-z][a-z0-9_-]*)\s*:(.*)$/is', $text, $m) !== 1) {
            return null;
        }

        $rest = $m[2];
        $take = function (string $open, string $close) use (&$rest): ?string {
            $found = null;
            $rest = (string) preg_replace_callback("/\\$open([^\\$close]*)\\$close/", function (array $m) use (&$found): string {
                $found ??= self::text($m[1]);

                return ' ';
            }, $rest);

            return $found;
        };
        [$speed, $note, $circuit] = [$take('[', ']'), $take('(', ')'), $take('{', '}')];

        return new self(strtolower($m[1]), self::text($rest), $speed, $note, $circuit);
    }

    private static function text(string $text): ?string
    {
        $text = trim((string) preg_replace('/\s+/', ' ', $text));

        return $text === '' ? null : $text;
    }
}
