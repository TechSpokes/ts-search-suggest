#!/usr/bin/env bash
# Checks that sites just below either minimum refuse the package and stay up.
# The minimums come from the candidate's own header. Env: OLD_WP, OLD_PHP to override.
# Usage: bin/rehearse-unsupported.sh <candidate.zip>
set -euo pipefail
dir=$(dirname "$0")
header() { unzip -p "$candidate" ts-search-suggest/ts-search-suggest.php | sed -n "s/^ \* $1: *//p"; }
below() { # 8.3 -> 8.2
  local major=${1%%.*} minor=${1#*.}
  minor=${minor%%.*}
  ((minor > 0)) || { echo "Set OLD_WP or OLD_PHP: cannot work out the version before $1" >&2; return 1; }
  echo "$major.$((minor - 1))"
}
candidate=$1
wp=$(header 'Requires at least')
php=$(header 'Requires PHP')
old_wp=${OLD_WP:-$(below "$wp")}
old_php=${OLD_PHP:-$(below "$php")}
echo "-- PHP $old_php"
EXPECT=refused WP_IMAGE=wordpress:$wp-php$old_php-apache CLI_IMAGE=wordpress:cli-php$old_php "$dir/rehearse-upgrade.sh" "$candidate"
echo "-- WordPress $old_wp"
EXPECT=refused WP_IMAGE=wordpress:$old_wp-php$php-apache CLI_IMAGE=wordpress:cli-php$php "$dir/rehearse-upgrade.sh" "$candidate"
