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

configure resource-stream-writer 4fe61212db9a9eb71418929896a42f46522d6c79 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader 802c3a2bc9283761cd9bd12afeb99cb74c8b372c 2.0.0
    configure stream-reader 655ca2de066abcf636b98f46f74ea8acd708dc2b 1.2.0
    configure stream-writer 507c4e4c36e104e70c097870b11b950ec257bae9 1.1.0
    configure file-reader e83e85440a208db9f8951fafe7fb5186fb916ed4 1.1.0
fi
