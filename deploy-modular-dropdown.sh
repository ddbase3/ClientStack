#!/bin/sh
set -eu
BASE_DIR="$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)"
SOURCE_DIR="$BASE_DIR/dev/ModularDropdown/src"
TARGET_DIR="$BASE_DIR/assets/modulardropdown"
if [ ! -f "$SOURCE_DIR/index.js" ]; then
	printf '%s\n' "ModularDropdown source not found: $SOURCE_DIR" >&2
	exit 1
fi
rm -rf "$TARGET_DIR"
mkdir -p "$TARGET_DIR"
cp -a "$SOURCE_DIR/." "$TARGET_DIR/"
diff -qr "$SOURCE_DIR" "$TARGET_DIR"
