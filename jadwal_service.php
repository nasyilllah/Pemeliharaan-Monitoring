<?php
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] != "Admin") {
    header("Location: login.php");
    exit;
}

$conn = mysqli_connect("localhost","root","","pemeliharaan_monitoring");

require_once __DIR__ . '/audit_helper.php';

$upload_dir = __DIR__ . '/uploads/foto_service/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

// ══════════════════════════════════════════════════════════
// DAFTAR LOKASI (satu sumber kebenaran)
// ══════════════════════════════════════════════════════════
$daftar_lokasi = [
    'Gedung Knowledge Center',
    'Gedung Utama (Ruang K3)',
    'Gedung Utama Lantai 2',
    'Gedung Utama Lantai 3',
    'Gedung Utama Lantai 3 (Ruang Cleaning Service)',
    'Gedung Utama Lantai 3 (Ruang Workshop TI 100.3) 24 port',
    'Gedung Utama Lantai 4 (Gudang Pengadaan)',
    'Gedung Utama Lantai 4 (Gudang SDM)',
    'Gedung Utama Lt. 1 (Ruang MDF PABX)',
    'Gedung Utama Lt. 1 (Ruang MDF PABX) Switch Blok A',
    'Gedung Utama Lt. 2 (Ruang DDC)',
    'Gedung Utama Lt. 2 (Ruang NOC)',
    'Gedung Utama Lt. 3 (Lantai Kerja Engineering)',
    'Gedung Utama Lt. 3 (Ruang NOC)',
    'Gedung Utama Lt. 3 (Ruang NOC Cadangan)',
    'Gudang Inventaris IT 4',
    'Kantor Operasional Jakarta',
    'Pos Keamanan Lobi Utama',
    'Pos Keamanan Tengah',
    'Pos Keamanan Tengah (Workshop IT)',
    'Ruang Genset & Utilitas',
    'Ruang K3',
    'Ruang NOC (Network Operation Center) Lt. 3',
    'Ruang Rapat SINFO',
    'Ruang Server Internal (Data Center)',
    'Ruang Server Internal (Shelter Blok B)',
    'Ruang Server Internal (Shelter Cadangan)',
    'Ruang Server Lokal',
];
function renderLokasiOptions($selected = '') {
    global $daftar_lokasi;
    echo '<option value="">-- Pilih Lokasi --</option>';
    foreach ($daftar_lokasi as $lok) {
        $sel = ($selected === $lok) ? ' selected' : '';
        echo '<option value="' . htmlspecialchars($lok, ENT_QUOTES) . '"' . $sel . '>'
           . htmlspecialchars($lok, ENT_QUOTES) . '</option>';
    }
}

function buatJadwalOtomatis($conn, $row) {
    $interval = (int)$row['interval_bulan'];
    if ($interval <= 0) return;

    $tgl_selesai = $row['tanggal_maintenance'];
    $tgl_berikut = date('Y-m-d', strtotime($tgl_selesai . " +{$interval} months"));

    $nama   = mysqli_real_escape_string($conn, $row['nama_perangkat']);
    $lokasi = mysqli_real_escape_string($conn, $row['lokasi'] ?? '');
    $jenis  = mysqli_real_escape_string($conn, $row['jenis']);
    $induk  = (int)$row['id_jadwal'];

    $cek = mysqli_query($conn,
        "SELECT id_jadwal FROM jadwal_maintenance
         WHERE jadwal_induk=$induk AND status != 'selesai' LIMIT 1"
    );
    if (mysqli_num_rows($cek) > 0) return;

    mysqli_query($conn,
        "INSERT INTO jadwal_maintenance
            (nama_perangkat, lokasi, tanggal_maintenance, jenis, status, interval_bulan, jadwal_induk)
         VALUES
            ('$nama','$lokasi','$tgl_berikut','$jenis','Terjadwal',$interval,$induk)"
    );
}

// ══════════════════════════════════════════════════════════
// TAMBAH
// ══════════════════════════════════════════════════════════
if (isset($_POST['action']) && $_POST['action'] == 'tambah') {
    $nama_perangkat         = mysqli_real_escape_string($conn, $_POST['nama_perangkat']);
    $lokasi                 = mysqli_real_escape_string($conn, $_POST['lokasi'] ?? '');
    $tanggal                = mysqli_real_escape_string($conn, $_POST['tanggal']);
    $jenis                  = mysqli_real_escape_string($conn, $_POST['jenis']);
    $status                 = mysqli_real_escape_string($conn, $_POST['status']);
    $interval_bulan         = (int)($_POST['interval_bulan'] ?? 0);
    $tanda_tangan_pelaksana = mysqli_real_escape_string($conn, $_POST['tanda_tangan_pelaksana'] ?? '');
    $tanda_tangan_pj        = mysqli_real_escape_string($conn, $_POST['tanda_tangan_pj'] ?? '');

    $foto_bukti = '';
    if (!empty($_FILES['foto_bukti']['name'])) {
        $ext      = pathinfo($_FILES['foto_bukti']['name'], PATHINFO_EXTENSION);
        $filename = 'foto_' . time() . '_' . uniqid() . '.' . $ext;
        $allowed  = ['jpg','jpeg','png','gif','webp'];
        if (in_array(strtolower($ext), $allowed) && $_FILES['foto_bukti']['size'] < 5*1024*1024) {
            move_uploaded_file($_FILES['foto_bukti']['tmp_name'], $upload_dir . $filename);
            $foto_bukti = $filename;
        }
    }

    mysqli_query($conn,
        "INSERT INTO jadwal_maintenance
            (nama_perangkat, lokasi, tanggal_maintenance, jenis, foto_bukti,
             tanda_tangan_pelaksana, tanda_tangan_pj, status, interval_bulan)
         VALUES
            ('$nama_perangkat','$lokasi','$tanggal','$jenis','$foto_bukti',
             '$tanda_tangan_pelaksana','$tanda_tangan_pj','$status',$interval_bulan)"
    );

    $new_id = mysqli_insert_id($conn);

    if ($status === 'selesai' && $interval_bulan > 0) {
        $r = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT * FROM jadwal_maintenance WHERE id_jadwal=$new_id"
        ));
        buatJadwalOtomatis($conn, $r);
    }

    $data_baru_jadwal = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT id_jadwal, nama_perangkat, lokasi, tanggal_maintenance, jenis, status, interval_bulan FROM jadwal_maintenance WHERE id_jadwal=$new_id"
    ));
    catat_audit($conn, 'TAMBAH JADWAL', 'jadwal_maintenance', $new_id, null, $data_baru_jadwal);

    header("Location: jadwal_service.php?msg=tambah");
    exit;
}

