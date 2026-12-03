<?php
require_once __DIR__ . '/../config/bootstrap.php';

$payload = file_get_contents('php://input') ?: '';
$signature = $_SERVER['HTTP_X_PAYSTACK_SIGNATURE'] ?? '';
$secret = setting('paystack_secret_key');

if ($secret !== '' && !hash_equals(hash_hmac('sha512', $payload, $secret), $signature)) {
    http_response_code(401);
    exit('Invalid signature');
}

$event = json_decode($payload, true);
if (!is_array($event)) {
    http_response_code(400);
    exit('Invalid payload');
}

$eventName = $event['event'] ?? '';
$data = $event['data'] ?? [];
$reference = $data['reference'] ?? '';

if ($eventName === 'charge.success' && $reference !== '') {
    $stmt = db()->prepare('SELECT * FROM tasks WHERE payment_reference = ? AND status = "pending_funding"');
    $stmt->execute([$reference]);
    $task = $stmt->fetch();
    if ($task) {
        $total = (int) $task['amount_kobo'] * (int) $task['slots'];
        db()->beginTransaction();
        db()->prepare('UPDATE tasks SET status = "open" WHERE id = ?')->execute([$task['id']]);
        ensure_wallet((int) $task['poster_id']);
        db()->prepare('UPDATE wallets SET escrow_kobo = escrow_kobo + ? WHERE user_id = ?')->execute([$total, $task['poster_id']]);
        db()->prepare('UPDATE transactions SET status = "success" WHERE reference = ?')->execute([$reference]);
        record_transaction((int) $task['poster_id'], (int) $task['id'], 'escrow', $total, 'success', $reference, 'Webhook confirmed task funding');
        db()->commit();
    }
}

if (in_array($eventName, ['transfer.success', 'transfer.failed'], true) && $reference !== '') {
    $status = $eventName === 'transfer.success' ? 'success' : 'failed';
    db()->prepare('UPDATE withdrawals SET status = ? WHERE reference = ?')->execute([$status, $reference]);
    db()->prepare('UPDATE transactions SET status = ? WHERE reference = ?')->execute([$status, $reference]);
}

http_response_code(200);
echo 'OK';
