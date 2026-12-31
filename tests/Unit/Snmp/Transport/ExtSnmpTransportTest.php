<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Tests\Unit\Snmp\Transport;

use OpenSolutions\Parley\Snmp\Client;
use OpenSolutions\Parley\Snmp\Security\Priv;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What we can test without the SNMP extension. See Integration\ExtSnmpTransportTest for the rest.
 */
final class ExtSnmpTransportTest extends TestCase
{
    #[TestWith(['192.0.2.1:161'])]
    #[TestWith(['router01:161'])]
    #[TestWith(['[2001:db8::1]:161'])]
    public function testAPortInTheHostIsRejected(string $host): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Client::v2c($host, 'public');
    }

    public function testEncryptionNeedsAuthentication(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Client::v3('192.0.2.1', 'nms', priv: Priv::aes128('privpass1234'));
    }
}
