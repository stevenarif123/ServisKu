<?php
declare(strict_types=1);

require_once __DIR__.'/checkout.php';

final class ServiceWorkflow
{
    private const NEXT = [
        'antrian'=>['dicek','batal'],
        'dicek'=>['menunggu_part','dikerjakan','batal'],
        'menunggu_part'=>['dicek','dikerjakan','batal'],
        'dikerjakan'=>['dicek','menunggu_part','batal'],
        'selesai'=>['dicek','dikerjakan','siap_diambil','batal'],
        'siap_diambil'=>['dicek','dikerjakan','diambil','batal'],
        'diambil'=>[], 'batal'=>[],
    ];

    public static function available(): bool
    {
        return (bool)db_one("SELECT 1 FROM sqlite_master WHERE type='table' AND name='service_estimates'");
    }

    public static function detail(int $id): array
    {
        if (!self::available()) return ['estimates'=>[],'checks'=>[],'next'=>[]];
        $service = db_one("SELECT status FROM services WHERE id=?",[$id]);
        $estimates = db_query("SELECT e.*,a.full_name AS author,b.full_name AS reviewer
            FROM service_estimates e JOIN users a ON e.created_by=a.id LEFT JOIN users b ON e.decided_by=b.id
            WHERE service_id=? ORDER BY revision DESC",[$id]);
        foreach ($estimates as &$e) $e['parts'] = json_decode($e['parts'],true);
        $checks = db_query("SELECT c.*,u.full_name AS technician FROM service_checks c JOIN users u ON u.id=c.checked_by
            WHERE service_id=? ORDER BY c.id DESC",[$id]);
        return ['estimates'=>$estimates,'checks'=>$checks,'next'=>self::NEXT[$service['status']] ?? []];
    }

    private static function latest(int $id): ?array
    {
        if (!self::available()) throw new DomainException('Alur servis memerlukan skema v6. Hubungi admin.');
        return db_one('SELECT * FROM service_estimates WHERE service_id=? ORDER BY revision DESC LIMIT 1',[$id]);
    }

    public static function technician(array $s): void
    {
        if (currentRole()==='admin') return;
        if (currentRole()!=='teknisi' || (int)$s['technician_id']!==(int)currentUser()['id']) {
            throw new DomainException('Gunakan akun teknisi yang ditugaskan atau admin.');
        }
    }

    // Dipanggil di dalam transaksi tulis setelah mengunci nota. Diskon tidak menutupi kenaikan biaya.
    public static function verify(int $id, int $fee): array
    {
        $estimate = self::latest($id);
        if (!$estimate || $estimate['decision']!=='approved') {
            throw new DomainException('Estimasi terbaru belum disetujui pelanggan.');
        }
        if ($fee>$estimate['fee']) throw new DomainException('Kenaikan biaya jasa memerlukan persetujuan estimasi baru.');
        $authorized = array_column(json_decode($estimate['parts'],true,512,JSON_THROW_ON_ERROR),null,'inventory_id');
        $actual = db_query("SELECT inventory_id,SUM(quantity) qty,MAX(sell_price) price FROM service_details
            WHERE service_id=? AND is_promo_item=0 GROUP BY inventory_id",[$id]);
        foreach ($actual as $line) {
            $part = $authorized[$line['inventory_id']] ?? null;
            if (!$part || $line['qty']>$part['quantity'] || $line['price']>$part['price']) {
                throw new DomainException('Part, jumlah atau harga di luar persetujuan. Ajukan revisi estimasi.');
            }
        }
        return $estimate;
    }

    public static function transition(array $s,string $next): void
    {
        $id=(int)$s['id'];
        if (!in_array($next,self::NEXT[$s['status']] ?? [],true)) {
            throw new DomainException('Urutan status tidak diizinkan. Selesaikan pemeriksaan akhir melalui detail servis.');
        }
        if (in_array($next,['dicek','menunggu_part','dikerjakan'],true)) self::technician($s);
        if (in_array($next,['menunggu_part','dikerjakan','siap_diambil'],true)) self::verify($id,(int)$s['service_fee']);
        if (in_array($next,['siap_diambil','diambil'],true) && !in_array(currentRole(),['admin','kasir'],true)) {
            throw new DomainException('Konfirmasi kesiapan atau penyerahan melalui kasir.');
        }
        if ($next==='siap_diambil') {
            $changed = db_exec("UPDATE service_checks SET ready_at=CURRENT_TIMESTAMP
                WHERE id=(SELECT MAX(id) FROM service_checks WHERE service_id=?) AND outcome='pass'
                AND estimate_id=(SELECT MAX(id) FROM service_estimates WHERE service_id=?)",[$id,$id]);
            if (!$changed) throw new DomainException('Pemeriksaan akhir harus lulus pada estimasi terbaru.');
        }
        if ($next==='diambil' && !db_one("SELECT 1 FROM service_checks WHERE service_id=? AND outcome='pass'
            AND ready_at IS NOT NULL AND id=(SELECT MAX(id) FROM service_checks WHERE service_id=?)",[$id,$id])) {
            throw new DomainException('Bukti pemeriksaan dan kesiapan belum lengkap.');
        }
    }

    private static function field(array $data,string $key,string $label): string
    {
        $value=$data[$key] ?? null;
        if (!is_string($value) || trim($value)==='' || strlen($value)>2000) throw new DomainException("Periksa $label.");
        return trim($value);
    }

    // Pemanggil memegang kunci versi servis sampai catatan dan audit selesai tersimpan.
    public static function record(array $s,string $action,array $data): array
    {
        $id=(int)$s['id'];
        $actor=currentUser()['id'];
        $last=self::latest($id);
        if (in_array($s['status'],['batal','diambil','siap_diambil'],true)) throw new DomainException('Servis sudah ditutup atau siap diserahkan.');
        if (($data['version'] ?? null)!==(int)$s['version']) throw new DomainException('Versi tiket berubah. Buka ulang detail.');
        if ($action==='estimate') {
            self::technician($s);
            if (!in_array($s['status'],['dicek','menunggu_part','dikerjakan'],true)) throw new DomainException('Mulai dari status Sedang Dicek.');
            if ($s['payment_status']!=='belum_bayar' && $last) throw new DomainException('Biaya terkunci setelah pembayaran. Selesaikan koreksi dahulu.');
            $diagnosis=self::field($data,'diagnosis','diagnosis');
            $date=self::field($data,'schedule','jadwal tindak lanjut');
            $day=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$day || $day->format('Y-m-d')!==$date) throw new DomainException('Jadwal tidak valid.');
            $fee=Checkout::amount($data['fee'] ?? null);
            $total=$fee;
            $parts=[];
            if (!is_array($data['parts'] ?? null)) throw new DomainException('Rincian part tidak valid.');
            foreach ($data['parts'] as $p) {
                $item=Checkout::amount($p['inventory_id'] ?? null);
                $qty=Checkout::amount($p['quantity'] ?? null);
                $row=db_one('SELECT name,sell_price FROM inventory WHERE is_active=1 AND id=?',[$item]);
                if (!$row || !$qty || isset($parts[$item])) throw new DomainException('Periksa barang, jumlah dan duplikat part.');
                $price=Checkout::amount($row['sell_price']);
                if ($price!==Checkout::amount($p['price'] ?? null)) throw new DomainException('Harga barang berubah. Cari ulang part.');
                $parts[$item]=['inventory_id'=>$item,'quantity'=>$qty,'price'=>$price,'name'=>$row['name']];
                $total=Checkout::amount($total+$qty*$price);
            }
            $rev=($last['revision'] ?? 0)+1;
            if ($last && $last['decision']==='pending') db_exec("UPDATE service_estimates SET decision='revised' WHERE id=?",[$last['id']]);
            $event=db_insert('service_estimates',['service_id'=>$id,'revision'=>$rev,'diagnosis'=>$diagnosis,'fee'=>$fee,
                'parts'=>json_encode(array_values($parts),JSON_THROW_ON_ERROR),'total'=>$total,'schedule'=>$date,'created_by'=>$actor]);
            db_update('services',['estimated_cost'=>$total,'status'=>'dicek'],'id=?',[$id]);
            $message="Estimasi v$rev · ".formatRupiah($total)." · Jadwal $date";
        } elseif ($action==='decision') {
            if (!in_array(currentRole(),['admin','kasir'],true)) throw new DomainException('Keputusan pelanggan dicatat oleh kasir atau admin.');
            $choice=$data['decision'] ?? '';
            $channel=$data['channel'] ?? '';
            if (!$last || $last['decision']!=='pending' || ($data['estimate_id'] ?? null)!==$last['id']
                || !in_array($choice,['approved','rejected'],true) || !in_array($channel,['loket','telepon','whatsapp','email'],true)) {
                throw new DomainException('Periksa versi, keputusan dan kanal persetujuan.');
            }
            $evidence=self::field($data,'evidence','nomor bukti atau catatan persetujuan');
            $event=$last['id'];
            db_exec("UPDATE service_estimates SET decision=?,channel=?,evidence=?,decided_by=?,decided_at=CURRENT_TIMESTAMP WHERE id=?",
                [$choice,$channel,$evidence,$actor,$event]);
            if ($choice==='approved') {
                if ($s['payment_status']==='belum_bayar') {
                    $amount=max(0,$last['fee']+$s['total_parts_cost']-$s['discount']);
                    db_update('services',['service_fee'=>$last['fee'],'total_bill'=>$amount],'id=?',[$id]);
                }
            }
            $message='Estimasi v'.$last['revision'].($choice==='approved'?' disetujui':' ditolak').' via '.$channel;
        } else {
            self::technician($s);
            if ($s['status']!=='dikerjakan') throw new DomainException('Pemeriksaan akhir hanya untuk status Dikerjakan.');
            $estimate=self::verify($id,(int)$s['service_fee']);
            $result=$data['outcome'] ?? null;
            if (!in_array($result,['pass','fail'],true)) throw new DomainException('Pilih hasil pemeriksaan.');
            $pass=$result==='pass';
            if ($pass && db_one("SELECT 1 FROM service_details WHERE service_id=? AND is_promo_item=0 AND stock_state='dipesan'",[$id])) {
                throw new DomainException('Pasang atau lepas reservasi part sebelum menyatakan lulus.');
            }
            $notes=self::field($data,'notes','hasil uji dan alasan');
            $event=db_insert('service_checks',['service_id'=>$id,'estimate_id'=>$estimate['id'],'outcome'=>$result,'notes'=>$notes,
                'accessories'=>self::field($data,'accessories','kelengkapan unit'),'checked_by'=>$actor]);
            db_update('services',['status'=>$pass?'selesai':'dikerjakan','completed_at'=>$pass?date('Y-m-d H:i:s'):null],'id=?',[$id]);
            $message='Pemeriksaan akhir '.($pass?'lulus':'gagal, kembali dikerjakan').' · '.$notes;
        }
        db_insert('service_logs',['service_id'=>$id,'type'=>$action,'message'=>$message,'user_id'=>$actor]);
        logAudit('update','services',$id,null,['status'=>$action,'reference_id'=>$event]);
        return ['id'=>$event,'message'=>$message];
    }

    public static function waiting(int $days): array
    {
        if (!self::available()) return [];
        return db_query("SELECT s.service_number,s.device_brand,s.device_model,c.name,c.phone,h.ready_at,
            CAST(julianday('now')-julianday(h.ready_at) AS INTEGER) AS age
            FROM services s JOIN customers c ON c.id=s.customer_id
            JOIN service_checks h ON h.id=(SELECT MAX(id) FROM service_checks WHERE service_id=s.id)
            WHERE s.deleted_at IS NULL AND s.status='siap_diambil' AND h.outcome='pass'
            AND h.ready_at IS NOT NULL AND julianday('now')-julianday(h.ready_at)>=CAST(? AS INTEGER)
            ORDER BY h.ready_at",[$days]);
    }
}
