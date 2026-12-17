<?php
// Checkout.com sends payment events here. Security = the HMAC signature over the raw body.
require __DIR__ . '/../src/bootstrap.php';

$rawBody   = file_get_contents('php://input');            // must be the exact bytes Checkout.com signed
$signature = $_SERVER['HTTP_CKO_SIGNATURE'] ?? '';

http_response_code($connector->handleWebhook($rawBody, $signature));
