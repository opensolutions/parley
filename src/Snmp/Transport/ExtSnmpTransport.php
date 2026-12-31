<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Snmp\Transport;

use OpenSolutions\Parley\Exception\AuthenticationException;
use OpenSolutions\Parley\Exception\TimeoutException;
use OpenSolutions\Parley\Snmp\Exception\SnmpException;
use OpenSolutions\Parley\Snmp\Security\Auth;
use OpenSolutions\Parley\Snmp\Security\Priv;
use OpenSolutions\Parley\Snmp\Value;
use OpenSolutions\Parley\Snmp\ValueType;

/**
 * Queries a device using PHP's SNMP extension
 */
final class ExtSnmpTransport implements VlanTransport
{
    /** The most OIDs to request in one packet, so that responses are not too big */
    private const int MAX_OIDS = 20;

    /** PHP's SNMP_COUNTER is, incorrectly, the same as SNMP_UNSIGNED */
    private const int COUNTER32 = 65;

    // net-snmp's extensions, for which PHP has no constants
    private const int OPAQUE_FLOAT = 120;
    private const int OPAQUE_DOUBLE = 121;

    /** @var list<string> The warnings from the last call to the extension */
    private array $warnings = [];

    private readonly \SNMP $session;

    /**
     * With v3. The extension only keeps a pointer to this string, and so it would use whatever is there next if we did not also
     * keep it.
     */
    private string $context = '';

    /** Wrapped, as this has the credentials, which could otherwise be in a dump of this object */
    private \SensitiveParameterValue $forVlan;

