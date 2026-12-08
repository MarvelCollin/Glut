#!/bin/sh
set -e
export MSYS_NO_PATHCONV=1
cd "$(dirname "$0")/.."
docker compose exec -T wordpress sh -c 'test -f /tmp/phpunit.phar || curl -sSL -o /tmp/phpunit.phar https://phar.phpunit.de/phpunit-11.phar'
docker compose exec -T -u www-data wordpress php /tmp/phpunit.phar -c /var/www/html/wp-content/plugins/glut-classes/phpunit.xml.dist "$@"
