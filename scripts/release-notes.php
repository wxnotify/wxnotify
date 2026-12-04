<?php

/*
 * Used by the release workflow before any dependency is installed, so it is plain PHP with no autoloader.
 *
 *   php scripts/release-notes.php check vX.Y.Z   exit 0 if the tag is the current version and has release notes
 *   php scripts/release-notes.php body vX.Y.Z    those notes as Markdown on stdout
 */

function fail(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

$command = $argv[1] ?? '';
$tag = $argv[2] ?? '';

if (! in_array($command, ['check', 'body'], true) || ! str_starts_with($tag, 'v')) {
    fail('Usage: php scripts/release-notes.php check|body vX.Y.Z');
}

$config = require __DIR__.'/../config/filament-feature-showcase.php';
$version = substr($tag, 1);

if ($version !== $config['current']) {
    fail("Tag {$tag} does not match 'current' ({$config['current']}) in config/filament-feature-showcase.php.");
}

$entry = $config['changelog'][$version] ?? [];

if (empty($entry['features'])) {
    fail("config/filament-feature-showcase.php has no release notes for {$version}.");
}

if ($command === 'body') {
    if (! empty($entry['description'])) {
        echo $entry['description']."\n\n";
    }

    foreach ($entry['features'] as $feature) {
        echo "- **{$feature['title']}**: {$feature['description']}\n";
    }
}
