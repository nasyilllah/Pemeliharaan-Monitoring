<?php
// ================================================================
// SUPER ADMIN DASHBOARD — Overview Page
// Sistem Pemeliharaan & Monitoring IT
// ================================================================
session_start();

// ── Restore: Kembali ke sesi Super Admin — HARUS di atas cek role! ──
if (isset($_GET['kembali_sa']) && isset($_SESSION['sa_backup_username'])) {
    $_SESSION['username'] = $_SESSION['sa_backup_username'];
    $_SESSION['role']     = $_SESSION['sa_backup_role'];
    $_SESSION['id_user']  = $_SESSION['sa_backup_id'];
    unset($_SESSION['sa_backup_username'], $_SESSION['sa_backup_role'], $_SESSION['sa_backup_id']);
    header("Location: superadmin_dashboard.php");
    exit;
}

// Baru setelah restore, baru cek role
if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'Super Admin') {
    header("Location: login.php");
    exit;
}

// ── Bypass: Super Admin masuk ke dashboard lain tanpa login ulang ──
// Akses Cepat TETAP BISA masuk walaupun akun Admin/Staff sudah dinonaktifkan.
// Akun aktif diprioritaskan; kalau tidak ada yang aktif, akun nonaktif tetap dipakai.
if (isset($_GET['akses']) && in_array($_GET['akses'], ['admin','staff'])) {
    $target_role = $_GET['akses'] === 'admin' ? 'Admin' : 'Staff';
    $tmp_conn = mysqli_connect("localhost","root","","pemeliharaan_monitoring");
    if ($tmp_conn) {
        mysqli_set_charset($tmp_conn,"utf8mb4");
        $tr = mysqli_real_escape_string($tmp_conn, $target_role);
        $row = mysqli_fetch_assoc(mysqli_query($tmp_conn,"SELECT * FROM users WHERE role='$tr' ORDER BY is_active DESC, id_user ASC LIMIT 1"));
        if ($row) {
            $_SESSION['sa_backup_username'] = $_SESSION['username'];
            $_SESSION['sa_backup_role']     = $_SESSION['role'];
            $_SESSION['sa_backup_id']       = $_SESSION['id_user'] ?? 0;
            $_SESSION['username'] = $row['username'];
            $_SESSION['role']     = $target_role;
            $_SESSION['id_user']  = $row['id_user'];
            $target_page = $_GET['akses'] === 'admin' ? 'dashboard_admin.php' : 'dashboard_staff.php';
            header("Location: $target_page");
            exit;
        }
        mysqli_close($tmp_conn);
    }
}

$conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");
if (!$conn) die("Koneksi database gagal: " . mysqli_connect_error());
mysqli_set_charset($conn, "utf8mb4");

// ── Pastikan kolom status login_log mendukung 'logout' ────────
// ALTER ini aman dijalankan berulang; MySQL cukup update enum
@mysqli_query($conn,
    "ALTER TABLE `login_log`
     MODIFY COLUMN `status` ENUM('success','failed','logout') NOT NULL DEFAULT 'success'"
);

// ── Pastikan kolom tambahan ada ───────────────────────────────
@mysqli_query($conn, "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `last_login` TIMESTAMP NULL DEFAULT NULL");
@mysqli_query($conn, "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `is_active` TINYINT(1) NOT NULL DEFAULT 1");
@mysqli_query($conn, "ALTER TABLE `jadwal_maintenance` ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP");
@mysqli_query($conn, "ALTER TABLE `jadwal_maintenance` ADD COLUMN IF NOT EXISTS `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
@mysqli_query($conn, "ALTER TABLE `barang` ADD COLUMN IF NOT EXISTS `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
@mysqli_query($conn, "ALTER TABLE `barang` ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP");

// ── Handler: tandai semua notif dibaca ───────────────────────
if (isset($_GET['mark_read'])) {
    mysqli_query($conn, "UPDATE notifications SET is_read=1 WHERE to_role='Super Admin' AND is_read=0");
    header('Content-Type: application/json');
    echo json_encode(['ok' => true]);
    exit;
}

// ═══════════════════════════════════════════════════════════════
// AUTO-NOTIF — logika deduplikasi:
//   Notif System hanya disisipkan jika belum ada notif UNREAD
//   dengan modul+id_target+tipe yang sama (bukan per hari).
//   Ini mencegah penumpukan notif saat dashboard di-refresh.
// ═══════════════════════════════════════════════════════════════

// ── Reset notif System lama yang formatnya salah (jalankan sekali per sesi) ──
if (!isset($_SESSION['notif_sa_reset'])) {
    // Hapus semua notif System SA lama — biarkan generate ulang fresh
    @mysqli_query($conn, "DELETE FROM notifications WHERE from_role='System' AND to_role='Super Admin'");
    $_SESSION['notif_sa_reset'] = true;
}

// ── Hapus duplikat — simpan hanya terbaru per modul+id_target+judul ─────────
@mysqli_query($conn,
    "DELETE n1 FROM notifications n1
     INNER JOIN notifications n2
     ON n1.modul = n2.modul
        AND n1.id_target = n2.id_target
        AND n1.judul = n2.judul
        AND n1.to_role = 'Super Admin'
        AND n2.to_role = 'Super Admin'
        AND n1.from_role = 'System'
        AND n2.from_role = 'System'
        AND n1.id < n2.id"
);
// ── Hapus notif lama sudah read > 7 hari ─────────────────────────────────────
@mysqli_query($conn,
    "DELETE FROM notifications
     WHERE from_role='System' AND to_role='Super Admin' AND is_read=1
     AND created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)"
);

// ── Auto-notif: stok habis (stok = 0) ────────────────────────
$stok_habis_list = mysqli_query($conn, "SELECT * FROM barang WHERE stok = 0");
while ($sk = mysqli_fetch_assoc($stok_habis_list)) {
    $cek = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COUNT(*) FROM notifications
         WHERE modul='barang' AND id_target={$sk['id_barang']}
         AND from_role='System' AND to_role='Super Admin'
         AND judul LIKE '%Habis%'
         AND (is_read = 0 OR DATE(created_at) = CURDATE())"
    ));
    if ($cek[0] == 0) {
        $nama_b = mysqli_real_escape_string($conn, $sk['nama_barang']);
        mysqli_query($conn,
            "INSERT INTO notifications (from_role, to_role, judul, pesan, modul, id_target)
             VALUES ('System', 'Super Admin',
                     '🚨 Stok Habis: $nama_b',
                     'Stok barang \"$nama_b\" sudah HABIS (0 unit). Segera lakukan pengadaan.',
                     'barang', {$sk['id_barang']})"
        );
    }
}

// ── Auto-notif: stok kritis (stok = 1) ───────────────────────
$stok_kritis_list = mysqli_query($conn, "SELECT * FROM barang WHERE stok = 1");
while ($sk = mysqli_fetch_assoc($stok_kritis_list)) {
    $cek = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COUNT(*) FROM notifications
         WHERE modul='barang' AND id_target={$sk['id_barang']}
         AND from_role='System' AND to_role='Super Admin'
         AND judul LIKE '%Kritis%'
         AND (is_read = 0 OR DATE(created_at) = CURDATE())"
    ));
    if ($cek[0] == 0) {
        $nama_b = mysqli_real_escape_string($conn, $sk['nama_barang']);
        mysqli_query($conn,
            "INSERT INTO notifications (from_role, to_role, judul, pesan, modul, id_target)
             VALUES ('System', 'Super Admin',
                     '⚠️ Stok Kritis: $nama_b',
                     'Stok barang \"$nama_b\" tinggal 1 unit. Segera lakukan pengadaan.',
                     'barang', {$sk['id_barang']})"
        );
    }
}

