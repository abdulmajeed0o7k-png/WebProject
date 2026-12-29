#!/bin/sh
set -e

# Apache accepts one MPM only, and PHP needs prefork
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
a2enmod -q mpm_prefork

# The volume is mounted as root
mkdir -p "$MYFKLAB_STORAGE_PATH"
chown -R www-data:www-data "$MYFKLAB_STORAGE_PATH"

exec apache2-foreground
