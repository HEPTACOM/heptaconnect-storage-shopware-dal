<?php

declare(strict_types=1);

$ignoreErrors = [];

if (\PHP_VERSION_ID < 80000) {
    // get_class returns false only when it is called without an argument, which PHP 8.0 no longer allows
    $ignoreErrors[] = [
        'message' => '#^Parameter \\#1 \\$storageKeyClass of class Heptacom\\\\HeptaConnect\\\\Storage\\\\Base\\\\Exception\\\\UnsupportedStorageKeyException constructor expects string, (class-)?string\\|false given\\.$#',
        'path' => __DIR__ . '/../src/',
    ];
}

return [
    'parameters' => [
        'ignoreErrors' => $ignoreErrors,
    ],
];
