#!/bin/bash
# Downloads GatherPress from wordpress.org into a folder, for PHPUnit (.github/workflows/ci.yml, or locally).
# Usage: bin/get-gatherpress.sh <folder>   (the plugin lands in <folder>/gatherpress)
# Environment: GATHERPRESS_VERSION (default: the version the tests were last run with).
set -euo pipefail
dir=$1
version=${GATHERPRESS_VERSION:-0.37.3}
mkdir -p "$dir"
curl -fsSL -o "$dir/gatherpress.zip" "https://downloads.wordpress.org/plugin/gatherpress.$version.zip"
rm -rf "$dir/gatherpress"
unzip -q -o "$dir/gatherpress.zip" -d "$dir"
rm "$dir/gatherpress.zip"
echo "GatherPress $(grep -oP '^\s*\*\s*Version:\s*\K\S+' "$dir/gatherpress/gatherpress.php")"
