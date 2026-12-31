<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Eapi\Transport;

use OpenSolutions\Parley\Eapi\Exception\CommandException;
use OpenSolutions\Parley\Eapi\Exception\EapiException;
use OpenSolutions\Parley\Exception\AuthenticationException;
use OpenSolutions\Parley\Exception\TimeoutException;

/**
 * Uses PHP's curl extension. The connection is kept, and so later commands are quicker.
 */
final class HttpTransport implements Transport
{
    private ?\CurlHandle $curl = null;

    /**
     * @param string $url For example: https://192.0.2.1/command-api
     * @param bool|string $verify Whether to check the device's certificate, or a file with the certificate of who signed it
     */
    public function __construct(
        private readonly string $url,
        private readonly string $username,
        #[\SensitiveParameter] private readonly string $password,
        private readonly float $timeout = 10.0,
        private readonly bool|string $verify = true,
    ) {
        if ($timeout <= 0) {
            throw new \InvalidArgumentException('The timeout must be more than zero');
        }
    }

    public function run(string $command): array
    {
        // the same version of the output as the command line gives. Otherwise it is the oldest.
        $body = $this->request(json_encode([
            'jsonrpc' => '2.0',
            'method' => 'runCmds',
            'params' => ['version' => 'latest', 'cmds' => [$command], 'format' => 'json'],
            'id' => 'parley',
        ], JSON_THROW_ON_ERROR));

        $response = json_decode($body, true);
        if (is_array($response['error'] ?? null)) {
            throw self::failure($command, $response['error']);
        }

        $output = $response['result'][0] ?? null;

        return is_array($output) ? $output : throw new EapiException("{$this->host()}: This does not look like eAPI");
    }

    private function request(string $body): string
    {
        if (!extension_loaded('curl')) {
            throw new EapiException("PHP's curl extension is not installed");
        }

        $this->curl ??= curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_URL => $this->url,
            CURLOPT_PROTOCOLS_STR => 'https,http',
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_HTTPAUTH => CURLAUTH_BASIC,
            CURLOPT_USERNAME => $this->username,
            CURLOPT_PASSWORD => $this->password,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT_MS => (int) ceil($this->timeout * 1000),
            CURLOPT_SSL_VERIFYPEER => $this->verify !== false,
            CURLOPT_SSL_VERIFYHOST => $this->verify === false ? 0 : 2,
        ] + (is_string($this->verify) ? [CURLOPT_CAINFO => $this->verify] : []));

        $response = curl_exec($this->curl);
        $status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);

        return match (true) {
            curl_errno($this->curl) === CURLE_OPERATION_TIMEDOUT => throw new TimeoutException("{$this->host()}: No response"),
            !is_string($response) => throw new EapiException("{$this->host()}: " . curl_error($this->curl)),
            $status === 401 => throw new AuthenticationException("{$this->host()}: The username or password is wrong"),
            $status !== 200 => throw new EapiException("{$this->host()}: HTTP status $status"),
            default => $response,
        };
    }

    /**
     * @param array<string, mixed> $error
     */
    private static function failure(string $command, array $error): EapiException|AuthenticationException
    {
        // the last of these is for the command that failed
        $data = is_array($error['data'] ?? null) ? $error['data'] : [];
        $details = end($data)['errors'] ?? [];
        $reason = implode(' ', is_array($details) ? array_filter($details, is_string(...)) : []) ?: (string) ($error['message'] ?? 'Unknown error');

        // these have a code of their own only in some versions
        return preg_match('/privileged mode|permission|authori[sz]ation denied|not authori[sz]ed/i', $reason) === 1
            ? new AuthenticationException("This user may not run: $command")
            : new CommandException("$command: $reason");
    }

    private function host(): string
    {
        return (string) parse_url($this->url, PHP_URL_HOST);
    }
}
