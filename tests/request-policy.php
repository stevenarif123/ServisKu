<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/includes/request-policy.php';

function verifyCondition(bool $ok, string $label): void
{
    if (!$ok) {
        fwrite(STDERR, "GAGAL  {$label}\n");
        exit(1);
    }
    echo "LULUS  {$label}\n";
}

foreach (['admin', 'kasir', 'teknisi'] as $role) {
    $session = ['user_id' => 1, 'role' => 'admin', 'must_change_password' => 0];
    $account = ['id' => 1, 'is_active' => 1, 'role' => $role, 'must_change_password' => 1];
    verifyCondition(ServisKuPolicy::refreshSession($session, $account)
        && $session['role'] === $role && $session['must_change_password'] === 1,
        "Peran dan reset tersinkron untuk {$role}");

    $account['must_change_password'] = 0;
    verifyCondition(ServisKuPolicy::refreshSession($session, $account)
        && $session['must_change_password'] === 0,
        "Sesi {$role} bebas dari pengalihan setelah pembaruan");

    $account['is_active'] = 0;
    verifyCondition(!ServisKuPolicy::refreshSession($session, $account) && $session === [],
        "Sesi {$role} yang dinonaktifkan ditolak");
}

$session = ['user_id' => 2];
verifyCondition(!ServisKuPolicy::refreshSession($session, null) && !$session, 'Akun tidak ditemukan');
$session = ['user_id' => 2];
verifyCondition(!ServisKuPolicy::refreshSession($session, ['id'=>2, 'is_active'=>1, 'role'=>'lain']),
    'Peran tidak terdaftar');
verifyCondition(ServisKuPolicy::allowDuringReset('/ServisKu/pengaturan.php?force_change_password=1', 'GET', null),
    'Halaman ganti sandi dapat dibuka');
verifyCondition(ServisKuPolicy::allowDuringReset('/api/users.php?action=change_password', 'POST', 'change_password'),
    'Aksi ganti sandi diizinkan');
verifyCondition(!ServisKuPolicy::allowDuringReset('/ServisKu/api/users.php', 'POST', 'reset_password')
    && !ServisKuPolicy::allowDuringReset('/ServisKu/api/users.php', 'GET', 'change_password')
    && !ServisKuPolicy::allowDuringReset('/ServisKu/pengaturan.php', 'POST', null)
    && !ServisKuPolicy::allowDuringReset('/index.php', 'GET', null),
    'Tindakan lain ditunda selama reset');

$payload = [
    'user_id' => 1, 'role' => 'kasir', 'status' => 'siap_diambil',
    'amount' => 80000, 'service_number' => 'SRV-20261212-001',
    'password' => 'contoh', 'device_password' => '0000', 'wa_gateway_token' => 'uji',
    'signature' => 'contoh.png', 'phone' => '000', 'photos' => ['bukti.jpg'],
    'full_name' => 'Contoh', 'data' => ['secret' => 'uji'], 'message' => 'pesan',
    'type' => ['nested'], 'stock' => 'bukan angka',
];
$visible = ServisKuPolicy::auditFields($payload);
ksort($visible);
verifyCondition($visible === [
    'amount' => 80000, 'role' => 'kasir', 'service_number' => 'SRV-20261212-001',
    'status' => 'siap_diambil', 'user_id' => 1,
], 'Audit hanya berisi atribut bisnis yang diperbolehkan');
verifyCondition(ServisKuPolicy::auditFields('catatan bebas') === [], 'Teks bebas tidak masuk log audit');
