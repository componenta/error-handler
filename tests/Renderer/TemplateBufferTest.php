<?php

declare(strict_types=1);

namespace Componenta\Error\Tests\Renderer;

use Componenta\Error\ErrorOccurrence;
use Componenta\Error\Context\HttpContext;
use Componenta\Error\Renderer\PrettyPageRenderer;
use Componenta\Error\Renderer\SafeRenderer;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TemplateBufferTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function brokenTemplates(): iterable
    {
        yield 'unbalanced success' => ['outer<?php ob_start(); echo "nested"; ?>'];
        yield 'flush followed by failure' => ['outer<?php ob_flush(); throw new RuntimeException("template failed"); ?>'];
        yield 'replacement at the same depth' => ['outer<?php ob_end_flush(); ob_start(); echo "nested"; ?>'];
        yield 'exception in nested buffer' => ['outer<?php ob_start(); echo "nested"; throw new RuntimeException("template failed"); ?>'];
        yield 'throwing output handler' => ['outer<?php ob_start(static function (string $value): string { throw new RuntimeException("cleanup failed"); }); echo "nested"; throw new RuntimeException("template failed"); ?>'];
    }

    #[DataProvider('brokenTemplates')]
    public function testSafeRendererFallsBackWithoutLeakingTemplateOutput(string $source): void
    {
        $template = tempnam(sys_get_temp_dir(), 'error-template-');
        self::assertIsString($template);
        file_put_contents($template, $source);
        $level = ob_get_level();
        ob_start();

        try {
            echo 'parent-buffer';
            $html = (new SafeRenderer(templatePath: $template))->render(
                new ErrorOccurrence(new RuntimeException('original'), 'ERR-test'),
                new HttpContext(new ServerRequest('GET', '/')),
            )->content;
            self::assertSame($level + 1, ob_get_level());
            self::assertSame('parent-buffer', ob_get_contents());
            self::assertStringContainsString('An unexpected error occurred', $html);
            self::assertStringNotContainsString('nested', $html);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            unlink($template);
        }
    }

    public function testTemplateFlushStaysInTheRenderedResponse(): void
    {
        $template = tempnam(sys_get_temp_dir(), 'error-template-');
        self::assertIsString($template);
        file_put_contents($template, 'first<?php ob_flush(); ?>second<?php ob_flush(); ?>third');
        $level = ob_get_level();
        ob_start();
        try {
            echo 'caller';
            $html = (new SafeRenderer(templatePath: $template))->render(
                new ErrorOccurrence(new RuntimeException(), 'ERR-flush'),
                new HttpContext(new ServerRequest('GET', '/')),
            )->content;

            self::assertSame('caller', ob_get_contents());
            self::assertSame('firstsecondthird', $html);
        } finally {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }
            unlink($template);
        }
    }

    #[DataProvider('brokenTemplates')]
    public function testPrettyRendererRestoresBuffersBeforePropagatingFailure(string $source): void
    {
        $template = tempnam(sys_get_temp_dir(), 'error-template-');
        self::assertIsString($template);
        file_put_contents($template, $source);
        $level = ob_get_level();

        try {
            $this->expectException(RuntimeException::class);
            (new PrettyPageRenderer(templatePath: $template, includeSource: false))->render(
                new ErrorOccurrence(new RuntimeException('original'), 'ERR-test'),
                new HttpContext(new ServerRequest('GET', '/')),
            )->content;
        } finally {
            try {
                self::assertSame($level, ob_get_level());
            } finally {
                while (ob_get_level() > $level) {
                    ob_end_clean();
                }
                unlink($template);
            }
        }
    }
}
