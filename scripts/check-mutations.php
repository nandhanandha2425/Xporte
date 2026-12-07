<?php

// Run with ./dev php scripts/check-mutations.php. Preloading the mutated class in a
// fresh Pest process keeps the checkout untouched, even when the process is killed.
$pricing = 'tests/Unit/Pricing/PricingCoverageGapTest.php';
$tax = 'tests/Unit/Pricing/QuotationTaxTest.php';
$quotation = 'tests/Feature/Quotations/QuotationCoverageGapTest.php';
$builder = 'tests/Feature/Quotations/OfferBuilderTest.php';

$cases = [
    ['Pricing/AmountInWords', '(int) $paise > 0', '(int) $paise > 1', $tax, 'renders whole amounts'],
    ['Pricing/GstCalculator', 'isGreaterThan(100)', 'isGreaterThanOrEqualTo(100)', $pricing, 'allows a 100 percent rate'],
    ['Pricing/GstCalculator', 'toScale(0, RoundingMode::HalfUp)', 'toScale(0, RoundingMode::HalfDown)', $pricing, 'allows a 100 percent rate'],
    ['Pricing/GstCalculator', '$totalTax->minus($central)', '$totalTax->plus($central)', $tax, 'computes accurate component GST'],
    ['Pricing/PriceCalculator', '->plus($fixed)', '->minus($fixed)', $pricing, 'rounds the price after'],
    ['Pricing/MarkupResolver', "where('is_active', true)", "where('is_active', false)", $builder, 'snapshots the selected response'],
    ['Pricing/PlaceOfSupplyResolver', '!== $state => TaxTreatment::InterState', '=== $state => TaxTreatment::InterState', $tax, 'applies the configured place'],
    ['Quotations/OfferingEligibility', '$quantity < $offering->moq', '$quantity <= $offering->moq', $quotation, 'uses the live listing minimum'],
    ['Quotations/OfferingEligibility', '$quantity > $quantities->sum()', '$quantity >= $quantities->sum()', $quotation, 'uses the live listing minimum'],
    ['Quotations/OfferingEligibility', '$moq < ($responseMoq ?? 1)', '$moq <= ($responseMoq ?? 1)', $quotation, 'validates response dates'],
    ['Quotations/OfferingEligibility', "where('is_paused', true)", "where('is_paused', false)", $quotation, 'rejects unpublished products'],
    ['Quotations/OfferingEligibility', 'toDateString() <= today()', 'toDateString() < today()', $quotation, 'requires a future send date'],
    ['Quotations/QuotationWorkflow', 'mb_strlen($reason) > 500', 'mb_strlen($reason) >= 500', $quotation, 'requires a matching quotation version'],
    ['Quotations/QuotationWorkflow', '->isAfter(today())', '->isBefore(today())', $quotation, 'requires a current rendered draft'],
    ['Quotations/QuotationWorkflow', '->isBefore(today())', '->lessThanOrEqualTo(today())', $quotation, 'limits decisions to valid states'],
    ['Quotations/OfferBuilder', '$priceOverridden && $reason === null', '$priceOverridden && $reason !== null', $builder, 'authorizes price and tax overrides'],
    ['Quotations/OfferBuilder', 'if ($overrideReason === null)', 'if ($overrideReason !== null)', $builder, 'authorizes price and tax overrides'],
    ['Quotations/OfferBuilder', "\$quantity >= \$tier['min_qty']", "\$quantity > \$tier['min_qty']", $builder, 'snapshots the selected response'],
    ['Quotations/OfferDecisions', 'if (! in_array($decision', 'if (in_array($decision', $quotation, 'limits decisions to valid states'],
];

