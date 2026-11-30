<?php

declare(strict_types=1);

use Ogmdev\SymfonyQualityPreset\AgentRules;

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

it('writes the rules shipped in ai/quality.md', function (): void {
    syncAgentRules($this->project);

    expect(file_get_contents($this->project.'/AGENTS.md'))->toContain((string) file_get_contents(packagePath('ai/quality.md')))
        ->toContain('./castor quality:check');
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

it('passes the check once synced, and leaves the file alone on the next sync', function (): void {
    writeFile($this->project.'/AGENTS.md', FLEX_SECTION);
    syncAgentRules($this->project);
    $synced = file_get_contents($this->project.'/AGENTS.md');

    $check = syncAgentRules($this->project, ['--check']);
    syncAgentRules($this->project);

    expect($check['exitCode'])->toBe(0, output($check))
        ->and(file_get_contents($this->project.'/AGENTS.md'))->toBe($synced);
});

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
