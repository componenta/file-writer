<?php

declare(strict_types=1);

use Componenta\Stdlib\FileWriter;

beforeEach(function (): void {
    $path = tempnam(sys_get_temp_dir(), 'componenta-rollback-');
    if ($path === false) {
        throw new RuntimeException('Unable to create the rollback fixture.');
    }
    $this->path = $path;
});

afterEach(function (): void {
    unlink($this->path);
});

it('appends a complete binary record to a verified small original length', function (string $prefix): void {
    file_put_contents($this->path, $prefix);

    FileWriter::appendWithRollback($this->path, ["\0", "\xffnewline\n"]);

    expect(file_get_contents($this->path))->toBe($prefix . "\0\xffnewline\n");
})->with([
    'empty' => [''],
    'final zero digit' => ["prefix\0" . '0'],
    'final NUL byte' => ["prefix\0"],
]);

it('restores a small binary file after an ordinary producer error and can append again', function (): void {
    $prefix = "\0previous0";
    file_put_contents($this->path, $prefix);
    $failure = new LogicException('Unable to produce the remaining record.');
    $content = (static function () use ($failure): Generator {
        yield "\0partial\xff";
        throw $failure;
    })();

    try {
        FileWriter::appendWithRollback($this->path, $content);
        $this->fail('The producer exception must escape.');
    } catch (LogicException $actual) {
        expect($actual)->toBe($failure);
    }

    expect(file_get_contents($this->path))->toBe($prefix);
    FileWriter::appendWithRollback($this->path, "\0complete");
    expect(file_get_contents($this->path))->toBe($prefix . "\0complete");
});
