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

configure resource-stream-writer 8d511ca2613afa37ac5bb3efcdd222ebd1ee1552 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader ddb7140e7745fcf4bc1b4afb508ab2dfc7b51e32 2.0.0
    configure stream-reader ee6ffa9d0855646beca50572e11028ff82590014 1.2.0
    configure stream-writer 4442282f0e9284127cbd0ad0beb67f8d60253877 1.1.0
    configure file-reader 10a21aa24ff976b368eae3168f3e398b7f47c136 1.1.0
fi
