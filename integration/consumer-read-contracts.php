<?php

declare(strict_types=1);

use Componenta\Stdlib\Exception\StreamReadException;
use Componenta\Stdlib\Hasher;
use Componenta\Stdlib\StreamHashOperations;
use Componenta\Stdlib\StreamIterator;
use Componenta\Stdlib\StreamReader;
use Componenta\Stdlib\StreamReadMode;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

require dirname(__DIR__) . '/vendor/autoload.php';

$checks = 0;

function sameConsumer(mixed $actual, mixed $expected, string $message): void
{
    ++$GLOBALS['checks'];
    if ($actual !== $expected) {
        throw new RuntimeException('Consumer contract mismatch: ' . $message);
    }
}

function consumerFailure(callable $operation, string $class): Throwable
{
    try {
        $operation();
    } catch (Throwable $failure) {
        sameConsumer($failure::class, $class, 'exception classification');
        return $failure;
    }
    throw new LogicException('Expected consumer failure: ' . $class);
}

/**
 * Positive steps cap an actual read, zero simulates a temporary empty result,
 * -1 returns more bytes than requested, and Throwable steps fail unchanged.
 * EOF deliberately becomes observable only after an empty underlying read.
 * Each consumer gets a separate borrowed stream and independent read schedule.
 *
 * @param list<int|Throwable> $schedule
 * @param callable(StreamInterface, StreamInterface, object): void $test
 */
function probeConsumer(string $payload, array $schedule, callable $test): void
{
    $inner = Utils::streamFor($payload);
    $state = (object) ['reads' => 0, 'eof' => false, 'emptyAtEof' => false, 'requests' => [], 'rewinds' => 0];
    $stream = FnStream::decorate($inner, [
        'rewind' => static function () use ($inner, $state): void {
            ++$state->rewinds;
            $state->eof = false;
            $inner->rewind();
        },
        'eof' => static fn (): bool => $state->eof,
        'read' => static function (int $length) use ($inner, $state, $schedule): string {
            $state->requests[] = $length;
            $step = $schedule[$state->reads++] ?? 65536;
            if ($step instanceof Throwable) {
                throw $step;
            }
            if ($step === -1) {
                return str_repeat('x', $length + 1);
            }
            if ($step === 0) {
                return '';
            }
            $bytes = $inner->read(min($step, $length));
            if ($bytes === '') {
                $state->eof = true;
                $state->emptyAtEof = true;
            }
            return $bytes;
        },
    ]);
    try {
        $test($stream, $inner, $state);
        sameConsumer($inner->isReadable(), true, 'borrowed stream remains readable');
    } finally {
        $stream->close();
    }
}

$payload = "ab\0c\xffdefgh";
$schedule = [1, 3, 2, 4];
probeConsumer($payload, $schedule, static function ($stream, $inner, $state) use ($payload): void {
    $inner->seek(2);
    sameConsumer(iterator_to_array(StreamReader::readChunks($stream, 4)), str_split($payload, 4), 'Reader coalesces logical chunks');
    sameConsumer($inner->tell(), 2, 'Reader Auto restores original position');
    sameConsumer($state->emptyAtEof, true, 'Reader accepts EOF established by read');
});
probeConsumer($payload, $schedule, static function ($stream, $inner, $state) use ($payload): void {
    $inner->seek(2);
    sameConsumer((new Hasher())->hash($stream)->hex, hash('sha256', $payload), 'Hasher digests complete binary content');
    sameConsumer($inner->tell(), 0, 'Hasher rewinds after success');
    sameConsumer($state->rewinds, 2, 'Hasher rewinds before and after success');
    sameConsumer($state->emptyAtEof, true, 'Hasher accepts EOF established by read');
});
probeConsumer($payload, $schedule, static function ($stream, $inner, $state) use ($payload): void {
    $inner->seek(2);
    $iterator = new StreamIterator($stream, 4);
    sameConsumer(iterator_to_array($iterator), [
        0 => substr($payload, 0, 1),
        1 => substr($payload, 1, 3),
        4 => substr($payload, 4, 2),
        6 => substr($payload, 6, 4),
    ], 'Iterator retains raw short-read boundaries and byte offsets');
    sameConsumer($inner->tell(), strlen($payload), 'Iterator consumes the stream');
    sameConsumer($iterator->valid(), false, 'Iterator invalid at EOF');
    sameConsumer($state->emptyAtEof, true, 'Iterator accepts EOF established by read');
});

