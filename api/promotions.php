<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

enforce_role(['admin', 'manajer']);

$action = $_GET['action'] ?? '';

if ($action === 'list') {
    // only get active ones for Kasir, or all for admin
    $onlyActive = $_GET['active_only'] ?? false;
    
    $sql = "SELECT p.*, i.name as reward_item_name
            FROM promotions p 
            LEFT JOIN inventory i ON p.reward_item_id = i.id";
            
    if ($onlyActive) {
        $sql .= " WHERE p.is_active = 1";
    }
    
    $promos = db_query($sql);
    echo json_encode(['success' => true, 'data' => $promos]);
    exit;
}

if ($action === 'create') {
    $name = $_POST['name'] ?? '';
    $type = $_POST['type'] ?? '';
    $min_spend = $_POST['min_spend'] ?? 0;
    $reward_item_id = !empty($_POST['reward_item_id']) ? $_POST['reward_item_id'] : null;
    $reward_value = $_POST['reward_value'] ?? 0;
    $start_date = $_POST['start_date'] ?? null;
    $end_date = $_POST['end_date'] ?? null;
    $is_active = $_POST['is_active'] ?? 1;

    if (!$name || !$type) {
        echo json_encode(['success' => false, 'message' => 'Nama dan Tipe wajib diisi']);
        exit;
    }

    $id = db_insert('promotions', [
        'name' => $name,
        'type' => $type,
        'min_spend' => $min_spend,
        'reward_item_id' => $reward_item_id,
        'reward_value' => $reward_value,
        'start_date' => $start_date,
        'end_date' => $end_date,
        'is_active' => $is_active
    ]);

    echo json_encode(['success' => true, 'id' => $id]);
    exit;
}

if ($action === 'update') {
    $id = $_POST['id'] ?? 0;
    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'ID wajib diisi']);
        exit;
    }

    $data = [
        'name' => $_POST['name'] ?? '',
        'type' => $_POST['type'] ?? '',
        'min_spend' => $_POST['min_spend'] ?? 0,
        'reward_item_id' => !empty($_POST['reward_item_id']) ? $_POST['reward_item_id'] : null,
        'reward_value' => $_POST['reward_value'] ?? 0,
        'start_date' => $_POST['start_date'] ?? null,
        'end_date' => $_POST['end_date'] ?? null,
        'is_active' => $_POST['is_active'] ?? 1
    ];

    db_update('promotions', $data, 'id = ?', [$id]);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'delete') {
    $id = $_POST['id'] ?? 0;
    if (!$id) {
        echo json_encode(['success' => false, 'message' => 'ID wajib diisi']);
        exit;
    }

    db_delete('promotions', 'id = ?', [$id]);
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'evaluate' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    // Digunakan oleh Kasir untuk mengecek promo apa yang sesuai dengan keranjang saat ini
    // Dibatasi hanya satu promo berdasarkan nilai keranjang
    $total = (float) ($_POST['total'] ?? 0);
    
    // Ambil promo yang sedang aktif
    // Asumsi: Promo terbaru atau dengan min_spend tertinggi diprioritaskan
    $date = date('Y-m-d');
    $sql = "SELECT * FROM promotions 
            WHERE is_active = 1 
            AND (start_date IS NULL OR start_date <= ?)
            AND (end_date IS NULL OR end_date >= ?)
            ORDER BY min_spend DESC";
            
    $promos = db_query($sql, [$date, $date]);
    
    $bestPromo = null;
    foreach ($promos as $promo) {
        if ($total >= (float)$promo['min_spend']) {
            $bestPromo = $promo;
            break; 
        }
    }
    
    if ($bestPromo) {
        // Jika reward berupa free_item, kirim juga info inventory
        if ($bestPromo['type'] === 'free_item' && $bestPromo['reward_item_id']) {
            $item = db_one("SELECT * FROM inventory WHERE id = ?", [$bestPromo['reward_item_id']]);
            if ($item) {
                $bestPromo['reward_item_details'] = $item;
            }
        }
        echo json_encode(['success' => true, 'promo' => $bestPromo]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Tidak ada promo yang memenuhi kriteria']);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Action tidak dikenali']);
