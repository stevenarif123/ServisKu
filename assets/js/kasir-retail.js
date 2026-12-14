// =============================================================================
// ServisKu — Kasir Retail JS
// =============================================================================

let currentRetailSaleId = null;
let selectedRetailCustomer = null;
let selectedRetailItem = null;
let retailDetail = null;
let pendingDraft = null;
let customerSearchTimer = null;
let itemSearchTimer = null;

function parseRupiahValue(val) {
    return parseFloat(String(val || '').replace(/[^0-9]/g, '')) || 0;
}

function formatRupiahValue(num) {
    return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
}

function resetRetailFields() {
    selectedRetailItem = null;
    toggleRetailSerial(false);
    retailDetail = null;

    document.getElementById('retail-sale-id').value = '';
    document.getElementById('retail-sale-number').textContent = 'Draf belum dibuat';
    document.getElementById('retail-item-search').value = '';
    document.getElementById('retail-item-selected').value = '';
    document.getElementById('retail-item-price').value = '';
    document.getElementById('retail-item-qty').value = '1';
    document.getElementById('retail-pay-amount').value = '';
    document.getElementById('retail-trx-discount').value = '';
    document.getElementById('retail-tax').value = '';
    selectRetailMethod('');
    document.getElementById('retail-proof').value = '';
    document.getElementById('retail-checkout').hidden = false;
    document.getElementById('retail-receipt').hidden = true;
    document.getElementById('retail-result').hidden = true;
    document.getElementById('retail-refund-info').hidden = true;

    document.querySelectorAll('.retail-pay-method').forEach(btn => btn.classList.remove('active'));

    document.getElementById('retail-cart-body').innerHTML = '<tr><td colspan="5" class="py-6 text-center text-on-surface-variant italic">Belum ada item</td></tr>';
    document.getElementById('retail-subtotal').textContent = 'Rp 0';
    document.getElementById('retail-item-discount').textContent = 'Rp 0';
    document.getElementById('retail-grand-total').textContent = 'Rp 0';
    document.getElementById('retail-paid-total').textContent = 'Rp 0';
    document.getElementById('retail-remaining').textContent = 'Rp 0';
    document.getElementById('retail-change').textContent = 'Rp 0';
    document.getElementById('retail-review').hidden = true;
}

function startNewRetailSale() {
    if (!pendingDraft) {
        pendingDraft = loadRetailDraft().finally(() => { pendingDraft = null; });
    }
    return pendingDraft;
}

async function loadRetailDraft() {
    currentRetailSaleId = null;
    resetRetailFields();

    // Coba reuse draft yang sudah ada (mencegah draft menumpuk)
    const draftRes = await api(`${BASE_URL}/api/sales.php`, { params: { action: 'active_draft' } });
    if (draftRes.success && draftRes.data?.id) {
        currentRetailSaleId = draftRes.data.id;
        document.getElementById('retail-sale-id').value = currentRetailSaleId;
        document.getElementById('retail-sale-number').textContent = draftRes.data.sale_number;
        await refreshRetailDetail();
        return;
    }

    // Tidak ada draft aktif, buat baru
    const res = await api(`${BASE_URL}/api/sales.php?action=create`, {
        method: 'POST',
        body: {
            customer_id: selectedRetailCustomer?.id || null,
            notes: '',
        }
    });

    if (!res.success) {
        toast.error(res.message || 'Gagal membuat draft transaksi');
        return;
    }

    currentRetailSaleId = res.data.id;
    document.getElementById('retail-sale-id').value = currentRetailSaleId;
    document.getElementById('retail-sale-number').textContent = res.data.sale_number;

    await refreshRetailDetail();
}

async function ensureRetailSaleExists() {
    if (pendingDraft) await pendingDraft;
    else if (!currentRetailSaleId) await startNewRetailSale();
    return !!currentRetailSaleId;
}

