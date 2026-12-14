<?php
declare(strict_types=1);

require_once __DIR__ . '/stock-availability.php';

/** Perhitungan harga bersama. Tidak menyimpan promo, stok, atau pembayaran. */
final class PromoPricing
{
    public static function rupiah(float $amount): int
    {
        if (!is_finite($amount) || $amount < 0 || $amount > 9007199254740991) {
            throw new InvalidArgumentException('Nominal rupiah tidak valid.');
        }
        return (int)round($amount, 0, PHP_ROUND_HALF_UP);
    }

    public static function calculate(float $net, float $manual, float $tax, ?array $promo): array
    {
        $base = self::rupiah($net);
        $tax = self::rupiah($tax);
        $discount = self::rupiah($manual);
        if ($promo !== null) {
            $value = (float)($promo['reward_value'] ?? 0);
            switch ($promo['type']) {
                case 'discount_percent':
                    if ($value <= 0 || $value > 100) throw new InvalidArgumentException('Persentase promo harus lebih dari 0 dan maksimal 100.');
                    $discount = self::rupiah($base * $value / 100);
                    break;
                case 'discount_nominal':
                    if ($value < 1) throw new InvalidArgumentException('Diskon promo minimal Rp1.');
                    $discount = self::rupiah($value);
                    break;
                case 'free_item':
                    // Hadiah tidak menambah nilai tagihan. Pertahankan diskon manual yang sudah diinput.
                    break;
                default:
                    throw new InvalidArgumentException('Jenis promo tidak dikenali.');
            }
        }
        $discount = min($base, $discount);
        return [
            'base' => $base, 'discount' => $discount, 'tax' => $tax,
            'total' => self::rupiah($base - $discount + $tax),
        ];
    }

    public static function quote(PDO $db, float $net, float $manual = 0, float $tax = 0,
        int $serviceId = 0, int $saleId = 0): array
    {
        $base = self::rupiah($net);
        $today = date('Y-m-d');
        $stmt = $db->prepare("SELECT id, name, type, min_spend, reward_item_id, reward_value
            FROM promotions WHERE is_active = 1 AND min_spend <= ?
              AND (NULLIF(start_date, '') IS NULL OR start_date <= ?)
              AND (NULLIF(end_date, '') IS NULL OR end_date >= ?)
            ORDER BY min_spend DESC, id ASC LIMIT 1");
        $stmt->execute([$base, $today, $today]);
        $promo = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $totals = self::calculate($base, $manual, $tax, $promo);
        $gift = null;
        if (($promo['type'] ?? '') === 'free_item') {
            $stmt = $db->prepare("SELECT * FROM inventory WHERE id = ? AND is_active = 1");
            $stmt->execute([(int)$promo['reward_item_id']]);
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$item) throw new DomainException('Barang bonus tidak aktif. Minta admin meninjau promo.');
            if ((int)$item['has_serial'] === 1) throw new DomainException('Bonus berserial perlu proses pencatatan SN. Pilih bonus tanpa SN.');
            if (!StockAvailability::giftAvailable($db, (int)$item['id'], $serviceId, $saleId)) {
                throw new DomainException('Stok bonus tidak tersedia. Periksa reservasi atau minta admin mengubah promo sebelum pembayaran.');
            }
            $buy = (float)($item['buy_price'] ?? 0);
            if ($buy <= 0) $buy = (float)($item['cost_price'] ?? 0);
            $gift = [
                'id' => (int)$item['id'], 'name' => $item['name'],
                'buy_price' => self::rupiah($buy), 'sell_price' => self::rupiah((float)$item['sell_price']),
            ];
            $promo['reward_item_details'] = ['id' => $gift['id'], 'name' => $gift['name'], 'sell_price' => $gift['sell_price']];
        }
        return $totals + ['promo' => $promo, 'gift' => $gift];
    }

    public static function service(PDO $db, int $id, float $fee, float $manual): array
    {
        $stmt = $db->prepare('SELECT COALESCE(SUM(sell_price * quantity),0) AS parts,
            COALESCE(SUM(buy_price * quantity),0) AS cost FROM service_details
            WHERE service_id = ? AND COALESCE(is_promo_item,0) = 0');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $parts = self::rupiah((float)$row['parts']);
        $current = $db->prepare('SELECT payment_status, service_fee, discount, total_bill, promo_id FROM services WHERE id = ?');
        $current->execute([$id]);
        $state = $current->fetch(PDO::FETCH_ASSOC);
        if (!$state) throw new DomainException('Servis tidak ditemukan.');
        if ($state['payment_status'] === 'dp') {
            $frozen = self::calculate($parts + self::rupiah($fee), (float)$state['discount'], 0, null);
            if (self::rupiah($fee) !== self::rupiah((float)$state['service_fee'])
                || $frozen['total'] !== self::rupiah((float)$state['total_bill'])) {
                throw new DomainException('Harga nota DP berubah. Periksa rincian dan persetujuan pelanggan sebelum pelunasan.');
            }
            $bonus = $db->prepare('SELECT COALESCE(SUM(buy_price * quantity),0) FROM service_details WHERE service_id = ? AND is_promo_item = 1');
            $bonus->execute([$id]);
            return $frozen + [
                'locked' => true, 'gift' => null, 'promo' => ['id' => $state['promo_id']],
                'parts' => $parts, 'cost' => self::rupiah((float)$row['cost'] + (float)$bonus->fetchColumn()),
            ];
        }
        $quote = self::quote($db, $parts + self::rupiah($fee), $manual, 0, $id);
        return $quote + [
            'parts' => $parts,
            'cost' => self::rupiah((float)$row['cost']) + ($quote['gift']['buy_price'] ?? 0),
        ];
    }

    public static function payment(float $remaining, float $tendered, string $method = 'tunai'): array
    {
        $due = self::rupiah($remaining);
        $given = self::rupiah($tendered);
        if ($given > $due && !in_array(strtolower(trim($method)), ['tunai', 'cash'], true)) {
            throw new DomainException('Nominal nontunai melebihi sisa tagihan. Periksa dana masuk sebelum melanjutkan.');
        }
        return ['received' => min($due, $given), 'change' => max(0, $given - $due)];
    }
}
