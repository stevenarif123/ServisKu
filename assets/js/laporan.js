'use strict';

document.querySelectorAll('#shop-report form[data-entry]').forEach(form => {
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const supplier = form.dataset.entry === 'supplier';
        const fields = form.elements;
        const body = {amount:Number(fields.amount.value),method:fields.method.value};
        const endpoint = supplier ? 'purchase-orders.php?action=pay_supplier' : 'finance.php';
        if (supplier) {
            Object.assign(body,{po_id:Number(fields.po.value),expected_balance:Number(fields.po.selectedOptions[0].dataset.balance),
                evidence:fields.note.value.trim()});
            if (body.amount>body.expected_balance) return toast.error('Nominal melebihi sisa tagihan PO.');
        } else {
            body.description = fields.note.value.trim();
        }
        const label = supplier ? 'pembayaran pemasok' : 'beban usaha';
        if (!confirm('Catat ' + label + ' sebesar ' + formatRupiah(body.amount) + '?')) return;
        await submitTransaction('finance:' + (body.po_id || 'expense'),BASE_URL+'/api/'+endpoint,body,
            form.querySelectorAll('button'), () => location.assign(BASE_URL+'/laporan.php?tab=pengeluaran'));
    });
});

document.querySelectorAll('#shop-report button[data-remove]').forEach(button => {
    button.onclick = async () => {
        if (!confirm('Hapus catatan beban ini?')) return;
        const result = await api(BASE_URL+'/api/finance.php?id='+button.dataset.remove,{method:'DELETE'});
        if (result.success) location.reload();
        else toast.error(result.message);
    };
});
