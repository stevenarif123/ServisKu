<?php
declare(strict_types=1);
require_once __DIR__.'/shifts.php';

// Halaman awal hanya membaca data. Setiap tindakan tetap melalui halaman dan API asalnya.
final class WorkQueue
{
    public static function build(string $mode, array $actor): array
    {
        $tables = array_flip(array_column(db_query("SELECT name FROM sqlite_master WHERE type='table'"), 'name'));
        $shift = isset($tables['cash_shifts']) ? db_one('SELECT id FROM cash_shifts WHERE closed_at IS NULL') : null;
        $admin = $mode === 'review';
        $tech = $mode === 'mine';
        $query = trim((string)($_GET['q'] ?? ''));
        $groups = $admin ? ['kas'=>'Kas','po'=>'PO','retur'=>'Koreksi','klaim'=>'Garansi']
            : ($tech ? ['cek'=>'Periksa','proses'=>'Kerjakan','tunggu'=>'Menunggu','uji'=>'Uji akhir']
                : ['bayar'=>'Bayar','estimasi'=>'Estimasi','serah'=>'Serahkan','lain'=>'Proses']);
        $group = isset($groups[$_GET['filter'] ?? '']) ? $_GET['filter'] : '';
        $rows = [];
        $counts = array_fill_keys(array_keys($groups), 0);
        if ($admin) {
            foreach (self::reviews($tables) as $item) {
                if ($query !== '' && stripos(implode(' ', [$item['code'],$item['title'],$item['sub'],$item['desc']]), $query) === false) continue;
                $counts[$item['group']]++;
                if (!$group || $group === $item['group']) $rows[] = $item;
            }
        } else {
            $est = isset($tables['service_estimates']);
            $sql = "SELECT s.id,s.service_number,s.device_brand,s.device_type,s.device_model,s.status,
                    s.priority,s.complaint,s.payment_status,s.paid_amount,s.dp_amount,s.discount,s.service_fee,
                    c.name customer, u.full_name technician,".
                    ($est ? "e.decision,e.schedule,e.total AS estimate,e.revision" :
                      "NULL decision,NULL schedule,NULL estimate,NULL revision")."
                    FROM services s JOIN customers c ON c.id=s.customer_id
                    LEFT JOIN users u ON u.id=s.technician_id ".
                    ($est ? "LEFT JOIN service_estimates e ON e.id=(SELECT id FROM service_estimates
                       WHERE service_id=s.id ORDER BY revision DESC LIMIT 1)" : '')."
                    WHERE s.deleted_at IS NULL AND s.status NOT IN ('diambil','batal')";
            $args = [];
            if ($tech) {
                $sql .= ' AND s.technician_id=?';
                $args[] = $actor['id'];
            }
            if ($query !== '') {
                $sql .= " AND instr(lower(s.service_number || ' ' || c.name || ' ' || s.device_type || ' ' ||
                  coalesce(s.device_brand,'') || ' ' || coalesce(s.device_model,'')),lower(?))>0";
                $args[] = $query;
            }
            $category = $tech
                ? "CASE WHEN status IN ('selesai','siap_diambil') THEN 'uji'
                  WHEN decision='pending' OR status='menunggu_part' THEN 'tunggu'
                  WHEN status='dikerjakan' THEN 'proses' ELSE 'cek' END"
                : "CASE WHEN decision='pending' THEN 'estimasi'
                  WHEN status='siap_diambil' AND payment_status='lunas' THEN 'serah'
                  WHEN status='siap_diambil' THEN 'bayar' ELSE 'lain' END";
            $base = "SELECT *, $category AS bucket FROM ($sql)";
            foreach (db_query("SELECT bucket, count(*) n FROM ($base) GROUP BY bucket", $args) as $n) {
                $counts[$n['bucket']] = (int)$n['n'];
            }
        }
        $total = $group ? $counts[$group] : array_sum($counts);
        $pages = max(1, (int)ceil($total / 20));
        $page = max(1, min($pages, (int)($_GET['page'] ?? 1)));
        $offset = ($page-1)*20;
        if ($admin) {
            $rows = array_slice($rows, $offset, 20);
        } else {
            $order = $tech ? "CASE WHEN status='siap_diambil' THEN 2 WHEN bucket='tunggu' THEN 1 ELSE 0 END"
                : "CASE bucket WHEN 'bayar' THEN 0 WHEN 'serah' THEN 1 WHEN 'estimasi' THEN 2 ELSE 3 END";
            $list = "SELECT *, (SELECT COALESCE(SUM(sell_price*quantity),0) FROM service_details
                WHERE service_id=t.id) parts FROM ($base) t";
            if ($group) {
                $list .= ' WHERE bucket=?';
                $args[] = $group;
            }
            $list .= " ORDER BY $order, priority='urgent' DESC, schedule IS NULL, schedule, id LIMIT 20 OFFSET $offset";
            foreach (db_query($list,$args) as $ticket) $rows[] = self::ticket($ticket,$tech,(bool)$shift);
        }
        return compact('admin','tech','shift','mode','query','groups','group','rows','counts','total','pages','page');
    }

    private static function ticket(array $s, bool $tech, bool $open): array
    {
        $id=(int)$s['id'];
        $title=trim($s['device_brand'].' '.$s['device_model']) ?: $s['device_type'];
        $code=$s['service_number'];
        $group=$s['bucket'];
        $sub=$s['customer'];
        $icon=strtolower($s['device_type'])==='laptop'?'laptop_mac':'smartphone';
        $desc=$s['complaint'];
        $status=getStatusLabel($s['status']);
        $link='workshop.php?id='.$id;
        $action='Buka pekerjaan';
        $tone='blue';
        $fields=['Teknisi'=>$s['technician'] ?: 'Belum ditugaskan','Target'=>$s['schedule'] ?: 'Belum ditetapkan'];
        $amount=$s['priority']==='urgent'?'Mendesak':'Normal';
        $label='Prioritas';
        $hint='Periksa kondisi dan riwayat perangkat di tiket.';
        if ($tech) {
            if ($s['decision']==='pending') $status='Tunggu persetujuan';
            if ($group==='tunggu') $tone='amber';
            if ($group==='cek') $action='Buka pemeriksaan';
            if ($group==='uji') $action='Lihat hasil uji';
        } elseif ($group==='estimasi') {
            $amount=formatRupiah($s['estimate']);
            $label='Estimasi v'.$s['revision'];
            $status='Persetujuan';
            $action='Catat keputusan';
            $hint='Cocokkan versi estimasi dan bukti persetujuan pelanggan.';
            $tone='amber';
        } elseif ($group==='serah' || $group==='bayar') {
            $total=max(0, $s['service_fee']+$s['parts']-$s['discount']);
            $paid=$group==='serah'?$s['paid_amount']:$s['dp_amount'];
            $fields['Tagihan saat ini']=formatRupiah($total);
            $fields['Sudah dibayar']=formatRupiah($paid);
            $amount=formatRupiah($group==='serah'?0:max(0,$total-$paid));
            $label='Sisa tagihan';
            $tone='green';
            if ($group==='serah') {
                $status='Lunas';
                $link='garansi.php?tab=pengambilan&handoff='.$id;
                $action='Serahkan unit';
                $hint='Verifikasi penerima, kelengkapan dan bukti pengambilan.';
            } else {
                $link=$open?'kasir.php?service_id='.$id:'giliran.php';
                $action=$open?'Periksa tagihan':'Buka giliran kas';
                $hint=$open?'Cek promo dan jumlah akhir di kasir sebelum menerima uang.':'Buka giliran sebelum menerima pembayaran.';
            }
        }
        return compact('id','code','group','title','sub','desc','status','icon','action','link','tone','fields','amount','label','hint');
    }

    private static function reviews(array $tables): Generator
    {
        if (isset($tables['cash_shifts'])) {
            foreach (db_query('SELECT s.*,u.full_name FROM cash_shifts s JOIN users u ON s.opened_by=u.id
                WHERE closed_at IS NOT NULL AND reviewed_by IS NULL AND '.CashShift::HAS_DIFFERENCE.' ORDER BY s.id') as $s) {
                $fields=['Tunai'=>formatRupiah($s['variance'])];
                foreach (json_decode($s['totals'],true) ?: [] as $line) {
                    if (!empty($line['variance'])) $fields[strtoupper($line['method'])]=formatRupiah($line['variance']);
                }
                $diff=array_filter($fields,fn($v)=>$v!==formatRupiah(0));
                yield ['group'=>'kas','code'=>'Kas #'.$s['id'],'title'=>'Selisih giliran','sub'=>$s['full_name'],
                    'desc'=>$s['reason'],'icon'=>'receipt_long','tone'=>'red','status'=>'Selisih','fields'=>$fields,
                    'amount'=>count($diff)>1?count($diff).' metode':reset($diff),'label'=>'Selisih',
                    'action'=>'Tinjau selisih','link'=>'giliran.php#shift-'.$s['id'],'hint'=>'Cocokkan bukti setiap metode secara terpisah.'];
            }
        }
        if (isset($tables['payment_corrections'])) {
            foreach (db_query("SELECT c.id,c.amount,c.method,c.reason,c.kind,u.full_name FROM payment_corrections c
                JOIN users u ON u.id=c.requested_by WHERE c.status='pending' ORDER BY c.id") as $r) {
                yield ['group'=>'retur','code'=>'Koreksi #'.$r['id'],'title'=>$r['kind']==='return'?'Retur barang':'Pengembalian DP',
                    'sub'=>$r['full_name'],'icon'=>'undo','tone'=>'amber','status'=>'Koreksi','desc'=>$r['reason'],
                    'fields'=>['Metode'=>strtoupper($r['method'])],'amount'=>formatRupiah($r['amount']),'label'=>'Diajukan',
                    'link'=>'koreksi.php#queue','action'=>'Periksa pengajuan','hint'=>'Cocokkan nomor pengajuan dengan nota dan bukti.'];
            }
        }
        if (isset($tables['warranty_claims'])) {
            foreach (db_query("SELECT w.id,w.service_id,w.reason,w.review,s.service_number,c.name FROM warranty_claims w
                JOIN services s ON s.id=w.service_id JOIN customers c ON s.customer_id=c.id
                WHERE w.decision='pending' AND s.deleted_at IS NULL ORDER BY w.id") as $r) {
                yield ['group'=>'klaim','code'=>'Klaim #'.$r['id'],'title'=>$r['service_number'],'sub'=>$r['name'],
                    'icon'=>'verified','tone'=>'blue','status'=>'Garansi','desc'=>$r['reason'],'fields'=>['Pemeriksaan'=>$r['review']],
                    'amount'=>'Klaim','label'=>'Garansi','link'=>'garansi.php?claim='.$r['service_id'],
                    'action'=>'Tinjau klaim','hint'=>'Periksa nomor seri dan ketentuan pada tiket asal.'];
            }
        }
        if (isset($tables['purchase_orders'])) {
            foreach (db_query("SELECT p.id,p.po_number,p.total,p.shipping_cost,p.notes,s.name FROM purchase_orders p
                JOIN suppliers s ON p.supplier_id=s.id WHERE p.status='draft'
                AND EXISTS(SELECT 1 FROM purchase_order_items i WHERE i.po_id=p.id) ORDER BY p.id") as $r) {
                yield ['group'=>'po','code'=>$r['po_number'],'title'=>'Pembelian stok','sub'=>$r['name'],
                    'icon'=>'inventory_2','tone'=>'amber','status'=>'Draf PO','desc'=>$r['notes'] ?: 'Draf pesanan untuk pemasok.',
                    'fields'=>['Ongkir'=>formatRupiah($r['shipping_cost'])],'amount'=>formatRupiah($r['total']),'label'=>'Total pesanan',
                    'link'=>'supplier.php?po_id='.$r['id'],'action'=>'Tinjau pembelian','hint'=>'Cek harga dan jumlah sebelum menyetujui pesanan.'];
            }
        }
    }
}
