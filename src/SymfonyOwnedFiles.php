<?php

declare(strict_types=1);

namespace Ogmdev\SymfonyQualityPreset;

final class SymfonyOwnedFiles
{
    public const array PATHS = [
        'config/bundles.php',
        'config/preload.php',
        'config/reference.php',
        'importmap.php',
        'public/index.php',
        'tests/bootstrap.php',
    ];
}