// ── Auto-notif: jadwal terlewat ───────────────────────────────
$jadwal_lewat = mysqli_query($conn,
    "SELECT * FROM jadwal_maintenance
     WHERE status != 'selesai' AND tanggal_maintenance < CURDATE()"
);
while ($jl = mysqli_fetch_assoc($jadwal_lewat)) {
    $cek = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COUNT(*) FROM notifications
         WHERE modul='jadwal_maintenance' AND id_target={$jl['id_jadwal']}
         AND from_role='System' AND to_role='Super Admin'
         AND judul LIKE '%Terlewat%'
         AND (is_read = 0 OR DATE(created_at) = CURDATE())"
    ));
    if ($cek[0] == 0) {
        $nama_j     = mysqli_real_escape_string($conn, $jl['nama_perangkat']);
        $tgl_j      = date('d/m/Y', strtotime($jl['tanggal_maintenance']));
        $hari_lewat = (int)floor((time() - strtotime($jl['tanggal_maintenance'])) / 86400);
        $info_lewat = $hari_lewat > 0 ? " ($hari_lewat hari yang lalu)" : "";
        mysqli_query($conn,
            "INSERT INTO notifications (from_role, to_role, judul, pesan, modul, id_target)
             VALUES ('System', 'Super Admin',
                     '❌ Jadwal Terlewat: $nama_j',
                     'Jadwal maintenance \"$nama_j\" pada $tgl_j{$info_lewat} belum diselesaikan. Segera tindak lanjuti.',
                     'jadwal_maintenance', {$jl['id_jadwal']})"
        );
    }
}

// ── Auto-notif: jadwal segera (dalam 3 hari ke depan) ─────────
$jadwal_segera = mysqli_query($conn,
    "SELECT * FROM jadwal_maintenance
     WHERE status != 'selesai'
     AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 3 DAY)"
);
while ($js = mysqli_fetch_assoc($jadwal_segera)) {
    $cek = mysqli_fetch_row(mysqli_query($conn,
        "SELECT COUNT(*) FROM notifications
         WHERE modul='jadwal_maintenance' AND id_target={$js['id_jadwal']}
         AND from_role='System' AND to_role='Super Admin'
         AND judul LIKE '%Segera%'
         AND (is_read = 0 OR DATE(created_at) = CURDATE())"
    ));
    if ($cek[0] == 0) {
        $nama_js   = mysqli_real_escape_string($conn, $js['nama_perangkat']);
        $tgl_js    = date('d/m/Y', strtotime($js['tanggal_maintenance']));
        $sisa_hari = (int)ceil((strtotime($js['tanggal_maintenance']) - time()) / 86400);
        $info_sisa = $sisa_hari <= 0 ? "hari ini" : "dalam $sisa_hari hari lagi";
        mysqli_query($conn,
            "INSERT INTO notifications (from_role, to_role, judul, pesan, modul, id_target)
             VALUES ('System', 'Super Admin',
                     '📅 Jadwal Segera: $nama_js',
                     'Jadwal maintenance \"$nama_js\" jatuh tempo pada $tgl_js ($info_sisa). Pastikan sudah dipersiapkan.',
                     'jadwal_maintenance', {$js['id_jadwal']})"
        );
    }
}

// ── Helpers ───────────────────────────────────────────────────
function esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES); }

function catat_audit($conn, $aksi, $modul, $id_target = null, $data_lama = null, $data_baru = null) {
    $username  = mysqli_real_escape_string($conn, $_SESSION['username']);
    $role      = mysqli_real_escape_string($conn, $_SESSION['role']);
    $id_user   = (int)($_SESSION['id_user'] ?? 0);
    $ip        = mysqli_real_escape_string($conn, $_SERVER['REMOTE_ADDR'] ?? '');
    $aksi_e    = mysqli_real_escape_string($conn, $aksi);
    $modul_e   = mysqli_real_escape_string($conn, $modul);
    $lama_val  = $data_lama ? "'".mysqli_real_escape_string($conn, json_encode($data_lama, JSON_UNESCAPED_UNICODE))."'" : 'NULL';
    $baru_val  = $data_baru ? "'".mysqli_real_escape_string($conn, json_encode($data_baru, JSON_UNESCAPED_UNICODE))."'" : 'NULL';
    $id_t      = $id_target ? (int)$id_target : 'NULL';
    mysqli_query($conn, "INSERT INTO audit_log (id_user,username,role,aksi,modul,id_target,data_lama,data_baru,ip_address)
        VALUES ($id_user,'$username','$role','$aksi_e','$modul_e',$id_t,$lama_val,$baru_val,'$ip')");
}

function kirim_notif($conn, $from_role, $to_role, $judul, $pesan, $modul = null, $id_target = null) {
    $fr = mysqli_real_escape_string($conn, $from_role);
    $tr = mysqli_real_escape_string($conn, $to_role);
    $jd = mysqli_real_escape_string($conn, $judul);
    $ps = mysqli_real_escape_string($conn, $pesan);
    $md = $modul ? "'".mysqli_real_escape_string($conn, $modul)."'" : 'NULL';
    $it = $id_target ? (int)$id_target : 'NULL';
    mysqli_query($conn, "INSERT INTO notifications (from_role,to_role,judul,pesan,modul,id_target)
        VALUES ('$fr','$tr','$jd','$ps',$md,$it)");
}

function time_ago($ts) {
    if (!$ts) return '<span class="text-muted">—</span>';
    $diff = time() - strtotime($ts);
    if ($diff < 60)    return $diff . 'd lalu';
    if ($diff < 3600)  return floor($diff/60) . 'm lalu';
    if ($diff < 86400) return floor($diff/3600) . 'j lalu';
    return date('d/m/y H:i', strtotime($ts));
}

function aksi_icon($aksi) {
    if (strpos($aksi,'TAMBAH') !== false) return '➕';
    if (strpos($aksi,'EDIT')   !== false) return '✏️';
    if (strpos($aksi,'HAPUS')  !== false) return '🗑️';
    if (strpos($aksi,'TOGGLE') !== false) return '🔄';
    if (strpos($aksi,'UPDATE') !== false) return '💾';
    if (strpos($aksi,'LOGIN')  !== false) return '🔐';
    if (strpos($aksi,'LOGOUT') !== false) return '🚪';
    return '📋';
}

function fmt_rp($n) { return 'Rp '.number_format((float)$n, 0, ',', '.'); }

// ── Query statistik ───────────────────────────────────────────
$total_users   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM users"))[0];
$total_jadwal  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance"))[0];
$total_selesai = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status='selesai'"))[0];
$total_barang  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang"))[0];

// Login hari ini: hanya hitung status 'success' (bukan failed/logout)
$logins_today  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE() AND status='success'"))[0];
$failed_today  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE() AND status='failed'"))[0];
$total_logins  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE status='success'"))[0];

$jadwal_dekat  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"))[0];
$stok_kritis   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang WHERE stok<=1"))[0];
$total_audit   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM audit_log"))[0];
$notif_unread  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM notifications WHERE to_role='Super Admin' AND is_read=0"))[0];

$rate    = $total_jadwal > 0 ? round($total_selesai / $total_jadwal * 100) : 0;
$pending = $total_jadwal - $total_selesai;

// Chart login 7 hari — hanya status 'success'
$chart_labels = []; $chart_admin = []; $chart_staff = []; $chart_failed = [];
for ($i = 6; $i >= 0; $i--) {
    $d  = date('Y-m-d', strtotime("-$i days"));
    $chart_labels[] = date('d/m', strtotime("-$i days"));
    $chart_admin[]  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)='$d' AND role='Admin' AND status='success'"))[0];
    $chart_staff[]  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)='$d' AND role='Staff' AND status='success'"))[0];
    $chart_failed[] = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)='$d' AND status='failed'"))[0];
}

