#!/bin/sh
set -eu
cd "$(dirname "$0")/.."
mkdir -p dist
rm -f dist/boltutil.ocmod.zip
(cd extension && zip -q -r ../dist/boltutil.ocmod.zip install.json admin catalog system LICENSE.txt -x '*/.DS_Store')
shasum -a 256 dist/boltutil.ocmod.zip > dist/boltutil.ocmod.zip.sha256
unzip -t dist/boltutil.ocmod.zip | tail -1
cat dist/boltutil.ocmod.zip.sha256
