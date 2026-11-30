<?php

declare(strict_types=1);

use Rector\CodingStyle\Rector\FuncCall\StrictInArrayRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodRector;

const EMPTY_SYMFONY_CONTAINER = '<?xml version="1.0" encoding="utf-8"?><container xmlns="http://symfony.com/schema/dic/services"><services/></container>';

/**
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function rectorDryRun(string $project, ?string $workingDirectory = null): array
{
    return run(
        [\PHP_BINARY, packagePath('vendor/bin/rector'), 'process', '--dry-run', '--output-format=json', '--config='.$project.'/rector.php'],
        $workingDirectory ?? $project,
    );
}

/**
 * @param array{exitCode: int, stdout: string, stderr: string} $result
 *
 * @return array<string, array{diff: string, applied_rectors: list<string>}>
 */
function rectorChanges(array $result): array
{
    $report = json_decode($result['stdout'], true, 512, \JSON_THROW_ON_ERROR);
    $changes = [];

    foreach ($report['file_diffs'] ?? [] as $fileDiff) {
        $changes[$fileDiff['file']] = $fileDiff;
    }

    return $changes;
}

/**
 * @param list<string> $projectSkips
 */
function writeRectorConfig(string $project, array $projectSkips = [], string $presetArguments = ''): void
{
    writeFile($project.'/rector.php', sprintf(<<<'PHP'
        <?php

        declare(strict_types=1);

        require_once %s;

        use Ogmdev\SymfonyQualityPreset\RectorPreset;

        return RectorPreset::configure(__DIR__, parallelProcesses: 1%s)
            ->withSkip(%s)
            ->withPaths([__DIR__.'/src', __DIR__.'/config', __DIR__.'/var']);
        PHP, var_export(packagePath('vendor/autoload.php'), true), $presetArguments, var_export($projectSkips, true)));
}

beforeEach(function (): void {
    $this->project = temporaryDirectory('rector');
    writeJson($this->project.'/composer.json', ['require' => ['php' => '^8.4']]);
    installPackages($this->project, []);
    writeFile($this->project.'/var/cache/dev/App_KernelDevDebugContainer.xml', EMPTY_SYMFONY_CONTAINER);
    writeRectorConfig($this->project);

    $catalog = <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App;

        final class Catalog
        {
            public function isKnown(string $status): bool
            {
                return in_array($status, ['draft', 'sent']);
            }

            public function clock(): \Psr\Clock\ClockInterface
            {
                return new \Acme\Clock\SystemClock();
            }

            private function unused(): void
            {
            }
        }
        PHP;

    writeFile($this->project.'/src/Catalog.php', $catalog);
    writeFile($this->project.'/config/reference.php', $catalog);
    writeFile($this->project.'/config/bundles.php', $catalog);
    writeFile($this->project.'/var/cache/dev/Catalog.php', $catalog);
    writeFile($this->project.'/src/Entity/Product.php', <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Entity;

        use Doctrine\ORM\Mapping as ORM;

        #[ORM\Entity]
        class Product
        {
            #[ORM\Column(type: 'string')]
            private string $name = '';

            public function name(): string
            {
                return $this->name;
            }
        }
        PHP);
});

it('applies the prepared sets and leaves the names as written', function (): void {
    $result = rectorDryRun($this->project);

    $changes = rectorChanges($result);

    expect($result['exitCode'])->toBe(2, output($result))
        ->and($changes)->toHaveKey('src/Catalog.php')
        ->and($changes['src/Catalog.php']['applied_rectors'])->toContain(RemoveUnusedPrivateMethodRector::class)
        ->and($changes['src/Catalog.php']['diff'])->not->toContain('+use ');
});

it('imports the names when the project asks for it', function (): void {
    writeRectorConfig($this->project, presetArguments: ', importNames: true');

    $diff = rectorChanges(rectorDryRun($this->project))['src/Catalog.php']['diff'];

    expect($diff)->toContain('+use Psr\Clock\ClockInterface;')
        ->toContain('+use Acme\Clock\SystemClock;');
});

it('leaves the coding style set to the project', function (): void {
    $catalog = rectorChanges(rectorDryRun($this->project))['src/Catalog.php'];

    expect($catalog['applied_rectors'])->not->toContain(StrictInArrayRector::class)
        ->and($catalog['diff'])->not->toContain("in_array(\$status, ['draft', 'sent'], true)");
});

it('applies the Doctrine code quality set only with doctrine/orm installed', function (?string $package, bool $applied): void {
    installPackages($this->project, null === $package ? [] : [$package]);

    $diff = rectorChanges(rectorDryRun($this->project))['src/Entity/Product.php']['diff'] ?? '';

    expect(str_contains($diff, 'Types::STRING'))->toBe($applied, $diff);
})->with([
    'without Doctrine' => [null, false],
    'with doctrine/orm' => ['doctrine/orm', true],
]);

it('leaves the Symfony generated files and var/ alone, next to the project skips', function (): void {
    writeRectorConfig($this->project, [StrictInArrayRector::class]);

    $changes = rectorChanges(rectorDryRun($this->project));

    expect($changes)->toHaveKey('src/Catalog.php')
        ->not->toHaveKey('config/reference.php')
        ->not->toHaveKey('config/bundles.php')
        ->not->toHaveKey('var/cache/dev/Catalog.php');
});

it('caches in the project var/cache', function (): void {
    rectorDryRun($this->project);

    expect($this->project.'/var/cache/rector')->toBeDirectory();
});

it('refuses to run from outside the project root', function (): void {
    $result = rectorDryRun($this->project, dirname($this->project));

    expect($result['exitCode'])->not->toBe(0)
        ->and(output($result))->toContain('Run Rector from the project root');
});

it('refuses to run without the compiled container, and names the command that compiles it', function (): void {
    unlink($this->project.'/var/cache/dev/App_KernelDevDebugContainer.xml');

    $result = rectorDryRun($this->project);

    expect($result['exitCode'])->not->toBe(0)
        ->and(output($result))->toContain('bin/console cache:warmup --env=dev');
});

it('runs without a container when the project compiles none', function (): void {
    unlink($this->project.'/var/cache/dev/App_KernelDevDebugContainer.xml');
    writeRectorConfig($this->project, presetArguments: ', symfonyContainerXml: null');

    $result = rectorDryRun($this->project);

    expect($result['exitCode'])->toBe(2, output($result))
        ->and(rectorChanges($result))->toHaveKey('src/Catalog.php');
});
