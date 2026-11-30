<?php

declare(strict_types=1);

use Ogmdev\SymfonyQualityPreset\PhpCsFixerPreset;

return PhpCsFixerPreset::configure(
    __DIR__,
    PhpCsFixerPreset::finder(__DIR__)->append([__DIR__.'/bin/sync-agent-rules']),
);
