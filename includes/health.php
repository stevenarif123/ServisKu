<?php
declare(strict_types=1);
require_once __DIR__.'/stock-availability.php';
require_once __DIR__.'/shifts.php';

final class ShopHealth {
    // Simpan status terakhir per jenis tugas. Tidak menyimpan pesan galat, jalur atau data pelanggan.
    public static function job(string $name,string $state): void {
        if (!in_array($name,['backup','cleanup','maintenance'],true) || !in_array($state,['running','ok','failed'],true)) {
            throw new InvalidArgumentException('Status pekerjaan tidak valid.');
        }
        set_setting('job_'.$name,json_encode(['state'=>$state,'time'=>time()],JSON_THROW_ON_ERROR));
    }
    public static function start(string $name): void {
        self::job($name,'running');
        register_shutdown_function(static function () use ($name) {
            try {
                $job=json_decode(get_setting('job_'.$name,''),true);
                if (($job['state']??'')==='running') self::job($name,'failed');
            } catch (Throwable $e) {
                error_log('Status tugas ServisKu tidak dapat disimpan.');
            }
        });
    }
    public static function summary(): array {
        $jobs=[];
        foreach (['backup'=>'Cadangan','cleanup'=>'Pembersihan draf','maintenance'=>'Pengingat'] as $key=>$label) {
            $record=json_decode(get_setting('job_'.$key,''),true);
            $state=$record['state']??'';
            $at=(int)($record['time']??0);
            $jobs[$label]=match ($state) {
                'failed'=>'Gagal',
                'running'=>time()-$at>3600?'Periksa proses':'Berjalan',
                'ok'=>time()-$at>86400?'Lewat 24 jam':'Berhasil',
                default=>'Belum tercatat',
            };
            if ($at) $jobs[$label].=' · '.date('d/m/Y H:i',$at);
        }
        StockAvailability::view(db());
        $conflicts=db_one("SELECT COUNT(*) n FROM servisku_free_stock f JOIN inventory i ON i.id=f.id
            LEFT JOIN (SELECT inventory_id,COUNT(*) n FROM serial_numbers WHERE status='tersedia' GROUP BY inventory_id) u
            ON u.inventory_id=f.id WHERE f.available<0 OR (i.has_serial=1 AND f.available<>COALESCE(u.n,0))")['n'];
        $queue=db_one("SELECT COUNT(*) n FROM wa_message_queue WHERE status IN ('pending','dispatching','queued','sending','uncertain','failed')")['n'];
        $variance=db_one("SELECT 1 FROM sqlite_master WHERE name='cash_shifts'")
            ? db_one('SELECT COUNT(*) n FROM cash_shifts WHERE reviewed_by IS NULL AND '.CashShift::HAS_DIFFERENCE)['n']
            : 'Perlu skema v7';
        $last=strtotime(get_setting('last_backup_at','')?:'')?:0;
        $backup=$last?date('d/m/Y H:i',$last):'Belum ada bukti';
        if ($last) {
            $backup.=str_starts_with(get_setting('last_backup_file',''),'servisku_set_')?' · set lengkap':' · hanya database';
            $backup.=get_setting('last_backup_integrity','')==='ok'?' · integritas OK':' · periksa integritas';
            if (time()-$last>86400) $backup.=' · lewat 24 jam';
        }
        return ['Cadangan terakhir'=>$backup,'Konflik stok atau SN'=>$conflicts,'Selisih kas terbuka'=>$variance,
            'Pesan tertunda atau bermasalah'=>$queue]+$jobs;
    }
}