// ══════════════════════════════════════════════════════════
// EDIT
// ══════════════════════════════════════════════════════════
if (isset($_POST['action']) && $_POST['action'] == 'edit') {
    $id                     = (int)$_POST['id'];
    $nama_perangkat         = mysqli_real_escape_string($conn, $_POST['nama_perangkat']);
    $lokasi                 = mysqli_real_escape_string($conn, $_POST['lokasi'] ?? '');
    $tanggal                = mysqli_real_escape_string($conn, $_POST['tanggal']);
    $jenis                  = mysqli_real_escape_string($conn, $_POST['jenis']);
    $status_baru            = mysqli_real_escape_string($conn, $_POST['status']);
    $interval_bulan         = (int)($_POST['interval_bulan'] ?? 0);
    $tanda_tangan_pelaksana = mysqli_real_escape_string($conn, $_POST['tanda_tangan_pelaksana'] ?? '');
    $tanda_tangan_pj        = mysqli_real_escape_string($conn, $_POST['tanda_tangan_pj'] ?? '');

    $old = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT * FROM jadwal_maintenance WHERE id_jadwal=$id"
    ));
    $status_lama = $old['status'] ?? '';
    $foto_bukti  = $old['foto_bukti'] ?? '';

    if (!empty($_FILES['foto_bukti']['name'])) {
        $ext      = pathinfo($_FILES['foto_bukti']['name'], PATHINFO_EXTENSION);
        $filename = 'foto_' . time() . '_' . uniqid() . '.' . $ext;
        $allowed  = ['jpg','jpeg','png','gif','webp'];
        if (in_array(strtolower($ext), $allowed) && $_FILES['foto_bukti']['size'] < 5*1024*1024) {
            if ($foto_bukti && file_exists($upload_dir . $foto_bukti)) unlink($upload_dir . $foto_bukti);
            move_uploaded_file($_FILES['foto_bukti']['tmp_name'], $upload_dir . $filename);
            $foto_bukti = $filename;
        }
    }

    $ttd_pelaksana_sql = $tanda_tangan_pelaksana ? ", tanda_tangan_pelaksana='$tanda_tangan_pelaksana'" : '';
    $ttd_pj_sql        = $tanda_tangan_pj        ? ", tanda_tangan_pj='$tanda_tangan_pj'"               : '';

    mysqli_query($conn,
        "UPDATE jadwal_maintenance SET
            nama_perangkat='$nama_perangkat', lokasi='$lokasi',
            tanggal_maintenance='$tanggal', jenis='$jenis',
            foto_bukti='$foto_bukti', status='$status_baru',
            interval_bulan=$interval_bulan
            $ttd_pelaksana_sql $ttd_pj_sql
         WHERE id_jadwal=$id"
    );

    if ($status_baru === 'selesai' && $status_lama !== 'selesai') {
        $r = mysqli_fetch_assoc(mysqli_query($conn,
            "SELECT * FROM jadwal_maintenance WHERE id_jadwal=$id"
        ));
        buatJadwalOtomatis($conn, $r);
    }

    $data_baru_jadwal = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT id_jadwal, nama_perangkat, lokasi, tanggal_maintenance, jenis, status, interval_bulan FROM jadwal_maintenance WHERE id_jadwal=$id"
    ));
    catat_audit($conn, 'EDIT JADWAL', 'jadwal_maintenance', $id, [
        'nama_perangkat'      => $old['nama_perangkat'] ?? '',
        'lokasi'              => $old['lokasi']          ?? '',
        'tanggal_maintenance' => $old['tanggal_maintenance'] ?? '',
        'jenis'               => $old['jenis']           ?? '',
        'status'              => $status_lama,
        'interval_bulan'      => $old['interval_bulan']  ?? 0,
    ], $data_baru_jadwal);

    header("Location: jadwal_service.php?msg=edit");
    exit;
}

// ══════════════════════════════════════════════════════════
// HAPUS
// ══════════════════════════════════════════════════════════
if (isset($_GET['hapus'])) {
    $id  = (int)$_GET['hapus'];
    $old = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT foto_bukti FROM jadwal_maintenance WHERE id_jadwal=$id"
    ));
    $hapus_data = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT id_jadwal, nama_perangkat, lokasi, tanggal_maintenance, jenis, status, interval_bulan FROM jadwal_maintenance WHERE id_jadwal=$id"
    ));
    if (!empty($old['foto_bukti']) && file_exists($upload_dir . $old['foto_bukti'])) {
        unlink($upload_dir . $old['foto_bukti']);
    }
    mysqli_query($conn, "DELETE FROM jadwal_maintenance WHERE id_jadwal=$id");
    catat_audit($conn, 'HAPUS JADWAL', 'jadwal_maintenance', $id, $hapus_data, null);
    header("Location: jadwal_service.php?msg=hapus");
    exit;
}

// ══════════════════════════════════════════════════════════
// AMBIL DATA + FILTER
// ══════════════════════════════════════════════════════════
$search        = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$filter_status = isset($_GET['status']) ? mysqli_real_escape_string($conn, $_GET['status']) : '';

$where = "WHERE 1=1";
if ($search)        $where .= " AND (nama_perangkat LIKE '%$search%' OR jenis LIKE '%$search%' OR lokasi LIKE '%$search%')";
if ($filter_status) $where .= " AND status='$filter_status'";

$result = mysqli_query($conn,
    "SELECT * FROM jadwal_maintenance $where
     ORDER BY
         CASE WHEN status = 'selesai' THEN 1 ELSE 0 END ASC,
         nama_perangkat ASC,
         id_jadwal DESC"
);

// ══════════════════════════════════════════════════════════
// STATISTIK
// ══════════════════════════════════════════════════════════
$stat_total     = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM jadwal_maintenance"))['c'];
$stat_terjadwal = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM jadwal_maintenance WHERE status='Terjadwal' OR status='belum' OR status='proses'"))['c'];
$stat_terlewat  = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM jadwal_maintenance WHERE tanggal_maintenance < CURDATE() AND status != 'selesai'"))['c'];
$stat_selesai   = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM jadwal_maintenance WHERE status='selesai'"))['c'];
$stat_segera    = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM jadwal_maintenance WHERE tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY) AND status != 'selesai'"))['c'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jadwal Service — Sistem IT Maintenance</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>
<style>
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
    --navy: #0f1b35;
    --navy-light: #1e2d56;
    --accent: #3b82f6;
    --accent-glow: rgba(59,130,246,0.18);
    --accent-2: #06b6d4;
    --surface: #ffffff;
    --surface-2: #f8fafd;
    --surface-3: #eef2f9;
    --border: rgba(0,0,0,0.07);
    --text-primary: #0f172a;
    --text-secondary: #3f4347;
    --text-muted: #444a52;
    --red: #ef4444;
    --sidebar-w: 260px;
    --header-h: 72px;
}

body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--surface-2); color: var(--text-primary); min-height: 100vh; display: flex; }

