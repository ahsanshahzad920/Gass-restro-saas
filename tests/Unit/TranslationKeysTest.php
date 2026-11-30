<?php

declare(strict_types=1);

it('has an Urdu and Arabic entry for every interface string', function (): void {
    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(dirname(__DIR__, 2).'/tools/lang-sync.php').' check 2>&1', $output, $code);

    expect($code)->toBe(0, implode("\n", $output));
});

it('marks placeholder translations for human translators', function (): void {
    $pending = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/lang/untranslated.json'), true);

    expect($pending)->toHaveKeys(['_note', 'ar', 'ur']);
});
