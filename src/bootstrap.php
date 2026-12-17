<?php
declare(strict_types=1);

// Loads settings from .env (kept outside the web folder) and wires the app together.

define('APP_ROOT', dirname(__DIR__));

foreach (@file(APP_ROOT . '/.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    if ($line[0] !== '#' && str_contains($line, '=')) {
        [$key, $value] = explode('=', $line, 2);
        $_ENV[trim($key)] = trim($value);
    }
}

function env(string $key): string
{
    return $_ENV[$key] ?? '';
}

require APP_ROOT . '/src/PartnerCo/CheckoutClient.php';
require APP_ROOT . '/src/PartnerCo/Connector.php';
require APP_ROOT . '/src/OrderStore.php';

$merchant  = require APP_ROOT . '/config/merchants/mesa-y-masa.php';   // merchant settings (configurable)
$orders    = new OrderStore(APP_ROOT . '/data/demo.sqlite');            // stands in for their order system
$client    = new PartnerCo\CheckoutClient(env('CKO_SECRET_KEY'), env('CKO_PREFIX'));
$connector = new PartnerCo\Connector($client, $orders, $merchant, env('CKO_PROCESSING_CHANNEL_ID'), env('CKO_WEBHOOK_SECRET'));

// --- small page helpers ---
function h(?string $s): string { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function money(int $cents): string { return number_format($cents / 100, 2, ',', '.') . ' €'; }

function page_start(string $title): void
{
    echo <<<HTML
    <!doctype html><html><head><meta charset="utf-8"><title>$title</title>
    <style>
      body{font-family:system-ui,sans-serif;margin:0;background:#faf6ef;color:#2b211c}
      header{background:#B4452F;color:#fff;padding:14px 28px}header a{color:#fff;margin-right:18px}
      main{max-width:1000px;margin:24px auto;padding:0 20px}
      .card{background:#fff;border-radius:10px;padding:18px;margin-bottom:16px;box-shadow:0 1px 3px #0002}
      table{width:100%;border-collapse:collapse;font-size:14px}td,th{padding:7px;border-bottom:1px solid #eee;text-align:left}
      button,.btn{background:#B4452F;color:#fff;border:0;border-radius:6px;padding:7px 11px;cursor:pointer;text-decoration:none}
      .status{font-weight:bold}.muted{color:#888;font-size:13px}
    </style></head><body>
    <header><b>Mesa y Masa</b> &nbsp; <a href="/">Shop</a><a href="/orders.php">Orders (order system)</a></header><main>
    HTML;
}
