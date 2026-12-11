#!/usr/bin/env bash
# Assemble the Joomla plugin: joomla/ shell + the shared src/ classes (as lib/) + bootstrap.php.
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
out="${1:-$here/build/yooedgeimages}"
rm -rf "$out"
mkdir -p "$out/lib"
cp -R "$here/joomla/." "$out/"
cp "$here/src/TransformUrl.php" "$here/src/ResolveListener.php" "$out/lib/"
cp "$here/bootstrap.php" "$out/"
echo "$out"
