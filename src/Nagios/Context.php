<?php

declare(strict_types=1);

namespace Parley\Nagios;

use Parley\Network\Device;
use Parley\Network\InterfaceCollection;
use Parley\Network\NetworkInterface;
use Parley\Network\Problem;
use Parley\Network\ProblemKind;

/**
 * What a check has to work with
 */
final readonly class Context
{
    /**
     * @param string $host As it was given
     * @param \Closure(): State $state
     * @param string $key For the state of this check, for this device and these options
     */
    public function __construct(
        public Device $device,
        public Options $options,
        public Report $report,
        public AsNames $asNames,
        public string $host,
        private \Closure $state,
        private string $key,
        public float $now,
    ) {
    }

    /**
     * What this check kept the last time
     *
     * @return array<string, mixed>|null
     */
    public function recall(): ?array
    {
        return ($this->state)()->read($this->key);
    }

    /**
     * @param array<string, mixed> $values
     */
    public function remember(array $values): void
    {
        ($this->state)()->write($this->key, $values);
    }

    /**
     * Those that --interface and --ignore ask for
     */
    public function interfaces(InterfaceCollection $interfaces): InterfaceCollection
    {
        $only = $this->options->pattern('interface');
        $ignore = $this->options->pattern('ignore');

        return $only === null && $ignore === null ? $interfaces : $interfaces->filter(
            fn (NetworkInterface $if) => ($only === null || $only->matches($if->name, $if->alias)) && $ignore?->matches($if->name, $if->alias) !== true,
        );
    }

    /**
     * Adds what Parley itself finds wrong, of those that --interface and --ignore ask for. A port in a LAG can be asked for with either.
     */
    public function problems(ProblemKind ...$kinds): void
    {
        $only = $this->options->pattern('interface');
        $ignore = $this->options->pattern('ignore');
        foreach ($this->device->problems(...$kinds) as $problem) {
            $if = $problem->interface;
            $isWanted = $only === null || $only->matches($if?->name, $if?->alias, $if?->lag?->name, $if?->lag?->alias);
            if ($isWanted && $ignore?->matches($problem->description, $if?->name, $if?->alias) !== true) {
                $this->report->add(Status::of($problem->severity), $this->describe($problem));
            }
        }
    }

    /**
     * Compares how many there are with --expect
     *
     * @param array<string, array{int, string}> $found How many, and what one is called, by the name that --expect has for it
     */
    public function expect(array $found): void
    {
        foreach ($this->options->counts('expect', array_keys($found)) as $name => $least) {
            [$count, $what] = $found[$name];
            if ($count < $least) {
                $this->report->critical("There should be at least $least $what, and there " . ($count === 1 ? 'is' : 'are') . " $count");
            }
        }
    }

    /** Parley says which interface or AS it is, but not what it is called */
    private function describe(Problem $problem): string
    {
        $alias = Text::clean($problem->interface->alias ?? '');
        // whose it is matters more than its number
        $description = in_array($problem->kind, [ProblemKind::Bgp, ProblemKind::BgpPrefixLimit], true) && !$this->options->has('no-as-names')
            ? (string) preg_replace_callback('/\(AS(\d+)\)/', function (array $m): string {
                $name = $this->asNames->find((int) $m[1]);

                return $name === null ? $m[0] : "($name, AS$m[1])";
            }, $problem->description)
            : $problem->description;

        return $description . ($alias === '' ? '' : " ($alias)");
    }
}
