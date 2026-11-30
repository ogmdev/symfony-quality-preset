<?php

declare(strict_types=1);

namespace Ogmdev\SymfonyQualityPreset;

final readonly class InstalledPackages
{
    /** @var list<string> */
    private array $names;

    public function __construct(string $projectRoot)
    {
        $this->names = $this->readNames($projectRoot.'/vendor/composer/installed.json');
    }

    public function has(string $name): bool
    {
        return \in_array($name, $this->names, true);
    }

    /**
     * @return list<string>
     */
    private function readNames(string $installedJson): array
    {
        if (!is_file($installedJson)) {
            return [];
        }

        $installed = json_decode((string) file_get_contents($installedJson), true);
        $packages = \is_array($installed) ? $installed['packages'] ?? [] : [];

        if (!\is_array($packages)) {
            return [];
        }

        $names = [];

        foreach ($packages as $package) {
            if (\is_array($package) && \is_string($package['name'] ?? null)) {
                $names[] = $package['name'];
            }
        }

        return $names;
    }
}
