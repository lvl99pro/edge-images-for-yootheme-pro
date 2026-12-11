#!/usr/bin/env bash
# Builds installable packages into dist/:
#   edge-images-for-yootheme-pro-wordpress-<version>.zip  (folder edge-images-for-yootheme-pro/ inside)
#   edge-images-for-yootheme-pro-joomla-<version>.zip     (manifest at the zip root, as Joomla expects)
#   SHA256SUMS                                             (target "all")
# Reproducible: the date comes from the last commit, files get a fixed mtime and sorted entries,
# so the same commit gives the same zip bytes.
#
# Usage: bin/build.sh [wordpress|joomla|all] [version]   (default: all, the VERSION file)
set -euo pipefail
# zip stores local time: pin the zone so every machine writes the same bytes.
export TZ=UTC

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-$(tr -d '[:space:]' < "$root/VERSION")}"
# Commit date (YYYY-MM-DD) for the packages; today outside a git checkout.
date="$(git -C "$root" log -1 --format=%cs 2>/dev/null || date -u +%Y-%m-%d)"
dist="$root/dist"
product="edge-images-for-yootheme-pro"

if [[ ! "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    echo "build: invalid version '$version'" >&2
    exit 2
fi

# stage <cms> <folder>: copies the plugin files and installs the runtime autoloader.
stage() {
    local cms="$1" folder="$2"
    local dir="$dist/$cms/$folder"

    rm -rf "$dir"
    mkdir -p "$dir/modules"
    cp -R "$root/modules/yooedge" "$dir/modules/"
    cp "$root/composer.json" "$root/composer.lock" "$root/LICENSE" "$root/NOTICE" "$dir/"
    cp -R "$root/build/$cms/." "$dir/"
    while IFS= read -r -d '' file; do
        sed -i -e "s/{{VERSION}}/$version/g" -e "s/{{DATE}}/$date/g" "$file"
    done < <(grep -rlZ '{{VERSION}}\|{{DATE}}' "$dir" --include='*.php' --include='*.xml' || true)

    # No runtime dependencies: this only writes vendor/autoload.php for the plugin's classes.
    (cd "$dir" && taskset -c 0-7 composer install --no-dev --no-plugins --no-scripts \
        --optimize-autoloader --classmap-authoritative --no-interaction --quiet)
    rm "$dir/composer.json" "$dir/composer.lock"

    local zip="$dist/$product-$cms-$version.zip"
    rm -f "$zip"
    find "$dir" -exec touch -h -d '2000-01-01T00:00:00Z' {} +
    if [[ "$cms" == joomla ]]; then
        (cd "$dir" && find . -mindepth 1 -printf '%P\n' | LC_ALL=C sort | zip -qX "$zip" -@)
    else
        (cd "$dist/$cms" && find "$folder" -print | LC_ALL=C sort | zip -qX "$zip" -@)
    fi
    echo "build: $zip"
}

case "$target" in
    wordpress) stage wordpress "$product" ;;
    joomla) stage joomla edgeimages ;;
    all)
        stage wordpress "$product"
        stage joomla edgeimages
        (cd "$dist" && sha256sum "$product"-*-"$version".zip > SHA256SUMS)
        echo "build: $dist/SHA256SUMS"
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all)" >&2
        exit 2
        ;;
esac
