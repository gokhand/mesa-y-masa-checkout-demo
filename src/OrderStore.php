<?php
declare(strict_types=1);

// MESA Y MASA side: stands in for the merchant's in-house order system (SQLite, no setup needed).
final class OrderStore
{
    private PDO $db;

    public function __construct(string $path)
    {
        $this->db = new PDO("sqlite:$path");
        $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->db->exec('
            CREATE TABLE IF NOT EXISTS orders (
                id TEXT PRIMARY KEY, country TEXT, customer TEXT, items TEXT, amount INTEGER,
                status TEXT DEFAULT "Awaiting payment", payment_id TEXT,
                captured INTEGER DEFAULT 0, refunded INTEGER DEFAULT 0, created_at TEXT);
            CREATE TABLE IF NOT EXISTS events (
                id INTEGER PRIMARY KEY AUTOINCREMENT, order_id TEXT, type TEXT,
                event_id TEXT UNIQUE, code TEXT, detail TEXT, created_at TEXT);
        ');
    }

    public function create(string $country, string $customer, array $items): array
    {
        $id     = 'MYM-' . strtoupper(bin2hex(random_bytes(3)));
        $amount = array_sum(array_map(fn($i) => $i['price'] * $i['qty'], $items));
        $this->db->prepare('INSERT INTO orders (id, country, customer, items, amount, created_at) VALUES (?, ?, ?, ?, ?, datetime())')
            ->execute([$id, $country, $customer, json_encode($items), $amount]);
        return $this->find($id);
    }

    public function find(string $id): ?array
    {
        $st = $this->db->prepare('SELECT * FROM orders WHERE id = ?');
        $st->execute([$id]);
        return $st->fetch() ?: null;
    }

    public function findIdByPayment(string $paymentId): ?string
    {
        $st = $this->db->prepare('SELECT id FROM orders WHERE payment_id = ?');
        $st->execute([$paymentId]);
        return $st->fetchColumn() ?: null;
    }

    public function all(): array
    {
        return $this->db->query('SELECT * FROM orders ORDER BY created_at DESC')->fetchAll();
    }

    public function update(string $id, array $fields): void
    {
        $set = implode(', ', array_map(fn($k) => "$k = ?", array_keys($fields)));
        $this->db->prepare("UPDATE orders SET $set WHERE id = ?")->execute([...array_values($fields), $id]);
    }

    // Returns false if this webhook event ID was already processed (Checkout.com may send it twice).
    public function recordEvent(string $orderId, string $type, ?string $eventId, ?string $code, ?string $detail): bool
    {
        $st = $this->db->prepare('INSERT OR IGNORE INTO events (order_id, type, event_id, code, detail, created_at) VALUES (?, ?, ?, ?, ?, datetime())');
        $st->execute([$orderId, $type, $eventId, $code, $detail]);
        return $st->rowCount() === 1;
    }

    public function events(string $orderId): array
    {
        $st = $this->db->prepare('SELECT * FROM events WHERE order_id = ? ORDER BY id');
        $st->execute([$orderId]);
        return $st->fetchAll();
    }

    public function countEvents(string $orderId, string $type): int
    {
        $st = $this->db->prepare('SELECT COUNT(*) FROM events WHERE order_id = ? AND type = ?');
        $st->execute([$orderId, $type]);
        return (int) $st->fetchColumn();
    }

    // For the payment-data view: how many card attempts were approved / declined, and why.
    public function stats(): array
    {
        $approved = (int) $this->db->query("SELECT COUNT(*) FROM events WHERE type = 'payment_approved'")->fetchColumn();
        $declined = (int) $this->db->query("SELECT COUNT(*) FROM events WHERE type = 'payment_declined'")->fetchColumn();
        $reasons  = $this->db->query("SELECT code || ' ' || detail AS reason, COUNT(*) AS n FROM events
                                      WHERE type = 'payment_declined' GROUP BY reason ORDER BY n DESC")->fetchAll();
        return compact('approved', 'declined', 'reasons');
    }
}
