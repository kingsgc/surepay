<?php
declare(strict_types=1);

function paystack_request(string $method, string $endpoint, array $payload = []): array
{
    $secret = setting('paystack_secret_key');
    if ($secret === '') {
        return ['status' => false, 'message' => 'Paystack secret key is not configured.'];
    }

    $ch = curl_init('https://api.paystack.co/' . ltrim($endpoint, '/'));
    $headers = [
        'Authorization: Bearer ' . $secret,
        'Content-Type: application/json',
    ];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 30,
    ]);

    if ($payload !== []) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    }

    $response = curl_exec($ch);
    if ($response === false) {
        return ['status' => false, 'message' => curl_error($ch)];
    }

    return json_decode($response, true) ?: ['status' => false, 'message' => 'Invalid Paystack response.'];
}

function paystack_initialize_payment(string $email, int $amountKobo, string $reference, string $callbackUrl): array
{
    return paystack_request('POST', 'transaction/initialize', [
        'email' => $email,
        'amount' => $amountKobo,
        'reference' => $reference,
        'callback_url' => $callbackUrl,
    ]);
}

function paystack_verify_payment(string $reference): array
{
    return paystack_request('GET', 'transaction/verify/' . rawurlencode($reference));
}

function paystack_resolve_account(string $accountNumber, string $bankCode): array
{
    return paystack_request(
        'GET',
        'bank/resolve?account_number=' . rawurlencode($accountNumber) . '&bank_code=' . rawurlencode($bankCode)
    );
}

function paystack_create_recipient(array $bank): array
{
    return paystack_request('POST', 'transferrecipient', [
        'type' => 'nuban',
        'name' => $bank['account_name'],
        'account_number' => $bank['account_number'],
        'bank_code' => $bank['bank_code'],
        'currency' => 'NGN',
    ]);
}

function paystack_transfer(int $amountKobo, string $recipientCode, string $reference, string $reason): array
{
    return paystack_request('POST', 'transfer', [
        'source' => 'balance',
        'amount' => $amountKobo,
        'recipient' => $recipientCode,
        'reference' => $reference,
        'reason' => $reason,
    ]);
}
