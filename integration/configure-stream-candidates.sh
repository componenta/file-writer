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

configure resource-stream-writer 6137e5e0c98a2ce697940240c53b2064a630e421 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader 80823471e8feb48c636d23be3d961875a2057788 2.0.0
    configure stream-reader dc45962c1c160e7af694601376cabb1d4ae65d57 1.2.0
    configure stream-writer 67c4a4eebc8379394e0d56e6a0d8e84601c5b2de 1.1.0
    configure file-reader c9f7d918b19c05ea1429867ca6139f3a763e7741 1.1.0
    configure hasher 53fdb04d10345f87c36473f776e8c48b20fbcd22 2.0.0
    configure file-hasher 33aac93ce42cd88940aa8fe7de30ce78756121b3 1.1.0
    configure stream-iterator 45f462bd55f6796379faf768e9434e1ba2d93eea 2.0.1
fi
