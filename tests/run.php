<?php

declare(strict_types=1);

/*
 * Dependency-free test runner:  php tests/run.php [filter]
 *
 * Every tests/*Test.php file returns an array of test name => function (Assert $t): void.
 * Exit code 0 when every test passes, 1 otherwise.
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('zend.assertions', '1');

// Turn warnings, notices and deprecations into failures.
set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

require __DIR__ . '/../autoload.php';
spl_autoload_register(static function (string $class): void {
    $prefix = 'KlyzioPay\\Tests\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});
$filter = $argv[1] ?? null;
$files = glob(__DIR__ . '/*Test.php') ?: [];
sort($files);

$passed = 0;
$failed = 0;
$assertions = 0;
foreach ($files as $file) {
    /** @var array<string, callable(\KlyzioPay\Tests\Support\Assert): void> $tests */
    $tests = require $file;
    $suite = basename($file, '.php');
    foreach ($tests as $name => $test) {
        $label = $suite . ' > ' . $name;
        if ($filter !== null && !str_contains($label, $filter)) {
            continue;
        }
        $t = new \KlyzioPay\Tests\Support\Assert();
        try {
            $test($t);
            if ($t->count === 0) {
                throw new \KlyzioPay\Tests\Support\AssertionFailed('Test made no assertions');
            }
            ++$passed;
            echo "  ok    $label\n";
        } catch (\Throwable $e) {
            ++$failed;
            echo "  FAIL  $label\n";
            $where = $e instanceof \KlyzioPay\Tests\Support\AssertionFailed ? '' : sprintf(' (%s at %s:%d)', get_class($e), $e->getFile(), $e->getLine());
            foreach (explode("\n", $e->getMessage() . $where) as $line) {
                echo "        $line\n";
            }
        }
        $assertions += $t->count;
    }
}

echo sprintf("\n%d passed, %d failed, %d assertions (PHP %s)\n", $passed, $failed, $assertions, PHP_VERSION);
exit($failed === 0 && $passed > 0 ? 0 : 1);
