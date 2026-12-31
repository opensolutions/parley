#!/usr/bin/env bash

# Sets up PHP with ext-snmp and an SNMP agent listening on localhost only.
#
# These credentials are for testing in this VM only:
#
#   v1 / v2c   public  (read only)
#              private (read / write)
#              public@10 (just the interfaces)
#   v3         noauth  noAuthNoPriv
#              auth    authNoPriv    SHA-256 authpass1234
#              priv    authPriv      SHA-256 authpass1234, AES privpass1234

set -euo pipefail

export DEBIAN_FRONTEND=noninteractive

apt-get update -q
apt-get install -qy --no-install-recommends php-cli php-snmp php-xml php-mbstring snmp snmpd

systemctl stop snmpd

cat > /etc/snmp/snmpd.conf <<'CONF'
agentaddress udp:127.0.0.1:161,udp6:[::1]:161

rocommunity public  127.0.0.1
rwcommunity private 127.0.0.1

rocommunity6 public  ::1
rwcommunity6 private ::1

rouser noauth noauth
rouser auth   auth
rouser priv   priv

# as a Cisco has a copy of some MIBs for each VLAN. Here, VLAN 10 only has the interfaces.
view vlan included .1.3.6.1.2.1.2
rocommunity public@10 127.0.0.1 -V vlan
view all included .1
rouser priv priv -V all vlan-10
proxy -Cn vlan-10 -v 2c -c public@10 127.0.0.1 .1.3.6.1.2.1
CONF
chmod 600 /etc/snmp/snmpd.conf

# snmpd replaces createUser with a key when it starts, so only do this once
if ! grep -qs usmUser /var/lib/snmp/snmpd.conf; then
    cat >> /var/lib/snmp/snmpd.conf <<'CONF'
createUser noauth
createUser auth SHA-256 authpass1234
createUser priv SHA-256 authpass1234 AES privpass1234
CONF
fi

systemctl enable --now snmpd

php --version
php --ri snmp
