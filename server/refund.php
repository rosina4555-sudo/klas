<?php
declare(strict_types=1);

// Refund an order by reference. Keeps the order history and revokes access.
// Run: php server/refund.php KL-XXXXXXXXXXXX
// In production Paystack's "refund.processed" webhook does the same automatically.

require __DIR__ . '/src/bootstrap.php';

use App\Services\OrderService;

$reference = $argv[1] ?? '';
if ($reference === '') {
    fwrite(STDERR, "Usage: php server/refund.php <order-reference>\n");
    exit(1);
}

try {
    OrderService::make()->refund($reference);
    echo "Order $reference is refunded. Access is revoked.\n";
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
