<?php

declare(strict_types=1);

/**
 * @param array{exitCode: int, stdout: string, stderr: string} $result
 *
 * @return array<string, string>
 */
function phpCsFixerDiffs(array $result): array
{
    $report = json_decode($result['stdout'], true, 512, \JSON_THROW_ON_ERROR);
    $diffs = [];

    foreach ($report['files'] ?? [] as $file) {
        $diffs[$file['name']] = $file['diff'] ?? '';
    }

    return $diffs;
}

beforeEach(function (): void {
    $this->project = temporaryDirectory('php-cs-fixer');
    installPackages($this->project, []);
    writePhpCsFixerConfig($this->project);

    $untidy = <<<'PHP'
        <?php
        namespace App;

        final class Catalog
        {
            public function statuses(): array
            {
                return array_map(function (string $status): string { return strtoupper($status); }, ['draft']);
            }
        }
        PHP;

    foreach (['src/Catalog.php', '.castor/deploy.php', '.idea/Catalog.php', 'var/cache/Catalog.php', 'vendor/acme/Catalog.php', 'public/assets/Catalog.php', 'assets/vendor/Catalog.php', 'config/reference.php', 'config/bundles.php', 'config/services.php', 'public/index.php', 'tests/Application/public/index.php'] as $path) {
        writeFile($this->project.'/'.$path, $untidy);
    }
});

it('applies the Symfony rule sets and declares strict types', function (): void {
    $result = runPhpCsFixer($this->project);

    $diff = phpCsFixerDiffs($result)['src/Catalog.php'] ?? '';

    expect($result['exitCode'])->toBe(8, output($result))
        ->and($diff)->toContain('+declare(strict_types=1);')
        ->toContain('+        return array_map(static function');
});

it('keeps the closures Pest binds $this to', function (): void {
    installPackages($this->project, ['pestphp/pest']);

    $diff = phpCsFixerDiffs(runPhpCsFixer($this->project))['src/Catalog.php'] ?? '';

    expect($diff)->toContain('+declare(strict_types=1);')
        ->not->toContain('static function');
});

it('covers the Castor tasks, and leaves var/, vendor/, the built assets, the other dot directories and the files Symfony owns at the project root alone', function (): void {
    $files = array_keys(phpCsFixerDiffs(runPhpCsFixer($this->project)));

    sort($files);

    expect($files)->toBe(['.castor/deploy.php', 'config/services.php', 'src/Catalog.php', 'tests/Application/public/index.php']);
});

it('lets the project exclude more paths', function (): void {
    writePhpCsFixerConfig($this->project, "PhpCsFixerPreset::configure(__DIR__, PhpCsFixerPreset::finder(__DIR__)->notPath('config/services.php'))");

    $files = array_keys(phpCsFixerDiffs(runPhpCsFixer($this->project)));

    sort($files);

    expect($files)->toBe(['.castor/deploy.php', 'src/Catalog.php', 'tests/Application/public/index.php']);
});
