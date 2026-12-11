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
    configure resource-stream-reader a3ff3b71789b54d878e3a8068f9ef44a99bc5d39 1.1.0
    configure stream-reader 266e92aacb9afb4f3f5b747f0559e324d653201c 1.1.1
    configure stream-writer 4442282f0e9284127cbd0ad0beb67f8d60253877 1.1.0
    configure file-reader 3c83d3293f8ee1ec3573cdd7bd78fcc396d2e764 1.1.0
fi
