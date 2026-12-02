<?php

declare(strict_types=1);

use Ogmdev\SymfonyQualityPreset\AgentRules;
use Ogmdev\SymfonyQualityPreset\QualityCommands;

const FLEX_SECTION = "# AGENTS.md\n\n<!-- BEGIN SYMFONY -->\nThe framework-bundle recipe section.\n<!-- END SYMFONY -->\n";
const PROJECT_SECTION = "\n## This project\n\nRun the app with `castor start`.\n";

/**
 * @param list<string> $options
 *
 * @return array{exitCode: int, stdout: string, stderr: string}
 */
function syncAgentRules(string $project, array $options = []): array
{
    return run([\PHP_BINARY, packagePath('bin/sync-agent-rules'), ...$options], $project);
}

function syncedBlock(): string
{
    return AgentRules::fromPackage()->block();
}

beforeEach(function (): void {
    $this->project = temporaryDirectory('agents');
});

it('appends the block to an AGENTS.md that has none, and leaves the rest as it was', function (): void {
    writeFile($this->project.'/AGENTS.md', FLEX_SECTION);

    $result = syncAgentRules($this->project);

    expect($result['exitCode'])->toBe(0, output($result))
        ->and(file_get_contents($this->project.'/AGENTS.md'))->toBe(FLEX_SECTION."\n".syncedBlock()."\n");
});

it('replaces an outdated block, and nothing around it', function (): void {
    $outdated = AgentRules::BEGIN_MARKER."\n## Quality\n\n- Run `composer check`.\n".AgentRules::END_MARKER;
    writeFile($this->project.'/AGENTS.md', FLEX_SECTION."\n".$outdated.PROJECT_SECTION);

    syncAgentRules($this->project);

    expect(file_get_contents($this->project.'/AGENTS.md'))->toBe(FLEX_SECTION."\n".syncedBlock().PROJECT_SECTION);
});

it('writes the rules shipped in ai/quality.md, with the Castor commands by default', function (): void {
    writeJson($this->project.'/composer.json', ['extra' => ['other-plugin' => ['check-command' => 'make check']]]);

    syncAgentRules($this->project);

    expect(file_get_contents($this->project.'/AGENTS.md'))->toContain(strtr((string) file_get_contents(packagePath('ai/quality.md')), [
        AgentRules::CHECK_COMMAND_PLACEHOLDER => './castor quality:check',
        AgentRules::FIX_COMMAND_PLACEHOLDER => './castor quality:fix',
    ]));
});

it('writes the commands the project names in composer.json, and checks them', function (): void {
    $commands = static fn (string $check, string $fix): array => ['extra' => [QualityCommands::COMPOSER_EXTRA_KEY => [
        QualityCommands::CHECK_COMMAND_KEY => $check,
        QualityCommands::FIX_COMMAND_KEY => $fix,
    ]]];
    writeJson($this->project.'/composer.json', $commands('composer quality', 'composer quality:fix'));

    syncAgentRules($this->project);
    $synced = syncAgentRules($this->project, ['--check']);
    writeJson($this->project.'/composer.json', $commands('make check', 'composer quality:fix'));
    $renamed = syncAgentRules($this->project, ['--check']);

    expect(file_get_contents($this->project.'/AGENTS.md'))->toContain('Run `composer quality` before')
        ->toContain('Run `composer quality:fix` (Rector')
        ->not->toContain('castor')
        ->and($synced['exitCode'])->toBe(0, output($synced))
        ->and($renamed['exitCode'])->toBe(1);
});

it('refuses a malformed command setting, without writing', function (mixed $settings, string $message): void {
    writeJson($this->project.'/composer.json', ['extra' => [QualityCommands::COMPOSER_EXTRA_KEY => $settings]]);

    $result = syncAgentRules($this->project);

    expect($result['exitCode'])->toBe(1)
        ->and(output($result))->toContain($message)
        ->and($this->project.'/AGENTS.md')->not->toBeFile();
})->with([
    'a misspelt key' => [['check' => 'make check'], 'not "check"'],
    'a list' => [['make check'], 'must be an object'],
    'null settings' => [null, 'must be an object'],
    'a command that is no string' => [['check-command' => ['make', 'check']], 'check-command in composer.json must be a string'],
    'a null command' => [['fix-command' => null], 'fix-command in composer.json must be a string'],
    'a blank command' => [['check-command' => ' '], 'check-command must be a command on one line'],
    'a command that breaks the code span' => [['fix-command' => 'make `fix`'], 'fix-command must be a command on one line'],
    'a command that holds a marker' => [['fix-command' => 'make fix '.AgentRules::END_MARKER], 'fix-command must be a command on one line'],
]);

it('refuses a command that would break the block, however it is built', function (): void {
    expect(static fn (): QualityCommands => new QualityCommands(fix: "make\nfix"))
        ->toThrow(InvalidArgumentException::class, 'fix-command must be a command on one line');
});

