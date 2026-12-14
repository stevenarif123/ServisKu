<?php
declare(strict_types=1);

// Ringkasan, rincian dan CSV dibangun dari kejadian yang sama, pada satu snapshot SQLite.
final class ShopReport
{
    public readonly string $period;
    public array $months = [];
    public array $rows = [];
    public array $methods = [];
    public array $technicians = [];
    public array $summary;
    public array $outstanding;
    public array $suppliers = [];
    public int $legacy = 0;
    private array $tables;
    private DateTimeZone $zone;
    private const MONEY = ['tendered','received','change_amount','refunded','net','revenue','hpp','expense',
        'inventory_receipt','supplier_payment','gross_profit','operating_profit'];

    public static function month(string $period): DateTimeImmutable
    {
        if (!preg_match('/^[1-9][0-9]{3}-(0[1-9]|1[0-2])$/D', $period)) {
            throw new DomainException('Periode harus berupa tahun dan bulan yang valid.');
        }
        return new DateTimeImmutable($period.'-01 00:00:00', new DateTimeZone(SHOP_TIMEZONE));
    }

    public static function day(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone(SHOP_TIMEZONE));
        if (!$date || $date->format('Y-m-d') !== $value) throw new DomainException('Tanggal tidak valid.');
        return $date;
    }

    public function __construct(string $period, int $length = 1, ?string $from = null, ?string $to = null, bool $details = true)
    {
        $this->period = $period;
        $month = self::month($period);
        $this->zone = $month->getTimezone();
        $start = $from !== null ? self::day($from) : $month->modify('-'.(max(1,min(24,$length))-1).' months');
        $end = $to !== null ? self::day($to)->modify('+1 day') : $month->modify('+1 month');
        if ($end <= $start || $start->modify('+2 years') < $end) throw new DomainException('Rentang laporan tidak valid atau melebihi dua tahun.');
        $empty = array_fill_keys(self::MONEY, 0) + ['jumlah_servis'=>0,'jumlah_retail'=>0,'pendapatan_servis'=>0,
            'pendapatan_retail'=>0, 'hpp_servis'=>0,'hpp_retail'=>0,'received_service'=>0,'received_retail'=>0,'count'=>0];
        for ($d=$start->modify('first day of this month'); $d < $end; $d=$d->modify('+1 month')) {
            $key = $d->format('Y-m');
            $this->months[$key] = ['month'=>$key] + $empty;
        }
        $db = db();
        $own = !$db->inTransaction();
        if ($own) $db->beginTransaction();
        try {
            $this->tables = array_flip(array_column(db_query("SELECT name FROM sqlite_master WHERE type='table'"), 'name'));
            foreach ($this->events($start,$end) as $event) {
                $key = substr($event['paid_at'],0,7);
                if (!isset($this->months[$key])) continue;
                $this->add($event, $this->months[$key], $details && ($key === $period || $from !== null || $to !== null));
            }
            foreach ($this->months as &$m) {
                $m['total_pendapatan'] = $m['revenue'];
                $m['laba_bersih'] = $m['operating_profit'];
                $m['pengeluaran'] = $m['expense'];
                $m['margin_pct'] = self::margin($m['operating_profit'], $m['revenue']);
            }
            unset($m);
            $this->summary = $this->months[$period] ?? $empty;
            $this->outstanding = db_one("SELECT COUNT(*) AS count, COALESCE(SUM(due),0) AS total FROM (
                SELECT total_bill-dp_amount AS due FROM services WHERE deleted_at IS NULL
                    AND payment_status IN ('belum_bayar','dp') AND status NOT IN ('batal','diambil')
                UNION ALL SELECT grand_total-paid_total FROM sales_transactions
                    WHERE payment_status='dp' AND status<>'voided') WHERE due>0");
            if ($details) $this->finishDetails($month);
        } finally {
            if ($own) $db->rollBack();
        }
    }

    public static function margin(int|float $profit, int|float $sales): float
    {
        return $sales > 0 ? round(100 * $profit / $sales, 1) : 0;
    }

    private function select(string $sql, array $params, bool $utc = true): Generator
    {
        $q = db()->prepare($sql);
        $q->execute($params);
        while ($row = $q->fetch()) {
            if ($utc) {
                $row['paid_at'] = (new DateTimeImmutable($row['paid_at'],new DateTimeZone('UTC')))
                    ->setTimezone($this->zone)->format('Y-m-d H:i:s');
            }
            $row['legacy'] = !$utc;
            yield $row;
        }
    }

    private function events(DateTimeImmutable $start, DateTimeImmutable $end): Generator
    {
        $utc = new DateTimeZone('UTC');
        $bounds = [$start->setTimezone($utc)->format('Y-m-d H:i:s'),$end->setTimezone($utc)->format('Y-m-d H:i:s')];
        $local = [$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s')];
        // Satu baris untuk tiap pembayaran. HPP dari harga beli tersimpan hanya diakui saat lunas.
        foreach (['service','retail'] as $channel) {
            $service = $channel === 'service';
            $table = $service ? 'services' : 'sales_transactions';
            $fk = $service ? 'service_id' : 'sale_id';
            $source = $service ? 'service' : 'sale';
            $parts = $service ? 'service_details' : 'sales_items';
            $number = $service ? 'service_number' : 'sale_number';
            $bill = $service ? 'total_bill' : 'grand_total';
            $tech = $service ? 's.technician_id' : 'NULL';
            $cost = $service ? 'COALESCE(NULLIF(d.buy_price,0),d.cost_price,0)' : 'd.buy_price';
            $fallback = $service ? 's.total_parts_modal' : '0';
            $hpp = "COALESCE((SELECT SUM(d.quantity*$cost) FROM $parts d WHERE d.$fk=s.id),$fallback,0)";
            $movements = "(SELECT GROUP_CONCAT(t.id) FROM stock_transactions t WHERE t.reference_type='$source'
                AND t.reference_id=s.id AND t.type='keluar')";
            $fields = "'$channel' AS channel,s.id AS source_id,s.$number AS number,s.$bill AS total_bill,
                COALESCE(c.name,'Pelanggan Umum') AS customer_name,$tech AS technician_id,u.full_name AS technician_name";
            $join = "LEFT JOIN customers c ON c.id=s.customer_id LEFT JOIN users u ON u.id=$tech";
            $legacy = '';
            if (isset($this->tables['payment_journal'])) {
                yield from $this->select("SELECT $fields,j.id AS event_id,j.created_at AS paid_at,j.method AS payment_method,
                    j.payment_status AS kind,j.received,j.tendered,j.change_amount,j.finance_log_id,a.full_name AS user_name,
                    CASE WHEN j.payment_status='lunas' THEN s.$bill ELSE 0 END AS revenue,
                    CASE WHEN j.payment_status='lunas' THEN $hpp ELSE 0 END AS hpp,
                    CASE WHEN j.payment_status='lunas' THEN $movements END AS stock_ids
                    FROM payment_journal j JOIN $table s ON s.id=j.$fk $join
                    LEFT JOIN users a ON a.id=j.received_by
                    WHERE j.created_at>=? AND j.created_at<?", $bounds);
                $legacy = "AND NOT EXISTS(SELECT 1 FROM payment_journal j WHERE j.$fk=s.id)";
            }
            // Nota sebelum jurnal tetap tampil pada tanggal tersimpan. Jangan menebak tanggal tiap cicilan.
            yield from $this->select("SELECT $fields,s.id AS event_id,s.paid_at,s.payment_method,'lunas' AS kind,
                s.$bill AS revenue,$hpp AS hpp,$movements AS stock_ids
                FROM $table s $join WHERE s.payment_status='lunas' AND s.paid_at>=? AND s.paid_at<? $legacy", $local, false);
            if (isset($this->tables['payment_corrections'])) {
                yield from $this->select("SELECT $fields,k.id AS event_id,k.decided_at AS paid_at,k.method AS payment_method,
                    k.kind,k.amount AS refunded,k.finance_log_id,a.full_name AS user_name,k.disposition,
                    CASE WHEN k.kind='return' THEN -k.amount ELSE 0 END AS revenue,
                    CASE WHEN k.kind='return' AND k.disposition='tersedia' THEN -k.quantity*($cost) ELSE 0 END AS hpp,
                    (SELECT GROUP_CONCAT(t.id) FROM stock_transactions t WHERE t.reference_type='correction'
                        AND t.reference_id=k.id) AS stock_ids
                    FROM payment_corrections k JOIN $table s ON s.id=k.$fk $join
                    LEFT JOIN $parts d ON d.$fk=s.id AND d.id=k.line_id LEFT JOIN users a ON a.id=k.decided_by
                    WHERE k.status='approved' AND k.decided_at>=? AND k.decided_at<?", $bounds);
            }
        }

        $base = "SELECT f.id AS event_id,f.id AS finance_log_id,f.description,f.amount,u.full_name AS user_name";
        $join = "FROM finance_logs f JOIN users u ON u.id=f.user_id";
        $legacy = '';
        if (isset($this->tables['finance_events'])) {
            yield from $this->select("$base,f.type AS kind,e.method AS payment_method,e.recorded_at AS paid_at,
                p.po_number AS number,e.po_id AS source_id,
                (SELECT GROUP_CONCAT(m.movement_id) FROM finance_stock_movements m
                    WHERE m.finance_log_id=f.id) AS stock_ids
                $join JOIN finance_events e ON e.finance_log_id=f.id LEFT JOIN purchase_orders p ON p.id=e.po_id
                WHERE e.recorded_at>=? AND e.recorded_at<?", $bounds);
            $legacy = 'AND NOT EXISTS (SELECT 1 FROM finance_events e WHERE e.finance_log_id=f.id)';
        }
        yield from $this->select("$base,f.created_at AS paid_at,
            CASE WHEN f.description LIKE 'Penerimaan PO #%' THEN 'persediaan' ELSE 'pengeluaran' END AS kind
            $join WHERE f.type='pengeluaran' AND f.created_at>=? AND f.created_at<? $legacy", $local, false);
    }

    private function add(array $row, array &$month, bool $details): void
    {
        $kind = $row['kind'];
        $row += array_fill_keys(self::MONEY,0) + ['channel'=>'operasional','payment_method'=>null,'number'=>null,
            'source_id'=>null,'finance_log_id'=>null,'stock_ids'=>null,'description'=>'','user_name'=>'','customer_name'=>'',
            'technician_id'=>null,'technician_name'=>null,'total_bill'=>0];
        $channel = $row['channel'];
        if ($channel === 'operasional') {
            $field = match ($kind) {
                'pengeluaran'=>'expense','persediaan'=>'inventory_receipt','bayar_pemasok'=>'supplier_payment',
                default=>throw new DomainException('Jenis catatan keuangan belum dikenali.'),
            };
            $row[$field] = $row['amount'];
        } else {
            if ($kind === 'lunas') {
                $month[$channel === 'service' ? 'jumlah_servis' : 'jumlah_retail']++;
                $month['count']++;
            }
            $suffix = $channel === 'service' ? 'servis' : 'retail';
            $month['pendapatan_'.$suffix] += $row['revenue'];
            $month['hpp_'.$suffix] += $row['hpp'];
            $month['received_'.$channel] += $row['received'];
        }
        $row['net'] = $row['received'] - $row['refunded'];
        $row['gross_profit'] = $row['revenue'] - $row['hpp'];
        $row['operating_profit'] = $row['gross_profit'] - $row['expense'];
        foreach (self::MONEY as $key) $month[$key] += $row[$key];
        if (!$details) return;
        if ($row['legacy']) $this->legacy++;
        $row['id'] = $row['source_id'] ?? $row['event_id'];
        $row['service_number'] = $row['number'];
        $row['paid_amount'] = $row['received'];
        $row['created_at'] = $row['paid_at'];
        $row['payment_status'] = $kind;
        $row['profit'] = $row['gross_profit'];
        $row['margin_pct'] = self::margin($row['profit'],$row['revenue']);
        $this->rows[] = $row;
        if ($channel !== 'operasional' && !$row['legacy']) {
            $key = $channel.'|'.$row['payment_method'];
            $this->methods[$key] ??= ['channel'=>$channel,'payment_method'=>$row['payment_method'],
                'jumlah'=>0,'total'=>0,'received'=>0,'refunded'=>0,'change_amount'=>0,'tendered'=>0];
            $this->methods[$key]['jumlah']++;
            $this->methods[$key]['total'] += $row['net'];
            foreach (['received','refunded','change_amount','tendered'] as $field) $this->methods[$key][$field] += $row[$field];
        }
    }

    private function finishDetails(DateTimeImmutable $month): void
    {
        usort($this->rows, static fn($a,$b)=>[$b['paid_at'],$b['event_id']] <=> [$a['paid_at'],$a['event_id']]);
        $this->methods = array_values($this->methods);
        $techs = db_query("SELECT u.id,u.full_name,COUNT(s.id) AS total_services,
            ROUND(COALESCE(AVG(julianday(s.completed_at)-julianday(s.created_at)),0),1) AS avg_days_to_complete
            FROM users u LEFT JOIN services s ON s.technician_id=u.id AND s.deleted_at IS NULL
                AND s.created_at>=? AND s.created_at<? WHERE u.role='teknisi' GROUP BY u.id",
            [$month->format('Y-m-d'), $month->modify('+1 month')->format('Y-m-d')]);
        foreach ($techs as $t) $this->technicians[$t['id']] = $t + ['completed'=>0,'revenue'=>0,'hpp'=>0,'profit'=>0];
        foreach ($this->rows as $r) {
            $id = $r['technician_id'];
            if (!$id || !isset($this->technicians[$id])) continue;
            $this->technicians[$id]['completed'] += (int)($r['kind'] === 'lunas');
            foreach (['revenue','hpp','profit'] as $field) $this->technicians[$id][$field] += $r[$field];
        }
        usort($this->technicians, static fn($a,$b)=>$b['revenue'] <=> $a['revenue']);
        if (isset($this->tables['finance_events'])) {
            $this->suppliers = db_query("SELECT p.id,p.po_number,s.name,
                SUM(CASE WHEN f.type='persediaan' THEN f.amount ELSE -f.amount END) AS balance
                FROM finance_events e JOIN finance_logs f ON f.id=e.finance_log_id
                JOIN purchase_orders p ON p.id=e.po_id JOIN suppliers s ON s.id=p.supplier_id
                GROUP BY p.id HAVING balance>0 ORDER BY p.id DESC");
        }
    }

    public function overview(): array
    {
        $m = $this->summary;
        return $m + ['period'=>$this->period,'timezone'=>SHOP_TIMEZONE,'pendapatan'=>$m['revenue'],
            'margin_persen'=>$m['margin_pct'],'outstanding'=>$this->outstanding,'trend'=>array_values($this->months),
            'top_technicians'=>array_slice($this->technicians,0,5),'pay_methods'=>$this->methods,'legacy'=>$this->legacy];
    }

    public function transactions(string $search = '', string $status = '', string $channel = ''): array
    {
        return array_values(array_filter($this->rows, static function ($row) use ($search,$status,$channel) {
            return $row['channel'] !== 'operasional' && (!$channel || $row['channel']===$channel)
                && (!$status || $row['kind']===$status)
                && (!$search || stripos($row['number'].' '.$row['customer_name'],$search)!==false);
        }));
    }

    public function profit(): array
    {
        $lines = array_values(array_filter($this->transactions(),static fn($r)=>in_array($r['kind'],['lunas','return'],true)));
        $m = $this->summary;
        return ['period'=>$this->period,'rows'=>$lines,
            'services'=>array_values(array_filter($lines,static fn($r)=>$r['channel']==='service')),
            'summary'=>['total_revenue'=>$m['revenue'],'total_hpp'=>$m['hpp'],'total_profit'=>$m['gross_profit'],
                'avg_margin_pct'=>self::margin($m['gross_profit'],$m['revenue']),'service_count'=>$m['jumlah_servis']],
            'retail'=>['revenue'=>$m['pendapatan_retail'],'hpp'=>$m['hpp_retail'],'profit'=>$m['pendapatan_retail']-$m['hpp_retail']],
            'overall_margin_pct'=>self::margin($m['gross_profit'],$m['revenue'])];
    }
}
