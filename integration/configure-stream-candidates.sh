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
    configure resource-stream-reader 06a6a21cd1bf9132a578f91fb56eae085bfd034d 2.0.0
    configure stream-reader 0e0319e7b493f87def5fbbb811e04fd897b8f519 1.2.0
    configure stream-writer 8701333e54d509a129b7cdf77a637c828186d9d9 1.1.0
    configure file-reader 64fc9c5ee5f81daedf85302ca1a77e0929b93431 1.1.0
fi
