<?php

$appDirectory = dirname(__DIR__, 2);
$lock = fopen($appDirectory.'/storage/logs/hostinger-queue.lock', 'c');

if ($lock === false) {
    exit(1);
}

if (! flock($lock, LOCK_EX | LOCK_NB, $alreadyRunning)) {
    if ($alreadyRunning) {
        exit(0);
    }

    fwrite(STDERR, "Could not acquire the Hostinger queue lock.\n");
    exit(1);
}

// Artisan runs in this process, so the lock stays held until the worker exits.
require $appDirectory.'/artisan';
