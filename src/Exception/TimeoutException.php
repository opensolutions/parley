<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Exception;

/**
 * The device did not respond.
 *
 * With SNMP, devices also do not respond when the v1 / v2c community or the v3 encryption passphrase is wrong.
 */
final class TimeoutException extends ParleyException
{
}
