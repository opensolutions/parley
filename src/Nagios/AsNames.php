<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * Whose an AS number is, from Team Cymru's service which has these in DNS
 *
 * @see https://www.team-cymru.com/ip-asn-mapping
 */
final class AsNames
{
    private const string STATE = 'as-names';

    /** In seconds. They rarely change, and one without a name could be given one. */
    private const int KEEP = 30 * 86400;
    private const int KEEP_MISSING = 86400;

    /** No more than this in one go, as Nagios is waiting */
    private const int MOST = 20;

    /** @var array<int|string, array{?string, int}>|null The name and when we asked, by AS */
    private ?array $known = null;

    private ?State $state = null;

    private int $asked = 0;
    private bool $isWorking = true;

    /** @var \Closure(string): (list<string>|null) */
    private readonly \Closure $lookup;

    /**
     * @param (\Closure(): State)|null $getState To keep them in. This is only used if there is a name to find.
     * @param (\Closure(string): (list<string>|null))|null $lookup The TXT records for a name, or null if DNS does not work
     */
    public function __construct(private readonly ?\Closure $getState = null, ?\Closure $lookup = null)
    {
        $this->lookup = $lookup ?? self::dns(...);
    }

    /** Null if it does not have one, or we could not find out */
    public function find(?int $as): ?string
    {
        if ($as === null || self::isPrivate($as)) {
            return null;
        }

        $this->known ??= $this->read();
        [$name, $time] = $this->known[$as] ?? [null, 0];
        if (time() - $time < ($name === null ? self::KEEP_MISSING : self::KEEP)) {
            return $name;
        }
        if (!$this->isWorking || $this->asked >= self::MOST) {
            return $name;
        }

        $this->asked++;
        $records = ($this->lookup)("AS$as.asn.cymru.com");
        if ($records === null) {
            // each would otherwise have to time out. An old name is better than none.
            $this->isWorking = false;

            return $name;
        }

        $name = self::parse($records[0] ?? '');
        $this->known[$as] = [$name, time()];
        try {
            $this->state?->write(self::STATE, $this->known);
        } catch (\RuntimeException) {
            // we only have to ask again the next time
        }

        return $name;
    }

    /**
     * @return array<int|string, array{?string, int}>
     */
    private function read(): array
    {
        try {
            $this->state = $this->getState === null ? null : ($this->getState)();
        } catch (\RuntimeException) {
            // names are still worth having if there is nowhere to keep them
        }

        return array_filter($this->state?->read(self::STATE) ?? [], fn (mixed $entry) => is_array($entry) && count($entry) === 2);
    }

    /** For example: Example Networks (AS64500), or just AS64500 */
    public function describe(?int $as): string
    {
        $name = $this->find($as);

        return match (true) {
            $as === null => 'unknown AS',
            $name === null => "AS$as",
            default => "$name (AS$as)",
        };
    }

    /**
     * As in: 64500 | IE | ripencc | 2004-08-24 | EXAMPLE - Example Networks Limited, IE
     */
    private static function parse(string $record): ?string
    {
        $name = trim(explode('|', $record, 5)[4] ?? '');
        $name = (string) preg_replace('/,\s*[A-Z]{2}$/', '', $name);
        // what it is called in the registry is before the name of who it is, if it has both
        $name = Text::clean(explode(' - ', $name, 2)[1] ?? $name);

        return $name === '' ? null : $name;
    }

    /** RFC 6996 and 7300, and those for documentation in RFC 5398 */
    private static function isPrivate(int $as): bool
    {
        return $as <= 0 || $as === 23456 || $as >= 64496 && $as <= 65551 || $as >= 4_200_000_000;
    }

    /**
     * @return list<string>|null
     */
    private static function dns(string $name): ?array
    {
        // the usual is five seconds, twice, for each server
        putenv('RES_OPTIONS=timeout:1 attempts:2');
        $records = @dns_get_record($name, DNS_TXT);

        return $records === false ? null : array_values(array_filter(array_column($records, 'txt'), is_string(...)));
    }
}
