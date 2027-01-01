<?php

declare(strict_types=1);

namespace Parley\Nagios;

/**
 * What a check has found, and how Nagios wants to be told. That is one line, with any performance data at the end, and then as many more as
 * there are to say.
 *
 * @see https://assets.nagios.com/downloads/nagioscore/docs/nagioscore/4/en/pluginapi.html
 */
final class Report
{
    /** How many problems are on the first line, which is what is in most emails and all texts */
    private const int ON_FIRST_LINE = 5;

    /** In bytes. Nagios ignores anything over 8 KB. */
    private const int MAX_LENGTH = 8000;

    /** @var list<array{Status, string}> */
    private array $problems = [];

    /** @var list<string> What is on the first line if nothing is wrong */
    private array $summary = [];

    /** @var list<string> Only for --verbose */
    private array $details = [];

    /** @var array<string, string> By label */
    private array $performance = [];

    public function add(Status $status, string $message): void
    {
        if ($status !== Status::Ok) {
            $this->problems[] = [$status, Text::clean($message)];
        }
    }

    public function warning(string $message): void
    {
        $this->add(Status::Warning, $message);
    }

    public function critical(string $message): void
    {
        $this->add(Status::Critical, $message);
    }

    /** For what could not be found out */
    public function unknown(string $message): void
    {
        $this->add(Status::Unknown, $message);
    }

    /** What there is to say if nothing is wrong. For example: 5 fans */
    public function summary(string $message): void
    {
        $this->summary[] = Text::clean($message);
    }

    /** Everything that was looked at, for someone who is setting this up */
    public function detail(string $message): void
    {
        $this->details[] = Text::clean($message);
    }

    /**
     * Compares a measurement with the thresholds, and keeps it for graphs
     *
     * @param string $label For the graph. For example: Routing Engine 0
     * @param string $unit One that Nagios knows: %, s, B, c for a counter, or none
     * @param string $message For a person. For example: CPU Routing Engine 0 is at 95%
     */
    public function measure(
        string $label,
        float $value,
        string $unit,
        ?Range $warning,
        ?Range $critical,
        string $message,
    ): Status {
        $status = Status::compare($value, $warning, $critical);
        $this->add($status, $message);
        $this->detail($message);
        $this->performance($label, $value, $unit, $warning, $critical);

        return $status;
    }

    public function performance(string $label, float $value, string $unit = '', ?Range $warning = null, ?Range $critical = null): void
    {
        // these would end the label
        $label = str_replace(["'", '='], '', Text::clean($label));
        // as it would be 0%;0%, and so on
        $limits = rtrim("$warning;$critical", ';');

        $this->performance[$label] = "'$label'=" . Text::number($value) . $unit . ($limits === '' ? '' : ";$limits");
    }

    public function status(): Status
    {
        return array_reduce($this->problems, fn (Status $worst, array $problem) => $worst->worst($problem[0]), Status::Ok);
    }

    /**
     * @param bool $isVerbose Whether to have everything that was looked at
     * @param Status $most Nothing is worse than this
     */
    public function result(bool $isVerbose = false, Status $most = Status::Critical, bool $hasPerformance = true): Result
    {
        $problems = array_map(fn (array $problem) => [$problem[0]->rank() > $most->rank() ? $most : $problem[0], $problem[1]], $this->problems);
        // stable, and so those which are as bad as each other stay in order
        usort($problems, fn (array $a, array $b) => $b[0]->rank() <=> $a[0]->rank());
        $status = $problems[0][0] ?? Status::Ok;

        $messages = array_column($problems, 1);
        $first = $messages === [] ? implode(', ', $this->summary) : implode('; ', array_slice($messages, 0, self::ON_FIRST_LINE));
        if (count($messages) > self::ON_FIRST_LINE) {
            $first .= '; and ' . count($messages) - self::ON_FIRST_LINE . ' more';
        }

        $lines = count($messages) > 1 ? array_map(fn (array $problem) => "{$problem[0]->label()}: $problem[1]", $problems) : [];
        if ($isVerbose && $this->details !== []) {
            $lines = [...$lines, ...$lines === [] ? [] : [''], ...$this->details];
        }

        return new Result($status, self::fit($status->label() . ($first === '' ? '' : ": $first"), $lines, $hasPerformance ? array_values($this->performance) : []));
    }

    /**
     * Leaves out whatever there is no room for, and whole values rather than part of one
     *
     * @param list<string> $lines
     * @param list<string> $performance
     */
    private static function fit(string $first, array $lines, array $performance): string
    {
        $first = strlen($first) > self::MAX_LENGTH / 2 ? substr($first, 0, self::MAX_LENGTH / 2) . '...' : $first;
        $left = self::MAX_LENGTH - strlen($first);

        // what is wrong matters more than the graphs
        $more = '';
        foreach ($lines as $i => $line) {
            if (strlen($more) + strlen($line) + 1 > $left * 0.6) {
                $more .= "\n... and " . count($lines) - $i . ' more lines';
                break;
            }
            $more .= "\n$line";
        }
        $left -= strlen($more) + 3;

        $data = '';
        foreach ($performance as $value) {
            if (strlen($data) + strlen($value) + 1 > $left) {
                break;
            }
            $data .= ($data === '' ? '' : ' ') . $value;
        }

        return $first . ($data === '' ? '' : " | $data") . $more;
    }
}
