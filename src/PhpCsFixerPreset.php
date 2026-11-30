<?php

declare(strict_types=1);

namespace Ogmdev\SymfonyQualityPreset;

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

final class PhpCsFixerPreset
{
    public const string CASTOR_TASKS_DIRECTORY = '.castor';

    public static function configure(string $projectRoot, ?Finder $finder = null): Config
    {
        return new Config()
            ->setRiskyAllowed(true)
            ->setRules([
                '@Symfony' => true,
                '@Symfony:risky' => true,
                'declare_strict_types' => true,
                ...self::rulesForPestClosures(new InstalledPackages($projectRoot)),
            ])
            ->setFinder($finder ?? self::finder($projectRoot));
    }

    public static function finder(string $projectRoot): Finder
    {
        return new Finder()
            ->in(self::sourceRoots($projectRoot))
            ->ignoreDotFiles(true)
            ->exclude(['var', 'vendor', 'public/assets', 'assets/vendor'])
            ->notPath(['config/bundles.php', 'config/reference.php']);
    }

    /**
     * @return list<string>
     */
    private static function sourceRoots(string $projectRoot): array
    {
        $castorTasks = $projectRoot.'/'.self::CASTOR_TASKS_DIRECTORY;

        return is_dir($castorTasks) ? [$projectRoot, $castorTasks] : [$projectRoot];
    }

    /**
     * Pest binds $this to its test closures, which a static closure cannot take.
     *
     * @return array<string, bool>
     */
    private static function rulesForPestClosures(InstalledPackages $installed): array
    {
        return $installed->has('pestphp/pest') ? ['static_lambda' => false] : [];
    }
}