/** Return the byte offset of a unique executable fragment, ignoring occurrences inside comments and strings. */
function mutationOffset(string $source, string $fragment): int
{
    $matches = [];
    foreach (PhpToken::tokenize($source, TOKEN_PARSE) as $token) {
        if (! $token->isIgnorable() && substr_compare($source, $fragment, $token->pos, strlen($fragment)) === 0) {
            $matches[] = $token->pos;
        }
    }
    if (count($matches) !== 1) {
        throw new RuntimeException("Expected one source match for [$fragment], found ".count($matches));
    }

    return $matches[0];
}

/** Return true for a passing run. A crash, missing test or incomplete test report aborts the experiment. */
function mutationTestsPass(string $test, string $filter, string $classFile, string $report): bool
{
    if (is_file($report)) {
        unlink($report);
    }
    $process = proc_open([
        PHP_BINARY, '-d', 'auto_prepend_file='.$classFile, 'vendor/bin/pest', $test,
        '--filter', $filter, '--log-junit', $report, '--no-coverage', '--colors=never',
    ], [0 => STDIN, 1 => STDOUT, 2 => STDERR], $pipes);
    if (! is_resource($process)) {
        throw new RuntimeException('Unable to start Pest.');
    }
    $status = proc_close($process);
    $xml = is_file($report) ? simplexml_load_file($report) : false;
    if ($xml === false || ! $xml->xpath('//testcase') || $xml->xpath('//testcase/skipped')) {
        throw new RuntimeException("Missing or incomplete Pest result for [$filter] (exit $status).");
    }
    foreach ($xml->xpath('//testcase/error') ?: [] as $error) {
        if ((string) $error['type'] !== 'Illuminate\\Validation\\ValidationException') {
            throw new RuntimeException("Unexpected test error for [$filter]: ".(string) $error);
        }
    }
    if ($status === 0 && ! $xml->xpath('//testcase/failure | //testcase/error')) {
        return true;
    }
    if (in_array($status, [1, 2], true) && $xml->xpath('//testcase/failure | //testcase/error')) {
        return false;
    }

    throw new RuntimeException("Unexpected Pest result for [$filter] (exit $status).");
}

chdir(dirname(__DIR__));
$directory = sys_get_temp_dir().'/quotation-mutants-'.bin2hex(random_bytes(8));
if (! mkdir($directory, 0700)) {
    throw new RuntimeException('Unable to create the mutation workspace.');
}
$copy = $directory.'/mutant.php';
$report = $directory.'/junit.xml';
$baselines = [];
$escaped = [];
try {
    foreach ($cases as [$name, $before, $after, $test, $filter]) {
        $file = realpath('app/Domain/'.$name.'.php');
        $source = $file === false ? false : file_get_contents($file);
        if ($source === false) {
            throw new RuntimeException("Unable to read $name.");
        }
        $offset = mutationOffset($source, $before);
        $label = $name.':'.(substr_count(substr($source, 0, $offset), "\n") + 1)." [$before → $after]";
        $baseline = "$name/$test/$filter";
        if (! isset($baselines[$baseline])) {
            if (! mutationTestsPass($test, $filter, $file, $report)) {
                throw new RuntimeException("Unmodified baseline failed for $label.");
            }
            $baselines[$baseline] = true;
        }

        $mutated = substr_replace($source, $after, $offset, strlen($before));
        PhpToken::tokenize($mutated, TOKEN_PARSE);
        if (file_put_contents($copy, $mutated) !== strlen($mutated)) {
            throw new RuntimeException('Unable to write mutant.');
        }
        if (mutationTestsPass($test, $filter, $copy, $report)) {
            $escaped[] = $label;
            echo "ESCAPED $label\n";
        } else {
            echo "KILLED $label\n";
        }
    }
} finally {
    foreach ([$copy, $report] as $temporary) {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
    rmdir($directory);
}
$total = count($cases);
$killed = $total - count($escaped);
printf("Mutant Score %.1f%% | Killed %d/%d | Escaped %d\n", 100 * $killed / $total, $killed, $total, count($escaped));
foreach ($escaped as $label) {
    echo "  $label\n";
}
exit($escaped === [] ? 0 : 1);
