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

configure resource-stream-writer d7f9f8a7e7f326b94bf087b837031218936ad02b 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader 0359d9cdafd9cbb074f0499496f1dfb3f29b2b15 2.0.0
    configure stream-reader adc878d1dc96eb66a1f5f772d2d201f1ae79a00a 1.2.0
    configure stream-writer 076366e0e71e2e72f1d3279eced1af3bf5a404e7 1.1.0
    configure file-reader 72780cc42f1bc8ed751d3dd89335432396390978 1.1.0
fi
