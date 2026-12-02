<?php

declare(strict_types=1);

const INVOICE = <<<'PHP'
    <?php

    declare(strict_types=1);

    namespace App;

    final class Invoice
    {
        public function due(?\DateTimeImmutable $date): string
        {
            return $date->format('Y-m-d');
        }

        public function label(mixed $value): string
        {
            return (string) $value;
        }

        public function reference($order): string
        {
            return $order->reference();
        }
    }
    PHP;

const LEVEL_8_ERROR = 'format() on DateTimeImmutable|null';
const LEVEL_9_ERROR = 'Cannot cast mixed to string';
const LEVEL_10_ERROR = 'reference() on mixed';

function installPhpStanConfigs(string $project): void
{
    foreach (['phpstan.neon', 'phpstan-tests.neon'] as $config) {
        writeFile($project.'/vendor/ogmdev/symfony-quality-preset/config/'.$config, (string) file_get_contents(packagePath('config/'.$config)));
    }
}

/**
 * @param list<string> $ignoreErrors
 */
function writeProjectPhpStanConfig(string $project, array $ignoreErrors = [], ?int $level = null): void
{
    $parameters = [];

    if (null !== $level) {
        $parameters[] = '    level: '.$level;
    }

    if ([] !== $ignoreErrors) {
        $parameters[] = "    ignoreErrors:\n".implode("\n", array_map(static fn (string $pattern): string => sprintf("        - '#%s#'", $pattern), $ignoreErrors));
    }

    writeFile($project.'/phpstan.dist.neon', implode("\n", [
        'includes:',
        '    - vendor/ogmdev/symfony-quality-preset/config/phpstan.neon',
        '',
        'parameters:',
        '    paths: [src]',
        ...$parameters,
        '',
    ]));
}

function writeProjectTestsPhpStanConfig(string $project): void
{
    writeFile($project.'/phpstan.tests.dist.neon', implode("\n", [
        'includes:',
        '    - phpstan.dist.neon',
        '    - vendor/ogmdev/symfony-quality-preset/config/phpstan-tests.neon',
        '',
        'parameters:',
        '    paths!: [tests]',
        '',
    ]));
}

/**
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function phpstanAnalyse(string $project, string $config): array
{
    return run(
        [\PHP_BINARY, packagePath('vendor/bin/phpstan'), 'analyse', '--configuration='.$project.'/'.$config, '--no-progress', '--error-format=raw', '--memory-limit=512M'],
        $project,
    );
}

/**
 * @return array<string, mixed>
 */
function phpstanParameters(string $project, string $config, string $workingDirectory): array
{
    $result = run(
        [\PHP_BINARY, packagePath('vendor/bin/phpstan'), 'dump-parameters', '--configuration='.$project.'/'.$config, '--json'],
        $workingDirectory,
    );

    return json_decode(substr($result['stdout'], (int) strpos($result['stdout'], '{')), true, 512, \JSON_THROW_ON_ERROR);
}

beforeEach(function (): void {
    $this->project = temporaryDirectory('phpstan');
    installPhpStanConfigs($this->project);
    writeFile($this->project.'/src/Invoice.php', INVOICE);
    writeFile($this->project.'/tests/InvoiceTest.php', str_replace('namespace App;', 'namespace App\Tests;', INVOICE));
});

it('analyses the code at level 9', function (): void {
    writeProjectPhpStanConfig($this->project);

    $result = phpstanAnalyse($this->project, 'phpstan.dist.neon');

    expect($result['exitCode'])->toBe(1)
        ->and($result['stdout'])->toContain(LEVEL_8_ERROR)
        ->toContain(LEVEL_9_ERROR)
        ->not->toContain(LEVEL_10_ERROR)
        ->not->toContain('tests/InvoiceTest.php');
});

it('reports an ignored error that no longer matches', function (): void {
    writeProjectPhpStanConfig($this->project, ['Cannot cast mixed to string', 'Error fixed long ago']);

    $result = phpstanAnalyse($this->project, 'phpstan.dist.neon');

    expect($result['exitCode'])->toBe(1)
        ->and(output($result))->toContain('Ignored error pattern #Error fixed long ago# was not matched in reported errors.')
        ->not->toContain(LEVEL_9_ERROR);
});

it('keeps its cache and reads the container in the project var/cache, whatever directory it runs from', function (): void {
    writeProjectPhpStanConfig($this->project);
    mkdir($this->project.'/src/Http', 0777, true);
    mkdir($this->project.'/var/cache/dev', 0777, true);

    $parameters = phpstanParameters($this->project, 'phpstan.dist.neon', $this->project.'/src/Http');

    expect(canonicalPath($parameters['tmpDir']))->toBe(canonicalPath($this->project.'/var/cache/phpstan'))
        ->and(canonicalPath($parameters['symfony']['containerXmlPath']))->toBe(canonicalPath($this->project.'/var/cache/dev/App_KernelDevDebugContainer.xml'));
});

it('leaves the ignored errors of the code out of the tests analysis', function (): void {
    writeProjectPhpStanConfig($this->project, [preg_quote(LEVEL_8_ERROR, '#'), LEVEL_9_ERROR]);
    writeProjectTestsPhpStanConfig($this->project);

    $code = phpstanAnalyse($this->project, 'phpstan.dist.neon');
    $tests = phpstanAnalyse($this->project, 'phpstan.tests.dist.neon');

    expect(output($code))->not->toContain(LEVEL_8_ERROR)
        ->not->toContain(LEVEL_9_ERROR)
        ->not->toContain('was not matched')
        ->and(output($tests))->not->toContain('was not matched')
        ->and($tests['stdout'])->toContain('tests/InvoiceTest.php')
        ->toContain(LEVEL_8_ERROR);
});

it('analyses the tests at level 8, even under a project that raised its own level', function (): void {
    writeProjectPhpStanConfig($this->project, level: 10);
    writeProjectTestsPhpStanConfig($this->project);

    $code = phpstanAnalyse($this->project, 'phpstan.dist.neon');
    $tests = phpstanAnalyse($this->project, 'phpstan.tests.dist.neon');

    expect($code['stdout'])->toContain(LEVEL_10_ERROR)
        ->and($tests['exitCode'])->toBe(1)
        ->and($tests['stdout'])->toContain('tests/InvoiceTest.php')
        ->toContain(LEVEL_8_ERROR)
        ->not->toContain(LEVEL_9_ERROR)
        ->not->toContain('src/Invoice.php')
        ->and($this->project.'/var/cache/phpstan-tests')->toBeDirectory();
});
