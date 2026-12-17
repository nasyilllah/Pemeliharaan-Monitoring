<?php
// ================================================================
// SUPER ADMIN — Audit Trail
// Sistem Pemeliharaan & Monitoring IT
// ================================================================
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'Super Admin') {
    header("Location: login.php");
    exit;
}

// ── Koneksi DB ────────────────────────────────────────────────
$conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");
if (!$conn) die("Koneksi database gagal: " . mysqli_connect_error());
mysqli_set_charset($conn, "utf8mb4");

// ── Helpers ───────────────────────────────────────────────────
function esc($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function safe_query($conn, $sql) {
    $res = mysqli_query($conn, $sql);
    if (!$res) die("Query error: " . mysqli_error($conn) . "<br>SQL: " . esc($sql));
    return $res;
}

function count_query($conn, $sql) {
    $row = mysqli_fetch_row(safe_query($conn, $sql));
    return (int)($row[0] ?? 0);
}

// ── Notif / badge counts ──────────────────────────────────────
$notif_unread = count_query($conn, "SELECT COUNT(*) FROM notifications WHERE to_role='Super Admin' AND is_read=0");
$jadwal_dekat = count_query($conn, "SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)");
$stok_kritis  = count_query($conn, "SELECT COUNT(*) FROM barang WHERE stok<=1");
$logins_today = count_query($conn, "SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE() AND status='success'");

// ── Filter params ─────────────────────────────────────────────
$search       = trim($_GET['search']   ?? '');
$filter_aksi  = trim($_GET['aksi']     ?? '');
$filter_modul = trim($_GET['modul']    ?? '');
$filter_role  = trim($_GET['role']     ?? '');
$filter_from  = trim($_GET['dari']     ?? '');
$filter_to    = trim($_GET['sampai']   ?? '');
$per_page     = max(10, min(100, (int)($_GET['per_page'] ?? 25)));
$page         = max(1, (int)($_GET['page'] ?? 1));

// ── Build WHERE (dengan prepared statement-style escaping) ────
function build_where($conn, $search, $filter_aksi, $filter_modul, $filter_role, $filter_from, $filter_to) {
    $parts = [];
    if ($search !== '') {
        $s = mysqli_real_escape_string($conn, $search);
        $parts[] = "(al.username LIKE '%{$s}%'
                  OR al.modul    LIKE '%{$s}%'
                  OR al.aksi     LIKE '%{$s}%'
                  OR al.ip_address LIKE '%{$s}%')";
    }
    if ($filter_aksi  !== '') $parts[] = "al.aksi  = '" . mysqli_real_escape_string($conn, $filter_aksi)  . "'";
    if ($filter_modul !== '') $parts[] = "al.modul = '" . mysqli_real_escape_string($conn, $filter_modul) . "'";
    if ($filter_role  !== '') $parts[] = "al.role  = '" . mysqli_real_escape_string($conn, $filter_role)  . "'";
    if ($filter_from  !== '') $parts[] = "DATE(al.created_at) >= '" . mysqli_real_escape_string($conn, $filter_from) . "'";
    if ($filter_to    !== '') $parts[] = "DATE(al.created_at) <= '" . mysqli_real_escape_string($conn, $filter_to)   . "'";
    return $parts ? 'WHERE ' . implode(' AND ', $parts) : '';
}

$where_sql = build_where($conn, $search, $filter_aksi, $filter_modul, $filter_role, $filter_from, $filter_to);


// ── Hitung total & paginate ───────────────────────────────────
// Gunakan alias 'al' agar WHERE clause konsisten
$total_rows  = count_query($conn, "SELECT COUNT(*) FROM audit_log al $where_sql");
$total_pages = max(1, ceil($total_rows / $per_page));
$page        = min($page, $total_pages);
$offset      = ($page - 1) * $per_page;

// Query utama — JOIN ke tabel users untuk id_user (optional, graceful jika tidak ada)
$audit_result = safe_query($conn,
    "SELECT al.*
     FROM audit_log al
     $where_sql
     ORDER BY al.created_at DESC
     LIMIT {$per_page} OFFSET {$offset}"
);

// ── Distinct values untuk dropdown filter ────────────────────
$aksi_list  = safe_query($conn, "SELECT DISTINCT aksi  FROM audit_log ORDER BY aksi");
$modul_list = safe_query($conn, "SELECT DISTINCT modul FROM audit_log ORDER BY modul");
$role_list  = safe_query($conn, "SELECT DISTINCT role  FROM audit_log ORDER BY role");

// ── Stats cards ───────────────────────────────────────────────
$total_audit  = count_query($conn, "SELECT COUNT(*) FROM audit_log");
$audit_today  = count_query($conn, "SELECT COUNT(*) FROM audit_log WHERE DATE(created_at)=CURDATE()");
$audit_week   = count_query($conn, "SELECT COUNT(*) FROM audit_log WHERE created_at >= DATE_SUB(NOW(),INTERVAL 7 DAY)");
$unique_users = count_query($conn, "SELECT COUNT(DISTINCT username) FROM audit_log");

// Aksi terbanyak hari ini
$top_aksi_r = mysqli_fetch_assoc(safe_query($conn,
    "SELECT aksi, COUNT(*) as cnt FROM audit_log
     WHERE DATE(created_at)=CURDATE()
     GROUP BY aksi ORDER BY cnt DESC LIMIT 1"
));
$top_aksi = $top_aksi_r ? esc($top_aksi_r['aksi']) . ' (' . $top_aksi_r['cnt'] . 'x)' : '—';

// ── Helpers warna badge ───────────────────────────────────────
function aksi_badge($aksi) {
    $a = strtoupper($aksi);
    if (str_contains($a,'HAPUS')  || str_contains($a,'DELETE') || str_contains($a,'RESET'))
        return 'badge-rose';
    if (str_contains($a,'TAMBAH') || str_contains($a,'ADD')    || str_contains($a,'CREATE'))
        return 'badge-green';
    if (str_contains($a,'EDIT')   || str_contains($a,'UBAH')   || str_contains($a,'UPDATE') || str_contains($a,'SIMPAN'))
        return 'badge-blue';
    if (str_contains($a,'GANTI')  || str_contains($a,'CHANGE') || str_contains($a,'PENGATURAN'))
        return 'badge-violet';
    return 'badge-gray';
}

function role_badge($role) {
    if ($role === 'Super Admin') return 'badge-super';
    if ($role === 'Admin')       return 'badge-blue';
    if ($role === 'Staff')       return 'badge-teal';
    return 'badge-gray';
}

// ── Ikon modul ────────────────────────────────────────────────
function modul_icon($modul) {
    $icons = [
        'auth'               => '🔐',
        'users'              => '👤',
        'barang'             => '📦',
        'jadwal_maintenance' => '🗓️',
        'laporan'            => '📄',
        'pengaturan'         => '⚙️',
    ];
    return $icons[strtolower($modul)] ?? '📋';
}

// ── Pagination query string helper ────────────────────────────
function pgqs($extra = []) {
    $allowed = ['search','aksi','modul','role','dari','sampai','per_page','page'];
    $params  = [];
    foreach ($allowed as $k) {
        if (isset($_GET[$k]) && $_GET[$k] !== '') $params[$k] = $_GET[$k];
    }
    foreach ($extra as $k => $v) {
        if ($v === '' || $v === null) unset($params[$k]);
        else $params[$k] = $v;
    }
    return '?' . http_build_query($params);
}

// ── RIWAYAT SERVICE DATA ──────────────────────────────────────
$search_riwayat = isset($_GET['search_riwayat'])
    ? mysqli_real_escape_string($conn, $_GET['search_riwayat']) : '';

$where_riwayat = "WHERE status='selesai'";
if ($search_riwayat) {
    $where_riwayat .= " AND (nama_perangkat LIKE '%$search_riwayat%'
                          OR jenis LIKE '%$search_riwayat%'
                          OR lokasi LIKE '%$search_riwayat%')";
}

$riwayat_rows   = mysqli_query($conn, "SELECT * FROM jadwal_maintenance $where_riwayat ORDER BY tanggal_maintenance DESC LIMIT 50");
$riwayat_export = mysqli_query($conn, "SELECT * FROM jadwal_maintenance $where_riwayat ORDER BY tanggal_maintenance DESC");