probeConsumer('abcdef', [1, 0, 3], static function ($stream, $inner, $state): void {
    consumerFailure(static fn () => StreamReader::read($stream, mode: StreamReadMode::Consume), StreamReadException::class);
    sameConsumer($inner->tell(), 1, 'Reader Consume retains accepted prefix on stall');
    sameConsumer($state->reads, 2, 'Reader never retries nonprogress');
});
probeConsumer('abcdef', [1, 0, 3], static function ($stream, $inner, $state): void {
    consumerFailure(static fn () => (new Hasher())->hash($stream), RuntimeException::class);
    sameConsumer($inner->tell(), 1, 'Hasher retains failure position');
    sameConsumer($state->rewinds, 1, 'Hasher does not rewind on failure');
    sameConsumer($state->reads, 2, 'Hasher never retries nonprogress');
});
probeConsumer('abcdef', [1, 0, 3], static function ($stream, $inner, $state): void {
    $iterator = new StreamIterator($stream, 4);
    $iterator->rewind();
    sameConsumer($iterator->current(), 'a', 'Iterator first short chunk');
    consumerFailure($iterator->next(...), RuntimeException::class);
    sameConsumer($iterator->valid(), false, 'Iterator invalidated on stall');
    sameConsumer($iterator->current(), '', 'Iterator clears stale chunk');
    sameConsumer($inner->tell(), 1, 'Iterator retains stall position');
    sameConsumer($state->reads, 2, 'Iterator never retries by default');
});
probeConsumer('abcdef', [1, 0, 3], static function ($stream, $inner, $state): void {
    $iterator = new StreamIterator($stream, 4, allowEmptyReads: true);
    $iterator->rewind();
    sameConsumer($iterator->current(), 'a', 'Readiness iterator first chunk');
    $iterator->next();
    sameConsumer($iterator->valid(), true, 'Readiness iterator permits empty non-EOF chunk');
    sameConsumer($iterator->current(), '', 'Readiness iterator exposes empty result');
    sameConsumer($iterator->key(), 1, 'Empty result retains byte offset');
    sameConsumer($state->reads, 2, 'Readiness iterator does not spin');
    $iterator->next();
    sameConsumer($iterator->current(), 'bcd', 'Manual advance resumes available bytes');
    sameConsumer($iterator->key(), 1, 'Resumed chunk starts at unchanged offset');
    sameConsumer($inner->tell(), 4, 'Readiness iterator advances only accepted bytes');
});

foreach ([false, true] as $allowEmpty) {
    probeConsumer('abc', [-1], static function ($stream, $inner, $state) use ($allowEmpty): void {
        $iterator = new StreamIterator($stream, 2, allowEmptyReads: $allowEmpty);
        consumerFailure($iterator->rewind(...), RuntimeException::class);
        sameConsumer($iterator->valid(), false, 'Oversized read is invalid under either readiness policy');
        sameConsumer($state->reads, 1, 'Iterator rejects oversized read without retrying');
    });
}
probeConsumer('abc', [-1], static function ($stream, $inner, $state): void {
    consumerFailure(static fn () => StreamReader::readPrefix($stream, 2, StreamReadMode::Consume), StreamReadException::class);
    sameConsumer($state->reads, 1, 'Reader rejects oversized read without retrying');
});
probeConsumer('abc', [-1], static function ($stream, $inner, $state): void {
    consumerFailure(static fn () => (new Hasher())->hash($stream), RuntimeException::class);
    sameConsumer($state->reads, 1, 'Hasher rejects oversized read without retrying');
});

foreach ([new RuntimeException('transport failed'), new LogicException('implementation failed')] as $cause) {
    probeConsumer('abcdef', [1, $cause], static function ($stream, $inner, $state) use ($cause): void {
        $failure = consumerFailure(static fn () => (new Hasher())->hash($stream), $cause::class);
        sameConsumer($failure, $cause, 'Hasher preserves exact transport throwable');
        sameConsumer($inner->tell(), 1, 'Hasher preserves failure cursor');
    });
    probeConsumer('abcdef', [1, $cause], static function ($stream, $inner, $state) use ($cause): void {
        $iterator = new StreamIterator($stream, 4);
        $iterator->rewind();
        $failure = consumerFailure($iterator->next(...), $cause::class);
        sameConsumer($failure, $cause, 'Iterator preserves exact transport throwable');
        sameConsumer($iterator->valid(), false, 'Iterator invalidates failed advance');
        sameConsumer($inner->tell(), 1, 'Iterator preserves failure cursor');
    });
    probeConsumer('abcdef', [1, $cause], static function ($stream, $inner, $state) use ($cause): void {
        $class = $cause instanceof RuntimeException ? StreamReadException::class : $cause::class;
        $failure = consumerFailure(static fn () => StreamReader::read($stream, mode: StreamReadMode::Consume), $class);
        sameConsumer($failure === $cause || $failure->getPrevious() === $cause, true, 'Reader preserves transport cause');
        sameConsumer($inner->tell(), 1, 'Reader Consume preserves failure cursor');
    });
}

sameConsumer(
    realpath((new ReflectionClass(StreamHashOperations::class))->getFileName()),
    realpath(dirname(__DIR__) . '/vendor/componenta/hasher/src/StreamHashOperations.php'),
    'Shared hash implementation must come from the installed Hasher candidate',
);
printf("Reader/Hasher/Iterator consumer contracts verified: %d checks.\n", $checks);
