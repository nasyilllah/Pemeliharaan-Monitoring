<?php
session_start();
 
if (!isset($_SESSION['username']) || $_SESSION['role'] != "Admin") {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . '/audit_helper.php';
 
$conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");
 
$col_check = mysqli_query($conn, "SHOW COLUMNS FROM barang LIKE 'harga'");
if (mysqli_num_rows($col_check) == 0) {
    mysqli_query($conn, "ALTER TABLE barang ADD COLUMN harga BIGINT DEFAULT 0 AFTER stok");
}
 
if (isset($_POST['action']) && $_POST['action'] == 'tambah') {
    $kode_barang = mysqli_real_escape_string($conn, trim($_POST['kode_barang']));
    $nama_barang = mysqli_real_escape_string($conn, trim($_POST['nama_barang']));
    $lokasi      = mysqli_real_escape_string($conn, $_POST['lokasi']);
    $jenis       = mysqli_real_escape_string($conn, $_POST['jenis']);
    $stok        = (int)$_POST['stok'];
    $harga       = (int)preg_replace('/[^0-9]/', '', $_POST['harga'] ?? '0');
    $cek = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id_barang FROM barang WHERE kode_barang='$kode_barang'"));
    if ($cek) { header("Location: data_barang.php?msg=duplikat"); exit; }
    mysqli_query($conn, "INSERT INTO barang (kode_barang, nama_barang, lokasi, jenis, stok, harga) VALUES ('$kode_barang','$nama_barang','$lokasi','$jenis',$stok,$harga)");
    $new_id    = mysqli_insert_id($conn);
    $data_baru = mysqli_fetch_assoc(mysqli_query($conn, "SELECT kode_barang, nama_barang, lokasi, jenis, stok, harga FROM barang WHERE id_barang=$new_id"));
    catat_audit($conn, 'TAMBAH BARANG', 'barang', $new_id, null, $data_baru);
    header("Location: data_barang.php?msg=tambah"); exit;
}
 
if (isset($_POST['action']) && $_POST['action'] == 'edit') {
    $id          = (int)$_POST['id'];
    $lokasi      = mysqli_real_escape_string($conn, $_POST['lokasi']);
    $jenis       = mysqli_real_escape_string($conn, $_POST['jenis']);
    $stok        = (int)$_POST['stok'];
    $harga       = (int)preg_replace('/[^0-9]/', '', $_POST['harga'] ?? '0');
    $data_lama = mysqli_fetch_assoc(mysqli_query($conn, "SELECT kode_barang, nama_barang, lokasi, jenis, stok, harga FROM barang WHERE id_barang=$id"));
    mysqli_query($conn, "UPDATE barang SET lokasi='$lokasi', jenis='$jenis', stok=$stok, harga=$harga WHERE id_barang=$id");
    $data_baru = mysqli_fetch_assoc(mysqli_query($conn, "SELECT kode_barang, nama_barang, lokasi, jenis, stok, harga FROM barang WHERE id_barang=$id"));
    catat_audit($conn, 'EDIT BARANG', 'barang', $id, $data_lama, $data_baru);
    header("Location: data_barang.php?msg=edit"); exit;
}
 
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $data_lama = mysqli_fetch_assoc(mysqli_query($conn, "SELECT kode_barang, nama_barang, lokasi, jenis, stok, harga FROM barang WHERE id_barang=$id"));
    mysqli_query($conn, "DELETE FROM barang WHERE id_barang=$id");
    catat_audit($conn, 'HAPUS BARANG', 'barang', $id, $data_lama, null);
    header("Location: data_barang.php?msg=hapus"); exit;
}
 
$search       = isset($_GET['search']) ? mysqli_real_escape_string($conn, $_GET['search']) : '';
$filter_jenis = isset($_GET['jenis'])  ? mysqli_real_escape_string($conn, $_GET['jenis'])  : '';
$where = "WHERE 1=1";
if ($search)       $where .= " AND (nama_barang LIKE '%$search%' OR kode_barang LIKE '%$search%' OR lokasi LIKE '%$search%')";
if ($filter_jenis) $where .= " AND jenis='$filter_jenis'";
 
$result         = mysqli_query($conn, "SELECT * FROM barang $where ORDER BY nama_barang ASC");
$restock_result = mysqli_query($conn, "SELECT * FROM barang WHERE stok <= 1 ORDER BY nama_barang ASC");
$restock_items  = [];
while ($r = mysqli_fetch_assoc($restock_result)) { $restock_items[] = $r; }
 
$stat_total   = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM barang"))['c'];
$stat_aman    = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM barang WHERE stok > 1"))['c'];
$stat_restock = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM barang WHERE stok <= 1"))['c'];
$stat_kosong  = mysqli_fetch_assoc(mysqli_query($conn, "SELECT COUNT(*) as c FROM barang WHERE stok = 0"))['c'];
 
$all_barang_result = mysqli_query($conn, "SELECT * FROM barang $where ORDER BY nama_barang ASC");
$all_barang = [];
while ($b = mysqli_fetch_assoc($all_barang_result)) { $all_barang[] = $b; }

// Untuk JS — filter info
$filter_info_js = '';
$aktif = [];
if ($search) $aktif[] = 'Cari: &quot;' . htmlspecialchars($search, ENT_QUOTES) . '&quot;';
if ($filter_jenis) $aktif[] = 'Jenis: ' . htmlspecialchars($filter_jenis, ENT_QUOTES);
if ($aktif) $filter_info_js = implode(' | ', $aktif);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Data Barang — Sistem IT Maintenance</title>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<style>

/* ── Lebar kolom tabel ── */
table { table-layout: fixed; width: 100%; }

thead th:nth-child(1) { width: 46px; text-align: center; }   /* No */
thead th:nth-child(2) { width: 90px; text-align: center; }                       /* Kode — diperlebar */
thead th:nth-child(3) { width: 220px; }   /* Nama — diperkecil */
thead th:nth-child(4) { width: 145px; }                       /* Lokasi */
thead th:nth-child(5) { width: 120px; }                       /* Jenis */
thead th:nth-child(6) { width: 78px; text-align: center; }   /* Stok */
thead th:nth-child(7) { width: 115px; text-align: center;}                       /* Harga */
thead th:nth-child(8) { width: 165px; text-align: center; }  /* Aksi */

/* Kode barang — paksa satu baris */
.kode-cell {
    white-space: nowrap !important;
    display: inline-block;
}

/* Nama barang — font lebih kecil + ellipsis */
tbody td:nth-child(3) {
    max-width: 0;
    overflow: hidden;
}
tbody td:nth-child(3) {
    overflow: hidden;
    vertical-align: top;
    padding-top: 14px;
}
tbody td:nth-child(3) .nama-cell {
    display: flex;
    align-items: flex-start;
    gap: 6px;
    flex-wrap: wrap;
    font-size: 12px;
    line-height: 1.5;
    word-break: break-word;
    white-space: normal;
}
tbody td:nth-child(3) .nama-cell .nama-dot {
    margin-top: 4px;
    flex-shrink: 0;
}

/* Stok badge — satu baris */
.stok-badge {
    white-space: nowrap !important;
    width: max-content;
}

/* Aksi — satu baris horizontal */
.action-group {
    display: flex !important;
    flex-direction: row !important;
    flex-wrap: nowrap !important;
    gap: 3px !important;
    align-items: center;
    justify-content: center;
}
.btn-edit, .btn-hapus, .btn-print {
    white-space: nowrap !important;
    flex-shrink: 0 !important;
    padding: 5px 8px !important;
    font-size: 11px !important;
}
.btn-edit svg, .btn-hapus svg, .btn-print svg {
    width: 11px !important;
    height: 11px !important;
}

.lokasi-badge {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 11px;
    background: #f0f9ff;
    color: #0369a1;
    padding: 3px 9px;
    border-radius: 100px;
    border: 1px solid #bae6fd;
    font-weight: 500;
    white-space: normal;      /* ← izinkan wrap */
    word-break: break-word;   /* ← potong kata jika perlu */
    line-height: 1.4;
}
thead th:nth-child(4) { width: 145px; }   /* sudah ada, tidak perlu ubah */

tbody td:nth-child(4) {
    overflow: hidden;
    vertical-align: top;
    padding-top: 14px;
}

/* ═══════════════════════════════════════
   SCREEN STYLES ONLY
═══════════════════════════════════════ */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
    --navy: #0f1b35; --navy-mid: #162040; --navy-light: #1e2d56;
    --accent: #3b82f6; --accent-glow: rgba(59,130,246,0.18); --accent-2: #06b6d4;
    --surface: #ffffff; --surface-2: #f8fafd; --surface-3: #eef2f9;
    --border: rgba(0,0,0,0.07);
    --text-primary: #0f172a; --text-secondary: #3f4347; --text-muted: #444a52;
    --sidebar-w: 260px; --header-h: 72px;
}
body { font-family: 'Plus Jakarta Sans', sans-serif; background: var(--surface-2); color: var(--text-primary); min-height: 100vh; display: flex; }
 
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
 
