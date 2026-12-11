#!/usr/bin/env bash
set -euo pipefail

mode="${1:-all}"
if [[ "$mode" != all && "$mode" != writer-only ]]; then
    echo "Expected all or writer-only." >&2
    exit 2
fi

configure() {
    local package="$1" revision="$2" version="$3" directory=".integration-$1"
    test "$(git -C "$directory" rev-parse HEAD)" = "$revision"
    composer config --json "repositories.unified-$package" \
        "$(printf '{"type":"path","url":"%s","options":{"symlink":false,"versions":{"componenta/%s":"%s"}}}' "$directory" "$package" "$version")"
}

configure resource-stream-writer 93e0abab836821ab4930e5a4adfd42ceb79f28dd 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader 802c3a2bc9283761cd9bd12afeb99cb74c8b372c 2.0.0
    configure stream-reader c5997a2918f6e74da9b77141b66dd1fa9de560d4 1.2.0
    configure stream-writer 8701333e54d509a129b7cdf77a637c828186d9d9 1.1.0
    configure file-reader e83e85440a208db9f8951fafe7fb5186fb916ed4 1.1.0
fi