/* ── SIDEBAR ── */
.sidebar { width: var(--sidebar-w); background: var(--navy); min-height: 100vh; display: flex; flex-direction: column; position: fixed; top: 0; left: 0; bottom: 0; z-index: 100; }
.sidebar-brand { padding: 22px 24px; border-bottom: 1px solid rgba(255,255,255,0.06); }
.sidebar-nav { padding: 20px 12px; flex: 1; }
.nav-label { font-size: 10px; font-weight: 600; color: rgba(255,255,255,0.3); letter-spacing: 0.1em; text-transform: uppercase; padding: 0 12px; margin-bottom: 8px; margin-top: 16px; }
.nav-item { display: flex; align-items: center; gap: 12px; padding: 11px 14px; border-radius: 10px; color: rgba(255,255,255,0.55); text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s; margin-bottom: 2px; }
.nav-item svg { width: 18px; height: 18px; flex-shrink: 0; }
.nav-item:hover { background: rgba(255,255,255,0.07); color: rgba(255,255,255,0.9); }
.nav-item.active { background: var(--accent-glow); color: #93c5fd; border: 1px solid rgba(59,130,246,0.25); }
.sidebar-footer { padding: 16px 12px; border-top: 1px solid rgba(255,255,255,0.06); }
.logout-btn { display: flex; align-items: center; gap: 10px; padding: 11px 14px; border-radius: 10px; background: rgba(239,68,68,0.1); color: #fca5a5; text-decoration: none; font-size: 14px; font-weight: 500; border: 1px solid rgba(239,68,68,0.2); transition: all 0.2s; }
.logout-btn:hover { background: rgba(239,68,68,0.2); }
.logout-btn svg { width: 18px; height: 18px; }

/* ── MAIN ── */
.main-wrap { margin-left: var(--sidebar-w); flex: 1; display: flex; flex-direction: column; }
.topbar { height: var(--header-h); background: var(--surface); border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; padding: 0 32px; position: sticky; top: 0; z-index: 50; }
.topbar-right { display: flex; align-items: center; gap: 16px; }
.topbar-date { font-size: 13px; color: var(--text-secondary); }
.user-chip { display: flex; align-items: center; gap: 10px; background: var(--surface-2); border: 1px solid var(--border); padding: 8px 14px 8px 10px; border-radius: 100px; }
.user-avatar { width: 32px; height: 32px; background: linear-gradient(135deg, var(--accent), var(--accent-2)); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; color: white; }
.user-chip-name { font-size: 13px; font-weight: 600; }
.user-chip-role { font-size: 11px; color: var(--text-muted); }

/* ── CONTENT ── */
.content { padding: 32px; flex: 1; }
.page-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; }
.page-title { font-size: 22px; font-weight: 700; }
.page-sub { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
.btn-primary { display: flex; align-items: center; gap: 8px; background: linear-gradient(135deg, #1d4ed8, #3b82f6); color: white; padding: 11px 20px; border-radius: 10px; font-size: 14px; font-weight: 600; border: none; cursor: pointer; font-family: inherit; text-decoration: none; transition: opacity 0.2s; box-shadow: 0 4px 14px rgba(59,130,246,0.3); }
.btn-primary:hover { opacity: 0.9; }
.btn-primary svg { width: 16px; height: 16px; }

/* ── STAT CARDS ── */
.stat-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; margin-bottom: 28px; }
.stat-card { border-radius: 16px; padding: 22px; display: flex; align-items: flex-start; gap: 14px; position: relative; overflow: hidden; transition: box-shadow 0.2s, transform 0.2s; animation: fadeUp 0.4s ease both; }
.stat-card::after  { content:''; position:absolute; top:-20px; right:-20px; width:100px; height:100px; border-radius:50%; background:rgba(255,255,255,0.08); pointer-events:none; }
.stat-card::before { content:''; position:absolute; bottom:-30px; right:30px; width:70px; height:70px; border-radius:50%; background:rgba(255,255,255,0.06); pointer-events:none; }
.stat-card:hover { box-shadow: 0 14px 40px rgba(0,0,0,0.22); transform: translateY(-4px); }
.stat-card:nth-child(1) { background: linear-gradient(135deg,#1d4ed8,#3b82f6); border:1px solid rgba(59,130,246,0.3); animation-delay:0.05s; }
.stat-card:nth-child(2) { background: linear-gradient(135deg,#6d28d9,#8b5cf6); border:1px solid rgba(139,92,246,0.3); animation-delay:0.10s; }
.stat-card:nth-child(3) { background: linear-gradient(135deg,#92400e,#f59e0b); border:1px solid rgba(245,158,11,0.3); animation-delay:0.15s; }
.stat-card:nth-child(4) { background: linear-gradient(135deg,#065f46,#10b981); border:1px solid rgba(16,185,129,0.3); animation-delay:0.20s; }
.stat-icon-wrap { width:46px; height:46px; border-radius:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0; background:rgba(255,255,255,0.2); z-index:1; }
.stat-icon-wrap svg { width:20px; height:20px; color:white; }
.stat-body { flex:1; z-index:1; }
.stat-label { font-size:11px; font-weight:600; color:rgba(255,255,255,0.75); letter-spacing:0.04em; text-transform:uppercase; margin-bottom:5px; }
.stat-value { font-size:30px; font-weight:700; color:#ffffff; line-height:1; }
.stat-desc { font-size:12px; color:rgba(255,255,255,0.6); margin-top:5px; }

/* ── INFO BOX OTOMATIS ── */
.info-box { display: flex; align-items: flex-start; gap: 12px; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 12px; padding: 14px 16px; margin-bottom: 20px; font-size: 13px; color: #1e40af; }
.info-box svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; color: #3b82f6; }
.info-box strong { font-weight: 700; display: block; margin-bottom: 3px; }

/* ── TOAST ── */
.toast { display: flex; align-items: center; gap: 10px; background: #f0fdf4; border: 1px solid #bbf7d0; color: #15803d; border-radius: 10px; padding: 12px 16px; font-size: 13px; font-weight: 500; margin-bottom: 20px; animation: fadeUp 0.3s ease; }
.toast.hapus { background: #fff1f2; border-color: #fecdd3; color: #be123c; }
.toast.otomatis { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
.toast svg { width: 16px; height: 16px; flex-shrink: 0; }

/* ── FILTER BAR ── */
.filter-bar { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
.search-input { display: flex; align-items: center; gap: 8px; background: var(--surface); border: 1px solid var(--border); border-radius: 9px; padding: 9px 14px; flex: 1; min-width: 220px; }
.search-input svg { width: 15px; height: 15px; color: var(--text-muted); flex-shrink: 0; }
.search-input input { border: none; background: transparent; font-size: 13px; font-family: inherit; color: var(--text-primary); outline: none; width: 100%; }
.search-input input::placeholder { color: var(--text-muted); }
.filter-select { background: var(--surface); border: 1px solid var(--border); border-radius: 9px; padding: 9px 14px; font-size: 13px; font-family: inherit; color: var(--text-primary); outline: none; cursor: pointer; }
.btn-filter { display: flex; align-items: center; gap: 6px; background: var(--navy); color: white; padding: 9px 16px; border-radius: 9px; font-size: 13px; font-weight: 600; border: none; cursor: pointer; font-family: inherit; }
.btn-filter:hover { background: var(--navy-light); }
.btn-reset { display: flex; align-items: center; gap: 6px; background: var(--surface); color: var(--text-secondary); border: 1px solid var(--border); padding: 9px 14px; border-radius: 9px; font-size: 13px; font-weight: 500; cursor: pointer; font-family: inherit; text-decoration: none; }
.btn-reset:hover { background: var(--surface-3); }

/* ── TABLE CARD ── */
.card { background: var(--surface); border: 1px solid var(--border); border-radius: 16px; overflow: visible; animation: fadeUp 0.4s ease both; }
.card-header { display: flex; align-items: center; justify-content: space-between; padding: 18px 24px; border-bottom: 1.5px solid #ffb74d; background: #fff3e0; border-radius: 16px 16px 0 0; }
.card-title { font-size: 15px; font-weight: 700; color: #7c3c00; }
.card-count { font-size: 12px; color: #e65100; margin-top: 2px; }
.table-wrap { overflow-x: auto; scrollbar-width: thin; scrollbar-color: #cbd5e1 #f1f5f9; }
.table-wrap::-webkit-scrollbar { height: 6px; }
.table-wrap::-webkit-scrollbar-track { background: #f1f5f9; }
.table-wrap::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 100px; }
.table-wrap::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

/* ── SCROLL FADE ── */
.scroll-fade-wrap { position: relative; }
.scroll-fade-wrap::before,
.scroll-fade-wrap::after {
    content: ''; position: absolute; top: 0; bottom: 6px; width: 32px;
    pointer-events: none; z-index: 10; opacity: 0; transition: opacity 0.2s;
}
.scroll-fade-wrap::before { left: 0; background: linear-gradient(to right, rgba(255,255,255,0.95), transparent); }
.scroll-fade-wrap::after  { right: 0; background: linear-gradient(to left, rgba(255,255,255,0.95), transparent); }
.scroll-fade-wrap:not(.at-start)::before { opacity: 1; }
.scroll-fade-wrap:not(.at-end)::after    { opacity: 1; }
.scroll-fade-wrap.no-scroll::before,
.scroll-fade-wrap.no-scroll::after { opacity: 0 !important; }

/* ── SCROLL HINT ── */
.scroll-hint { display: none; align-items: center; gap: 5px; font-size: 11px; font-weight: 600; color: #64748b; background: #f8fafc; border: 1px solid #e2e8f0; padding: 4px 10px; border-radius: 100px; }
.scroll-hint svg { width: 12px; height: 12px; }
.scroll-hint.visible { display: inline-flex; animation: hint-fade 2s ease 1s 1 both; }
@keyframes hint-fade { 0%{opacity:0} 20%{opacity:1} 80%{opacity:1} 100%{opacity:0} }

thead th:last-child { border-right: none; }
thead th:nth-child(3) { width: 170px; white-space: normal; }
tbody tr { border-bottom: 1px solid var(--border); transition: background 0.15s; }
tbody tr:last-child { border-bottom: none; }
thead th { background: #fff3e0; padding: 12px 14px; text-align: center; font-size: 11px; font-weight: 700; color: #7c3c00; letter-spacing: 0.06em; text-transform: uppercase; border-bottom: 1.5px solid #ffb74d; border-right: 1px solid #ffe0b2; white-space: nowrap; }
thead th:last-child { border-right: none; }
tbody tr:hover { background: #fff8f0 !important; }
tbody tr.row-otomatis:hover { background: #bbf7d0 !important; }
tbody tr.row-terlewat:hover { background: #fecdd3 !important; }
tbody tr.row-segera:hover { background: #fed7aa !important; }
tbody tr.row-terjadwal-auto:hover { background: #fde68a !important; }
table { width: 100%; border-collapse: collapse; border: 1px solid #ffe0b2; }
tbody td { padding: 11px 14px; font-size: 13px; color: var(--text-primary); vertical-align: middle; border-right: 1px solid #ffe0b2; }
tbody td:last-child { border-right: none; }

/* ── ROW HIGHLIGHT ── */
tbody tr.row-otomatis { background: #f0fdf4; }
tbody tr.row-otomatis:hover { background: #dcfce7; }
tbody tr.row-terjadwal-auto { background: #fffbeb; }
tbody tr.row-terjadwal-auto:hover { background: #fef3c7; }
tbody tr.row-terlewat { background: #fff1f2 !important; }
tbody tr.row-terlewat:hover { background: #ffe4e6 !important; }
tbody tr.row-segera { background: #fff7ed !important; }
tbody tr.row-segera:hover { background: #ffedd5 !important; }

.label-terlewat { display:inline-flex; align-items:center; gap:3px; font-size:10.5px; font-weight:700; color:#be123c; margin-top:3px; }
.label-segera   { display:inline-flex; align-items:center; gap:3px; font-size:10.5px; font-weight:700; color:#c2410c; margin-top:3px; }

.no-cell { font-weight: 600; color: var(--text-muted); }
.date-cell { color: var(--text-secondary); white-space: nowrap; vertical-align: middle; }
.date-cell-inner { display: flex; flex-direction: column; gap: 2px; }
.device-cell { display: flex; align-items: center; gap: 8px; }
.device-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--accent); flex-shrink: 0; }

.lokasi-badge { display:inline-flex; align-items:center; gap:4px; font-size:11px; background:#f0f9ff; color:#0369a1; padding:2px 8px; border-radius:100px; border:1px solid #bae6fd; font-weight:500; }
.lokasi-badge svg { width:10px; height:10px; }

.interval-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 11px; background: #f5f3ff; color: #6d28d9; padding: 3px 8px; border-radius: 100px; border: 1px solid #ddd6fe; font-weight: 600; }
.interval-badge svg { width: 11px; height: 11px; }

.auto-badge { display: inline-flex; align-items: center; gap: 4px; font-size: 10px; background: #fef3c7; color: #92400e; padding: 2px 7px; border-radius: 100px; border: 1px solid #fde68a; font-weight: 600; margin-left: 4px; }

.thumb-foto { width: 40px; height: 40px; border-radius: 8px; object-fit: cover; cursor: pointer; border: 1px solid var(--border); transition: transform 0.15s; }
.thumb-foto:hover { transform: scale(1.08); }
.no-foto { font-size: 11px; color: var(--text-muted); }
.ttd-preview { max-height: 36px; max-width: 80px; border: 1px solid var(--border); border-radius: 6px; background: #fff; cursor: pointer; transition: transform 0.15s; }
.ttd-preview:hover { transform: scale(1.05); }

.badge { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 100px; font-size: 12px; font-weight: 600; white-space: nowrap; }
.badge::before { content: ''; width: 6px; height: 6px; border-radius: 50%; }
.badge-belum        { background: #eff6ff; color: #1d4ed8; }
.badge-belum::before    { background: #3b82f6; }
.badge-proses       { background: #fefce8; color: #a16207; }
.badge-proses::before   { background: #eab308; }
.badge-selesai      { background: #f0fdf4; color: #15803d; }
.badge-selesai::before  { background: #22c55e; }
.badge-terjadwal    { background: #f5f3ff; color: #6d28d9; }
.badge-terjadwal::before{ background: #8b5cf6; }
.badge-ditunda      { background: #fff7ed; color: #c2410c; }
.badge-ditunda::before  { background: #f97316; }

.action-group { display: flex; gap: 5px; flex-wrap: wrap; }
.btn-edit, .btn-hapus { display: flex; align-items: center; gap: 4px; padding: 5px 10px; border-radius: 7px; font-size: 12px; font-weight: 600; border: none; cursor: pointer; font-family: inherit; text-decoration: none; transition: all 0.15s; white-space: nowrap; }
.btn-edit   { background: #eff6ff; color: #1d4ed8; }
.btn-edit:hover   { background: #dbeafe; }
.btn-hapus  { background: #fff1f2; color: #be123c; }
.btn-hapus:hover  { background: #ffe4e6; }
.btn-edit svg, .btn-hapus svg { width: 12px; height: 12px; }

.empty-state { text-align: center; padding: 60px 20px; color: var(--text-muted); }
.empty-state svg { width: 48px; height: 48px; margin-bottom: 12px; opacity: 0.4; }
.empty-state p { font-size: 14px; }

/* ── PAGINATION ── */
.pagination-wrap { display: flex; align-items: center; justify-content: space-between; padding: 16px 24px; border-top: 1px solid var(--border); background: var(--surface); border-radius: 0 0 16px 16px; flex-wrap: wrap; gap: 10px; }
.pagination-info { font-size: 13px; color: var(--text-muted); font-weight: 500; }

/* ── MODAL ── */
.modal-overlay { display: none; position: fixed; inset: 0; background: rgba(15,23,42,0.55); z-index: 200; align-items: center; justify-content: center; padding: 16px; }
.modal-overlay.open { display: flex; }
.modal { background: var(--surface); border-radius: 18px; width: 100%; max-width: 780px; max-height: 90vh; overflow-y: auto; box-shadow: 0 20px 60px rgba(0,0,0,0.2); animation: modalIn 0.25s ease; }
@keyframes modalIn { from { opacity: 0; transform: scale(0.95) translateY(10px); } to { opacity: 1; transform: scale(1) translateY(0); } }
.modal-header { display: flex; align-items: center; justify-content: space-between; padding: 20px 24px; border-bottom: 1px solid var(--border); position: sticky; top: 0; background: var(--surface); z-index: 1; border-radius: 18px 18px 0 0; }
.modal-title { font-size: 17px; font-weight: 700; }
.modal-close { width: 32px; height: 32px; border-radius: 8px; border: none; background: var(--surface-2); cursor: pointer; display: flex; align-items: center; justify-content: center; color: var(--text-muted); transition: background 0.15s; }
.modal-close:hover { background: var(--surface-3); }
.modal-close svg { width: 16px; height: 16px; }
.modal-body { padding: 24px; display: flex; flex-direction: column; gap: 16px; }
.modal-footer { display: flex; justify-content: flex-end; gap: 10px; padding: 16px 24px; border-top: 1px solid var(--border); position: sticky; bottom: 0; background: var(--surface); border-radius: 0 0 18px 18px; }

.form-group { display: flex; flex-direction: column; gap: 6px; }
.form-label { font-size: 13px; font-weight: 600; color: var(--text-primary); }
.form-hint  { font-size: 11px; color: var(--text-muted); margin-top: 2px; }
.form-input, .form-select { border: 1px solid var(--border); border-radius: 9px; padding: 10px 14px; font-size: 13px; font-family: inherit; color: var(--text-primary); background: var(--surface-2); outline: none; transition: border 0.15s; width: 100%; }
.form-input:focus, .form-select:focus { border-color: var(--accent); background: var(--surface); }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }

.interval-info { background: #f5f3ff; border: 1px solid #ddd6fe; border-radius: 9px; padding: 10px 14px; font-size: 12px; color: #6d28d9; display: flex; align-items: center; gap: 8px; }
.interval-info svg { width: 15px; height: 15px; flex-shrink: 0; }

.file-upload-area { border: 2px dashed var(--border); border-radius: 10px; padding: 20px; text-align: center; cursor: pointer; transition: all 0.2s; background: var(--surface-2); }
.file-upload-area:hover { border-color: var(--accent); background: #eff6ff; }
.file-upload-area svg { width: 28px; height: 28px; color: var(--text-muted); margin-bottom: 8px; }
.file-upload-area p { font-size: 13px; color: var(--text-muted); }
.file-upload-area span { font-size: 12px; color: var(--accent); font-weight: 600; }
.file-preview { margin-top: 10px; border-radius: 8px; max-height: 120px; max-width: 100%; object-fit: contain; display: none; border: 1px solid var(--border); }

.sig-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
.sig-col-title { font-size: 11px; font-weight: 700; color: var(--navy); text-transform: uppercase; letter-spacing: 0.06em; text-align: center; padding: 7px 10px; background: var(--surface-3); border: 1px solid var(--border); border-radius: 8px; margin-bottom: 6px; }
.sig-container { border: 1px solid var(--border); border-radius: 10px; overflow: hidden; background: #fff; }
.sig-canvas { width: 100%; height: 200px; display: block; cursor: crosshair; touch-action: none; }
.sig-toolbar { display: flex; gap: 8px; padding: 7px 10px; background: var(--surface-2); border-top: 1px solid var(--border); align-items: center; }
.sig-toolbar span { font-size: 11px; color: var(--text-muted); flex: 1; }
.btn-sig-clear { padding: 4px 10px; border-radius: 6px; border: 1px solid var(--border); background: var(--surface); font-size: 11px; font-weight: 600; color: var(--red); cursor: pointer; font-family: inherit; }
.btn-sig-clear:hover { background: #fff1f2; }

.lightbox { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 300; align-items: center; justify-content: center; }
.lightbox.open { display: flex; }
.lightbox img { max-width: 90vw; max-height: 90vh; border-radius: 12px; }
.lightbox-close { position: absolute; top: 20px; right: 24px; color: white; font-size: 32px; cursor: pointer; background: none; border: none; }

.btn-cancel { padding: 10px 18px; border-radius: 9px; border: 1px solid var(--border); background: var(--surface); font-size: 13px; font-weight: 600; color: var(--text-secondary); cursor: pointer; font-family: inherit; }
.btn-cancel:hover { background: var(--surface-2); }
.btn-submit { padding: 10px 22px; border-radius: 9px; border: none; background: linear-gradient(135deg, #1d4ed8, #3b82f6); color: white; font-size: 13px; font-weight: 600; cursor: pointer; font-family: inherit; box-shadow: 0 4px 12px rgba(59,130,246,0.3); }
.btn-submit:hover { opacity: 0.9; }

@keyframes fadeUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
</style>
</head>
<body>

<!-- SIDEBAR -->
<aside class="sidebar">
    <div class="sidebar-brand">
        <span style="font-size:18px;font-weight:700;color:white;">Dashboard</span>
    </div>
    <nav class="sidebar-nav">
        <div class="nav-label">Menu Utama</div>
        <a href="dashboard_admin.php" class="nav-item">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Dashboard
        </a>
        <a href="jadwal_service.php" class="nav-item active">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Jadwal Service
        </a>
        <a href="data_barang.php" class="nav-item">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
            Data Barang
        </a>
    </nav>
    <div class="sidebar-footer">
        <a href="logout.php" class="logout-btn">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            Keluar
        </a>
    </div>
</aside>

<!-- MAIN -->
<div class="main-wrap">
    <header class="topbar">
        <div class="topbar-left">
            <img src="/pemeliharaan_monitoring/nexora.jpg" alt="Logo" style="height:100px;width:auto;object-fit:contain;display:block;">
        </div>
        <div class="topbar-right">
            <div class="topbar-date" id="live-date"></div>
            <div class="user-chip">
                <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['username'],0,2)); ?></div>
                <div>
                    <div class="user-chip-name"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                    <div class="user-chip-role">Administrator</div>
                </div>
            </div>
        </div>
    </header>

    <main class="content">
        <div class="page-header">
            <div>
                <div class="page-title">Jadwal Service</div>
                <div class="page-sub">Beranda / Jadwal Service</div>
            </div>
            <button class="btn-primary" onclick="openModal('tambah')">
                <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                Tambah Jadwal
            </button>
        </div>

        <!-- ══ STAT CARDS ══ -->
        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-icon-wrap">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                </div>
                <div class="stat-body">
                    <div class="stat-label">Total Jadwal</div>
                    <div class="stat-value"><?php echo $stat_total; ?></div>
                    <div class="stat-desc">Semua jadwal terdaftar</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon-wrap">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                </div>
                <div class="stat-body">
                    <div class="stat-label">Terjadwal / Proses</div>
                    <div class="stat-value"><?php echo $stat_terjadwal; ?></div>
                    <div class="stat-desc">Belum & sedang dikerjakan</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon-wrap">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                </div>
                <div class="stat-body">
                    <div class="stat-label">Terlewat</div>
                    <div class="stat-value"><?php echo $stat_terlewat; ?></div>
                    <div class="stat-desc">Melewati tanggal jadwal</div>
                </div>
            </div>
            <div class="stat-card">
                <div class="stat-icon-wrap">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                </div>
                <div class="stat-body">
                    <div class="stat-label">Selesai</div>
                    <div class="stat-value"><?php echo $stat_selesai; ?></div>
                    <div class="stat-desc">Maintenance telah selesai</div>
                </div>
            </div>
        </div>

        <!-- INFO BOX -->
        <div class="info-box">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
            <div>
                <strong>Penjadwalan Otomatis Aktif</strong>
                Saat status jadwal diubah menjadi <em>Selesai</em>, sistem akan otomatis membuat jadwal service berikutnya sesuai interval yang diatur. Baris berwarna kuning = jadwal otomatis yang menunggu dikerjakan.
            </div>
        </div>

        <!-- TOAST -->
        <?php if (isset($_GET['msg'])): ?>
        <?php
        $msgs = [
            'tambah'   => ['✓', 'Jadwal berhasil ditambahkan.', ''],
            'edit'     => ['✓', 'Jadwal berhasil diperbarui.', ''],
            'hapus'    => ['🗑', 'Jadwal berhasil dihapus.', 'hapus'],
            'otomatis' => ['🔄', 'Jadwal berikutnya berhasil dibuat otomatis!', 'otomatis'],
        ];
        $m = $msgs[$_GET['msg']] ?? null;
        if ($m): ?>
        <div class="toast <?php echo $m[2]; ?>">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <?php if($m[2]=='hapus'): ?>
                    <polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M9 6V4h6v2"/>
                <?php elseif($m[2]=='otomatis'): ?>
                    <polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 014-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 01-4 4H3"/>
                <?php else: ?>
                    <path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>
                <?php endif; ?>
            </svg>
            <?php echo $m[1]; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>

        <!-- FILTER BAR -->
        <form method="GET" action="">
            <div class="filter-bar">
                <div class="search-input">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                    <input type="text" name="search" placeholder="Cari perangkat, lokasi, jenis..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <select name="status" class="filter-select">
                    <option value="">Semua Status</option>
                    <option value="belum"     <?php if($filter_status=='belum')     echo 'selected'; ?>>Belum</option>
                    <option value="proses"    <?php if($filter_status=='proses')    echo 'selected'; ?>>Proses</option>
                    <option value="selesai"   <?php if($filter_status=='selesai')   echo 'selected'; ?>>Selesai</option>
                    <option value="Terjadwal" <?php if($filter_status=='Terjadwal') echo 'selected'; ?>>Terjadwal</option>
                    <option value="Ditunda"   <?php if($filter_status=='Ditunda')   echo 'selected'; ?>>Ditunda</option>
                </select>
                <button type="submit" class="btn-filter">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                    Filter
                </button>
                <?php if ($search || $filter_status): ?>
                    <a href="jadwal_service.php" class="btn-reset">Reset</a>
                <?php endif; ?>
            </div>
        </form>

        <!-- TABLE CARD -->
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">Daftar Jadwal Maintenance</div>
                    <div class="card-count"><?php echo mysqli_num_rows($result); ?> data ditemukan</div>
                </div>
                <span class="scroll-hint" id="scroll-hint-badge">
                    <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    Geser tabel
                </span>
            </div>
            <div class="scroll-fade-wrap">
                <div class="table-wrap" id="jadwal-table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Perangkat</th>
                                <th>Lokasi</th>
                                <th>Tanggal</th>
                                <th>Interval</th>
                                <th>Jenis Service</th>
                                <th>Foto</th>
                                <th>TTD Pelaksana PM</th>
                                <th>TTD PJ Area DC</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (mysqli_num_rows($result) == 0): ?>
                                <tr><td colspan="11">
                                    <div class="empty-state">
                                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                                        <p>Tidak ada jadwal yang ditemukan.</p>
                                    </div>
                                </td></tr>
                            <?php else: $no=1; while ($row = mysqli_fetch_assoc($result)): ?>
                                <?php
                                $is_otomatis = !empty($row['jadwal_induk']);
                                $is_selesai  = $row['status'] === 'selesai';
                                $is_terlewat = strtotime($row['tanggal_maintenance']) < strtotime('today') && !$is_selesai;
                                $is_segera   = !$is_terlewat && strtotime($row['tanggal_maintenance']) <= strtotime('+7 days') && strtotime($row['tanggal_maintenance']) >= strtotime('today') && !$is_selesai;
                                if ($is_selesai)       $row_class = 'row-otomatis';
                                elseif ($is_terlewat)  $row_class = 'row-terlewat';
                                elseif ($is_segera)    $row_class = 'row-segera';
                                elseif ($is_otomatis)  $row_class = 'row-terjadwal-auto';
                                else                   $row_class = '';
                                ?>
                                <tr class="<?php echo $row_class; ?>">
                                    <td class="no-cell"><?php echo str_pad($no++,2,'0',STR_PAD_LEFT); ?></td>
                                    <td>
                                        <div class="device-cell">
                                            <span class="device-dot"></span>
                                            <?php echo htmlspecialchars($row['nama_perangkat']); ?>
                                            <?php if ($is_otomatis): ?>
                                                <span class="auto-badge">🔄 Auto</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['lokasi'])): ?>
                                            <span class="lokasi-badge">
                                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                                <?php echo htmlspecialchars($row['lokasi']); ?>
                                            </span>
                                        <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                                    </td>
                                    <td class="date-cell">
                                        <div class="date-cell-inner">
                                            <span><?php echo date('d M Y', strtotime($row['tanggal_maintenance'])); ?></span>
                                            <?php if ($is_terlewat): ?>
                                                <span class="label-terlewat">⚠ Terlewat</span>
                                            <?php elseif ($is_segera): ?>
                                                <span class="label-segera">⏰ Segera</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['interval_bulan']) && $row['interval_bulan'] > 0): ?>
                                            <span class="interval-badge">
                                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                                                <?php echo $row['interval_bulan']; ?> bln
                                            </span>
                                        <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['jenis']); ?></td>
                                    <td>
                                        <?php if (!empty($row['foto_bukti'])): ?>
                                            <img src="uploads/foto_service/<?php echo htmlspecialchars($row['foto_bukti']); ?>"
                                                 class="thumb-foto" onclick="openLightbox(this.src)" alt="Foto">
                                        <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['tanda_tangan_pelaksana'])): ?>
                                            <img src="<?php echo htmlspecialchars($row['tanda_tangan_pelaksana']); ?>"
                                                 class="ttd-preview" onclick="openLightbox(this.src)" alt="TTD Pelaksana">
                                        <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['tanda_tangan_pj'])): ?>
                                            <img src="<?php echo htmlspecialchars($row['tanda_tangan_pj']); ?>"
                                                 class="ttd-preview" onclick="openLightbox(this.src)" alt="TTD PJ">
                                        <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $s   = $row['status'];
                                        $cls = strtolower(str_replace(' ','-',$s));
                                        echo "<span class='badge badge-$cls'>".ucfirst($s)."</span>";
                                        ?>
                                    </td>
                                    <td>
                                        <div class="action-group">
                                            <button class="btn-edit" onclick="openEdit(
                                                <?php echo $row['id_jadwal']; ?>,
                                                '<?php echo htmlspecialchars(addslashes($row['nama_perangkat'])); ?>',
                                                '<?php echo htmlspecialchars(addslashes($row['lokasi'] ?? '')); ?>',
                                                '<?php echo $row['tanggal_maintenance']; ?>',
                                                '<?php echo htmlspecialchars(addslashes($row['jenis'])); ?>',
                                                '<?php echo $row['status']; ?>',
                                                <?php echo (int)($row['interval_bulan'] ?? 0); ?>,
                                                '<?php echo htmlspecialchars($row['foto_bukti'] ?? ''); ?>',
                                                '<?php echo !empty($row['tanda_tangan_pelaksana']) ? 'ada' : ''; ?>',
                                                '<?php echo !empty($row['tanda_tangan_pj']) ? 'ada' : ''; ?>'
                                            )">
                                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                                Edit
                                            </button>
                                            <a href="jadwal_service.php?hapus=<?php echo $row['id_jadwal']; ?>"
                                               class="btn-hapus"
                                               onclick="return confirm('Yakin hapus jadwal ini?')">
                                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M9 6V4h6v2"/></svg>
                                                Hapus
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; endif; ?>
                        </tbody>
                    </table>
                </div><!-- /table-wrap -->
            </div><!-- /scroll-fade-wrap -->

            <!-- PAGINATION -->
            <div class="pagination-wrap">
                <div class="pagination-info" id="pg-info"></div>
                <div style="display:flex;align-items:center;gap:4px;" id="pg-btns"></div>
            </div>
        </div><!-- /card -->
    </main>
</div>

<!-- ══ MODAL TAMBAH ══ -->
<div class="modal-overlay" id="modal-tambah">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">Tambah Jadwal Service</div>
            <button class="modal-close" onclick="closeModal('tambah')">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="tambah">
            <input type="hidden" name="tanda_tangan_pelaksana" id="ttd-data-tambah-pelaksana">
            <input type="hidden" name="tanda_tangan_pj"        id="ttd-data-tambah-pj">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Nama Perangkat</label>
                        <input type="text" name="nama_perangkat" class="form-input" placeholder="cth: Printer, HDMI..." required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Lokasi Perangkat</label>
                        <select name="lokasi" id="tambah-lokasi" class="form-select" required>
                            <?php renderLokasiOptions(); ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Tanggal Service</label>
                        <input type="date" name="tanggal" class="form-input" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Jenis Service</label>
                        <select name="jenis" class="form-select" required>
                            <option value="">-- Pilih Jenis --</option>
                            <option value="Perawatan Rutin">Perawatan Rutin</option>
                            <option value="Perbaikan">Perbaikan</option>
                            <option value="Penggantian Komponen">Penggantian Komponen</option>
                            <option value="Instalasi">Instalasi</option>
                            <option value="Pemeriksaan">Pemeriksaan</option>
                            <option value="Pembersihan Debu">Pembersihan Debu</option>
                            <option value="Pengurasan Baterai Port Switch">Pengurasan Baterai Port Switch</option>
                            <option value="Pembersihan/Pengecekan">Pembersihan/Pengecekan</option>
                            <option value="Pengukuran Baterai UPS">Pengukuran Baterai UPS</option>
                            <option value="Lainnya">Lainnya</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="Terjadwal">Terjadwal</option>
                            <option value="belum">Belum</option>
                            <option value="proses">Proses</option>
                            <option value="selesai">Selesai</option>
                            <option value="Ditunda">Ditunda</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Interval Service Otomatis</label>
                        <select name="interval_bulan" class="form-select" id="interval-tambah" onchange="updateIntervalInfo('tambah')">
                            <option value="0">— Tidak ada (manual) —</option>
                            <option value="1">Setiap 1 bulan sekali</option>
                            <option value="2">Setiap 2 bulan sekali</option>
                            <option value="3">Setiap 3 bulan sekali</option>
                            <option value="4">Setiap 4 bulan sekali</option>
                            <option value="6">Setiap 6 bulan sekali</option>
                            <option value="12">Setiap 12 bulan (tahunan)</option>
                        </select>
                        <div class="interval-info" id="interval-info-tambah" style="display:none;">
                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 014-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg>
                            <span id="interval-text-tambah"></span>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Foto Bukti Service</label>
                    <div class="file-upload-area" id="drop-tambah" onclick="document.getElementById('foto-tambah').click()">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        <p>Klik atau drag foto ke sini</p>
                        <span>JPG, PNG, WEBP — maks. 5 MB</span>
                        <img id="preview-tambah" class="file-preview" alt="Preview">
                    </div>
                    <input type="file" name="foto_bukti" id="foto-tambah" accept="image/*" style="display:none"
                           onchange="previewFoto(this,'preview-tambah','drop-tambah')">
                </div>
                <div class="form-group">
                    <label class="form-label">Tanda Tangan Digital</label>
                    <p class="form-hint">Tanda tangan menggunakan mouse atau layar sentuh.</p>
                    <div class="sig-row">
                        <div>
                            <div class="sig-col-title">TTD Pelaksana PM</div>
                            <div class="sig-container">
                                <canvas class="sig-canvas" id="sig-canvas-tambah-pelaksana"></canvas>
                                <div class="sig-toolbar">
                                    <span id="sig-hint-tambah-pelaksana">Tanda tangan di sini...</span>
                                    <button type="button" class="btn-sig-clear" onclick="clearSig('tambah-pelaksana')">Hapus</button>
                                </div>
                            </div>
                        </div>
                        <div>
                            <div class="sig-col-title">TTD PJ Area Data Center</div>
                            <div class="sig-container">
                                <canvas class="sig-canvas" id="sig-canvas-tambah-pj"></canvas>
                                <div class="sig-toolbar">
                                    <span id="sig-hint-tambah-pj">Tanda tangan di sini...</span>
                                    <button type="button" class="btn-sig-clear" onclick="clearSig('tambah-pj')">Hapus</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('tambah')">Batal</button>
                <button type="submit" class="btn-submit" onclick="saveSig('tambah')">Simpan Jadwal</button>
            </div>
        </form>
    </div>
</div>

<!-- ══ MODAL EDIT ══ -->
<div class="modal-overlay" id="modal-edit">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">Edit Jadwal Service</div>
            <button class="modal-close" onclick="closeModal('edit')">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </div>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            <input type="hidden" name="tanda_tangan_pelaksana" id="ttd-data-edit-pelaksana">
            <input type="hidden" name="tanda_tangan_pj"        id="ttd-data-edit-pj">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Nama Perangkat</label>
                        <input type="text" name="nama_perangkat" id="edit-nama" class="form-input" readonly style="background:#f1f5f9; cursor:not-allowed; color:#64748b;" required>
                        <p class="form-hint" style="color:#ef4444;">⚠️ Nama perangkat tidak dapat diubah setelah disimpan.</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Lokasi Perangkat</label>
                        <select name="lokasi" id="edit-lokasi" class="form-select" required>
                            <?php renderLokasiOptions(); ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Tanggal Service</label>
                        <input type="date" name="tanggal" id="edit-tanggal" class="form-input" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Jenis Service</label>
                        <select name="jenis" id="edit-jenis" class="form-select" required>
                            <option value="">-- Pilih Jenis --</option>
                            <option value="Perawatan Rutin">Perawatan Rutin</option>
                            <option value="Perbaikan">Perbaikan</option>
                            <option value="Penggantian Komponen">Penggantian Komponen</option>
                            <option value="Instalasi">Instalasi</option>
                            <option value="Pemeriksaan">Pemeriksaan</option>
                            <option value="Pembersihan Debu">Pembersihan Debu</option>
                            <option value="Pengurasan Baterai Port Switch">Pengurasan Baterai Port Switch</option>
                            <option value="Pembersihan/Pengecekan">Pembersihan/Pengecekan</option>
                            <option value="Pengukuran Baterai UPS">Pengukuran Baterai UPS</option>
                            <option value="Lainnya">Lainnya</option>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Status</label>
                        <select name="status" id="edit-status" class="form-select" required>
                            <option value="Terjadwal">Terjadwal</option>
                            <option value="belum">Belum</option>
                            <option value="proses">Proses</option>
                            <option value="selesai">Selesai</option>
                            <option value="Ditunda">Ditunda</option>
                        </select>
                        <p class="form-hint" style="color:#15803d;">💡 Ubah ke <strong>Selesai</strong> → jadwal berikutnya otomatis dibuat</p>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Interval Service Otomatis</label>
                        <select name="interval_bulan" id="edit-interval" class="form-select" onchange="updateIntervalInfo('edit')">
                            <option value="0">— Tidak ada (manual) —</option>
                            <option value="1">Setiap 1 bulan sekali</option>
                            <option value="2">Setiap 2 bulan sekali</option>
                            <option value="3">Setiap 3 bulan sekali</option>
                            <option value="4">Setiap 4 bulan sekali</option>
                            <option value="6">Setiap 6 bulan sekali</option>
                            <option value="12">Setiap 12 bulan (tahunan)</option>
                        </select>
                        <div class="interval-info" id="interval-info-edit" style="display:none;">
                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 014-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg>
                            <span id="interval-text-edit"></span>
                        </div>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Foto Bukti Service</label>
                    <p class="form-hint" id="edit-foto-hint">Biarkan kosong jika tidak ingin mengganti foto.</p>
                    <div class="file-upload-area" id="drop-edit" onclick="document.getElementById('foto-edit').click()">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        <p>Klik atau drag foto ke sini</p>
                        <span>JPG, PNG, WEBP — maks. 5 MB</span>
                        <img id="preview-edit" class="file-preview" alt="Preview">
                    </div>
                    <input type="file" name="foto_bukti" id="foto-edit" accept="image/*" style="display:none"
                           onchange="previewFoto(this,'preview-edit','drop-edit')">
                </div>
                <div class="form-group">
                    <label class="form-label">Tanda Tangan Digital</label>
                    <p class="form-hint" id="edit-ttd-hint">Biarkan kosong untuk mempertahankan tanda tangan lama.</p>
                    <div class="sig-row">
                        <div>
                            <div class="sig-col-title">TTD Pelaksana PM</div>
                            <div class="sig-container">
                                <canvas class="sig-canvas" id="sig-canvas-edit-pelaksana"></canvas>
                                <div class="sig-toolbar">
                                    <span id="sig-hint-edit-pelaksana">Tanda tangan di sini...</span>
                                    <button type="button" class="btn-sig-clear" onclick="clearSig('edit-pelaksana')">Hapus</button>
                                </div>
                            </div>
                        </div>
                        <div>
                            <div class="sig-col-title">TTD PJ Area Data Center</div>
                            <div class="sig-container">
                                <canvas class="sig-canvas" id="sig-canvas-edit-pj"></canvas>
                                <div class="sig-toolbar">
                                    <span id="sig-hint-edit-pj">Tanda tangan di sini...</span>
                                    <button type="button" class="btn-sig-clear" onclick="clearSig('edit-pj')">Hapus</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('edit')">Batal</button>
                <button type="submit" class="btn-submit" onclick="saveSig('edit')">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- LIGHTBOX -->
<div class="lightbox" id="lightbox" onclick="closeLightbox()">
    <button class="lightbox-close" onclick="closeLightbox()">×</button>
    <img id="lightbox-img" src="" alt="Preview">
</div>

<script>
// ── DATE ──
function updateDate() {
    const now = new Date();
    document.getElementById('live-date').textContent =
        now.toLocaleDateString('id-ID', { weekday:'long', year:'numeric', month:'long', day:'numeric' });
}
updateDate(); setInterval(updateDate, 60000);

// ── MODAL ──
function openModal(t)  { document.getElementById('modal-'+t).classList.add('open'); }
function closeModal(t) { document.getElementById('modal-'+t).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(o => {
    o.addEventListener('click', e => { if (e.target===o) o.classList.remove('open'); });
});

// ── INTERVAL INFO ──
function updateIntervalInfo(prefix) {
    const sel  = document.getElementById(prefix === 'edit' ? 'edit-interval' : 'interval-tambah');
    const info = document.getElementById('interval-info-' + prefix);
    const text = document.getElementById('interval-text-' + prefix);
    const val  = parseInt(sel.value);
    if (val > 0) {
        info.style.display = 'flex';
        text.textContent = `Setelah status diubah ke Selesai, jadwal service berikutnya akan otomatis dibuat ${val} bulan kemudian.`;
    } else {
        info.style.display = 'none';
    }
}

// ── EDIT ──
function openEdit(id, nama, lokasi, tanggal, jenis, status, interval, foto, ttdPelaksana, ttdPj) {
    document.getElementById('edit-id').value       = id;
    document.getElementById('edit-nama').value     = nama;
    document.getElementById('edit-lokasi').value   = lokasi;
    document.getElementById('edit-tanggal').value  = tanggal;
    document.getElementById('edit-jenis').value    = jenis;
    document.getElementById('edit-status').value   = status;
    document.getElementById('edit-interval').value = interval;
    updateIntervalInfo('edit');
    document.getElementById('edit-foto-hint').textContent =
        foto ? 'Foto saat ini: ' + foto + ' — Upload baru untuk mengganti.' : 'Belum ada foto.';
    document.getElementById('edit-ttd-hint').textContent =
        'Pelaksana: ' + (ttdPelaksana ? 'Sudah ada ✓' : 'Belum ada') +
        '  |  PJ: '  + (ttdPj ? 'Sudah ada ✓' : 'Belum ada') +
        ' — Gambar ulang untuk mengganti.';
    if (sigPads['edit-pelaksana']) sigPads['edit-pelaksana'].clear();
    if (sigPads['edit-pj'])        sigPads['edit-pj'].clear();
    openModal('edit');
    setTimeout(() => { resizeCanvas('edit-pelaksana'); resizeCanvas('edit-pj'); }, 100);
}

// ── FILE PREVIEW ──
function previewFoto(input, previewId, dropId) {
    const file = input.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = e => {
        const img = document.getElementById(previewId);
        img.src = e.target.result;
        img.style.display = 'block';
        document.getElementById(dropId).style.borderColor = 'var(--accent)';
    };
    reader.readAsDataURL(file);
}

// ── SIGNATURE PAD ──
const sigPads = {};
function initSig(type) {
    const canvas = document.getElementById('sig-canvas-' + type);
    if (!canvas) return;
    resizeCanvas(type);
    sigPads[type] = new SignaturePad(canvas, { penColor:'#1e293b', backgroundColor:'rgba(255,255,255,0)', minWidth:1, maxWidth:3 });
    sigPads[type].addEventListener('beginStroke', () => {
        document.getElementById('sig-hint-' + type).textContent = 'Menggambar...';
    });
    sigPads[type].addEventListener('endStroke', () => {
        document.getElementById('sig-hint-' + type).textContent =
            sigPads[type].isEmpty() ? 'Tanda tangan di sini...' : 'Tersimpan ✓';
    });
    window.addEventListener('resize', () => resizeCanvas(type));
}
function resizeCanvas(type) {
    const canvas = document.getElementById('sig-canvas-' + type);
    if (!canvas) return;
    const ratio = Math.max(window.devicePixelRatio || 1, 1);
    const data  = sigPads[type] ? sigPads[type].toData() : null;
    canvas.width  = canvas.offsetWidth  * ratio;
    canvas.height = canvas.offsetHeight * ratio;
    canvas.getContext('2d').scale(ratio, ratio);
    if (sigPads[type]) { sigPads[type].clear(); if (data) sigPads[type].fromData(data); }
}
function clearSig(type) {
    if (sigPads[type]) {
        sigPads[type].clear();
        document.getElementById('sig-hint-' + type).textContent = 'Tanda tangan di sini...';
    }
}
function saveSig(prefix) {
    ['pelaksana','pj'].forEach(role => {
        const pad   = sigPads[prefix + '-' + role];
        const input = document.getElementById('ttd-data-' + prefix + '-' + role);
        if (input) input.value = (pad && !pad.isEmpty()) ? pad.toDataURL('image/png') : '';
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initSig('tambah-pelaksana'); initSig('tambah-pj');
    initSig('edit-pelaksana');   initSig('edit-pj');
    document.getElementById('modal-tambah').addEventListener('transitionend', () => {
        resizeCanvas('tambah-pelaksana'); resizeCanvas('tambah-pj');
    });
    document.getElementById('modal-edit').addEventListener('transitionend', () => {
        resizeCanvas('edit-pelaksana'); resizeCanvas('edit-pj');
    });
});

// ── LIGHTBOX ──
function openLightbox(src) { document.getElementById('lightbox-img').src = src; document.getElementById('lightbox').classList.add('open'); }
function closeLightbox()   { document.getElementById('lightbox').classList.remove('open'); }

// ── TOAST AUTO-DISMISS ──
setTimeout(() => {
    const t = document.querySelector('.toast');
    if (t) { t.style.transition = 'opacity 0.4s'; t.style.opacity = '0'; setTimeout(() => t.remove(), 400); }
}, 5000);

// ── SCROLL FADE & HINT ──
(function() {
    const wrap     = document.getElementById('jadwal-table-wrap');
    const fadeWrap = wrap ? wrap.closest('.scroll-fade-wrap') : null;
    const hint     = document.getElementById('scroll-hint-badge');
    if (!wrap || !fadeWrap) return;

    function update() {
        const { scrollLeft, scrollWidth, clientWidth } = wrap;
        const canScroll = scrollWidth > clientWidth + 2;
        fadeWrap.classList.toggle('no-scroll', !canScroll);
        fadeWrap.classList.toggle('at-start',  scrollLeft < 4);
        fadeWrap.classList.toggle('at-end',    scrollLeft >= scrollWidth - clientWidth - 4);
        if (hint) hint.style.display = canScroll ? '' : 'none';
    }

    wrap.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    setTimeout(() => {
        update();
        const { scrollWidth, clientWidth } = wrap;
        if (hint && scrollWidth > clientWidth + 2) hint.classList.add('visible');
    }, 400);
})();

// ── PAGINATION ──
(function() {
    const ROWS_PER_PAGE = 20;
    const tbody = document.querySelector('table tbody');
    if (!tbody) return;
    const allRows   = Array.from(tbody.querySelectorAll('tr'));
    const totalRows = allRows.length;

    if (totalRows <= ROWS_PER_PAGE) {
        document.getElementById('pg-info').textContent = 'Menampilkan ' + totalRows + ' dari ' + totalRows + ' data';
        const pb = document.getElementById('pg-btns');
        if (pb) pb.style.display = 'none';
        return;
    }

    let currentPage = 1;
    const totalPages = Math.ceil(totalRows / ROWS_PER_PAGE);

    function showPage(page) {
        currentPage = page;
        const start = (page - 1) * ROWS_PER_PAGE;
        const end   = start + ROWS_PER_PAGE;
        allRows.forEach((row, i) => row.style.display = (i >= start && i < end) ? '' : 'none');
        renderInfo();
        renderBtns();
        window.scrollTo({ top: document.querySelector('.card').offsetTop - 20, behavior: 'smooth' });
    }

    function renderInfo() {
        const start = (currentPage - 1) * ROWS_PER_PAGE + 1;
        const end   = Math.min(currentPage * ROWS_PER_PAGE, totalRows);
        document.getElementById('pg-info').textContent =
            'Menampilkan ' + start + '–' + end + ' dari ' + totalRows + ' data';
    }

    function renderBtns() {
        const c = document.getElementById('pg-btns');
        c.innerHTML = '';

        const prev = mkBtn(currentPage === 1, '‹', () => showPage(currentPage - 1));
        c.appendChild(prev);

        getRange(currentPage, totalPages).forEach(p => {
            if (p === '...') {
                const s = document.createElement('span');
                s.style.cssText = 'font-size:14px;color:#94a3b8;padding:0 2px;line-height:36px;user-select:none;';
                s.textContent = '···';
                c.appendChild(s);
            } else {
                c.appendChild(mkBtn(false, p, () => showPage(p), p === currentPage));
            }
        });

        const next = mkBtn(currentPage === totalPages, '›', () => showPage(currentPage + 1));
        c.appendChild(next);
    }

    function mkBtn(disabled, label, fn, active = false) {
        const b = document.createElement('button');
        b.innerHTML = label;
        b.disabled  = disabled;
        b.style.cssText = [
            'min-width:36px','height:36px','border-radius:9px',
            'border:1.5px solid ' + (active ? 'transparent' : '#e2e8f0'),
            'background:' + (active ? 'linear-gradient(135deg,#1d4ed8,#3b82f6)' : '#ffffff'),
            'color:' + (active ? 'white' : '#374151'),
            'font-size:13px','font-weight:600','font-family:inherit',
            'cursor:' + (disabled ? 'not-allowed' : 'pointer'),
            'display:flex','align-items:center','justify-content:center',
            'padding:0 10px','transition:all .15s','white-space:nowrap',
            disabled ? 'opacity:.35' : '',
            active ? 'box-shadow:0 4px 12px rgba(59,130,246,0.35)' : ''
        ].join(';');
        if (!disabled) {
            b.onmouseover = () => { if (!active) { b.style.background='#fff7ed'; b.style.borderColor='#ffb74d'; b.style.color='#c2410c'; } };
            b.onmouseout  = () => { if (!active) { b.style.background='#ffffff'; b.style.borderColor='#e2e8f0'; b.style.color='#374151'; } };
            b.onclick = fn;
        }
        return b;
    }

    function getRange(cur, total) {
        if (total <= 7) return Array.from({length: total}, (_, i) => i + 1);
        if (cur <= 4)        return [1, 2, 3, 4, 5, '...', total];
        if (cur >= total-3)  return [1, '...', total-4, total-3, total-2, total-1, total];
        return [1, '...', cur-1, cur, cur+1, '...', total];
    }

    showPage(1);
})();
</script>
</body>
</html>