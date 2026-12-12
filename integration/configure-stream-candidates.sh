#!/usr/bin/env bash
set -euo pipefail

mode="${1:-all}"
if [[ "$mode" != all && "$mode" != writer-only ]]; then
    echo "Expected all or writer-only." >&2
    exit 2
fi

configure() {
    local package="$1" revision="$2" version="$3" alias_policy="${4:-required}" directory=".integration-$1"
    test "$(git -C "$directory" rev-parse HEAD)" = "$revision"
    # Composer path overrides must not conceal stale package release metadata.
    php -r '
        $manifest = json_decode(file_get_contents($argv[1]), true, flags: JSON_THROW_ON_ERROR);
        $alias = preg_replace("/\\.[0-9]+$/D", ".x-dev", $argv[3]);
        $expectedAlias = match ($argv[4]) {
            "required" => $alias,
            "absent" => null,
            default => throw new InvalidArgumentException("Invalid candidate alias policy"),
        };
        if (($manifest["name"] ?? null) !== $argv[2]
            || ($manifest["extra"]["branch-alias"]["dev-main"] ?? null) !== $expectedAlias) {
            fwrite(STDERR, "Candidate package name or branch alias does not match the coordinated version: " . $argv[2] . PHP_EOL);
            exit(1);
        }
    ' -- "$directory/composer.json" "componenta/$package" "$version" "$alias_policy"
    composer config --json "repositories.unified-$package" \
        "$(printf '{"type":"path","url":"%s","options":{"symlink":false,"versions":{"componenta/%s":"%s"}}}' "$directory" "$package" "$version")"
}

configure resource-stream-writer 02fb20fd89888d9be72239afe244cdbe27964c59 1.1.0
if [[ "$mode" == all ]]; then
    configure resource-stream-reader cbc194e1835ebbd27543b27f6b665396fa636bae 2.0.0
    configure stream-reader 5fca17cd8b762a03548014ca6975983b2e2d3211 1.2.0
    configure stream-writer a7aeb01c14bdabc367400a0deb2eda320789e89d 1.1.0
    configure file-reader 5a2e141a3a3f1945b3b2d106194a052ec6b1c7a9 1.1.0
    # Hash/iterator manifests do not currently publish a dev-main alias.
    # These are integration resolver versions, not release declarations.
    configure hasher 73f05e9a10cfb1fc0b5a2653437e10c04136f643 1.0.2 absent
    configure file-hasher 1a257c21f1f3fd4e3d6c96220d86a10ecb5b47c7 1.0.1 absent
    configure stream-iterator f5dfeafdde3be6d90733e653edd00921b063e8b3 1.0.1 absent
fi