function renderRetailCustomers(rows) {
    const el = document.getElementById('retail-customer-results');
    if (!rows.length) {
        el.innerHTML = '<div class="px-3 py-2 text-xs text-on-surface-variant">Pelanggan tidak ditemukan</div>';
        el.classList.remove('hidden');
        return;
    }

    el.innerHTML = rows.map(c => `
        <button type="button" class="w-full text-left px-3 py-2 hover:bg-surface-container text-sm border-b border-outline-variant/10 last:border-0"
                data-pick="c">
            <div class="font-semibold text-on-surface">${escHtml(c.name)}</div>
            <div class="text-xs text-on-surface-variant">${escHtml(c.phone || '-')}</div>
        </button>
    `).join('');
    el.querySelectorAll('button[data-pick]').forEach((button, index) => {
        button.onclick = () => selectRetailCustomer(rows[index]);
    });
    el.classList.remove('hidden');
}

async function searchRetailCustomer(q) {
    const results = document.getElementById('retail-customer-results');
    if (!q || q.length < 2) {
        results.classList.add('hidden');
        results.innerHTML = '';
        return;
    }

    const res = await api(`${BASE_URL}/api/customers.php`, {
        params: { action: 'search', q, limit: 8 }
    });

    if (!res.success) {
        results.classList.add('hidden');
        return;
    }

    renderRetailCustomers(res.data || []);
}

async function selectRetailCustomer(customer) {
    selectedRetailCustomer = customer;

    document.getElementById('retail-customer-search').value = customer.name;
    document.getElementById('retail-customer-selected').textContent = `${customer.name} · ${customer.phone || '-'}`;
    document.getElementById('retail-customer-results').classList.add('hidden');

    if (currentRetailSaleId) {
        const res = await api(`${BASE_URL}/api/sales.php?action=set_customer`, {
            method: 'POST',
            body: {
                sale_id: currentRetailSaleId,
                customer_id: customer.id,
            }
        });
        if (!res.success) toast.error(res.message || 'Gagal update pelanggan');
        else await refreshRetailDetail();
    }
}

async function clearRetailCustomer() {
    selectedRetailCustomer = null;
    document.getElementById('retail-customer-search').value = '';
    document.getElementById('retail-customer-selected').textContent = 'Pelanggan Umum (Walk-in)';
    document.getElementById('retail-customer-results').classList.add('hidden');

    if (currentRetailSaleId) {
        const res = await api(`${BASE_URL}/api/sales.php?action=set_customer`, {
            method: 'POST',
            body: {
                sale_id: currentRetailSaleId,
                customer_id: null,
            }
        });
        if (!res.success) toast.error(res.message || 'Gagal reset pelanggan');
        else await refreshRetailDetail();
    }
}

function renderRetailItems(rows) {
    const el = document.getElementById('retail-item-results');
    if (!rows.length) {
        el.innerHTML = '<div class="px-3 py-2 text-xs text-on-surface-variant">Item tidak ditemukan</div>';
        el.classList.remove('hidden');
        return;
    }

    el.innerHTML = rows.map(i => `
        <button type="button" class="w-full text-left px-3 py-2 hover:bg-surface-container text-sm border-b border-outline-variant/10 last:border-0"
                data-pick="i">
            <div class="font-semibold text-on-surface">${escHtml(i.name)}</div>
            <div class="text-xs text-on-surface-variant">SKU: ${escHtml(i.sku || '-')} · Stok: ${i.stock} ${escHtml(i.unit || 'pcs')} · ${formatRupiahValue(i.sell_price)}</div>
        </button>
    `).join('');
    el.querySelectorAll('button[data-pick]').forEach((button, index) => {
        button.onclick = () => selectRetailItem(rows[index]);
    });
    el.classList.remove('hidden');
}

async function searchRetailItem(q) {
    const results = document.getElementById('retail-item-results');
    if (!q || q.length < 2) {
        results.classList.add('hidden');
        results.innerHTML = '';
        return;
    }

    const res = await api(`${BASE_URL}/api/inventory.php`, {
        params: { action: 'search', q, limit: 10 }
    });

    if (!res.success) {
        results.classList.add('hidden');
        return;
    }

    renderRetailItems(res.data || []);
}

