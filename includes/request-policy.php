<?php
declare(strict_types=1);

final class ServisKuPolicy
{
    private const ROLES = ['admin', 'kasir', 'teknisi'];

    public static function refreshSession(array &$session, ?array $active): bool
    {
        if (!$active || (int)($session['user_id'] ?? 0) <= 0
            || (int)($active['id'] ?? 0) !== (int)$session['user_id']
            || (int)($active['is_active'] ?? 0) !== 1
            || !in_array($active['role'] ?? '', self::ROLES, true)) {
            $session = [];
            return false;
        }
        $session['role'] = $active['role'];
        $session['must_change_password'] = (int)($active['must_change_password'] ?? 0);
        return true;
    }

    public static function allowDuringReset(string $uri, string $method, mixed $action): bool
    {
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path)) return false;
        if ($method === 'GET' && str_ends_with($path, '/pengaturan.php')) return true;
        return $method === 'POST' && str_ends_with($path, '/api/users.php')
            && $action === 'change_password';
    }

    // Hanya atribut bisnis terpilih. Isi pesan, jalur bukti, data akun privat,
    // konfigurasi dan isi objek bersarang tidak disalin ke riwayat audit.
    public static function auditFields(mixed $data): array
    {
        if (!is_array($data)) return [];
        $result = [];
        foreach ([
            'id', 'user_id', 'customer_id', 'service_id', 'sale_id', 'technician_id',
            'inventory_id', 'supplier_id', 'po_id', 'promo_id', 'is_active',
            'stock', 'stock_before', 'stock_after', 'min_stock', 'quantity',
            'amount', 'paid_amount', 'paid_total', 'dp_amount', 'total_bill',
            'grand_total', 'buy_price', 'sell_price', 'cost_price', 'service_fee',
            'estimated_cost', 'discount', 'tax', 'warranty_days', 'version',
        ] as $key) {
            if (array_key_exists($key, $data) && (is_numeric($data[$key]) || $data[$key] === null)) {
                $result[$key] = $data[$key];
            }
        }
        foreach (['role', 'status', 'payment_status', 'payment_method', 'priority',
                  'type', 'service_number', 'sale_number', 'po_number', 'sku'] as $key) {
            if (isset($data[$key]) && is_string($data[$key])
                && preg_match('/\A[A-Za-z0-9._\/-]{1,64}\z/', $data[$key])) {
                $result[$key] = $data[$key];
            }
        }
        return $result;
    }
}
