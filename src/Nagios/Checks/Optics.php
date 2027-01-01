<?php

declare(strict_types=1);

namespace Parley\Nagios\Checks;

use Parley\Nagios\Check;
use Parley\Nagios\Context;
use Parley\Nagios\Option;
use Parley\Nagios\Range;
use Parley\Nagios\Status;
use Parley\Nagios\Text;
use Parley\Network\Reading;
use Parley\Network\ReadingStatus;

final class Optics implements Check
{
    /**
     * For a transceiver without limits of its own. Those for long distances can work with very little light, and we often do not know
     * which those are, and so this is only what is too low for nearly any of them.
     */
    private const array LIGHT = ['-20:', '-25:'];

    /** Likewise, in C */
    private const array TEMPERATURE = ['~:75', '~:90'];

    public function description(): string
    {
        return 'The light, temperature, voltage and current of the transceivers in ports which are up';
    }

    public function options(): array
    {
        return [
            Option::interface(),
            Option::ignore('interfaces with a name or description'),
            Option::warning('For light received in dBm, in place of the limits of the transceiver. If it has none, this is ' . self::LIGHT[0]),
            Option::critical('For light received in dBm, in place of the limits of the transceiver. If it has none, this is ' . self::LIGHT[1]),
        ];
    }

    public function run(Context $context): void
    {
        $transceivers = 0;

        // no light is normal for a port that is down
        foreach ($context->interfaces($context->device->interfaces->physical()->up()) as $if) {
            $transceiver = $if->transceiver;
            if ($transceiver === null || ($transceiver->lanes === [] && $transceiver->temperature === null)) {
                continue;
            }
            $transceivers++;

            $name = Text::interface($if);
            $readings = ['temperature' => $transceiver->temperature, 'voltage' => $transceiver->voltage];
            foreach ($transceiver->lanes as $lane) {
                $where = count($transceiver->lanes) > 1 ? " on lane $lane->number" : '';
                $readings["light sent$where"] = $lane->txPower;
                $readings["laser current$where"] = $lane->bias;

                // the port is up, and so if this says that there is no light then it cannot measure it
                if ($lane->rxPower !== null && $lane->rxPower->value > Reading::NO_LIGHT) {
                    self::received($context, "$name: light received$where", "$if->name rx" . ($where === '' ? '' : " $lane->number"), $lane->rxPower);
                }
                if ($lane->txPower !== null) {
                    $context->report->performance("$if->name tx" . ($where === '' ? '' : " $lane->number"), $lane->txPower->value);
                }
            }
            foreach (array_filter($readings) as $what => $reading) {
                if ($what === 'temperature' && $reading->status === null) {
                    self::compareWith($context, "$name: $what", $reading, ...array_map(Range::parse(...), self::TEMPERATURE));
                } else {
                    self::compare($context, "$name: $what", $reading);
                }
            }
        }

        if ($transceivers === 0) {
            $context->report->unknown('There are no ports which are up and have a transceiver that measures anything');

            return;
        }
        $context->report->summary(Text::count($transceivers, 'transceiver'));
    }

    private static function received(Context $context, string $what, string $label, Reading $reading): void
    {
        $options = $context->options;
        $isGiven = $options->has('warning') || $options->has('critical');
        [$warning, $critical] = $isGiven || $reading->status !== null
            ? [$options->range('warning'), $options->range('critical')]
            : array_map(Range::parse(...), self::LIGHT);
        $context->report->performance($label, $reading->value, '', $warning, $critical);

        if ($warning === null && $critical === null) {
            self::compare($context, $what, $reading);
        } else {
            self::compareWith($context, $what, $reading, $warning, $critical);
        }
    }

    private static function compareWith(Context $context, string $what, Reading $reading, ?Range $warning, ?Range $critical): void
    {
        $context->report->add(Status::compare($reading->value, $warning, $critical), "$what is $reading");
        $context->report->detail("$what is $reading");
    }

    /** With the transceiver's own limits */
    private static function compare(Context $context, string $what, Reading $reading): void
    {
        $context->report->detail("$what is $reading");
        if (!in_array($reading->status, [ReadingStatus::Warning, ReadingStatus::Alarm], true)) {
            return;
        }

        // which of them it is
        $isLow = $reading->value <= ($reading->lowWarning ?? $reading->lowAlarm ?? -INF);
        $isAlarm = $reading->status === ReadingStatus::Alarm;
        $limit = $isLow ? ($isAlarm ? $reading->lowAlarm : $reading->lowWarning) : ($isAlarm ? $reading->highAlarm : $reading->highWarning);

        $context->report->add(
            $isAlarm ? Status::Critical : Status::Warning,
            "$what is $reading" . ($limit === null ? '' : ', and should be ' . ($isLow ? 'over ' : 'under ') . Text::number($limit)),
        );
    }
}
