<?php

declare(strict_types=1);

namespace KlyzioPay\Tests\Support;

/**
 * Minimal assertion helpers for tests/run.php (no PHPUnit dependency).
 */
final class Assert
{
    public int $count = 0;

    public function true(bool $condition, string $message = 'Expected true'): void
    {
        ++$this->count;
        if (!$condition) {
            throw new AssertionFailed($message);
        }
    }

    public function false(bool $condition, string $message = 'Expected false'): void
    {
        $this->true(!$condition, $message);
    }

    public function same(mixed $expected, mixed $actual, string $message = ''): void
    {
        ++$this->count;
        if ($expected !== $actual) {
            throw new AssertionFailed(trim($message . "\n  expected: " . self::export($expected) . "\n  actual:   " . self::export($actual)));
        }
    }

    public function matches(string $pattern, string $actual, string $message = ''): void
    {
        ++$this->count;
        if (preg_match($pattern, $actual) !== 1) {
            throw new AssertionFailed(trim($message . "\n  pattern: $pattern\n  actual:  " . self::export($actual)));
        }
    }

    /**
     * Runs $fn and checks it throws $class. Returns the exception for further checks.
     *
     * @template T of \Throwable
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function throws(string $class, callable $fn, ?string $messageContains = null): \Throwable
    {
        ++$this->count;
        try {
            $fn();
        } catch (AssertionFailed $e) {
            throw $e;
        } catch (\Throwable $e) {
            if (!$e instanceof $class) {
                throw new AssertionFailed(sprintf('Expected %s, got %s: %s', $class, get_class($e), $e->getMessage()));
            }
            if ($messageContains !== null && !str_contains($e->getMessage(), $messageContains)) {
                throw new AssertionFailed(sprintf('Expected message containing "%s", got "%s"', $messageContains, $e->getMessage()));
            }

            return $e;
        }
        throw new AssertionFailed(sprintf('Expected %s to be thrown, nothing was thrown', $class));
    }

    private static function export(mixed $value): string
    {
        return is_string($value) ? '"' . $value . '"' : var_export($value, true);
    }
}
