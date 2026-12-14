<?php
define('BASE_PATH', __DIR__);
require_once BASE_PATH . '/includes/config.php';
require_once BASE_PATH . '/includes/auth.php';
require_once BASE_PATH . '/includes/db.php';
require_once BASE_PATH . '/includes/helpers.php';
requireRole(['admin']);
$pageTitle = 'Promo & Diskon';
$activePage = 'pengaturan-promo';
$inventory = db_query('SELECT id, name, stock FROM inventory WHERE is_active = 1 AND has_serial = 0 ORDER BY name, id');
require BASE_PATH . '/templates/header.php';
require BASE_PATH . '/templates/sidebar.php';
?>
<style>
.promo-panel{max-width:1200px;margin:auto;padding:clamp(14px,3vw,36px);font-size:14px;color:#192d44}
.promo-panel h1{font-size:26px;font-weight:800}.promo-panel h2{font-size:17px;font-weight:700}
.promo-panel p{color:#536478;line-height:1.6}.promo-grid{display:grid;grid-template-columns:minmax(280px,350px) minmax(0,1fr);gap:20px;margin-top:22px}
.promo-box{background:white;border:1px solid #dde4eb;border-radius:16px;padding:20px;align-self:start}
.promo-panel label{display:block;font-weight:600;margin:13px 0 0}
.promo-panel :is(input:not([type=checkbox]),select){display:block;width:100%;min-width:0;border:1px solid #bac9d8;border-radius:9px;margin-top:5px;padding:9px 10px;font-weight:400}
.promo-panel button{border:1px solid #cad6e1;border-radius:9px;padding:8px 13px;font-weight:600;font-size:13px}
.promo-panel button[type=submit]{background:#114795;color:white;border-color:#114795}
.promo-panel button:disabled{opacity:.55}.promo-panel [hidden]{display:none!important}
.promo-panel :focus-visible{outline:3px solid #498dce;outline-offset:2px}
.promo-line,.promo-actions{display:flex;flex-wrap:wrap;gap:8px;align-items:center}
.promo-line{justify-content:space-between}.promo-actions{margin-top:16px}
.promo-card{border-top:1px solid #e0e7ef;padding:17px 0}.promo-card:first-child{margin-top:15px}
.promo-card h3{font-weight:700;overflow-wrap:anywhere}.promo-card small{font-weight:600;padding:4px 9px;border-radius:6px;background:#e9eff6}
.promo-card small[data-active=true]{background:#daf5e9;color:#07583d}
.promo-panel #promo-feedback{margin-top:12px;font-weight:600;color:#126347}.promo-panel #promo-feedback[data-error=true]{color:#ad2929}
@media(max-width:860px){.promo-grid{grid-template-columns:1fr}.promo-box{min-width:0}}
</style>
<section class="promo-panel">
  <h1>Promo dan diskon</h1>
  <p>Berlaku untuk servis dan penjualan eceran. Jika beberapa promo memenuhi syarat, sistem memilih ambang belanja tertinggi, lalu ID terkecil.</p>
  <p id="promo-feedback" role="status" aria-live="polite"></p>
  <div class="promo-grid">
    <form class="promo-box" id="promo-form">
      <h2 id="promo-title">Tambah promo</h2>
      <input type="hidden" name="id" value="">
      <label>Nama promo<input name="name" required maxlength="120" placeholder="Contoh: Bonus mouse"></label>
      <label>Minimal belanja (Rp)<input name="min_spend" type="number" required min="0" step="1" value="0"></label>
      <label>Jenis promo<select name="type">
        <option value="discount_nominal">Potongan rupiah</option>
        <option value="discount_percent">Potongan persen</option>
        <option value="free_item">Bonus barang</option>
      </select></label>
      <label id="promo-number"><span>Potongan (Rp)</span><input name="reward_value" type="number"></label>
      <div id="promo-gift" hidden>
        <label>Barang bonus<select name="reward_item_id">
          <option value="">Pilih barang</option>
          <?php foreach ($inventory as $item): ?>
            <option value="<?= (int)$item['id'] ?>"><?= htmlspecialchars($item['name'], ENT_QUOTES, 'UTF-8') ?> · stok <?= (int)$item['stock'] ?></option>
          <?php endforeach; ?>
        </select></label>
        <p>Hanya barang aktif tanpa nomor seri. Ketersediaan diperiksa lagi saat transaksi.</p>
      </div>
      <label>Mulai (opsional)<input type="date" name="start_date"></label>
      <label>Berakhir (opsional)<input type="date" name="end_date"></label>
      <label><input name="is_active" type="checkbox" checked> Aktifkan promo</label>
      <div class="promo-actions"><button type="submit">Simpan promo</button><button type="reset">Batal</button></div>
    </form>
    <section class="promo-box">
      <div class="promo-line"><h2>Daftar promo</h2><button type="button" id="promo-refresh">Muat ulang</button></div>
      <div id="promo-list" aria-live="polite">Memuat promo…</div>
    </section>
  </div>
</section>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const byId = id => document.getElementById(id);
  const form = byId('promo-form');
  const field = name => form.elements.namedItem(name);
  const list = byId('promo-list');
  const money = n => 'Rp' + Number(n).toLocaleString('id-ID');
  const today = <?= json_encode(date('Y-m-d')) ?>;
  const url = <?= json_encode(BASE_URL . '/api/promotions.php?action=') ?>;
  const message = (text, error = false) => {
    byId('promo-feedback').textContent = text;
    byId('promo-feedback').dataset.error = String(error);
  };
  function mode() {
    const gift = field('type').value === 'free_item';
    const percent = field('type').value === 'discount_percent';
    byId('promo-number').hidden = gift;
    byId('promo-gift').hidden = !gift;
    byId('promo-number').querySelector('span').textContent = percent ? 'Potongan (%)' : 'Potongan (Rp)';
    const amount = field('reward_value');
    amount.disabled = gift;
    amount.required = !gift;
    amount.min = amount.step = percent ? '0.01' : '1';
    if (percent) amount.max = '100'; else amount.removeAttribute('max');
    field('reward_item_id').disabled = !gift;
    field('reward_item_id').required = gift;
    field('end_date').min = field('start_date').value;
  }
  function edit(p) {
    for (const key of ['id','name','type','min_spend','reward_value','reward_item_id','start_date','end_date'])
      field(key).value = p[key] ?? '';
    field('is_active').checked = Number(p.is_active) === 1;
    byId('promo-title').textContent = 'Ubah promo #' + p.id;
    mode();
    field('name').focus();
  }
  function element(parent, tag, label, cls = '') {
    const child = document.createElement(tag);
    child.className = cls;
    child.textContent = label;
    parent.append(child);
    return child;
  }
  async function request(action, data) {
    const result = await api(url + action, data ? {method:'POST',body:data} : {});
    if (!result.success) throw new Error(result.message || 'Gagal memproses promo.');
    return result;
  }
  async function load() {
    try {
      const result = await request('list');
      list.replaceChildren();
      if (!result.data.length) element(list, 'p', 'Belum ada promo. Tambahkan promo pertama lewat formulir.');
      for (const p of result.data) {
        const card = element(list, 'article', '', 'promo-card');
        const line = element(card, 'div', '', 'promo-line');
        element(line, 'h3', '#' + p.id + ' · ' + p.name);
        const enabled = Number(p.is_active) === 1;
        const status = !enabled ? 'Nonaktif' : p.start_date && today < p.start_date ? 'Terjadwal'
          : p.end_date && today > p.end_date ? 'Berakhir' : 'Aktif';
        element(line, 'small', status).dataset.active = String(status === 'Aktif');
        const reward = p.type === 'free_item' ? 'Bonus ' + (p.reward_item_name || 'barang tidak tersedia')
          : 'Diskon ' + (p.type === 'discount_percent' ? Number(p.reward_value) + '%' : money(p.reward_value));
        element(card, 'p', reward + ' · minimal ' + money(p.min_spend));
        element(card, 'p', (p.start_date || 'Tanpa tanggal mulai') + ' — ' + (p.end_date || 'tanpa batas akhir'));
        const actions = element(card, 'div', '', 'promo-actions');
        element(actions, 'button', 'Ubah').onclick = () => edit(p);
        const toggle = element(actions, 'button', enabled ? 'Nonaktifkan' : 'Aktifkan');
        toggle.onclick = async () => {
          toggle.disabled = true;
          try {
            const res = await request('toggle', {id:p.id});
            if (Number(field('id').value) === Number(p.id)) form.reset();
            message(res.message);
            await load();
          } catch (e) { message(e.message, true); } finally { toggle.disabled = false; }
        };
      }
    } catch (e) { list.textContent = 'Daftar promo belum tersedia.'; message(e.message, true); }
  }
  field('type').onchange = field('start_date').onchange = mode;
  form.onreset = () => setTimeout(() => {
    field('id').value = '';
    byId('promo-title').textContent = 'Tambah promo';
    mode();
  }, 0);
  form.onsubmit = async e => {
    e.preventDefault();
    const submit = form.querySelector('[type=submit]');
    submit.disabled = true;
    try {
      const data = new FormData(form);
      data.set('is_active', field('is_active').checked ? '1' : '0');
      const result = await request(field('id').value ? 'update' : 'create', data);
      message(result.message);
      form.reset();
      await load();
    } catch (error) { message(error.message, true); } finally { submit.disabled = false; }
  };
  byId('promo-refresh').onclick = load;
  mode();
  load();
});
</script>
<?php require BASE_PATH . '/templates/footer.php'; ?>
