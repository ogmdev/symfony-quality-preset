<?php

declare(strict_types=1);

namespace Ogmdev\SymfonyQualityPreset;

use Rector\Config\RectorConfig;
use Rector\Configuration\RectorConfigBuilder;

final class RectorPreset
{
    public const string DEFAULT_SYMFONY_CONTAINER_XML = 'var/cache/dev/App_KernelDevDebugContainer.xml';

    public static function configure(
        string $projectRoot,
        int $parallelProcesses = 3,
        ?string $symfonyContainerXml = self::DEFAULT_SYMFONY_CONTAINER_XML,
        bool $importNames = false,
    ): RectorConfigBuilder {
        if (realpath((string) getcwd()) !== realpath($projectRoot)) {
            throw new \InvalidArgumentException(\sprintf('Run Rector from the project root [%s], not from [%s]: it reads composer.json and vendor/composer/installed.json from the working directory.', $projectRoot, getcwd()));
        }

        $installed = new InstalledPackages($projectRoot);

        $config = RectorConfig::configure()
            ->withPhpSets()
            ->withComposerBased()
            ->withAttributesSets(
                symfony: true,
                doctrine: $installed->has('doctrine/orm'),
                phpunit: $installed->has('phpunit/phpunit'),
            )
            ->withPreparedSets(
                deadCode: true,
                codeQuality: true,
                typeDeclarations: true,
                doctrineCodeQuality: $installed->has('doctrine/orm'),
                symfonyCodeQuality: true,
            )
            ->withSkip([
                ...array_map(static fn (string $path): string => $projectRoot.'/'.$path, SymfonyOwnedFiles::PATHS),
                $projectRoot.'/var',
            ])
            ->withCache(cacheDirectory: $projectRoot.'/var/cache/rector')
            ->withParallel(maxNumberOfProcess: $parallelProcesses);

        if ($importNames) {
            $config->withImportNames(
                importDocBlockNames: false,
                importShortClasses: false,
                removeUnusedImports: true,
            );
        }

        if (null !== $symfonyContainerXml) {
            $config->withSymfonyContainerXml(self::existingContainerXml($projectRoot, $symfonyContainerXml));
        }

        return $config;
    }

    private static function existingContainerXml(string $projectRoot, string $symfonyContainerXml): string
    {
        $path = $projectRoot.'/'.$symfonyContainerXml;

        if (!is_file($path)) {
            throw new \InvalidArgumentException(\sprintf('The Symfony container [%s] is missing: run `bin/console cache:warmup --env=dev` first, or pass `symfonyContainerXml: null` for a project that compiles none.', $path));
        }

        return $path;
    }
}
