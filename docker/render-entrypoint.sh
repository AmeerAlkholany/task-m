#!/bin/sh
set -e

# Render (and most hosts) set PORT and send HTTP traffic to it.
# The serversideup/php image listens on NGINX_HTTP_PORT instead,
# so copy PORT into NGINX_HTTP_PORT when PORT is set.
if [ -n "${PORT:-}" ]; then
    export NGINX_HTTP_PORT="$PORT"
fi

# Run the image's normal entrypoint and command (/init).
exec docker-php-serversideup-entrypoint "$@"