// Setting penandatangan BA
$setting_result = mysqli_query($conn,
    "SELECT setting_key, setting_value FROM app_settings
     WHERE setting_key IN ('nama_mentor','jabatan_mentor','nama_teknisi','jabatan_teknisi','kota_ba')"
);
$nama_mentor = $jabatan_mentor = $nama_teknisi = $jabatan_teknisi = '';
$kota_ba = 'Gresik';
if ($setting_result) {
    while ($row_s = mysqli_fetch_assoc($setting_result)) {
        switch ($row_s['setting_key']) {
            case 'nama_mentor':    $nama_mentor     = $row_s['setting_value']; break;
            case 'jabatan_mentor': $jabatan_mentor  = $row_s['setting_value']; break;
            case 'nama_teknisi':   $nama_teknisi    = $row_s['setting_value']; break;
            case 'jabatan_teknisi':$jabatan_teknisi = $row_s['setting_value']; break;
            case 'kota_ba':        $kota_ba         = $row_s['setting_value']; break;
        }
    }
}
if (!$jabatan_mentor) $jabatan_mentor  = 'Asman Senior System Owner';
if (!$nama_teknisi)   $nama_teknisi    = 'Linda Aqnes';
if (!$jabatan_teknisi)$jabatan_teknisi = 'Technician Teknologi & Informasi';

