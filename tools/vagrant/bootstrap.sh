#!/usr/bin/env bash

# Sets up PHP with ext-snmp and an SNMP agent listening on localhost only.
#
# These credentials are for testing in this VM only:
#
#   v1 / v2c   public  (read only)
#              private (read / write)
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
