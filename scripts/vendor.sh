#!/usr/bin/env bash
# Copies third-party files into the theme so visitors never load them from another site.
# Run by the deploy workflow. npm checks each package's integrity hash when downloading.
#   - Leaflet (map)        → racedar-theme/assets/vendor/leaflet/
#   - Inter, Space Grotesk → racedar-theme/assets/fonts/
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
cd "$WORK"

LEAFLET_VERSION="1.9.4"
tgz="$(npm pack --silent "leaflet@${LEAFLET_VERSION}" | tail -n1)"
mkdir leaflet && tar -xzf "$tgz" -C leaflet
mkdir -p "$ROOT/racedar-theme/assets/vendor/leaflet"
cp leaflet/package/dist/leaflet.js leaflet/package/dist/leaflet.css "$ROOT/racedar-theme/assets/vendor/leaflet/"
cp -r leaflet/package/dist/images "$ROOT/racedar-theme/assets/vendor/leaflet/"
cp leaflet/package/LICENSE "$ROOT/racedar-theme/assets/vendor/leaflet/LICENSE.txt"

font() { # package, output name
	local pkg="$1" out="$2" dir tgz f
	dir="$(echo "$pkg" | tr '/@' '__')"
	tgz="$(npm pack --silent "$pkg" | tail -n1)"
	mkdir "$dir" && tar -xzf "$tgz" -C "$dir"
	f="$(find "$dir" -name '*-latin-wght-normal.woff2' | head -n1)"
	if [ -z "$f" ]; then
		echo "::warning::No Latin variable font found in $pkg; the site will use the system font."
		return 0
	fi
	cp "$f" "$ROOT/racedar-theme/assets/fonts/$out"
}
font "@fontsource-variable/inter@5" inter-latin.woff2
font "@fontsource-variable/space-grotesk@5" space-grotesk-latin.woff2

echo "Vendored: Leaflet ${LEAFLET_VERSION}, Inter, Space Grotesk"