function toggleRetailSerial(tracked) {
    const qty = document.getElementById('retail-item-qty');
    const sn = document.getElementById('retail-sn');
    qty.readOnly = tracked;
    if (tracked) qty.value = '1';
    sn.value = '';
    document.getElementById('retail-sn-field').classList.toggle('hidden', !tracked);
    if (tracked) sn.focus();
}

function selectRetailItem(item) {
    selectedRetailItem = item;
    toggleRetailSerial(Number(item.has_serial) === 1);
    document.getElementById('retail-item-search').value = item.name;
    document.getElementById('retail-item-selected').value = `${item.name} (Stok: ${item.stock} ${item.unit || 'pcs'})`;
    document.getElementById('retail-item-price').value = Number(item.sell_price || 0).toLocaleString('id-ID');
    document.getElementById('retail-item-results').classList.add('hidden');
}

async function addRetailItem() {
    if (!selectedRetailItem?.id) {
        toast.error('Pilih item terlebih dahulu');
        return;
    }

    const item = selectedRetailItem;
    const qty = Number(document.getElementById('retail-item-qty').value);
    const serial = document.getElementById('retail-sn').value.trim();
    if (Number(item.has_serial) === 1 && !serial) {
        toast.error('Masukkan nomor seri unit.');
        return;
    }
    const price = parseRupiahValue(document.getElementById('retail-item-price').value);

    if (!Number.isInteger(qty) || qty <= 0) {
        toast.error('Quantity minimal 1');
        return;
    }

    if (price <= 0) {
        toast.error('Harga jual harus lebih dari 0');
        return;
    }

    const ok = await ensureRetailSaleExists();
    if (!ok) return;

    const res = await api(`${BASE_URL}/api/sales.php?action=add_item`, {
        method: 'POST',
        body: {
            sale_id: currentRetailSaleId,
            inventory_id: item.id,
            serial_number: serial,
            quantity: qty,
            sell_price: price,
            discount: 0,
        }
    });

    if (!res.success) {
        toast.error(res.message || 'Gagal menambah item');
        return;
    }

    toast.success('Keranjang diperbarui');
    selectedRetailItem = null;
    toggleRetailSerial(false);
    document.getElementById('retail-item-search').value = '';
    document.getElementById('retail-item-selected').value = '';
    document.getElementById('retail-item-price').value = '';
    document.getElementById('retail-item-qty').value = '1';

    await refreshRetailDetail();
    await loadRetailTodaySales();
}

