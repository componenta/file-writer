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

configure resource-stream-writer 18af55581336e147be311ac8ecd90e8caba0b39e 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader 1f653aa1b80e7b675a6b8d56e904e38f1307df94 2.0.0
    configure stream-reader f087acc1d7bdb006f043151c6734d9d37a646f4c 1.2.0
    configure stream-writer 6211d2cc9364f739b754d5a11ca2f5930c5218ed 1.1.0
    configure file-reader 9aa6621554b2465b3fdd60347805e536224be972 1.1.0
fi
