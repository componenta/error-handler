<?php

declare(strict_types=1);

namespace Componenta\Error\Renderer;

use Closure;
use Componenta\Error\Internal\FailureLog;
use RuntimeException;
use Throwable;

/** Captures a renderer's output without forwarding intermediate flushes to the caller. */
final class RenderBuffer
{
    /**
     * Use the returned string for renderers with a result, or the captured
     * bytes for templates that print their result. Never mix the two.
     *
     * @param (Closure(): string)|(Closure(): void) $render
     */
    public static function capture(Closure $render, string $source): string
    {
        $level = ob_get_level();
        $flushed = '';
        $closed = false;
        $handler = static function (string $chunk, int $phase) use (&$flushed, &$closed): string {
            if ($phase & PHP_OUTPUT_HANDLER_FLUSH) {
                $flushed .= $chunk;
            }
            if ($phase & PHP_OUTPUT_HANDLER_FINAL) {
                $closed = true;
            }
            return '';
        };
        if (!ob_start($handler)) {
            throw new RuntimeException("Unable to start the $source output buffer.");
        }

        try {
            $content = $render();
            // A renderer can close the capture buffer and replace it at the same depth.
            if ($closed || ob_get_level() !== $level + 1) {
                throw new RuntimeException("Unexpected $source output buffer state.");
            }
            if (is_string($content)) {
                return $content;
            }
            $output = ob_get_contents();
            if ($output === false) {
                throw new RuntimeException("Unable to read the $source output buffer.");
            }

            return $flushed . $output;
        } finally {
            while (($before = ob_get_level()) > $level) {
                $flags = ob_get_status()['flags'] ?? 0;
                if (!is_int($flags) || ($flags & PHP_OUTPUT_HANDLER_REMOVABLE) === 0) {
                    FailureLog::write('renderer output buffer', new RuntimeException('Non-removable output buffer.'));
                    break;
                }
                try {
                    ob_end_clean();
                } catch (Throwable $failure) { // @phpstan-ignore catch.neverThrown (PHP invokes user output handlers during cleanup.)
                    FailureLog::write('renderer output buffer', $failure);
                }
                if (ob_get_level() >= $before) {
                    break;
                }
            }
        }
    }
}
