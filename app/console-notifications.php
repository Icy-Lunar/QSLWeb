<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/bootstrap.php';

$queued = queue_due_card_reminders();
$result = process_email_queue(50);

echo sprintf(
    "Queued reminders: %d; sent: %d; failed: %d; SMTP skipped: %s\n",
    $queued,
    $result['sent'],
    $result['failed'],
    $result['skipped'] ? 'yes' : 'no'
);

exit($result['failed'] > 0 ? 1 : 0);
