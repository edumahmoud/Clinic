<?php

declare(strict_types=1);

// A page with nothing in it: no Laravel, no vendor, no database. It answers with the
// PHP version the function is actually running, so a boot failure can be told apart
// from a runtime that never starts.
header('content-type: application/json');
header('cache-control: no-store');

echo json_encode([
    'ok' => true,
    'php' => PHP_VERSION,
    'sapi' => PHP_SAPI,
    'time' => date('c'),
], JSON_UNESCAPED_SLASHES);
