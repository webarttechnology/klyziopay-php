<?php

declare(strict_types=1);

/*
 * Autoloader for using the SDK without Composer:
 *
 *     require '/path/to/klyziopay-php/autoload.php';
 *
 * With Composer, use vendor/autoload.php instead.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'KlyzioPay\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = substr($class, strlen($prefix));
    if (str_starts_with($relative, 'Tests\')) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\', '/', $relative) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
