<?php

declare(strict_types=1);

namespace Ogmdev\SymfonyQualityPreset;

final readonly class AgentRules
{
    public const string BEGIN_MARKER = '<!-- BEGIN OGMDEV_QUALITY_PRESET -->';
    public const string END_MARKER = '<!-- END OGMDEV_QUALITY_PRESET -->';

    public function __construct(private string $rules)
    {
    }

    public static function fromPackage(): self
    {
        return new self((string) file_get_contents(__DIR__.'/../ai/quality.md'));
    }

    public function block(): string
    {
        return self::BEGIN_MARKER."\n".rtrim($this->rules, "\n")."\n".self::END_MARKER;
    }

    public function isSyncedIn(string $agentsMd): bool
    {
        return $this->syncedInto($agentsMd) === $agentsMd && null !== $this->blockBounds($agentsMd);
    }

    public function syncedInto(string $agentsMd): string
    {
        $bounds = $this->blockBounds($agentsMd);

        if (null === $bounds) {
            return '' === $agentsMd ? $this->block()."\n" : rtrim($agentsMd, "\n")."\n\n".$this->block()."\n";
        }

        [$start, $length] = $bounds;

        return substr_replace($agentsMd, $this->block(), $start, $length);
    }

    /**
     * @return array{int, int}|null
     */
    private function blockBounds(string $agentsMd): ?array
    {
        $beginCount = substr_count($agentsMd, self::BEGIN_MARKER);
        $endCount = substr_count($agentsMd, self::END_MARKER);

        if (0 === $beginCount && 0 === $endCount) {
            return null;
        }

        $start = strpos($agentsMd, self::BEGIN_MARKER);
        $end = strpos($agentsMd, self::END_MARKER);

        if (1 !== $beginCount || 1 !== $endCount || false === $start || false === $end || $end < $start) {
            throw new \RuntimeException(\sprintf('AGENTS.md must hold one %s line followed by one %s line, or neither.', self::BEGIN_MARKER, self::END_MARKER));
        }

        return [$start, $end + \strlen(self::END_MARKER) - $start];
    }
}
