<?php
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] != "Admin") {
    header("Location: login.php");
    exit;
}

$conn = mysqli_connect("localhost","root","","pemeliharaan_monitoring");

// ── Handler: tandai semua notif dibaca ───────────────────────
if (isset($_GET['mark_read'])) {
    mysqli_query($conn, "UPDATE notifications SET is_read=1 WHERE to_role='Admin' AND is_read=0");
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

// ── Bersihkan notif System lama & duplikat ────────────────────
@mysqli_query($conn,
    "DELETE FROM notifications
     WHERE from_role='System' AND to_role='Admin' AND is_read=1
     AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)"
);
@mysqli_query($conn,
    "DELETE n1 FROM notifications n1
     INNER JOIN notifications n2
     ON n1.modul = n2.modul AND n1.id_target = n2.id_target
        AND n1.judul = n2.judul AND n1.to_role='Admin' AND n2.to_role='Admin'
        AND n1.from_role='System' AND n2.from_role='System' AND n1.id < n2.id"
);

// ── Auto-notif: stok habis (stok = 0) ────────────────────────
$_sh = mysqli_query($conn, "SELECT * FROM barang WHERE stok = 0");
while ($_b = mysqli_fetch_assoc($_sh)) {
    $_c = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COUNT(*) FROM notifications WHERE modul='barang' AND id_target={$_b['id_barang']}
         AND from_role='System' AND to_role='Admin' AND judul LIKE '%Habis%'
         AND (is_read = 0 OR DATE(created_at) = CURDATE())"
    ));
    if ($_c[0] == 0) {
        $_n = mysqli_real_escape_string($conn, $_b['nama_barang']);
        mysqli_query($conn, "INSERT INTO notifications (from_role,to_role,judul,pesan,modul,id_target)
            VALUES ('System','Admin','🚨 Stok Habis: $_n',
            'Stok barang \"$_n\" sudah HABIS (0 unit). Segera lakukan pengadaan.','barang',{$_b['id_barang']})");
    }
}

// ── Auto-notif: stok kritis (stok = 1) ───────────────────────
$_sk = mysqli_query($conn, "SELECT * FROM barang WHERE stok = 1");
while ($_b = mysqli_fetch_assoc($_sk)) {
    $_c = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COUNT(*) FROM notifications WHERE modul='barang' AND id_target={$_b['id_barang']}
         AND from_role='System' AND to_role='Admin' AND judul LIKE '%Kritis%'
         AND (is_read = 0 OR DATE(created_at) = CURDATE())"
    ));
    if ($_c[0] == 0) {
        $_n = mysqli_real_escape_string($conn, $_b['nama_barang']);
        mysqli_query($conn, "INSERT INTO notifications (from_role,to_role,judul,pesan,modul,id_target)
            VALUES ('System','Admin','⚠️ Stok Kritis: $_n',
            'Stok barang \"$_n\" tinggal 1 unit. Segera lakukan pengadaan.','barang',{$_b['id_barang']})");
    }
}

// ── Auto-notif: jadwal terlewat ───────────────────────────────
$_jl = mysqli_query($conn, "SELECT * FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance < CURDATE()");
while ($_j = mysqli_fetch_assoc($_jl)) {
    $_c = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COUNT(*) FROM notifications WHERE modul='jadwal_maintenance' AND id_target={$_j['id_jadwal']}
         AND from_role='System' AND to_role='Admin' AND judul LIKE '%Terlewat%'
         AND (is_read = 0 OR DATE(created_at) = CURDATE())"
    ));
    if ($_c[0] == 0) {
        $_n   = mysqli_real_escape_string($conn, $_j['nama_perangkat']);
        $_tgl = date('d/m/Y', strtotime($_j['tanggal_maintenance']));
        $_hl  = (int)floor((time() - strtotime($_j['tanggal_maintenance'])) / 86400);
        $_inf = $_hl > 0 ? " ($_hl hari yang lalu)" : "";
        mysqli_query($conn, "INSERT INTO notifications (from_role,to_role,judul,pesan,modul,id_target)
            VALUES ('System','Admin','❌ Jadwal Terlewat: $_n',
            'Jadwal maintenance \"$_n\" pada $_tgl{$_inf} belum diselesaikan. Segera tindak lanjuti.',
            'jadwal_maintenance',{$_j['id_jadwal']})");
    }
}

// ── Auto-notif: jadwal segera (dalam 3 hari ke depan) ─────────
$_js = mysqli_query($conn, "SELECT * FROM jadwal_maintenance WHERE status!='selesai'
    AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)");
while ($_j = mysqli_fetch_assoc($_js)) {
    $_c = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COUNT(*) FROM notifications WHERE modul='jadwal_maintenance' AND id_target={$_j['id_jadwal']}
         AND from_role='System' AND to_role='Admin' AND judul LIKE '%Segera%'
         AND (is_read = 0 OR DATE(created_at) = CURDATE())"
    ));
    if ($_c[0] == 0) {
        $_n   = mysqli_real_escape_string($conn, $_j['nama_perangkat']);
        $_tgl = date('d/m/Y', strtotime($_j['tanggal_maintenance']));
        $_sh2 = (int)ceil((strtotime($_j['tanggal_maintenance']) - time()) / 86400);
        $_inf = $_sh2 <= 0 ? "hari ini" : "dalam $_sh2 hari lagi";
        mysqli_query($conn, "INSERT INTO notifications (from_role,to_role,judul,pesan,modul,id_target)
            VALUES ('System','Admin','📅 Jadwal Segera: $_n',
            'Jadwal maintenance \"$_n\" jatuh tempo pada $_tgl ($_inf). Pastikan sudah dipersiapkan.',
            'jadwal_maintenance',{$_j['id_jadwal']})");
    }
}

// ── Ambil data notif ──────────────────────────────────────────
$notif_unread = (int)mysqli_fetch_row(mysqli_query($conn,
    "SELECT COUNT(*) FROM notifications WHERE to_role='Admin' AND is_read=0"
))[0];
$notif_list = mysqli_query($conn,
    "SELECT * FROM notifications WHERE to_role='Admin' ORDER BY is_read ASC, created_at DESC LIMIT 20"
);

function time_ago_admin($ts) {
    if (!$ts) return '<span style="color:#aaa">—</span>';
    $diff = time() - strtotime($ts);
    if ($diff < 60)    return $diff . 'd lalu';
    if ($diff < 3600)  return floor($diff/60) . 'm lalu';
    if ($diff < 86400) return floor($diff/3600) . 'j lalu';
    return date('d/m/y H:i', strtotime($ts));
}

$total_jadwal   = mysqli_num_rows(mysqli_query($conn, "SELECT id_jadwal FROM jadwal_maintenance"));
$total_barang   = mysqli_num_rows(mysqli_query($conn, "SELECT * FROM barang"));
$total_riwayat  = mysqli_num_rows(mysqli_query($conn, "SELECT id_jadwal FROM jadwal_maintenance WHERE status='selesai'"));
$total_mendekat = mysqli_num_rows(mysqli_query($conn,
    "SELECT id_jadwal FROM jadwal_maintenance
     WHERE status != 'selesai'
       AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)"
));

$search_riwayat = isset($_GET['search_riwayat'])
    ? mysqli_real_escape_string($conn, $_GET['search_riwayat']) : '';

$where_riwayat = "WHERE status='selesai'";
if ($search_riwayat) {
    $where_riwayat .= " AND (nama_perangkat LIKE '%$search_riwayat%'
                          OR jenis LIKE '%$search_riwayat%'
                          OR lokasi LIKE '%$search_riwayat%')";
}

$riwayat = mysqli_query($conn,
    "SELECT * FROM jadwal_maintenance $where_riwayat ORDER BY tanggal_maintenance DESC LIMIT 50"
);
$riwayat_export = mysqli_query($conn,
    "SELECT * FROM jadwal_maintenance $where_riwayat ORDER BY tanggal_maintenance DESC"
);
$upcoming = mysqli_query($conn,
    "SELECT * FROM jadwal_maintenance WHERE status != 'selesai' ORDER BY tanggal_maintenance ASC LIMIT 5"
);

// ============================================================
// Ambil SEMUA setting penandatangan BA dari database
// ============================================================
$setting_result = mysqli_query($conn,
    "SELECT setting_key, setting_value FROM app_settings
     WHERE setting_key IN ('nama_mentor','jabatan_mentor','nama_teknisi','jabatan_teknisi','kota_ba')"
);
$nama_mentor     = '';
$jabatan_mentor  = '';
$nama_teknisi    = '';
$jabatan_teknisi = '';
$kota_ba         = 'Gresik';

while ($row_s = mysqli_fetch_assoc($setting_result)) {
    switch ($row_s['setting_key']) {
        case 'nama_mentor':    $nama_mentor     = $row_s['setting_value']; break;
        case 'jabatan_mentor': $jabatan_mentor  = $row_s['setting_value']; break;
        case 'nama_teknisi':   $nama_teknisi    = $row_s['setting_value']; break;
        case 'jabatan_teknisi':$jabatan_teknisi = $row_s['setting_value']; break;
        case 'kota_ba':        $kota_ba         = $row_s['setting_value']; break;
    }
}
// Fallback jika kolom belum ada di DB
if (!$jabatan_mentor) $jabatan_mentor  = 'Asman Senior System Owner';
if (!$nama_teknisi)   $nama_teknisi    = 'Linda Aqnes';
if (!$jabatan_teknisi)$jabatan_teknisi = 'Technician Teknologi & Informasi';
// ============================================================

