<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi;

use OpenSolutions\Parley\Eapi\Discovery\Discoverer;
use OpenSolutions\Parley\Eapi\Exception\CommandException;
use OpenSolutions\Parley\Eapi\Transport\HttpTransport;
use OpenSolutions\Parley\Eapi\Transport\ReplayTransport;
use OpenSolutions\Parley\Eapi\Transport\Transport;
use OpenSolutions\Parley\Network\Device;

/**
 * A connection to an Arista switch or router, using its own API. This only ever reads.
 *
 * The device needs this in its config:
 *
 *     management api http-commands
 *        no shutdown
 */
final readonly class Client
{
    public function __construct(public Transport $transport)
    {
    }

    /**
     * @param string $host A name, an IPv4 address or an IPv6 address
     * @param float $timeout In seconds, for each command
     * @param bool|string $verify Whether to check the device's certificate. If it is signed by your own authority, give the file with that
     *                            authority's certificate. With false, anyone in between could pretend to be the device and get the password.
     */
    public static function https(
        string $host,
        string $username,
        #[\SensitiveParameter] string $password,
        int $port = 443,
        float $timeout = 10.0,
        bool|string $verify = true,
    ): self {
        $host = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? "[$host]" : $host;
        if (preg_match('/^(\[[0-9a-f:.]+\]|[a-z0-9._-]+)$/i', $host) !== 1) {
            throw new \InvalidArgumentException('The host must be just a name or an address');
        }

        return new self(new HttpTransport("https://$host:$port/command-api", $username, $password, $timeout, $verify));
    }

    /**
     * Use recorded output rather than a real device. See ReplayTransport for the format.
     */
    public static function replay(string $directory): self
    {
        return new self(new ReplayTransport($directory));
    }

    /**
     * The device, its interfaces, etc. as of now. Get it again for new values.
     */
    public function device(): Device
    {
        return new Device(new Discoverer($this->transport));
    }

    /**
     * The output of any other show command
     *
     * @param string $command For example: show ntp status
     * @return array<string, mixed>
     * @throws CommandException If the device could not run it
     */
    public function show(string $command): array
    {
        if (preg_match('/^show\s[^\r\n|>]+$/i', $command) !== 1) {
            throw new \InvalidArgumentException('Only show commands can be used, and without | or >');
        }

        return $this->transport->run($command);
    }
}
