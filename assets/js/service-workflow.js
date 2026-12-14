'use strict';

const workflowLabels={pending:'Menunggu persetujuan',approved:'Disetujui',rejected:'Ditolak',revised:'Diganti revisi'};
function mayDiagnose(s) {
    return WORKSHOP_USER.role==='admin' || (WORKSHOP_USER.role==='teknisi' && s.technician_id===WORKSHOP_USER.id);
}

function nextActions(s) {
    const approved=s.workflow.estimates[0]?.decision==='approved';
    return s.workflow.next.filter(step=>{
        if (step==='siap_diambil') return WORKSHOP_USER.role!=='teknisi' && s.workflow.checks[0]?.outcome==='pass';
        if (!mayDiagnose(s) || !STATUS_ORDER.includes(step)) return false;
        return step==='dicek' || approved;
    });
}

function workflowHistory(s) {
    const w=s.workflow;
    const last=w.estimates[0];
    const check=w.checks[0];
    const fmtTime=value=>new Date(value.replace(' ','T')+'Z').toLocaleString('id-ID',{timeZone:WORKSHOP_USER.zone,dateStyle:'medium',timeStyle:'short'});
    const history=w.estimates.map(e=>`
        <details><summary>v${e.revision} · ${formatRupiah(e.total)} · ${workflowLabels[e.decision]}</summary>
            <p>${escHtml(e.diagnosis)}</p>
            <p>Jasa ${formatRupiah(e.fee)} · Jadwal ${escHtml(e.schedule)}</p>
            ${e.parts.map(p=>`<p>${escHtml(p.name)} · ${p.quantity} × ${formatRupiah(p.price)}</p>`).join('')}
            <small>${escHtml(e.author)} · ${fmtTime(e.created_at)}</small>
            ${e.decided_at ? `<p>${escHtml(e.channel)} · ${escHtml(e.evidence)}</p>
                <small>${escHtml(e.reviewer)} · ${fmtTime(e.decided_at)}</small>`:''}
        </details>`).join('');
    const checks=w.checks.map(c=>`<details><summary>${c.outcome==='pass'?'Lulus':'Perlu dikerjakan ulang'} · ${fmtTime(c.checked_at)}</summary>
        <p>${escHtml(c.notes)}</p><p>Kelengkapan · ${escHtml(c.accessories)}</p>
        <small>${escHtml(c.technician)}${c.ready_at?' · Siap sejak '+fmtTime(c.ready_at):''}</small></details>`).join('');
    const needsEstimate=['dicek','menunggu_part','dikerjakan'].includes(s.status) && (!last || s.payment_status==='belum_bayar');
    return `<section class="service-flow">
        <h3>Estimasi & persetujuan</h3>
        <p class="state">${last ? 'v'+last.revision+' · '+workflowLabels[last.decision]+' · '+formatRupiah(last.total) :
            s.status==='antrian'?'Pilih teknisi dan mulai pemeriksaan.':'Belum ada estimasi yang tercatat.'}</p>
        ${last ? `<p>${escHtml(last.diagnosis)} · Jadwal ${escHtml(last.schedule)}</p>`:''}
        ${last?.decision==='rejected'?'<p>Ajukan revisi atau batalkan servis sesuai keputusan pelanggan.</p>':''}
        ${history}
        ${last?.decision==='pending' && WORKSHOP_USER.role!=='teknisi' ? `
            <form data-action="decision">
                <label>Kanal<select name="channel"><option value="loket">Loket</option><option value="telepon">Telepon</option><option value="whatsapp">WhatsApp</option><option value="email">Email</option></select></label>
                <label>Nomor bukti atau catatan pelanggan<textarea name="evidence" required maxlength="500"></textarea></label>
                <div class="row"><button value="approved">Catat persetujuan</button><button class="alt" value="rejected">Catat penolakan</button></div>
            </form>`:''}
        ${mayDiagnose(s) && needsEstimate ? `<details ${!last?'open':''}><summary>${last?'Revisi estimasi':'Buat estimasi'}</summary>
            <form data-action="estimate">
                <label>Diagnosis<textarea required name="diagnosis" maxlength="500">${escHtml(last?.diagnosis || s.initial_diagnosis || '')}</textarea></label>
                <div class="row"><label>Jasa (Rp)<input name="fee" min="0" step="1" type="number" required value="${last?.fee ?? s.service_fee}"></label>
                <label>Jadwal tindak lanjut<input name="schedule" type="date" required value="${escHtml(last?.schedule || '')}"></label></div>
                <label>Cari part<input type="search" autocomplete="off" name="item" placeholder="Nama atau SKU"></label>
                <div data-results></div><div data-lines></div><strong data-total></strong>
                <small>Harga diambil dari inventaris. Stok dipesan setelah pelanggan menyetujui estimasi.</small>
                <button>${last?'Ajukan revisi':'Ajukan estimasi'}</button>
            </form></details>`:''}
        ${s.status==='dikerjakan' || check ? '<h3>Pemeriksaan akhir</h3>':''}
        ${checks}
        ${s.status==='dikerjakan' && mayDiagnose(s) ? `
            <form data-action="inspection">
                <label>Fungsi sebelum dan sesudah servis<textarea name="notes" required placeholder="Catat hasil uji atau alasan kegagalan" maxlength="500"></textarea></label>
                <label>Kelengkapan perangkat<input name="accessories" required maxlength="300"></label>
                <div class="row"><button value="pass">Lulus & selesai</button><button class="alt" value="fail">Uji gagal</button></div>
            </form>`:''}
        ${s.status==='siap_diambil' && WORKSHOP_USER.role!=='teknisi' ? `<a href="${BASE_URL}/${s.payment_status==='lunas'?'garansi.php?tab=pengambilan&handoff='+s.id:'kasir.php?service_id='+s.id}">${s.payment_status==='lunas'?'Buka penyerahan':'Buka kasir'}</a>`:''}
    </section>`;
}

