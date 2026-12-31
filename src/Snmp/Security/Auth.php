<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Security;

/**
 * How an SNMP v3 user is authenticated
 */
final readonly class Auth
{
    public function __construct(
        public AuthProtocol $protocol,
        #[\SensitiveParameter] public string $passphrase,
    ) {
    }

    public static function md5(#[\SensitiveParameter] string $passphrase): self
    {
        return new self(AuthProtocol::Md5, $passphrase);
    }

    public static function sha1(#[\SensitiveParameter] string $passphrase): self
    {
        return new self(AuthProtocol::Sha1, $passphrase);
    }

    public static function sha256(#[\SensitiveParameter] string $passphrase): self
    {
        return new self(AuthProtocol::Sha256, $passphrase);
    }

    public static function sha512(#[\SensitiveParameter] string $passphrase): self
    {
        return new self(AuthProtocol::Sha512, $passphrase);
    }
}