function renderRetailCart(items) {
    const body = document.getElementById('retail-cart-body');
    if (!items.length) {
        body.innerHTML = '<tr><td colspan="5" class="py-6 text-center text-on-surface-variant italic">Belum ada item</td></tr>';
        return;
    }

    body.innerHTML = items.map(i => {
        let isPromo = i.is_promo_item == 1 || (i.item_name && i.item_name.includes('--PROMO--'));
        let nameDisplay = isPromo ? escHtml(i.item_name.replace('--PROMO-- ', '')) : escHtml(i.item_name);
        let badge = isPromo ? '<span class="ml-2 px-1.5 py-0.5 rounded text-[10px] bg-sky-100 text-green-700 border border-green-200">Bonus</span>' : '';
        
        const locked = retailDetail.sale.payment_status !== 'belum_bayar';
        let actions = locked ? Number(i.quantity) : i.serial_number ? '1' : isPromo ?
            '' : // Hide actions for promo item
            `<div class="flex items-center justify-center gap-1">
                <button type="button" class="w-7 h-7 rounded-lg border border-outline-variant/30 text-sm font-black hover:bg-surface-container-highest"
                        onclick="changeRetailItemQty(${i.id}, ${Number(i.quantity) - 1})">-</button>
                <input type="number" min="1" value="${i.quantity}"
                       class="w-14 h-7 text-center rounded-lg bg-surface-container border border-outline-variant/30 text-xs font-bold"
                       onchange="changeRetailItemQty(${i.id}, this.value)">
                <button type="button" class="w-7 h-7 rounded-lg border border-outline-variant/30 text-sm font-black hover:bg-surface-container-highest"
                        onclick="changeRetailItemQty(${i.id}, ${Number(i.quantity) + 1})">+</button>
            </div>`;
            
        let removeBtn = (locked || isPromo) ? '' : `<button class="px-2 py-1 text-xs rounded border border-status-danger/30 text-status-danger hover:bg-status-danger/10" onclick="removeRetailItem(${i.id})">Hapus</button>`;

        return `
        <tr class="border-b border-outline-variant/10 ${isPromo ? 'bg-green-50/30' : ''}">
            <td class="py-2">
                <div class="font-semibold flex items-center">${nameDisplay} ${badge}</div>
                ${i.serial_number ? `<div class="text-xs font-mono">SN ${escHtml(i.serial_number)}</div>` : ''}
                <div class="text-[11px] text-on-surface-variant">${escHtml(i.category_snapshot || '-')}</div>
            </td>
            <td class="py-2">
                ${actions}
            </td>
            <td class="py-2 text-right">
                ${isPromo ? '<span class="line-through text-xs text-gray-400">' + formatRupiahValue(i.sell_price) + '</span><br/>Rp0' : formatRupiahValue(i.sell_price)}
            </td>
            <td class="py-2 text-right font-bold">${formatRupiahValue(i.line_total)}</td>
            <td class="py-2 text-right">
                ${removeBtn}
            </td>
        </tr>
    `}).join('');
}

async function changeRetailItemQty(itemId, quantity) {
    if (!currentRetailSaleId) return;

    const qty = parseInt(quantity, 10);
    if (!Number.isFinite(qty) || qty < 0) {
        toast.error('Quantity tidak valid');
        await refreshRetailDetail();
        return;
    }

    const res = await api(`${BASE_URL}/api/sales.php?action=update_item_qty`, {
        method: 'POST',
        body: {
            sale_id: currentRetailSaleId,
            item_id: itemId,
            quantity: qty,
        }
    });

    if (!res.success) {
        toast.error(res.message || 'Gagal mengubah quantity');
        await refreshRetailDetail();
        return;
    }

    await refreshRetailDetail();
    await loadRetailTodaySales();
}