$base_url      = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'];
$foto_base_url = $base_url . '/pemeliharaan_monitoring/uploads/foto_service/';
$logo_url      = $base_url . '/pemeliharaan_monitoring/nexora.jpg';

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Super Admin — Audit Trail</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
    --bg-base:#f0f4f8;
    --bg-surface:#ffffff;
    --bg-raised:#f8fafc;
    --bg-overlay:#eef2f7;
    --border:#e2e8f0;
    --border-soft:#edf2f7;
    --text-1:#1a202c;
    --text-2:#4a5568;
    --text-3:#718096;
    --text-4:#a0aec0;
    --grad-blue:linear-gradient(135deg,#3b82f6 0%,#60a5fa 100%);
    --grad-green:linear-gradient(135deg,#10b981 0%,#34d399 100%);
    --grad-amber:linear-gradient(135deg,#f59e0b 0%,#fbbf24 100%);
    --grad-rose:linear-gradient(135deg,#f43f5e 0%,#fb7185 100%);
    --grad-violet:linear-gradient(135deg,#8b5cf6 0%,#a78bfa 100%);
    --grad-teal:linear-gradient(135deg,#0ea5e9 0%,#38bdf8 100%);
    --sidebar-w:260px;
    --header-h:64px;
    --radius:10px;
    --radius-lg:14px;
    --shadow-sm:0 1px 3px rgba(0,0,0,0.08);
    --shadow:0 4px 16px rgba(0,0,0,0.10);
    --shadow-lg:0 12px 32px rgba(0,0,0,0.15);
}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg-base);color:var(--text-1);min-height:100vh;font-size:13.5px;line-height:1.55}

/* ── OVERLAY ── */
.overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:290;backdrop-filter:blur(2px)}
.overlay.show{display:block}

/* ── SIDEBAR ── */
.sidebar{width:var(--sidebar-w);background:var(--bg-surface);border-right:1px solid var(--border);min-height:100vh;position:fixed;top:0;left:0;bottom:0;display:flex;flex-direction:column;z-index:300;box-shadow:4px 0 24px rgba(0,0,0,0.08);transition:transform .3s cubic-bezier(.4,0,.2,1);transform:translateX(calc(-1 * var(--sidebar-w)))}
.sidebar.open{transform:translateX(0)}
.sb-logo-area{padding:18px 20px 14px;border-bottom:1px solid var(--border);background:linear-gradient(135deg,#1d4ed8 0%,#3b82f6 100%);flex-shrink:0}
.sb-logo{display:flex;align-items:center;gap:12px}
.sb-logo-mark{width:42px;height:42px;background:rgba(255,255,255,0.2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;color:#fff;border:2px solid rgba(255,255,255,0.35);flex-shrink:0;letter-spacing:.02em}
.sb-app-name{font-weight:700;font-size:14px;color:#fff}
.sb-app-sub{font-size:11px;color:rgba(255,255,255,0.7);margin-top:2px}
.sb-user{margin:14px 14px 0;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #bfdbfe;border-radius:var(--radius);padding:11px 13px;display:flex;align-items:center;gap:10px}
.sb-avatar{width:36px;height:36px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;color:#fff;flex-shrink:0;box-shadow:0 2px 8px rgba(59,130,246,0.4)}
.sb-uname{font-weight:700;font-size:13px;color:#1e40af}
.sb-urole{font-size:10.5px;color:#3b82f6;font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-top:1px}
.sb-nav{padding:14px 12px;flex:1;overflow-y:auto}
.sb-section-label{font-size:9.5px;font-weight:700;color:var(--text-4);letter-spacing:.12em;text-transform:uppercase;padding:0 8px;margin:14px 0 5px}
.sb-section-label:first-child{margin-top:0}
.nav-item{display:flex;align-items:center;gap:10px;padding:9px 11px;border-radius:8px;color:var(--text-2);text-decoration:none;font-size:13px;font-weight:500;transition:all .15s;margin-bottom:2px;cursor:pointer;border:1px solid transparent;position:relative}
.nav-item svg{width:16px;height:16px;flex-shrink:0;opacity:.55;transition:opacity .15s}
.nav-item:hover{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe}
.nav-item:hover svg{opacity:1}
.nav-item.active{background:linear-gradient(135deg,#eff6ff,#dbeafe);color:#1d4ed8;border-color:#93c5fd;font-weight:600}
.nav-item.active svg{opacity:1}
.nav-badge{margin-left:auto;background:#f43f5e;color:#fff;font-size:10px;font-weight:700;padding:1px 7px;border-radius:10px;line-height:1.6}
.sb-footer{padding:12px 12px 16px;border-top:1px solid var(--border);flex-shrink:0}
.logout-btn{display:flex;align-items:center;gap:9px;padding:9px 12px;border-radius:8px;color:#f43f5e;font-size:13px;font-weight:600;text-decoration:none;transition:background .15s;border:1px solid #fecdd3;background:#fff1f2}
.logout-btn:hover{background:#ffe4e6}
.logout-btn svg{width:15px;height:15px}
.sb-nav::-webkit-scrollbar{width:3px}
.sb-nav::-webkit-scrollbar-thumb{background:var(--border);border-radius:4px}

/* ── MAIN ── */
.main-wrapper{margin-left:0;flex:1;display:flex;flex-direction:column;min-height:100vh;transition:margin-left .3s cubic-bezier(.4,0,.2,1)}
.main-wrapper.pushed{margin-left:var(--sidebar-w)}
.topbar{height:var(--header-h);background:var(--bg-surface);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 24px;position:sticky;top:0;z-index:200;box-shadow:var(--shadow-sm);gap:12px}
.topbar-left{display:flex;align-items:center;gap:14px}
.hamburger-btn{width:38px;height:38px;border-radius:10px;background:var(--bg-raised);border:1px solid var(--border);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;cursor:pointer;transition:all .2s;flex-shrink:0;padding:0}
.hamburger-btn:hover{background:#eff6ff;border-color:#93c5fd}
.ham-line{width:18px;height:2px;background:var(--text-2);border-radius:2px;transition:all .3s ease;transform-origin:center}
.hamburger-btn.active .ham-line:nth-child(1){transform:translateY(7px) rotate(45deg)}
.hamburger-btn.active .ham-line:nth-child(2){opacity:0;transform:scaleX(0)}
.hamburger-btn.active .ham-line:nth-child(3){transform:translateY(-7px) rotate(-45deg)}
.topbar-title{font-weight:700;font-size:15px;color:var(--text-1)}
.topbar-sub{font-size:11.5px;color:var(--text-3);margin-top:1px}
.topbar-right{display:flex;align-items:center;gap:10px;flex-shrink:0}
.clock-chip{font-size:12px;color:var(--text-2);background:var(--bg-raised);padding:6px 13px;border-radius:20px;border:1px solid var(--border);font-weight:600;font-variant-numeric:tabular-nums;white-space:nowrap}
.role-chip{background:linear-gradient(135deg,#eff6ff,#dbeafe);color:#1d4ed8;border:1px solid #93c5fd;padding:6px 13px;border-radius:20px;font-size:11px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;white-space:nowrap}
.notif-chip{position:relative;width:38px;height:38px;border-radius:50%;background:var(--bg-raised);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;cursor:pointer;transition:background .15s;text-decoration:none;flex-shrink:0}
.notif-chip:hover{background:#eff6ff;border-color:#93c5fd}
.notif-chip svg{width:17px;height:17px;color:var(--text-2)}
.notif-dot{position:absolute;top:5px;right:5px;width:8px;height:8px;background:#f43f5e;border-radius:50%;border:2px solid var(--bg-surface)}

/* ── CONTENT ── */
.content{padding:24px 28px;flex:1}
.section-title{font-size:20px;font-weight:800;color:var(--text-1);letter-spacing:-.02em}
.section-sub{font-size:12.5px;color:var(--text-3);margin-top:3px}
.section-hd{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:22px;flex-wrap:wrap;gap:10px}

/* ── STAT CARDS ── */
.info-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:22px}
.info-card{border-radius:var(--radius-lg);padding:20px 22px 18px;position:relative;overflow:hidden;color:#fff;box-shadow:var(--shadow);transition:transform .2s,box-shadow .2s;cursor:default}
.info-card:hover{transform:translateY(-4px);box-shadow:var(--shadow-lg)}
.info-card::after{content:'';position:absolute;top:-30px;right:-30px;width:110px;height:110px;border-radius:50%;background:rgba(255,255,255,0.12);pointer-events:none}
.info-card::before{content:'';position:absolute;bottom:-20px;left:-20px;width:80px;height:80px;border-radius:50%;background:rgba(255,255,255,0.08);pointer-events:none}
.info-card.ic-violet{background:var(--grad-violet)}
.info-card.ic-blue  {background:var(--grad-blue)}
.info-card.ic-teal  {background:var(--grad-teal)}
.info-card.ic-amber {background:var(--grad-amber)}
.info-card.ic-green {background:var(--grad-green)}
.ic-icon-wrap{width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,0.22);display:flex;align-items:center;justify-content:center;font-size:20px;margin-bottom:14px;position:relative;z-index:1;border:1px solid rgba(255,255,255,0.3)}
.ic-label{font-size:11px;font-weight:700;opacity:.85;text-transform:uppercase;letter-spacing:.08em;position:relative;z-index:1;margin-bottom:5px}
.ic-value{font-size:28px;font-weight:800;line-height:1;letter-spacing:-.03em;position:relative;z-index:1}
.ic-sub{font-size:12px;opacity:.8;margin-top:5px;position:relative;z-index:1}

/* ── CARD ── */
.card{background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);margin-bottom:18px;overflow:hidden;box-shadow:var(--shadow-sm)}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:15px 20px;border-bottom:1.5px solid #93c5fd;flex-wrap:wrap;gap:8px;background:#dbeafe;}
.card-title{font-weight:700;font-size:13.5px;color:#1e3a6e;display:flex;align-items:center;gap:8px;}
.card-sub{font-size:11.5px;color:#5a6e99;margin-top:2px;}
.card-body{padding:18px 20px}

/* ── FILTER BAR ── */
.filter-bar{background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:16px 20px;margin-bottom:18px;box-shadow:var(--shadow-sm)}
.filter-row{display:flex;flex-wrap:wrap;gap:10px;align-items:flex-end}
.filter-group{display:flex;flex-direction:column;gap:4px;min-width:140px;flex:1}
.filter-group.wide{flex:2;min-width:220px}
.filter-label{font-size:11px;font-weight:700;color:var(--text-3);letter-spacing:.06em;text-transform:uppercase}
.form-input{padding:8px 12px;border:1px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:var(--bg-surface);transition:border-color .15s,box-shadow .15s;outline:none;width:100%}
.form-input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.12)}
.form-select{padding:8px 32px 8px 12px;border:1px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:var(--bg-surface);transition:border-color .15s;outline:none;width:100%;cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%23718096'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 10px center;background-size:16px}
.form-select:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.12)}
.filter-actions{display:flex;gap:8px;align-items:flex-end;flex-shrink:0}

/* ── BUTTON ── */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;border:1px solid transparent;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;transition:all .15s;white-space:nowrap;font-family:inherit;line-height:1}
.btn svg{width:14px;height:14px}
.btn-primary{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-color:#1d4ed8;box-shadow:0 2px 8px rgba(59,130,246,0.35)}
.btn-primary:hover{background:linear-gradient(135deg,#1e40af,#2563eb);box-shadow:0 4px 14px rgba(59,130,246,0.45)}
.btn-secondary{background:#fff;color:var(--text-2);border-color:var(--border)}
.btn-secondary:hover{background:#f0f7ff;color:#1d4ed8;border-color:#93c5fd}
.btn-green{background:linear-gradient(135deg,#059669,#10b981);color:#fff;border-color:#059669;box-shadow:0 2px 8px rgba(16,185,129,0.3)}
.btn-green:hover{background:linear-gradient(135deg,#047857,#059669)}
.btn-xs{padding:5px 10px;font-size:11.5px;border-radius:6px}
.btn-sm{padding:7px 13px;font-size:12.5px}

/* ── BADGE ── */
.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:600;white-space:nowrap;border:1px solid transparent}
.badge-green  {background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-blue   {background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}

.badge-rose   {background:#ffe4e6;color:#9f1239;border-color:#fda4af}
.badge-gray   {background:#f1f5f9;color:var(--text-2);border-color:var(--border)}
.badge-super  {background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}
.badge-violet {background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}
.badge-teal   {background:#ccfbf1;color:#0f766e;border-color:#5eead4}

/* ── TABLE ── */
.tbl-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:13px;border:1px solid #bfdbfe;}
thead th{background:#eff6ff;color:#1e40af;font-size:10.5px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;padding:11px 16px;border-bottom:1.5px solid #93c5fd;border-right:1px solid #bfdbfe;text-align:left;white-space:nowrap;}
thead th:last-child{border-right:none;}
tbody tr{border-bottom:1px solid #bfdbfe;transition:background .12s;}
tbody tr:last-child{border-bottom:none;}
tbody tr:hover{background:#eff6ff;}
tbody tr:hover td{color:#1e40af;}
tbody td{padding:10px 16px;vertical-align:middle;color:var(--text-1);border-right:1px solid #bfdbfe;transition:color .12s;}
tbody td:last-child{border-right:none;}
.text-muted{color:var(--text-3);font-size:12px}
.mono{font-family:'Courier New',monospace;font-size:12px}
.tbl-id{font-size:11px;color:var(--text-4);font-weight:600}
.empty-state{text-align:center;padding:48px 20px}
.empty-state-icon{font-size:48px;margin-bottom:12px;opacity:.5}
.empty-state-text{font-size:14px;color:var(--text-3);font-weight:500}
.empty-state-sub{font-size:12.5px;color:var(--text-4);margin-top:6px}

/* ── PAGINATION ── */
.pagination{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.pg-btn{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:34px;padding:0 10px;border-radius:8px;border:1px solid var(--border);background:#fff;color:var(--text-2);font-size:13px;font-weight:600;text-decoration:none;transition:all .15s;cursor:pointer;font-family:inherit}
.pg-btn:hover{background:#eff6ff;border-color:#93c5fd;color:#1d4ed8}
.pg-btn.active{background:linear-gradient(135deg,#1d4ed8,#3b82f6);border-color:#1d4ed8;color:#fff;box-shadow:0 2px 8px rgba(59,130,246,0.35)}
.pg-btn.disabled{opacity:.4;pointer-events:none}
.pg-info{font-size:12.5px;color:var(--text-3);padding:0 6px}
.pagination-wrap{display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-top:1px solid var(--border);flex-wrap:wrap;gap:10px}

/* ── MODAL ── */
.modal-backdrop{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.5);z-index:500;backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:20px}
.modal-backdrop.show{display:flex}
.modal{background:#fff;border-radius:var(--radius-lg);width:100%;max-width:700px;max-height:90vh;overflow:hidden;display:flex;flex-direction:column;box-shadow:var(--shadow-lg);animation:modalIn .25s cubic-bezier(.34,1.56,.64,1)}
@keyframes modalIn{from{opacity:0;transform:scale(.92) translateY(20px)}to{opacity:1;transform:none}}
.modal-header{padding:18px 22px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;background:var(--bg-raised);flex-shrink:0}
.modal-title{font-size:15px;font-weight:700;color:var(--text-1)}
.modal-close{width:32px;height:32px;border-radius:8px;border:1px solid var(--border);background:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:18px;color:var(--text-3);transition:all .15s;line-height:1}
.modal-close:hover{background:#ffe4e6;color:#e11d48;border-color:#fca5a5}
.modal-body{padding:22px;overflow-y:auto;flex:1}
.detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.detail-item{display:flex;flex-direction:column;gap:3px}
.detail-item.full{grid-column:1/-1}
.detail-label{font-size:11px;font-weight:700;color:var(--text-3);text-transform:uppercase;letter-spacing:.07em}
.detail-value{font-size:13.5px;color:var(--text-1);font-weight:500}
.json-box{background:#1e293b;color:#e2e8f0;padding:14px 16px;border-radius:var(--radius);font-family:'Courier New',monospace;font-size:12px;line-height:1.6;overflow-x:auto;margin-top:4px;max-height:220px;overflow-y:auto;white-space:pre-wrap;word-break:break-all}
.json-box.empty-json{color:#64748b;font-style:italic}
.divider{border:none;border-top:1px solid var(--border);margin:18px 0}
.diff-wrap{display:grid;grid-template-columns:1fr 1fr;gap:12px}
.diff-wrap .diff-col label{display:block;font-size:10.5px;font-weight:700;color:var(--text-3);text-transform:uppercase;letter-spacing:.07em;margin-bottom:6px}
@media(max-width:600px){.diff-wrap{grid-template-columns:1fr}}

/* ── PER PAGE ── */
.per-page-wrap{display:flex;align-items:center;gap:8px;font-size:12.5px;color:var(--text-3)}

/* ── ACTIVE FILTERS ── */
.active-filters{display:flex;flex-wrap:wrap;gap:6px;align-items:center;margin-bottom:14px}
.filter-chip{display:inline-flex;align-items:center;gap:5px;background:#dbeafe;color:#1d4ed8;border:1px solid #93c5fd;padding:3px 10px;border-radius:20px;font-size:11.5px;font-weight:600}
.filter-chip a{color:#1d4ed8;text-decoration:none;font-size:14px;line-height:1;margin-left:2px;opacity:.7}
.filter-chip a:hover{opacity:1}

/* ── SUMMARY BAR ── */
.summary-bar{display:flex;align-items:center;justify-content:space-between;padding:10px 20px;background:linear-gradient(135deg,#eff6ff,#f0fdf4);border-bottom:1px solid var(--border);flex-wrap:wrap;gap:8px}
.summary-item{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text-2)}
.summary-item strong{color:var(--text-1)}

/* ── RESPONSIVE ── */
@media(max-width:960px){
    .main-wrapper.pushed{margin-left:0}
    .content{padding:16px}
    .topbar{padding:0 16px}
    .role-chip,.clock-chip{display:none}
}
@media(max-width:600px){
    .info-grid{grid-template-columns:1fr 1fr}
    .detail-grid{grid-template-columns:1fr}
    .detail-item.full{grid-column:1}
    .filter-group{min-width:100%}
}
::-webkit-scrollbar{width:5px;height:5px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}

/* ── PRINT CHOOSER MODAL ── */
.print-modal-backdrop{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.55);z-index:600;backdrop-filter:blur(6px);align-items:center;justify-content:center;padding:20px}
.print-modal-backdrop.show{display:flex}
.print-modal{background:#fff;border-radius:18px;width:100%;max-width:540px;box-shadow:0 24px 64px rgba(0,0,0,0.22);animation:pmIn .28s cubic-bezier(.34,1.56,.64,1);overflow:hidden}
@keyframes pmIn{from{opacity:0;transform:scale(.88) translateY(24px)}to{opacity:1;transform:none}}
.pm-header{background:linear-gradient(135deg,#1d4ed8,#3b82f6);padding:20px 24px 16px}
.pm-header-title{font-size:17px;font-weight:800;color:#fff;display:flex;align-items:center;gap:10px}
.pm-header-sub{font-size:12px;color:rgba(255,255,255,0.75);margin-top:4px}
.pm-body{padding:20px 24px 24px}
.pm-label{font-size:11px;font-weight:700;color:#718096;text-transform:uppercase;letter-spacing:.09em;margin-bottom:12px}
.pm-options{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:18px}
.pm-option{border:2px solid #e2e8f0;border-radius:12px;padding:14px 16px;cursor:pointer;transition:all .18s;background:#f8fafc;display:flex;align-items:center;gap:12px;position:relative;overflow:hidden}
.pm-option:hover{border-color:#3b82f6;background:#eff6ff;transform:translateY(-2px);box-shadow:0 4px 16px rgba(59,130,246,0.18)}
.pm-option.active{border-color:#1d4ed8;background:linear-gradient(135deg,#eff6ff,#dbeafe);box-shadow:0 4px 16px rgba(59,130,246,0.2)}
.pm-option.active::after{content:'✓';position:absolute;top:8px;right:10px;width:18px;height:18px;border-radius:50%;background:#1d4ed8;color:#fff;font-size:10px;font-weight:700;display:flex;align-items:center;justify-content:center;line-height:18px;text-align:center}
.pm-opt-icon{width:40px;height:40px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0}
.pm-opt-name{font-size:13px;font-weight:700;color:#1a202c}
.pm-opt-desc{font-size:11px;color:#718096;margin-top:2px}
.pm-filter-row{display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:12px 14px}
.pm-filter-group{display:flex;flex-direction:column;gap:4px;flex:1;min-width:140px}
.pm-filter-label{font-size:10px;font-weight:700;color:#718096;text-transform:uppercase;letter-spacing:.07em}
.pm-filter-input{padding:7px 11px;border:1px solid #e2e8f0;border-radius:8px;font-size:12.5px;font-family:inherit;color:#1a202c;background:#fff;outline:none;transition:border-color .15s}
.pm-filter-input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.1)}
.pm-footer{display:flex;gap:10px;justify-content:flex-end}
.pm-btn{display:inline-flex;align-items:center;gap:7px;padding:10px 20px;border-radius:9px;border:1px solid transparent;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s}
.pm-btn-cancel{background:#f1f5f9;color:#64748b;border-color:#e2e8f0}
.pm-btn-cancel:hover{background:#e2e8f0}
.pm-btn-preview{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;box-shadow:0 3px 10px rgba(59,130,246,0.35)}
.pm-btn-preview:hover{background:linear-gradient(135deg,#1e40af,#2563eb)}
@media(max-width:500px){.pm-options{grid-template-columns:1fr}.pm-filter-row{flex-direction:column}}

/* ══════════════════════════════════════════════
   PRINT / PDF — PREMIUM DOCUMENT STYLE
   ══════════════════════════════════════════════ */
.print-header { display: none; }

/* Sembunyikan footer hanya di layar, tampilkan saat print */
.print-footer {
    display: none;
}
@media print {
    .print-footer {
        display: block !important;
    }
}

@media print {
    *{ -webkit-print-color-adjust:exact !important; print-color-adjust:exact !important; }
    @page { size: A4 landscape; margin: 12mm 14mm; }

    /* Sembunyikan semua UI */
    .sidebar, .topbar, .overlay, .filter-bar, .active-filters,
    .section-hd, .hamburger-btn, .notif-chip, .role-chip, .clock-chip,
    .per-page-wrap, .pagination-wrap, .modal-backdrop,
    .btn, .card-header .per-page-wrap { display: none !important; }

    body { background: #fff !important; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 10px; color: #1a202c; }
    .main-wrapper { margin-left: 0 !important; }
    .content { padding: 0 !important; }
    .card { box-shadow: none !important; border: none !important; margin-bottom: 0 !important; }
    .card-header { display: none !important; }

    /* Sembunyikan kolom IP */
    thead th:nth-child(6), tbody td:nth-child(6) { display: none !important; }

    /* Sembunyikan kolom Detail di print */
    thead th:last-child, tbody td:last-child { display: none !important; }

    /* ── PRINT HEADER MUNCUL ── */
    .print-header { display: block !important; }

    /* ── STAT CARDS di print ── */
    .info-grid {
        display: grid !important;
        grid-template-columns: repeat(4, 1fr) !important;
        gap: 8px !important;
        margin-bottom: 14px !important;
    }
    .info-card {
        padding: 10px 14px !important;
        border-radius: 8px !important;
        page-break-inside: avoid;
    }
    .ic-icon-wrap { width: 30px !important; height: 30px !important; font-size: 13px !important; margin-bottom: 6px !important; }
    .ic-value { font-size: 20px !important; }
    .ic-label { font-size: 8px !important; }
    .ic-sub   { font-size: 9px !important; }

    /* ── TABLE ── */
    .tbl-wrap { overflow: visible !important; }
    table { width: 100% !important; border-collapse: collapse !important; page-break-inside: auto; }
    thead { display: table-header-group; }
    tr { page-break-inside: avoid; }
    thead th {
        background: #1d4ed8 !important;
        color: #fff !important;
        font-size: 8.5px !important;
        padding: 7px 10px !important;
        letter-spacing: .07em;
        text-transform: uppercase;
    }
    tbody td { padding: 7px 10px !important; font-size: 9.5px !important; border-bottom: 1px solid #e8edf5 !important; }
    tbody tr:nth-child(even) td { background: #f7f9fc !important; }
    tbody tr:hover { background: inherit !important; }

    .badge { font-size: 8px !important; padding: 2px 7px !important; }

    /* Footer print */
    .print-footer { display: block !important; }
}
</style>
</head>
<body>

<div class="overlay" id="overlay" onclick="closeMobileSidebar()"></div>

<!-- ══ SIDEBAR ══ -->
<aside class="sidebar" id="sidebar">
    <div class="sb-logo-area">
        <div class="sb-logo">
            <div class="sb-logo-mark">IT</div>
            <div>
                <div class="sb-app-name">IT Maintenance</div>
                <div class="sb-app-sub">Management System v2.0</div>
            </div>
        </div>
        <div class="sb-user">
            <div class="sb-avatar"><?= strtoupper(substr($_SESSION['username'], 0, 2)) ?></div>
            <div>
                <div class="sb-uname"><?= esc($_SESSION['username']) ?></div>
                <div class="sb-urole">▲ Super Admin</div>
            </div>
        </div>
    </div>

    <nav class="sb-nav">
        <div class="sb-section-label">Utama</div>
        <a class="nav-item" href="superadmin_dashboard.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            Dashboard Overview
        </a>

        <div class="sb-section-label">Monitoring</div>
        <a class="nav-item" href="superadmin_loginlog.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
            Log Login
            <?php if ($logins_today > 0): ?><span class="nav-badge"><?= $logins_today ?></span><?php endif; ?>
        </a>
        <a class="nav-item active" href="superadmin_audit.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            Audit Trail
            <?php if ($total_audit > 0): ?><span class="nav-badge"><?= $total_audit ?></span><?php endif; ?>
        </a>

        <div class="sb-section-label">Manajemen</div>
        <a class="nav-item" href="superadmin_users.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            Manajemen User
        </a>
        <a class="nav-item" href="superadmin_jadwal.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            Jadwal Maintenance
            <?php if ($jadwal_dekat > 0): ?><span class="nav-badge"><?= $jadwal_dekat ?></span><?php endif; ?>
        </a>
        <a class="nav-item" href="superadmin_barang.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            Data Barang
            <?php if ($stok_kritis > 0): ?><span class="nav-badge"><?= $stok_kritis ?></span><?php endif; ?>
        </a>
        <a class="nav-item" href="superadmin_settings.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><circle cx="12" cy="12" r="3"/></svg>
            Pengaturan Sistem
        </a>

        <div class="sb-section-label">Akses Cepat</div>
        <a class="nav-item" href="superadmin_dashboard.php?akses=admin">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
            Dashboard Admin
        </a>
        <a class="nav-item" href="superadmin_dashboard.php?akses=staff">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
            Dashboard Staff
        </a>
    </nav>

    <div class="sb-footer">
        <a class="logout-btn" href="logout.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            Keluar
        </a>
    </div>
</aside>

<!-- ══ MAIN ══ -->
<div class="main-wrapper" id="mainWrapper">

    <header class="topbar">
        <div class="topbar-left">
            <button class="hamburger-btn" id="hamburgerBtn" onclick="toggleSidebar()" type="button">
                <span class="ham-line"></span>
                <span class="ham-line"></span>
                <span class="ham-line"></span>
            </button>
            <div>
                <div class="topbar-title">📋 Audit Trail</div>
                <div class="topbar-sub"><?= date('l, d F Y') ?> — Riwayat Seluruh Aktivitas Sistem</div>
            </div>
        </div>
        <div class="topbar-right">
            <div class="clock-chip" id="live-clock"></div>
            <a class="notif-chip" href="superadmin_dashboard.php">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                <?php if ($notif_unread > 0): ?><span class="notif-dot"></span><?php endif; ?>
            </a>
            <div class="role-chip">▲ SUPER ADMIN</div>
        </div>
    </header>

<main class="content">

<!-- TOMBOL CETAK -->
<div class="section-hd">
    <div>
        <div class="section-title">📋 Audit Trail</div>
        <div class="section-sub">Riwayat seluruh aktivitas sistem</div>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
        <button onclick="cetakPDF()" class="btn btn-primary">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                      d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
            </svg>
            Cetak / Export PDF
        </button>
    </div>
</div>

<!-- KOP SURAT — hanya muncul saat print -->
<div class="print-header" id="printHeader">
    

<!-- KOP SURAT -->
    <div style="display:flex;align-items:stretch;border:2.5px solid #1d4ed8;border-radius:10px;overflow:hidden;margin-bottom:14px">
        <!-- Sisi kiri: logo area -->
        <div style="background:linear-gradient(160deg,#1d4ed8 0%,#2563eb 60%,#3b82f6 100%);padding:14px 20px;display:flex;flex-direction:column;align-items:center;justify-content:center;min-width:140px;position:relative">
            <div style="width:54px;height:54px;background:rgba(255,255,255,0.18);border-radius:50%;border:2px solid rgba(255,255,255,0.4);display:flex;align-items:center;justify-content:center;font-size:22px;margin-bottom:6px">⚡</div>
            <div style="color:#fff;font-weight:800;font-size:11px;letter-spacing:.05em;text-align:center;line-height:1.3">PT Nexora<br>Teknologi<br>Nusantara</div>
            <div style="position:absolute;top:0;right:0;width:40px;height:40px;background:rgba(255,255,255,0.07);border-radius:0 0 0 40px"></div>
        </div>

        <!-- Tengah: judul dokumen -->
        <div style="flex:1;padding:12px 20px;display:flex;flex-direction:column;justify-content:center;background:#fff">
            <div style="font-size:8.5px;font-weight:700;color:#3b82f6;letter-spacing:.12em;text-transform:uppercase;margin-bottom:3px">Divisi IT — Sistem Pemeliharaan & Monitoring</div>
            <div style="font-size:17px;font-weight:800;color:#1a202c;letter-spacing:-.02em;line-height:1.1">LAPORAN AUDIT TRAIL</div>
            <div style="font-size:9.5px;color:#64748b;margin-top:4px">Rekam Jejak Lengkap Seluruh Aktivitas & Perubahan Sistem</div>
            <div style="display:flex;gap:14px;margin-top:8px;flex-wrap:wrap">
                <span style="font-size:8px;color:#475569;display:flex;align-items:center;gap:3px">📅 <strong>Tgl Cetak:</strong>&nbsp;<?= date('d F Y') ?></span>
                <span style="font-size:8px;color:#475569;display:flex;align-items:center;gap:3px">🕐 <strong>Jam:</strong>&nbsp;<?= date('H:i') ?> WIB</span>
                <span style="font-size:8px;color:#475569;display:flex;align-items:center;gap:3px">👤 <strong>Oleh:</strong>&nbsp;<?= esc($_SESSION['username']) ?> (Super Admin)</span>
                <?php if ($filter_from || $filter_to): ?>
                <span style="font-size:8px;color:#475569;display:flex;align-items:center;gap:3px">📆 <strong>Periode:</strong>&nbsp;<?= esc($filter_from ?: '—') ?> s/d <?= esc($filter_to ?: '—') ?></span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Kanan: nomor & statistik cepat -->
        <div style="background:#f0f7ff;border-left:2px solid #bfdbfe;padding:12px 16px;display:flex;flex-direction:column;justify-content:center;gap:6px;min-width:160px">
            <div style="font-size:8px;font-weight:700;color:#3b82f6;text-transform:uppercase;letter-spacing:.1em;margin-bottom:2px">Ringkasan Data</div>
            <div style="display:flex;justify-content:space-between;align-items:center">
                <span style="font-size:8.5px;color:#475569">Total Record</span>
                <span style="font-size:11px;font-weight:800;color:#1d4ed8"><?= number_format($total_rows) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center">
                <span style="font-size:8.5px;color:#475569">Hari Ini</span>
                <span style="font-size:11px;font-weight:800;color:#059669"><?= number_format($audit_today) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center">
                <span style="font-size:8.5px;color:#475569">7 Hari Terakhir</span>
                <span style="font-size:11px;font-weight:800;color:#d97706"><?= number_format($audit_week) ?></span>
            </div>
            <div style="display:flex;justify-content:space-between;align-items:center">
                <span style="font-size:8.5px;color:#475569">User Unik</span>
                <span style="font-size:11px;font-weight:800;color:#7c3aed"><?= $unique_users ?></span>
            </div>
            <?php if ($filter_modul): ?>
            <div style="display:flex;justify-content:space-between;align-items:center;border-top:1px solid #bfdbfe;padding-top:5px">
                <span style="font-size:8px;color:#3b82f6;font-weight:600">Modul Filter</span>
                <span style="font-size:8px;font-weight:700;color:#1d4ed8"><?= esc($filter_modul) ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- GARIS DEKORATIF -->
    <div style="height:3px;background:linear-gradient(90deg,#1d4ed8,#3b82f6,#06b6d4,#10b981);border-radius:2px;margin-bottom:14px"></div>
</div>

        <!-- STAT CARDS -->
        <div class="info-grid">
            <div class="info-card ic-violet">
                <div class="ic-icon-wrap">📋</div>
                <div class="ic-label">Total Audit Log</div>
                <div class="ic-value"><?= number_format($total_audit) ?></div>
                <div class="ic-sub">seluruh waktu</div>
            </div>
            <div class="info-card ic-blue">
                <div class="ic-icon-wrap">📅</div>
                <div class="ic-label">Hari Ini</div>
                <div class="ic-value"><?= number_format($audit_today) ?></div>
                <div class="ic-sub"><?= date('d M Y') ?></div>
            </div>
            <div class="info-card ic-teal">
                <div class="ic-icon-wrap">🗓️</div>
                <div class="ic-label">7 Hari Terakhir</div>
                <div class="ic-value"><?= number_format($audit_week) ?></div>
                <div class="ic-sub">aktivitas tercatat</div>
            </div>
            <div class="info-card ic-amber">
                <div class="ic-icon-wrap">👥</div>
                <div class="ic-label">Pengguna Tercatat</div>
                <div class="ic-value"><?= $unique_users ?></div>
                <div class="ic-sub">user unik</div>
            </div>
        </div>

        <!-- FILTER BAR -->
        <div class="filter-bar">
            <form method="GET" action="superadmin_audit.php" id="filter-form">
                <div class="filter-row">
                    <div class="filter-group wide">
                        <div class="filter-label">Cari</div>
                        <input type="text" name="search" class="form-input"
                               placeholder="Username, modul, aksi, IP address..."
                               value="<?= esc($search) ?>">
                    </div>
                    <div class="filter-group">
                        <div class="filter-label">Aksi</div>
                        <select name="aksi" class="form-select">
                            <option value="">Semua Aksi</option>
                            <?php
                            mysqli_data_seek($aksi_list, 0);
                            while ($r = mysqli_fetch_assoc($aksi_list)):
                            ?>
                            <option value="<?= esc($r['aksi']) ?>" <?= $filter_aksi === $r['aksi'] ? 'selected' : '' ?>>
                                <?= esc($r['aksi']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <div class="filter-label">Modul</div>
                        <select name="modul" class="form-select">
                            <option value="">Semua Modul</option>
                            <?php while ($r = mysqli_fetch_assoc($modul_list)): ?>
                            <option value="<?= esc($r['modul']) ?>" <?= $filter_modul === $r['modul'] ? 'selected' : '' ?>>
                                <?= modul_icon($r['modul']) ?> <?= esc($r['modul']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <div class="filter-label">Role</div>
                        <select name="role" class="form-select">
                            <option value="">Semua Role</option>
                            <?php while ($r = mysqli_fetch_assoc($role_list)): ?>
                            <option value="<?= esc($r['role']) ?>" <?= $filter_role === $r['role'] ? 'selected' : '' ?>>
                                <?= esc($r['role']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <div class="filter-label">Dari Tanggal</div>
                        <input type="date" name="dari" class="form-input" value="<?= esc($filter_from) ?>">
                    </div>
                    <div class="filter-group">
                        <div class="filter-label">Sampai Tanggal</div>
                        <input type="date" name="sampai" class="form-input" value="<?= esc($filter_to) ?>">
                    </div>
                    <input type="hidden" name="per_page" value="<?= $per_page ?>">
                    <div class="filter-actions">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            Filter
                        </button>
                     </div>
                </div>
            </form>
        </div>

        <?php
        // Active filter chips
        $active_chips = [];
        if ($search)       $active_chips[] = ['label' => 'Cari: ' . $search,       'remove' => pgqs(['search' => '', 'page' => 1])];
        if ($filter_aksi)  $active_chips[] = ['label' => 'Aksi: ' . $filter_aksi,  'remove' => pgqs(['aksi'   => '', 'page' => 1])];
        if ($filter_modul) $active_chips[] = ['label' => 'Modul: ' . $filter_modul,'remove' => pgqs(['modul'  => '', 'page' => 1])];
        if ($filter_role)  $active_chips[] = ['label' => 'Role: ' . $filter_role,  'remove' => pgqs(['role'   => '', 'page' => 1])];
        if ($filter_from)  $active_chips[] = ['label' => 'Dari: ' . $filter_from,  'remove' => pgqs(['dari'   => '', 'page' => 1])];
        if ($filter_to)    $active_chips[] = ['label' => 'Sampai: ' . $filter_to,  'remove' => pgqs(['sampai' => '', 'page' => 1])];
        if ($active_chips):
        ?>
        <div class="active-filters">
            <span style="font-size:11.5px;color:var(--text-3);font-weight:600">Filter aktif:</span>
            <?php foreach ($active_chips as $chip): ?>
            <span class="filter-chip">
                <?= esc($chip['label']) ?>
                <a href="<?= $chip['remove'] ?>" title="Hapus filter">×</a>
            </span>
            <?php endforeach; ?>
            <a href="superadmin_audit.php" class="btn btn-secondary btn-xs" style="margin-left:4px">Hapus Semua</a>
        </div>
        <?php endif; ?>

        <!-- TABLE CARD -->
        <div class="card">
            <div class="card-header">
                <div>
                    <div class="card-title">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width:16px;height:16px"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                        Daftar Audit Log
                    </div>
                    <div class="card-sub">
                        Menampilkan
                        <?= $total_rows > 0 ? number_format(min($offset + 1, $total_rows)) . '–' . number_format(min($offset + $per_page, $total_rows)) : 0 ?>
                        dari <?= number_format($total_rows) ?> record
                        <?= $where_sql ? '(hasil filter)' : '' ?>
                        <?php if ($audit_today > 0): ?>
                         · <span style="color:#10b981;font-weight:600"><?= $audit_today ?> aktivitas hari ini</span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="per-page-wrap">
                    Tampilkan
                    <select class="form-select" style="width:auto;padding:6px 32px 6px 10px;font-size:12px"
                            onchange="changePerPage(this.value)">
                        <?php foreach ([10, 25, 50, 100] as $n): ?>
                        <option value="<?= $n ?>" <?= $per_page === $n ? 'selected' : '' ?>><?= $n ?></option>
                        <?php endforeach; ?>
                    </select>
                    per halaman
                </div>
            </div>

            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr>
                            <th style="width:42px">No</th>
                            <th>User &amp; Role</th>
                            <th>Aksi</th>
                            <th>Modul</th>
                            <th>ID Target</th>
                            <th>IP Address</th>
                            <th>Waktu</th>
                            <th style="width:80px">Detail</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $no  = $offset + 1;
                    $cnt = 0;
                    while ($row = mysqli_fetch_assoc($audit_result)):
                        $cnt++;
                        $has_detail = !empty($row['data_lama']) || !empty($row['data_baru']);
                        $created_ts = strtotime($row['created_at']);
                    ?>
                    <tr>
                        <td class="tbl-id"><?= $no++ ?></td>
                        <td>
                            <div style="font-weight:600;font-size:13px"><?= esc($row['username']) ?></div>
                            <div style="margin-top:3px">
                                <span class="badge <?= role_badge($row['role']) ?>"><?= esc($row['role']) ?></span>
                            </div>
                        </td>
                        <td>
                            <span class="badge <?= aksi_badge($row['aksi']) ?>"><?= esc($row['aksi']) ?></span>
                        </td>
                        <td>
                            <span style="font-weight:500"><?= modul_icon($row['modul']) ?> <?= esc($row['modul']) ?></span>
                        </td>
                        <td class="text-muted">
                            <?= $row['id_target'] !== null
                                ? '<span class="badge badge-gray">#' . (int)$row['id_target'] . '</span>'
                                : '<span class="text-muted">—</span>' ?>
                        </td>
                        <td class="mono text-muted"><?= esc($row['ip_address'] ?? '—') ?></td>
                        <td>
                            <div style="font-size:12.5px;font-weight:500;white-space:nowrap">
                                <?= date('d/m/Y', $created_ts) ?>
                            </div>
                            <div style="font-size:11.5px;color:var(--text-3)">
                                <?= date('H:i:s', $created_ts) ?>
                            </div>
                        </td>
                        <td>
                            <?php if ($has_detail): ?>
                            <button type="button" class="btn btn-secondary btn-xs"
                                    onclick="openDetail(<?= (int)$row['id'] ?>)">
                                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width:12px;height:12px"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                Lihat
                            </button>
                            <?php else: ?>
                            <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if ($cnt === 0): ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <div class="empty-state-icon">🔍</div>
                                <div class="empty-state-text">Tidak ada data audit log ditemukan</div>
                                <div class="empty-state-sub">Coba ubah filter pencarian atau reset semua filter</div>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- PAGINATION -->
            <?php if ($total_pages > 1): ?>
            <div class="pagination-wrap">
                <div class="pg-info">
                    Halaman <strong><?= $page ?></strong> dari <strong><?= $total_pages ?></strong>
                </div>
                <div class="pagination">
                    <a href="<?= pgqs(['page' => 1]) ?>" class="pg-btn <?= $page <= 1 ? 'disabled' : '' ?>" title="Halaman Pertama">«</a>
                    <a href="<?= pgqs(['page' => max(1, $page - 1)]) ?>" class="pg-btn <?= $page <= 1 ? 'disabled' : '' ?>">‹</a>
                    <?php
                    $start = max(1, $page - 2);
                    $end   = min($total_pages, $page + 2);
                    if ($start > 1) echo '<span class="pg-info">…</span>';
                    for ($i = $start; $i <= $end; $i++):
                    ?>
                    <a href="<?= pgqs(['page' => $i]) ?>" class="pg-btn <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                    <?php if ($end < $total_pages) echo '<span class="pg-info">…</span>'; ?>
                    <a href="<?= pgqs(['page' => min($total_pages, $page + 1)]) ?>" class="pg-btn <?= $page >= $total_pages ? 'disabled' : '' ?>">›</a>
                    <a href="<?= pgqs(['page' => $total_pages]) ?>" class="pg-btn <?= $page >= $total_pages ? 'disabled' : '' ?>" title="Halaman Terakhir">»</a>
                </div>
            </div>
            <?php endif; ?>
        </div><!-- /.card -->

<!-- ══ PRINT FOOTER ══ -->
<div class="print-footer">
    <div style="display:flex;justify-content:space-between;align-items:flex-end;
                padding-top:10px;border-top:2px solid #e2e8f0;margin-top:20px">
        <div style="font-size:8px;color:#94a3b8">
            <div>© <?= date('Y') ?> PT Nexora Teknologi Nusantara — IT Maintenance</div>
            <div style="margin-top:2px">Dokumen ini dicetak secara otomatis. Bersifat rahasia dan hanya untuk keperluan internal.</div>
        </div>
        <div style="font-size:8px;color:#94a3b8;text-align:right">
            <div>Dicetak: <?= date('d/m/Y H:i') ?> WIB</div>
        </div>
    </div>
</div>


    </main>
</div><!-- /.main-wrapper -->

<!-- ══ MODAL PILIH LAPORAN ══ -->
<div class="print-modal-backdrop" id="printChooserModal">
    <div class="print-modal">
        <div class="pm-header">
            <div class="pm-header-title">🖨️ Cetak / Export PDF</div>
            <div class="pm-header-sub">Pilih data yang ingin dicetak, lalu klik Preview & Cetak</div>
        </div>
        <div class="pm-body">
            <div class="pm-label">Pilih Jenis Laporan</div>
            <div class="pm-options">
                <div class="pm-option active" data-type="barang" onclick="selectPrintType(this)">
                    <div class="pm-opt-icon" style="background:#dbeafe">📦</div>
                    <div>
                        <div class="pm-opt-name">Data Barang</div>
                        <div class="pm-opt-desc">Inventaris & spare part IT</div>
                    </div>
                </div>
                <div class="pm-option" data-type="jadwal" onclick="selectPrintType(this)">
                    <div class="pm-opt-icon" style="background:#fef3c7">🗓️</div>
                    <div>
                        <div class="pm-opt-name">Jadwal Maintenance</div>
                        <div class="pm-opt-desc">Semua jadwal perawatan</div>
                    </div>
                </div>
                <div class="pm-option" data-type="user" onclick="selectPrintType(this)">
                    <div class="pm-opt-icon" style="background:#ede9fe">👤</div>
                    <div>
                        <div class="pm-opt-name">Data User</div>
                        <div class="pm-opt-desc">Akun & hak akses sistem</div>
                    </div>
                </div>
                <div class="pm-option" data-type="audit" onclick="selectPrintType(this)">
                    <div class="pm-opt-icon" style="background:#d1fae5">📋</div>
                    <div>
                        <div class="pm-opt-name">Audit Trail</div>
                        <div class="pm-opt-desc">Log seluruh aktivitas</div>
                    </div>
                </div>
            </div>
            <div class="pm-label">Filter Periode (opsional)</div>
            <div class="pm-filter-row">
                <div class="pm-filter-group">
                    <div class="pm-filter-label">📅 Dari Tanggal</div>
                    <input type="date" class="pm-filter-input" id="pm-dari">
                </div>
                <div class="pm-filter-group">
                    <div class="pm-filter-label">📅 Sampai Tanggal</div>
                    <input type="date" class="pm-filter-input" id="pm-sampai">
                </div>
                <div class="pm-filter-group" style="flex:0;min-width:90px">
                    <div class="pm-filter-label">Tahun</div>
                    <input type="number" class="pm-filter-input" id="pm-tahun"
                           value="<?= date('Y') ?>" min="2020" max="2099">
                </div>
            </div>
            <div class="pm-footer">
                <button class="pm-btn pm-btn-cancel" onclick="closePrintModal()">Batal</button>
                <button class="pm-btn pm-btn-preview" onclick="doPrintPreview()">
                    👁️ Preview &amp; Cetak
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ══ MODAL DETAIL ══ -->
<div class="modal-backdrop" id="detailModal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">🔍 Detail Audit Log</div>
            <button class="modal-close" onclick="closeModal()" type="button">×</button>
        </div>
        <div class="modal-body" id="modalBody">
            <div style="text-align:center;padding:32px;color:var(--text-3)">Memuat...</div>
        </div>
    </div>
</div>

<!-- ══ INLINE DETAIL DATA ══ -->
<script>
// Semua data baris halaman ini di-encode ke JS
const auditDetails = <?php
    // Rewind result dan ambil ulang untuk data modal
    $modal_res = safe_query($conn,
        "SELECT al.* FROM audit_log al $where_sql ORDER BY al.created_at DESC LIMIT {$per_page} OFFSET {$offset}"
    );
    $detail_map = [];
    while ($mr = mysqli_fetch_assoc($modal_res)) {
        $detail_map[(int)$mr['id']] = [
            'id'         => (int)$mr['id'],
            'id_user'    => $mr['id_user'] !== null ? (int)$mr['id_user'] : null,
            'username'   => $mr['username'],
            'role'       => $mr['role'],
            'aksi'       => $mr['aksi'],
            'modul'      => $mr['modul'],
            'id_target'  => $mr['id_target'] !== null ? (int)$mr['id_target'] : null,
            'ip_address' => $mr['ip_address'] ?? null,
            'created_at' => date('d/m/Y H:i:s', strtotime($mr['created_at'])),
            'data_lama'  => $mr['data_lama'],
            'data_baru'  => $mr['data_baru'],
        ];
    }
    echo json_encode($detail_map, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
?>;

// ── Modal helpers ──────────────────────────────────────────────
function escHtml(s) {
    return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function fmtJson(str) {
    if (!str) return '<pre class="json-box empty-json">— tidak ada data —</pre>';
    try {
        const obj = JSON.parse(str);
        return '<pre class="json-box">' + escHtml(JSON.stringify(obj, null, 2)) + '</pre>';
    } catch (e) {
        return '<pre class="json-box">' + escHtml(str) + '</pre>';
    }
}

function aksiClass(a) {
    const u = (a || '').toUpperCase();
    if (u.includes('HAPUS')  || u.includes('DELETE') || u.includes('RESET'))  return 'badge-rose';
    if (u.includes('TAMBAH') || u.includes('ADD')    || u.includes('CREATE')) return 'badge-green';
    if (u.includes('EDIT')   || u.includes('UBAH')   || u.includes('UPDATE') || u.includes('SIMPAN')) return 'badge-blue';
    if (u.includes('GANTI')  || u.includes('CHANGE') || u.includes('PENGATURAN')) return 'badge-violet';
    return 'badge-gray';
}

function roleClass(r) {
    if (r === 'Super Admin') return 'badge-super';
    if (r === 'Admin')       return 'badge-blue';
    if (r === 'Staff')       return 'badge-teal';
    return 'badge-gray';
}

function openDetail(id) {
    const d = auditDetails[id];
    if (!d) { alert('Data tidak ditemukan.'); return; }

    const hasDiff = d.data_lama || d.data_baru;

    document.getElementById('modalBody').innerHTML = `
        <div class="detail-grid">
            <div class="detail-item">
                <div class="detail-label">ID Log</div>
                <div class="detail-value">#${d.id}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Waktu</div>
                <div class="detail-value">${escHtml(d.created_at)}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Username</div>
                <div class="detail-value"><strong>${escHtml(d.username)}</strong>
                    ${d.id_user !== null ? '<span style="color:var(--text-3);font-size:11px"> (ID: ' + d.id_user + ')</span>' : ''}
                </div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Role</div>
                <div class="detail-value"><span class="badge ${roleClass(d.role)}">${escHtml(d.role)}</span></div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Aksi</div>
                <div class="detail-value"><span class="badge ${aksiClass(d.aksi)}">${escHtml(d.aksi)}</span></div>
            </div>
            <div class="detail-item">
                <div class="detail-label">Modul</div>
                <div class="detail-value">${escHtml(d.modul)}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">ID Target</div>
                <div class="detail-value">${d.id_target !== null ? '<span class="badge badge-gray">#' + d.id_target + '</span>' : '—'}</div>
            </div>
            <div class="detail-item">
                <div class="detail-label">IP Address</div>
                <div class="detail-value" style="font-family:monospace">${escHtml(d.ip_address || '—')}</div>
            </div>
        </div>

        ${hasDiff ? `
        <hr class="divider">
        <div class="diff-wrap">
            <div class="diff-col">
                <label>📄 Data Sebelumnya (Lama)</label>
                ${fmtJson(d.data_lama)}
            </div>
            <div class="diff-col">
                <label>✅ Data Sesudahnya (Baru)</label>
                ${fmtJson(d.data_baru)}
            </div>
        </div>
        ` : ''}
    `;

    document.getElementById('detailModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}

function closeModal() {
    document.getElementById('detailModal').classList.remove('show');
    document.body.style.overflow = '';
}

// Tutup modal klik di luar
document.getElementById('detailModal').addEventListener('click', function (e) {
    if (e.target === this) closeModal();
});

// Tutup modal Escape
document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') closeModal();
});

// ── Sidebar ────────────────────────────────────────────────────
const sidebar      = document.getElementById('sidebar');
const mainWrapper  = document.getElementById('mainWrapper');
const hamburgerBtn = document.getElementById('hamburgerBtn');
const overlay      = document.getElementById('overlay');

function isMobile() { return window.innerWidth <= 960; }
function openSidebar()  {
    sidebar.classList.add('open');
    hamburgerBtn.classList.add('active');
    if (!isMobile()) mainWrapper.classList.add('pushed');
    else overlay.classList.add('show');
}
function closeSidebar() {
    sidebar.classList.remove('open');
    hamburgerBtn.classList.remove('active');
    mainWrapper.classList.remove('pushed');
    overlay.classList.remove('show');
}
function toggleSidebar() { sidebar.classList.contains('open') ? closeSidebar() : openSidebar(); }
function closeMobileSidebar() { closeSidebar(); }
window.addEventListener('resize', () => { if (isMobile()) mainWrapper.classList.remove('pushed'); });

// ── Live Clock ────────────────────────────────────────────────
function updateClock() {
    const el = document.getElementById('live-clock');
    if (el) el.textContent = new Date().toLocaleTimeString('id-ID', {
        hour: '2-digit', minute: '2-digit', second: '2-digit'
    }) + ' WIB';
}
setInterval(updateClock, 1000);
updateClock();

// ── Per page ──────────────────────────────────────────────────
function changePerPage(val) {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', val);
    url.searchParams.set('page', 1);
    window.location.href = url.toString();
}

function cetakPDF() {
    document.getElementById('printChooserModal').classList.add('show');
    document.body.style.overflow = 'hidden';
}
function closePrintModal() {
    document.getElementById('printChooserModal').classList.remove('show');
    document.body.style.overflow = '';
}
function selectPrintType(el) {
    document.querySelectorAll('.pm-option').forEach(o => o.classList.remove('active'));
    el.classList.add('active');
}
function doPrintPreview() {
    const active = document.querySelector('.pm-option.active');
    if (!active) { alert('Pilih jenis laporan terlebih dahulu.'); return; }
    const type   = active.dataset.type;
    const dari   = document.getElementById('pm-dari').value;
    const sampai = document.getElementById('pm-sampai').value;
    const tahun  = document.getElementById('pm-tahun').value;
    const params = new URLSearchParams({ type, dari, sampai, tahun });
    window.open('print_report.php?' + params.toString(), '_blank');
    closePrintModal();
}
document.getElementById('printChooserModal').addEventListener('click', function(e) {
    if (e.target === this) closePrintModal();
    
});
</script>
</body>
</html>