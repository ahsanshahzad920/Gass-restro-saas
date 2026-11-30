<?php

declare(strict_types=1);

/*
 * Guards against tests silently disappearing.
 *
 *   php tools/test-count.php check   fails when the last run had fewer tests than the baseline
 *   php tools/test-count.php save    records the last run as the baseline (do this when tagging)
 *
 * The count comes from the JUnit file written by the test run, never from console output.
 */

$root = dirname(__DIR__);
$junit = "{$root}/storage/logs/junit.xml";
$baselineFile = "{$root}/tests/test-baseline.txt";

$xml = @simplexml_load_file($junit);

if ($xml === false) {
    fwrite(STDERR, "No test results at storage/logs/junit.xml. Run the tests first.\n");
    exit(1);
}

$suite = $xml->testsuite ?? $xml;
$tests = (int) $suite['tests'];
$failed = (int) $suite['failures'] + (int) $suite['errors'];

if ($failed > 0 || $tests === 0) {
    fwrite(STDERR, "The last run had {$failed} failing tests out of {$tests}.\n");
    exit(1);
}

if (($argv[1] ?? 'check') === 'save') {
    file_put_contents($baselineFile, $tests.PHP_EOL);
    echo "Baseline saved: {$tests} tests.\n";
    exit(0);
}

$baseline = is_file($baselineFile) ? (int) trim((string) file_get_contents($baselineFile)) : 0;

if ($tests < $baseline) {
    fwrite(STDERR, "Only {$tests} tests ran, but the last tagged run had {$baseline}. Did tests get lost?\n");
    exit(1);
}

echo "{$tests} tests (baseline {$baseline}).\n";
