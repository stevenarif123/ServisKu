<?php
require_once 'includes/auth.php';
require_once 'includes/db.php';
enforce_role(['admin', 'manajer']);
$title = "Pengaturan Promo";
require_once 'templates/header.php';
require_once 'templates/sidebar.php';

// Ambil list item untuk dropdown
$inventory = db_query("SELECT id, name FROM inventory WHERE is_active = 1 AND type = 'product' OR type='sparepart' OR category != '' ORDER BY name ASC");
if (empty($inventory)) {
     $inventory = db_query("SELECT id, name FROM inventory WHERE is_active = 1 ORDER BY name ASC");
}
?>

<div class="container-fluid">
    <div class="card shadow mb-4">
        <div class="card-header py-3 d-flex justify-content-between align-items-center">
            <h6 class="m-0 font-weight-bold text-primary">Daftar Promo</h6>
            <button class="btn btn-primary btn-sm" onclick="showForm()">
                <i class="fas fa-plus"></i> Tambah Promo
            </button>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-bordered" id="promoTable">
                    <thead>
                        <tr>
                            <th>Nama Promo</th>
                            <th>Tipe</th>
                            <th>Min. Belanja</th>
                            <th>Reward</th>
                            <th>Periode</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <!-- Diisi via Ajax -->
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Modal Form Promo -->
<div class="modal fade" id="promoModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-lg" role="document">
        <form id="promoForm">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Tambah Promo</h5>
                    <button class="close" type="button" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="id" id="promo_id">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label>Nama Promo <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="name" id="promo_name" required>
                        </div>
                        <div class="col-md-6 form-group">
                            <label>Tipe Promo <span class="text-danger">*</span></label>
                            <select class="form-control" name="type" id="promo_type" onchange="toggleRewardFields()" required>
                                <option value="free_item">Barang Gratis</option>
                                <option value="discount_percent">Diskon (%)</option>
                                <option value="discount_nominal">Diskon Nominal (Rp)</option>
                            </select>
                        </div>
                    </div>
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>Min. Belanja (Rp) <span class="text-danger">*</span></label>
                            <div class="input-group">
                                <div class="input-group-prepend">
                                    <span class="input-group-text">Rp</span>
                                </div>
                                <input type="number" class="form-control" name="min_spend" id="promo_min_spend" required>
                            </div>
                        </div>
                        
                        <div class="col-md-8 form-group" id="field-reward-item">
                            <label>Barang Reward</label>
                            <select class="form-control" name="reward_item_id" id="promo_reward_item">
                                <option value="">-- Pilih Barang--</option>
                                <?php foreach($inventory as $item): ?>
                                    <option value="<?= $item['id'] ?>"><?= htmlspecialchars($item['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-8 form-group" id="field-reward-value" style="display:none;">
                            <label>Nilai Diskon</label>
                            <input type="number" class="form-control" name="reward_value" id="promo_reward_value" placeholder="Misal: 10 untuk 10%">
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-4 form-group">
                            <label>Mulai Tanggal</label>
                            <input type="date" class="form-control" name="start_date" id="promo_start">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>Sampai Tanggal</label>
                            <input type="date" class="form-control" name="end_date" id="promo_end">
                        </div>
                        <div class="col-md-4 form-group">
                            <label>Status</label>
                            <select class="form-control" name="is_active" id="promo_status">
                                <option value="1">Aktif</option>
                                <option value="0">Draft/Tidak Aktif</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-secondary" type="button" data-dismiss="modal">Batal</button>
                    <button class="btn btn-primary" type="submit">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<?php require_once 'templates/footer.php'; ?>

<script>
function toggleRewardFields() {
    const type = $('#promo_type').val();
    if(type === 'free_item') {
        $('#field-reward-item').show();
        $('#field-reward-value').hide();
        $('#promo_reward_item').prop('required', true);
        $('#promo_reward_value').prop('required', false);
    } else {
        $('#field-reward-item').hide();
        $('#field-reward-value').show();
        $('#promo_reward_item').prop('required', false);
        $('#promo_reward_value').prop('required', true);
    }
}

function loadPromos() {
    $.get('api/promotions.php?action=list', function(res) {
        if(res.success) {
            let html = '';
            res.data.forEach(p => {
                let status = p.is_active == 1 ? '<span class="badge badge-success">Aktif</span>' : '<span class="badge badge-secondary">Tidak Aktif</span>';
                
                let tipeStr = p.type;
                if(p.type === 'free_item') tipeStr = 'Barang Gratis';
                if(p.type === 'discount_percent') tipeStr = 'Diskon %';
                if(p.type === 'discount_nominal') tipeStr = 'Diskon Rp';
                
                let rewardStr = '';
                if(p.type === 'free_item') {
                    rewardStr = p.reward_item_name ? p.reward_item_name : '-';
                } else if(p.type === 'discount_percent') {
                     rewardStr = p.reward_value + '%';
                } else {
                     rewardStr = 'Rp' + parseFloat(p.reward_value).toLocaleString('id-ID');
                }

                html += `<tr>
                    <td>${p.name}</td>
                    <td>${tipeStr}</td>
                    <td>Rp ${parseFloat(p.min_spend).toLocaleString('id-ID')}</td>
                    <td>${rewardStr}</td>
                    <td>${p.start_date || '-'} s/d ${p.end_date || '-'}</td>
                    <td>${status}</td>
                    <td>
                        <button class="btn btn-sm btn-info" onclick='editForm(${JSON.stringify(p)})'><i class="fas fa-edit"></i></button>
                        <button class="btn btn-sm btn-danger" onclick='deletePromo(${p.id})'><i class="fas fa-trash"></i></button>
                    </td>
                </tr>`;
            });
            $('#promoTable tbody').html(html);
        }
    });
}

function showForm() {
    $('#promoForm')[0].reset();
    $('#promo_id').val('');
    $('#modalTitle').text('Tambah Promo');
    toggleRewardFields();
    $('#promoModal').modal('show');
}

function editForm(data) {
    $('#promoForm')[0].reset();
    $('#promo_id').val(data.id);
    $('#promo_name').val(data.name);
    $('#promo_type').val(data.type);
    $('#promo_min_spend').val(data.min_spend);
    $('#promo_reward_item').val(data.reward_item_id);
    $('#promo_reward_value').val(data.reward_value);
    $('#promo_start').val(data.start_date);
    $('#promo_end').val(data.end_date);
    $('#promo_status').val(data.is_active);
    $('#modalTitle').text('Edit Promo');
    toggleRewardFields();
    $('#promoModal').modal('show');
}

$('#promoForm').submit(function(e) {
    e.preventDefault();
    let id = $('#promo_id').val();
    let action = id ? 'update' : 'create';
    
    $.post('api/promotions.php?action='+action, $(this).serialize(), function(res) {
        if(res.success) {
            $('#promoModal').modal('hide');
            loadPromos();
        } else {
            alert(res.message);
        }
    });
});

function deletePromo(id) {
    if(confirm('Yakin hapus promo ini?')) {
        $.post('api/promotions.php?action=delete', {id: id}, function(res) {
            if(res.success) loadPromos();
            else alert(res.message);
        });
    }
}

$(document).ready(function() {
    loadPromos();
});
</script>
