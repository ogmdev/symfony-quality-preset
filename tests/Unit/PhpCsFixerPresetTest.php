<?php

declare(strict_types=1);

/**
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function phpCsFixerDryRun(string $project): array
{
    return run(
        [\PHP_BINARY, packagePath('vendor/bin/php-cs-fixer'), 'fix', '--dry-run', '--diff', '--format=json', '--using-cache=no', '--config='.$project.'/.php-cs-fixer.dist.php'],
        $project,
        ['PHP_CS_FIXER_IGNORE_ENV' => '1'],
    );
}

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

function writePhpCsFixerConfig(string $project, string $configure = 'PhpCsFixerPreset::configure(__DIR__)'): void
{
    writeFile($project.'/.php-cs-fixer.dist.php', sprintf(<<<'PHP'
        <?php

        declare(strict_types=1);

        require_once %s;

        use Ogmdev\SymfonyQualityPreset\PhpCsFixerPreset;

        return %s;
        PHP, var_export(packagePath('vendor/autoload.php'), true), $configure));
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

    foreach (['src/Catalog.php', '.castor/deploy.php', '.idea/Catalog.php', 'var/cache/Catalog.php', 'vendor/acme/Catalog.php', 'public/assets/Catalog.php', 'assets/vendor/Catalog.php', 'config/reference.php', 'config/bundles.php', 'config/services.php'] as $path) {
        writeFile($this->project.'/'.$path, $untidy);
    }
});

it('applies the Symfony rule sets and declares strict types', function (): void {
    $result = phpCsFixerDryRun($this->project);

    $diff = phpCsFixerDiffs($result)['src/Catalog.php'] ?? '';

    expect($result['exitCode'])->toBe(8, output($result))
        ->and($diff)->toContain('+declare(strict_types=1);')
        ->toContain('+        return array_map(static function');
});

it('keeps the closures Pest binds $this to', function (): void {
    installPackages($this->project, ['pestphp/pest']);

    $diff = phpCsFixerDiffs(phpCsFixerDryRun($this->project))['src/Catalog.php'] ?? '';

    expect($diff)->toContain('+declare(strict_types=1);')
        ->not->toContain('static function');
});

it('covers the Castor tasks, and leaves var/, vendor/, the built assets, the other dot directories and the Symfony generated files alone', function (): void {
    $files = array_keys(phpCsFixerDiffs(phpCsFixerDryRun($this->project)));

    sort($files);

    expect($files)->toBe(['.castor/deploy.php', 'config/services.php', 'src/Catalog.php']);
});

it('lets the project exclude more paths', function (): void {
    writePhpCsFixerConfig($this->project, "PhpCsFixerPreset::configure(__DIR__, PhpCsFixerPreset::finder(__DIR__)->notPath('config/services.php'))");

    $files = array_keys(phpCsFixerDiffs(phpCsFixerDryRun($this->project)));

    sort($files);

    expect($files)->toBe(['.castor/deploy.php', 'src/Catalog.php']);
});