    /**
     * @param string $host A host name, IPv4 address or IPv6 address
     */
    private function __construct(
        string $version,
        private readonly string $host,
        #[\SensitiveParameter] string $name,
        int $port,
        float $timeout,
        int $retries,
    ) {
        $address = trim($host, '[]');
        if (filter_var(explode('%', $address)[0], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $address = "[$address]";
        } elseif (str_contains($address, ':')) {
            throw new \InvalidArgumentException("Invalid host: $host. The port is a separate parameter.");
        }

        if (!extension_loaded('snmp')) {
            throw new SnmpException("PHP's SNMP extension is not installed");
        }

        $version = match ($version) {
            '1' => \SNMP::VERSION_1,
            '2c' => \SNMP::VERSION_2c,
            '3' => \SNMP::VERSION_3,
        };

        $this->session = $this->call(
            fn () => new \SNMP($version, "$address:$port", $name, (int) round($timeout * 1_000_000), $retries),
        );
        $this->throwOnFailure();

        $this->session->valueretrieval = SNMP_VALUE_OBJECT | SNMP_VALUE_PLAIN;
        $this->session->oid_output_format = SNMP_OID_OUTPUT_NUMERIC;
        $this->session->max_oids = self::MAX_OIDS;
    }

    public static function v1(string $host, #[\SensitiveParameter] string $community, int $port, float $timeout, int $retries): self
    {
        return self::withCommunity('1', $host, $community, $port, $timeout, $retries);
    }

    public static function v2c(string $host, #[\SensitiveParameter] string $community, int $port, float $timeout, int $retries): self
    {
        return self::withCommunity('2c', $host, $community, $port, $timeout, $retries);
    }

    private static function withCommunity(string $version, string $host, #[\SensitiveParameter] string $community, int $port, float $timeout, int $retries): self
    {
        $transport = new self($version, $host, $community, $port, $timeout, $retries);
        $transport->forVlan = new \SensitiveParameterValue(
            fn (int $vlan) => self::withCommunity($version, $host, "$community@$vlan", $port, $timeout, $retries),
        );

        return $transport;
    }

    public static function v3(string $host, string $user, ?Auth $auth, ?Priv $priv, int $port, float $timeout, int $retries, string $context = ''): self
    {
        if ($priv !== null && $auth === null) {
            throw new \InvalidArgumentException('SNMP v3 encryption also needs authentication');
        }

        $transport = new self('3', $host, $user, $port, $timeout, $retries);
        $transport->context = $context;

        $transport->call(fn () => match (true) {
            $auth === null => $transport->session->setSecurity('noAuthNoPriv', contextName: $context),
            $priv === null => $transport->session->setSecurity('authNoPriv', $auth->protocol->value, $auth->passphrase, contextName: $context),
            default => $transport->session->setSecurity(
                'authPriv',
                $auth->protocol->value,
                $auth->passphrase,
                $priv->protocol->value,
                $priv->passphrase,
                $context,
            ),
        });

        // the warning includes the passphrase
        if ($transport->warnings !== []) {
            throw new SnmpException('Invalid SNMP v3 credentials. Passphrases must be at least 8 characters.');
        }

        $transport->forVlan = new \SensitiveParameterValue(
            fn (int $vlan) => self::v3($host, $user, $auth, $priv, $port, $timeout, $retries, "vlan-$vlan"),
        );

        return $transport;
    }

    public function forVlan(int $vlan): self
    {
        return $this->forVlan->getValue()($vlan);
    }

    public function get(array $oids): array
    {
        return $oids === [] ? [] : $this->query(fn () => $this->session->get(array_map(fn (string $oid) => ".$oid", $oids)));
    }

    public function walk(string $oid): array
    {
        // walking an object which has nothing below it returns the object itself
        return array_filter(
            $this->query(fn () => $this->session->walk(".$oid")),
            fn (string $found) => str_starts_with($found, "$oid."),
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function set(array $values): void
    {
        if ($values === []) {
            return;
        }
        // the extension would use more than one packet, and so some could be set before another fails
        if (count($values) > self::MAX_OIDS) {
            throw new \InvalidArgumentException('At most ' . self::MAX_OIDS . ' values can be set together');
        }

        $this->call(fn () => $this->session->set(
            array_map(fn (string $oid) => ".$oid", array_keys($values)),
            array_values(array_map(fn (Value $value) => match ($value->type) {
                ValueType::Integer => 'i',
                ValueType::Unsigned => 'u',
                ValueType::TimeTicks => 't',
                ValueType::OctetString => 'x',
                ValueType::ObjectIdentifier => 'o',
                ValueType::IpAddress => 'a',
                default => throw new \InvalidArgumentException("{$value->type->name} values cannot be set"),
            }, $values)),
            array_values(array_map(
                fn (Value $value) => $value->type === ValueType::OctetString ? bin2hex((string) $value->raw) : (string) $value->raw,
                $values,
            )),
        ));

        // unlike when getting values, an object which does not exist is a failure
        if ($this->warnings !== []) {
            $this->warnings = [$this->warnings[0]];
            $this->throwOnFailure();
            throw new SnmpException("$this->host: " . preg_replace('/^SNMP::\w+\(\): /', '', $this->warnings[0]));
        }
    }

    /**
     * @param \Closure(): (array<string, object{type: int, value: string}>|false) $query
     * @return array<string, Value>
     */
    private function query(\Closure $query): array
    {
        $results = $this->call($query);
        $this->throwOnFailure();

        $values = [];
        foreach ($results ?: [] as $oid => $result) {
            $oid = ltrim($oid, '.');
            $values[$oid] = self::value($oid, $result->type, $result->value);
        }

        return $values;
    }

    /**
     * Call the extension, recording its warnings rather than letting them reach the application
     *
     * @template T
     * @param \Closure(): T $function
     * @return T
     */
    private function call(\Closure $function): mixed
    {
        $this->warnings = [];
        set_error_handler(function (int $level, string $message): true {
            $this->warnings[] = $message;

            return true;
        });

        try {
            return $function();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * We go by the warnings as the extension's error codes are incomplete. For example, there is none for an unknown
     * host, and they do not distinguish between an object that does not exist and a real error.
     */
    private function throwOnFailure(): void
    {
        foreach ($this->warnings as $warning) {
            // the device does not have this object, which is normal
            if (preg_match('/No Such (Object|Instance)|noSuchName|No more variables/', $warning) === 1) {
                continue;
            }

            $message = "$this->host: " . preg_replace('/^SNMP::\w+\(\): /', '', $warning);

            throw match (true) {
                str_contains($warning, 'No response from') => new TimeoutException("$this->host: No response"),
                preg_match('/Unknown user name|Authentication failure|authorizationError|Unsupported security level|Decryption error/i', $warning) === 1
                    => new AuthenticationException($message),
                default => new SnmpException($message),
            };
        }
    }

    private static function value(string $oid, int $type, string $value): Value
    {
        return match ($type) {
            SNMP_INTEGER => Value::integer(ValueType::Integer, $value),
            self::COUNTER32, SNMP_UNSIGNED, SNMP_UINTEGER => Value::integer(ValueType::Unsigned, $value),
            SNMP_COUNTER64 => Value::integer(ValueType::Counter64, $value),
            SNMP_TIMETICKS => Value::integer(ValueType::TimeTicks, $value),
            SNMP_OCTET_STR, SNMP_BIT_STR, SNMP_OPAQUE => new Value(ValueType::OctetString, $value),
            SNMP_OBJECT_ID => new Value(ValueType::ObjectIdentifier, ltrim($value, '.')),
            SNMP_IPADDRESS => new Value(ValueType::IpAddress, $value),
            self::OPAQUE_FLOAT, self::OPAQUE_DOUBLE => new Value(ValueType::Float, (float) $value),
            default => throw new SnmpException("Unsupported type $type for $oid"),
        };
    }
}
