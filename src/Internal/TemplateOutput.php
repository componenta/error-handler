<?php

declare(strict_types=1);

namespace Componenta\Error\Internal;

use Componenta\Error\Renderer\RenderBuffer;

/** @internal Captures a trusted PHP template without leaking removable output buffers. */
final class TemplateOutput
{
    /** @param array<string, mixed> $data */
    public static function render(string $templatePath, array $data): string
    {
        // A static closure prevents templates from accessing renderer internals.
        return RenderBuffer::capture(static function () use ($templatePath, $data): void {
            $e = static fn (mixed $value): string => htmlspecialchars(
                is_scalar($value) ? (string) $value : '',
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8',
            );
            extract($data, EXTR_SKIP);
            require $templatePath;
        }, 'template');
    }
}
