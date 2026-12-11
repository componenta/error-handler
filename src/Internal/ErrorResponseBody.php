<?php

declare(strict_types=1);

namespace Componenta\Error\Internal;

use Componenta\Stdlib\Exception\StreamWriteException;
use Componenta\Stdlib\StreamWriter;
use Generator;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

/** @internal */
final class ErrorResponseBody
{
    private const int CHUNK_BYTES = 8192;

    public static function write(StreamInterface $stream, string $body): void
    {
        if ($body === '') {
            return;
        }

        try {
            StreamWriter::writeChunks($stream, self::chunks($body));
        } catch (StreamWriteException $failure) {
            throw $failure->getPrevious() ?? new RuntimeException('Unable to write the complete error response.');
        }
    }

    /** @return Generator<int, string> */
    private static function chunks(string $body): Generator
    {
        $length = strlen($body);
        for ($offset = 0; $offset < $length; $offset += self::CHUNK_BYTES) {
            yield substr($body, $offset, self::CHUNK_BYTES);
        }
    }
}
