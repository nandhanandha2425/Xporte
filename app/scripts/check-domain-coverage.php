<?php

declare(strict_types=1);

// Plan v2.1 Phase 6 requires at least 90% executable line coverage in each of these areas.
$scopes = [
    'Pricing' => 'app/Domain/Pricing',
    'Quotations' => 'app/Domain/Quotations',
    'Moderation' => 'app/Domain/Moderation',
    'Products' => 'app/Domain/Products',
    'Policies' => 'app/Policies',
];
$reportPath = $argv[1] ?? '';
if (! is_file($reportPath) || ! is_readable($reportPath)) {
    fwrite(STDERR, "Missing Clover coverage report. Run ./dev coverage.\n");
    exit(1);
}

$report = simplexml_load_file($reportPath, options: LIBXML_NONET);
if ($report === false || $report->getName() !== 'coverage') {
    fwrite(STDERR, "Invalid Clover coverage report.\n");
    exit(1);
}

$root = dirname(__DIR__);
$failed = false;
foreach ($scopes as $scope => $prefix) {
    $statements = 0;
    $covered = 0;
    foreach ($report->xpath('//file') ?: [] as $file) {
        if (! str_starts_with((string) $file['name'], "$root/$prefix/")) {
            continue;
        }

        $statements += (int) $file->metrics['statements'];
        $covered += (int) $file->metrics['coveredstatements'];
    }

    $passed = $statements > 0 && 100 * $covered >= 90 * $statements;
    printf("%s %s %.2f%% (%d/%d lines)\n", $passed ? 'PASS' : 'FAIL', $scope, $statements ? 100 * $covered / $statements : 0, $covered, $statements);
    $failed = $failed || ! $passed;
}

exit($failed ? 1 : 0);
