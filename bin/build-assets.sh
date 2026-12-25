#!/usr/bin/env bash
# Rebuilds the committed .min files with the locked esbuild. Output is deterministic.
set -euo pipefail
cd "$(dirname "$0")/.."
esbuild=node_modules/.bin/esbuild
"$esbuild" resources/js/search-suggest.js --minify --target=es2017 --log-level=warning --outfile=resources/js/search-suggest.min.js
"$esbuild" resources/css/search-suggest.css --minify --log-level=warning --outfile=resources/css/search-suggest.min.css
