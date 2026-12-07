<?php

declare(strict_types=1);

/**
 * OP-02 — every installed Composer package (including dev tools) uses an allowed licence (docs/plan.md §2.4).
 *
 * A package passes when at least one of its declared licences (Composer lists alternatives) is on the allowlist,
 * or when it is listed below as an explicit, documented exception. GPL/AGPL never pass.
 */
$allowed = ['MIT', 'BSD-2-Clause', 'BSD-3-Clause', 'Apache-2.0', 'ISC', '0BSD'];

/** @var array<string, string> $exceptions package => reason (mirrored in docs/dependencies.md) */
$exceptions = [
    'dompdf/dompdf' => 'Approved quotation PDF renderer (LGPL-2.1).',
    'dompdf/php-font-lib' => 'Required Dompdf font component (LGPL-2.1-or-later).',
    'dompdf/php-svg-lib' => 'Required Dompdf SVG component (LGPL-3.0-or-later).',
];

$installedFile = __DIR__.'/../vendor/composer/installed.json';
if (! is_file($installedFile)) {
    fwrite(STDERR, "vendor/composer/installed.json is missing — run ./dev composer install first.\n");
    exit(1);
}

/** @var array{packages: list<array{name: string, version: string, license?: list<string>}>} $installed */
$installed = json_decode((string) file_get_contents($installedFile), true, flags: JSON_THROW_ON_ERROR);

$isAllowed = static function (string $expression) use ($allowed): bool {
    // Handles simple SPDX expressions such as "(MIT OR Apache-2.0)" or "MIT AND ISC".
    $expression = trim($expression, ' ()');
    foreach (preg_split('/\s+OR\s+/i', $expression) ?: [] as $alternative) {
        $terms = preg_split('/\s+AND\s+/i', trim($alternative, ' ()')) ?: [];
        if ($terms !== [] && array_diff(array_map(static fn ($t) => trim($t, ' ()'), $terms), $allowed) === []) {
            return true;
        }
    }

    return false;
};

$failures = [];
$excepted = [];
foreach ($installed['packages'] as $package) {
    $licenses = $package['license'] ?? [];
    $label = sprintf('%s %s: %s', $package['name'], $package['version'], $licenses === [] ? 'no licence declared' : implode(' | ', $licenses));

    if (array_filter($licenses, static fn ($l) => preg_match('/\bA?GPL/i', $l) === 1 && preg_match('/\bLGPL/i', $l) !== 1) !== []
        && array_filter($licenses, $isAllowed) === []) {
        $failures[] = $label.' (GPL/AGPL is never allowed)';

        continue;
    }
    if (isset($exceptions[$package['name']])) {
        $excepted[] = $label.' — '.$exceptions[$package['name']];

        continue;
    }
    if (array_filter($licenses, $isAllowed) === []) {
        $failures[] = $label;
    }
}

printf("%d Composer packages checked against the licence allowlist (%s).\n", count($installed['packages']), implode(', ', $allowed));
foreach ($excepted as $line) {
    echo "  EXCEPTION  {$line}\n";
}
foreach ($failures as $line) {
    echo "  FAIL       {$line}\n";
}
echo $failures === [] ? "All licences allowed.\n" : sprintf("%d package(s) need review.\n", count($failures));

exit($failures === [] ? 0 : 1);