async function refreshRetailDetail() {
    if (!currentRetailSaleId) {
        resetRetailFields();
        return;
    }

    const res = await api(`${BASE_URL}/api/sales.php`, {
        params: { action: 'detail', id: currentRetailSaleId }
    });

    if (!res.success) {
        toast.error(res.message || 'Gagal memuat detail transaksi');
        return;
    }

    if (Number(res.data.sale.id) !== Number(currentRetailSaleId)) return;
    if (retailDetail?.sale.id !== res.data.sale.id) {
        document.getElementById('retail-proof').value = '';
        document.getElementById('retail-pay-amount').value = '';
        document.getElementById('retail-trx-discount').value = '';
        document.getElementById('retail-tax').value = '';
    }
    retailDetail = res.data;
    const sale = retailDetail.sale;
    const totals = retailDetail.totals;

    document.getElementById('retail-sale-id').value = sale.id;
    document.getElementById('retail-sale-number').textContent = `${sale.sale_number} · ${({belum_bayar:'Belum bayar',dp:'DP',lunas:'Lunas'})[sale.payment_status] || sale.payment_status.replaceAll('_',' ')}`;
    document.getElementById('retail-customer-selected').textContent = sale.customer_name || 'Pelanggan Umum (Walk-in)';

    renderRetailCart(retailDetail.items || []);

    document.getElementById('retail-subtotal').textContent = formatRupiahValue(totals.gross);
    document.getElementById('retail-item-discount').textContent = formatRupiahValue(totals.item_discount);

    const discountField = document.getElementById('retail-trx-discount');
    const locked = sale.payment_status !== 'belum_bayar';
    document.getElementById('retail-checkout').hidden = sale.status === 'voided' || sale.payment_status === 'lunas';
    const printLink = document.getElementById('retail-receipt');
    printLink.hidden = !Number(sale.paid_total) && sale.payment_status !== 'lunas';
    printLink.href = BASE_URL + '/cetak-retail.php?copy=1&id=' + Number(sale.id);
    printLink.textContent = 'Cetak salinan struk';
    document.getElementById('retail-result').hidden = true;
    const note = document.getElementById('retail-refund-info');
    note.hidden = !retailDetail.refunded;
    note.textContent = 'Dana kembali ' + formatRupiahValue(retailDetail.refunded)
        + ' · Bersih ' + formatRupiahValue(sale.paid_total-retailDetail.refunded);
    discountField.readOnly = locked;
    document.getElementById('retail-tax').readOnly = locked;
    if (locked) {
        discountField.value = Number(sale.discount).toLocaleString('id-ID');
        document.getElementById('retail-tax').value = Number(sale.tax).toLocaleString('id-ID');
    }
    const oldAuto = discountField.dataset.previousAuto;
    const canRefresh = !discountField.value || (oldAuto != null && parseRupiahValue(discountField.value) === Number(oldAuto));
    discountField.dataset.previousAuto = String(totals.transaction_discount || 0);
    if (canRefresh || Number(totals.transaction_discount) > 0) {
        document.getElementById('retail-trx-discount').value = totals.transaction_discount > 0
            ? Number(totals.transaction_discount).toLocaleString('id-ID')
            : '';
    }
    if (!document.getElementById('retail-tax').value) {
        document.getElementById('retail-tax').value = totals.tax > 0
            ? Number(totals.tax).toLocaleString('id-ID')
            : '';
    }

    document.getElementById('retail-paid-total').textContent = formatRupiahValue(sale.paid_total || 0);

    recalcRetailPreview();
}

async function removeRetailItem(itemId) {
    if (!currentRetailSaleId) return;

    confirmAction('Hapus item ini dari keranjang?', async () => {
        const res = await api(`${BASE_URL}/api/sales.php?action=remove_item`, {
            method: 'POST',
            body: {
                sale_id: currentRetailSaleId,
                item_id: itemId,
            }
        });

        if (!res.success) {
            toast.error(res.message || 'Gagal menghapus item');
            return;
        }

        toast.success('Item dihapus');
        await refreshRetailDetail();
        await loadRetailTodaySales();
    }, { danger: true, title: 'Hapus Item', confirmText: 'Ya, Hapus' });
}

function recalcRetailPreview() {
    if (!retailDetail) return;

    const totals = retailDetail.totals;
    const sale = retailDetail.sale;

    const trxDisc = parseRupiahValue(document.getElementById('retail-trx-discount').value);
    const tax = parseRupiahValue(document.getElementById('retail-tax').value);
    const payAmount = parseRupiahValue(document.getElementById('retail-pay-amount').value);

    const grand = Math.max(0, (totals.gross || 0) - (totals.item_discount || 0) - trxDisc + tax);
    const paid = Number(sale.paid_total || 0);
    const remaining = sale.status === 'voided' ? 0 : Math.max(0, grand - paid);
    const change = Math.max(0, payAmount - remaining);

    document.getElementById('retail-grand-total').textContent = formatRupiahValue(grand);
    document.getElementById('retail-remaining').textContent = formatRupiahValue(remaining);
    const method = document.getElementById('retail-method').value;
    document.getElementById('retail-change').textContent = formatRupiahValue(change);
    document.getElementById('retail-change').parentElement.hidden = !!method && method !== 'tunai';
    paymentPreview('retail-review', method, remaining, payAmount);
}

