#!/usr/bin/env bash
# Checks that sites below either minimum refuse the package and stay up.
# Usage: bin/rehearse-unsupported.sh <candidate.zip>
set -euo pipefail
dir=$(dirname "$0")
echo "-- old PHP"
EXPECT=refused WP_IMAGE=wordpress:7.1-php8.2-apache CLI_IMAGE=wordpress:cli-php8.2 "$dir/rehearse-upgrade.sh" "$1"
echo "-- old WordPress"
EXPECT=refused WP_IMAGE=wordpress:7.0-php8.3-apache CLI_IMAGE=wordpress:cli-php8.3 "$dir/rehearse-upgrade.sh" "$1"
