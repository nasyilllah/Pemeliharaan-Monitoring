<?php
// ================================================================
// SUPER ADMIN — Log Login
// Sistem Pemeliharaan & Monitoring IT
// ================================================================
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'Super Admin') {
    header("Location: login.php");
    exit;
}

$conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");
if (!$conn) die("Koneksi database gagal: " . mysqli_connect_error());
mysqli_set_charset($conn, "utf8mb4");

// ── Helpers ───────────────────────────────────────────────────
function esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES); }

function time_ago($ts) {
    if (!$ts) return '<span class="text-muted">—</span>';
    $diff = time() - strtotime($ts);
    if ($diff < 60)    return $diff . 'd lalu';
    if ($diff < 3600)  return floor($diff/60) . 'm lalu';
    if ($diff < 86400) return floor($diff/3600) . 'j lalu';
    return date('d/m/y H:i', strtotime($ts));
}

function parse_browser($ua) {
    if (!$ua) return '—';
    if (stripos($ua, 'Edg') !== false)    return 'Edge';
    if (stripos($ua, 'Chrome') !== false) return 'Chrome';
    if (stripos($ua, 'Firefox') !== false)return 'Firefox';
    if (stripos($ua, 'Safari') !== false) return 'Safari';
    if (stripos($ua, 'Opera') !== false)  return 'Opera';
    return 'Browser Lain';
}

function parse_os($ua) {
    if (!$ua) return '—';
    if (stripos($ua, 'Windows NT 10') !== false) return 'Windows 10/11';
    if (stripos($ua, 'Windows NT 6')  !== false) return 'Windows 7/8';
    if (stripos($ua, 'Android')       !== false) return 'Android';
    if (stripos($ua, 'iPhone')        !== false) return 'iOS';
    if (stripos($ua, 'Mac OS')        !== false) return 'macOS';
    if (stripos($ua, 'Linux')         !== false) return 'Linux';
    return 'OS Lain';
}

// ── Notif sidebar ─────────────────────────────────────────────
$notif_unread = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM notifications WHERE to_role='Super Admin' AND is_read=0"))[0];
$jadwal_dekat = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"))[0];
$stok_kritis  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang WHERE stok<=1"))[0];
$total_audit  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM audit_log"))[0];
$logins_today = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE() AND status='success'"))[0];

// ── Statistik ringkas ─────────────────────────────────────────
$total_log     = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log"))[0];
$total_success = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE status='success'"))[0];
$total_failed  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE status='failed'"))[0];
$total_logout  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE status='logout'"))[0];
$total_today   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE()"))[0];

// ── FILTER & SEARCH ───────────────────────────────────────────
$filter_status = trim($_GET['filter_status'] ?? '');
$filter_role   = trim($_GET['filter_role'] ?? '');
$filter_tgl    = trim($_GET['filter_tgl'] ?? '');
$q             = trim($_GET['q'] ?? '');

$where_parts = [];
if ($filter_status !== '') $where_parts[] = "status='".mysqli_real_escape_string($conn,$filter_status)."'";
if ($filter_role   !== '') $where_parts[] = "role='".mysqli_real_escape_string($conn,$filter_role)."'";
if ($filter_tgl    !== '') $where_parts[] = "DATE(login_at)='".mysqli_real_escape_string($conn,$filter_tgl)."'";
if ($q             !== '') $where_parts[] = "(username LIKE '%".mysqli_real_escape_string($conn,$q)."%' OR ip_address LIKE '%".mysqli_real_escape_string($conn,$q)."%' OR role LIKE '%".mysqli_real_escape_string($conn,$q)."%')";
$where_sql = $where_parts ? 'WHERE '.implode(' AND ', $where_parts) : '';

// ── PAGINATION ────────────────────────────────────────────────
$per_page    = 20;
$page        = max(1, (int)($_GET['page'] ?? 1));
$total_rows  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log $where_sql"))[0];
$total_pages = max(1, ceil($total_rows / $per_page));
$offset      = ($page - 1) * $per_page;

