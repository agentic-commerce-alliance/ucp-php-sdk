#!/bin/sh

# Turns the checkout into a dev install that resolves on PHP 8.1, for the `test (php-8.1)` CI lane.
#
# The published packages declare "php": "^8.1" because Shopware 6.5 still runs on 8.1, but the
# dev toolchain is resolved against 8.2: PHPUnit 11, Infection, roave/backward-compatibility-check
# and composer-require-checker all require it. This drops those three tools, lowers PHPUnit to
# 10.5 and re-resolves against 8.1, so the test suite runs on the oldest PHP the packages claim.
#
# It rewrites composer.json and composer.lock in place. Run it in CI or on a throwaway copy,
# never on a working tree you intend to commit.

set -eu

git config --global --add safe.directory /workspace >/dev/null 2>&1 || true

composer config platform.php 8.1.0
composer remove --dev --no-update --no-interaction \
    infection/infection \
    roave/backward-compatibility-check \
    maglnet/composer-require-checker
composer require --dev --no-update --no-interaction 'phpunit/phpunit:^10.5'
composer update --no-interaction --no-progress --with-all-dependencies
