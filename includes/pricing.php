<?php
// =============================================================================
// ServisKu - Inventory Price Suggestion Helper
// =============================================================================

/**
 * Hitung HPP dan saran harga jual untuk item inventory/POS.
 *
 * @return array{
 *   hpp: float,
 *   kategori_barang: string,
 *   persentase_margin: float,
 *   harga_jual_saran: float,
 *   estimasi_keuntungan: float,
 *   harga_kotor: float,
 *   pembulatan: int
 * }
 */
function calculateInventoryPriceSuggestion(
    float $purchasePrice,
    float $shippingPerUnit = 0,
    string $priceMode = 'unit',
    float $unitDivisor = 1
): array {
    $purchasePrice = max(0, $purchasePrice);
    $shippingPerUnit = max(0, $shippingPerUnit);
    $unitDivisor = max(1, $unitDivisor);
    $priceMode = strtolower(trim($priceMode));
    $isMetered = in_array($priceMode, ['eceran', 'meteran', 'metered'], true);

    // HPP dasar: harga beli satuan ditambah ongkir per satuan.
    $unitPurchasePrice = $isMetered ? ($purchasePrice / $unitDivisor) : $purchasePrice;
    $hpp = round($unitPurchasePrice + $shippingPerUnit, 2);

    // Tentukan kategori barang dan margin berdasarkan aturan toko.
    if ($isMetered) {
        $category = 'Eceran/Meteran';
        $margin = 2.5;
    } elseif ($hpp <= 5000) {
        $category = 'Barang Receh A';
        $margin = 2.0;
    } elseif ($hpp <= 20000) {
        $category = 'Barang Receh B';
        $margin = 1.0;
    } elseif ($hpp <= 70000) {
        $category = 'Barang Menengah';
        $margin = 0.5;
    } elseif ($hpp <= 200000) {
        $category = 'Barang Mahal';
        $margin = 0.25;
    } else {
        $category = 'Barang Sangat Mahal';
        $margin = 0.15;
    }

    // Harga kotor sebelum pembulatan psikologis.
    $grossPrice = $hpp + ($hpp * $margin);

    // Pembulatan ke atas agar kasir lebih mudah memberi kembalian.
    $rounding = ($isMetered || $grossPrice <= 10000) ? 1000 : 5000;
    $suggestedSellPrice = $grossPrice > 0 ? ceil($grossPrice / $rounding) * $rounding : 0;

    return [
        'hpp' => $hpp,
        'kategori_barang' => $category,
        'persentase_margin' => $margin,
        'harga_jual_saran' => (float) $suggestedSellPrice,
        'estimasi_keuntungan' => round($suggestedSellPrice - $hpp, 2),
        'harga_kotor' => round($grossPrice, 2),
        'pembulatan' => $rounding,
    ];
}

function normalizeInventoryPricingNumber(mixed $value): float {
    if (is_int($value) || is_float($value)) {
        return (float) $value;
    }

    $raw = trim((string) $value);
    if ($raw === '') {
        return 0;
    }

    if (preg_match('/^-?\d+$/', $raw)) {
        return (float) $raw;
    }

    $clean = preg_replace('/[^0-9,.-]/', '', $raw) ?? '';
    if ($clean === '') {
        return 0;
    }

    if (str_contains($clean, ',')) {
        $clean = str_replace('.', '', $clean);
        $clean = str_replace(',', '.', $clean);
    } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $clean)) {
        $clean = str_replace('.', '', $clean);
    }

    return (float) $clean;
}

/**
 * Ambil input harga dari payload API inventory.
 */
function calculateInventoryPriceSuggestionFromPayload(array $payload): array {
    $purchasePrice = normalizeInventoryPricingNumber($payload['buy_price'] ?? $payload['purchase_price'] ?? 0);
    $shippingPerUnit = normalizeInventoryPricingNumber($payload['shipping_cost'] ?? $payload['shipping_per_unit'] ?? 0);
    $priceMode = (string) ($payload['price_mode'] ?? $payload['item_type'] ?? 'unit');
    $unitDivisor = normalizeInventoryPricingNumber($payload['unit_divisor'] ?? $payload['content_quantity'] ?? 1);

    return calculateInventoryPriceSuggestion(
        $purchasePrice,
        $shippingPerUnit,
        $priceMode,
        $unitDivisor
    );
}
