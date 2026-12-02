<?php

declare(strict_types=1);

use Ogmdev\SymfonyQualityPreset\Tests\TemporaryDirectories;

const EMPTY_SYMFONY_CONTAINER = '<?xml version="1.0" encoding="utf-8"?><container xmlns="http://symfony.com/schema/dic/services"><services/></container>';

pest()->afterEach(function (): void {
    foreach (TemporaryDirectories::$created as $directory) {
        removeDirectory($directory);
    }

    TemporaryDirectories::$created = [];
});

/**
 * @param array{exitCode: int, stdout: string, stderr: string} $result
 */
function output(array $result): string
{
    return $result['stdout'].$result['stderr'];
}

function packagePath(string $path = ''): string
{
    return dirname(__DIR__).('' === $path ? '' : '/'.$path);
}

function canonicalPath(string $path): string
{
    return realpath(dirname($path)).'/'.basename($path);
}

function removeDirectory(string $directory): void
{
    if (!is_dir($directory) || is_link($directory)) {
        @unlink($directory);

        return;
    }

    foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
        removeDirectory($directory.'/'.$entry);
    }

    rmdir($directory);
}

/**
 * @param list<string>          $command
 * @param array<string, string> $environment
 *
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function run(array $command, string $workingDirectory, array $environment = []): array
{
    $stdoutFile = (string) tempnam(sys_get_temp_dir(), 'stdout');
    $stderrFile = (string) tempnam(sys_get_temp_dir(), 'stderr');

    $process = proc_open(
        $command,
        [1 => ['file', $stdoutFile, 'w'], 2 => ['file', $stderrFile, 'w']],
        $pipes,
        $workingDirectory,
        [...getenv(), ...$environment],
    );

    if (!is_resource($process)) {
        throw new RuntimeException(sprintf('Could not start [%s].', implode(' ', $command)));
    }

    $exitCode = proc_close($process);
    $result = ['exitCode' => $exitCode, 'stdout' => (string) file_get_contents($stdoutFile), 'stderr' => (string) file_get_contents($stderrFile)];
    unlink($stdoutFile);
    unlink($stderrFile);

    return $result;
}

/**
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function runRector(string $project, bool $dryRun = true, ?string $workingDirectory = null): array
{
    return run(
        [\PHP_BINARY, packagePath('vendor/bin/rector'), 'process', ...($dryRun ? ['--dry-run'] : []), '--output-format=json', '--config='.$project.'/rector.php'],
        $workingDirectory ?? $project,
    );
}

/**
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function runPhpCsFixer(string $project, bool $dryRun = true): array
{
    return run(
        [\PHP_BINARY, packagePath('vendor/bin/php-cs-fixer'), 'fix', ...($dryRun ? ['--dry-run', '--diff'] : []), '--format=json', '--using-cache=no', '--config='.$project.'/.php-cs-fixer.dist.php'],
        $project,
        ['PHP_CS_FIXER_IGNORE_ENV' => '1'],
    );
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

function temporaryDirectory(string $prefix): string
{
    $directory = sys_get_temp_dir().'/'.$prefix.'-'.bin2hex(random_bytes(4));
    mkdir($directory, 0777, true);
    TemporaryDirectories::$created[] = $directory;

    return $directory;
}

function writeFile(string $path, string $contents): void
{
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }

    file_put_contents($path, $contents);
}

/**
 * @param array<mixed> $data
 */
function writeJson(string $path, array $data): void
{
    writeFile($path, json_encode($data, \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR));
}

/**
 * @param list<string> $names
 */
function installPackages(string $project, array $names): void
{
    writeJson($project.'/vendor/composer/installed.json', [
        'packages' => array_map(
            static fn (string $name): array => ['name' => $name, 'version' => '1.0.0', 'version_normalized' => '1.0.0.0'],
            $names,
        ),
        'dev' => true,
        'dev-package-names' => [],
    ]);
}
