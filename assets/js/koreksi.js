'use strict';

(() => {
    const byId = id => document.getElementById(id);
    const url = BASE_URL + '/api/corrections.php';
    const form = byId('request-form');
    const lookup = byId('lookup-form');
    const quantity = byId('quantity');
    const amount = byId('amount');
    const label = {tersedia:'Siap dijual', karantina:'Karantina', lepas_reservasi:'Lepas reservasi'};
    const state = {pending:'Menunggu admin', rejected:'Ditolak', approved:'Disetujui'};
    let invoice = null;
    let revision = 0;
    const selected = () => invoice.lines.find(line => line.id === Number(byId('line').value));

    function reset() {
        ++revision;
        invoice = null;
        form.reset();
        form.hidden = true;
        byId('lookup-result').textContent = '';
    }

    function limit() {
        const line = selected();
        if (!line) return;
        quantity.max = line.available;
        const value = n => Math.floor(line.value * n / line.quantity);
        const cap = value(line.returned + Number(quantity.value)) - value(line.returned);
        amount.max = Math.max(0, Math.min(invoice.balance, cap));
        amount.value = amount.max;
        byId('limit').textContent = 'Maksimal ' + formatRupiah(Number(amount.max)) + '. Periksa diskon nota sebelum mengajukan.';
    }

    lookup.oninput = reset;
    lookup.onsubmit = async event => {
        event.preventDefault();
        reset();
        const rev = revision;
        const res = await api(url, {params:{action:'lookup',source:byId('source').value,number:byId('number').value.trim()}});
        if (rev !== revision) return;
        if (!res.success) { byId('lookup-result').textContent = res.message; return; }
        invoice = res.data;
        const dp = invoice.kind === 'refund_dp';
        const lines = invoice.lines.filter(line => line.available > 0);
        byId('lookup-result').textContent = 'Dibayar ' + formatRupiah(invoice.paid) + ' · Sudah dikembalikan ' + formatRupiah(invoice.refunded);
        byId('origin').textContent = (dp ? 'Pengembalian DP · ' : 'Retur · ') + invoice.number;
        byId('return-fields').hidden = dp;
        quantity.disabled = dp;
        amount.readOnly = dp;
        byId('refund-method').value = invoice.payment_method;
        if (dp) {
            amount.max = amount.value = invoice.balance;
            byId('limit').textContent = 'Setelah disetujui, nota dibatalkan dan reservasi dilepas.' +
                (invoice.installed ? ' Semua part terpasang masuk karantina.' : '');
        } else {
            if (!lines.length) { byId('lookup-result').textContent += '. Tidak ada barang tersisa untuk retur.'; return; }
            byId('line').replaceChildren(...lines.map(line => new Option(
                line.name + (line.sn ? ' · ' + line.sn : '') + ' — sisa ' + line.available, line.id)));
            limit();
        }
        form.hidden = false;
    };
    byId('line').onchange = () => { quantity.value = 1; limit(); };
    quantity.oninput = limit;
    form.onsubmit = async event => {
        event.preventDefault();
        if (!invoice) return;
        const doc = invoice;
        const body = {source:doc.source,number:doc.number,kind:doc.kind,amount:Number(amount.value),
            method:byId('refund-method').value,reason:byId('reason').value.trim(),evidence:byId('evidence').value.trim()};
        if (doc.kind === 'return') {
            const line = selected();
            Object.assign(body, {line_id:line.id,quantity:Number(quantity.value),expected_returned:line.returned,
                disposition:byId('disposition').value});
        } else {
            body.disposition = doc.installed ? 'karantina' : 'lepas_reservasi';
        }
        if (!confirm('Ajukan koreksi ' + doc.number + ' sebesar ' + formatRupiah(body.amount) + '?')) return;
        await submitTransaction('request:' + doc.source + ':' + doc.id, url + '?action=request', body,
            form.querySelectorAll('button'), async () => { if (invoice === doc) reset(); await loadQueue(); });
    };

    async function loadQueue() {
        const res = await api(url);
        const queue = byId('queue');
        queue.textContent = !res.success ? res.message : res.data.length ? '' : 'Belum ada pengajuan koreksi.';
        if (!res.success) return;
        for (const row of res.data) {
            const card = document.createElement('article');
            card.className = 'rounded-2xl border border-outline-variant/30 bg-surface-container-lowest p-5 space-y-2 text-sm';
            const line = row.kind === 'refund_dp' ? 'Pengembalian DP' : row.quantity + ' × ' + row.item + (row.sn ? ' · ' + row.sn : '');
            const text = (value, style = '') => {
                const p = document.createElement('p');
                p.className = style;
                p.textContent = value;
                card.append(p);
            };
            text('#' + row.id + ' · ' + row.number + ' · ' + state[row.status], 'text-primary font-bold');
            text(formatRupiah(row.amount) + ' · ' + row.method + ' · ' + line, 'font-semibold text-base');
            text(label[row.disposition] + ' · ' + row.requester + ' · ' + row.created_at + ' UTC', 'text-on-surface-variant');
            text('Alasan — ' + row.reason);
            text('Bukti — ' + row.evidence);
            if (row.reviewer) text(row.reviewer + ' · ' + row.decision_note + ' · ' + row.decided_at + ' UTC');
            if (row.can_decide) {
                const decision = document.createElement('form');
                decision.className = 'space-y-3';
                decision.innerHTML = '<label>Catatan pemeriksaan<input required name="note" maxlength="300"></label>' +
                    '<button value="approved" class="bg-primary text-on-primary mr-2">Setujui</button>' +
                    '<button value="rejected" class="bg-surface-container-high">Tolak</button>';
                decision.onsubmit = async event => {
                    event.preventDefault();
                    const status = event.submitter.value;
                    if (!confirm(event.submitter.textContent + ' koreksi #' + row.id + ' sebesar ' + formatRupiah(row.amount) + '?')) return;
                    await submitTransaction('decision:' + row.id, url + '?action=decide', {
                        id:row.id, status, decision_note:decision.elements.note.value.trim()
                    }, decision.querySelectorAll('button'), loadQueue);
                };
                card.append(decision);
            }
            queue.append(card);
        }
    }
    byId('reload').onclick = loadQueue;
    loadQueue();
})();
