<?php

declare(strict_types=1);

namespace OpenSolutions\Snmp\Security;

/**
 * The privacy (encryption) protocols supported by PHP's SNMP extension
 */
enum PrivProtocol: string
{
    case Des = 'DES';
    case Aes128 = 'AES';
}
