<?php

declare(strict_types=1);

namespace Componenta\Error\Tests\Renderer;

use Componenta\Error\ErrorOccurrence;
use Throwable;
use RuntimeException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\TestDox;
use Componenta\Error\Context\CliContext;
use Componenta\Error\ErrorContextInterface;
use Componenta\Error\Renderer\ErrorRendererInterface;
use Componenta\Error\Renderer\RenderedError;
use Componenta\Error\Renderer\CompositeErrorRenderer;
use Componenta\Error\Tests\Fixture\ErrorRendererStub;

#[TestDox('CompositeErrorRenderer')]
final class CompositeErrorRendererTest extends TestCase
{
    public function testRenderDelegatesToFirstSupportingRenderer(): void
    {
        $notSupporting = new class implements ErrorRendererInterface {
            public function supports(ErrorOccurrence $error, ErrorContextInterface $context): bool { return false; }
            public function render(ErrorOccurrence $error, ErrorContextInterface $context): RenderedError { return new RenderedError('not-supporting', 'text/plain; charset=utf-8'); }
        };

        $supporting = new class implements ErrorRendererInterface {
            public function supports(ErrorOccurrence $error, ErrorContextInterface $context): bool { return true; }
            public function render(ErrorOccurrence $error, ErrorContextInterface $context): RenderedError { return new RenderedError('supporting', 'text/plain; charset=utf-8'); }
        };

        $composite = new CompositeErrorRenderer();
        $composite->addRenderer($notSupporting);
        $composite->addRenderer($supporting);

        $output = $composite->render(new ErrorOccurrence(new RuntimeException(), 'ERR-test'), CliContext::fromArgv())->content;

        self::assertSame('supporting', $output);
    }

    public function testRenderUsesHigherPriorityFirst(): void
    {
        $low = new class implements ErrorRendererInterface {
            public function supports(ErrorOccurrence $error, ErrorContextInterface $context): bool { return true; }
            public function render(ErrorOccurrence $error, ErrorContextInterface $context): RenderedError { return new RenderedError('low', 'text/plain; charset=utf-8'); }
        };

        $high = new class implements ErrorRendererInterface {
            public function supports(ErrorOccurrence $error, ErrorContextInterface $context): bool { return true; }
            public function render(ErrorOccurrence $error, ErrorContextInterface $context): RenderedError { return new RenderedError('high', 'text/plain; charset=utf-8'); }
        };

        $composite = new CompositeErrorRenderer();
        $composite->addRenderer($low, priority: 0);
        $composite->addRenderer($high, priority: 100);

        $output = $composite->render(new ErrorOccurrence(new RuntimeException(), 'ERR-test'), CliContext::fromArgv())->content;

        self::assertSame('high', $output);
    }

    public function testEqualPrioritiesKeepRenderersInRegistrationOrder(): void
    {
        $composite = new CompositeErrorRenderer();
        $composite->addRenderer(new ErrorRendererStub('lower'), priority: PHP_INT_MIN);
        $composite->addRenderer(new ErrorRendererStub('first'), priority: 10);
        $composite->addRenderer(new ErrorRendererStub('second'), priority: 10);

        $rendered = $composite->render(new ErrorOccurrence(new RuntimeException(), 'ERR-test'), CliContext::fromArgv());

        self::assertSame('first', $rendered->content);
    }

    public function testRenderUsesFallbackWhenNoneSupports(): void
    {
        $fallback = new class implements ErrorRendererInterface {
            public function supports(ErrorOccurrence $error, ErrorContextInterface $context): bool { return true; }
            public function render(ErrorOccurrence $error, ErrorContextInterface $context): RenderedError { return new RenderedError('fallback', 'text/plain; charset=utf-8'); }
        };

        $notSupporting = new class implements ErrorRendererInterface {
            public function supports(ErrorOccurrence $error, ErrorContextInterface $context): bool { return false; }
            public function render(ErrorOccurrence $error, ErrorContextInterface $context): RenderedError { return new RenderedError('not-supporting', 'text/plain; charset=utf-8'); }
        };

        $composite = new CompositeErrorRenderer($fallback);
        $composite->addRenderer($notSupporting);

        $output = $composite->render(new ErrorOccurrence(new RuntimeException(), 'ERR-test'), CliContext::fromArgv())->content;

        self::assertSame('fallback', $output);
    }

    public function testCompositeDoesNotClaimUnsupportedFallback(): void
    {
        $composite = new CompositeErrorRenderer(new \Componenta\Error\Renderer\PrettyPageRenderer());
        $error = new ErrorOccurrence(new RuntimeException(), 'ERR-test');
        $context = CliContext::fromArgv();

        self::assertFalse($composite->supports($error, $context));
        $this->expectException(\InvalidArgumentException::class);
        $composite->render($error, $context);
    }

    public function testCompositeWithConditionalFallbackCanBeSkippedByParent(): void
    {
        $conditional = new CompositeErrorRenderer(new \Componenta\Error\Renderer\PrettyPageRenderer());
        $parent = new CompositeErrorRenderer(new \Componenta\Error\Renderer\SafeCliRenderer());
        $parent->addRenderer($conditional, 100);
        $error = new ErrorOccurrence(new RuntimeException('sensitive'), 'ERR-test');
        $context = CliContext::fromArgv();

        self::assertTrue($parent->supports($error, $context));
        self::assertSame('text/plain; charset=utf-8', $parent->render($error, $context)->contentType);
        self::assertStringNotContainsString('sensitive', $parent->render($error, $context)->content);
    }
}