// Chart jenis maintenance
$jenis_rows = mysqli_query($conn,"SELECT jenis, COUNT(*) as total FROM jadwal_maintenance GROUP BY jenis ORDER BY total DESC");
$jenis_labels = []; $jenis_data = [];
while ($r = mysqli_fetch_assoc($jenis_rows)) { $jenis_labels[] = $r['jenis']; $jenis_data[] = $r['total']; }

// Upcoming jadwal
$upcoming     = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY) ORDER BY tanggal_maintenance ASC LIMIT 8");

// Recent audit
$recent_audit = mysqli_query($conn,"SELECT * FROM audit_log ORDER BY created_at DESC LIMIT 10");

// Notifikasi masuk
$notif_list   = mysqli_query($conn,"SELECT * FROM notifications WHERE to_role='Super Admin' ORDER BY is_read ASC, created_at DESC LIMIT 20");
$jadwal_terlewat_count = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance < CURDATE()"))[0];

// Stok kritis
$stok_list    = mysqli_query($conn,"SELECT * FROM barang WHERE stok<=1 ORDER BY stok ASC LIMIT 6");

// Login log terbaru (semua status termasuk failed & logout)
$recent_login = mysqli_query($conn,
    "SELECT ll.*, u.id_user as uid
     FROM login_log ll
     LEFT JOIN users u ON ll.username = u.username
     ORDER BY ll.login_at DESC LIMIT 12"
);

// Users list dengan total login dari login_log
$users_result = mysqli_query($conn,"
    SELECT u.*,
           IFNULL(l.last_login_time, u.last_login) as last_login_time
    FROM users u
    LEFT JOIN (
        SELECT username, MAX(login_at) as last_login_time
        FROM login_log WHERE status='success'
        GROUP BY username
    ) l ON u.username=l.username
    ORDER BY FIELD(u.role,'Super Admin','Admin','Staff'), u.id_user ASC");
$users_list = [];
while ($r = mysqli_fetch_assoc($users_result)) $users_list[] = $r;

$admin_count = count(array_filter($users_list, fn($u) => $u['role'] === 'Admin'));
$staff_count = count(array_filter($users_list, fn($u) => $u['role'] === 'Staff'));
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Super Admin — Dashboard</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
/* ── RESET ──────────────────────────────────────────────── */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}

