<?php

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

function releaseNotes(array $arguments, ?string $root = null): ProcessResult
{
    return Process::path($root ?? base_path())->run([PHP_BINARY, 'scripts/release-notes.php', ...$arguments]);
}

/** A copy of the script beside a config of its own, since it reads the file next to it. */
function releaseNotesFixture(string $root, array $config): string
{
    File::ensureDirectoryExists($root.'/scripts');
    File::ensureDirectoryExists($root.'/config');
    File::copy(base_path('scripts/release-notes.php'), $root.'/scripts/release-notes.php');
    File::put($root.'/config/filament-feature-showcase.php', '<?php return '.var_export($config, true).';');

    return $root;
}

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/release-notes-'.uniqid();
});

afterEach(function () {
    File::deleteDirectory($this->root);
});

test('check passes for the tag of the current version', function () {
    $result = releaseNotes(['check', 'v'.config('filament-feature-showcase.current')]);

    expect($result->exitCode())->toBe(0)
        ->and($result->errorOutput())->toBe('');
});

test('check fails with a message for a wrong or malformed tag', function (array $arguments) {
    $result = releaseNotes($arguments);

    expect($result->exitCode())->toBe(1)
        ->and(trim($result->errorOutput()))->not->toBe('')
        ->and($result->output())->toBe('');
})->with([
    'another version' => [['check', 'v9.9.9']],
    'no tag' => [['check']],
    'no v prefix' => fn () => ['check', config('filament-feature-showcase.current')],
    'unknown command' => fn () => ['publish', 'v'.config('filament-feature-showcase.current')],
    'body for another version' => [['body', 'v9.9.9']],
]);

test('check fails when the current version has no release notes', function (array $changelog) {
    $root = releaseNotesFixture($this->root, ['current' => '1.2.3', 'changelog' => $changelog]);

    $result = releaseNotes(['check', 'v1.2.3'], $root);

    expect($result->exitCode())->toBe(1)
        ->and($result->errorOutput())->toContain('1.2.3');
})->with([
    'no entry' => [['1.2.2' => ['title' => 'Old', 'features' => [['title' => 'A', 'description' => 'B']]]]],
    'no features' => [['1.2.3' => ['title' => 'Empty', 'features' => []]]],
]);

test('body lists every feature of the current release', function () {
    $current = config('filament-feature-showcase.current');

    $result = releaseNotes(['body', 'v'.$current]);

    expect($result->exitCode())->toBe(0);

    foreach (config('filament-feature-showcase.changelog')[$current]['features'] as $feature) {
        expect($result->output())->toContain("- **{$feature['title']}**: {$feature['description']}\n");
    }
});

test('body puts the entry description, when there is one, above the features', function (array $entry, string $expected) {
    $root = releaseNotesFixture($this->root, [
        'current' => '1.2.3',
        'changelog' => ['1.2.3' => $entry + ['title' => 'Fixes', 'features' => [['title' => 'A', 'description' => 'B']]]],
    ]);

    expect(releaseNotes(['body', 'v1.2.3'], $root)->output())->toBe($expected);
})->with([
    'with a description' => [['description' => 'Small fixes.'], "Small fixes.\n\n- **A**: B\n"],
    'without one' => [[], "- **A**: B\n"],
]);
