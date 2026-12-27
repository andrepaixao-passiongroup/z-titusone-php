<?php

declare(strict_types=1);

// Usa o autoload do Composer, se existir; senão, um autoloader PSR-4 mínimo (sem dependências).
$composer = __DIR__ . '/../vendor/autoload.php';
if (is_file($composer)) {
    require $composer;
} else {
    spl_autoload_register(static function (string $class): void {
        foreach (['TitusOne\\Z\\Tests\\' => __DIR__ . '/', 'TitusOne\\Z\\' => __DIR__ . '/../src/'] as $prefix => $dir) {
            if (str_starts_with($class, $prefix)) {
                $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if (is_file($file)) {
                    require $file;
                }
                return;
            }
        }
    });
}