function getRetailPayableAmount() {
    if (!retailDetail) return 0;

    const totals = retailDetail.totals;
    const sale = retailDetail.sale;
    const trxDisc = parseRupiahValue(document.getElementById('retail-trx-discount').value);
    const tax = parseRupiahValue(document.getElementById('retail-tax').value);
    const grand = Math.max(0, (totals.gross || 0) - (totals.item_discount || 0) - trxDisc + tax);
    const paid = Number(sale.paid_total || 0);

    return sale.status === 'voided' ? 0 : Math.max(0, grand - paid);
}

function fillExactRetailPayment() {
    const amount = getRetailPayableAmount();
    if (amount <= 0) {
        toast.warning('Belum ada nominal yang perlu dibayar');
        return;
    }

    document.getElementById('retail-pay-amount').value = Number(amount).toLocaleString('id-ID');
    recalcRetailPreview();
}

function selectRetailMethod(method) {
    const field = document.getElementById('retail-method');
    if (method !== field.value) document.getElementById('retail-proof').value = '';
    field.value = method;
    document.getElementById('retail-proof-field').hidden = !method || method === 'tunai';
    document.querySelectorAll('.retail-pay-method').forEach(btn => {
        btn.classList.toggle('active', btn.dataset.method === method);
        btn.setAttribute('aria-pressed', String(btn.dataset.method === method));
    });
    recalcRetailPreview();
}

async function submitRetailPayment(isDP = false) {
    if (!currentRetailSaleId) {
        toast.error('Belum ada transaksi aktif');
        return;
    }

    if (!retailDetail?.items?.length) {
        toast.error('Keranjang masih kosong');
        return;
    }

    const method = document.getElementById('retail-method').value;
    const payAmount = parseRupiahValue(document.getElementById('retail-pay-amount').value);
    const trxDisc = parseRupiahValue(document.getElementById('retail-trx-discount').value);
    const tax = parseRupiahValue(document.getElementById('retail-tax').value);

    if (!method) {
        toast.error('Pilih metode pembayaran');
        return;
    }

    if (payAmount <= 0 && getRetailPayableAmount() > 0) {
        toast.error('Masukkan nominal bayar');
        return;
    }

    const totals = retailDetail.totals;
    const grand = Math.max(0, (totals.gross || 0) - (totals.item_discount || 0) - trxDisc + tax);
    const paid = Number(retailDetail.sale.paid_total || 0);
    const remaining = Math.max(0, grand - paid);

    if (!isDP && payAmount < remaining) {
        toast.error(`Pembayaran kurang. Sisa tagihan: ${formatRupiahValue(remaining)}`);
        return;
    }

    if (remaining === 0 && !isDP && !payAmount && method === 'tunai'
        && !confirm('Selesaikan nota Rp0 tanpa menerima uang?')) return;
    const proof = method === 'tunai' ? null : document.getElementById('retail-proof').files[0];
    if (method !== 'tunai' && !proof) return toast.error('Pilih bukti pembayaran nontunai.');
    const saleId = currentRetailSaleId;
    if (Number(retailDetail.sale.id) !== Number(saleId)) return toast.error('Tunggu rincian transaksi dimuat.');
    return submitTransaction('sale:' + saleId, `${BASE_URL}/api/sales.php?action=pay`, {
            sale_id: saleId,
            expected_paid: paid,
            snapshot: retailDetail.snapshot,
            payment_method: method,
            paid_amount: payAmount,
            is_dp: isDP ? 1 : 0,
            discount: trxDisc,
            expected_total: grand,
            tax,
        }, document.querySelectorAll('button[onclick^="submitRetailPayment"]'), async result => {
            if (saleId !== currentRetailSaleId) return;
            document.getElementById('retail-proof').value = '';
            document.getElementById('retail-pay-amount').value = '';
            await refreshRetailDetail();
            if (Number(currentRetailSaleId) !== Number(saleId)) return;
            const message = document.getElementById('retail-result');
            message.textContent = (result.payment_status === 'lunas' ? 'Pembayaran lunas' : 'DP tersimpan')
                + (result.change_amount > 0 ? ' · Kembalian ' + formatRupiahValue(result.change_amount) : '');
            message.hidden = false;
            const receipt = document.getElementById('retail-receipt');
            receipt.textContent = 'Cetak struk';
            receipt.href = BASE_URL + '/cetak-retail.php?id=' + saleId;
            receipt.hidden = false;
            if (result.change_amount > 0) toast.success('Kembalian ' + formatRupiahValue(result.change_amount));
            await loadRetailTodaySales();
        }, proof);
}

