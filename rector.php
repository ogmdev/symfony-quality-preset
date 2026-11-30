<?php

declare(strict_types=1);

use Ogmdev\SymfonyQualityPreset\RectorPreset;

return RectorPreset::configure(__DIR__, symfonyContainerXml: null, importNames: true)
    ->withPaths([
        __DIR__.'/bin',
        __DIR__.'/src',
        __DIR__.'/tests',
        __DIR__.'/.php-cs-fixer.dist.php',
        __DIR__.'/rector.php',
    ]);