function bindWorkflow(s,root) {
    const last=s.workflow.estimates[0];
    const lines=(last?.parts || []).map(p=>({...p}));
    const estimate=root.querySelector('form[data-action="estimate"]');
    if (estimate) {
        const fields=estimate.elements;
        const items=estimate.querySelector('[data-lines]');
        const results=estimate.querySelector('[data-results]');
        const total=()=>estimate.querySelector('[data-total]').textContent='Total '+formatRupiah(
            Number(fields.fee.value)+lines.reduce((sum,p)=>sum+p.quantity*p.price,0));
        function render() {
            items.replaceChildren();
            lines.forEach((part,i)=>{
                const row=document.createElement('div');
                row.className='row';
                row.innerHTML=`<span>${escHtml(part.name)} · ${formatRupiah(part.price)}</span>
                    <input type="number" required min="1" aria-label="Jumlah" value="${part.quantity}"><button type="button" class="alt">Hapus</button>`;
                row.querySelector('input').oninput=e=>{part.quantity=Number(e.target.value);total();};
                row.querySelector('button').onclick=()=>{lines.splice(i,1);render();};
                items.appendChild(row);
            });
            total();
        }
        render();
        fields.fee.oninput=total;
        let timer;
        const search=fields.namedItem('item');
        search.oninput=()=>{
            const q=search.value.trim();
            clearTimeout(timer);
            results.replaceChildren();
            if (q.length<2) return;
            timer=setTimeout(async()=>{
                const r=await api(BASE_URL+'/api/inventory.php?action=search',{params:{q}});
                if (search.value.trim()!==q) return;
                if (!r.success || !r.data.length) { results.textContent='Part tidak ditemukan.'; return; }
                for (const item of r.data) {
                    const btn=document.createElement('button');
                    btn.type='button'; btn.className='alt';
                    btn.textContent=item.name+' · '+formatRupiah(item.sell_price)+' · Bebas '+item.stock;
                    btn.onclick=()=>{
                        const current=lines.find(line=>line.inventory_id===item.id);
                        if (current) {current.quantity++; current.price=Number(item.sell_price);}
                        else lines.push({inventory_id:item.id,name:item.name,price:Number(item.sell_price),quantity:1});
                        search.value='';
                        results.replaceChildren();
                        render();
                    };
                    results.appendChild(btn);
                }
            },220);
        };
    }
    for (const form of root.querySelectorAll('.service-flow form')) {
        form.onsubmit=async e=>{
            e.preventDefault();
            const action=form.dataset.action;
            const body=Object.fromEntries(new FormData(form));
            body.version=s.version;
            if (action==='estimate') {
                delete body.item;
                body.fee=Number(body.fee);
                body.parts=lines.map(({inventory_id,quantity,price})=>({inventory_id,quantity,price}));
            } else if (action==='decision') {
                body.estimate_id=last.id;
                body.decision=e.submitter?.value;
                if (!body.decision || !confirm('Simpan keputusan pelanggan untuk estimasi v'+last.revision+' sebesar '+formatRupiah(last.total)+'?')) return;
            } else body.outcome=e.submitter?.value;
            const buttons=form.querySelectorAll('button');
            buttons.forEach(b=>b.disabled=true);
            const r=await api(BASE_URL+'/api/services.php?action='+action+'&id='+s.id,{method:'PUT',body});
            buttons.forEach(b=>b.disabled=false);
            if (!r.success) return toast.error(r.message);
            location.assign(BASE_URL+'/workshop.php?id='+s.id);
        };
    }
}
