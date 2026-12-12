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
    # Composer path overrides must not conceal stale package release metadata.
    php -r '
        $manifest = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
        $alias = preg_replace("/\\.[0-9]+$/D", ".x-dev", $argv[3]);
        if (($manifest["name"] ?? null) !== $argv[2]
            || ($manifest["extra"]["branch-alias"]["dev-main"] ?? null) !== $alias) {
            fwrite(STDERR, "Candidate package name or branch alias does not match the coordinated version: " . $argv[2] . PHP_EOL);
            exit(1);
        }
    ' -- "$directory/composer.json" "componenta/$package" "$version"
    composer config --json "repositories.unified-$package" \
        "$(printf '{"type":"path","url":"%s","options":{"symlink":false,"versions":{"componenta/%s":"%s"}}}' "$directory" "$package" "$version")"
}

configure resource-stream-writer 26ac81af0beb15dc3de914cf0bd6f9780214217d 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader 0d91ec43d9d1030e4f7df493063523384b8c765f 2.0.0
    configure stream-reader b6a342efc8f96ede7019d1bb1de71e56bbcf4d1e 1.2.0
    configure stream-writer 413e72a8dba3d2242a5b4e1c3cf784cfc58662da 1.1.0
    configure file-reader bec69db2ad8ca4167c0deaa681911a42772a8afe 1.1.0
fi
