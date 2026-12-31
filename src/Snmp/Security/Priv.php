<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Security;

/**
 * How SNMP v3 messages are encrypted
 */
final readonly class Priv
{
    public function __construct(
        public PrivProtocol $protocol,
        #[\SensitiveParameter] public string $passphrase,
    ) {
    }

    public static function des(#[\SensitiveParameter] string $passphrase): self
    {
        return new self(PrivProtocol::Des, $passphrase);
    }

    public static function aes128(#[\SensitiveParameter] string $passphrase): self
    {
        return new self(PrivProtocol::Aes128, $passphrase);
    }
}
