#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
find extension tests -name '*.php' -exec php -l {} \;
php tests/run.php
