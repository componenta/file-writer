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

configure resource-stream-writer 45a60e0f2f9791d0efdade34ffe718739d53fbf5 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader 0359d9cdafd9cbb074f0499496f1dfb3f29b2b15 2.0.0
    configure stream-reader 1ba9d154461c9d4660116982495001e0eebe55ed 1.2.0
    configure stream-writer d8c757a0d9e48f750836b3b217f52bbfb00f56ff 1.1.0
    configure file-reader 72780cc42f1bc8ed751d3dd89335432396390978 1.1.0
fi