async function openRetailSale(saleId) {
    currentRetailSaleId = saleId;
    document.getElementById('retail-sale-id').value = saleId;
    await refreshRetailDetail();
}

async function loadRetailTodaySales() {
    const res = await api(`${BASE_URL}/api/sales.php`, {
        params: { action: 'list', include_dp: 1 }
    });

    if (!res.success) return;

    const rows = res.data.transactions || [];
    const body = document.getElementById('retail-today-body');
    document.getElementById('retail-income-today').textContent = formatRupiahValue(res.data.income_today || 0);

    if (!rows.length) {
        body.innerHTML = '<tr><td class="py-3 text-on-surface-variant italic">Belum ada transaksi</td></tr>';
        return;
    }

    body.innerHTML = rows.map(r => `
        <tr class="border-b border-outline-variant/10 last:border-0">
            <td class="py-2">
                <button class="text-left w-full hover:text-primary" onclick="openRetailSale(${r.id})">
                    <div class="font-semibold">${escHtml(r.sale_number)}</div>
                    <div class="text-[11px] text-on-surface-variant">${escHtml(r.customer_name || 'Pelanggan Umum')}</div>
                    <div class="text-[11px] text-on-surface-variant">${formatRupiahValue(r.grand_total)} · ${escHtml(r.payment_status)}</div>
                </button>
                ${r.payment_status==='belum_bayar'?'':'<a class="font-bold text-primary" target="_blank" href="'+BASE_URL+'/cetak-retail.php?copy=1&id='+Number(r.id)+'">Salinan struk</a>'}
            </td>
        </tr>
    `).join('');
}

document.addEventListener('DOMContentLoaded', async () => {
    initRupiahInputs();

    document.getElementById('retail-customer-search')?.addEventListener('input', (e) => {
        clearTimeout(customerSearchTimer);
        customerSearchTimer = setTimeout(() => searchRetailCustomer(e.target.value), 250);
    });

    document.getElementById('retail-item-search')?.addEventListener('input', (e) => {
        clearTimeout(itemSearchTimer);
        itemSearchTimer = setTimeout(() => searchRetailItem(e.target.value), 250);
    });

    document.getElementById('retail-exact-payment-btn')?.addEventListener('click', fillExactRetailPayment);

    document.addEventListener('click', (e) => {
        if (!e.target.closest('#retail-customer-search') && !e.target.closest('#retail-customer-results')) {
            document.getElementById('retail-customer-results')?.classList.add('hidden');
        }
        if (!e.target.closest('#retail-item-search') && !e.target.closest('#retail-item-results')) {
            document.getElementById('retail-item-results')?.classList.add('hidden');
        }
    });

    await Promise.all([startNewRetailSale(), loadRetailTodaySales()]);
});

window.startNewRetailSale = startNewRetailSale;
window.selectRetailCustomer = selectRetailCustomer;
window.clearRetailCustomer = clearRetailCustomer;
window.selectRetailItem = selectRetailItem;
window.addRetailItem = addRetailItem;
window.changeRetailItemQty = changeRetailItemQty;
window.removeRetailItem = removeRetailItem;
window.selectRetailMethod = selectRetailMethod;
window.fillExactRetailPayment = fillExactRetailPayment;
window.submitRetailPayment = submitRetailPayment;
window.recalcRetailPreview = recalcRetailPreview;
window.openRetailSale = openRetailSale;