.main-wrap { margin-left: var(--sidebar-w); flex: 1; display: flex; flex-direction: column; }
.topbar { height: var(--header-h); background: var(--surface); border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; padding: 0 32px; position: sticky; top: 0; z-index: 50; }
.topbar-right { display: flex; align-items: center; gap: 16px; }
.topbar-date { font-size: 13px; color: var(--text-secondary); }
.user-chip { display: flex; align-items: center; gap: 10px; background: var(--surface-2); border: 1px solid var(--border); padding: 8px 14px 8px 10px; border-radius: 100px; }
.user-avatar { width: 32px; height: 32px; background: linear-gradient(135deg, var(--accent), var(--accent-2)); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; color: white; }
.user-chip-name { font-size: 13px; font-weight: 600; }
.user-chip-role { font-size: 11px; color: var(--text-muted); }
.content { padding: 32px; flex: 1; }
 
.page-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; }
.page-title { font-size: 22px; font-weight: 700; }
.page-sub { font-size: 13px; color: var(--text-muted); margin-top: 3px; }
.page-header-actions { display: flex; align-items: center; gap: 10px; }
 
.stat-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; margin-bottom: 28px; }
.stat-card { border-radius: 16px; padding: 22px; display: flex; align-items: flex-start; gap: 14px; position: relative; overflow: hidden; transition: box-shadow 0.2s, transform 0.2s; animation: fadeUp 0.4s ease both; }
.stat-card::after  { content:''; position:absolute; top:-20px; right:-20px; width:100px; height:100px; border-radius:50%; background:rgba(255,255,255,0.08); pointer-events:none; }
.stat-card::before { content:''; position:absolute; bottom:-30px; right:30px; width:70px; height:70px; border-radius:50%; background:rgba(255,255,255,0.06); pointer-events:none; }
.stat-card:hover { box-shadow: 0 14px 40px rgba(0,0,0,0.22); transform: translateY(-4px); }
.stat-card:nth-child(1) { background: linear-gradient(135deg,#1d4ed8,#3b82f6); border:1px solid rgba(59,130,246,0.3); animation-delay:0.05s; }
.stat-card:nth-child(2) { background: linear-gradient(135deg,#065f46,#10b981); border:1px solid rgba(16,185,129,0.3); animation-delay:0.10s; }
.stat-card:nth-child(3) { background: linear-gradient(135deg,#92400e,#f59e0b); border:1px solid rgba(245,158,11,0.3); animation-delay:0.15s; }
.stat-card:nth-child(4) { background: linear-gradient(135deg,#7f1d1d,#ef4444); border:1px solid rgba(239,68,68,0.3); animation-delay:0.20s; }
.stat-icon-wrap { width:46px; height:46px; border-radius:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0; background:rgba(255,255,255,0.2); z-index:1; }
.stat-icon-wrap svg { width:20px; height:20px; color:white; }
.stat-body { flex:1; z-index:1; }
.stat-label { font-size:11px; font-weight:600; color:rgba(255,255,255,0.75); letter-spacing:0.04em; text-transform:uppercase; margin-bottom:5px; }
.stat-value { font-size:30px; font-weight:700; color:#ffffff; line-height:1; }
.stat-desc { font-size:12px; color:rgba(255,255,255,0.6); margin-top:5px; }
 
.btn-primary { display:flex; align-items:center; gap:8px; background:linear-gradient(135deg,#1d4ed8,#3b82f6); color:white; padding:11px 20px; border-radius:10px; font-size:14px; font-weight:600; border:none; cursor:pointer; font-family:inherit; text-decoration:none; transition:opacity 0.2s; box-shadow:0 4px 14px rgba(59,130,246,0.3); }
.btn-primary:hover { opacity:.9; }
.btn-primary svg { width:16px; height:16px; }
.btn-print-all { display:flex; align-items:center; gap:8px; background:linear-gradient(135deg,#065f46,#10b981); color:white; padding:11px 20px; border-radius:10px; font-size:14px; font-weight:600; border:none; cursor:pointer; font-family:inherit; text-decoration:none; transition:opacity 0.2s; box-shadow:0 4px 14px rgba(16,185,129,0.3); }
.btn-print-all:hover { opacity:.9; }
.btn-print-all svg { width:16px; height:16px; }
 
.toast { display:flex; align-items:center; gap:10px; background:#f0fdf4; border:1px solid #bbf7d0; color:#15803d; border-radius:10px; padding:12px 16px; font-size:13px; font-weight:500; margin-bottom:20px; animation:fadeUp 0.3s ease; }
.toast.hapus   { background:#fff1f2; border-color:#fecdd3; color:#be123c; }
.toast.warning { background:#fefce8; border-color:#fde68a; color:#a16207; }
.toast svg { width:16px; height:16px; flex-shrink:0; }
 
.filter-bar { display:flex; align-items:center; gap:12px; margin-bottom:16px; flex-wrap:wrap; }
.search-input { display:flex; align-items:center; gap:8px; background:var(--surface); border:1px solid var(--border); border-radius:9px; padding:9px 14px; flex:1; min-width:220px; }
.search-input svg { width:15px; height:15px; color:var(--text-muted); flex-shrink:0; }
.search-input input { border:none; background:transparent; font-size:13px; font-family:inherit; color:var(--text-primary); outline:none; width:100%; }
.search-input input::placeholder { color:var(--text-muted); }
.filter-select { background:var(--surface); border:1px solid var(--border); border-radius:9px; padding:9px 14px; font-size:13px; font-family:inherit; color:var(--text-primary); outline:none; cursor:pointer; }
.btn-filter { display:flex; align-items:center; gap:6px; background:var(--navy); color:white; padding:9px 16px; border-radius:9px; font-size:13px; font-weight:600; border:none; cursor:pointer; font-family:inherit; }
.btn-filter:hover { background:var(--navy-light); }
.btn-reset { display:flex; align-items:center; gap:6px; background:var(--surface); color:var(--text-secondary); border:1px solid var(--border); padding:9px 14px; border-radius:9px; font-size:13px; font-weight:500; cursor:pointer; font-family:inherit; text-decoration:none; }
.btn-reset:hover { background:var(--surface-3); }
 
.card { background:var(--surface); border:1px solid var(--border); border-radius:16px; overflow:visible; animation:fadeUp 0.4s ease both; }
.card-header { display:flex; align-items:center; justify-content:space-between; padding:18px 24px; border-bottom:1.5px solid #93c5fd; background:#dbeafe; border-radius:16px 16px 0 0; }
.card-header-left { display:flex; align-items:center; gap:12px; }
.card-title { font-size:15px; font-weight:700; color:#1e3a6e; }
.card-count { font-size:12px; color:#5a6e99; margin-top:2px; }
.card-header-right { display:flex; align-items:center; gap:10px; }
table { width:100%; border-collapse:collapse; }
thead th { background:#eff6ff; padding:12px 16px; text-align:center; font-size:11px; font-weight:700; color:#1e40af; letter-spacing:0.06em; text-transform:uppercase; border-bottom:1.5px solid #93c5fd; border-right:1px solid #bfdbfe; white-space:nowrap; }
thead th:last-child { border-right:none; }
tbody tr:last-child { border-bottom:none; }
tbody tr:hover { background:#eff4ff; }
tbody tr.restock-row { background:#fff9f0; }
tbody tr.restock-row:hover { background:#ffe8cc; }
tbody td:last-child { border-right:none; }
table { width:100%; border-collapse:collapse; border:1px solid #bfdbfe; }
tbody tr { border-bottom:1px solid #bfdbfe; transition:background 0.15s; }
tbody td { padding:12px 16px; font-size:13px; color:var(--text-primary); vertical-align:middle; border-right:1px solid #bfdbfe; }

.no-cell { font-weight:600; color:var(--text-muted); }
.kode-cell { font-family:monospace; font-size:12px; font-weight:700; background:var(--surface-3); padding:3px 8px; border-radius:6px; border:1px solid var(--border); letter-spacing:0.05em; }
.nama-cell { display:flex; align-items:center; gap:8px; }
.nama-dot  { width:8px; height:8px; border-radius:50%; background:var(--accent); flex-shrink:0; }
.stok-badge { display:inline-flex; align-items:center; gap:5px; padding:4px 10px; border-radius:100px; font-size:12px; font-weight:700; }
.stok-ok      { background:#f0fdf4; color:#15803d; }
.stok-warning { background:#fff7ed; color:#c2410c; }
.stok-danger  { background:#fff1f2; color:#be123c; animation:pulse-badge 1.5s infinite; }
@keyframes pulse-badge { 0%,100%{opacity:1} 50%{opacity:.6} }
.lokasi-badge svg { width:11px; height:11px; flex-shrink:0; }
.jenis-badge { display:inline-flex; align-items:center; gap:5px; font-size:12px; background:#f5f3ff; color:#6d28d9; padding:3px 9px; border-radius:100px; border:1px solid #ddd6fe; font-weight:500; white-space:nowrap; }
.harga-cell { white-space:nowrap; }
.harga-value { font-size:13px; font-weight:700; color:#0f172a; }
.harga-empty { font-size:11px; color:var(--text-muted); font-style:italic; }
.action-group { display:flex; gap:5px; flex-wrap:wrap; }
.btn-edit,.btn-hapus,.btn-print { display:flex; align-items:center; gap:4px; padding:5px 10px; border-radius:7px; font-size:12px; font-weight:600; border:none; cursor:pointer; font-family:inherit; text-decoration:none; transition:all 0.15s; white-space:nowrap; }
.btn-edit  { background:#eff6ff; color:#1d4ed8; } .btn-edit:hover  { background:#dbeafe; }
.btn-hapus { background:#fff1f2; color:#be123c; } .btn-hapus:hover { background:#ffe4e6; }
.btn-print { background:#f0fdf4; color:#15803d; } .btn-print:hover { background:#dcfce7; }
.btn-edit svg,.btn-hapus svg,.btn-print svg { width:12px; height:12px; }
.empty-state { text-align:center; padding:60px 20px; color:var(--text-muted); }
.empty-state svg { width:48px; height:48px; margin-bottom:12px; opacity:.4; }
.empty-state p { font-size:14px; }
 
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,0.55); z-index:200; align-items:center; justify-content:center; padding:16px; }
.modal-overlay.open { display:flex; }
.modal { background:var(--surface); border-radius:18px; width:100%; max-width:620px; max-height:90vh; overflow-y:auto; box-shadow:0 20px 60px rgba(0,0,0,0.2); animation:modalIn 0.25s ease; }
@keyframes modalIn { from{opacity:0;transform:scale(0.95) translateY(10px)} to{opacity:1;transform:scale(1) translateY(0)} }
.modal-header { display:flex; align-items:center; justify-content:space-between; padding:20px 24px; border-bottom:1px solid var(--border); position:sticky; top:0; background:var(--surface); z-index:1; border-radius:18px 18px 0 0; }
.modal-title { font-size:17px; font-weight:700; }
.modal-close { width:32px; height:32px; border-radius:8px; border:none; background:var(--surface-2); cursor:pointer; display:flex; align-items:center; justify-content:center; color:var(--text-muted); transition:background 0.15s; }
.modal-close:hover { background:var(--surface-3); }
.modal-close svg { width:16px; height:16px; }
.modal-body { padding:24px; display:flex; flex-direction:column; gap:16px; }
.modal-footer { display:flex; justify-content:flex-end; gap:10px; padding:16px 24px; border-top:1px solid var(--border); position:sticky; bottom:0; background:var(--surface); border-radius:0 0 18px 18px; }
.form-group { display:flex; flex-direction:column; gap:6px; }
.form-label { font-size:13px; font-weight:600; color:var(--text-primary); }
.form-hint  { font-size:11px; color:var(--text-muted); margin-top:2px; }
.form-input,.form-select { border:1px solid var(--border); border-radius:9px; padding:10px 14px; font-size:13px; font-family:inherit; color:var(--text-primary); background:var(--surface-2); outline:none; transition:border 0.15s; width:100%; }
.form-input:focus,.form-select:focus { border-color:var(--accent); background:var(--surface); }
.form-input[readonly] { background:#f1f5f9; color:#64748b; cursor:not-allowed; border-color:var(--border); user-select:none; }
.form-input[readonly]:focus { border-color:var(--border); background:#f1f5f9; }
.form-row { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
.btn-cancel { padding:10px 18px; border-radius:9px; border:1px solid var(--border); background:var(--surface); font-size:13px; font-weight:600; color:var(--text-secondary); cursor:pointer; font-family:inherit; }
.btn-cancel:hover { background:var(--surface-2); }
.btn-submit { padding:10px 22px; border-radius:9px; border:none; background:linear-gradient(135deg,#1d4ed8,#3b82f6); color:white; font-size:13px; font-weight:600; cursor:pointer; font-family:inherit; box-shadow:0 4px 12px rgba(59,130,246,0.3); }
.btn-submit:hover { opacity:.9; }
.harga-input-wrap { position:relative; }
.harga-input-wrap .prefix { position:absolute; left:12px; top:50%; transform:translateY(-50%); font-size:13px; color:var(--text-muted); font-weight:600; pointer-events:none; }
.harga-input-wrap .form-input { padding-left:38px; }
 
.print-modal { max-width:420px; }
.qr-preview-box { display:flex; flex-direction:column; align-items:center; gap:10px; background:var(--surface-2); border:1px solid var(--border); border-radius:14px; padding:24px 20px; }
.qr-preview-box .prev-nama { font-size:14px; font-weight:700; text-align:center; color:var(--text-primary); line-height:1.3; }
.qr-preview-box .prev-kode { font-size:12px; color:var(--text-muted); font-family:monospace; background:var(--surface-3); padding:3px 10px; border-radius:6px; border:1px solid var(--border); }
.qr-preview-box .prev-info { font-size:11px; color:var(--text-muted); text-align:center; }
#preview-qrcode img,#preview-qrcode canvas { border-radius:8px; border:4px solid white; box-shadow:0 2px 12px rgba(0,0,0,0.12); }
.qr-hint { display:inline-flex; align-items:center; gap:6px; font-size:11px; color:#15803d; background:#f0fdf4; border:1px solid #bbf7d0; padding:6px 12px; border-radius:100px; font-weight:600; margin-top:2px; }
.qr-hint svg { width:13px; height:13px; flex-shrink:0; }
 
.print-all-modal { max-width:520px; }
.print-all-info { display:flex; align-items:flex-start; gap:12px; background:#f0fdf4; border:1px solid #bbf7d0; border-radius:12px; padding:14px 16px; }
.print-all-info svg { width:20px; height:20px; color:#15803d; flex-shrink:0; margin-top:1px; }
.print-all-info-text { font-size:13px; color:#15803d; font-weight:500; line-height:1.5; }
.print-all-info-text strong { font-weight:700; }
.print-all-summary { background:var(--surface-2); border:1px solid var(--border); border-radius:12px; padding:16px; }
.print-all-summary-title { font-size:12px; font-weight:700; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.06em; margin-bottom:12px; }
.print-all-stat-row { display:flex; justify-content:space-between; align-items:center; padding:7px 0; border-bottom:1px solid var(--border); }
.print-all-stat-row:last-child { border-bottom:none; padding-bottom:0; }
.print-all-stat-label { font-size:13px; color:var(--text-secondary); }
.print-all-stat-val { font-size:13px; font-weight:700; color:var(--text-primary); }
.print-all-progress { margin-top:12px; }
.progress-bar-wrap { background:var(--surface-3); border-radius:100px; height:6px; margin-top:6px; overflow:hidden; display:none; }
.progress-bar-inner { height:6px; background:linear-gradient(90deg,#10b981,#3b82f6); border-radius:100px; transition:width 0.3s ease; width:0%; }
.progress-label { font-size:12px; color:var(--text-muted); margin-top:5px; display:none; }
.btn-submit-green { padding:10px 22px; border-radius:9px; border:none; background:linear-gradient(135deg,#065f46,#10b981); color:white; font-size:13px; font-weight:600; cursor:pointer; font-family:inherit; box-shadow:0 4px 12px rgba(16,185,129,0.3); display:flex; align-items:center; gap:8px; }
.btn-submit-green:hover { opacity:.9; }
.btn-submit-green svg { width:14px; height:14px; }
.btn-submit-green:disabled { opacity:.6; cursor:not-allowed; }
 
.restock-overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,0.6); z-index:500; align-items:center; justify-content:center; padding:16px; }
.restock-overlay.open { display:flex; animation:fadeIn 0.3s ease; }
.restock-modal { background:var(--surface); border-radius:20px; width:100%; max-width:520px; box-shadow:0 24px 80px rgba(0,0,0,0.25); animation:modalIn 0.3s ease; overflow:hidden; }
.restock-header { background:linear-gradient(135deg,#7c2d12,#ef4444); padding:24px; display:flex; align-items:flex-start; gap:14px; }
.restock-icon-wrap { width:48px; height:48px; background:rgba(255,255,255,0.2); border-radius:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0; }
.restock-icon-wrap svg { width:24px; height:24px; color:white; }
.restock-header-text h3 { font-size:16px; font-weight:700; color:white; }
.restock-header-text p  { font-size:13px; color:rgba(255,255,255,0.8); margin-top:3px; }
.restock-body { padding:20px 24px; }
.restock-list { display:flex; flex-direction:column; gap:10px; max-height:260px; overflow-y:auto; }
.restock-item { display:flex; align-items:center; justify-content:space-between; background:#fff9f0; border:1px solid #fed7aa; border-radius:10px; padding:12px 14px; }
.restock-item-left { display:flex; flex-direction:column; gap:3px; }
.restock-item-nama { font-size:13px; font-weight:700; color:var(--text-primary); }
.restock-item-kode { font-size:11px; font-family:monospace; color:var(--text-muted); }
.restock-item-right { display:flex; flex-direction:column; align-items:flex-end; gap:3px; }
.restock-stok-badge { font-size:12px; font-weight:700; background:#fee2e2; color:#be123c; padding:3px 10px; border-radius:100px; border:1px solid #fecaca; }
.restock-lokasi { font-size:11px; color:var(--text-muted); }
.restock-footer { padding:16px 24px; border-top:1px solid var(--border); display:flex; justify-content:flex-end; gap:10px; }
.btn-restock-close { padding:10px 20px; border-radius:9px; border:none; background:linear-gradient(135deg,#7c2d12,#ef4444); color:white; font-size:13px; font-weight:600; cursor:pointer; font-family:inherit; box-shadow:0 4px 12px rgba(239,68,68,0.3); }
.btn-restock-snooze { padding:10px 16px; border-radius:9px; border:1px solid var(--border); background:var(--surface); font-size:13px; font-weight:500; color:var(--text-secondary); cursor:pointer; font-family:inherit; }
 
@keyframes fadeUp { from{opacity:0;transform:translateY(10px)} to{opacity:1;transform:translateY(0)} }
@keyframes fadeIn { from{opacity:0} to{opacity:1} }
@keyframes spin   { from{transform:rotate(0deg)} to{transform:rotate(360deg)} }
 
/* Sembunyikan print area di layar */
#print-single-wrapper,
#print-all-wrapper {
    display: none !important;
}
/* ═══ TABLE WRAP ═══ */
.table-wrap {
    overflow-x: auto;
    scrollbar-width: thin;
    scrollbar-color: #cbd5e1 #f1f5f9;
}
.table-wrap::-webkit-scrollbar { height: 6px; }
.table-wrap::-webkit-scrollbar-track { background: #f1f5f9; }
.table-wrap::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 100px; }
.table-wrap::-webkit-scrollbar-thumb:hover { background: #94a3b8; }

.scroll-fade-wrap { position: relative; }
.scroll-fade-wrap::before,
.scroll-fade-wrap::after {
    content: '';
    position: absolute;
    top: 0; bottom: 6px;
    width: 32px;
    pointer-events: none;
    z-index: 10;
    opacity: 0;
    transition: opacity 0.2s;
}
.scroll-fade-wrap::before { left: 0; background: linear-gradient(to right, rgba(255,255,255,0.95), transparent); }
.scroll-fade-wrap::after  { right: 0; background: linear-gradient(to left, rgba(255,255,255,0.95), transparent); }
.scroll-fade-wrap:not(.at-start)::before { opacity: 1; }
.scroll-fade-wrap:not(.at-end)::after    { opacity: 1; }
.scroll-fade-wrap.no-scroll::before,
.scroll-fade-wrap.no-scroll::after { opacity: 0 !important; }
/* ── Fade overlay ── */
.scroll-fade-wrap {
    position: relative;
}
.scroll-fade-wrap::before,
.scroll-fade-wrap::after {
    content: '';
    position: absolute;
    top: 0; bottom: 6px;
    width: 32px;
    pointer-events: none;
    z-index: 10;
    opacity: 0;
    transition: opacity 0.2s;
}
.scroll-fade-wrap::before {
    left: 0;
    background: linear-gradient(to right, rgba(255,255,255,0.95), transparent);
}
.scroll-fade-wrap::after {
    right: 0;
    background: linear-gradient(to left, rgba(255,255,255,0.95), transparent);
}
.scroll-fade-wrap:not(.at-start)::before { opacity: 1; }
.scroll-fade-wrap:not(.at-end)::after    { opacity: 1; }
.scroll-fade-wrap.no-scroll::before,
.scroll-fade-wrap.no-scroll::after { opacity: 0 !important; }
/* ── Scroll hint badge ── */
.scroll-hint {
    display: none;
    align-items: center;
    gap: 5px;
    font-size: 11px;
    font-weight: 600;
    color: #64748b;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 4px 10px;
    border-radius: 100px;
}
.scroll-hint svg { width: 12px; height: 12px; }
.scroll-hint.visible {
    display: inline-flex;
    animation: hint-fade 2s ease 1s 1 both;
}
@keyframes hint-fade {
    0%   { opacity: 0; }
    20%  { opacity: 1; }
    80%  { opacity: 1; }
    100% { opacity: 0; }
}

</style>
 
<!-- ══════════════════════════════════════════════════════════
     PRINT STYLESHEET SINGLE
══════════════════════════════════════════════════════════ -->
<style id="print-style-single" media="not all">
@page { size: A4 portrait; margin: 0; }
@media print {
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
    html, body { margin: 0; padding: 0; background: white; width: 210mm; height: 297mm; }
    body > * { display: none !important; }
    #print-single-wrapper { display: flex !important; }
    #print-single-wrapper {
        width: 210mm;
        height: 297mm;
        background: white;
        align-items: center;
        justify-content: center;
    }

    /* ── Ukuran kartu IDENTIK dengan pa-card di grid 4×4 print all ── */
.ps-card {
    border: 1px solid #2a2a2a;
    border-radius: 2px;
    padding: 0.5mm 1mm;
    text-align: center;
    width: 47.5mm;
    height: 63mm;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0;
    overflow: hidden;
    box-sizing: border-box;
}
    .ps-logo {
        font-size: 8px;
        font-weight: 600;
        color: #777;
        font-family: sans-serif;
        letter-spacing: 0.04em;
        display: block;
        margin-top: 0.8mm;
        margin-bottom: 0.1mm;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        width: 100%;
    }
    .ps-divider {
        border: none;
        border-top: 0.4px dashed #bbb;
        margin: 0.1mm 0;
        display: block;
        width: 90%;
    }
    .ps-nama {
    font-size: 7px;
    font-weight: 700;
    line-height: 1.4;
    font-family: sans-serif;
    overflow: hidden;
    width: 100%;
    word-break: break-word;
    color: #000;
    margin: 0.2mm 0;
    display: block;
    max-height: 14mm;
}
    .ps-lokasi {
        font-size: 8px;
        color: #555;
        font-family: sans-serif;
        display: block;
        overflow: hidden;
        white-space: nowrap;
        text-overflow: ellipsis;
        width: 100%;
        line-height: 1.5;
        margin-bottom: 0.1mm;
    }
    .ps-kode-label {
        font-size: 7px;
        color: #888;
        margin-top: 0.1mm;
        text-transform: uppercase;
        letter-spacing: 0.07em;
        font-family: sans-serif;
        display: block;
        line-height: 1.1;
    }
    .ps-kode {
        font-size: 7px;
        font-weight: 700;
        font-family: monospace;
        letter-spacing: 0.1em;
        display: block;
        color: #000;
        line-height: 1.3;
        margin-bottom: 0;
    }
.ps-qr {
        display: flex;
        justify-content: center;
        align-items: center;
        flex: 0 0 auto;
        width: 100%;
        padding: 0 0.5mm;
    }
    .ps-qr canvas, .ps-qr img {
        width: 90% !important;
        height: auto !important;
        max-width: 130px;
        max-height: 130px;
        display: block;
    }
    .ps-scan {
        font-size: 6px;
        color: #5f5f5f;
        font-family: sans-serif;
        display: block;
        line-height: 1.5;
        margin-top: 1mm;
        margin-bottom: 1mm;
        white-space: nowrap;
    }
}


/* ═══ PAGINATION ═══ */
.pagination-wrap {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 16px 24px;
    border-top: 1px solid var(--border);
    background: var(--surface);
    border-radius: 0 0 16px 16px;
    flex-wrap: wrap;
    gap: 10px;
}
.pagination-info {
    font-size: 13px;
    color: var(--text-muted);
    font-weight: 500;
}
.pagination-btns {
    display: flex;
    align-items: center;
    gap: 4px;
}
.pg-btn {
    min-width: 36px;
    height: 36px;
    border-radius: 9px;
    border: 1.5px solid #e2e8f0;
    background: #ffffff;
    color: #374151;
    font-size: 13px;
    font-weight: 600;
    font-family: inherit;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 10px;
    transition: all 0.15s;
    white-space: nowrap;
}
.pg-btn:hover:not(:disabled) {
    background: #eff6ff;
    border-color: #93c5fd;
    color: #1d4ed8;
}
.pg-btn.active {
    background: linear-gradient(135deg, #1d4ed8, #3b82f6);
    border-color: transparent;
    color: white;
    box-shadow: 0 4px 12px rgba(59,130,246,0.35);
}
.pg-btn:disabled {
    opacity: 0.35;
    cursor: not-allowed;
    background: #f8fafc;
    border-color: #e2e8f0;
    color: #94a3b8;
}
.pg-dots {
    font-size: 14px;
    color: #94a3b8;
    padding: 0 2px;
    line-height: 36px;
    user-select: none;
}
</style>

<!-- ══════════════════════════════════════════════════════════
     PRINT STYLESHEET ALL — A4 Portrait, 4 kolom × 5 baris = 20 per halaman
     FIXED: setiap halaman punya wrapper .pa-page sendiri dengan header Nexora
══════════════════════════════════════════════════════════ -->
<style id="print-style-all" media="not all">
@page {
    size: A4 portrait;
    margin: 0 !important;
}
@media print {
    * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }

    html, body {
        margin: 0 !important;
        padding: 0 !important;
        background: white;
        width: 210mm;
        overflow: visible;
    }

    body > * { display: none !important; }
    #print-all-wrapper { display: block !important; }

    #print-all-wrapper {
        position: absolute;
        top: 0; left: 0;
        width: 210mm;
        background: white;
        overflow: visible;
    }

.pa-page {
    width: 210mm;
    height: 297mm;
    padding: 8mm 8mm 30mm 8mm;  /* ← bawah 15mm lebih besar */
    box-sizing: border-box;
    page-break-after: always;
    break-after: page;
    overflow: hidden;
    background: white;
    display: flex;
    flex-direction: column;
}
    .pa-page:last-child {
        page-break-after: avoid;
        break-after: avoid;
    }
    .pa-header {
        text-align: center;
        margin-bottom: 2mm;
        font-size: 7px;
        color: #444;
        font-family: sans-serif;
        line-height: 1.4;
        flex-shrink: 0;
    }
    .pa-header h2 {
        font-size: 9px;
        font-weight: 700;
        color: #000;
        margin-bottom: 1px;
    }

.pa-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    grid-template-rows: repeat(4, 1fr);
    gap: 2mm;
    width: 100%;
    flex: 1;
    min-height: 0;
    max-height: 255mm; 
}

.pa-card {
    border: 1px solid #2a2a2a;
    border-radius: 2px;
    padding: 0.5mm 1mm;
    text-align: center;
    page-break-inside: avoid;
    break-inside: avoid;
    background: white;
    width: 100%;
    overflow: hidden;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 0;
    min-height: 0;
}

.pa-logo {
    font-size: 8px;
    font-weight: 600;
    color: #777;
    font-family: sans-serif;
    letter-spacing: 0.04em;
    display: block;
    margin-top: 0.8mm;
    margin-bottom: 0.1mm;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    width: 100%;
}

.pa-divider {
    border: none;
    border-top: 0.4px dashed #bbb;
    margin: 0.1mm 0;
    display: block;
    width: 90%;
}

.pa-nama {
    font-size: 7px;
    font-weight: 700;
    line-height: 1.4;
    font-family: sans-serif;
    overflow: hidden;
    width: 100%;
    word-break: break-word;
    color: #000;
    margin: 0.2mm 0;
    display: block;
    max-height: 14mm;
}
.pa-lokasi {
    font-size: 8px;
    color: #555;
    font-family: sans-serif;
    display: block;
    overflow: hidden;
    white-space: nowrap;
    text-overflow: ellipsis;
    width: 100%;
    line-height: 1.5;
    margin-bottom: 0.1mm;
}

.pa-kode-label {
    font-size: 7px;
    color: #888;
    margin-top: 0.1mm;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    font-family: sans-serif;
    display: block;
    line-height: 1.1;
}

.pa-kode {
    font-size: 7px;
    font-weight: 700;
    font-family: monospace;
    letter-spacing: 0.1em;
    display: block;
    color: #000;
    line-height: 1.3;
    margin-bottom: 0mm;
}

.pa-qr {
    display: flex;
    justify-content: center;
    align-items: center;
    flex: 0 0 auto;
    width: 100%;
    padding: 0 0.5mm;
}

.pa-qr canvas,
.pa-qr img {
    width: 90% !important;
    height: auto !important;
    max-width: 130px;    /* ← dari 90px ke 130px */
    max-height: 130px;
    display: block;
}

.pa-scan {
    font-size: 6px;
    color: #5f5f5f;
    font-family: sans-serif;
    display: block;
    line-height: 1.5;
    margin-top:1mm;
    margin-bottom: 1mm;
    white-space: nowrap;
}
    .pa-jenis {
        display: none !important;
    }
}
</style>
</head>
<body>
 
<!-- ════════ SIDEBAR ════════ -->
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
        <a href="jadwal_service.php" class="nav-item">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Jadwal Service
        </a>
        <a href="data_barang.php" class="nav-item active">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
            Data Barang
        </a>
    </nav>
    <div class="sidebar-footer">
        <a href="login.php" class="logout-btn">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            Keluar
        </a>
    </div>
</aside>
 
<!-- ════════ MAIN ════════ -->
<div class="main-wrap">
    <header class="topbar">
        <div class="topbar-left">
            <img src="/pemeliharaan_monitoring/nexora.jpg" alt="PT Nexora Teknologi Nusantara" style="height:100px;width:auto;object-fit:contain;display:block;">
        </div>
        <div class="topbar-right">
            <div class="topbar-date" id="live-date"></div>
            <div class="user-chip">
                <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['username'],0,2)); ?></div>
                <div>
                    <div class="user-chip-name"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                    <div class="user-chip-role">Admin</div>
                </div>
            </div>
        </div>
    </header>
 
    <main class="content">
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <div class="page-title">Data Barang</div>
                <div class="page-sub">Beranda / Data Barang</div>
            </div>
            <div class="page-header-actions">
                <button class="btn-print-all" onclick="openModal('print-all')">
                    <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    Print Semua QR (<?php echo count($all_barang); ?>)
                </button>
                <button class="btn-primary" onclick="openModal('tambah')">
                    <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M12 5v14M5 12h14"/></svg>
                    Tambah Barang
                </button>
            </div>
        </div>
 
        <!-- Stat Cards -->
        <div class="stat-grid">
            <div class="stat-card">
                <div class="stat-icon-wrap"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg></div>
                <div class="stat-body"><div class="stat-label">Total Barang</div><div class="stat-value"><?php echo $stat_total; ?></div><div class="stat-desc">Semua perangkat terdaftar</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon-wrap"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
                <div class="stat-body"><div class="stat-label">Stok Aman</div><div class="stat-value"><?php echo $stat_aman; ?></div><div class="stat-desc">Stok lebih dari 1 unit</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon-wrap"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
                <div class="stat-body"><div class="stat-label">Perlu Restock</div><div class="stat-value"><?php echo $stat_restock; ?></div><div class="stat-desc">Stok &le; 1 unit</div></div>
            </div>
            <div class="stat-card">
                <div class="stat-icon-wrap"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg></div>
                <div class="stat-body"><div class="stat-label">Stok Kosong</div><div class="stat-value"><?php echo $stat_kosong; ?></div><div class="stat-desc">Stok 0 unit</div></div>
            </div>
        </div>
 
        <!-- Toast -->
        <?php if (isset($_GET['msg'])):
            $msgs = ['tambah'=>['','Barang berhasil ditambahkan.',''],'edit'=>['','Barang berhasil diperbarui.',''],'hapus'=>['','Barang berhasil dihapus.','hapus'],'duplikat'=>['','Kode barang sudah digunakan, gunakan kode lain.','warning']];
            $m = $msgs[$_GET['msg']] ?? null;
            if ($m): ?>
        <div class="toast <?php echo $m[2]; ?>">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <?php if($m[2]=='hapus'): ?><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M9 6V4h6v2"/>
                <?php elseif($m[2]=='warning'): ?><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                <?php else: ?><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/><?php endif; ?>
            </svg>
            <?php echo $m[1]; ?>
        </div>
        <?php endif; endif; ?>
 
        <!-- Filter Bar -->
        <form method="GET" action="">
            <div class="filter-bar">
                <div class="search-input">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                    <input type="text" name="search" placeholder="Cari nama, kode, lokasi..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
                <select name="jenis" class="filter-select">
                    <option value="">Semua Jenis</option>
                    <?php $jl = mysqli_query($conn, "SELECT DISTINCT jenis FROM barang ORDER BY jenis ASC"); while ($j = mysqli_fetch_assoc($jl)): ?>
                    <option value="<?php echo htmlspecialchars($j['jenis']); ?>" <?php if($filter_jenis==$j['jenis']) echo 'selected'; ?>><?php echo htmlspecialchars($j['jenis']); ?></option>
                    <?php endwhile; ?>
                </select>
                <button type="submit" class="btn-filter">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                    Filter
                </button>
                <?php if ($search || $filter_jenis): ?>
                <a href="data_barang.php" class="btn-reset">Reset</a>
                <?php endif; ?>
            </div>
        </form>
 
        <!-- Tabel -->
        <div class="card">
            <div class="card-header">
                <div class="card-header-left">
                    <div><div class="card-title">Daftar Barang</div><div class="card-count"><?php echo mysqli_num_rows($result); ?> data ditemukan</div></div>
                </div>
                <span class="scroll-hint" id="scroll-hint-badge">
                <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                    <path d="M5 12h14M13 6l6 6-6 6"/>
                </svg>
                Geser tabel
            </span>
                <div class="card-header-right">
                    <?php if ($stat_restock > 0): ?>
                    <button onclick="openRestockPopup()" style="display:flex;align-items:center;gap:7px;background:#fff1f2;color:#be123c;border:1px solid #fecaca;padding:8px 14px;border-radius:9px;font-size:12px;font-weight:700;cursor:pointer;font-family:inherit;animation:pulse-badge 1.5s infinite;">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <?php echo $stat_restock; ?> Barang Perlu Restock
                    </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="scroll-fade-wrap">
                <div class="table-wrap" id="main-table-wrap">
                <table>
                    <thead>
                        <tr><th>No</th><th>Kode Barang</th><th>Nama Barang</th><th>Lokasi</th><th>Jenis</th><th>Stok</th><th>Harga Satuan</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                    <?php if (mysqli_num_rows($result) == 0): ?>
                        <tr><td colspan="8"><div class="empty-state"><svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg><p>Tidak ada barang yang ditemukan.</p></div></td></tr>
                    <?php else: ?>
                        <?php $no = 1; while ($row = mysqli_fetch_assoc($result)):
                            $is_restock = ($row['stok'] <= 1);
                            $harga = (int)($row['harga'] ?? 0);
                        ?>
                        <tr class="<?php echo $is_restock ? 'restock-row' : ''; ?>">
                            <td class="no-cell"><?php echo str_pad($no++,2,'0',STR_PAD_LEFT); ?></td>
                            <td><span class="kode-cell"><?php echo htmlspecialchars($row['kode_barang']); ?></span></td>
                            <td>
                                <div class="nama-cell">
                                    <span class="nama-dot" style="background:<?php echo $is_restock ? '#ef4444' : 'var(--accent)'; ?>"></span>
                                    <?php echo htmlspecialchars($row['nama_barang']); ?>
                                    <?php if ($is_restock): ?><span style="font-size:10px;background:#fee2e2;color:#be123c;padding:2px 7px;border-radius:100px;font-weight:700;">RESTOCK</span><?php endif; ?>
                                </div>
                            </td>
                            <td><?php if (!empty($row['lokasi'])): ?><span class="lokasi-badge"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg><?php echo htmlspecialchars($row['lokasi']); ?></span><?php else: ?><span style="font-size:11px;color:var(--text-muted);">—</span><?php endif; ?></td>
                            <td><?php if (!empty($row['jenis'])): ?><span class="jenis-badge"><?php echo htmlspecialchars($row['jenis']); ?></span><?php else: ?><span style="font-size:11px;color:var(--text-muted);">—</span><?php endif; ?></td>
                            <td><?php $stok=(int)$row['stok']; if($stok===0) echo "<span class='stok-badge stok-danger'>● Kosong (0)</span>"; elseif($stok<=1) echo "<span class='stok-badge stok-warning'>⚠ $stok unit</span>"; else echo "<span class='stok-badge stok-ok'>$stok unit</span>"; ?></td>
                            <td class="harga-cell"><?php if($harga>0): ?><span class="harga-value">Rp <?php echo number_format($harga,0,',','.'); ?></span><?php else: ?><span class="harga-empty">Belum diisi</span><?php endif; ?></td>
                            <td>
                                <div class="action-group">
                                    <button class="btn-print" onclick="openPrint('<?php echo htmlspecialchars(addslashes($row['kode_barang'])); ?>','<?php echo htmlspecialchars(addslashes($row['nama_barang'])); ?>','<?php echo htmlspecialchars(addslashes($row['jenis'])); ?>','<?php echo htmlspecialchars(addslashes($row['lokasi'])); ?>',<?php echo (int)$row['stok']; ?>)">
                                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                        Print
                                    </button>
                                    <button class="btn-edit" onclick="openEdit(<?php echo (int)$row['id_barang']; ?>,'<?php echo htmlspecialchars(addslashes($row['kode_barang'])); ?>','<?php echo htmlspecialchars(addslashes($row['nama_barang'])); ?>','<?php echo htmlspecialchars(addslashes($row['lokasi'])); ?>','<?php echo htmlspecialchars(addslashes($row['jenis'])); ?>',<?php echo (int)$row['stok']; ?>,<?php echo $harga; ?>)">
                                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M11 4H4a2 2 0 00-2 2v14a2 2 0 002 2h14a2 2 0 002-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 013 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                        Edit
                                    </button>
                                    <a href="data_barang.php?hapus=<?php echo (int)$row['id_barang']; ?>" class="btn-hapus" onclick="return confirm('Yakin ingin menghapus barang ini?')">
                                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14H6L5 6"/><path d="M9 6V4h6v2"/></svg>
                                        Hapus
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    <?php endif; ?>
                        </tbody>
                </table>
                </div><!-- /table-wrap -->
                </div><!-- /scroll-fade-wrap -->
            </table>
            </div><!-- /table-wrap -->
            <!-- Pagination Bar -->
            <div style="padding:14px 24px;border-top:1px solid var(--border);background:var(--surface);border-radius:0 0 16px 16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div style="font-size:13px;color:var(--text-muted);font-weight:500;" id="pg-info"></div>
                <div style="display:flex;align-items:center;gap:4px;" id="pg-btns"></div>
            </div>
        </div><!-- /card -->
    </main>
</div><!-- /main-wrap -->
 

<!-- ════════ MODAL TAMBAH ════════ -->
<div class="modal-overlay" id="modal-tambah">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">Tambah Barang</div>
            <button class="modal-close" onclick="closeModal('tambah')"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="tambah">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Kode Barang</label>
                        <input type="text" name="kode_barang" id="kode-auto" class="form-input" placeholder="cth: BRG-001" required>
                        <span class="form-hint">Harus unik untuk setiap barang.</span>
                    </div>
                    <div class="form-group" style="justify-content:flex-end;">
                        <label class="form-label" style="opacity:0;">.</label>
                        <button type="button" onclick="generateKode()" style="padding:10px 14px;border-radius:9px;border:1px solid var(--border);background:var(--surface-3);font-size:12px;font-weight:600;color:var(--text-secondary);cursor:pointer;font-family:inherit;">⚡ Generate Otomatis</button>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label">Nama Barang</label>
                    <input type="text" name="nama_barang" class="form-input" placeholder="cth: HP 131A Black Toner Cartridge" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Lokasi</label>
                        <select name="lokasi" class="form-select" required><?php lokasiOptions(''); ?></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Jenis Barang</label>
                        <select name="jenis" class="form-select" required><?php jenisOptions(''); ?></select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Jumlah Stok</label>
                        <input type="number" name="stok" class="form-input" min="0" value="1" required>
                        <span class="form-hint">Notifikasi restock otomatis jika stok &le; 1.</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Harga Satuan (Rp)</label>
                        <div class="harga-input-wrap"><span class="prefix">Rp</span><input type="number" name="harga" class="form-input" min="0" value="0" placeholder="0"></div>
                        <span class="form-hint">Isi 0 jika belum diketahui.</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('tambah')">Batal</button>
                <button type="submit" class="btn-submit">Simpan Barang</button>
            </div>
        </form>
    </div>
</div>
 
<!-- ════════ MODAL EDIT ════════ -->
<div class="modal-overlay" id="modal-edit">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">Edit Barang</div>
            <button class="modal-close" onclick="closeModal('edit')"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <form method="POST">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit-id">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Kode Barang</label>
                        <input type="text" id="edit-kode-display" class="form-input" readonly tabindex="-1">
                        <p class="form-hint" style="color:#ef4444;">⚠️ Kode barang tidak dapat diubah setelah disimpan.</p>
                    </div>
                    <div class="form-group"></div>
                </div>
                <div class="form-group">
                    <label class="form-label">Nama Barang</label>
                    <input type="text" id="edit-nama-display" class="form-input" readonly tabindex="-1">
                    <p class="form-hint" style="color:#ef4444;">⚠️ Nama barang tidak dapat diubah setelah disimpan.</p>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Lokasi</label>
                        <select name="lokasi" id="edit-lokasi" class="form-select" required><?php lokasiOptions(''); ?></select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Jenis Barang</label>
                        <select name="jenis" id="edit-jenis" class="form-select" required><?php jenisOptions(''); ?></select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Jumlah Stok</label>
                        <input type="number" name="stok" id="edit-stok" class="form-input" min="0" required>
                        <span class="form-hint">Notifikasi restock otomatis jika stok &le; 1.</span>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Harga Satuan (Rp)</label>
                        <div class="harga-input-wrap"><span class="prefix">Rp</span><input type="number" name="harga" id="edit-harga" class="form-input" min="0" value="0"></div>
                        <span class="form-hint">Isi 0 jika belum diketahui.</span>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn-cancel" onclick="closeModal('edit')">Batal</button>
                <button type="submit" class="btn-submit">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
 
<!-- ════════ MODAL PRINT SINGLE ════════ -->
<div class="modal-overlay" id="modal-print">
    <div class="modal print-modal">
        <div class="modal-header">
            <div class="modal-title">Print Label QR Code</div>
            <button class="modal-close" onclick="closeModal('print')"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <div class="modal-body">
            <p style="font-size:13px;color:var(--text-muted);">Preview label — scan QR untuk melihat informasi barang:</p>
            <div class="qr-preview-box">
                <div class="prev-nama" id="preview-nama"></div>
                <div class="prev-kode" id="preview-kode"></div>
                <div id="preview-qrcode" style="margin:8px 0;"></div>
                <div class="prev-info" id="preview-info"></div>
                <div style="margin-top:6px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:8px 14px;font-size:12px;color:#15803d;font-weight:600;text-align:center;">
                    QR berisi: Nama · Kode · Jenis · Lokasi · Stok
                </div>
                <div class="qr-hint">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
                    Scan QR → tampil nama, kode, stok &amp; lokasi
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn-cancel" onclick="closeModal('print')">Tutup</button>
            <button type="button" class="btn-submit" onclick="doPrint()" style="display:flex;align-items:center;gap:8px;">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                Cetak Sekarang
            </button>
        </div>
    </div>
</div>
 
<!-- ════════ MODAL PRINT ALL ════════ -->
<div class="modal-overlay" id="modal-print-all">
    <div class="modal print-all-modal">
        <div class="modal-header">
            <div class="modal-title">Print Semua Label QR Code</div>
            <button class="modal-close" onclick="closeModal('print-all')"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg></button>
        </div>
        <div class="modal-body">
            <div class="print-all-info">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <div class="print-all-info-text">Fitur ini akan mencetak <strong>semua label QR</strong> sesuai data yang ditampilkan saat ini (termasuk filter aktif).</div>
            </div>
            <div class="print-all-summary">
                <div class="print-all-summary-title">Ringkasan Data</div>
                <div class="print-all-stat-row"><span class="print-all-stat-label">Total label akan dicetak</span><span class="print-all-stat-val"><?php echo count($all_barang); ?> label</span></div>
                <div class="print-all-stat-row">
                    <span class="print-all-stat-label">Filter aktif</span>
                    <span class="print-all-stat-val"><?php $aktif=[]; if($search) $aktif[]='Cari: "'.htmlspecialchars($search).'"'; if($filter_jenis) $aktif[]='Jenis: '.htmlspecialchars($filter_jenis); echo $aktif ? implode(', ',$aktif) : 'Tidak ada (semua barang)'; ?></span>
                </div>
                <div class="print-all-progress">
                    <div class="progress-bar-wrap" id="pa-progress-wrap"><div class="progress-bar-inner" id="pa-progress-bar"></div></div>
                    <div class="progress-label" id="pa-progress-label">Membuat QR code...</div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn-cancel" onclick="closeModal('print-all')">Batal</button>
            <button type="button" class="btn-submit-green" id="btn-do-print-all" onclick="doPrintAll()">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                Cetak Semua Sekarang
            </button>
        </div>
    </div>
</div>
 
<!-- ════════ RESTOCK POPUP ════════ -->
<div class="restock-overlay" id="restock-overlay">
    <div class="restock-modal">
        <div class="restock-header">
            <div class="restock-icon-wrap"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg></div>
            <div class="restock-header-text"><h3>Peringatan Stok Menipis!</h3><p>Barang berikut perlu segera di-restock.</p></div>
        </div>
        <div class="restock-body">
            <div class="restock-list">
                <?php foreach ($restock_items as $ri): ?>
                <div class="restock-item">
                    <div class="restock-item-left">
                        <div class="restock-item-nama"><?php echo htmlspecialchars($ri['nama_barang']); ?></div>
                        <div class="restock-item-kode"><?php echo htmlspecialchars($ri['kode_barang']); ?> &bull; <?php echo htmlspecialchars($ri['jenis']); ?></div>
                    </div>
                    <div class="restock-item-right">
                        <span class="restock-stok-badge"><?php echo $ri['stok']==0?'KOSONG':'Sisa '.$ri['stok'].' unit'; ?></span>
                        <span class="restock-lokasi"><?php echo htmlspecialchars($ri['lokasi']); ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="restock-footer">
            <button class="btn-restock-snooze" onclick="snoozeRestock()">Ingatkan Nanti</button>
            <button class="btn-restock-close" onclick="closeRestock()">Mengerti, Tutup</button>
        </div>
    </div>
</div>
 
 
<!-- ══════════════════════════════════
     PRINT AREA — SINGLE
══════════════════════════════════ -->
<div id="print-single-wrapper">
    <div class="ps-card">
        <div class="ps-logo">PT Nexora Teknologi Nusantara<br>IT Maintenance</div>
        <hr class="ps-divider">
        <div class="ps-nama" id="ps-nama"></div>
        <div class="ps-lokasi" id="ps-lokasi"></div>
        <hr class="ps-divider">
        <div class="ps-kode-label">Kode Barang</div>
        <div class="ps-kode" id="ps-kode"></div>
        <div class="ps-qr" id="ps-qrcode"></div>
        <div class="ps-scan">Scan QR Code untuk melihat informasi stok barang</div>
    </div>
</div>
 
<!-- ══════════════════════════════════
     PRINT AREA — ALL (dikosongkan, diisi JS per halaman)
══════════════════════════════════ -->
<div id="print-all-wrapper"></div>
 
 
<!-- ════════ PHP HELPERS ════════ -->
<?php
function lokasiOptions($sel) {
    $list = ['CCR #34','CCR CNG','CCR PLTGU','CCR PLTU #12','CCR PLTU #3,4','CCR PLTU #34','CCTV','CNG','CR Mekanik PLTGU','Gudang','Inventory','Inventory Kontrol dan Gudang','Inventory, Sekertaris SM dan RendalHar','K3','K3 Keamanan','K3 Keamanan dan Stand By Sinfo','Keamanan','Keamanan (Bawean)','Keamanan dan Listrik','Keuangan','Kimia Lab, Sinfo','Kontrol PLTGU','Leader CCR PLTGU','Lingkungan','Listrik PLTGU dan Stand By Sinfo','Listrik PLTU','Listrik PLTU dan Stand By Sinfo','Manajer Operasi','Mekanik PLTGU','Mekanik PLTGU dan Rendalop PLTGU','Mekanik PLTU','MMRK','MO','MO dan Ruang Ir. Sutomo','Omamo','One Gate','Pengadaan','Pengadaan, Kimia Lab, Sinfo','PTW PLTGU dan Stand By Sinfo','PTW PLTU CCR 1-2','RendalHar','RendalHar Omamo','RendalOp','Rendalhar','Ruang Ir. Muchtar Azis','Ruang Ir. Sutomo','Samsul Bahri','Sarana','SDM','Sekertariat','Sekertariat dan RendalHar','Sekertaris SM','Sekretariat','Sinfo','SM dan Stand By Sinfo','SO','Stand By Sinfo','Stand By Sinfo dan SDM','Stand By Sinfo dan Samsul Bahri','Standby Sinfo','System Owner','Umum'];
    echo '<option value="">-- Pilih Lokasi --</option>';
    foreach ($list as $l) echo '<option value="'.htmlspecialchars($l).'"'.($sel==$l?' selected':'').'>'.htmlspecialchars($l).'</option>';
}
function jenisOptions($sel) {
    $list = ['CCTV','MATERIAL OPERASI','MATERIAL SINFO','PC SUPPORT','PRINTER','PROYEKTOR','TONER'];
    echo '<option value="">-- Pilih Jenis --</option>';
    foreach ($list as $j) echo '<option value="'.htmlspecialchars($j).'"'.($sel==$j?' selected':'').'>'.htmlspecialchars($j).'</option>';
}
?>
 
<!-- ════════ JAVASCRIPT ════════ -->
<script>
// ── DATE ──
function updateDate() {
    document.getElementById('live-date').textContent = new Date().toLocaleDateString('id-ID',{weekday:'long',year:'numeric',month:'long',day:'numeric'});
}
updateDate(); setInterval(updateDate, 60000);
 
// ── MODAL ──
function openModal(t)  { document.getElementById('modal-'+t).classList.add('open'); }
function closeModal(t) { document.getElementById('modal-'+t).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(o => o.addEventListener('click', e => { if(e.target===o) o.classList.remove('open'); }));
 
// ── EDIT ──
function openEdit(id, kode, nama, lokasi, jenis, stok, harga) {
    document.getElementById('edit-id').value           = id;
    document.getElementById('edit-kode-display').value = kode;
    document.getElementById('edit-nama-display').value = nama;
    document.getElementById('edit-lokasi').value       = lokasi;
    document.getElementById('edit-jenis').value        = jenis;
    document.getElementById('edit-stok').value         = stok;
    document.getElementById('edit-harga').value        = harga || 0;
    openModal('edit');
}
 
// ── GENERATE KODE ──
function generateKode() {
    const rand = Math.random().toString(36).substring(2,5).toUpperCase();
    document.getElementById('kode-auto').value = 'BRG-' + rand + Date.now().toString().slice(-5);
}
 
// ── QR HELPERS ──
function buildQrText(nama, kode, jenis, lokasi, stok) {
    return 'Nama Barang : ' + nama + '\nKode Barang : ' + kode + '\nJenis       : ' + jenis + '\nLokasi      : ' + (lokasi||'-') + '\nStok        : ' + stok + ' unit';
}
function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str||''));
    return d.innerHTML;
}
 
// ════════════════════════════════════════════════════
// PRINT SINGLE
// ════════════════════════════════════════════════════
let currentPrintData = {};
 
function openPrint(kode, nama, jenis, lokasi, stok) {
    currentPrintData = { kode, nama, jenis, lokasi, stok };
    document.getElementById('preview-nama').textContent = nama;
    document.getElementById('preview-kode').textContent = kode;
    document.getElementById('preview-info').textContent = jenis + (lokasi ? ' · ' + lokasi : '');
    const c = document.getElementById('preview-qrcode');
    c.innerHTML = '';
    new QRCode(c, { text: buildQrText(nama,kode,jenis,lokasi,stok), width:180, height:180, colorDark:'#000000', colorLight:'#ffffff', correctLevel:QRCode.CorrectLevel.M });
    openModal('print');
}
 
function doPrint() {
    const { kode, nama, jenis, lokasi, stok } = currentPrintData;
    document.getElementById('ps-nama').textContent   = nama;
    document.getElementById('ps-lokasi').textContent = lokasi ? '📍 ' + lokasi : '';
    document.getElementById('ps-kode').textContent   = kode;
    const qrEl = document.getElementById('ps-qrcode');
    qrEl.innerHTML = '';
new QRCode(qrEl, {
    text: buildQrText(nama,kode,jenis,lokasi,stok),
    width: 120,
    height: 120,
    colorDark:'#000000', colorLight:'#ffffff',
    correctLevel:QRCode.CorrectLevel.M
});
    setTimeout(() => {
        document.getElementById('print-style-single').media = 'print';
        document.getElementById('print-style-all').media = 'not all';
        setTimeout(() => {
            window.print();
            const restore = () => { document.getElementById('print-style-single').media = 'not all'; };
            window.addEventListener('afterprint', restore, { once: true });
            setTimeout(restore, 4000);
        }, 200);
    }, 600);
}
 
// ════════════════════════════════════════════════════
// PRINT ALL — FIXED: setiap halaman punya .pa-page sendiri + header Nexora
// ════════════════════════════════════════════════════
const allBarangData = <?php echo json_encode(array_map(function($b){ return ['kode'=>$b['kode_barang'],'nama'=>$b['nama_barang'],'jenis'=>$b['jenis'],'lokasi'=>$b['lokasi'],'stok'=>(int)$b['stok']]; }, $all_barang)); ?>;
const PRINT_DATE    = '<?php echo date('d/m/Y H:i'); ?>';
const FILTER_INFO   = '<?php echo addslashes($filter_info_js); ?>';

// Buat 1 kartu QR lalu append ke grid yang ditentukan
function createCardToGrid(item, index, grid) {
    return new Promise((resolve) => {
        const safeId = 'paqr_' + index;
        const card = document.createElement('div');
        card.className = 'pa-card';
        card.innerHTML =
            '<div class="pa-logo">PT Nexora Teknologi Nusantara<br>IT Maintenance</div>' +
            '<hr class="pa-divider">' +
            '<span class="pa-nama">' + escHtml(item.nama) + '</span>' +
            '<span class="pa-lokasi">' + (item.lokasi ? '📍 ' + escHtml(item.lokasi) : '—') + '</span>' +
            '<hr class="pa-divider">' +
            '<span class="pa-kode-label">Kode Barang</span>' +
            '<span class="pa-kode">' + escHtml(item.kode) + '</span>' +
            '<div class="pa-qr" id="' + safeId + '"></div>' +
            '<span class="pa-scan">Scan QR Code untuk melihat informasi stok barang</span>';
        grid.appendChild(card);

        const qrContainer = document.getElementById(safeId);
        try {
        new QRCode(qrContainer, {
            text: buildQrText(item.nama, item.kode, item.jenis, item.lokasi, item.stok),
            width: 120,    /* ← dari 200 ke 120 */
            height: 120,
            colorDark: '#000000', colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
        } catch(e) { resolve(); return; }

        let attempts = 0;
        function waitForQr() {
            const canvas = qrContainer.querySelector('canvas');
            const img    = qrContainer.querySelector('img');
            if (canvas) { resolve(); return; }
            if (img) {
                if (img.complete && img.naturalWidth > 0) { resolve(); return; }
                img.onload = () => resolve(); img.onerror = () => resolve(); return;
            }
            if (++attempts < 60) setTimeout(waitForQr, 50); else resolve();
        }
        setTimeout(waitForQr, 30);
    });
}

async function doPrintAll() {
    if (allBarangData.length === 0) { alert('Tidak ada data barang untuk dicetak.'); return; }

    const btn      = document.getElementById('btn-do-print-all');
    const progWrap = document.getElementById('pa-progress-wrap');
    const progBar  = document.getElementById('pa-progress-bar');
    const progLbl  = document.getElementById('pa-progress-label');

    btn.disabled = true;
    btn.innerHTML = '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;animation:spin 1s linear infinite"><path d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" opacity=".25"/><path d="M21 12a9 9 0 01-9 9"/></svg> Membuat QR...';
    progWrap.style.display = 'block';
    progLbl.style.display  = 'block';

    // Kosongkan wrapper
    const wrapper = document.getElementById('print-all-wrapper');
    wrapper.innerHTML = '';

    const ITEMS_PER_PAGE = 16; // tetap 12 (4 kolom × 3 baris)
    const totalPages     = Math.ceil(allBarangData.length / ITEMS_PER_PAGE);
    let   globalIndex    = 0;

    for (let p = 0; p < totalPages; p++) {
        // ── Buat elemen halaman ──
        const page = document.createElement('div');
        page.className = 'pa-page';

        // Header Nexora di setiap halaman
        const headerDiv = document.createElement('div');
        headerDiv.className = 'pa-header';
        headerDiv.innerHTML =
            '<h2>PT Nexora Teknologi Nusantara — IT Maintenance</h2>' +
            '<div>Label QR Code Inventaris Barang &nbsp;|&nbsp; Dicetak: ' + PRINT_DATE +
            (FILTER_INFO ? ' &nbsp;|&nbsp; Filter: ' + FILTER_INFO : '') + '</div>' +
            '<div>Halaman ' + (p + 1) + ' / ' + totalPages + '</div>';
        page.appendChild(headerDiv);

        // Grid kartu
        const grid = document.createElement('div');
        grid.className = 'pa-grid';
        page.appendChild(grid);

        wrapper.appendChild(page);

        // ── Isi kartu untuk halaman ini ──
        const pageItems = allBarangData.slice(p * ITEMS_PER_PAGE, (p + 1) * ITEMS_PER_PAGE);
        for (let i = 0; i < pageItems.length; i++) {
            await createCardToGrid(pageItems[i], globalIndex, grid);
            globalIndex++;
            const pct = Math.round((globalIndex / allBarangData.length) * 100);
            progBar.style.width = pct + '%';
            progLbl.textContent = 'Membuat QR ' + globalIndex + ' / ' + allBarangData.length + '...';
        }
    }

    progLbl.textContent = 'Semua QR siap! Membuka dialog cetak...';
    await new Promise(r => setTimeout(r, 800));

    document.getElementById('print-style-all').media    = 'print';
    document.getElementById('print-style-single').media = 'not all';
    await new Promise(r => setTimeout(r, 200));
    window.print();

    function restoreAll() {
        document.getElementById('print-style-all').media = 'not all';
        btn.disabled = false;
        btn.innerHTML =
            '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg> Cetak Semua Sekarang';
        progWrap.style.display = 'none';
        progLbl.style.display  = 'none';
        progBar.style.width    = '0%';
    }
    window.addEventListener('afterprint', restoreAll, { once: true });
    setTimeout(restoreAll, 4000);
}
 
// ── RESTOCK POPUP ──
const SNOOZE_KEY = 'restock_snooze_until';
function openRestockPopup() { document.getElementById('restock-overlay').classList.add('open'); }
function closeRestock()     { document.getElementById('restock-overlay').classList.remove('open'); localStorage.setItem(SNOOZE_KEY, Date.now()+(8*60*60*1000)); }
function snoozeRestock()    { document.getElementById('restock-overlay').classList.remove('open'); localStorage.setItem(SNOOZE_KEY, Date.now()+(30*60*1000)); }
 
<?php if (count($restock_items) > 0): ?>
document.addEventListener('DOMContentLoaded', () => {
    const s = parseInt(localStorage.getItem(SNOOZE_KEY)||'0');
    if (Date.now() > s) setTimeout(() => openRestockPopup(), 800);
});
<?php endif; ?>
 
// ── AUTO-DISMISS TOAST ──
setTimeout(() => {
    const t = document.querySelector('.toast');
    if (t) { t.style.transition='opacity 0.4s'; t.style.opacity='0'; setTimeout(()=>t.remove(),400); }
}, 5000);
// ── SCROLL FADE & HINT ──
(function() {
    const wrap     = document.getElementById('main-table-wrap');
    const fadeWrap = wrap ? wrap.closest('.scroll-fade-wrap') : null;
    const hint     = document.getElementById('scroll-hint-badge');
    if (!wrap || !fadeWrap) return;

    function update() {
        const { scrollLeft, scrollWidth, clientWidth } = wrap;
        const canScroll = scrollWidth > clientWidth + 2;
        fadeWrap.classList.toggle('no-scroll', !canScroll);
        fadeWrap.classList.toggle('at-start',  scrollLeft < 4);
        fadeWrap.classList.toggle('at-end',    scrollLeft >= scrollWidth - clientWidth - 4);
        if (hint) {
            hint.style.display = canScroll ? '' : 'none';
        }
    }

    wrap.addEventListener('scroll', update, { passive: true });
    window.addEventListener('resize', update);
    setTimeout(() => {
        update();
        const { scrollWidth, clientWidth } = wrap;
        if (hint && scrollWidth > clientWidth + 2) {
            hint.classList.add('visible');
        }
    }, 400);
})();


(function() {
    const ROWS_PER_PAGE = 20;
    const tbody = document.querySelector('table tbody');
    if (!tbody) return;
    const allRows = Array.from(tbody.querySelectorAll('tr'));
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
        document.getElementById('pg-info').textContent = 'Menampilkan ' + start + '–' + end + ' dari ' + totalRows + ' data';
    }

    function renderBtns() {
        const c = document.getElementById('pg-btns');
        c.innerHTML = '';

        // Prev
        const prev = mkBtn(currentPage === 1, '‹', () => showPage(currentPage - 1));
        c.appendChild(prev);

        // Page numbers
        getRange(currentPage, totalPages).forEach(p => {
            if (p === '...') {
                const s = document.createElement('span');
                s.style.cssText = 'font-size:14px;color:#94a3b8;padding:0 4px;line-height:36px;user-select:none;';
                s.textContent = '···';
                c.appendChild(s);
            } else {
                const b = mkBtn(false, p, () => showPage(p), p === currentPage);
                c.appendChild(b);
            }
        });

        // Next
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
            b.onmouseover = () => { if (!active) { b.style.background='#eff6ff'; b.style.borderColor='#93c5fd'; b.style.color='#1d4ed8'; } };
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