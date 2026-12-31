# Getting started

::: warning This is in early development
The API will change, and the library will probably get a new name before its first release. For now, use its predecessor,
[OSS_SNMP](https://github.com/opensolutions/OSS_SNMP), in production.
:::

## Installing

You need PHP 8.4 or later with its [SNMP extension](https://www.php.net/manual/en/book.snmp.php). On Debian and Ubuntu, that is
the `php-snmp` package.

The library is not on Packagist yet, so tell Composer where it is:

```sh
composer config repositories.snmp vcs https://github.com/opensolutions/snmp
composer require opensolutions/snmp:dev-main
```

## Connecting

With SNMP v2c:

<<< ./examples/connect.php#v2c{php}

or with v3, which you should use if your devices support it:

<<< ./examples/connect.php#v3{php}

Authentication can be `Auth::sha512()`, `sha256()`, `sha1()` or `md5()`, and encryption can be `Priv::aes128()` or `des()`. Those are
what PHP's extension supports. Leave out `priv`, or both, if your device does not use them. There is also `Client::v1()`.

Each of these can also have a port, a timeout in seconds and a number of retries. Hosts can be a name, an IPv4 address or an IPv6
address:

<<< ./examples/connect.php#options{php}

By default, the timeout is one second and there are two retries.

## Your first script

<<< ./examples/quick-start.php#example{php}

For a Juniper EX4600, that gives:

<<< ./examples/quick-start.txt{txt}

## How it works

**Nothing is requested until you use it.** Connecting does not send anything, and so a wrong address only shows when you first ask
for something. See [errors and timeouts](./errors).

**Everything is only requested once**, so that what you see all agrees. To get new values, call `$client->device()` again.

**Anything that the device does not have is `null`.** It is worth using `?->` when you read values.
