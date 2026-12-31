<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Security;

/**
 * The authentication protocols supported by PHP's SNMP extension
 */
enum AuthProtocol: string
{
    case Md5 = 'MD5';
    case Sha1 = 'SHA';
    case Sha256 = 'SHA256';
    case Sha512 = 'SHA512';
}
