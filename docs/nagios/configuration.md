# Configuring Nagios

There are definitions to start from in [`nagios`](https://github.com/opensolutions/parley/tree/main/nagios). Copy them to where your Nagios
looks for its config, such as `/etc/nagios4/conf.d`, and change them to suit:

```sh
cp /opt/parley/nagios/{commands,hosts,services}.cfg /etc/nagios4/conf.d/
nagios4 -v /etc/nagios4/nagios.cfg
```

They use the templates `generic-host` and `generic-service`, which most packages of Nagios come with.

## The command

One is enough for everything:

<<< @/../nagios/commands.cfg{nginx}

## Hosts

A host says which [profile](/nagios/getting-started#credentials) has its credentials, and which groups of services it should have:

```nginx
define host {
    use                     parley-device
    host_name               router1
    address                 192.0.2.2
    hostgroups              +parley-lags,parley-optics,parley-bgp
    _PARLEY_PROFILE         eapi
}
```

The `+` adds to the group in `parley-device`, which has the services for every device. `_PARLEY_PROFILE` can be left out if that is `default`.

## Services

The check is the first argument, and any options are the second:

```nginx
define service {
    use                     parley-service
    hostgroup_name          parley-bgp
    service_description     BGP
    check_command           check_parley!bgp!--important='^AS(64500|64501)$$'
}
```

::: warning Three characters need care
In a `check_command`, `!` is between arguments and `$` is for macros. So to have one in a regular expression, use `\!` and `$$`. A `;` starts
a comment, and cannot be used at all.
:::

### Those which compare with the last time

`errors` and `traffic` say what has happened since they last ran. Nagios usually tries a few times before it tells anyone, but a second try
only sees what has happened since the first, which may be nothing. So these need `max_check_attempts 1`, as in our template
`parley-service-since-last`.

For the same reason, running one of those by hand as the `nagios` user, with the same options, shortens what the next one covers. Use another
`--state-dir` when you are trying things.

### One service or many

`problems` is everything that Parley can see is wrong in one service. It is the quickest to set up, and good for a device that you do not look
after closely. But one service can only have one state, and so someone who acknowledges a failed fan would then not hear of a BGP session going
down. For anything that matters, use the separate checks.

## Graphs

The numbers that each check finds are in its performance data, for PNP4Nagios, Graphite, InfluxDB, etc.:

<<< @/examples/nagios.txt#memory{txt}

`--no-perfdata` leaves that out. Nagios ignores anything over 8 KB, so for the `traffic` or `optics` of a big switch use `--interface` to have
a service for just the ports that you want to graph. What is wrong is never left out to make room for it.

## Icinga 2

It is the same command:

```
object CheckCommand "parley" {
  command = [ "/opt/parley/nagios/check_parley" ]
  arguments = {
    "check" = { value = "$parley_check$", order = -1, skip_key = true, required = true }
    "--host" = "$address$"
    "--credentials" = "/etc/parley/nagios.ini"
    "--profile" = "$parley_profile$"
    "--important" = "$parley_important$"
  }
}

apply Service "bgp" {
  import "generic-service"
  check_command = "parley"
  vars.parley_check = "bgp"
  vars.parley_important = "^AS(64500|64501)$$"
  assign where host.vars.bgp
}
```

Add any other options that you use to `arguments`, in the same way.
