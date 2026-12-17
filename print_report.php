<?php
// ================================================================
// PRINT REPORT — Universal Print Handler
// Sistem Pemeliharaan & Monitoring IT
// ================================================================
session_start();
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'Super Admin') {
    header("Location: login.php"); exit;
}

$conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");
if (!$conn) die("Koneksi database gagal: " . mysqli_connect_error());
mysqli_set_charset($conn, "utf8mb4");

function esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

$type      = $_GET['type']  ?? 'barang';   // barang | jadwal | user | audit
$dari      = $_GET['dari']  ?? '';
$sampai    = $_GET['sampai'] ?? '';
$tahun     = $_GET['tahun'] ?? date('Y');

// ── Ambil setting penanda tangan ──────────────────────────────
$setting_res = mysqli_query($conn,
    "SELECT setting_key, setting_value FROM app_settings
     WHERE setting_key IN ('nama_mentor','jabatan_mentor','nama_teknisi','jabatan_teknisi','kota_ba','nama_perusahaan')");
$cfg = ['nama_perusahaan'=>'PT Nexora Teknologi Nusantara','kota_ba'=>'Gresik',
        'nama_mentor'=>'','jabatan_mentor'=>'Asman Senior System Owner',
        'nama_teknisi'=>'','jabatan_teknisi'=>'Technician Teknologi & Informasi'];
if ($setting_res) while ($r = mysqli_fetch_assoc($setting_res)) $cfg[$r['setting_key']] = $r['setting_value'];

// ── Query data sesuai tipe ────────────────────────────────────
$rows = [];
$title_doc = '';
$subtitle  = '';
$cols      = [];

// Bantu fungsi filter tanggal
function tgl_where($field, $dari, $sampai) {
    $w = [];
    if ($dari)   $w[] = "DATE($field) >= '" . mysqli_real_escape_string($GLOBALS['conn'], $dari)   . "'";
    if ($sampai) $w[] = "DATE($field) <= '" . mysqli_real_escape_string($GLOBALS['conn'], $sampai) . "'";
    return $w ? ('AND ' . implode(' AND ', $w)) : '';
}

switch ($type) {

    // ── BARANG ────────────────────────────────────────────────
case 'barang':
    $title_doc = 'LAPORAN DATA BARANG & INVENTARIS IT';
    $subtitle  = 'Rekap Barang yang Telah Diperbarui';
    $tgl_filter = tgl_where('al.created_at', $dari, $sampai);
    $res = mysqli_query($conn,
        "SELECT b.*,
                al.created_at AS tgl_edit,
                al.username   AS diedit_oleh,
                al.aksi       AS aksi_edit
         FROM barang b
         INNER JOIN (
             SELECT id_target, MAX(created_at) AS created_at, username, aksi
             FROM audit_log
             WHERE modul = 'barang'
             GROUP BY id_target
         ) al ON al.id_target = b.id_barang
         WHERE 1=1 $tgl_filter
         ORDER BY al.created_at DESC"
    );
    $cols = ['No','Kode Barang','Nama Barang','Jenis','Lokasi','Stok','Diedit Oleh','Terakhir Diedit','Harga Satuan','Nilai Total'];
    $total_nilai = 0;
    while ($r = mysqli_fetch_assoc($res)) {
        $rows[] = $r;
        $total_nilai += (float)($r['harga'] ?? 0) * (int)($r['stok'] ?? 0);
    }
    break;
    
    
    // ── JADWAL MAINTENANCE ────────────────────────────────────
case 'jadwal':
    $title_doc = 'LAPORAN JADWAL MAINTENANCE IT';
    $subtitle  = 'Rekap Jadwal Pemeliharaan yang Telah Diedit';
    $tgl_filter = tgl_where('al.created_at', $dari, $sampai);
    $res = mysqli_query($conn,
        "SELECT jm.*,
                al.created_at  AS tgl_edit,
                al.username    AS diedit_oleh,
                al.aksi        AS aksi_edit
         FROM jadwal_maintenance jm
         INNER JOIN (
             SELECT id_target, MAX(created_at) AS created_at, username, aksi
             FROM audit_log
             WHERE modul = 'jadwal_maintenance'
             GROUP BY id_target
         ) al ON al.id_target = jm.id_jadwal
         WHERE 1=1 $tgl_filter
         ORDER BY al.created_at DESC"
    );
    $cols = ['No','Nama Perangkat','Jenis','Lokasi','Tgl Jadwal','Terakhir Diedit','Diedit Oleh','Status'];
    while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
    break;

    // ── USER ──────────────────────────────────────────────────
case 'user':
    $title_doc = 'LAPORAN DATA PENGGUNA SISTEM';
    $subtitle  = 'Rekap Pengguna yang Telah Diedit';
    $tgl_filter = tgl_where('al.created_at', $dari, $sampai);
    $res = mysqli_query($conn,
        "SELECT u.*,
                al.created_at AS tgl_edit,
                al.username   AS diedit_oleh,
                al.aksi       AS aksi_edit
         FROM users u
         INNER JOIN (
             SELECT id_target, MAX(created_at) AS created_at, username, aksi
             FROM audit_log
             WHERE modul = 'users'
             GROUP BY id_target
         ) al ON al.id_target = u.id_user
         WHERE 1=1 $tgl_filter
         ORDER BY al.created_at DESC"
    );
    $cols = ['No','Username','Role','Status','Diedit Oleh','Terakhir Diedit'];
    while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
    break;

    // ── AUDIT TRAIL ───────────────────────────────────────────
    case 'audit':
        $title_doc = 'LAPORAN AUDIT TRAIL';
        $subtitle  = 'Rekam Jejak Seluruh Aktivitas & Perubahan Sistem';
        $tgl_filter = tgl_where('created_at', $dari, $sampai);
        $res = mysqli_query($conn, "SELECT * FROM audit_log WHERE 1=1 $tgl_filter ORDER BY created_at DESC LIMIT 500");
        $cols = ['No','Username','Role','Aksi','Modul','ID Target','IP Address','Waktu'];
        while ($r = mysqli_fetch_assoc($res)) $rows[] = $r;
        break;
}

$total_rows = count($rows);
$now_str    = date('d F Y, H:i') . ' WIB';
$cetak_oleh = esc($_SESSION['username']);

// ── Status badge helper ───────────────────────────────────────
function status_color($s) {
    $s = strtolower($s ?? '');
    if (in_array($s, ['aktif','active','selesai','done'])) return '#065f46;background:#d1fae5;border:1px solid #6ee7b7';
    if (in_array($s, ['pending','dijadwalkan','scheduled'])) return '#92400e;background:#fef3c7;border:1px solid #fcd34d';
    if (in_array($s, ['nonaktif','inactive','batal','cancel'])) return '#9f1239;background:#ffe4e6;border:1px solid #fda4af';
    return '#374151;background:#f1f5f9;border:1px solid #e2e8f0';
}
function aksi_color($a) {
    $a = strtoupper($a ?? '');
    if (str_contains($a,'HAPUS')||str_contains($a,'DELETE')) return '#9f1239;background:#ffe4e6;border:1px solid #fda4af';
    if (str_contains($a,'TAMBAH')||str_contains($a,'ADD')||str_contains($a,'CREATE')) return '#065f46;background:#d1fae5;border:1px solid #6ee7b7';
    if (str_contains($a,'EDIT')||str_contains($a,'UPDATE')||str_contains($a,'UBAH')) return '#1d4ed8;background:#dbeafe;border:1px solid #93c5fd';
    return '#374151;background:#f1f5f9;border:1px solid #e2e8f0';
}

// ── Statistik ringkasan ───────────────────────────────────────
$stats = [];
if ($type === 'barang') {
    $stok_kritis = count(array_filter($rows, fn($r) => (int)($r['stok']??0) <= 1));
    $stats = [
        ['label'=>'Total Item','val'=>$total_rows,'color'=>'#1d4ed8'],
        ['label'=>'Nilai Total','val'=>'Rp ' . number_format($total_nilai,0,',','.'), 'color'=>'#059669'],
        ['label'=>'Stok Kritis','val'=>$stok_kritis,'color'=>'#dc2626'],
    ];
} elseif ($type === 'jadwal') {
    $selesai   = count(array_filter($rows, fn($r) => strtolower($r['status']??'') === 'selesai'));
    $pending   = count(array_filter($rows, fn($r) => strtolower($r['status']??'') === 'pending'));
    $stats = [
        ['label'=>'Total Jadwal','val'=>$total_rows,'color'=>'#1d4ed8'],
        ['label'=>'Selesai','val'=>$selesai,'color'=>'#059669'],
        ['label'=>'Pending','val'=>$pending,'color'=>'#d97706'],
    ];
} elseif ($type === 'user') {
    $aktif = count(array_filter($rows, fn($r) => strtolower($r['status']??'aktif') === 'aktif'));
    $stats = [
        ['label'=>'Total User','val'=>$total_rows,'color'=>'#1d4ed8'],
        ['label'=>'Aktif','val'=>$aktif,'color'=>'#059669'],
    ];
} elseif ($type === 'audit') {
    $unique_u = count(array_unique(array_column($rows, 'username')));
    $stats = [
        ['label'=>'Total Log','val'=>$total_rows,'color'=>'#1d4ed8'],
        ['label'=>'User Terlibat','val'=>$unique_u,'color'=>'#7c3aed'],
    ];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title><?= esc($title_doc) ?> — PT. Nexora Teknologi Nusantara</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:'Plus Jakarta Sans',sans-serif;background:#f0f4f8;color:#1a202c;font-size:13px;padding:20px}
.page-wrapper{max-width:1100px;margin:0 auto;background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 8px 32px rgba(0,0,0,0.12)}

/* ── PRINT TOOLBAR (hanya di layar) ── */
.screen-toolbar{background:linear-gradient(135deg,#1d4ed8,#3b82f6);padding:14px 24px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.screen-toolbar .tb-left{display:flex;align-items:center;gap:12px}
.screen-toolbar .tb-title{color:#fff;font-weight:700;font-size:14px}
.screen-toolbar .tb-sub{color:rgba(255,255,255,0.75);font-size:11.5px;margin-top:2px}
.btn-print{display:inline-flex;align-items:center;gap:7px;padding:9px 20px;border-radius:8px;border:none;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s}
.btn-print.primary{background:#fff;color:#1d4ed8;box-shadow:0 2px 8px rgba(0,0,0,0.15)}
.btn-print.primary:hover{background:#eff6ff}
.btn-print.secondary{background:rgba(255,255,255,0.15);color:#fff;border:1px solid rgba(255,255,255,0.35)}
.btn-print.secondary:hover{background:rgba(255,255,255,0.25)}

/* ── DOCUMENT AREA ── */
.doc-area{padding:28px 32px 32px}

/* ── KOP SURAT ── */
.kop{display:flex;align-items:stretch;border:2.5px solid #1d4ed8;border-radius:12px;overflow:hidden;margin-bottom:18px}
.kop-logo{background:linear-gradient(160deg,#1d4ed8 0%,#2563eb 60%,#3b82f6 100%);padding:16px 22px;display:flex;flex-direction:column;align-items:center;justify-content:center;min-width:130px}
.kop-logo-icon{width:52px;height:52px;background:rgba(255,255,255,0.18);border-radius:50%;border:2px solid rgba(255,255,255,0.4);display:flex;align-items:center;justify-content:center;font-size:22px;margin-bottom:8px}
.kop-logo-name{color:#fff;font-weight:800;font-size:10px;letter-spacing:.05em;text-align:center;line-height:1.4}
.kop-center{flex:1;padding:14px 22px;display:flex;flex-direction:column;justify-content:center;background:#fff;border-left:1px solid #dbeafe}
.kop-divisi{font-size:8px;font-weight:700;color:#3b82f6;letter-spacing:.12em;text-transform:uppercase;margin-bottom:4px}
.kop-title{font-size:18px;font-weight:800;color:#1a202c;letter-spacing:-.02em;line-height:1.1}
.kop-subtitle{font-size:9.5px;color:#64748b;margin-top:5px}
.kop-meta{display:flex;gap:16px;margin-top:10px;flex-wrap:wrap}
.kop-meta span{font-size:8px;color:#475569;display:flex;align-items:center;gap:3px}
.kop-right{background:#f0f7ff;border-left:2px solid #bfdbfe;padding:14px 18px;display:flex;flex-direction:column;justify-content:center;gap:7px;min-width:160px}
.kop-right .kr-title{font-size:8px;font-weight:700;color:#3b82f6;text-transform:uppercase;letter-spacing:.1em;margin-bottom:2px}
.kop-right .kr-row{display:flex;justify-content:space-between;align-items:center;gap:12px}
.kop-right .kr-row span:first-child{font-size:8.5px;color:#475569}
.kop-right .kr-row span:last-child{font-size:11px;font-weight:800}

/* ── RAINBOW LINE ── */
.rainbow{height:3px;background:linear-gradient(90deg,#1d4ed8,#3b82f6,#06b6d4,#10b981,#f59e0b);border-radius:2px;margin-bottom:18px}

/* ── STAT CARDS ── */
.stat-grid{display:flex;gap:12px;margin-bottom:18px;flex-wrap:wrap}
.stat-card{flex:1;min-width:120px;padding:14px 18px;border-radius:10px;border:1.5px solid #e2e8f0;background:#f8fafc;position:relative;overflow:hidden}
.stat-card::after{content:'';position:absolute;top:-20px;right:-20px;width:70px;height:70px;border-radius:50%;opacity:.1}
.stat-label{font-size:9.5px;font-weight:700;color:#718096;text-transform:uppercase;letter-spacing:.08em;margin-bottom:6px}
.stat-val{font-size:22px;font-weight:800;line-height:1}
.stat-filter-info{background:linear-gradient(135deg,#eff6ff,#f0fdf4);border:1px solid #bfdbfe;border-radius:8px;padding:8px 14px;margin-bottom:16px;font-size:11px;color:#1d4ed8;font-weight:600;display:flex;align-items:center;gap:8px}

/* ── TABLE ── */
.tbl-wrap{overflow-x:auto;border-radius:10px;border:1px solid #e2e8f0}
table{width:100%;border-collapse:collapse;font-size:12px;border:1px solid #e2e8f0}
thead th{background:#1d4ed8;color:#fff;font-size:9px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;padding:10px 12px;text-align:center;white-space:nowrap;border:1px solid #3b82f6}
thead th:first-child{border-radius:0}
tbody tr{border-bottom:1px solid #e2e8f0;transition:background .1s}
tbody tr:last-child{border-bottom:1px solid #e2e8f0}
tbody tr:nth-child(even){background:#f8fafc}
tbody tr:hover{background:#eff6ff}
tbody td{padding:9px 12px;vertical-align:middle;text-align:center;border:1px solid #e2e8f0;color:#1a202c}
.badge{display:inline-flex;align-items:center;padding:2px 9px;border-radius:20px;font-size:10px;font-weight:600;white-space:nowrap}
.mono{font-family:'Courier New',monospace;font-size:11px;color:#1a202c}
.text-right{text-align:right}
.stok-kritis{color:#dc2626;font-weight:700}

/* ── FOOTER DOKUMEN ── */
.doc-footer{margin-top:24px;padding-top:14px;border-top:2px solid #e2e8f0}
.doc-footer-top{display:flex;justify-content:space-between;align-items:flex-start;flex-wrap:wrap;gap:16px;margin-bottom:14px}
.doc-footer .ft-label{font-size:9px;font-weight:700;color:#718096;text-transform:uppercase;letter-spacing:.08em;margin-bottom:4px}
.doc-footer .ft-name{font-size:12px;font-weight:700;color:#1a202c;border-top:1px solid #1a202c;display:inline-block;padding-top:4px;margin-top:40px;min-width:160px}
.doc-footer .ft-jabatan{font-size:10px;color:#64748b;margin-top:2px}
.doc-footer-bottom{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
.doc-footer-bottom .ft-copy{font-size:8px;color:#a0aec0}

/* ══ PRINT ══ */
@media print {
    *{-webkit-print-color-adjust:exact !important;print-color-adjust:exact !important}
    @page{size:A4 landscape;margin:10mm 12mm;margin-top:5mm;}
    @page {size:A4 landscape;margin:10mm 12mm;}
@media print {
    *{-webkit-print-color-adjust:exact !important;print-color-adjust:exact !important}
    @page{
        size:A4 landscape;
        margin:10mm 12mm;
        margin-header:0;
        margin-footer:0;
    }
    head, header, footer { display: none !important; }
    body{background:#fff !important;padding:0;margin:0}

    body{background:#fff !important;padding:0}
    .screen-toolbar{display:none !important}
    .page-wrapper{max-width:none;border-radius:0;box-shadow:none}
    .doc-area{padding:0}
    table{page-break-inside:auto}
    thead{display:table-header-group}
    tr{page-break-inside:avoid}
    .stat-card{border:1.5px solid #e2e8f0 !important}
}
@media(max-width:700px){
    .kop{flex-direction:column}
    .kop-right{min-width:auto;border-left:none;border-top:2px solid #bfdbfe}
    .stat-grid{flex-direction:column}
}
</style>
</head>
<body>
<div class="page-wrapper">

    <!-- TOOLBAR (hanya di layar) -->
    <div class="screen-toolbar">
        <div class="tb-left">
            <div>
                <div class="tb-title">🖨️ Preview Laporan — <?= esc($title_doc) ?></div>
                <div class="tb-sub">Total <?= $total_rows ?> data · Update terakhir: <?= $now_str ?></div>
            </div>
        </div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <button class="btn-print secondary" onclick="window.close()">✕ Tutup</button>
            <button class="btn-print primary" onclick="window.print()">
                🖨️ Cetak / Save PDF
            </button>
        </div>
    </div>

    <div class="doc-area">

        <!-- KOP SURAT -->
        <div class="kop">
            <div class="kop-logo" style="padding:10px 16px;min-width:120px;display:flex;align-items:center;justify-content:center;background:#fff;border-right:2px solid #dbeafe">
                <img src="nexora.jpg" alt="Logo Nexora" style="max-width:90px;max-height:70px;object-fit:contain">
            </div>


            <div class="kop-center">
                <div class="kop-divisi">Divisi IT — Sistem Pemeliharaan & Monitoring</div>
                <div class="kop-title"><?= esc($title_doc) ?></div>
                <div class="kop-subtitle"><?= esc($subtitle) ?></div>
                <div class="kop-meta">
                    <span><strong>Tgl Cetak:</strong>&nbsp;<?= date('d F Y') ?></span>
                    <span><strong>Jam:</strong>&nbsp;<?= date('H:i') ?> WIB</span>
                    <span><strong>Oleh:</strong>&nbsp;<?= $cetak_oleh ?> (Super Admin)</span>
                    <?php if ($dari || $sampai): ?>
                    <span><strong>Periode:</strong>&nbsp;<?= esc($dari ?: '—') ?> s/d <?= esc($sampai ?: '—') ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>


        <!-- TABLE -->
        <div class="tbl-wrap">
        <table>
            <thead>
                <tr>
                <?php foreach ($cols as $c): ?>
                    <th><?= esc($c) ?></th>
                <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
            <?php if (empty($rows)): ?>
                <tr><td colspan="<?= count($cols) ?>" style="text-align:center;padding:32px;color:#a0aec0">Tidak ada data ditemukan</td></tr>
            <?php else: ?>

            <?php
            $no = 1;
            foreach ($rows as $r):
            ?>
            <tr>
                <td style="color:#1a202c;font-size:11px"><?= $no++ ?></td>

                <?php if ($type === 'barang'): ?>
                    <td class="mono"><?= esc($r['kode_barang'] ?? '—') ?></td>
                    <td style="font-weight:600;max-width:240px"><?= esc($r['nama_barang'] ?? '—') ?></td>
                    <td><?= esc($r['jenis'] ?? '—') ?></td>
                    <td><?= esc($r['lokasi'] ?? '—') ?></td>
                    <td style="color:#1a202c">
                    <?= (int)($r['stok'] ?? 0) ?> unit 
                </td>
                   <td style="color:#1a202c;font-size:11px"><?= esc($r['diedit_oleh'] ?? '—') ?></td>
                        <td style="color:#1a202c;font-size:11px;text-align:center">
                    <?php if ($r['tgl_edit']): ?>
                        <div><?= date('d/m/Y', strtotime($r['tgl_edit'])) ?></div>
                        <div style="font-size:10px;color:#718096"><?= date('H:i', strtotime($r['tgl_edit'])) ?> WIB</div>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
                        <td class="text-right">Rp <?= number_format((float)($r['harga']??0),0,',','.') ?></td>
                        <td class="text-right" style="font-weight:700">Rp <?= number_format((float)($r['harga']??0)*(int)($r['stok']??0),0,',','.') ?></td>
                <?php elseif ($type === 'jadwal'): ?>
    <td style="font-weight:600"><?= esc($r['nama_perangkat'] ?? '—') ?></td>
   <td><?= esc($r['jenis'] ?? '—') ?></td>
    <td><?= esc($r['lokasi'] ?? '—') ?></td>

<td style="white-space:nowrap;color:#1a202c;text-align:center">
    <?= $r['tanggal_maintenance'] ? date('d/m/Y', strtotime($r['tanggal_maintenance'])) : '—' ?>
</td>

<td style="white-space:nowrap;text-align:center">
    <?php
    $tgl_edit = $r['tgl_edit'] ?? $r['updated_at'] ?? $r['created_at'] ?? null;
    if ($tgl_edit):
    ?>
    <div style="color:#1a202c"><?= date('d/m/Y', strtotime($tgl_edit)) ?></div>
    <div style="font-size:10px;color:#718096"><?= date('H:i', strtotime($tgl_edit)) ?> WIB</div>
    <?php else: ?>
    <span style="color:#a0aec0">—</span>
    <?php endif; ?>
</td>

<td style="font-size:11px">
    <?php if (!empty($r['diedit_oleh'])): ?>
    <div><?= esc($r['diedit_oleh']) ?></div>
    <?php else: ?>
    <span style="color:#a0aec0">—</span>
    <?php endif; ?>
</td>

<td><span class="badge" style="color:<?= status_color($r['status']??'') ?>"><?= esc(ucfirst($r['status'] ?? '—')) ?></span></td>

              <?php elseif ($type === 'user'): ?>
                    <td style="font-weight:700"><?= esc($r['username'] ?? '—') ?></td>
                    <td>
                        <?php
                        $rc = $r['role']==='Super Admin'?'#7c3aed;background:#ede9fe;border:1px solid #c4b5fd'
                            :($r['role']==='Admin'?'#1d4ed8;background:#dbeafe;border:1px solid #93c5fd'
                            :'#0f766e;background:#ccfbf1;border:1px solid #5eead4');
                        ?>
                        <span class="badge" style="color:<?= $rc ?>"><?= esc($r['role'] ?? '—') ?></span>
                    </td>
                    <td><span class="badge" style="color:<?= status_color($r['status']??'aktif') ?>"><?= esc(ucfirst($r['status']??'Aktif')) ?></span></td>
                    <td style="color:#1a202c;font-size:11px"><?= esc($r['diedit_oleh'] ?? '—') ?></td>
                        <td style="color:#1a202c;font-size:11px;text-align:center">
                            <?php if (!empty($r['tgl_edit'])): ?>
                                <div><?= date('d/m/Y', strtotime($r['tgl_edit'])) ?></div>
                                <div style="font-size:10px;color:#718096"><?= date('H:i', strtotime($r['tgl_edit'])) ?> WIB</div>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>                <?php elseif ($type === 'audit'): ?>
                    <td style="font-weight:600"><?= esc($r['username'] ?? '—') ?></td>
                    <td>
                        <?php
                        $rc = $r['role']==='Super Admin'?'#7c3aed;background:#ede9fe;border:1px solid #c4b5fd'
                            :($r['role']==='Admin'?'#1d4ed8;background:#dbeafe;border:1px solid #93c5fd'
                            :'#0f766e;background:#ccfbf1;border:1px solid #5eead4');
                        ?>
                        <span class="badge" style="color:<?= $rc ?>"><?= esc($r['role'] ?? '—') ?></span>
                    </td>
                    <td><span class="badge" style="color:<?= aksi_color($r['aksi']??'') ?>"><?= esc($r['aksi'] ?? '—') ?></span></td>
                    <td><?= esc($r['modul'] ?? '—') ?></td>
                    <td class="mono"><?= $r['id_target'] !== null ? '#'.(int)$r['id_target'] : '—' ?></td>
                    <td class="mono"><?= esc($r['ip_address'] ?? '—') ?></td>
                    <td style="color:#1a202c;font-size:11px;text-align:center">
                        <?php if ($r['created_at']): ?>
                            <div><?= date('d/m/Y', strtotime($r['created_at'])) ?></div>
                            <div style="font-size:10px;color:#718096"><?= date('H:i', strtotime($r['created_at'])) ?> WIB</div>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                <?php endif; ?>

            </tr>
            <?php endforeach; ?>
            <?php endif; ?>

            <?php if ($type === 'barang' && !empty($rows)): ?>
                <tr style="background:#1d4ed8;color:#fff;font-weight:700">
                <td colspan="9" style="padding:10px 12px;text-align:right;font-size:11px;letter-spacing:.05em;color:rgba(255,255,255,0.8);vertical-align:middle">TOTAL NILAI INVENTARIS</td>
                <td style="padding:10px 12px;font-size:13px;color:#fff;text-align:right;white-space:nowrap;vertical-align:middle">Rp <?= number_format($total_nilai,0,',','.') ?></td>
            </tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>

    </div><!-- /.doc-area -->
</div><!-- /.page-wrapper -->

<script>
// Auto print jika parameter autoprint=1
<?php if (($_GET['autoprint'] ?? '') === '1'): ?>
window.addEventListener('load', () => setTimeout(() => window.print(), 600));
<?php endif; ?>
</script>
</body>
</html>