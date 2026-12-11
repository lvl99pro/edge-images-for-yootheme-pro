#!/usr/bin/env bash
# Builds installable packages into dist/:
#   edge-images-for-yootheme-pro-wordpress-<version>.zip and edge-images-for-yootheme-pro-joomla-<version>.zip
#
# Usage: bin/build.sh [wordpress|joomla|all] [version]   (default: all, 0.0.0-dev)
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
target="${1:-all}"
version="${2:-0.0.0-dev}"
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
        sed -i -e "s/{{VERSION}}/$version/g" -e "s/{{DATE}}/$(date -u +%Y-%m-%d)/g" "$file"
    done < <(grep -rlZ '{{VERSION}}\|{{DATE}}' "$dir" --include='*.php' --include='*.xml' || true)

    # No runtime dependencies: this only writes vendor/autoload.php for the plugin's classes.
    (cd "$dir" && taskset -c 0-7 composer install --no-dev --no-plugins --no-scripts \
        --optimize-autoloader --classmap-authoritative --no-interaction --quiet)
    rm "$dir/composer.json" "$dir/composer.lock"

    local zip="$dist/$product-$cms-$version.zip"
    (cd "$dist/$cms" && rm -f "$zip" && zip -qr "$zip" "$folder")
    echo "build: $zip"
}

case "$target" in
    wordpress) stage wordpress "$product" ;;
    joomla) stage joomla edgeimages ;;
    all)
        stage wordpress "$product"
        stage joomla edgeimages
        ;;
    *)
        echo "build: unknown target '$target' (wordpress|joomla|all)" >&2
        exit 2
        ;;
esac
