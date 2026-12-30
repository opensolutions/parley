<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Exception;

/**
 * The device rejected the SNMP v3 credentials, or they do not have access to what was requested
 */
final class AuthenticationException extends SnmpException
{
}
