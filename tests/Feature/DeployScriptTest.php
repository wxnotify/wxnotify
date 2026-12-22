<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

// scripts/deploy.sh drives the production servers over ssh. These run it against a fake ssh that records every
// command and answers from the scenario, so nothing leaves the machine.

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/deploy-test-'.bin2hex(random_bytes(6));
    File::makeDirectory($this->dir);
    File::put("{$this->dir}/ssh", <<<'SH'
#!/bin/bash
args="$*"
echo "$args" >> "$FAKE_LOG"
case "$args" in
    *"migrate:status --pending"*) if [[ -n $PENDING && ! -e $FAKE_LOG.migrated ]]; then echo "  2026_x_migration ... Pending"; else echo "  INFO  No pending migrations."; fi ;;
    *"migrate --force"*) [[ $FAIL == migrate ]] && exit 1; touch "$FAKE_LOG.migrated" ;;
    *"image.version"*) echo "v0.0.31" ;;
    *" pull"*) [[ $FAIL == pull ]] && exit 1 ;;
    *"pg_dump"*) [[ $FAIL == backup ]] && exit 1 ;;
    *"grep -qx"*) exit 1 ;;
    *"test -w .env"*) [[ $FAIL == env ]] && exit 1 ;;
esac
exit 0
SH);
    chmod("{$this->dir}/ssh", 0755);
});

afterEach(fn () => File::deleteDirectory($this->dir));

/**
 * @return array{exit: int, output: string, commands: list<string>}
 */
function deploy(array $arguments, string $input = '', bool $pending = true, string $fail = ''): array
{
    $log = test()->dir.'/log';
    $result = Process::path(base_path())
        ->env(['PATH' => test()->dir.':/usr/bin:/bin', 'FAKE_LOG' => $log, 'PENDING' => $pending ? '1' : '', 'FAIL' => $fail])
        ->input($input)
        ->timeout(30)
        ->run(['bash', 'scripts/deploy.sh', ...$arguments]);

    return ['exit' => $result->exitCode(), 'output' => $result->output().$result->errorOutput(), 'commands' => is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : []];
}

/** The position of the first command to this server containing the text, failing the test when there is none. */
function ran(array $run, string $server, string $text): int
{
    foreach ($run['commands'] as $index => $command) {
        if (str_contains($command, "server-{$server} ") && str_contains($command, $text)) {
            return $index;
        }
    }

    test()->fail("Never ran on server-{$server}: {$text}\n".implode("\n", $run['commands'])."\n".$run['output']);
}

function neverRan(array $run, string $text): void
{
    expect(collect($run['commands'])->filter(fn (string $command): bool => str_contains($command, $text))->values()->all())->toBe([]);
}

test('a version is required, and latest is not one', function (array $arguments) {
    $run = deploy($arguments);

    expect($run['exit'])->not->toBe(0)->and($run['commands'])->toBe([]);
})->with(['none' => [[]], 'latest' => [['latest']], 'injection' => [['0.0.32; rm -rf /']]]);

test('with migrations pending, workers stop, the database is backed up, then one migration, then the new version starts', function () {
    $run = deploy(['v0.0.32'], "yes\n");

    expect($run['exit'])->toBe(0);
    $order = [
        ran($run, 'c', 'docker compose pull'),
        ran($run, 'd', 'stop scheduler queue queue-heartbeat'),
        ran($run, 'c', 'stop queue-long'),
        ran($run, 'a', 'stop front-end reverb'),
        ran($run, 'b', 'pg_dump'),
        ran($run, 'a', 'migrate --force'),
        ran($run, 'a', 'up -d --wait front-end'),
        ran($run, 'a', 'view:clear'),
        ran($run, 'd', 'up -d --wait'),
        ran($run, 'c', 'up -d --wait'),
        ran($run, 'a', 'sed -i'),
    ];
    $sorted = $order;
    sort($sorted);

    expect($order)->toBe($sorted)
        ->and($run['commands'][ran($run, 'a', 'migrate --force')])->toContain('WXNOTIFY_VERSION=0.0.32');
    // Ingestion keeps running through the migration: the NWWS feed posts each product once.
    neverRan($run, 'stop pipeline-api');
    neverRan($run, 'docker compose down');
});

test('without migrations nothing is stopped or asked', function () {
    $run = deploy(['0.0.32'], pending: false);

    expect($run['exit'])->toBe(0);
    ran($run, 'd', 'up -d --wait');
    neverRan($run, ' stop ');
    neverRan($run, 'pg_dump');
});

test('nothing changes when the operator does not agree, or the version cannot be pulled', function (string $input, string $fail) {
    $run = deploy(['0.0.32'], $input, fail: $fail);

    expect($run['exit'])->not->toBe(0);
    neverRan($run, ' stop ');
    neverRan($run, 'up -d');
    neverRan($run, 'sed -i');
})->with(['declined' => ['no'."\n", ''], 'no answer' => ['', ''], 'pull fails' => ["yes\n", 'pull'], '.env not writable' => ["yes\n", 'env']]);

test('when the backup or the migration fails with nothing applied, the old containers are started again', function (string $fail) {
    $run = deploy(['0.0.32'], "yes\n", fail: $fail);

    expect($run['exit'])->not->toBe(0);
    ran($run, 'a', 'docker compose start front-end reverb');
    ran($run, 'd', 'docker compose start scheduler queue queue-heartbeat');
    ran($run, 'c', 'docker compose start queue-long');
    neverRan($run, 'up -d');
})->with(['backup', 'migrate']);

test('going back a version needs its own confirmation', function () {
    $run = deploy(['0.0.30'], "yes\n", pending: false);

    expect($run['exit'])->not->toBe(0)->and($run['output'])->toContain('older');
    neverRan($run, 'up -d');
});

test('it signs in as www-data, needs no sudo, and saves a fast-compressed backup it can write', function () {
    $run = deploy(['0.0.32'], "yes\n");

    expect($run['exit'])->toBe(0)
        ->and(collect($run['commands'])->every(fn (string $command): bool => str_contains($command, 'www-data@server-')))->toBeTrue();
    neverRan($run, 'sudo');

    // www-data's home is /var/www, which it cannot write, so nothing goes under ~.
    neverRan($run, '~');
    expect($run['commands'][ran($run, 'b', 'pg_dump')])->toContain('-Z zstd:1')->toContain('> backups/before-0.0.32-');
});
