<?php

declare(strict_types=1);

namespace Componenta\Error\Renderer;

use Componenta\Error\ErrorContextInterface;
use Componenta\Error\ErrorOccurrence;
use Componenta\Error\Context\CliErrorContextInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Throwable;

/**
 * Beautiful console error renderer with ANSI colors
 *
 * Features:
 * - Colorful box-styled exception display
 * - Stack trace with syntax highlighting
 * - Source code preview with line numbers
 * - Previous exceptions chain
 * - Detailed or reduced diagnostics (both expose the exception message)
 *
 * @example
 * ```php
 * $renderer = new ConsoleErrorRenderer(debug: true);
 *
 * try {
 *     // your code
 * } catch (Throwable $e) {
 *     echo $renderer->render((new \Componenta\Error\ErrorOccurrenceFactory())->create($e), \Componenta\Error\Context\CliContext::fromArgv());
 * }
 * ```
 */
final readonly class ConsoleErrorRenderer implements ErrorRendererInterface
{
    // ═══════════════════════════════════════════════════════════════════════════
    // ANSI Codes
    // ═══════════════════════════════════════════════════════════════════════════

    private const string RESET = "\033[0m";
    private const string BOLD = "\033[1m";
    private const string ITALIC = "\033[3m";

    // Foreground colors
    private const string FG_RED = "\033[31m";
    private const string FG_GREEN = "\033[32m";
    private const string FG_YELLOW = "\033[33m";
    private const string FG_MAGENTA = "\033[35m";
    private const string FG_CYAN = "\033[36m";
    private const string FG_WHITE = "\033[37m";
    private const string FG_GRAY = "\033[90m";
    private const string FG_BRIGHT_RED = "\033[91m";
    private const string FG_BRIGHT_GREEN = "\033[92m";
    private const string FG_BRIGHT_YELLOW = "\033[93m";
    private const string FG_BRIGHT_BLUE = "\033[94m";
    private const string FG_BRIGHT_MAGENTA = "\033[95m";
    private const string FG_BRIGHT_CYAN = "\033[96m";
    private const string FG_BRIGHT_WHITE = "\033[97m";

    // Background colors
    private const string BG_BRIGHT_RED = "\033[101m";

    // ═══════════════════════════════════════════════════════════════════════════
    // Box Drawing Characters (Unicode)
    // ═══════════════════════════════════════════════════════════════════════════

    private const string BOX_TL = '╭';
    private const string BOX_TR = '╮';
    private const string BOX_BL = '╰';
    private const string BOX_BR = '╯';
    private const string BOX_H = '─';
    private const string BOX_V = '│';

    // ═══════════════════════════════════════════════════════════════════════════
    // Icons (Unicode)
    // ═══════════════════════════════════════════════════════════════════════════

    private const string ICON_ERROR = '✖';
    private const string ICON_INFO = 'ℹ';
    private const string ICON_ARROW = '->';
    private const string ICON_DOT = '●';
    private const string ICON_CHAIN = '⤷';
    private const string ICON_FILE = '📄';
    private const string ICON_CODE = '❯';

    private const int DEFAULT_WIDTH = 120;
    private const int CONTEXT_LINES = 5;

    /**
     * @param bool $debug Show detailed stack trace and code preview; false still exposes the exception message
     * @param bool|null $colors Explicit ANSI colors, or null to follow the current CLI error output
     * @param int $terminalWidth Terminal width (0 = auto-detect)
     * @param int $contextLines Number of code context lines
     * @param bool $showPreviousExceptions Show exception chain
     */
    public function __construct(
        private bool $debug = true,
        private ?bool $colors = null,
        private int $terminalWidth = 0,
        private int $contextLines = self::CONTEXT_LINES,
        private bool $showPreviousExceptions = true,
    ) {}

    // ═══════════════════════════════════════════════════════════════════════════
    // Main render method
    // ═══════════════════════════════════════════════════════════════════════════

    public function render(ErrorOccurrence $error, ErrorContextInterface $context): RenderedError
    {
        // Resolve the target once per invocation. Do not keep a terminal decision
        // in shared renderer state or repeatedly query the output for each token.
        if ($this->colors === null) {
            return (new self(
                debug: $this->debug,
                colors: self::supportsColors($context),
                terminalWidth: $this->terminalWidth,
                contextLines: $this->contextLines,
                showPreviousExceptions: $this->showPreviousExceptions,
            ))->renderResolved($error, $context);
        }

        return $this->renderResolved($error, $context);
    }

    private function renderResolved(ErrorOccurrence $error, ErrorContextInterface $context): RenderedError
    {
        $exception = $error->exception;
        $width = $this->getWidth();
        $output = [];

        // Header with error icon
        $output[] = '';
        $output[] = $this->renderHeader($exception, $width);
        $output[] = '';

        // Exception box
        $output[] = $this->renderExceptionBox($exception, $width);
        $output[] = '';

        if ($this->debug) {
            // Code preview
            if ($exception->getFile() && $exception->getLine()) {
                $output[] = $this->renderCodePreview(
                    $exception->getFile(),
                    $exception->getLine(),
                    $width,
                );
                $output[] = '';
            }

            // Stack trace
            $output[] = $this->renderStackTrace($exception, $width);
            $output[] = '';

            // Previous exceptions
            if ($this->showPreviousExceptions && $exception->getPrevious()) {
                $output[] = $this->renderPreviousExceptions($exception, $width);
                $output[] = '';
            }

            // Context info
            if ($context instanceof CliErrorContextInterface) {
                $output[] = $this->renderContext($context, $width);
                $output[] = '';
            }
        }

        return new RenderedError(implode("\n", $output) . "\nError ID: " . $error->id, 'text/plain; charset=utf-8');
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Render components
    // ═══════════════════════════════════════════════════════════════════════════

    private function renderHeader(Throwable $exception, int $width): string
    {
        $type = $this->getExceptionType($exception);
        $icon = self::ICON_ERROR;

        $header = " {$icon}  {$type} ";
        $line = str_repeat(self::BOX_H, $width);

        return $this->color(
            $line . "\n" . $this->center($header, $width) . "\n" . $line,
            self::FG_BRIGHT_RED,
            self::BOLD,
        );
    }

    private function renderExceptionBox(Throwable $exception, int $width): string
    {
        $innerWidth = $width - 4;
        $lines = [];

        // Exception class
        $class = \Componenta\Error\Diagnostic\DiagnosticData::terminal($exception::class);
        $lines[] = $this->color($class, self::FG_BRIGHT_YELLOW, self::BOLD);
        $lines[] = '';

        // Message (wrapped)
        $wrappedMessage = $this->wordWrap(self::exceptionMessage($exception), $innerWidth);
        foreach (explode("\n", $wrappedMessage) as $msgLine) {
            $lines[] = $this->color($msgLine, self::FG_WHITE);
        }
        $lines[] = '';

        // Location
        if ($exception->getFile()) {
            $file = $this->shortenPath($exception->getFile());
            $line = $exception->getLine();
            $location = sprintf(
                '%s %s %s line %s',
                self::ICON_FILE,
                $this->color($file, self::FG_CYAN),
                $this->color(self::ICON_ARROW, self::FG_GRAY),
                $this->color((string) $line, self::FG_BRIGHT_YELLOW, self::BOLD),
            );
            $lines[] = $location;
        }

        // Code
        $exceptionCode = \Componenta\Error\Diagnostic\DiagnosticData::normalizeExceptionCode($exception->getCode());
        if ($exceptionCode !== 0) {
            $code = sprintf(
                '%s Code: %s',
                self::ICON_INFO,
                $this->color(\Componenta\Error\Diagnostic\DiagnosticData::terminal((string) $exceptionCode), self::FG_BRIGHT_MAGENTA),
            );
            $lines[] = $code;
        }

        return $this->box($lines, $width, self::FG_RED);
    }

    private static function exceptionMessage(Throwable $exception): string
    {
        $message = \Componenta\Error\Diagnostic\DiagnosticData::boundedText($exception->getMessage());

        return $message === '' ? '(no message)' : \Componenta\Error\Diagnostic\DiagnosticData::terminal($message);
    }

    private function renderCodePreview(string $file, int $errorLine, int $width): string
    {
        $excerpt = \Componenta\Error\Diagnostic\SourceExcerpt::read($file, $errorLine, $this->contextLines);
        if ($excerpt === null) {
            return '';
        }

        $lines = $excerpt['lines'];
        $start = $excerpt['startLine'];
        $end = $start + count($lines) - 1;

        $output = [];
        $maxLineNum = strlen((string) $end);

        // Header
        $shortFile = $this->shortenPath($file);
        $header = sprintf(
            ' %s %s ',
            self::ICON_CODE,
            $this->color($shortFile, self::FG_CYAN, self::BOLD),
        );
        $output[] = $this->color(self::BOX_TL . str_repeat(self::BOX_H, 2), self::FG_GRAY) .
            $header .
            $this->color(str_repeat(self::BOX_H, max(0, $width - $this->visibleLength($header) - 4)) . self::BOX_TR, self::FG_GRAY);

        // Code lines
        for ($i = $start; $i <= $end; $i++) {
            $lineContent = \Componenta\Error\Diagnostic\DiagnosticData::terminal(rtrim($lines[$i - $start] ?? '', "\r\n"));
            $lineNum = str_pad((string) $i, $maxLineNum, ' ', STR_PAD_LEFT);
            $isErrorLine = ($i === $errorLine);

            // Line number
            $numColor = $isErrorLine ? self::FG_BRIGHT_RED : self::FG_GRAY;
            $lineNumStr = $this->color($lineNum, $numColor);

            // Separator
            $separator = $isErrorLine
                ? $this->color(' ' . self::ICON_ARROW . ' ', self::FG_BRIGHT_RED, self::BOLD)
                : $this->color(' ' . self::BOX_V . ' ', self::FG_GRAY);

            // Code content with highlighting
            $code = $this->highlightPhp($lineContent);

            if ($isErrorLine) {
                $availableWidth = $width - $maxLineNum - 6;
                $paddedCode = str_pad($lineContent, $availableWidth);
                $code = $this->color($paddedCode, self::FG_BRIGHT_WHITE, self::BG_BRIGHT_RED);
            }

            $prefix = $this->color(self::BOX_V . ' ', self::FG_GRAY);

            $output[] = $prefix . $lineNumStr . $separator . $code;
        }

        // Footer
        $output[] = $this->color(
            self::BOX_BL . str_repeat(self::BOX_H, $width - 2) . self::BOX_BR,
            self::FG_GRAY,
        );

        return implode("\n", $output);
    }

    private function renderStackTrace(Throwable $exception, int $width): string
    {
        $trace = $exception->getTrace();
        if (empty($trace)) {
            return '';
        }

        $output = [];

        // Header
        $header = sprintf(
            ' %s Stack Trace (%d frames) ',
            self::ICON_DOT,
            count($trace),
        );
        $output[] = $this->color(
            str_repeat(self::BOX_H, 2) . $header . str_repeat(self::BOX_H, max(0, $width - $this->visibleLength($header) - 2)),
            self::FG_BRIGHT_BLUE,
            self::BOLD,
        );
        $output[] = '';

        // Frames
        $maxFrames = min(15, count($trace));
        foreach (array_slice($trace, 0, $maxFrames) as $index => $frame) {
            $output[] = $this->renderFrame($index, $frame, $width);
        }

        if (count($trace) > $maxFrames) {
            $remaining = count($trace) - $maxFrames;
            $output[] = '';
            $output[] = $this->color(
                sprintf('   ... and %d more frame(s)', $remaining),
                self::FG_GRAY,
                self::ITALIC,
            );
        }

        return implode("\n", $output);
    }

    /** @param array{function?: string, line?: int, file?: string, class?: class-string, type?: '->'|'::', args?: list<mixed>, object?: object} $frame */
    private function renderFrame(int $index, array $frame, int $width): string
    {
        $lines = [];

        // Frame number
        $num = $this->color(
            str_pad('#' . $index, 4, ' ', STR_PAD_LEFT),
            self::FG_GRAY,
        );

        // Function/method call
        $call = '';
        if (isset($frame['class'])) {
            $class = $this->color(\Componenta\Error\Diagnostic\DiagnosticData::terminal($frame['class']), self::FG_BRIGHT_CYAN);
            $type = $this->color($frame['type'] ?? '::', self::FG_GRAY);
            $function = $this->color(\Componenta\Error\Diagnostic\DiagnosticData::terminal($frame['function'] ?? ''), self::FG_BRIGHT_YELLOW);
            $call = $class . $type . $function;
        } elseif (isset($frame['function'])) {
            $call = $this->color(\Componenta\Error\Diagnostic\DiagnosticData::terminal($frame['function']), self::FG_BRIGHT_YELLOW);
        }

        // Arguments summary
        $args = '';
        if (!empty($frame['args'])) {
            $argTypes = array_map(fn($arg) => $this->getArgType($arg), array_slice($frame['args'], 0, 64));
            if (count($frame['args']) > 64) {
                $argTypes[] = '...';
            }
            $args = $this->color('(' . implode(', ', $argTypes) . ')', self::FG_GRAY);
        } else {
            $args = $this->color('()', self::FG_GRAY);
        }

        $lines[] = sprintf('%s %s%s', $num, $call, $args);

        // File location
        if (isset($frame['file'])) {
            $file = $this->shortenPath($frame['file']);
            $line = $frame['line'] ?? '?';
            $location = sprintf(
                '     %s %s:%s',
                $this->color(self::ICON_ARROW, self::FG_GRAY),
                $this->color($file, self::FG_CYAN),
                $this->color((string) $line, self::FG_BRIGHT_YELLOW),
            );
            $lines[] = $location;
        }

        $lines[] = '';

        return implode("\n", $lines);
    }

    private function renderPreviousExceptions(Throwable $exception, int $width): string
    {
        $output = [];

        // Header
        $header = sprintf(' %s Previous Exceptions ', self::ICON_CHAIN);
        $output[] = $this->color(
            str_repeat(self::BOX_H, 2) . $header . str_repeat(self::BOX_H, max(0, $width - $this->visibleLength($header) - 2)),
            self::FG_BRIGHT_MAGENTA,
            self::BOLD,
        );
        $output[] = '';

        $prev = $exception->getPrevious();
        $depth = 1;
        $maxDepth = 5;

        while ($prev !== null && $depth <= $maxDepth) {
            $indent = str_repeat('  ', $depth);
            $type = $this->color(\Componenta\Error\Diagnostic\DiagnosticData::terminal($prev::class), self::FG_YELLOW);
            $message = $this->truncate(self::exceptionMessage($prev), 60);

            $output[] = sprintf(
                '%s%s %s: %s',
                $indent,
                $this->color(self::ICON_CHAIN, self::FG_MAGENTA),
                $type,
                $this->color($message, self::FG_WHITE),
            );

            if ($prev->getFile()) {
                $file = $this->shortenPath($prev->getFile());
                $output[] = sprintf(
                    '%s  %s %s:%s',
                    $indent,
                    $this->color(self::ICON_ARROW, self::FG_GRAY),
                    $this->color($file, self::FG_CYAN),
                    $this->color((string) $prev->getLine(), self::FG_BRIGHT_YELLOW),
                );
            }

            $output[] = '';
            $prev = $prev->getPrevious();
            $depth++;
        }

        if ($prev !== null) {
            $output[] = $this->color('  ... more previous exceptions', self::FG_GRAY);
        }

        return implode("\n", $output);
    }

    private function renderContext(CliErrorContextInterface $context, int $width): string
    {
        $output = [];

        // Header
        $header = sprintf(' %s Context ', self::ICON_INFO);
        $output[] = $this->color(
            str_repeat(self::BOX_H, 2) . $header . str_repeat(self::BOX_H, max(0, $width - $this->visibleLength($header) - 2)),
            self::FG_BRIGHT_GREEN,
            self::BOLD,
        );
        $output[] = '';

        $input = $context->input;
        $output[] = $this->color('  Input:', self::FG_GREEN, self::BOLD);

        $firstArg = $input->getFirstArgument();
        if ($firstArg !== null && $firstArg !== '') {
            $output[] = sprintf(
                '    %s Command: %s',
                self::ICON_DOT,
                $this->color(\Componenta\Error\Diagnostic\DiagnosticData::terminal($firstArg), self::FG_CYAN),
            );
        }

        $args = \Componenta\Error\Diagnostic\DiagnosticData::sanitize($input->getArguments());
        if (is_array($args) && $args !== []) {
            $output[] = sprintf(
                '    %s Arguments: %s',
                self::ICON_DOT,
                $this->color(json_encode($args, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '(unavailable)', self::FG_WHITE),
            );
        }

        $options = \Componenta\Error\Diagnostic\DiagnosticData::sanitize($input->getOptions());
        if (is_array($options)) {
            $filteredOptions = array_filter($options, static fn (mixed $v): bool => $v !== false && $v !== null && $v !== []);
            if ($filteredOptions !== []) {
                $output[] = sprintf(
                    '    %s Options: %s',
                    self::ICON_DOT,
                    $this->color(json_encode($filteredOptions, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) ?: '(unavailable)', self::FG_WHITE),
                );
            }
        }

        // Custom attributes
        $attributes = \Componenta\Error\Diagnostic\DiagnosticData::sanitize($context->getAttributes());
        if (is_array($attributes) && $attributes !== []) {
            $output[] = '';
            $output[] = $this->color('  Attributes:', self::FG_GREEN, self::BOLD);
            foreach ($attributes as $key => $value) {
                $output[] = sprintf(
                    '    %s %s: %s',
                    self::ICON_DOT,
                    $this->color(\Componenta\Error\Diagnostic\DiagnosticData::terminal((string) $key), self::FG_CYAN),
                    $this->color(\Componenta\Error\Diagnostic\DiagnosticData::terminal($this->formatValue($value)), self::FG_WHITE),
                );
            }
        }

        $output[] = '';

        return implode("\n", $output);
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Helper methods
    // ═══════════════════════════════════════════════════════════════════════════

    /** @param list<string> $lines */
    private function box(array $lines, int $width, string $borderColor = self::FG_GRAY): string
    {
        $innerWidth = $width - 4;
        $output = [];

        // Top border
        $output[] = $this->color(
            self::BOX_TL . str_repeat(self::BOX_H, $width - 2) . self::BOX_TR,
            $borderColor,
        );

        // Content lines
        foreach ($lines as $line) {
            $visibleLen = $this->visibleLength($line);
            $padding = max(0, $innerWidth - $visibleLen);
            $output[] = $this->color(self::BOX_V . ' ', $borderColor) .
                $line . str_repeat(' ', $padding) .
                $this->color(' ' . self::BOX_V, $borderColor);
        }

        // Bottom border
        $output[] = $this->color(
            self::BOX_BL . str_repeat(self::BOX_H, $width - 2) . self::BOX_BR,
            $borderColor,
        );

        return implode("\n", $output);
    }

    private function color(string $text, string $fg = '', string ...$styles): string
    {
        if (!$this->colors) {
            return $text;
        }

        $codes = array_filter([$fg, ...$styles]);
        if (empty($codes)) {
            return $text;
        }

        return implode('', $codes) . $text . self::RESET;
    }

    private function visibleLength(string $text): int
    {
        return mb_strlen(preg_replace('/\033\[[0-9;]*m/', '', $text) ?? $text);
    }

    private function center(string $text, int $width): string
    {
        $visibleLen = $this->visibleLength($text);
        $padding = max(0, ($width - $visibleLen) / 2);

        return str_repeat(' ', (int) floor($padding)) . $text . str_repeat(' ', (int) ceil($padding));
    }

    private function wordWrap(string $text, int $width): string
    {
        $width = max(1, $width);
        $lines = [];
        // Bound per-message work; other diagnostic fields have their own budgets.
        $text = mb_strcut($text, 0, 16_384, 'UTF-8');
        foreach (explode("\n", $text) as $line) {
            while (mb_strlen($line, 'UTF-8') > $width) {
                $prefix = mb_substr($line, 0, $width, 'UTF-8');
                $space = mb_strrpos($prefix, ' ', 0, 'UTF-8');
                $cut = $space !== false && $space > 0 ? $space : $width;
                $lines[] = mb_substr($line, 0, $cut, 'UTF-8');
                $line = mb_substr($line, $cut + ($cut !== $width ? 1 : 0), null, 'UTF-8');
            }
            $lines[] = $line;
        }

        return implode("\n", $lines);
    }

    private function truncate(string $text, int $maxLength): string
    {
        if (mb_strlen($text, 'UTF-8') <= $maxLength) {
            return $text;
        }

        return mb_substr($text, 0, $maxLength - 3, 'UTF-8') . '...';
    }

    private function shortenPath(string $path): string
    {
        // Try to make path relative to common roots
        $roots = [
            getcwd(),
            dirname(__DIR__, 4), // vendor parent
        ];

        foreach ($roots as $root) {
            if ($root && str_starts_with($path, $root . '/')) {
                return \Componenta\Error\Diagnostic\DiagnosticData::terminal(substr($path, strlen($root) + 1));
            }
        }

        return \Componenta\Error\Diagnostic\DiagnosticData::terminal($path);
    }

    private function getExceptionType(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof \ArgumentCountError => 'Argument Count Error',
            $exception instanceof \TypeError => 'Type Error',
            $exception instanceof \ValueError => 'Value Error',
            $exception instanceof \Error => 'PHP Error',
            $exception instanceof \ErrorException => 'Error Exception',
            $exception instanceof \InvalidArgumentException => 'Invalid Argument',
            $exception instanceof \OutOfBoundsException => 'Out of Bounds',
            $exception instanceof \RuntimeException => 'Runtime Exception',
            $exception instanceof \DomainException => 'Entity Exception',
            $exception instanceof \LogicException => 'Logic Exception',
            default => 'Exception',
        };
    }

    private function getArgType(mixed $arg): string
    {
        return match (true) {
            is_null($arg) => $this->color('null', self::FG_MAGENTA),
            is_bool($arg) => $this->color($arg ? 'true' : 'false', self::FG_MAGENTA),
            is_int($arg) => $this->color('int', self::FG_BRIGHT_BLUE),
            is_float($arg) => $this->color('float', self::FG_BRIGHT_BLUE),
            is_string($arg) => $this->color('string', self::FG_BRIGHT_GREEN) .
                $this->color('[' . min(strlen($arg), 20) . ']', self::FG_GRAY),
            is_array($arg) => $this->color('array', self::FG_YELLOW) .
                $this->color('[' . count($arg) . ']', self::FG_GRAY),
            is_object($arg) => $this->color($this->getShortClass($arg::class), self::FG_CYAN),
            is_resource($arg) => $this->color('resource', self::FG_MAGENTA),
            default => $this->color('mixed', self::FG_GRAY),
        };
    }

    private function getShortClass(string $class): string
    {
        $parts = explode('\\', $class);
        return \Componenta\Error\Diagnostic\DiagnosticData::terminal(end($parts));
    }

    private function formatValue(mixed $value): string
    {
        return match (true) {
            is_null($value) => 'null',
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            is_array($value) => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: 'array',
            is_object($value) => $value::class,
            default => gettype($value),
        };
    }

    /**
     * Simple PHP syntax highlighting
     */
    private function highlightPhp(string $code): string
    {
        if (!$this->colors) {
            return $code;
        }

        // Keywords
        $keywords = [
            'function', 'class', 'interface', 'trait', 'enum', 'extends', 'implements',
            'public', 'private', 'protected', 'static', 'final', 'abstract', 'readonly',
            'return', 'if', 'else', 'elseif', 'while', 'for', 'foreach', 'switch', 'case',
            'break', 'continue', 'throw', 'try', 'catch', 'finally', 'new', 'use', 'namespace',
            'const', 'true', 'false', 'null', 'match', 'fn', 'yield', 'from',
        ];

        // Highlight strings
        $code = preg_replace_callback(
            '/(["\'])(?:(?!\1|\\\\).|\\\\.)*\1/',
            fn($m) => $this->color($m[0], self::FG_BRIGHT_GREEN),
            $code,
        ) ?? $code;

        // Highlight numbers
        $code = preg_replace_callback(
            '/\b(\d+(?:\.\d+)?)\b/',
            fn($m) => $this->color($m[0], self::FG_BRIGHT_BLUE),
            $code,
        ) ?? $code;

        // Highlight variables
        $code = preg_replace_callback(
            '/(\$[a-zA-Z_][a-zA-Z0-9_]*)/',
            fn($m) => $this->color($m[0], self::FG_BRIGHT_CYAN),
            $code,
        ) ?? $code;

        // Highlight keywords
        foreach ($keywords as $kw) {
            $code = preg_replace_callback(
                '/\b(' . preg_quote($kw, '/') . ')\b/',
                fn($m) => $this->color($m[0], self::FG_MAGENTA, self::BOLD),
                $code,
            ) ?? $code;
        }

        // Highlight comments
        $code = preg_replace_callback(
            '/(\/\/.*$|\/\*.*?\*\/|#.*$)/m',
            fn($m) => $this->color($m[0], self::FG_GRAY, self::ITALIC),
            $code,
        ) ?? $code;

        return $code;
    }

    // ═══════════════════════════════════════════════════════════════════════════
    // Terminal detection
    // ═══════════════════════════════════════════════════════════════════════════

    private function getWidth(): int
    {
        if ($this->terminalWidth > 0) {
            return max(20, min(200, $this->terminalWidth));
        }

        return self::detectTerminalWidth();
    }

    private static function detectTerminalWidth(): int
    {
        // Environment variable
        $columns = getenv('COLUMNS');
        if ($columns !== false && is_numeric($columns)) {
            return max(20, min((int) $columns, 200));
        }

        return self::DEFAULT_WIDTH;
    }

    private static function supportsColors(ErrorContextInterface $context): bool
    {
        if (getenv('NO_COLOR') !== false || !$context instanceof CliErrorContextInterface) {
            return false;
        }

        $output = $context->output;
        if ($output instanceof ConsoleOutputInterface) {
            $output = $output->getErrorOutput();
        }

        return $output->isDecorated();
    }

    public function supports(ErrorOccurrence $error, ErrorContextInterface $context): bool
    {
        return $context instanceof CliErrorContextInterface;
    }

}
