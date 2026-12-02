<?php

declare(strict_types=1);

namespace Ogmdev\SymfonyQualityPreset;

final readonly class QualityCommands
{
    public const string COMPOSER_EXTRA_KEY = 'symfony-quality-preset';
    public const string CHECK_COMMAND_KEY = 'check-command';
    public const string FIX_COMMAND_KEY = 'fix-command';
    public const string DEFAULT_CHECK_COMMAND = './castor quality:check';
    public const string DEFAULT_FIX_COMMAND = './castor quality:fix';

    public function __construct(
        public string $check = self::DEFAULT_CHECK_COMMAND,
        public string $fix = self::DEFAULT_FIX_COMMAND,
    ) {
        $this->assertWritableInBlock(self::CHECK_COMMAND_KEY, $check);
        $this->assertWritableInBlock(self::FIX_COMMAND_KEY, $fix);
    }

    public static function fromComposerJson(string $composerJsonPath): self
    {
        if (!is_file($composerJsonPath)) {
            return new self();
        }

        try {
            $composer = json_decode((string) file_get_contents($composerJsonPath), true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new \RuntimeException(\sprintf('%s is not valid JSON: %s.', $composerJsonPath, $exception->getMessage()), previous: $exception);
        }

        $extra = \is_array($composer) && \is_array($composer['extra'] ?? null) ? $composer['extra'] : [];

        if (!\array_key_exists(self::COMPOSER_EXTRA_KEY, $extra)) {
            return new self();
        }

        $settings = $extra[self::COMPOSER_EXTRA_KEY];

        if (!\is_array($settings) || array_is_list($settings) && [] !== $settings) {
            throw new \RuntimeException(\sprintf('extra.%s in composer.json must be an object.', self::COMPOSER_EXTRA_KEY));
        }

        $unknownKeys = array_diff(array_keys($settings), [self::CHECK_COMMAND_KEY, self::FIX_COMMAND_KEY]);

        if ([] !== $unknownKeys) {
            throw new \RuntimeException(\sprintf('extra.%s in composer.json takes only "%s" and "%s", not "%s".', self::COMPOSER_EXTRA_KEY, self::CHECK_COMMAND_KEY, self::FIX_COMMAND_KEY, implode('", "', $unknownKeys)));
        }

        try {
            return new self(
                self::stringSetting($settings, self::CHECK_COMMAND_KEY, self::DEFAULT_CHECK_COMMAND),
                self::stringSetting($settings, self::FIX_COMMAND_KEY, self::DEFAULT_FIX_COMMAND),
            );
        } catch (\InvalidArgumentException $exception) {
            throw new \RuntimeException(\sprintf('extra.%s.%s', self::COMPOSER_EXTRA_KEY, $exception->getMessage()), previous: $exception);
        }
    }

    /**
     * @param array<mixed> $settings
     */
    private static function stringSetting(array $settings, string $key, string $default): string
    {
        if (!\array_key_exists($key, $settings)) {
            return $default;
        }

        if (!\is_string($settings[$key])) {
            throw new \RuntimeException(\sprintf('extra.%s.%s in composer.json must be a string.', self::COMPOSER_EXTRA_KEY, $key));
        }

        return $settings[$key];
    }

    private function assertWritableInBlock(string $key, string $command): void
    {
        if ('' === trim($command)
            || 1 === preg_match('/[`\r\n]/', $command)
            || str_contains($command, AgentRules::BEGIN_MARKER)
            || str_contains($command, AgentRules::END_MARKER)) {
            throw new \InvalidArgumentException(\sprintf('%s must be a command on one line, without backticks or the markers of the quality rules block.', $key));
        }
    }
}
