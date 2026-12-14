'use strict';
document.addEventListener('submit', async event => {
  const form = event.target.closest('form[data-op]');
  if (!form) return;
  event.preventDefault();
  const payload = Object.fromEntries(new FormData(form));
  const {op,method='POST',next} = form.dataset;
  const url = BASE_URL + '/api/' + op;
  const done = () => next ? location.assign(next) : location.reload();
  if (op.endsWith('receive_items')) {
    payload.items = Array.from(form.querySelectorAll('[data-line]'), row => ({
      item_id:row.dataset.line, received_qty:row.querySelector('input').value,
      serial_numbers:(row.querySelector('textarea')?.value || '').split(/[\n,]/).map(s=>s.trim()).filter(Boolean)
    }));
  }
  if (method==='POST') {
    return submitTransaction(op+':'+(payload.po_id||payload.service_id||payload.shift_id||payload.claim_id||payload.queue_id||''),url,payload,form.querySelectorAll('button'),done);
  }
  const button = form.querySelector('button');
  button.disabled = true;
  try {
    const res = await api(url,{method,body:payload});
    if (res.success) done();
    else toast.error(res.message);
  } finally { button.disabled=false; }
});
