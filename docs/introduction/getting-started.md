# Getting started

::: warning This is in early development
The API will change before the first release. For now, use its predecessor,
[OSS_SNMP](https://github.com/opensolutions/OSS_SNMP), in production.
:::

## Installing

You need PHP 8.4 or later, and an extension for each protocol that you use. On Debian and Ubuntu, these are packages:

| Protocol | Extension | Package |
|---|---|---|
| SNMP | [snmp](https://www.php.net/manual/en/book.snmp.php) | `php-snmp` |
| Arista eAPI | [curl](https://www.php.net/manual/en/book.curl.php) | `php-curl` |

The library is not on Packagist yet, so tell Composer where it is:

```sh
composer config repositories.parley vcs https://github.com/opensolutions/parley
composer require opensolutions/parley:dev-main
```

## Connecting

This is for SNMP, which works with any vendor. For Arista you can also use [their own API](/introduction/arista-eapi).

With SNMP v2c:

<<< @/examples/connect.php#v2c{php}

or with v3, which you should use if your devices support it:

<<< @/examples/connect.php#v3{php}

Authentication can be `Auth::sha512()`, `sha256()`, `sha1()` or `md5()`, and encryption can be `Priv::aes128()` or `des()`. Those are
what PHP's extension supports. Leave out `priv`, or both, if your device does not use them. There is also `Client::v1()`.

Each of these can also have a port, a timeout in seconds and a number of retries. Hosts can be a name, an IPv4 address or an IPv6
address:

<<< @/examples/connect.php#options{php}

By default, the timeout is one second and there are two retries.

## Your first script

<<< @/examples/quick-start.php#example{php}

For a Juniper EX4600, that gives:

<<< @/examples/quick-start.txt{txt}

Next, see [how it works](/introduction/how-it-works), which explains a few things that are true of everything else here.
