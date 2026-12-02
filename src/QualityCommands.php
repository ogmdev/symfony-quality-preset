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
        $settings = $extra[self::COMPOSER_EXTRA_KEY] ?? [];

        if (!\is_array($settings) || array_is_list($settings) && [] !== $settings) {
            throw new \RuntimeException(\sprintf('extra.%s in composer.json must be an object.', self::COMPOSER_EXTRA_KEY));
        }

        $unknownKeys = array_diff(array_keys($settings), [self::CHECK_COMMAND_KEY, self::FIX_COMMAND_KEY]);

        if ([] !== $unknownKeys) {
            throw new \RuntimeException(\sprintf('extra.%s in composer.json takes only "%s" and "%s", not "%s".', self::COMPOSER_EXTRA_KEY, self::CHECK_COMMAND_KEY, self::FIX_COMMAND_KEY, implode('", "', $unknownKeys)));
        }

        return new self(
            self::command($settings, self::CHECK_COMMAND_KEY, self::DEFAULT_CHECK_COMMAND),
            self::command($settings, self::FIX_COMMAND_KEY, self::DEFAULT_FIX_COMMAND),
        );
    }

    /**
     * @param array<mixed> $settings
     */
    private static function command(array $settings, string $key, string $default): string
    {
        $command = $settings[$key] ?? $default;

        if (!\is_string($command) || '' === trim($command) || 1 === preg_match('/[`\r\n]/', $command)) {
            throw new \RuntimeException(\sprintf('extra.%s.%s in composer.json must be a command on one line, without backticks.', self::COMPOSER_EXTRA_KEY, $key));
        }

        return $command;
    }
}
