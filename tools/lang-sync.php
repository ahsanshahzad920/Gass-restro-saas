<?php

declare(strict_types=1);

/*
 * Collects every __('...') string and manifest label, and adds the missing ones to
 * lang/ur.json and lang/ar.json with the English text as a placeholder.
 * lang/untranslated.json lists every key still waiting for a human translator.
 *
 *   php tools/lang-sync.php          add missing keys
 *   php tools/lang-sync.php check    exit 1 if a key is missing (used by the tests)
 */

$root = dirname(__DIR__);
$locales = ['ur', 'ar'];
$sources = ['app', 'resources/views'];
$keys = [];

foreach ($sources as $dir) {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        if (! str_ends_with((string) $file, '.php')) {
            continue;
        }

        $code = (string) file_get_contents((string) $file);
        preg_match_all("/(?:__|trans_choice)\\(\\s*'((?:[^'\\\\]|\\\\.)+)'/", $code, $single);
        preg_match_all('/(?:__|trans_choice)\(\s*"((?:[^"\\\\$]|\\\\.)+)"/', $code, $double);

        foreach ([...$single[1], ...$double[1]] as $key) {
            $keys[stripslashes($key)] = true;
        }

        if (str_ends_with((string) $file, 'module.php')) {
            preg_match_all("/'(?:label|group)'\\s*=>\\s*'([^']+)'/", $code, $labels);
            preg_match_all("/=>\\s*'([A-Z][^']{3,})'/", $code, $texts);

            foreach ([...$labels[1], ...$texts[1]] as $key) {
                $keys[$key] = true;
            }
        }
    }
}

// Keys that are really file paths or package names are not text.
$keys = array_filter(array_keys($keys), fn (string $key): bool => ! str_contains($key, '::') && ! preg_match('/^[a-z0-9_.-]+$/', $key));
sort($keys);

$pendingFile = "{$root}/lang/untranslated.json";
$pending = is_file($pendingFile) ? json_decode((string) file_get_contents($pendingFile), true) : [];
unset($pending['_note']);
$missing = 0;

foreach ($locales as $locale) {
    $file = "{$root}/lang/{$locale}.json";
    $current = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

    foreach ($keys as $key) {
        if (! array_key_exists($key, $current)) {
            $missing++;
            $current[$key] = $key;
            $pending[$locale][] = $key;
        }
    }

    if (($argv[1] ?? '') !== 'check') {
        ksort($current);
        file_put_contents($file, json_encode($current, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL);
    }
}

if (($argv[1] ?? '') === 'check') {
    if ($missing > 0) {
        fwrite(STDERR, "{$missing} translation keys are missing. Run php tools/lang-sync.php\n");
        exit(1);
    }

    exit(0);
}

foreach ($pending as $locale => $list) {
    $pending[$locale] = array_values(array_unique($list));
    sort($pending[$locale]);
}

ksort($pending);
file_put_contents($pendingFile, json_encode(['_note' => 'Placeholders in English until a human translator replaces them. Remove a key from this list once translated.'] + $pending, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).PHP_EOL);
echo count($keys)." keys, {$missing} added.\n";