$base_url      = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
$foto_base_url = $base_url . '/pemeliharaan_monitoring/uploads/foto_service/';
$logo_url      = $base_url . '/pemeliharaan_monitoring/nexora.jpg';
?>
 

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin — Sistem IT Maintenance</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
    *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

    :root {
        --navy: #0f1b35; --navy-mid: #162040; --navy-light: #1e2d56;
        --accent: #3b82f6; --accent-glow: rgba(59,130,246,0.18); --accent-2: #06b6d4;
        --surface: #ffffff; --surface-2: #f8fafd; --border: rgba(0,0,0,0.07);
        --text-primary: #0f172a; --text-secondary: #3f4347; --text-muted: #444a52;
        --green: #10b981; --amber: #f59e0b; --red: #ef4444;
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
    .topbar { height: var(--header-h); background: var(--surface); border-bottom: 1px solid var(--border); display: flex; align-items: center; justify-content: space-between; padding: 0 32px; position: sticky; top: 0; z-index: 200; }
    /* ── NOTIF ── */
    .notif-chip{position:relative;width:38px;height:38px;border-radius:50%;background:#f8fafd;border:1px solid var(--border);display:flex;align-items:center;justify-content:center;cursor:pointer;transition:background .15s;text-decoration:none;flex-shrink:0;}
    .notif-chip:hover{background:#eff6ff;border-color:#93c5fd}
    .notif-chip svg{width:17px;height:17px;color:#64748b;pointer-events:none;}
    .notif-dot{position:absolute;top:5px;right:5px;width:8px;height:8px;background:#f43f5e;border-radius:50%;border:2px solid #fff;pointer-events:none;}
    .notif-panel{position:fixed;top:78px;right:20px;width:340px;max-height:480px;background:#fff;border:1px solid var(--border);border-radius:14px;box-shadow:0 8px 32px rgba(0,0,0,0.12);z-index:9999;display:none;flex-direction:column;overflow:hidden;}
    .notif-panel.open{display:flex;animation:npFadeIn .2s ease;}
    @keyframes npFadeIn{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
    .notif-panel-head{padding:13px 16px;border-bottom:1px solid var(--border);font-weight:700;font-size:13px;color:var(--text-primary);display:flex;align-items:center;justify-content:space-between;background:#f8fafd;flex-shrink:0;}
    .notif-scroll-area{overflow-y:auto;flex:1;}
    .notif-scroll-area::-webkit-scrollbar{width:4px}
    .notif-scroll-area::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}
    .notif-item{padding:11px 16px;border-bottom:1px solid rgba(0,0,0,0.05);transition:background .12s;}
    .notif-item:last-child{border-bottom:none}
    .notif-item:hover{background:#f0f7ff}
    .notif-item.unread{background:#f8fbff;}
    .notif-title{font-weight:600;font-size:13px;color:var(--text-primary);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
    .notif-body{font-size:12px;color:var(--text-secondary);margin-top:2px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
    .notif-time{font-size:11px;color:#94a3b8;margin-top:4px;display:flex;align-items:center;gap:4px;}
    .nbadge{display:inline-flex;align-items:center;padding:2px 8px;border-radius:20px;font-size:10.5px;font-weight:600;}
    .nbadge-rose{background:#ffe4e6;color:#9f1239;border:1px solid #fda4af;}
    .nbadge-gray{background:#f1f5f9;color:#475569;border:1px solid #cbd5e0;}
    .nbadge-from{background:#f1f5f9;color:#475569;border:1px solid #e2e8f0;font-size:10px;}
    @media(max-width:600px){.notif-panel{right:8px;width:calc(100vw - 16px)}}
    .topbar-right { display: flex; align-items: center; gap: 16px; }
    .topbar-date { font-size: 13px; color: var(--text-secondary); }
    .user-chip { display: flex; align-items: center; gap: 10px; background: var(--surface-2); border: 1px solid var(--border); padding: 8px 14px 8px 10px; border-radius: 100px; }
    .user-avatar { width: 32px; height: 32px; background: linear-gradient(135deg, var(--accent), var(--accent-2)); border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 13px; font-weight: 700; color: white; }
    .user-chip-name { font-size: 13px; font-weight: 600; color: var(--text-primary); }
    .user-chip-role { font-size: 11px; color: var(--text-muted); }

    .content { padding: 32px; flex: 1; }

    .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; margin-bottom: 28px; }
    .stat-card { border-radius: 16px; padding: 22px; display: flex; align-items: flex-start; gap: 14px; transition: box-shadow 0.2s, transform 0.2s; position: relative; overflow: hidden; text-decoration: none; cursor: pointer; }
    .stat-card::after  { content:''; position:absolute; top:-20px; right:-20px; width:100px; height:100px; border-radius:50%; background:rgba(255,255,255,0.08); pointer-events:none; }
    .stat-card::before { content:''; position:absolute; bottom:-30px; right:30px; width:70px; height:70px; border-radius:50%; background:rgba(255,255,255,0.06); pointer-events:none; }
    .stat-card:nth-child(1) { background:linear-gradient(135deg,#1d4ed8,#3b82f6); border:1px solid rgba(59,130,246,0.3); }
    .stat-card:nth-child(2) { background:linear-gradient(135deg,#065f46,#10b981); border:1px solid rgba(16,185,129,0.3); }
    .stat-card:nth-child(3) { background:linear-gradient(135deg,#0e7490,#06b6d4); border:1px solid rgba(6,182,212,0.3); }
    .stat-card:nth-child(4) { background:linear-gradient(135deg,#92400e,#f59e0b); border:1px solid rgba(245,158,11,0.3); }
    .stat-card:hover { box-shadow:0 14px 40px rgba(0,0,0,0.25); transform:translateY(-4px); }
    .stat-card:hover .stat-arrow { opacity:1; transform:translateX(0); }
    .stat-icon { width:46px; height:46px; border-radius:12px; display:flex; align-items:center; justify-content:center; flex-shrink:0; background:rgba(255,255,255,0.2); z-index:1; }
    .stat-icon svg { width:20px; height:20px; color:white; }
    .stat-body { flex:1; z-index:1; }
    .stat-label { font-size:11px; font-weight:600; color:rgba(255,255,255,0.75); letter-spacing:0.04em; text-transform:uppercase; margin-bottom:5px; }
    .stat-value { font-size:30px; font-weight:700; color:#ffffff; line-height:1; }
    .stat-desc { font-size:12px; color:rgba(255,255,255,0.6); margin-top:5px; }
    .stat-arrow { font-size:18px; color:rgba(255,255,255,0.7); margin-left:auto; opacity:0; transform:translateX(-6px); transition:all 0.2s; z-index:1; align-self:center; flex-shrink:0; }

    .dash-grid { display: grid; grid-template-columns: 1fr 340px; gap: 20px; align-items: start; }

    .card { background:var(--surface); border:1px solid var(--border); border-radius:16px; overflow:hidden; }
    .card-header { display:flex; align-items:center; justify-content:space-between; padding:18px 24px; border-bottom:1.5px solid #93c5fd; background:#dbeafe; border-radius:16px 16px 0 0; flex-wrap:wrap; gap:12px; }
    .card-title { font-size:15px; font-weight:700; color:#1e3a6e; }
    .card-subtitle { font-size:12px; color:#5a6e99; margin-top:2px; }
    .card-actions { display:flex; align-items:center; gap:8px; flex-wrap:wrap; }

    .search-input { display:flex; align-items:center; gap:8px; background:var(--surface-2); border:1px solid var(--border); border-radius:8px; padding:8px 12px; }
    .search-input svg { width:14px; height:14px; color:var(--text-muted); flex-shrink:0; }
    .search-input input { border:none; background:transparent; font-size:13px; font-family:inherit; color:var(--text-primary); outline:none; width:150px; }
    .search-input input::placeholder { color:var(--text-muted); }

    .btn-export-pdf { display:inline-flex; align-items:center; gap:6px; background:#fff1f2; color:#be123c; border:1px solid #fecdd3; padding:8px 14px; border-radius:8px; font-size:12px; font-weight:700; cursor:pointer; font-family:inherit; transition:all 0.15s; white-space:nowrap; }
    .btn-export-pdf:hover { background:#ffe4e6; }
    .btn-export-pdf svg { width:14px; height:14px; }

    .btn-print-row { display:inline-flex; align-items:center; gap:4px; background:#f0fdf4; color:#15803d; border:1px solid #bbf7d0; padding:5px 10px; border-radius:7px; font-size:11px; font-weight:700; cursor:pointer; font-family:inherit; transition:all 0.15s; white-space:nowrap; }
    .btn-print-row:hover { background:#dcfce7; }
    .btn-print-row svg { width:12px; height:12px; }

    table { width:100%; border-collapse:collapse; border:1px solid #bfdbfe; }
    thead th { background:#eff6ff; padding:11px 16px; text-align:center; font-size:11px; font-weight:700; color:#1e40af; letter-spacing:0.06em; text-transform:uppercase; border-bottom:1.5px solid #93c5fd; border-right:1px solid #bfdbfe; white-space:nowrap; }
    thead th:last-child { border-right:none; }
    tbody tr { border-bottom:1px solid #bfdbfe; transition:background 0.15s; }
    tbody tr:last-child { border-bottom:none; }
    tbody tr:hover { background:#eff6ff !important; }
    tbody tr:hover td { color:#1e40af; }
    tbody td { padding:12px 16px; font-size:13px; color:var(--text-primary); vertical-align:middle; border-right:1px solid #bfdbfe; transition:color 0.15s; }
    tbody td:last-child { border-right:none; }
    .table-wrap { overflow-x:auto; }

    .no-cell { font-weight:600; color:var(--text-muted); font-size:12px; }
    .date-cell { color:var(--text-secondary); white-space:nowrap; font-size:12px; }
    .device-cell { display:flex; align-items:center; gap:8px; }
    .device-dot { width:7px; height:7px; border-radius:50%; background:var(--green); flex-shrink:0; }
    .lokasi-badge { display:inline-flex; align-items:center; gap:4px; font-size:11px; background:#f0f9ff; color:#0369a1; padding:2px 8px; border-radius:100px; border:1px solid #bae6fd; font-weight:500; }
    .lokasi-badge svg { width:10px; height:10px; }
    .no-foto { font-size:11px; color:var(--text-muted); }
    .thumb-foto { width:46px; height:46px; border-radius:8px; object-fit:cover; cursor:pointer; border:1px solid var(--border); transition:transform 0.15s; display:block; }
    .thumb-foto:hover { transform:scale(1.1); box-shadow:0 4px 12px rgba(0,0,0,0.15); }
    .ttd-mini { max-height:34px; max-width:76px; border:1px solid var(--border); border-radius:6px; background:#fff; cursor:pointer; transition:transform 0.15s; display:block; }
    .ttd-mini:hover { transform:scale(1.06); }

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

    .upcoming-list { padding:0; }
    .upcoming-item { padding:14px 20px; border-bottom:1px solid var(--border); display:flex; align-items:flex-start; gap:12px; transition:background 0.15s; }
    .upcoming-item:last-child { border-bottom:none; }
    .upcoming-item:hover { background:var(--surface-2); }
    .upcoming-dot { width:36px; height:36px; border-radius:10px; flex-shrink:0; display:flex; align-items:center; justify-content:center; font-size:16px; }
    .upcoming-dot.soon    { background:#fff7ed; }
    .upcoming-dot.later   { background:#eff6ff; }
    .upcoming-dot.overdue { background:#fff1f2; }
    .upcoming-info { flex:1; min-width:0; }
    .upcoming-name { font-size:13px; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .upcoming-sub  { font-size:11px; color:var(--text-muted); margin-top:2px; }
    .upcoming-date { font-size:11px; font-weight:600; white-space:nowrap; }
    .upcoming-date.overdue { color:var(--red); }
    .upcoming-date.soon    { color:#d97706; }
    .upcoming-date.later   { color:var(--text-muted); }

    .empty-state { text-align:center; padding:40px 20px; color:var(--text-muted); }
    .empty-state svg { width:40px; height:40px; margin-bottom:10px; opacity:0.35; }
    .empty-state p { font-size:13px; }

    .btn-link { display:inline-flex; align-items:center; gap:6px; font-size:13px; font-weight:600; color:var(--accent); text-decoration:none; padding:8px 14px; border-radius:8px; border:1px solid rgba(59,130,246,0.2); background:#eff6ff; transition:all 0.15s; }
    .btn-link:hover { background:#dbeafe; }
    .btn-link svg { width:13px; height:13px; }

    .lightbox { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.88); z-index:300; align-items:center; justify-content:center; }
    .lightbox.open { display:flex; }
    .lightbox img { max-width:90vw; max-height:90vh; border-radius:12px; box-shadow:0 20px 60px rgba(0,0,0,0.5); }
    .lightbox-close { position:absolute; top:20px; right:24px; color:white; font-size:36px; cursor:pointer; background:none; border:none; line-height:1; }

    .loading-overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,0.72); z-index:400; align-items:center; justify-content:center; flex-direction:column; gap:16px; }
    .loading-overlay.open { display:flex; }
    .loading-spinner { width:48px; height:48px; border:4px solid rgba(255,255,255,0.25); border-top-color:#fff; border-radius:50%; animation:spin 0.75s linear infinite; }
    .loading-text { color:white; font-size:14px; font-weight:600; }
    .loading-sub  { color:rgba(255,255,255,0.65); font-size:12px; }
    @keyframes spin { to { transform:rotate(360deg); } }

    .section-anchor { scroll-margin-top:calc(var(--header-h) + 16px); }

    .stat-card, .card { animation:fadeUp 0.4s ease both; }
    .stat-card:nth-child(1){animation-delay:0.05s}
    .stat-card:nth-child(2){animation-delay:0.10s}
    .stat-card:nth-child(3){animation-delay:0.15s}
    .stat-card:nth-child(4){animation-delay:0.20s}
    @keyframes fadeUp { from{opacity:0;transform:translateY(12px)} to{opacity:1;transform:translateY(0)} }

    /* ══ MODAL PENGATURAN PENANDATANGAN ══ */
    .modal-overlay { display:none; position:fixed; inset:0; background:rgba(15,23,42,0.65); z-index:500; align-items:center; justify-content:center; backdrop-filter:blur(4px); }
    .modal-overlay.open { display:flex; }
    .modal-box { background:white; border-radius:20px; padding:32px; width:500px; max-width:92vw; box-shadow:0 24px 60px rgba(0,0,0,0.3); animation:popIn 0.25s ease; }
    @keyframes popIn { from{opacity:0;transform:scale(0.94)} to{opacity:1;transform:scale(1)} }
    .modal-title { font-size:16px; font-weight:700; color:#0f172a; margin-bottom:4px; }
    .modal-sub   { font-size:12px; color:#64748b; margin-bottom:22px; }
    .modal-grid  { display:grid; grid-template-columns:1fr 1fr; gap:16px; }
    .form-group  { display:flex; flex-direction:column; gap:6px; }
    .form-group label { font-size:11px; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.05em; }
    .form-group input { border:1.5px solid #e2e8f0; border-radius:8px; padding:9px 12px; font-size:13px; font-family:inherit; color:#0f172a; outline:none; transition:border-color 0.15s; }
    .form-group input:focus { border-color:#3b82f6; box-shadow:0 0 0 3px rgba(59,130,246,0.1); }
    .modal-divider { grid-column:1/-1; border:none; border-top:1px dashed #e2e8f0; margin:4px 0; }
    .modal-actions { display:flex; gap:10px; margin-top:22px; justify-content:flex-end; }
    .btn-modal-cancel { padding:9px 18px; border:1.5px solid #e2e8f0; border-radius:8px; background:white; color:#64748b; font-size:13px; font-weight:600; cursor:pointer; font-family:inherit; }
    .btn-modal-cancel:hover { background:#f8fafc; }
    .btn-modal-print  { padding:9px 22px; border:none; border-radius:8px; background:linear-gradient(135deg,#1d4ed8,#3b82f6); color:white; font-size:13px; font-weight:700; cursor:pointer; font-family:inherit; display:flex; align-items:center; gap:7px; }
    .btn-modal-print:hover { filter:brightness(1.07); }

    /* ─── PDF PRINT AREA — hidden off-screen ─── */
    #pdf-print-area-d {
        position: fixed;
        top: 0;
        left: -99999px;
        width: 100%;
        visibility: hidden;
        pointer-events: none;
        z-index: -1;
    }

    /* ════════════════════════════════════════════════════
       PRINT STYLES
    ════════════════════════════════════════════════════ */
    @media print {
        * {
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            color-adjust: exact !important;
        }

        body > * { display: none !important; }
        #pdf-print-area-d { display: block !important; }

        #pdf-print-area-d {
            position: static !important;
            top: auto !important;
            left: auto !important;
            width: 100% !important;
            visibility: visible !important;
            pointer-events: auto !important;
            z-index: auto !important;
            background: white;
            font-family: Arial, sans-serif;
            padding: 0;
            margin: 0;
        }

        #section-all-d { display: none; }
        #section-ba-d   { display: none; }

        #pdf-print-area-d.mode-all  #section-all-d { display: block; }
        #pdf-print-area-d.mode-ba   #section-ba-d   { display: block; }

        /* ══ MODE ALL ══ */
        .pdf-kop-d {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 10px 18px 8px;
            border-bottom: 3px solid #0f2d6e;
            margin-bottom: 0;
        }
        .pdf-kop-left-d { display: flex; align-items: center; gap: 12px; }
        .pdf-kop-logo-d { height: 46px; width: auto; object-fit: contain; display: block; }
        .pdf-kop-divider-d { width: 2px; height: 40px; background: #0f2d6e !important; border-radius: 2px; flex-shrink: 0; }
        .pdf-kop-org-d { line-height: 1.35; }
        .pdf-kop-org-main-d { font-size: 12px; font-weight: 700; color: #0f2d6e !important; letter-spacing: 0.01em; }
        .pdf-kop-org-sub-d { font-size: 9px; color: #374151 !important; margin-top: 2px; }
        .pdf-kop-right-d { text-align: right; font-size: 8px; color: #6b7280 !important; line-height: 1.6; }
        .pdf-kop-right-d strong { color: #0f2d6e !important; font-size: 9px; }

        .pdf-title-bar-d {
            background: #0f2d6e !important;
            background: linear-gradient(135deg, #0f2d6e 0%, #1d4ed8 100%) !important;
            padding: 7px 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin: 6px 18px 0;
            border-radius: 4px 4px 0 0;
        }
        .pdf-title-bar-text-d { font-size: 11px; font-weight: 700; color: #ffffff !important; letter-spacing: 0.04em; text-transform: uppercase; }
        .pdf-title-bar-meta-d { font-size: 8px; color: rgba(255,255,255,0.85) !important; }

        .pdf-info-strip-d { display: flex; gap: 0; background: #f8faff !important; margin: 0 18px; border: 1px solid #dde5f4; border-top: none; border-radius: 0 0 4px 4px; }
        .pdf-info-item-d { flex: 1; padding: 5px 10px; border-right: 1px solid #dde5f4; font-size: 8px; }
        .pdf-info-item-d:last-child { border-right: none; }
        .pdf-info-label-d { color: #6b7280 !important; font-weight: 600; text-transform: uppercase; letter-spacing: 0.06em; margin-bottom: 1px; font-size: 7px; }
        .pdf-info-value-d { color: #0f172a !important; font-weight: 700; font-size: 8.5px; }

        .pdf-table-wrap-d { padding: 6px 14px 8px; }
        .pdf-table-d { width: 100%; border-collapse: collapse; font-size: 7px; table-layout: fixed; }
        .pdf-table-d thead tr { background: #0f2d6e !important; }
        .pdf-table-d thead th { padding: 5px 5px; text-align: left; font-weight: 700; color: #ffffff !important; font-size: 6.5px; letter-spacing: 0.04em; text-transform: uppercase; border: 1px solid #1d4ed8; background: #0f2d6e !important; word-wrap: break-word; white-space: normal; vertical-align: middle; }
        .pdf-table-d tbody tr:nth-child(even) td { background: #f0f5ff !important; }
        .pdf-table-d tbody tr:nth-child(odd)  td { background: #ffffff !important; }
        .pdf-table-d tbody tr:last-child td { border-bottom: 2px solid #0f2d6e; }
        .pdf-table-d td { padding: 4px 5px; border: 1px solid #dde5f4; color: #0f172a !important; vertical-align: middle; word-wrap: break-word; }
        .pdf-table-d td.center { text-align: center; }
        .pdf-table-d td.no-col { font-weight: 700; color: #6b7280 !important; text-align: center; font-size: 7px; }
        .pdf-img-d { width: 32px; height: 32px; object-fit: cover; border-radius: 3px; border: 1px solid #dde5f4; display: block; margin: 0 auto; }
        .pdf-ttd-d { max-width: 55px; max-height: 26px; object-fit: contain; display: block; margin: 0 auto; background: #fff !important; border: 1px solid #dde5f4; border-radius: 2px; }
        .pdf-device-name-d { font-weight: 700; font-size: 7px; color: #0f172a !important; }
        .pdf-lokasi-pill-d { display: inline-block; background: #eff6ff !important; color: #1d4ed8 !important; border: 1px solid #bfdbfe; border-radius: 100px; padding: 1px 4px; font-size: 6px; font-weight: 600; }

        .pdf-footer-d { margin: 0 18px; padding: 6px 0 8px; border-top: 1px solid #dde5f4; display: flex; justify-content: space-between; align-items: flex-end; }
        .pdf-footer-left-d { font-size: 7.5px; color: #6b7280 !important; line-height: 1.6; }

        @page {
            margin: 8mm 10mm;
            size: A4 portrait;
        }

        /* ══ MODE BA ══ */
        .ba-kop-d {
            display: table;
            width: 100%;
            border-collapse: collapse;
            border: 1.5px solid #000;
            margin-bottom: 10px;
        }
        .ba-kop-logo-cell-d {
            display: table-cell;
            width: 90px;
            vertical-align: middle;
            padding: 6px 10px;
            border-right: 1.5px solid #000;
        }
        .ba-kop-logo-cell-d img { height: 44px; width: auto; display: block; }
        .ba-kop-info-d { display: table-cell; vertical-align: top; padding: 0; }
        .ba-kop-row-d { display: table; width: 100%; border-collapse: collapse; border-bottom: 1px solid #000; }
        .ba-kop-row-d:last-child { border-bottom: none; }
        .ba-kop-col-left-d { display: table-cell; padding: 4px 8px; border-right: 1px solid #000; font-size: 9pt; vertical-align: middle; }
        .ba-kop-col-right-d { display: table-cell; width: 200px; padding: 4px 8px; font-size: 9pt; vertical-align: middle; }
        .ba-kop-col-left-d.center { text-align: center; }
        .ba-kop-col-left-d.bold { font-weight: bold; font-size: 10pt; }

        .ba-body-d { padding: 0 4px; }
        .ba-intro-d { font-size: 10pt; margin-bottom: 10px; line-height: 1.6; }

        .ba-table-d { width: 100%; border-collapse: collapse; margin-bottom: 14px; font-size: 9pt; table-layout: fixed; }
        .ba-table-d th {
            border: 1px solid #000;
            padding: 6px 6px;
            text-align: center;
            background: #f0f0f0 !important;
            font-weight: bold !important;
            color: #000000 !important;
            font-size: 8.5pt;
            word-wrap: break-word;
            white-space: normal;
            line-height: 1.4;
            vertical-align: middle;
        }
        .ba-table-d td { border: 1px solid #000; padding: 6px 6px; vertical-align: middle; word-wrap: break-word; }
        .ba-table-d td.center { text-align: center; }
        .ba-table-d .col-ttd-d { width: 22%; text-align: center; vertical-align: middle; padding: 8px 4px !important; }
        .ba-table-d .col-ttd-d img.ba-ttd-d { max-height: 55px; max-width: 130px; display: block; margin: 0 auto; }

        .ba-closing-d { font-size: 10pt; margin-bottom: 16px; line-height: 1.6; }

        .ba-ttd-section-d { display: flex; justify-content: space-around; margin-top: 10px; gap: 10px; }
        .ba-ttd-col-d { text-align: center; flex: 1; }
        .ba-ttd-col-d .ba-ttd-title-d { font-size: 9pt; font-weight: bold; margin-bottom: 4px; line-height: 1.4; }
        .ba-ttd-img-wrap-d { height: 80px; display: flex; align-items: flex-end; justify-content: center; padding-bottom: 4px; }
        .ba-ttd-img-wrap-d img { max-height: 75px; max-width: 160px; }
        .ba-ttd-line-d { border-top: 1px solid #000; width: 160px; margin: 0 auto 4px; }
        .ba-ttd-name-d { font-size: 9.5pt; font-weight: bold; }
        .ba-ttd-role-d { font-size: 8.5pt; }
    }
    /* Dalam @media print */
        .ba-table-d {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 14px;
            font-size: 9pt;
            table-layout: fixed;
            border: 1.5px solid #000; /* ← tambahkan ini */
        }

        .ba-table-d th:last-child,
        .ba-table-d td:last-child {
            border-right: 1.5px solid #000 !important; /* ← tambahkan ini */
        }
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
        <a href="dashboard_admin.php" class="nav-item active">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
            Dashboard
        </a>
        <a href="jadwal_service.php" class="nav-item">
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
            <img src="/pemeliharaan_monitoring/nexora.jpg" style="height:100px;width:auto;object-fit:contain;display:block;">
        </div>
        <div class="topbar-right">
            <div class="topbar-date" id="live-date"></div>

            <!-- Tombol Notifikasi -->
            <a class="notif-chip" id="notif-btn" href="#" onclick="toggleNotif(event)">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                <?php if($notif_unread > 0): ?><span class="notif-dot"></span><?php endif; ?>
            </a>

            <?php if (isset($_SESSION['sa_backup_username'])): ?>
            <a href="superadmin_dashboard.php?kembali_sa=1" 
            style="display:inline-flex;align-items:center;gap:7px;padding:8px 14px;border-radius:8px;background:#fff7ed;color:#92400e;border:1px solid #fcd34d;font-size:13px;font-weight:600;text-decoration:none;transition:background .15s;"
            onmouseover="this.style.background='#fef3c7'"
            onmouseout="this.style.background='#fff7ed'">
                ← Kembali ke Super Admin
            </a>
            <?php endif; ?>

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
        <div class="stats-grid">
            <a href="jadwal_service.php" class="stat-card">
                <div class="stat-icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></div>
                <div class="stat-body"><div class="stat-label">Total Jadwal</div><div class="stat-value"><?php echo $total_jadwal; ?></div><div class="stat-desc">Semua jadwal maintenance</div></div>
                <div class="stat-arrow">→</div>
            </a>
            <a href="data_barang.php" class="stat-card">
                <div class="stat-icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg></div>
                <div class="stat-body"><div class="stat-label">Total Barang</div><div class="stat-value"><?php echo $total_barang; ?></div><div class="stat-desc">Perangkat terdaftar</div></div>
                <div class="stat-arrow">→</div>
            </a>
            <a href="#riwayat" class="stat-card" onclick="smoothTo('riwayat')">
                <div class="stat-icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
                <div class="stat-body"><div class="stat-label">Total Riwayat</div><div class="stat-value"><?php echo $total_riwayat; ?></div><div class="stat-desc">Service selesai dikerjakan</div></div>
                <div class="stat-arrow">↓</div>
            </a>
            <a href="#jadwal-mendekat" class="stat-card" onclick="smoothTo('jadwal-mendekat')">
                <div class="stat-icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
                <div class="stat-body"><div class="stat-label">Jadwal Mendekat</div><div class="stat-value"><?php echo $total_mendekat; ?></div><div class="stat-desc">Dalam 7 hari ke depan</div></div>
                <div class="stat-arrow">↓</div>
            </a>
        </div>

        <div class="dash-grid">
    <!-- RIWAYAT SERVICE -->
    <div class="card section-anchor" id="riwayat">
        <div class="card-header">
            <div>
                <div class="card-title">Riwayat Service</div>
                <div class="card-subtitle">Jadwal yang sudah selesai dikerjakan</div>
            </div>
            <div class="card-actions">
                <form method="GET" action="#riwayat" style="display:flex;align-items:center;">
                    <div class="search-input">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                        <input type="text" name="search_riwayat" placeholder="Cari riwayat..."
                               value="<?php echo htmlspecialchars($search_riwayat); ?>"
                               onchange="this.form.submit()">
                    </div>
                </form>
                <span class="scroll-hint" id="scroll-hint-riwayat">
                    <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    Geser tabel
                </span>
                <button class="btn-export-pdf" onclick="exportPDF_d()">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    Export PDF
                </button>
                <a href="jadwal_service.php?status=selesai" class="btn-link">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    Lihat Semua
                </a>
            </div>
        </div>
        <div class="scroll-fade-wrap">
            <div class="table-wrap" id="riwayat-table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>No</th><th>Perangkat</th><th>Lokasi</th><th>Tanggal</th>
                            <th>Jenis</th><th>Foto Bukti</th><th>TTD Pelaksana</th><th>TTD PJ</th><th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (mysqli_num_rows($riwayat) == 0): ?>
                        <tr><td colspan="9"><div class="empty-state">
                            <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                            <p>Belum ada service yang selesai.</p>
                        </div></td></tr>
                    <?php else: $no=1; while ($r = mysqli_fetch_assoc($riwayat)):
                        $foto_src = !empty($r['foto_bukti']) ? $foto_base_url.htmlspecialchars($r['foto_bukti']) : '';
                    ?>
                        <tr>
                            <td class="no-cell"><?php echo str_pad($no++,2,'0',STR_PAD_LEFT); ?></td>
                            <td><div class="device-cell"><span class="device-dot"></span><span style="font-size:13px;font-weight:500;"><?php echo htmlspecialchars($r['nama_perangkat']); ?></span></div></td>
                            <td><?php if (!empty($r['lokasi'])): ?><span class="lokasi-badge"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg><?php echo htmlspecialchars($r['lokasi']); ?></span><?php else: ?><span class="no-foto">—</span><?php endif; ?></td>
                            <td class="date-cell"><?php echo date('d M Y', strtotime($r['tanggal_maintenance'])); ?></td>
                            <td style="font-size:12px;"><?php echo htmlspecialchars($r['jenis']); ?></td>
                            <td><?php if ($foto_src): ?><img src="<?php echo $foto_src; ?>" class="thumb-foto" onclick="openLightbox(this.src)" title="Klik untuk perbesar"><?php else: ?><span class="no-foto">—</span><?php endif; ?></td>
                            <td><?php if (!empty($r['tanda_tangan_pelaksana'])): ?><img src="<?php echo htmlspecialchars($r['tanda_tangan_pelaksana']); ?>" class="ttd-mini" onclick="openLightbox(this.src)"><?php else: ?><span class="no-foto">—</span><?php endif; ?></td>
                            <td><?php if (!empty($r['tanda_tangan_pj'])): ?><img src="<?php echo htmlspecialchars($r['tanda_tangan_pj']); ?>" class="ttd-mini" onclick="openLightbox(this.src)"><?php else: ?><span class="no-foto">—</span><?php endif; ?></td>
                            <td>
                                <button class="btn-print-row" onclick="bukaPengaturanBA_d(<?php echo (int)$r['id_jadwal']; ?>)">
                                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                    Print BA
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- JADWAL MENDATANG -->
    <div class="card section-anchor" id="jadwal-mendekat" style="animation-delay:0.2s;">
        <div class="card-header">
            <div><div class="card-title">Jadwal Mendatang</div><div class="card-subtitle">5 jadwal terdekat yang belum selesai</div></div>
        </div>
        <div class="upcoming-list">
        <?php if (mysqli_num_rows($upcoming) == 0): ?>
            <div class="empty-state"><svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg><p>Tidak ada jadwal mendatang.</p></div>
        <?php else: while ($u = mysqli_fetch_assoc($upcoming)):
            $tgl=$u['tanggal_maintenance']; $hari_ini=strtotime('today');
            $selisih=(int)((strtotime($tgl)-$hari_ini)/86400);
            $dot_class=$selisih<0?'overdue':($selisih<=3?'soon':'later');
            $date_class=$selisih<0?'overdue':($selisih<=3?'soon':'later');
            $emoji=$selisih<0?'🔴':($selisih<=3?'🟡':'🔵');
            $date_label=$selisih<0?'Terlambat '.abs($selisih).' hari':($selisih==0?'Hari ini!':($selisih==1?'Besok':$selisih.' hari lagi')); ?>
            <div class="upcoming-item">
                <div class="upcoming-dot <?php echo $dot_class; ?>"><?php echo $emoji; ?></div>
                <div class="upcoming-info">
                    <div class="upcoming-name"><?php echo htmlspecialchars($u['nama_perangkat']); ?></div>
                    <div class="upcoming-sub"><?php echo htmlspecialchars($u['jenis']); ?><?php if (!empty($u['lokasi'])): ?> · <?php echo htmlspecialchars($u['lokasi']); ?><?php endif; ?></div>
                </div>
                <div class="upcoming-date <?php echo $date_class; ?>"><?php echo $date_label; ?></div>
            </div>
        <?php endwhile; endif; ?>
        </div>
        <div style="padding:14px 20px;border-top:1px solid var(--border);">
            <a href="jadwal_service.php" class="btn-link" style="width:100%;justify-content:center;">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                Kelola Semua Jadwal
            </a>
        </div>
    </div>
</div>
    </main>
</div>

<!-- LIGHTBOX -->
<div class="lightbox" id="lightbox" onclick="closeLightbox()">
    <button class="lightbox-close" onclick="closeLightbox()">×</button>
    <img id="lightbox-img" src="" alt="Preview">
</div>

<!-- LOADING OVERLAY -->
<div class="loading-overlay" id="loading-overlay">
    <div class="loading-spinner"></div>
    <div class="loading-text" id="loading-text">Memproses...</div>
    <div class="loading-sub"  id="loading-sub"></div>
</div>

<!-- ══════════════════════════════════════════════════
     MODAL PENGATURAN PENANDATANGAN BERITA ACARA
══════════════════════════════════════════════════ -->
<div class="modal-overlay" id="modal-ba">
    <div class="modal-box">
        <div class="modal-title">⚙️ Pengaturan Berita Acara</div>
        <div class="modal-sub" id="modal-ba-subtitle">Periksa / ubah nama dan jabatan penandatangan sebelum mencetak</div>
        <div class="modal-grid">
            <div style="grid-column:1/-1;font-size:12px;font-weight:700;color:#0f2d6e;padding-bottom:4px;border-bottom:1px solid #e2e8f0;">
                👤 Penandatangan Kiri (Asman / System Owner)
            </div>
            <div class="form-group">
                <label>Nama Lengkap</label>
                <input type="text" id="ttd1-nama" placeholder="Contoh: Tafafil Azhfar">
            </div>
            <div class="form-group">
                <label>Jabatan / Bagian</label>
                <input type="text" id="ttd1-jabatan" placeholder="Contoh: Asman Senior System Owner">
            </div>
            <hr class="modal-divider">
            <div style="grid-column:1/-1;font-size:12px;font-weight:700;color:#0f2d6e;padding-bottom:4px;border-bottom:1px solid #e2e8f0;">
                👤 Penandatangan Kanan (Technician TI)
            </div>
            <div class="form-group">
                <label>Nama Lengkap</label>
                <input type="text" id="ttd2-nama" placeholder="Contoh: Linda Aqnes">
            </div>
            <div class="form-group">
                <label>Jabatan / Bagian</label>
                <input type="text" id="ttd2-jabatan" placeholder="Contoh: Technician Teknologi &amp; Informasi">
            </div>
            <hr class="modal-divider">
            <div class="form-group">
                <label>Kota Penerbitan</label>
                <input type="text" id="ba-kota" placeholder="Contoh: Gresik">
            </div>
            <div class="form-group">
                <label>Tahun Pelaksanaan</label>
                <input type="text" id="ba-tahun" placeholder="Contoh: 2026" value="<?php echo date('Y'); ?>">
            </div>
        </div>
        <div class="modal-actions">
            <button class="btn-modal-cancel" onclick="tutupModal_d()">Batal</button>
            <button class="btn-modal-print" onclick="cetakBA_d()">
                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" style="width:14px;height:14px;"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                Cetak Berita Acara
            </button>
        </div>
    </div>
</div>

<!-- PDF PRINT AREA (prefix -d, sama pola dgn superadmin_jadwal.php yg pakai prefix -r) -->
<div id="pdf-print-area-d">

    <!-- SECTION 1: EXPORT SEMUA -->
    <div id="section-all-d">
        <div class="pdf-kop-d">
            <div class="pdf-kop-left-d">
                <img id="pdf-logo-img-d" src="" alt="Logo" class="pdf-kop-logo-d">
                <div class="pdf-kop-divider-d"></div>
                <div class="pdf-kop-org-d">
                    <div class="pdf-kop-org-main-d">PT Nexora Teknologi Nusantara</div>
                    <div class="pdf-kop-org-sub-d">Divisi IT — Sistem Pemeliharaan &amp; Monitoring</div>
                    <div class="pdf-kop-org-sub-d">Laporan Riwayat Service Perangkat</div>
                </div>
            </div>
            <div class="pdf-kop-right-d" id="pdf-kop-right-d"></div>
        </div>
        <div class="pdf-title-bar-d">
            <div class="pdf-title-bar-text-d">Laporan Riwayat Service Perangkat IT</div>
            <div class="pdf-title-bar-meta-d" id="pdf-title-meta-d"></div>
        </div>
        <div class="pdf-info-strip-d">
            <div class="pdf-info-item-d"><div class="pdf-info-label-d">Dicetak oleh</div><div class="pdf-info-value-d" id="pdf-info-admin-d"></div></div>
            <div class="pdf-info-item-d"><div class="pdf-info-label-d">Tanggal Cetak</div><div class="pdf-info-value-d" id="pdf-info-date-d"></div></div>
            <div class="pdf-info-item-d"><div class="pdf-info-label-d">Waktu Cetak</div><div class="pdf-info-value-d" id="pdf-info-time-d"></div></div>
            <div class="pdf-info-item-d"><div class="pdf-info-label-d">Total Record</div><div class="pdf-info-value-d" id="pdf-info-total-d"></div></div>
            <div class="pdf-info-item-d"><div class="pdf-info-label-d">Status</div><div class="pdf-info-value-d" style="color:#10b981;">✔ Selesai Dikerjakan</div></div>
        </div>
        <div class="pdf-table-wrap-d">
            <table class="pdf-table-d">
                <thead>
                    <tr>
                        <th style="width:5%;text-align:center;">No</th>
                        <th style="width:20%;">Nama Perangkat</th>
                        <th style="width:13%;">Lokasi</th>
                        <th style="width:10%;">Tanggal</th>
                        <th style="width:20%;">Jenis Service</th>
                        <th style="width:10%;text-align:center;">Foto Bukti</th>
                        <th style="width:11%;text-align:center;">TTD Pelaksana PM</th>
                        <th style="width:11%;text-align:center;">TTD PJ Data Center</th>
                    </tr>
                </thead>
                <tbody id="pdf-tbody-d"></tbody>
            </table>
        </div>
        <div class="pdf-footer-d">
            <div class="pdf-footer-left-d">
                <div>Dokumen ini dicetak secara otomatis oleh Sistem Pemeliharaan &amp; Monitoring.</div>
                <div style="margin-top:3px;color:#9ca3af;font-size:7.5px;">© <?php echo date('Y'); ?> PT Nexora Teknologi Nusantara. Seluruh data bersifat rahasia dan hanya untuk keperluan internal.</div>
            </div>
        </div>
    </div><!-- /#section-all-d -->


    <!-- SECTION 2: BERITA ACARA SINGLE -->
    <div id="section-ba-d">
        <div class="ba-kop-d">
            <div class="ba-kop-logo-cell-d">
                <img id="ba-logo-img-d" src="" alt="Logo Nexora TN">
            </div>
            <div class="ba-kop-info-d">
                <div class="ba-kop-row-d">
                    <div class="ba-kop-col-left-d center" style="font-weight:bold;">PT Nexora Teknologi Nusantara</div>
                    <div class="ba-kop-col-right-d">No.Dokumen &nbsp;: <span id="ba-no-dokumen-d">FMG-07.1.4.2</span></div>
                </div>
                <div class="ba-kop-row-d">
                    <div class="ba-kop-col-left-d center" style="font-weight:bold;">Nexora TN INTEGRATED MANAGEMENT SYSTEM</div>
                    <div class="ba-kop-col-right-d">Tanggal Terbit : 01 Oktober 2024</div>
                </div>
                <div class="ba-kop-row-d">
                    <div class="ba-kop-col-left-d center bold">FORMULIR</div>
                    <div class="ba-kop-col-right-d">Revisi &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: 00</div>
                </div>
                <div class="ba-kop-row-d">
                    <div class="ba-kop-col-left-d center bold" id="ba-kop-judul-d">BERITA ACARA PM PEMERIKSAAN</div>
                    <div class="ba-kop-col-right-d">Halaman &nbsp;&nbsp;&nbsp;: 1 dari 1</div>
                </div>
            </div>
        </div>

        <div class="ba-body-d">
            <p class="ba-intro-d" id="ba-intro-text-d"></p>
            <p class="ba-intro-d" style="margin-bottom:6px;">Perincian kegiatan PM sebagai berikut:</p>

            <table class="ba-table-d">
                <colgroup>
                    <col style="width:5%">
                    <col style="width:19%">
                    <col style="width:15%">
                    <col style="width:17%">
                    <col style="width:22%">
                    <col style="width:22%">
                </colgroup>
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Perangkat</th>
                        <th>Tanggal PM</th>
                        <th>Jenis PM</th>
                        <th>TTD<br>Pelaksana PM</th>
                        <th>TTD Penanggung<br>Jawab Area<br>Data Center</th>
                    </tr>
                </thead>
                <tbody id="ba-single-tbody-d"></tbody>
            </table>

            <p class="ba-closing-d">Demikian Berita Acara ini dibuat agar digunakan sebagaimana mestinya.</p>

            <p style="text-align:center;font-size:10pt;margin-bottom:4px;" id="ba-kota-tgl-d">Gresik, ...</p>
            <p style="text-align:center;font-size:10pt;margin-bottom:20px;">Mengetahui,</p>

            <div class="ba-ttd-section-d">
                <div class="ba-ttd-col-d">
                    <div class="ba-ttd-title-d" id="ba-ttd-title-kiri-d">Asman Senior System Owner</div>
                    <div class="ba-ttd-img-wrap-d">
                        <img id="ba-ttd-kiri-d" src="" alt="TTD Kiri" style="display:none;">
                    </div>
                    <div class="ba-ttd-line-d"></div>
                    <div class="ba-ttd-name-d" id="ba-ttd-nama-kiri-d">( ________________ )</div>
                </div>
                <div class="ba-ttd-col-d">
                    <div class="ba-ttd-title-d" id="ba-ttd-title-kanan-d">Technician Teknologi &amp; Informasi</div>
                    <div class="ba-ttd-img-wrap-d">
                        <img id="ba-ttd-kanan-d" src="" alt="TTD Kanan" style="display:none;">
                    </div>
                    <div class="ba-ttd-line-d"></div>
                    <div class="ba-ttd-name-d" id="ba-ttd-nama-kanan-d">( ________________ )</div>
                </div>
            </div>
        </div>

    </div><!-- /#section-ba-d -->

</div><!-- /#pdf-print-area-d -->

<!-- ============================================================
     DATA PHP → JS
     Semua nilai default diambil dari database via PHP
     ============================================================ -->
<script>
const FOTO_BASE_URL  = '<?php echo addslashes($foto_base_url); ?>';
const LOGO_URL       = '<?php echo addslashes($logo_url); ?>';
const ADMIN_NAME     = '<?php echo htmlspecialchars(addslashes($_SESSION['username'])); ?>';

// ── Nilai default dari database (bisa diubah admin di modal sebelum cetak) ──
const DEFAULT_NAMA_MENTOR    = '<?php echo htmlspecialchars(addslashes($nama_mentor)); ?>';
const DEFAULT_JABATAN_MENTOR = <?php echo json_encode(html_entity_decode($jabatan_mentor, ENT_QUOTES, 'UTF-8'), JSON_HEX_TAG); ?>;
const DEFAULT_NAMA_TI        = '<?php echo htmlspecialchars(addslashes($nama_teknisi)); ?>';
const DEFAULT_JABATAN_TI     = <?php echo json_encode(html_entity_decode($jabatan_teknisi, ENT_QUOTES, 'UTF-8'), JSON_HEX_TAG); ?>;
const DEFAULT_KOTA_BA        = '<?php echo htmlspecialchars(addslashes($kota_ba)); ?>';

const riwayatMap = {};
<?php
    $bulan_id = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    mysqli_data_seek($riwayat_export, 0);
    $no_js = 1;
    while ($r = mysqli_fetch_assoc($riwayat_export)) {
        $ts  = strtotime($r['tanggal_maintenance']);
        $tgl_panjang = date('d', $ts) . ' ' . $bulan_id[(int)date('n', $ts)] . ' ' . date('Y', $ts);
        echo "riwayatMap[" . (int)$r['id_jadwal'] . "] = " . json_encode([
            'id'            => $r['id_jadwal'],
            'no'            => $no_js++,
            'nama_perangkat'=> $r['nama_perangkat'],
            'lokasi'        => $r['lokasi'] ?? '',
            'tanggal'       => $tgl_panjang,
            'jenis'         => $r['jenis'],
            'foto_bukti'    => $r['foto_bukti'] ?? '',
            'ttd_pelaksana' => $r['tanda_tangan_pelaksana'] ?? '',
            'ttd_pj'        => $r['tanda_tangan_pj'] ?? '',
        ], JSON_UNESCAPED_UNICODE) . ";\n";
    }
?>

const riwayatData = <?php
    $rows = []; mysqli_data_seek($riwayat_export, 0); $no2 = 1;
    while ($r = mysqli_fetch_assoc($riwayat_export)) {
        $rows[] = [
            'no'            => $no2++,
            'nama_perangkat'=> $r['nama_perangkat'],
            'lokasi'        => $r['lokasi'] ?? '',
            'tanggal'       => date('d/m/Y', strtotime($r['tanggal_maintenance'])),
            'tanggal_full'  => date('d M Y', strtotime($r['tanggal_maintenance'])),
            'jenis'         => $r['jenis'],
            'foto_bukti'    => $r['foto_bukti'] ?? '',
            'ttd_pelaksana' => $r['tanda_tangan_pelaksana'] ?? '',
            'ttd_pj'        => $r['tanda_tangan_pj'] ?? '',
        ];
    }
    echo json_encode($rows, JSON_UNESCAPED_UNICODE);
?>;
</script>

<script>
/* ─── LIVE DATE ─── */
function updateDate(){
    const now=new Date();
    document.getElementById('live-date').textContent=
        now.toLocaleDateString('id-ID',{weekday:'long',year:'numeric',month:'long',day:'numeric'});
}
updateDate(); setInterval(updateDate,60000);

// ── Notif Toggle ──────────────────────────────────────────────
function toggleNotif(e) {
    e.preventDefault();
    e.stopPropagation();
    document.getElementById('notif-panel').classList.toggle('open');
}
document.addEventListener('click', function(e) {
    var panel = document.getElementById('notif-panel');
    var btn   = document.getElementById('notif-btn');
    if (panel && btn && !btn.contains(e.target) && !panel.contains(e.target)) {
        panel.classList.remove('open');
    }
});
function tandaiDibacaAdmin() {
    fetch('dashboard_admin.php?mark_read=1')
        .then(function(r){ return r.json(); })
        .then(function(d){
            if (d.ok) {
                document.querySelectorAll('.notif-item.unread').forEach(function(el){
                    el.classList.remove('unread');
                    el.style.borderLeft = '';
                    el.style.background = '';
                });
                var dot = document.querySelector('.notif-dot');
                if (dot) dot.style.display = 'none';
                var badge = document.getElementById('notif-badge-count');
                if (badge) { badge.textContent = '0 belum dibaca'; badge.className = 'nbadge nbadge-gray'; }
                setTimeout(function(){ document.getElementById('notif-panel').classList.remove('open'); }, 500);
            }
        })
        .catch(function(){
            document.getElementById('notif-panel').classList.remove('open');
        });
}

function smoothTo(id){ setTimeout(()=>{ const e=document.getElementById(id); if(e)e.scrollIntoView({behavior:'smooth',block:'start'}); },10); }
/* ── SCROLL FADE & HINT (Tabel Riwayat) ── */
(function() {
    const wrap     = document.getElementById('riwayat-table-wrap');
    const fadeWrap = wrap ? wrap.closest('.scroll-fade-wrap') : null;
    const hint     = document.getElementById('scroll-hint-riwayat');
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

function openLightbox(src){ document.getElementById('lightbox-img').src=src; document.getElementById('lightbox').classList.add('open'); }
function closeLightbox(){ document.getElementById('lightbox').classList.remove('open'); }
function showLoading(msg,sub){ document.getElementById('loading-text').textContent=msg||'Memproses...'; document.getElementById('loading-sub').textContent=sub||''; document.getElementById('loading-overlay').classList.add('open'); }
function hideLoading(){ document.getElementById('loading-overlay').classList.remove('open'); }

function imgUrlToBase64(url){
    return new Promise(resolve=>{
        if(!url) return resolve(null);
        const img=new Image(); img.crossOrigin='anonymous';
        img.onload=()=>{ try{ const c=document.createElement('canvas'); c.width=img.naturalWidth||img.width; c.height=img.naturalHeight||img.height; c.getContext('2d').drawImage(img,0,0); resolve(c.toDataURL('image/png')); }catch(e){ resolve(url); } };
        img.onerror=()=>resolve(null);
        img.src=url+(url.includes('?')?'&':'?')+'_cb='+Date.now();
    });
}

/* ════════════════════════════════════════════
   STATE GLOBAL
════════════════════════════════════════════ */
let _baId = null;

/* ════════════════════════════════════════════
   BUKA MODAL — isi default dari DB
════════════════════════════════════════════ */
function bukaPengaturanBA_d(id){
    _baId = id;
    const d = riwayatMap[id];
    if(!d){ alert('Data tidak ditemukan.'); return; }

    document.getElementById('modal-ba-subtitle').textContent =
        'Berita Acara untuk: ' + d.nama_perangkat + ' — ' + d.jenis;

    // Semua nilai default berasal dari konstanta PHP (database)
    document.getElementById('ttd1-nama').value    = DEFAULT_NAMA_MENTOR;
    document.getElementById('ttd1-jabatan').value = DEFAULT_JABATAN_MENTOR;
    document.getElementById('ttd2-nama').value    = DEFAULT_NAMA_TI;
    document.getElementById('ttd2-jabatan').value = DEFAULT_JABATAN_TI;
    document.getElementById('ba-kota').value      = DEFAULT_KOTA_BA || d.lokasi || 'Gresik';
    document.getElementById('ba-tahun').value     = new Date().getFullYear();

    document.getElementById('modal-ba').classList.add('open');
}

function tutupModal_d(){
    document.getElementById('modal-ba').classList.remove('open');
    _baId = null;
}

document.getElementById('modal-ba').addEventListener('click', function(e){
    if(e.target === this) tutupModal_d();
});

/* ════════════════════════════════════════════
   CETAK BERITA ACARA (single)
════════════════════════════════════════════ */
async function cetakBA_d(){
    if(!_baId){ alert('Data tidak ditemukan.'); return; }
    const d = riwayatMap[_baId];
    if(!d){ alert('Data tidak ditemukan.'); return; }

    const ttd1nama  = document.getElementById('ttd1-nama').value.trim()    || '_______________';
    const ttd1jab   = document.getElementById('ttd1-jabatan').value.trim() || DEFAULT_JABATAN_MENTOR;
    const ttd2nama  = document.getElementById('ttd2-nama').value.trim()    || '_______________';
    const ttd2jab   = document.getElementById('ttd2-jabatan').value.trim() || DEFAULT_JABATAN_TI;
    const kota      = document.getElementById('ba-kota').value.trim()      || DEFAULT_KOTA_BA || 'Gresik';
    const tahun     = document.getElementById('ba-tahun').value.trim()     || new Date().getFullYear();

    tutupModal_d();
    showLoading('Menyiapkan Berita Acara...', 'Memuat gambar & tanda tangan...');

    const printArea = document.getElementById('pdf-print-area-d');
    printArea.classList.remove('mode-all');
    printArea.classList.add('mode-ba');

    try {
        if (LOGO_URL) {
            document.getElementById('ba-logo-img-d').src = LOGO_URL + (LOGO_URL.includes('?') ? '&' : '?') + '_cb=' + Date.now();
        }

        document.getElementById('ba-kop-judul-d').textContent =
            'BERITA ACARA PM ' + d.nama_perangkat.toUpperCase();

        document.getElementById('ba-intro-text-d').textContent =
            'Pada Tahun ' + tahun + ' telah dilaksanakan PM ' + d.jenis +
            ' ' + d.nama_perangkat + '.';

        document.getElementById('ba-kota-tgl-d').textContent = kota + ', ' + d.tanggal;

        document.getElementById('ba-ttd-title-kiri-d').textContent  = ttd1jab;
        document.getElementById('ba-ttd-nama-kiri-d').textContent   = '( ' + ttd1nama + ' )';
        document.getElementById('ba-ttd-title-kanan-d').textContent = ttd2jab;
        document.getElementById('ba-ttd-nama-kanan-d').textContent  = '( ' + ttd2nama + ' )';

        const ttdKiriEl  = document.getElementById('ba-ttd-kiri-d');
        const ttdKananEl = document.getElementById('ba-ttd-kanan-d');

        ttdKiriEl.style.display  = 'none';
        ttdKananEl.style.display = 'none';

        const tbody = document.getElementById('ba-single-tbody-d');
        tbody.innerHTML = '';

        const ttdPelB64 = d.ttd_pelaksana || null;
        const ttdPJb64  = d.ttd_pj        || null;

        const tr = document.createElement('tr');
        tr.innerHTML =
            `<td class="center" style="font-weight:700;">1.</td>` +
            `<td style="font-size:9.5pt;">${d.nama_perangkat}</td>` +
            `<td class="center" style="font-size:9pt;">${d.tanggal}</td>` +
            `<td style="font-size:9pt;">${d.jenis}</td>` +
            `<td class="col-ttd-d">${ttdPelB64 ? `<img class="ba-ttd-d" src="${ttdPelB64}">` : ''}</td>` +
            `<td class="col-ttd-d">${ttdPJb64  ? `<img class="ba-ttd-d" src="${ttdPJb64}">` : ''}</td>`;
        tbody.appendChild(tr);

        for(let i=0; i<4; i++){
            const emptyRow = document.createElement('tr');
            emptyRow.innerHTML = `<td style="height:30px;">&nbsp;</td><td></td><td></td><td></td><td></td><td></td>`;
            tbody.appendChild(emptyRow);
        }

        hideLoading();

        let baPageStyle = document.getElementById('ba-page-style-d');
        if(!baPageStyle){
            baPageStyle = document.createElement('style');
            baPageStyle.id = 'ba-page-style-d';
            document.head.appendChild(baPageStyle);
        }
        baPageStyle.textContent = '@page { size: A4 portrait; margin: 10mm 18mm; }';

        setTimeout(()=>{
            window.print();
            setTimeout(()=>{
                if(baPageStyle) baPageStyle.textContent = '@page { size: A4 portrait; margin: 8mm 10mm; }';
            }, 1000);
        }, 350);

    } catch(err){
        hideLoading();
        alert('Gagal mencetak Berita Acara: ' + err.message);
    }
}

/* ════════════════════════════════════════════
   EXPORT PDF MASSAL
════════════════════════════════════════════ */
async function exportPDF_d(){
    if(!riwayatData||riwayatData.length===0){ alert('Tidak ada data riwayat untuk diekspor.'); return; }
    const total=riwayatData.length;
    showLoading('Menyiapkan laporan PDF...','Memuat logo & gambar...');

    const printArea=document.getElementById('pdf-print-area-d');
    printArea.classList.remove('mode-ba');
    printArea.classList.add('mode-all');

    try{
        const now=new Date();
        const tglShort=now.toLocaleDateString('id-ID',{day:'2-digit',month:'long',year:'numeric'});
        const jamCetak=now.toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'});

        const logoB64=await imgUrlToBase64(LOGO_URL);
        if(logoB64) document.getElementById('pdf-logo-img-d').src=logoB64;

        document.getElementById('pdf-kop-right-d').innerHTML=`Tgl Terbit: ${tglShort}<br>Hal: 1 dari 1`;
        document.getElementById('pdf-title-meta-d').textContent=`Periode s.d. ${tglShort} | Total ${total} Record`;
        document.getElementById('pdf-info-admin-d').textContent=ADMIN_NAME;
        document.getElementById('pdf-info-date-d').textContent=tglShort;
        document.getElementById('pdf-info-time-d').textContent=jamCetak+' WIB';
        document.getElementById('pdf-info-total-d').textContent=total+' data';

        const tbody=document.getElementById('pdf-tbody-d');
        tbody.innerHTML='';
        for(let i=0;i<riwayatData.length;i++){
            const d=riwayatData[i];
            document.getElementById('loading-sub').textContent=(i+1)+' / '+total+' baris diproses';

            const fotoUrl=d.foto_bukti?FOTO_BASE_URL+d.foto_bukti:'';
            const fotoB64=fotoUrl?await imgUrlToBase64(fotoUrl):null;

            const fotoHtml=fotoB64?`<img src="${fotoB64}" class="pdf-img-d">`:`<span></span>`;
            const ttdPHtml=d.ttd_pelaksana?`<img src="${d.ttd_pelaksana}" class="pdf-ttd-d">`:`<span></span>`;
            const ttdJHtml=d.ttd_pj?`<img src="${d.ttd_pj}" class="pdf-ttd-d">`:`<span></span>`;
            const lokasiHtml=d.lokasi?`<span style="font-size:8px;">${d.lokasi}</span>`:`<span></span>`;

            const tr=document.createElement('tr');
            tr.innerHTML=
                `<td class="no-col">${String(d.no).padStart(2,'0')}</td>`+
                `<td><div class="pdf-device-name-d">${d.nama_perangkat}</div></td>`+
                `<td>${lokasiHtml}</td>`+
                `<td style="font-size:8px;">${d.tanggal}</td>`+
                `<td style="font-size:8px;">${d.jenis}</td>`+
                `<td class="center">${fotoHtml}</td>`+
                `<td class="center">${ttdPHtml}</td>`+
                `<td class="center">${ttdJHtml}</td>`;
            tbody.appendChild(tr);
        }

        hideLoading();

        let baPageStyle2 = document.getElementById('ba-page-style-d');
        if(!baPageStyle2){
            baPageStyle2 = document.createElement('style');
            baPageStyle2.id = 'ba-page-style-d';
            document.head.appendChild(baPageStyle2);
        }
        baPageStyle2.textContent = '@page { size: A4 portrait; margin: 8mm 10mm; }';

        setTimeout(()=>{ window.print(); },400);

    }catch(err){
        hideLoading();
        alert('Gagal export PDF: '+err.message);
    }
}
</script>
<!-- ── PANEL NOTIFIKASI ────────────────────────────────────── -->
<div class="notif-panel" id="notif-panel">
    <div class="notif-panel-head">
        🔔 Notifikasi
        <span class="nbadge <?= $notif_unread > 0 ? 'nbadge-rose' : 'nbadge-gray' ?>" id="notif-badge-count">
            <?= $notif_unread ?> belum dibaca
        </span>
    </div>
    <div class="notif-scroll-area">
        <?php
        $notif_rows = 0;
        while ($nr = mysqli_fetch_assoc($notif_list)):
            $notif_rows++;
            $unread_cls  = !$nr['is_read'] ? 'unread' : '';
            $jl = strtolower($nr['judul']);
            if (strpos($jl, 'habis') !== false)                                           { $nc = '#f43f5e'; $nb = !$nr['is_read'] ? '#fff5f5' : ''; }
            elseif (strpos($jl, 'kritis') !== false || strpos($jl, 'terlewat') !== false) { $nc = '#f59e0b'; $nb = !$nr['is_read'] ? '#fffbeb' : ''; }
            elseif (strpos($jl, 'segera') !== false)                                      { $nc = '#3b82f6'; $nb = !$nr['is_read'] ? '#f0f7ff' : ''; }
            else                                                                           { $nc = '#3b82f6'; $nb = !$nr['is_read'] ? '#f8fbff' : ''; }
            $istyle = $unread_cls ? "border-left:3px solid $nc;" . ($nb ? "background:$nb;" : "") : '';
        ?>
        <div class="notif-item <?= $unread_cls ?>" style="<?= $istyle ?>">
            <div class="notif-title"><?= htmlspecialchars($nr['judul'] ?? '', ENT_QUOTES) ?></div>
            <div class="notif-body"><?= htmlspecialchars($nr['pesan'] ?? '', ENT_QUOTES) ?></div>
            <div class="notif-time">
                <span class="nbadge nbadge-from"><?= htmlspecialchars($nr['from_role'] ?? '', ENT_QUOTES) ?></span>
                · <?= time_ago_admin($nr['created_at']) ?>
            </div>
        </div>
        <?php endwhile; ?>
        <?php if ($notif_rows === 0): ?>
        <div style="text-align:center;padding:28px 16px;color:#94a3b8;font-size:13px;">Tidak ada notifikasi 🔕</div>
        <?php endif; ?>
    </div>
    <div style="padding:10px 16px;border-top:1px solid var(--border);background:#f8fafd;flex-shrink:0;">
        <button onclick="tandaiDibacaAdmin()"
            style="width:100%;display:flex;align-items:center;justify-content:center;gap:6px;
                   padding:8px 14px;border-radius:8px;border:1px solid var(--border);
                   background:#fff;color:var(--text-secondary);font-size:12.5px;font-weight:600;
                   cursor:pointer;font-family:inherit;transition:all .15s;"
            onmouseover="this.style.background='#eff6ff';this.style.color='#1d4ed8';"
            onmouseout="this.style.background='#fff';this.style.color='';">
            ✅ Tandai semua dibaca
        </button>
    </div>
</div>

</body>
</html>