#!/usr/bin/env bash
# Checks that sites below either minimum refuse the package and stay up.
# Usage: bin/rehearse-unsupported.sh <candidate.zip>
set -euo pipefail
dir=$(dirname "$0")
# The old version must run on these sites, so take it from the 1.x line.
previous=$(git -C "$dir/.." tag -l 'v1.*' --sort=-v:refname | head -1)
export FROM_REF=${previous:-350ebe2e87653bdb585e8e072aaf6c3bee659c45}
echo "-- old PHP"
EXPECT=refused WP_IMAGE=wordpress:7.1-php8.2-apache CLI_IMAGE=wordpress:cli-php8.2 "$dir/rehearse-upgrade.sh" "$1"
echo "-- old WordPress"
EXPECT=refused WP_IMAGE=wordpress:7.0-php8.3-apache CLI_IMAGE=wordpress:cli-php8.3 "$dir/rehearse-upgrade.sh" "$1"
