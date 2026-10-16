#!/bin/sh

touch /tmp/xdebug.log && chmod 0777 /tmp/xdebug.log
echo "Updating xdebug.mode to ${XDEBUG_MODE}"
sed -i "s/xdebug.mode=.*/xdebug.mode=${XDEBUG_MODE}/" /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini
echo "Updating xdebug.client_host to ${XDEBUG_CLIENT}"
sed -i "s/xdebug.client_host=.*/xdebug.client_host=${XDEBUG_CLIENT}/" /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini
