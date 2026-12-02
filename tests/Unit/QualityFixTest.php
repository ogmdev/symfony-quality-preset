<?php

declare(strict_types=1);

function qualityFix(string $project): void
{
    foreach ([runRector(...), runPhpCsFixer(...)] as $tool) {
        $result = $tool($project, dryRun: false);

        if (0 !== $result['exitCode']) {
            throw new RuntimeException(output($result));
        }
    }
}

/**
 * @return list<string>
 */
function filesLeftForTheCheck(string $project): array
{
    removeDirectory($project.'/var/cache/rector');

    $fixer = json_decode(runPhpCsFixer($project)['stdout'], true, 512, \JSON_THROW_ON_ERROR);
    $rector = json_decode(runRector($project)['stdout'], true, 512, \JSON_THROW_ON_ERROR);

    return array_values([
        ...array_map(static fn (array $file): string => 'php-cs-fixer: '.$file['name'], $fixer['files'] ?? []),
        ...array_map(static fn (array $file): string => 'rector: '.$file['file'], $rector['file_diffs'] ?? []),
    ]);
}

beforeEach(function (): void {
    $this->project = temporaryDirectory('quality-fix');
    writeJson($this->project.'/composer.json', ['require' => ['php' => '^8.4']]);
    installPackages($this->project, []);
    writeFile($this->project.'/var/cache/dev/App_KernelDevDebugContainer.xml', EMPTY_SYMFONY_CONTAINER);
    writeFile($this->project.'/rector.php', sprintf(<<<'PHP'
        <?php

        declare(strict_types=1);

        require_once %s;

        use Ogmdev\SymfonyQualityPreset\RectorPreset;

        return RectorPreset::configure(__DIR__, parallelProcesses: 1)
            ->withPaths(array_values(array_filter(
                [__DIR__.'/src', __DIR__.'/config', __DIR__.'/public', __DIR__.'/tests', __DIR__.'/importmap.php'],
                file_exists(...),
            )));
        PHP, var_export(packagePath('vendor/autoload.php'), true)));
    writePhpCsFixerConfig($this->project);
});

it('leaves nothing for the check once quality:fix has run', function (): void {
    writeFile($this->project.'/src/Entity/Delivery.php', <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Entity;

        use Doctrine\ORM\Mapping as ORM;

        #[ORM\Entity]
        class Delivery
        {
            #[ORM\Column]
            private int $tonnes;

            #[ORM\Column]
            private int $pricePerTonneCents;

            public function __construct(int $tonnes, int $pricePerTonneCents)
            {
                $this->tonnes = $tonnes;
                $this->pricePerTonneCents = $pricePerTonneCents;
            }

            public function totalCents(): int
            {
                return $this->tonnes * $this->pricePerTonneCents;
            }
        }
        PHP);

    qualityFix($this->project);

    expect(filesLeftForTheCheck($this->project))->toBe([]);
});

it('imports the class names Rector introduces', function (): void {
    writeFile($this->project.'/src/Entity/Reading.php', <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Entity;

        final class Reading
        {
        }
        PHP);
    writeFile($this->project.'/src/Repository/ReadingRepository.php', <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Repository;

        use App\Entity\Reading;

        final class ReadingRepository
        {
            public function latest(): ?Reading
            {
                return null;
            }
        }
        PHP);
    writeFile($this->project.'/src/Controller/LiveController.php', <<<'PHP'
        <?php

        declare(strict_types=1);

        namespace App\Controller;

        use App\Repository\ReadingRepository;

        final class LiveController
        {
            public function __construct(private readonly ReadingRepository $readings)
            {
            }

            public function status(): string
            {
                $reading = $this->readings->latest();

                if (null === $reading) {
                    return 'unknown';
                }

                return 'live';
            }
        }
        PHP);

    qualityFix($this->project);

    expect((string) file_get_contents($this->project.'/src/Controller/LiveController.php'))
        ->toContain('instanceof Reading')
        ->not->toContain('\App\Entity\Reading');
});

it('leaves the files Symfony tooling writes as Symfony wrote them', function (string $path, string $contents): void {
    writeFile($this->project.'/'.$path, $contents);

    qualityFix($this->project);

    expect((string) file_get_contents($this->project.'/'.$path))->toBe($contents);
})->with([
    'config/preload.php' => ['config/preload.php', <<<'PHP'
        <?php

        if (file_exists(dirname(__DIR__).'/var/cache/prod/App_KernelProdContainer.preload.php')) {
            require dirname(__DIR__).'/var/cache/prod/App_KernelProdContainer.preload.php';
        }

        PHP],
    'public/index.php' => ['public/index.php', <<<'PHP'
        <?php

        use App\Kernel;

        require_once dirname(__DIR__).'/vendor/autoload_runtime.php';

        return function (array $context) {
            return new Kernel($context['APP_ENV'], (bool) $context['APP_DEBUG']);
        };

        PHP],
    'tests/bootstrap.php' => ['tests/bootstrap.php', <<<'PHP'
        <?php

        use Symfony\Component\Dotenv\Dotenv;

        require dirname(__DIR__).'/vendor/autoload.php';

        if (method_exists(Dotenv::class, 'bootEnv')) {
            (new Dotenv())->bootEnv(dirname(__DIR__).'/.env');
        }

        PHP],
    'importmap.php' => ['importmap.php', <<<'PHP'
        <?php

        /**
         * Returns the importmap for this application.
         */
        return [
            'app' => [
                'path' => './assets/app.js',
                'entrypoint' => true,
            ],
        ];

        PHP],
]);
