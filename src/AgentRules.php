<?php

declare(strict_types=1);

namespace Ogmdev\SymfonyQualityPreset;

final readonly class AgentRules
{
    public const string BEGIN_MARKER = '<!-- BEGIN OGMDEV_QUALITY_PRESET -->';
    public const string END_MARKER = '<!-- END OGMDEV_QUALITY_PRESET -->';
    public const string CHECK_COMMAND_PLACEHOLDER = '%check-command%';
    public const string FIX_COMMAND_PLACEHOLDER = '%fix-command%';

    public function __construct(
        private string $rules,
        private QualityCommands $commands = new QualityCommands(),
    ) {
    }

    public static function fromPackage(QualityCommands $commands = new QualityCommands()): self
    {
        return new self((string) file_get_contents(__DIR__.'/../ai/quality.md'), $commands);
    }

    public function block(string $lineEnding = "\n"): string
    {
        $rules = strtr(str_replace("\r\n", "\n", $this->rules), [
            self::CHECK_COMMAND_PLACEHOLDER => $this->commands->check,
            self::FIX_COMMAND_PLACEHOLDER => $this->commands->fix,
        ]);

        return str_replace("\n", $lineEnding, self::BEGIN_MARKER."\n".rtrim($rules, "\n")."\n".self::END_MARKER);
    }

    public function isSyncedIn(string $agentsMd): bool
    {
        return $this->syncedInto($agentsMd) === $agentsMd && null !== $this->blockBounds($agentsMd);
    }

    public function syncedInto(string $agentsMd): string
    {
        $bounds = $this->blockBounds($agentsMd);
        $lineEnding = $this->lineEndingOf($agentsMd);
        $block = $this->block($lineEnding);

        if (null === $bounds) {
            return '' === $agentsMd ? $block.$lineEnding : rtrim($agentsMd, $lineEnding).$lineEnding.$lineEnding.$block.$lineEnding;
        }

        [$start, $length] = $bounds;

        return substr_replace($agentsMd, $block, $start, $length);
    }

    private function lineEndingOf(string $agentsMd): string
    {
        $referenceLineBreak = strpos($agentsMd, "\n", (int) strpos($agentsMd, self::BEGIN_MARKER));

        return false !== $referenceLineBreak && $referenceLineBreak > 0 && "\r" === $agentsMd[$referenceLineBreak - 1] ? "\r\n" : "\n";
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
