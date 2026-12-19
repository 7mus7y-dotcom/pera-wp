#!/bin/sh
set -eu
cd "$(dirname "$0")"
npm ci --no-fund --no-audit
./node_modules/.bin/esbuild explorer.js --bundle --minify --format=esm --legal-comments=inline --outfile=../../dist/portal-3d.js
cat LICENSE-Arvea node_modules/three/LICENSE > ../../dist/THIRD-PARTY.txt
./node_modules/.bin/esbuild showroom.js --bundle --minify --format=esm --legal-comments=inline --outfile=../../dist/showroom.js
