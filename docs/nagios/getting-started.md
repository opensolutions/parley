# Nagios checks

Parley comes with `check_parley`, a plugin for Nagios, Icinga, and anything else which can use Nagios plugins:

```sh
check_parley hardware --host=switch1
```

<<< @/examples/nagios.txt#first{txt}

There is one command with [a number of checks](/nagios/checks), such as `hardware`, `bgp`, `optics` and `errors`.

## Installing

Your Nagios server needs PHP 8.4 or later for its command line, with the `snmp` extension, or `curl` for eAPI. On Debian and Ubuntu those are
the packages `php-cli`, `php-snmp` and `php-curl`.

Nothing else is needed, and so you can use it straight from git. Use a release, rather than whatever is newest:

```sh
git clone https://github.com/opensolutions/parley.git /opt/parley
cd /opt/parley
git checkout "$(git describe --tags --abbrev=0)"

/opt/parley/nagios/check_parley --help
```

To move to a newer release later, run `git fetch --tags` and then `git checkout` with its number.

If you have Parley in a project with Composer then it is also there, as `vendor/bin/check_parley`.

## Credentials

Anything on a command line can be seen by every user on the server, so put the community and passwords in a file:

<<< @/../nagios/credentials.example.ini{ini}

Each section is a profile. `--profile` says which to use. Without it, that is the section with the same name as the `--host`, or `[default]`
if there is none.

Only Nagios should be able to read it, and `check_parley` does not work if everyone can:

```sh
mkdir -p /etc/parley
cp /opt/parley/nagios/credentials.example.ini /etc/parley/nagios.ini
chown root:nagios /etc/parley/nagios.ini
chmod 640 /etc/parley/nagios.ini
```

The names in the file are also options, such as `--community` and `--user`. Any that you give are used in place of what is in the file.

## Trying it

Run it as the user that Nagios uses, as that is who has to be able to read the file:

```sh
sudo -u nagios /opt/parley/nagios/check_parley hardware \
    --host=192.0.2.1 --credentials=/etc/parley/nagios.ini --verbose
```

`--verbose` has everything that it looked at, and so is the quickest way to see what a new device says. To see what you could check on it, try
a few:

```sh
for check in problems hardware cpu memory disk optics lags bgp routing; do
    /opt/parley/nagios/check_parley $check --host=192.0.2.1 \
        --credentials=/etc/parley/nagios.ini --no-perfdata
done
```

Any which are `UNKNOWN` are for something that the device does not have, or does not say.

Next, [add it to Nagios](/nagios/configuration).

## What it returns

| | | |
|---|---|---|
| `OK` | 0 | |
| `WARNING` | 1 | |
| `CRITICAL` | 2 | |
| `UNKNOWN` | 3 | It could not tell: the device did not answer, does not say, or the options are wrong |

If there is more than one problem, the worst of them decides. Something which is known to be wrong is worse than something which could not be
found out, so an `UNKNOWN` never hides a `CRITICAL`.

The first line has up to five problems, and the lines after it have all of them:

<<< @/examples/nagios.txt#problems{txt}

A device which does not answer is `UNKNOWN` and not `CRITICAL`, as Nagios has its own check for whether a host is up, and you do not want
both.
