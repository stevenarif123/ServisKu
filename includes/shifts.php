<?php
declare(strict_types=1);

// Satu laci bersama per toko. ID jurnal dan ID pengeluaran naik monoton walau waktu sama.
final class CashShift {
    // variance pada tabel tetap khusus uang fisik. Baris lama belum punya selisih nontunai.
    public const HAS_DIFFERENCE = "(variance <> 0 OR EXISTS (
        SELECT 1 FROM json_each(totals) AS detail
        WHERE json_extract(detail.value, '$.variance') <> 0
    ))";

    public static function summary(array $shift): array {
        $rows=db_query("SELECT method,SUM(incoming) incoming,SUM(expense) expense,SUM(refund) refund FROM (
            SELECT method, received incoming, 0 expense, 0 refund FROM payment_journal WHERE id>?
            UNION ALL SELECT e.method,0,f.amount,0 FROM finance_logs f JOIN finance_events e ON e.finance_log_id=f.id
                WHERE f.id>? AND f.type IN ('pengeluaran','bayar_pemasok')
            UNION ALL SELECT method,0,0,amount FROM payment_corrections WHERE finance_log_id>? AND status='approved'
        ) GROUP BY method ORDER BY method",[$shift['journal_start'],$shift['finance_start'],$shift['finance_start']]);
        $balance=(int)$shift['opening'];
        foreach ($rows as $i => $row) {
            $net = (int)($row['incoming'] - $row['expense'] - $row['refund']);
            if ($row['method'] === 'tunai') {
                $balance += $net;
            } else {
                $rows[$i]['expected'] = $net;
            }
        }
        return ['rows'=>$rows,'expected'=>(int)$balance];
    }

    private static function reconcile(array $rows, array $data): array {
        $different = false;
        foreach ($rows as $i => $row) {
            if ($row['method'] === 'tunai') continue;
            $method = Checkout::method($row['method']);
            if ((string)$row['expected'] !== (string)($data['expected_'.$method] ?? '')) {
                throw new DomainException('Saldo '.$method.' berubah, muat ulang.');
            }
            // Mutasi bersih bisa negatif jika pengeluaran lebih besar dari penerimaan.
            $value = $data['counted_'.$method] ?? null;
            if ((!is_string($value) && !is_int($value)) || filter_var($value, FILTER_VALIDATE_INT) === false
                || abs((int)$value) > 9007199254740991) {
                throw new DomainException('Isi nilai bersih sesuai bukti '.$method.' dalam rupiah bulat.');
            }
            $rows[$i]['counted'] = (int)$value;
            $rows[$i]['variance'] = (int)$value - $row['expected'];
            if ($rows[$i]['variance'] !== 0) $different = true;
        }
        return [$rows, $different];
    }

    public static function save(string $action,array $data,int $actor): array {
        if ($action==='open_shift') {
            if (db_one('SELECT id FROM cash_shifts WHERE closed_at IS NULL')) throw new DomainException('Masih ada giliran terbuka.');
            $id=db_insert('cash_shifts',['opening'=>Checkout::amount($data['opening']??null),'opened_by'=>$actor,
                'journal_start'=>db_one('SELECT COALESCE(MAX(id),0) n FROM payment_journal')['n'],
                'finance_start'=>db_one('SELECT COALESCE(MAX(id),0) n FROM finance_logs')['n']]);
        } else {
            $id=Checkout::amount($data['shift_id']??null);
            $row=db_one('SELECT *, '.self::HAS_DIFFERENCE.' AS has_difference FROM cash_shifts WHERE id=?',[$id]);
            $note=trim($data['note']??'');
            if (!$row || strlen($note)>500) throw new DomainException('Periksa giliran dan panjang catatan.');
            if ($action==='review_shift') {
                if (!isAdmin() || !$note || !$row['has_difference'] || $row['reviewed_by']) throw new DomainException('Perlu tinjauan admin untuk selisih terbuka.');
                db_update('cash_shifts',['reviewed_by'=>$actor,'reviewed_at'=>gmdate('Y-m-d H:i:s'),'review'=>$note],'id=?',[$id]);
            } else {
                if ($row['closed_at'] || (!isAdmin() && $actor!==(int)$row['opened_by'])) throw new DomainException('Hanya pembuka atau admin dapat menutup giliran aktif.');
                $summary=self::summary($row);
                $expected=$summary['expected'];
                if ((string)$expected!==(string)($data['expected']??'')) throw new DomainException('Saldo berubah, muat ulang.');
                $counted=Checkout::amount($data['counted']??null);
                [$rows, $different] = self::reconcile($summary['rows'], $data);
                if (($different || $counted!==$expected) && $note==='') throw new DomainException('Isi alasan selisih kas atau nontunai.');
                db_update('cash_shifts',['closed_by'=>$actor,'closed_at'=>gmdate('Y-m-d H:i:s'),
                    'totals'=>json_encode($rows,JSON_THROW_ON_ERROR),'expected'=>$expected,'counted'=>$counted,
                    'variance'=>$counted-$expected,'reason'=>$note],'id=?',[$id]);
            }
        }
        logAudit($action,'cash_shifts',$id,null,['actor'=>$actor]);
        return [['id'=>$id],'Giliran diperbarui.'];
    }
}