$log_rows = mysqli_query($conn, "SELECT * FROM login_log $where_sql ORDER BY login_at DESC LIMIT $per_page OFFSET $offset");

// ── Ambil daftar role untuk filter ───────────────────────────
$roles_q = mysqli_query($conn,"SELECT DISTINCT role FROM users ORDER BY role ASC");
$roles_list = [];
while ($r = mysqli_fetch_assoc($roles_q)) $roles_list[] = $r['role'];

// ── Data chart harian (7 hari terakhir) ───────────────────────
$chart_data = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $label = date('d/m', strtotime("-$i days"));
    $s = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)='$d' AND status='success'"))[0];
    $f = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)='$d' AND status='failed'"))[0];
    $chart_data[] = ['label'=>$label,'success'=>$s,'failed'=>$f];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Log Login — Super Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
    --bg-base:#f0f4f8;--bg-surface:#ffffff;--bg-raised:#f8fafc;--bg-overlay:#eef2f7;
    --border:#e2e8f0;--border-soft:#edf2f7;
    --text-1:#1a202c;--text-2:#4a5568;--text-3:#718096;--text-4:#a0aec0;
    --grad-blue:linear-gradient(135deg,#3b82f6 0%,#60a5fa 100%);
    --grad-green:linear-gradient(135deg,#10b981 0%,#34d399 100%);
    --grad-amber:linear-gradient(135deg,#f59e0b 0%,#fbbf24 100%);
    --grad-rose:linear-gradient(135deg,#f43f5e 0%,#fb7185 100%);
    --grad-violet:linear-gradient(135deg,#8b5cf6 0%,#a78bfa 100%);
    --grad-teal:linear-gradient(135deg,#0ea5e9 0%,#38bdf8 100%);
    --sidebar-w:260px;--header-h:64px;--radius:10px;--radius-lg:14px;
    --shadow-sm:0 1px 3px rgba(0,0,0,0.08);--shadow:0 4px 16px rgba(0,0,0,0.10);--shadow-lg:0 12px 32px rgba(0,0,0,0.15);
}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg-base);color:var(--text-1);min-height:100vh;font-size:13.5px;line-height:1.55}
.overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:290;backdrop-filter:blur(2px)}
.overlay.show{display:block}

/* ── SIDEBAR ── */
.sidebar{width:var(--sidebar-w);background:var(--bg-surface);border-right:1px solid var(--border);min-height:100vh;position:fixed;top:0;left:0;bottom:0;display:flex;flex-direction:column;z-index:300;box-shadow:4px 0 24px rgba(0,0,0,0.08);transition:transform .3s cubic-bezier(.4,0,.2,1);transform:translateX(calc(-1 * var(--sidebar-w)))}
.sidebar.open{transform:translateX(0)}
.sb-logo-area{padding:18px 20px 14px;border-bottom:1px solid var(--border);background:linear-gradient(135deg,#1d4ed8 0%,#3b82f6 100%);flex-shrink:0}
.sb-logo{display:flex;align-items:center;gap:12px}
.sb-logo-mark{width:42px;height:42px;background:rgba(255,255,255,0.2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;color:#fff;border:2px solid rgba(255,255,255,0.35);flex-shrink:0}
.sb-app-name{font-weight:700;font-size:14px;color:#fff}
.sb-app-sub{font-size:11px;color:rgba(255,255,255,0.7);margin-top:2px}
.sb-user{margin:14px 14px 0;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #bfdbfe;border-radius:var(--radius);padding:11px 13px;display:flex;align-items:center;gap:10px}
.sb-avatar{width:36px;height:36px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;color:#fff;flex-shrink:0}
.sb-uname{font-weight:700;font-size:13px;color:#1e40af}
.sb-urole{font-size:10.5px;color:#3b82f6;font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-top:1px}
.sb-nav{padding:14px 12px;flex:1;overflow-y:auto}
.sb-section-label{font-size:9.5px;font-weight:700;color:var(--text-4);letter-spacing:.12em;text-transform:uppercase;padding:0 8px;margin:14px 0 5px}
.sb-section-label:first-child{margin-top:0}
.nav-item{display:flex;align-items:center;gap:10px;padding:9px 11px;border-radius:8px;color:var(--text-2);text-decoration:none;font-size:13px;font-weight:500;transition:all .15s;margin-bottom:2px;border:1px solid transparent}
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
.role-chip{background:linear-gradient(135deg,#eff6ff,#dbeafe);color:#1d4ed8;border:1px solid #93c5fd;padding:6px 13px;border-radius:20px;font-size:11px;font-weight:700;letter-spacing:.07em;text-transform:uppercase}
.notif-chip{position:relative;width:38px;height:38px;border-radius:50%;background:var(--bg-raised);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;cursor:pointer;transition:background .15s;text-decoration:none;flex-shrink:0}
.notif-chip:hover{background:#eff6ff;border-color:#93c5fd}
.notif-chip svg{width:17px;height:17px;color:var(--text-2)}
.notif-dot{position:absolute;top:5px;right:5px;width:8px;height:8px;background:#f43f5e;border-radius:50%;border:2px solid var(--bg-surface)}

/* ── CONTENT ── */
.content{padding:24px 28px;flex:1}
.section-hd{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:22px;flex-wrap:wrap;gap:10px}
.section-title{font-size:20px;font-weight:800;color:var(--text-1);letter-spacing:-.02em}
.section-sub{font-size:12.5px;color:var(--text-3);margin-top:3px}

/* ── STAT CARDS ── */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:22px}
.stat-card{border-radius:var(--radius-lg);padding:18px 20px;position:relative;overflow:hidden;color:#fff;box-shadow:var(--shadow);transition:transform .2s,box-shadow .2s;cursor:default}
.stat-card:hover{transform:translateY(-3px);box-shadow:var(--shadow-lg)}
.stat-card::after{content:'';position:absolute;top:-25px;right:-25px;width:90px;height:90px;border-radius:50%;background:rgba(255,255,255,0.12);pointer-events:none}
.sc-icon{font-size:22px;margin-bottom:10px;position:relative;z-index:1}
.sc-value{font-size:30px;font-weight:800;line-height:1;letter-spacing:-.02em;position:relative;z-index:1}
.sc-label{font-size:10.5px;font-weight:700;opacity:.85;margin-top:4px;text-transform:uppercase;letter-spacing:.08em;position:relative;z-index:1}
.sc-blue  {background:var(--grad-blue)}
.sc-green {background:var(--grad-green)}
.sc-rose  {background:var(--grad-rose)}
.sc-amber {background:var(--grad-amber)}
.sc-violet{background:var(--grad-violet)}

/* ── CARD ── */
.card{background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);margin-bottom:18px;overflow:hidden;box-shadow:var(--shadow-sm)}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:15px 20px;border-bottom:1.5px solid #93c5fd;flex-wrap:wrap;gap:8px;background:#dbeafe;}
.card-title{font-weight:700;font-size:13.5px;color:#1e3a6e;display:flex;align-items:center;gap:8px;}
/* ── CHART ── */
.chart-wrap{padding:20px 24px 16px}
.chart-bars{display:flex;align-items:flex-end;gap:8px;height:120px;padding-bottom:8px;border-bottom:2px solid var(--border)}
.chart-col{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px;justify-content:flex-end;height:100%}
.chart-bar-group{display:flex;gap:3px;align-items:flex-end;justify-content:center;width:100%}
.chart-bar{border-radius:4px 4px 0 0;transition:opacity .15s;min-height:3px;flex:1}
.chart-bar:hover{opacity:.8}
.chart-bar.success{background:linear-gradient(to top,#10b981,#34d399)}
.chart-bar.failed{background:linear-gradient(to top,#f43f5e,#fb7185)}
.chart-label{font-size:10px;color:#1a202c;font-weight:600;margin-top:6px}
.chart-legend{display:flex;gap:16px;margin-top:12px;font-size:12px}
.legend-dot{width:10px;height:10px;border-radius:3px;display:inline-block;margin-right:5px;vertical-align:middle}

/* ── FILTER BAR ── */
.filter-section{padding:14px 20px;border-bottom:1px solid var(--border);background:var(--bg-raised)}
.filter-row{display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end}
.search-wrap{position:relative;flex:1;min-width:180px}
.search-wrap svg{position:absolute;left:10px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:var(--text-4)}
.search-wrap input{padding-left:34px}
.form-control{padding:8px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:#fff;transition:border-color .15s;outline:none;width:100%}
.form-control:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.12)}
select.form-control{cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%23718096'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 8px center;background-size:14px;padding-right:30px}

/* ── BUTTON ── */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;border:1px solid transparent;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;transition:all .15s;white-space:nowrap;font-family:inherit;line-height:1}
.btn svg{width:14px;height:14px}
.btn-primary{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-color:#1d4ed8;box-shadow:0 2px 8px rgba(59,130,246,0.35)}
.btn-primary:hover{background:linear-gradient(135deg,#1e40af,#2563eb)}
.btn-secondary{background:#fff;color:var(--text-2);border-color:var(--border)}
.btn-secondary:hover{background:#f0f7ff;color:#1d4ed8;border-color:#93c5fd}
.btn-danger{background:#fff1f2;color:#e11d48;border-color:#fecdd3}
.btn-danger:hover{background:#ffe4e6}
.btn-sm{padding:7px 14px;font-size:12.5px}
.btn-xs{padding:5px 10px;font-size:11.5px;border-radius:6px}

/* ── TABLE ── */
table{width:100%;border-collapse:collapse;font-size:13px;border:1px solid #bfdbfe;}
thead th{background:#eff6ff;color:#1e40af;font-size:10.5px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;padding:11px 14px;border-bottom:1.5px solid #93c5fd;border-right:1px solid #bfdbfe;text-align:left;white-space:nowrap;}
thead th:last-child{border-right:none;}
tbody tr{border-bottom:1px solid #bfdbfe;transition:background .12s;}
tbody tr:last-child{border-bottom:none;}
tbody tr:hover{background:#eff6ff;}
tbody tr:hover td{color:#1e40af;}
tbody td{padding:10px 14px;vertical-align:middle;border-right:1px solid #bfdbfe;transition:color .12s;}
tbody td:last-child{border-right:none;}
.text-muted{color:var(--text-3);font-size:12px;}

/* ── BADGE ── */
.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:600;white-space:nowrap;border:1px solid transparent}
.badge-green {background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-rose  {background:#ffe4e6;color:#9f1239;border-color:#fda4af}
.badge-amber {background:#fef3c7;color:#92400e;border-color:#fcd34d}
.badge-blue  {background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}
.badge-gray  {background:#f1f5f9;color:var(--text-2);border-color:var(--border)}
.badge-violet{background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}
.badge-super {background:#fdf4ff;color:#7e22ce;border-color:#e9d5ff}

/* ── PAGINATION ── */
.pagination{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:14px}
.page-btn{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:34px;padding:0 8px;border-radius:8px;border:1px solid var(--border);font-size:12.5px;font-weight:600;color:var(--text-2);background:#fff;text-decoration:none;transition:all .15s}
.page-btn:hover{background:#eff6ff;color:#1d4ed8;border-color:#93c5fd}
.page-btn.active{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-color:#1d4ed8}
.page-btn.disabled{opacity:.4;pointer-events:none}

/* ── ALERT ── */
.alert{padding:12px 16px;border-radius:var(--radius);font-size:13px;font-weight:500;display:flex;align-items:center;gap:10px;margin-bottom:18px;border:1px solid transparent}
.alert-info{background:#dbeafe;color:#1e40af;border-color:#93c5fd}
.alert-warning{background:#fef3c7;color:#92400e;border-color:#fcd34d}

/* ── DEVICE ICON ── */
.device-chip{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;color:var(--text-2);background:var(--bg-raised);border:1px solid var(--border);padding:3px 9px;border-radius:20px;white-space:nowrap}

/* ── EMPTY ── */
.empty-state{text-align:center;padding:48px;color:var(--text-4)}
.empty-state .es-icon{font-size:40px;margin-bottom:12px}
.empty-state .es-text{font-size:14px;font-weight:600;color:var(--text-3)}
.empty-state .es-sub{font-size:12px;margin-top:4px}

/* ── TOOLTIP (UA) ── */
.ua-cell{max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;cursor:help;color:var(--text-3);font-size:11.5px}

/* ── RESPONSIVE ── */
@media(max-width:960px){
    .main-wrapper.pushed{margin-left:0}
    .content{padding:16px}
    .topbar{padding:0 16px}
    .role-chip,.clock-chip{display:none}
    .stats-grid{grid-template-columns:1fr 1fr}
}
@media(max-width:600px){
    .stats-grid{grid-template-columns:1fr 1fr}
}
::-webkit-scrollbar{width:5px;height:5px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}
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
        <div class="sb-user" style="margin-top:14px">
            <div class="sb-avatar"><?= strtoupper(substr($_SESSION['username'],0,2)) ?></div>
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
        <a class="nav-item active" href="superadmin_loginlog.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/></svg>
            Log Login
            <?php if($logins_today > 0): ?><span class="nav-badge"><?= $logins_today ?></span><?php endif; ?>
        </a>
        <a class="nav-item" href="superadmin_audit.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
            Audit Trail
            <?php if($total_audit > 0): ?><span class="nav-badge"><?= $total_audit ?></span><?php endif; ?>
        </a>

        <div class="sb-section-label">Manajemen</div>
        <a class="nav-item" href="superadmin_users.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            Manajemen User
        </a>
        <a class="nav-item" href="superadmin_jadwal.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            Jadwal Maintenance
            <?php if($jadwal_dekat > 0): ?><span class="nav-badge"><?= $jadwal_dekat ?></span><?php endif; ?>
        </a>
        <a class="nav-item" href="superadmin_barang.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            Data Barang
            <?php if($stok_kritis > 0): ?><span class="nav-badge"><?= $stok_kritis ?></span><?php endif; ?>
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
                <div class="topbar-title">🔐 Log Login</div>
                <div class="topbar-sub"><?= date('l, d F Y') ?> — Riwayat Aktivitas Login Pengguna</div>
            </div>
        </div>
        <div class="topbar-right">
            <div class="clock-chip" id="live-clock"></div>
            <a class="notif-chip" href="superadmin_dashboard.php">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                <?php if($notif_unread > 0): ?><span class="notif-dot"></span><?php endif; ?>
            </a>
            <div class="role-chip">▲ SUPER ADMIN</div>
        </div>
    </header>

    <main class="content">

        <!-- SECTION HEADER -->
        <div class="section-hd">
            <div>
                <div class="section-title">Log Login</div>
                <div class="section-sub">Pantau seluruh aktivitas login, logout, dan percobaan gagal semua pengguna</div>
            </div>
            <a href="superadmin_dashboard.php" class="btn btn-secondary btn-sm">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Kembali
            </a>
        </div>

        <!-- STAT CARDS -->
        <div class="stats-grid">
            <div class="stat-card sc-blue">
                <div class="sc-icon">📋</div>
                <div class="sc-value"><?= number_format($total_log) ?></div>
                <div class="sc-label">Total Log</div>
            </div>
            <div class="stat-card sc-green">
                <div class="sc-icon">✅</div>
                <div class="sc-value"><?= number_format($total_success) ?></div>
                <div class="sc-label">Login Berhasil</div>
            </div>
            <div class="stat-card sc-rose">
                <div class="sc-icon">❌</div>
                <div class="sc-value"><?= number_format($total_failed) ?></div>
                <div class="sc-label">Login Gagal</div>
            </div>
            <div class="stat-card sc-amber">
                <div class="sc-icon">🚪</div>
                <div class="sc-value"><?= number_format($total_logout) ?></div>
                <div class="sc-label">Logout</div>
            </div>
            <div class="stat-card sc-violet">
                <div class="sc-icon">📅</div>
                <div class="sc-value"><?= number_format($total_today) ?></div>
                <div class="sc-label">Hari Ini</div>
            </div>
        </div>

        <!-- CHART AKTIVITAS 7 HARI -->
        <div class="card" style="margin-bottom:18px">
            <div class="card-header">
                <div class="card-title">
                    📊 Aktivitas Login 7 Hari Terakhir
                </div>
                <div class="chart-legend">
                    <span><span class="legend-dot" style="background:#10b981"></span>Berhasil</span>
                    <span><span class="legend-dot" style="background:#f43f5e"></span>Gagal</span>
                </div>
            </div>
            <div class="chart-wrap">
                <?php
                $max_val = 1;
                foreach ($chart_data as $cd) {
                    $max_val = max($max_val, $cd['success'] + $cd['failed']);
                }
                ?>
                <div class="chart-bars">
                    <?php foreach ($chart_data as $cd): ?>
                    <div class="chart-col">
                        <div class="chart-bar-group" style="height:<?= $max_val > 0 ? round((($cd['success']+$cd['failed'])/$max_val)*100) : 0 ?>px;width:100%;">
                            <?php if ($cd['success'] > 0): ?>
                            <div class="chart-bar success" title="Berhasil: <?= $cd['success'] ?>"
                                 style="height:<?= $max_val > 0 ? round(($cd['success']/$max_val)*100) : 0 ?>%;"></div>
                            <?php endif; ?>
                            <?php if ($cd['failed'] > 0): ?>
                            <div class="chart-bar failed" title="Gagal: <?= $cd['failed'] ?>"
                                 style="height:<?= $max_val > 0 ? round(($cd['failed']/$max_val)*100) : 0 ?>%;"></div>
                            <?php endif; ?>
                            <?php if ($cd['success'] == 0 && $cd['failed'] == 0): ?>
                            <div style="width:100%;height:3px;background:var(--border);border-radius:4px 4px 0 0"></div>
                            <?php endif; ?>
                        </div>
                        <div class="chart-label"><?= $cd['label'] ?></div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div style="display:flex;justify-content:space-between;margin-top:10px;font-size:11.5px;color:#1a202c">
                    <span>Data 7 hari terakhir</span>
                    <span>Total aktivitas: <?= array_sum(array_column($chart_data,'success')) + array_sum(array_column($chart_data,'failed')) ?></span>
                </div>
            </div>
        </div>

        <!-- TABEL LOG -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">🔍 Riwayat Log Login</div>
                <span style="font-size:12px;color:var(--text-3)"><?= number_format($total_rows) ?> data ditemukan</span>
            </div>

            <!-- FILTER -->
<div style="padding:14px 20px;border-bottom:1px solid var(--border);background:var(--bg-raised);">
    <form method="GET" action="superadmin_loginlog.php">
        <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
            <div style="position:relative;flex:1;min-width:200px;">
                <svg style="position:absolute;left:10px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:#a0aec0;pointer-events:none;" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
                <input type="text" name="q"
                    style="width:100%;padding:8px 12px 8px 34px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:#fff;outline:none;"
                    placeholder="Cari username atau IP address..."
                    value="<?= esc($q) ?>">
            </div>
            <select name="filter_status"
                style="padding:8px 30px 8px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:#fff;outline:none;cursor:pointer;min-width:150px;">
                <option value="">Semua Status</option>
                <option value="success" <?= $filter_status==='success' ? 'selected':'' ?>>✅ Berhasil</option>
                <option value="failed"  <?= $filter_status==='failed'  ? 'selected':'' ?>>❌ Gagal</option>
                <option value="logout"  <?= $filter_status==='logout'  ? 'selected':'' ?>>🚪 Logout</option>
            </select>
            <select name="filter_role"
                style="padding:8px 30px 8px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:#fff;outline:none;cursor:pointer;min-width:150px;">
                <option value="">Semua Role</option>
                <?php foreach($roles_list as $rl): ?>
                <option value="<?= esc($rl) ?>" <?= $filter_role===$rl ? 'selected':'' ?>><?= esc($rl) ?></option>
                <?php endforeach; ?>
            </select>
            <input type="date" name="filter_tgl"
                style="padding:8px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:#fff;outline:none;min-width:150px;"
                value="<?= esc($filter_tgl) ?>">
            <button type="submit"
                style="display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;border:none;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;white-space:nowrap;">
                🔍 Filter
            </button>
            <?php if ($q || $filter_status || $filter_role || $filter_tgl): ?>
            <a href="superadmin_loginlog.php"
                style="display:inline-flex;align-items:center;gap:6px;padding:8px 14px;border-radius:8px;border:1px solid var(--border);font-size:13px;font-weight:600;text-decoration:none;color:var(--text-2);background:#fff;white-space:nowrap;">
                ✕ Reset
            </a>
            <?php endif; ?>
        </div>
    </form>
</div>

            <!-- TABLE -->
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Username</th>
                            <th>Role</th>
                            <th>IP Address</th>
                            <th>Browser / OS</th>
                            <th>Status</th>
                            <th>Waktu Login</th>
                            <th>Waktu Relatif</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $no  = $offset + 1;
                    $cnt = 0;
                    while ($r = mysqli_fetch_assoc($log_rows)):
                        $cnt++;
                        $is_failed = $r['status'] === 'failed';
                        $is_logout = $r['status'] === 'logout';
                        $browser   = parse_browser($r['user_agent']);
                        $os        = parse_os($r['user_agent']);

                        // Badge status
                        if ($r['status'] === 'success') { $sb = 'badge-green'; $sl = '✅ Berhasil'; }
                        elseif ($r['status'] === 'failed') { $sb = 'badge-rose'; $sl = '❌ Gagal'; }
                        else { $sb = 'badge-amber'; $sl = '🚪 Logout'; }

                        // Badge role
                        $rb = 'badge-gray';
                        if (stripos($r['role'],'super') !== false) $rb = 'badge-super';
                        elseif (stripos($r['role'],'admin') !== false) $rb = 'badge-violet';
                        elseif (stripos($r['role'],'staff') !== false) $rb = 'badge-blue';

                        $row_bg = $is_failed ? 'background:#fff5f5' : '';
                    ?>
                    <tr style="<?= $row_bg ?>">
                        <td class="text-muted"><?= $no++ ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:8px">
                                <div style="width:30px;height:30px;border-radius:50%;background:linear-gradient(135deg,#1d4ed8,#3b82f6);display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;color:#fff;flex-shrink:0">
                                    <?= strtoupper(substr($r['username'],0,2)) ?>
                                </div>
                                <span style="font-weight:600;font-size:13px"><?= esc($r['username']) ?></span>
                            </div>
                        </td>
                        <td><span class="badge <?= $rb ?>"><?= esc($r['role']) ?></span></td>
                        <td>
                            <code style="font-size:12px;background:var(--bg-raised);padding:2px 7px;border-radius:5px;border:1px solid var(--border);color:var(--text-2)">
                                <?= esc($r['ip_address'] ?? '—') ?>
                            </code>
                        </td>
                        <td>
                            <div class="device-chip" title="<?= esc($r['user_agent'] ?? '') ?>">
                                <?php
                                $browser_icon = ['Edge'=>'🌐','Chrome'=>'🟡','Firefox'=>'🦊','Safari'=>'🧭','Opera'=>'🎭'];
                                $os_icon      = ['Windows 10/11'=>'🪟','Windows 7/8'=>'🪟','Android'=>'🤖','iOS'=>'🍎','macOS'=>'🍎','Linux'=>'🐧'];
                                echo ($browser_icon[$browser] ?? '🌐') . ' ' . $browser . ' / ' . ($os_icon[$os] ?? '💻') . ' ' . $os;
                                ?>
                            </div>
                        </td>
                        <td><span class="badge <?= $sb ?>"><?= $sl ?></span></td>
                        <td style="white-space:nowrap;font-size:12.5px">
                            <?= date('d M Y', strtotime($r['login_at'])) ?>
                            <div class="text-muted"><?= date('H:i:s', strtotime($r['login_at'])) ?></div>
                        </td>
                        <td class="text-muted" style="font-size:12px;white-space:nowrap"><?= time_ago($r['login_at']) ?></td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if ($cnt === 0): ?>
                    <tr>
                        <td colspan="8">
                            <div class="empty-state">
                                <div class="es-icon">📭</div>
                                <div class="es-text">Tidak ada data log ditemukan</div>
                                <div class="es-sub">Coba ubah filter atau kata kunci pencarian</div>
                            </div>
                        </td>
                    </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- PAGINATION -->
            <?php if ($total_pages > 1): ?>
            <div style="padding:14px 20px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px">
                <div style="font-size:12px;color:var(--text-3)">
                    Menampilkan <?= $offset+1 ?>–<?= min($offset+$per_page,$total_rows) ?> dari <?= number_format($total_rows) ?> data
                </div>
                <div class="pagination">
                    <?php
                    $qs = http_build_query(array_filter(['q'=>$q,'filter_status'=>$filter_status,'filter_role'=>$filter_role,'filter_tgl'=>$filter_tgl]));
                    if ($page > 1): ?>
                    <a href="?<?= $qs ?>&page=<?= $page-1 ?>" class="page-btn">‹ Prev</a>
                    <?php endif; ?>
                    <?php for ($p = max(1,$page-2); $p <= min($total_pages,$page+2); $p++): ?>
                    <a href="?<?= $qs ?>&page=<?= $p ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $total_pages): ?>
                    <a href="?<?= $qs ?>&page=<?= $page+1 ?>" class="page-btn">Next ›</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- INFO CATATAN -->
        <div class="alert alert-info">
            💡 <strong>Informasi:</strong> Log login dicatat otomatis setiap kali ada aktivitas login, logout, atau percobaan gagal dari semua pengguna. Baris berwarna merah menandakan percobaan login gagal.
        </div>

    </main>
</div>

<script>
// ── Sidebar ────────────────────────────────────────────────────
const sidebar      = document.getElementById('sidebar');
const mainWrapper  = document.getElementById('mainWrapper');
const hamburgerBtn = document.getElementById('hamburgerBtn');
const overlay      = document.getElementById('overlay');
function isMobile() { return window.innerWidth <= 960; }
function openSidebar()  { sidebar.classList.add('open'); hamburgerBtn.classList.add('active'); if (!isMobile()) mainWrapper.classList.add('pushed'); else overlay.classList.add('show'); }
function closeSidebar() { sidebar.classList.remove('open'); hamburgerBtn.classList.remove('active'); mainWrapper.classList.remove('pushed'); overlay.classList.remove('show'); }
function toggleSidebar()     { sidebar.classList.contains('open') ? closeSidebar() : openSidebar(); }
function closeMobileSidebar(){ closeSidebar(); }
window.addEventListener('resize', () => { if (isMobile()) mainWrapper.classList.remove('pushed'); });

// ── Clock ──────────────────────────────────────────────────────
function updateClock() {
    const el = document.getElementById('live-clock');
    if (el) el.textContent = new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit',second:'2-digit'}) + ' WIB';
}
setInterval(updateClock, 1000);
updateClock();

// ── Auto-dismiss sukses ────────────────────────────────────────
window.addEventListener('load', () => {
    document.querySelectorAll('.alert-success').forEach(el => {
        setTimeout(() => {
            el.style.transition = 'opacity .5s,transform .5s';
            el.style.opacity = '0';
            setTimeout(() => el.remove(), 500);
        }, 4000);
    });
});
</script>
</body>
</html>