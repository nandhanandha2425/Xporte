<?php

return [
    // Only explicit IP addresses are accepted. Reject wildcards and broad CIDRs.
    'proxies' => array_values(array_filter(
        array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES', ''))),
        fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP) !== false,
    )),
];
