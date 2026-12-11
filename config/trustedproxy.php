<?php

return [
    // Only explicit IP addresses are accepted. Reject wildcards and broad CIDRs. The one keyword allowed is REMOTE_ADDR,
    // which trusts whatever connects directly to the container: only for a platform (Render) whose load balancer is the
    // sole way in, never for a server that is reachable from the internet.
    'proxies' => array_values(array_filter(
        array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES', ''))),
        fn (string $address): bool => $address === 'REMOTE_ADDR' || filter_var($address, FILTER_VALIDATE_IP) !== false,
    )),
];