/* ── VARIABLES ──────────────────────────────────────────── */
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

    --grad-blue:   linear-gradient(135deg,#3b82f6 0%,#60a5fa 100%);
    --grad-green:  linear-gradient(135deg,#10b981 0%,#34d399 100%);
    --grad-teal:   linear-gradient(135deg,#0ea5e9 0%,#38bdf8 100%);
    --grad-amber:  linear-gradient(135deg,#f59e0b 0%,#fbbf24 100%);
    --grad-rose:   linear-gradient(135deg,#f43f5e 0%,#fb7185 100%);
    --grad-violet: linear-gradient(135deg,#8b5cf6 0%,#a78bfa 100%);

    --sidebar-w:260px;
    --header-h:64px;
    --radius:10px;
    --radius-lg:14px;
    --shadow-sm:0 1px 3px rgba(0,0,0,0.08);
    --shadow:0 4px 16px rgba(0,0,0,0.10);
    --shadow-lg:0 12px 32px rgba(0,0,0,0.15);
}

body{
    font-family:'Plus Jakarta Sans',sans-serif;
    background:var(--bg-base);
    color:var(--text-1);
    min-height:100vh;
    font-size:13.5px;
    line-height:1.55;
}

.overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:290;backdrop-filter:blur(2px);}
.overlay.show{display:block}

/* ── SIDEBAR ── */
.sidebar{
    width:var(--sidebar-w);background:var(--bg-surface);border-right:1px solid var(--border);
    min-height:100vh;position:fixed;top:0;left:0;bottom:0;
    display:flex;flex-direction:column;z-index:300;
    box-shadow:4px 0 24px rgba(0,0,0,0.08);
    transition:transform .3s cubic-bezier(.4,0,.2,1);
    transform:translateX(calc(-1 * var(--sidebar-w)));
}
.sidebar.open{transform:translateX(0)}

.sb-logo-area{padding:18px 20px 14px;border-bottom:1px solid var(--border);background:linear-gradient(135deg,#1d4ed8 0%,#3b82f6 100%);flex-shrink:0;}
.sb-logo{display:flex;align-items:center;gap:12px}
.sb-logo-mark{width:42px;height:42px;background:rgba(255,255,255,0.2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;color:#fff;border:2px solid rgba(255,255,255,0.35);flex-shrink:0;letter-spacing:.02em;}
.sb-app-name{font-weight:700;font-size:14px;color:#fff}
.sb-app-sub{font-size:11px;color:rgba(255,255,255,0.7);margin-top:2px}
.sb-user{margin:14px 14px 0;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #bfdbfe;border-radius:var(--radius);padding:11px 13px;display:flex;align-items:center;gap:10px;}
.sb-avatar{width:36px;height:36px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;color:#fff;flex-shrink:0;box-shadow:0 2px 8px rgba(59,130,246,0.4);}
.sb-uname{font-weight:700;font-size:13px;color:#1e40af}
.sb-urole{font-size:10.5px;color:#3b82f6;font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-top:1px;}

.sb-nav{padding:14px 12px;flex:1;overflow-y:auto}
.sb-section-label{font-size:9.5px;font-weight:700;color:var(--text-4);letter-spacing:.12em;text-transform:uppercase;padding:0 8px;margin:14px 0 5px;}
.sb-section-label:first-child{margin-top:0}

.nav-item{display:flex;align-items:center;gap:10px;padding:9px 11px;border-radius:8px;color:var(--text-2);text-decoration:none;font-size:13px;font-weight:500;transition:all .15s;margin-bottom:2px;cursor:pointer;border:1px solid transparent;position:relative;}
.nav-item svg{width:16px;height:16px;flex-shrink:0;opacity:.55;transition:opacity .15s}
.nav-item:hover{background:#eff6ff;color:#1d4ed8;border-color:#bfdbfe}
.nav-item:hover svg{opacity:1}
.nav-item.active{background:linear-gradient(135deg,#eff6ff,#dbeafe);color:#1d4ed8;border-color:#93c5fd;font-weight:600;}
.nav-item.active svg{opacity:1}
.nav-badge{margin-left:auto;background:#f43f5e;color:#fff;font-size:10px;font-weight:700;padding:1px 7px;border-radius:10px;line-height:1.6;}

.sb-footer{padding:12px 12px 16px;border-top:1px solid var(--border);flex-shrink:0;}
.logout-btn{display:flex;align-items:center;gap:9px;padding:9px 12px;border-radius:8px;color:#f43f5e;font-size:13px;font-weight:600;text-decoration:none;transition:background .15s;border:1px solid #fecdd3;background:#fff1f2;}
.logout-btn:hover{background:#ffe4e6}
.logout-btn svg{width:15px;height:15px}
.sb-nav::-webkit-scrollbar{width:3px}
.sb-nav::-webkit-scrollbar-thumb{background:var(--border);border-radius:4px}

/* ── MAIN WRAPPER ── */
.main-wrapper{margin-left:0;flex:1;display:flex;flex-direction:column;min-height:100vh;transition:margin-left .3s cubic-bezier(.4,0,.2,1);}
.main-wrapper.pushed{margin-left:var(--sidebar-w)}

/* ── TOPBAR ── */
.topbar{height:var(--header-h);background:var(--bg-surface);border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;padding:0 24px;position:sticky;top:0;z-index:200;box-shadow:var(--shadow-sm);gap:12px;}
.topbar-left{display:flex;align-items:center;gap:14px}
.hamburger-btn{width:38px;height:38px;border-radius:10px;background:var(--bg-raised);border:1px solid var(--border);display:flex;flex-direction:column;align-items:center;justify-content:center;gap:5px;cursor:pointer;transition:all .2s;flex-shrink:0;padding:0;}
.hamburger-btn:hover{background:#eff6ff;border-color:#93c5fd}
.ham-line{width:18px;height:2px;background:var(--text-2);border-radius:2px;transition:all .3s ease;transform-origin:center;}
.hamburger-btn.active .ham-line:nth-child(1){transform:translateY(7px) rotate(45deg)}
.hamburger-btn.active .ham-line:nth-child(2){opacity:0;transform:scaleX(0)}
.hamburger-btn.active .ham-line:nth-child(3){transform:translateY(-7px) rotate(-45deg)}
.topbar-title{font-weight:700;font-size:15px;color:var(--text-1)}
.topbar-sub{font-size:11.5px;color:var(--text-3);margin-top:1px}
.topbar-right{display:flex;align-items:center;gap:10px;flex-shrink:0}
.clock-chip{font-size:12px;color:var(--text-2);background:var(--bg-raised);padding:6px 13px;border-radius:20px;border:1px solid var(--border);font-weight:600;font-variant-numeric:tabular-nums;white-space:nowrap;}
.role-chip{background:linear-gradient(135deg,#eff6ff,#dbeafe);color:#1d4ed8;border:1px solid #93c5fd;padding:6px 13px;border-radius:20px;font-size:11px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;white-space:nowrap;}
.notif-chip{position:relative;width:38px;height:38px;border-radius:50%;background:var(--bg-raised);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;cursor:pointer;transition:background .15s;text-decoration:none;flex-shrink:0;}
.notif-chip:hover{background:#eff6ff;border-color:#93c5fd}
.notif-chip svg{width:17px;height:17px;color:var(--text-2)}
.notif-dot{position:absolute;top:5px;right:5px;width:8px;height:8px;background:#f43f5e;border-radius:50%;border:2px solid var(--bg-surface);}

.content{padding:24px 28px;flex:1}

/* ── SECTION HEADER ── */
.section-title{font-size:20px;font-weight:800;color:var(--text-1);letter-spacing:-.02em}
.section-sub{font-size:12.5px;color:var(--text-3);margin-top:3px}
.section-hd{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:22px;flex-wrap:wrap;gap:10px;}

/* ── STAT CARDS ── */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:16px;margin-bottom:24px;}
.stat-card{border-radius:var(--radius-lg);padding:20px 22px 18px;position:relative;overflow:hidden;color:#fff;box-shadow:var(--shadow);transition:transform .2s,box-shadow .2s;cursor:default;}
.stat-card:hover{transform:translateY(-4px);box-shadow:var(--shadow-lg)}
.stat-card::after{content:'';position:absolute;top:-30px;right:-30px;width:110px;height:110px;border-radius:50%;background:rgba(255,255,255,0.12);pointer-events:none;}
.stat-card::before{content:'';position:absolute;bottom:-20px;left:-20px;width:80px;height:80px;border-radius:50%;background:rgba(255,255,255,0.08);pointer-events:none;}
.sc-icon-wrap{width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,0.22);display:flex;align-items:center;justify-content:center;font-size:20px;margin-bottom:14px;position:relative;z-index:1;border:1px solid rgba(255,255,255,0.3);}
.sc-value{font-size:34px;font-weight:800;line-height:1;letter-spacing:-.03em;position:relative;z-index:1;}
.sc-label{font-size:11px;font-weight:700;opacity:.85;margin-top:5px;text-transform:uppercase;letter-spacing:.08em;position:relative;z-index:1;}
.sc-info{font-size:12px;opacity:.8;margin-top:4px;position:relative;z-index:1;}
.sc-blue   {background:var(--grad-blue)}
.sc-green  {background:var(--grad-green)}
.sc-teal   {background:var(--grad-teal)}
.sc-rose   {background:var(--grad-rose)}
.sc-amber  {background:var(--grad-amber)}
.sc-violet {background:var(--grad-violet)}

/* ── CARD ── */
.card{background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);margin-bottom:18px;overflow:hidden;box-shadow:var(--shadow-sm);}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:15px 20px;border-bottom:1.5px solid #93c5fd;flex-wrap:wrap;gap:8px;background:#dbeafe;}
.card-title{font-weight:700;font-size:13.5px;color:#1e3a6e;display:flex;align-items:center;gap:8px}
.card-sub{font-size:11.5px;color:#5a6e99;margin-top:2px}
.card-title{font-weight:700;font-size:13.5px;color:var(--text-1);display:flex;align-items:center;gap:8px}
.card-sub{font-size:11.5px;color:var(--text-3);margin-top:2px}
.card-body{padding:18px 20px}

.grid-2{display:grid;grid-template-columns:1fr 1fr;gap:18px}

/* ── TABLE ── */
.tbl-wrap{overflow-x:auto}
.tbl-wrap::-webkit-scrollbar{height:4px}
.tbl-wrap::-webkit-scrollbar-thumb{background:var(--border);border-radius:4px}
table{width:100%;border-collapse:collapse;font-size:13px;border:1px solid #bfdbfe;}
thead th{background:#eff6ff;color:#1e40af;font-size:10.5px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;padding:11px 16px;border-bottom:1.5px solid #93c5fd;border-right:1px solid #bfdbfe;text-align:left;white-space:nowrap;}
thead th:last-child{border-right:none;}
tbody tr{border-bottom:1px solid #bfdbfe;transition:background .12s;}
tbody tr:last-child{border-bottom:none;}
tbody tr:hover{background:#eff6ff;}
tbody tr:hover td{color:#1e40af;}
tbody td{padding:11px 16px;vertical-align:middle;color:var(--text-1);border-right:1px solid #bfdbfe;transition:color .12s;}
tbody td:last-child{border-right:none;}
.text-muted{color:var(--text-3);font-size:12px}

/* ── BADGE ── */
.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:600;white-space:nowrap;border:1px solid transparent;}
.badge-super  {background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}
.badge-admin  {background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}
.badge-staff  {background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-green  {background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-blue   {background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}
.badge-amber  {background:#fef3c7;color:#92400e;border-color:#fcd34d}
.badge-rose   {background:#ffe4e6;color:#9f1239;border-color:#fda4af}
.badge-teal   {background:#ccfbf1;color:#065f46;border-color:#5eead4}
.badge-gray   {background:#f1f5f9;color:var(--text-2);border-color:var(--border)}
.badge-violet {background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}

/* ── BUTTON ── */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;border:1px solid transparent;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;transition:all .15s;white-space:nowrap;font-family:inherit;line-height:1;}
.btn svg{width:14px;height:14px}
.btn-primary{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-color:#1d4ed8;box-shadow:0 2px 8px rgba(59,130,246,0.35);}
.btn-primary:hover{background:linear-gradient(135deg,#1e40af,#2563eb);box-shadow:0 4px 14px rgba(59,130,246,0.45)}
.btn-secondary{background:#fff;color:var(--text-2);border-color:var(--border)}
.btn-secondary:hover{background:#f0f7ff;color:#1d4ed8;border-color:#93c5fd}
.btn-danger{background:#fff1f2;color:#e11d48;border-color:#fecdd3}
.btn-danger:hover{background:#ffe4e6}
.btn-sm{padding:7px 14px;font-size:12.5px}
.btn-xs{padding:5px 10px;font-size:11.5px;border-radius:6px}

/* ── AVATAR ── */
.u-avatar{width:32px;height:32px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;color:#fff;flex-shrink:0;}
.av-super{background:linear-gradient(135deg,#7c3aed,#a78bfa)}
.av-admin{background:linear-gradient(135deg,#1d4ed8,#60a5fa)}
.av-staff{background:linear-gradient(135deg,#065f46,#34d399)}

/* ── PROGRESS BAR ── */
.prog-track{background:#e2e8f0;border-radius:6px;height:10px;overflow:hidden}
.prog-fill{height:100%;border-radius:6px;background:linear-gradient(90deg,#1d4ed8,#3b82f6,#0ea5e9);transition:width .8s ease;}

/* ── STATUS DOT ── */
.dot{width:8px;height:8px;border-radius:50%;display:inline-block;flex-shrink:0}
.dot-green{background:#10b981;box-shadow:0 0 6px rgba(16,185,129,.5)}
.dot-gray{background:#a0aec0}
.dot-red{background:#f43f5e;box-shadow:0 0 6px rgba(244,63,94,.5)}
.dot-amber{background:#f59e0b;box-shadow:0 0 6px rgba(245,158,11,.5)}

.empty-state{text-align:center;padding:32px;color:var(--text-4);font-size:13px}
.chart-wrap{position:relative;height:220px}

.stok-0{color:#f43f5e;font-weight:700}
.stok-1{color:#f59e0b;font-weight:600}

/* ── NOTIF PANEL ── */
.notif-panel{
    position:fixed;
    top:72px;
    right:16px;
    width:340px;
    max-height:480px;
    background:var(--bg-surface);
    border:1px solid var(--border);
    border-radius:var(--radius-lg);
    box-shadow:var(--shadow-lg);
    z-index:9999;
    display:none;
    flex-direction:column;
    overflow:hidden;
}
.notif-panel.open{display:flex;}
@keyframes fadeInDown{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
.notif-panel.open{display:flex;animation:fadeInDown .2s ease;}
.notif-panel-head{padding:13px 16px;border-bottom:1px solid var(--border);font-weight:700;font-size:13px;color:var(--text-1);display:flex;align-items:center;justify-content:space-between;background:var(--bg-raised);flex-shrink:0;}
.notif-scroll-area{overflow-y:auto;flex:1;}
.notif-scroll-area::-webkit-scrollbar{width:4px}
.notif-scroll-area::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}
.notif-item{padding:11px 16px;border-bottom:1px solid var(--border-soft);transition:background .12s;}
.notif-item:last-child{border-bottom:none}
.notif-item:hover{background:#f0f7ff}
.notif-item.unread{border-left:3px solid #3b82f6;background:#f8fbff;}
.notif-title{font-weight:600;font-size:13px;color:var(--text-1);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.notif-body{font-size:12px;color:var(--text-2);margin-top:2px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.notif-time{font-size:11px;color:var(--text-4);margin-top:4px;display:flex;align-items:center;gap:4px;}
/* ── QUICK ACTIONS ── */
.quick-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:10px;}
.qa-btn{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px;padding:16px 12px;border-radius:var(--radius);background:#fff;border:1px solid var(--border);color:var(--text-2);text-decoration:none;font-size:12px;font-weight:600;transition:all .18s;cursor:pointer;font-family:inherit;}
.qa-btn:hover{background:#eff6ff;color:#1d4ed8;border-color:#93c5fd;transform:translateY(-2px);box-shadow:var(--shadow)}
.qa-btn .qa-icon{font-size:24px}

.completion-nums{display:flex;gap:20px;flex-shrink:0}
.completion-num{text-align:center}
.completion-num .cn-val{font-size:24px;font-weight:800;line-height:1}
.completion-num .cn-lbl{font-size:11px;color:var(--text-3);margin-top:3px}

::-webkit-scrollbar{width:5px;height:5px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}

/* Area isi notifikasi yang bisa di-scroll */
/* (defined above — no duplicate needed) */


@media(max-width:960px){
    .main-wrapper.pushed{margin-left:0}
    .grid-2{grid-template-columns:1fr}
    .content{padding:16px}
    .topbar{padding:0 16px}
    .notif-panel{right:12px;width:calc(100vw - 24px)}
    .role-chip{display:none}
    .clock-chip{display:none}
}


</style>
</head>
<body>

<div class="overlay" id="overlay" onclick="closeMobileSidebar()"></div>

<!-- SIDEBAR -->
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
        <a class="nav-item active" href="superadmin_dashboard.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
            Dashboard Overview
        </a>

        <div class="sb-section-label">Monitoring</div>
        <a class="nav-item" href="superadmin_loginlog.php">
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

<!-- MAIN WRAPPER -->
<div class="main-wrapper" id="mainWrapper">

    <header class="topbar">
        <div class="topbar-left">
            <button class="hamburger-btn" id="hamburgerBtn" onclick="toggleSidebar()" title="Toggle Menu" type="button">
                <span class="ham-line"></span>
                <span class="ham-line"></span>
                <span class="ham-line"></span>
            </button>
            <div>
                <div class="topbar-title">Dashboard Overview</div>
                <div class="topbar-sub"><?= date('l, d F Y') ?> — Selamat datang, <?= esc($_SESSION['username']) ?></div>
            </div>
        </div>
      <div class="topbar-right">
    <div class="clock-chip" id="live-clock"></div>

    <div>  <!-- hapus position:relative di sini -->
        <a class="notif-chip" id="notif-btn" href="#" onclick="toggleNotif(event)">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
            </svg>
            <?php if($notif_unread > 0): ?><span class="notif-dot"></span><?php endif; ?>
        </a>
    </div>

    <div class="role-chip">▲ SUPER ADMIN</div>
</div>
    </header>

    <main class="content">

        <div class="section-hd">
            <div>
                <div class="section-title">Dashboard Overview</div>
                <div class="section-sub">Ringkasan seluruh aktivitas sistem IT Maintenance</div>
            </div>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                <a href="superadmin_jadwal.php?action=add" class="btn btn-primary btn-sm">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Tambah Jadwal
                </a>
                <a href="superadmin_users.php?action=add" class="btn btn-secondary btn-sm">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Tambah User
                </a>
            </div>
        </div>

        <!-- STAT CARDS -->
        <div class="stats-grid">
            <div class="stat-card sc-blue">
                <div class="sc-icon-wrap">👥</div>
                <div class="sc-value"><?= $total_users ?></div>
                <div class="sc-label">Total User</div>
                <div class="sc-info"><?= $admin_count ?> Admin · <?= $staff_count ?> Staff</div>
            </div>
            <div class="stat-card sc-amber">
                <div class="sc-icon-wrap">🔐</div>
                <div class="sc-value"><?= $logins_today ?></div>
                <div class="sc-label">Login Hari Ini</div>
                <div class="sc-info">
                    <?= $total_logins ?> total berhasil
                    <?php if($failed_today > 0): ?>
                    · <span style="color:#fde68a;font-weight:700"><?= $failed_today ?> gagal</span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="stat-card sc-teal">
                <div class="sc-icon-wrap">🛠</div>
                <div class="sc-value"><?= $total_jadwal ?></div>
                <div class="sc-label">Total Jadwal</div>
                <div class="sc-info"><?= $total_selesai ?> selesai · <?= $pending ?> pending</div>
            </div>
            <div class="stat-card sc-rose">
                <div class="sc-icon-wrap">⚠️</div>
                <div class="sc-value"><?= $jadwal_dekat ?></div>
                <div class="sc-label">Jadwal 7 Hari</div>
                <div class="sc-info"><?= $jadwal_terlewat_count > 0 ? $jadwal_terlewat_count.' terlewat · ' : '' ?>Perlu perhatian</div>
            </div>
            <div class="stat-card sc-green">
                <div class="sc-icon-wrap">📦</div>
                <div class="sc-value"><?= $total_barang ?></div>
                <div class="sc-label">Data Barang</div>
                <div class="sc-info"><?= $stok_kritis ?> item stok kritis</div>
            </div>
            <div class="stat-card sc-violet">
                <div class="sc-icon-wrap">📋</div>
                <div class="sc-value"><?= $total_audit ?></div>
                <div class="sc-label">Audit Log</div>
                <div class="sc-info">Semua perubahan tercatat</div>
            </div>
        </div>

        <!-- COMPLETION RATE -->
        <div class="card" style="margin-bottom:22px">
            <div class="card-header">
                <div>
                    <div class="card-title">📊 Completion Rate Maintenance</div>
                    <div class="card-sub">Persentase jadwal maintenance yang telah diselesaikan</div>
                </div>
                <span class="badge badge-blue" style="font-size:13px;padding:5px 14px;font-weight:700"><?= $rate ?>%</span>
            </div>
            <div class="card-body">
                <div style="display:flex;align-items:center;gap:28px;flex-wrap:wrap">
                    <div style="flex:1;min-width:200px">
                        <div style="display:flex;justify-content:space-between;margin-bottom:8px;font-size:12.5px;color:var(--text-2)">
                            <span><?= $total_selesai ?> dari <?= $total_jadwal ?> jadwal selesai</span>
                        </div>
                        <div class="prog-track">
                            <div class="prog-fill" style="width:<?= $rate ?>%"></div>
                        </div>
                        <div style="display:flex;justify-content:space-between;margin-top:6px;font-size:11px;color:var(--text-4)">
                            <span>0%</span><span>50%</span><span>100%</span>
                        </div>
                    </div>
                    <div class="completion-nums">
                        <div class="completion-num">
                            <div class="cn-val" style="color:#10b981"><?= $total_selesai ?></div>
                            <div class="cn-lbl">Selesai</div>
                        </div>
                        <div class="completion-num">
                            <div class="cn-val" style="color:#f59e0b"><?= $pending ?></div>
                            <div class="cn-lbl">Pending</div>
                        </div>
                        <div class="completion-num">
                            <div class="cn-val" style="color:#f43f5e"><?= $jadwal_dekat ?></div>
                            <div class="cn-lbl">7 Hari</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- CHARTS -->
        <div class="grid-2" style="margin-bottom:22px">
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">📈 Aktivitas Login 7 Hari Terakhir</div>
                        <div class="card-sub">Login berhasil Admin &amp; Staff + percobaan gagal</div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="chart-wrap"><canvas id="chartLogin"></canvas></div>
                </div>
            </div>
            <div class="card">
                <div class="card-header">
                    <div>
                        <div class="card-title">🔧 Distribusi Jenis Maintenance</div>
                        <div class="card-sub">Jumlah jadwal per kategori</div>
                    </div>
                </div>
                <div class="card-body">
                    <?php if(empty($jenis_labels)): ?>
                    <div class="empty-state">Belum ada data jadwal</div>
                    <?php else: ?>
                    <div class="chart-wrap"><canvas id="chartJenis"></canvas></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- JADWAL + AUDIT -->
        <div class="grid-2" style="margin-bottom:22px">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">⚡ Jadwal Mendatang (7 Hari)</div>
                    <a href="superadmin_jadwal.php" class="btn btn-secondary btn-xs">Lihat Semua →</a>
                </div>
                <div class="tbl-wrap">
                    <table>
                        <thead>
                            <tr><th>Perangkat</th><th>Lokasi</th><th>Tanggal</th><th>Jenis</th></tr>
                        </thead>
                        <tbody>
                        <?php $cnt = 0; while ($r = mysqli_fetch_assoc($upcoming)): $cnt++; ?>
                        <tr>
                            <td style="font-weight:600"><?= esc($r['nama_perangkat']) ?></td>
                            <td class="text-muted"><?= esc($r['lokasi']) ?></td>
                            <td><?= date('d/m/y', strtotime($r['tanggal_maintenance'])) ?></td>
                            <td>
                                <?php
                                $jb_map = ['Preventif'=>'badge-teal','Korektif'=>'badge-amber','Penggantian'=>'badge-rose','Instalasi'=>'badge-blue','Inspeksi'=>'badge-violet'];
                                $jb_cls = $jb_map[$r['jenis']] ?? 'badge-gray';
                                ?>
                                <span class="badge <?= $jb_cls ?>"><?= esc($r['jenis']) ?></span>
                            </td>
                        </tr>
                        <?php endwhile; if($cnt === 0): ?>
                        <tr><td colspan="4"><div class="empty-state">Tidak ada jadwal mendatang 🎉</div></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div class="card-title">🕓 Aktivitas Terbaru</div>
                    <a href="superadmin_audit.php" class="btn btn-secondary btn-xs">Lihat Semua →</a>
                </div>
                <div class="tbl-wrap">
                    <table>
                        <thead>
                            <tr><th>User</th><th>Aksi</th><th>Modul</th><th>Waktu</th></tr>
                        </thead>
                        <tbody>
                        <?php $cnt = 0; while ($r = mysqli_fetch_assoc($recent_audit)): $cnt++;
                            $avc_map = ['Super Admin'=>'av-super','Admin'=>'av-admin','Staff'=>'av-staff'];
                            $avc = $avc_map[$r['role']] ?? 'av-staff';
                        ?>
                        <tr>
                            <td>
                                <div style="display:flex;align-items:center;gap:7px">
                                    <div class="u-avatar <?= $avc ?>"><?= strtoupper(substr($r['username'],0,2)) ?></div>
                                    <span style="font-weight:600;font-size:12px"><?= esc($r['username']) ?></span>
                                </div>
                            </td>
                            <td><span class="badge badge-blue" style="font-size:10.5px"><?= aksi_icon($r['aksi']) ?> <?= esc($r['aksi']) ?></span></td>
                            <td><span class="badge badge-gray" style="font-size:10.5px"><?= esc($r['modul']) ?></span></td>
                            <td class="text-muted"><?= time_ago($r['created_at']) ?></td>
                        </tr>
                        <?php endwhile; if($cnt === 0): ?>
                        <tr><td colspan="4"><div class="empty-state">Belum ada aktivitas</div></td></tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ══ LOG LOGIN TERBARU ══ -->
        <div class="card" style="margin-bottom:22px">
            <div class="card-header">
                <div>
                    <div class="card-title">🔐 Log Login Terbaru</div>
                    <div class="card-sub">Aktivitas masuk/keluar semua pengguna (real-time dari login_log)</div>
                </div>
                <a href="superadmin_loginlog.php" class="btn btn-secondary btn-xs">Lihat Semua →</a>
            </div>
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr><th>User</th><th>Role</th><th>Status</th><th>IP Address</th><th>Waktu</th></tr>
                    </thead>
                    <tbody>
                    <?php
                    $cnt_ll = 0;
                    while ($ll = mysqli_fetch_assoc($recent_login)):
                        $cnt_ll++;
                        $avc_map = ['Super Admin'=>'av-super','Admin'=>'av-admin','Staff'=>'av-staff'];
                        $avc = $avc_map[$ll['role']] ?? 'av-staff';
                        $st_map = [
                            'success' => ['badge-green',  '✅ Berhasil'],
                            'failed'  => ['badge-rose',   '❌ Gagal'],
                            'logout'  => ['badge-gray',   '🚪 Logout'],
                        ];
                        [$st_cls, $st_label] = $st_map[$ll['status']] ?? ['badge-gray', $ll['status']];
                    ?>
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:7px">
                                <div class="u-avatar <?= $avc ?>"><?= strtoupper(substr($ll['username'],0,2)) ?></div>
                                <span style="font-weight:600;font-size:12px"><?= esc($ll['username']) ?></span>
                            </div>
                        </td>
                        <td>
                            <?php
                            $rb_map = ['Super Admin'=>'badge-super','Admin'=>'badge-admin','Staff'=>'badge-staff'];
                            $rb_cls = $rb_map[$ll['role']] ?? 'badge-gray';
                            ?>
                            <?php if($ll['role']): ?>
                            <span class="badge <?= $rb_cls ?>"><?= esc($ll['role']) ?></span>
                            <?php else: ?>
                            <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge <?= $st_cls ?>"><?= $st_label ?></span></td>
                        <td class="text-muted" style="font-size:11.5px;font-variant-numeric:tabular-nums"><?= esc($ll['ip_address'] ?? '—') ?></td>
                        <td class="text-muted"><?= time_ago($ll['login_at']) ?></td>
                    </tr>
                    <?php endwhile; if($cnt_ll === 0): ?>
                    <tr><td colspan="5"><div class="empty-state">Belum ada log login. Pastikan <strong>proses_login.php</strong> sudah diperbarui.</div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- USER STATUS -->
        <div class="card" style="margin-bottom:22px">
            <div class="card-header">
                <div class="card-title">👥 Status User Aktif</div>
                <a href="superadmin_users.php" class="btn btn-secondary btn-xs">Kelola User →</a>
            </div>
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr><th>User</th><th>Role</th><th>Status</th><th>Login Terakhir</th><th>Total Login</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach($users_list as $u):
                        $avc_map = ['Super Admin'=>'av-super','Admin'=>'av-admin','Staff'=>'av-staff'];
                        $avc = $avc_map[$u['role']] ?? 'av-staff';
                        $isActive = ($u['is_active'] ?? 1) == 1;
                        $uid_s = mysqli_real_escape_string($conn, $u['username']);
                        $tot_l = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE username='$uid_s' AND status='success'"))[0];
                    ?>
                    <tr>
                        <td>
                            <div style="display:flex;align-items:center;gap:9px">
                                <div class="u-avatar <?= $avc ?>"><?= strtoupper(substr($u['username'],0,2)) ?></div>
                                <div>
                                    <div style="font-weight:600"><?= esc($u['username']) ?></div>
                                    <div style="font-size:11px;color:var(--text-4)">ID #<?= $u['id_user'] ?></div>
                                </div>
                            </div>
                        </td>
                        <td>
                            <?php $rb_cls = $rb_map[$u['role']] ?? 'badge-gray'; ?>
                            <span class="badge <?= $rb_cls ?>"><?= esc($u['role']) ?></span>
                        </td>
                        <td>
                            <?php if($isActive): ?>
                            <div style="display:flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:#10b981">
                                <span class="dot dot-green"></span> Aktif
                            </div>
                            <?php else: ?>
                            <div style="display:flex;align-items:center;gap:6px;font-size:12px;color:var(--text-3)">
                                <span class="dot dot-gray"></span> Nonaktif
                            </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted"><?= time_ago($u['last_login_time'] ?? null) ?></td>
                        <td><strong><?= $tot_l ?></strong> <span class="text-muted">kali</span></td>
                        <td><a href="superadmin_users.php?edit=<?= $u['id_user'] ?>" class="btn btn-secondary btn-xs">✏️ Edit</a></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- STOK KRITIS -->
        <?php if($stok_kritis > 0): ?>
        <div class="card" style="margin-bottom:22px;border-color:#fca5a5">
            <div class="card-header" style="background:#fff1f2;border-bottom-color:#fecaca">
                <div>
                    <div class="card-title" style="color:#e11d48">🚨 Peringatan Stok Kritis (≤ 1 unit)</div>
                    <div class="card-sub" style="color:#f87171">Item berikut perlu segera diisi ulang</div>
                </div>
                <a href="superadmin_barang.php" class="btn btn-secondary btn-xs">Kelola Barang →</a>
            </div>
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr><th>Kode</th><th>Nama Barang</th><th>Lokasi</th><th>Stok</th><th>Harga</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                    <?php while($r = mysqli_fetch_assoc($stok_list)): ?>
                    <tr>
                        <td><span class="badge badge-gray"><?= esc($r['kode_barang']) ?></span></td>
                        <td style="font-weight:500"><?= esc($r['nama_barang']) ?></td>
                        <td class="text-muted"><?= esc($r['lokasi']) ?></td>
                        <td><span class="<?= $r['stok'] == 0 ? 'stok-0' : 'stok-1' ?>"><?= $r['stok'] ?></span></td>
                        <td class="text-muted"><?= fmt_rp($r['harga']) ?></td>
                        <td><a href="superadmin_barang.php?edit=<?= $r['id_barang'] ?>" class="btn btn-secondary btn-xs">✏️ Update Stok</a></td>
                    </tr>
                    <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <!-- QUICK ACTIONS -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">⚡ Akses Cepat</div>
            </div>
            <div class="card-body">
                <div class="quick-actions">
                    <a href="superadmin_users.php?action=add" class="qa-btn"><span class="qa-icon">👤</span>Tambah User</a>
                    <a href="superadmin_jadwal.php?action=add" class="qa-btn"><span class="qa-icon">📅</span>Jadwal Baru</a>
                    <a href="superadmin_barang.php?action=add" class="qa-btn"><span class="qa-icon">📦</span>Tambah Barang</a>
                    <a href="superadmin_audit.php" class="qa-btn"><span class="qa-icon">📋</span>Audit Trail</a>
                    <a href="superadmin_loginlog.php" class="qa-btn"><span class="qa-icon">🔐</span>Log Login</a>
                    <a href="superadmin_settings.php" class="qa-btn"><span class="qa-icon">⚙️</span>Pengaturan</a>
                    <a href="superadmin_dashboard.php?akses=admin" class="qa-btn"><span class="qa-icon">🛡</span>Buka Admin</a>
                    <a href="superadmin_dashboard.php?akses=staff" class="qa-btn"><span class="qa-icon">👷</span>Buka Staff</a>
                </div>
            </div>
        </div>

    </main>
</div>

<script>
// ── Sidebar Toggle ────────────────────────────────────────────
const sidebar      = document.getElementById('sidebar');
const mainWrapper  = document.getElementById('mainWrapper');
const hamburgerBtn = document.getElementById('hamburgerBtn');
const overlay      = document.getElementById('overlay');

function isMobile() { return window.innerWidth <= 960; }

function openSidebar() {
    sidebar.classList.add('open');
    hamburgerBtn.classList.add('active');
    if (!isMobile()) {
        mainWrapper.classList.add('pushed');
    } else {
        overlay.classList.add('show');
    }
}

function closeSidebar() {
    sidebar.classList.remove('open');
    hamburgerBtn.classList.remove('active');
    mainWrapper.classList.remove('pushed');
    overlay.classList.remove('show');
}

function toggleSidebar() {
    sidebar.classList.contains('open') ? closeSidebar() : openSidebar();
}

function closeMobileSidebar() { closeSidebar(); }

window.addEventListener('resize', () => {
    if (isMobile()) mainWrapper.classList.remove('pushed');
});

// ── Live Clock ────────────────────────────────────────────────
function updateClock() {
    const now = new Date();
    document.getElementById('live-clock').textContent =
        now.toLocaleTimeString('id-ID', {hour:'2-digit',minute:'2-digit',second:'2-digit'}) + ' WIB';
}
setInterval(updateClock, 1000);
updateClock();

// ── Notif Toggle ──────────────────────────────────────────────
function toggleNotif(e) {
    e.preventDefault(); e.stopPropagation();
    document.getElementById('notif-panel').classList.toggle('open');
}
document.addEventListener('click', function(e) {
    const panel = document.getElementById('notif-panel');
    const btn   = document.getElementById('notif-btn');
    if (panel && btn && !btn.contains(e.target) && !panel.contains(e.target)) {
        panel.classList.remove('open');
    }
});

function tandaiDibaca() {
    fetch('superadmin_dashboard.php?mark_read=1', { method: 'GET' })
        .then(res => res.json())
        .then(data => {
            if (data.ok) {
                document.querySelectorAll('.notif-item.unread').forEach(el => {
                    el.classList.remove('unread');
                    el.style.borderLeft = '';
                    el.style.background = '';
                });
                const dot = document.querySelector('.notif-dot');
                if (dot) dot.style.display = 'none';
                const badge = document.getElementById('notif-badge-count');
                if (badge) { badge.textContent = '0 belum dibaca'; badge.className = 'badge badge-gray'; }
                setTimeout(() => document.getElementById('notif-panel').classList.remove('open'), 600);
            }
        })
        .catch(() => {
            // fallback: tetap tutup panel
            setTimeout(() => document.getElementById('notif-panel').classList.remove('open'), 400);
        });
}

// ── Chart Login (+ failed) ────────────────────────────────────
const chartLoginCtx = document.getElementById('chartLogin');
if (chartLoginCtx) {
    new Chart(chartLoginCtx, {
        type: 'bar',
        data: {
            labels: <?= json_encode($chart_labels) ?>,
            datasets: [
                {
                    label: 'Admin',
                    data: <?= json_encode($chart_admin) ?>,
                    backgroundColor: 'rgba(59,130,246,0.75)',
                    borderColor: '#3b82f6',
                    borderWidth: 1,
                    borderRadius: 6,
                    borderSkipped: false,
                },
                {
                    label: 'Staff',
                    data: <?= json_encode($chart_staff) ?>,
                    backgroundColor: 'rgba(16,185,129,0.7)',
                    borderColor: '#10b981',
                    borderWidth: 1,
                    borderRadius: 6,
                    borderSkipped: false,
                },
                {
                    label: 'Gagal',
                    data: <?= json_encode($chart_failed) ?>,
                    backgroundColor: 'rgba(244,63,94,0.6)',
                    borderColor: '#f43f5e',
                    borderWidth: 1,
                    borderRadius: 6,
                    borderSkipped: false,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { labels: { color: '#1a202c', boxWidth: 11, font: { size: 11, family: 'Plus Jakarta Sans' } } },
                tooltip: { backgroundColor: '#fff', titleColor: '#1a202c', bodyColor: '#4a5568', borderColor: '#e2e8f0', borderWidth: 1 }
            },
            scales: {
                x: { grid: { color: 'rgba(0,0,0,0.04)' }, ticks: { color: '#1a202c', font: { size: 11, weight: '600' } } },
                y: { grid: { color: 'rgba(0,0,0,0.04)' }, beginAtZero: true, ticks: { color: '#1a202c', stepSize: 1, font: { size: 11, weight: '600' } } }
            }
        }
    });
}

// ── Chart Jenis ───────────────────────────────────────────────
const chartJenisCtx = document.getElementById('chartJenis');
if (chartJenisCtx) {
    const palette = ['#3b82f6','#10b981','#f59e0b','#8b5cf6','#f43f5e','#0ea5e9','#ec4899'];
    new Chart(chartJenisCtx, {
        type: 'doughnut',
        data: {
            labels: <?= json_encode($jenis_labels) ?>,
            datasets: [{
                data: <?= json_encode($jenis_data) ?>,
                backgroundColor: palette,
                borderWidth: 3,
                borderColor: '#ffffff',
                hoverOffset: 8,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'right', labels: { color: '#4a5568', boxWidth: 10, padding: 14, font: { size: 11, family: 'Plus Jakarta Sans' } } },
                tooltip: { backgroundColor: '#fff', titleColor: '#1a202c', bodyColor: '#4a5568', borderColor: '#e2e8f0', borderWidth: 1 }
            }
        }
    });
}

// ── Animate progress bar ──────────────────────────────────────
window.addEventListener('load', () => {
    const fill = document.querySelector('.prog-fill');
    if (fill) {
        const target = fill.style.width;
        fill.style.width = '0%';
        setTimeout(() => { fill.style.width = target; }, 150);
    }
});
</script>


        </div><!-- /quick-actions card-body -->
                </div><!-- /quick-actions card -->

            </main>
        </div><!-- /main-wrapper -->

        <!-- NOTIF PANEL — fixed, di luar semua wrapper -->
        <div class="notif-panel" id="notif-panel">
            <div class="notif-panel-head">
                🔔 Notifikasi
                <span class="badge badge-rose" id="notif-badge-count"><?= $notif_unread ?> belum dibaca</span>
            </div>
            <div class="notif-scroll-area">
                <?php
                $notif_rows = 0;
                while ($nr = mysqli_fetch_assoc($notif_list)):
                    $notif_rows++;
                    $unread_cls = !$nr['is_read'] ? 'unread' : '';
                    // Warna border kiri berdasarkan jenis notifikasi
                    $judul_lower = strtolower($nr['judul']);
                    if (strpos($judul_lower, 'habis') !== false) {
                        $notif_color = '#f43f5e'; // merah = habis
                        $notif_bg    = !$nr['is_read'] ? '#fff5f5' : '';
                    } elseif (strpos($judul_lower, 'kritis') !== false || strpos($judul_lower, 'terlewat') !== false) {
                        $notif_color = '#f59e0b'; // amber = kritis/terlewat
                        $notif_bg    = !$nr['is_read'] ? '#fffbeb' : '';
                    } elseif (strpos($judul_lower, 'segera') !== false) {
                        $notif_color = '#3b82f6'; // biru = segera
                        $notif_bg    = !$nr['is_read'] ? '#f0f7ff' : '';
                    } else {
                        $notif_color = '#3b82f6';
                        $notif_bg    = !$nr['is_read'] ? '#f8fbff' : '';
                    }
                    $item_style = $unread_cls ? "border-left:3px solid $notif_color;" . ($notif_bg ? "background:$notif_bg;" : "") : '';
                ?>
                <div class="notif-item <?= $unread_cls ?>" style="<?= $item_style ?>">
                    <div class="notif-title"><?= esc($nr['judul']) ?></div>
                    <div class="notif-body"><?= esc($nr['pesan']) ?></div>
                    <div class="notif-time">
                        <span class="badge badge-gray" style="font-size:10px"><?= esc($nr['from_role']) ?></span>
                        · <?= time_ago($nr['created_at']) ?>
                    </div>
                </div>
                <?php endwhile; ?>
                <?php if($notif_rows === 0): ?>
                <div class="empty-state" style="padding:20px">Tidak ada notifikasi 🔕</div>
                <?php endif; ?>
            </div>
            <div style="padding:10px 16px;border-top:1px solid var(--border);background:var(--bg-raised);flex-shrink:0;">
                <button onclick="tandaiDibaca()" class="btn btn-secondary btn-xs" style="width:100%;justify-content:center;">
                    ✅ Tandai semua dibaca
                </button>
            </div>
</div>

</body>
</html>