it('fails the check on a missing or outdated block, without writing', function (string $agentsMd): void {
    writeFile($this->project.'/AGENTS.md', $agentsMd);

    $result = syncAgentRules($this->project, ['--check']);

    expect($result['exitCode'])->toBe(1)
        ->and(output($result))->toContain('run vendor/bin/sync-agent-rules')
        ->and(file_get_contents($this->project.'/AGENTS.md'))->toBe($agentsMd);
})->with([
    'missing' => [FLEX_SECTION],
    'outdated' => [FLEX_SECTION.AgentRules::BEGIN_MARKER."\nold rules\n".AgentRules::END_MARKER."\n"],
    'edited by hand' => [FLEX_SECTION.str_replace('It must pass.', 'It should pass.', syncedBlock())."\n"],
]);

it('fails the check without an AGENTS.md', function (): void {
    $result = syncAgentRules($this->project, ['--check']);

    expect($result['exitCode'])->toBe(1)
        ->and($this->project.'/AGENTS.md')->not->toBeFile();
});

it('passes the check once synced, and leaves the file alone on the next sync, in the line endings of the file', function (string $lineEnding): void {
    writeFile($this->project.'/AGENTS.md', str_replace("\n", $lineEnding, FLEX_SECTION));
    syncAgentRules($this->project);
    $synced = file_get_contents($this->project.'/AGENTS.md');

    $check = syncAgentRules($this->project, ['--check']);
    syncAgentRules($this->project);

    expect($synced)->toBe(str_replace("\n", $lineEnding, FLEX_SECTION."\n".syncedBlock()."\n"))
        ->and($check['exitCode'])->toBe(0, output($check))
        ->and(file_get_contents($this->project.'/AGENTS.md'))->toBe($synced);
})->with([
    'LF' => ["\n"],
    'CRLF' => ["\r\n"],
]);

it('follows the line ending of the block, or of the first line, in a file that mixes them', function (string $agentsMd, string $expected): void {
    writeFile($this->project.'/AGENTS.md', $agentsMd);

    $check = syncAgentRules($this->project, ['--check']);
    syncAgentRules($this->project);

    expect(file_get_contents($this->project.'/AGENTS.md'))->toBe($expected)
        ->and(syncAgentRules($this->project, ['--check'])['exitCode'])->toBe(0)
        ->and($check['exitCode'])->toBe($agentsMd === $expected ? 0 : 1);
})->with([
    'LF with one pasted CRLF line, no block' => [
        "# AGENTS.md\n\nPasted line.\r\nMore.\n",
        "# AGENTS.md\n\nPasted line.\r\nMore.\n\n".syncedBlock()."\n",
    ],
    'LF with one pasted CRLF line, and the block' => [
        "# AGENTS.md\n\nPasted line.\r\nMore.\n\n".syncedBlock()."\n",
        "# AGENTS.md\n\nPasted line.\r\nMore.\n\n".syncedBlock()."\n",
    ],
    'CRLF with an LF block' => [
        str_replace("\n", "\r\n", FLEX_SECTION)."\r\n".syncedBlock()."\r\n",
        str_replace("\n", "\r\n", FLEX_SECTION)."\r\n".syncedBlock()."\r\n",
    ],
]);

it('writes the rules in the line endings of AGENTS.md, whatever those of ai/quality.md', function (string $lineEnding): void {
    $rules = new AgentRules("## Quality\r\n\r\n- Run `%check-command%`.\r\n");

    expect($rules->syncedInto('# AGENTS.md'.$lineEnding))->toBe(str_replace("\n", $lineEnding, "# AGENTS.md\n\n".AgentRules::BEGIN_MARKER."\n## Quality\n\n- Run `./castor quality:check`.\n".AgentRules::END_MARKER."\n"));
})->with([
    'LF' => ["\n"],
    'CRLF' => ["\r\n"],
]);

it('refuses an AGENTS.md whose markers do not pair, without writing', function (string $agentsMd): void {
    writeFile($this->project.'/AGENTS.md', $agentsMd);

    $result = syncAgentRules($this->project);

    expect($result['exitCode'])->toBe(1)
        ->and(output($result))->toContain('must hold one')
        ->and(file_get_contents($this->project.'/AGENTS.md'))->toBe($agentsMd);
})->with([
    'begin only' => [FLEX_SECTION.AgentRules::BEGIN_MARKER."\n"],
    'end before begin' => [AgentRules::END_MARKER."\n".AgentRules::BEGIN_MARKER."\n"],
    'two blocks' => [str_repeat(AgentRules::BEGIN_MARKER."\n".AgentRules::END_MARKER."\n", 2)],
]);

it('refuses an unknown option', function (): void {
    $result = syncAgentRules($this->project, ['--dry-run']);

    expect($result['exitCode'])->toBe(2)
        ->and($this->project.'/AGENTS.md')->not->toBeFile();
});
