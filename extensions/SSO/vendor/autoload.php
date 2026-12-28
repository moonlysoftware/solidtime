<?php

declare(strict_types=1);

// Written by hand, not by Composer: extensions/extensions_autoload.php loads this path for every
// extension. This one has no dependencies of its own, so registering its namespace is enough.
spl_autoload_register(static function (string $class): void {
    $prefix = 'Extensions\\SSO\\App\\';
    if (! str_starts_with($class, $prefix)) {
        return;
    }

    $file = dirname(__DIR__).'/app/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) {
        require_once $file;
    }
});
