<?php
// ================================================================
// SUPER ADMIN — Pengaturan Sistem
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

// ── Pastikan tabel app_settings ada ──────────────────────────
@mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `app_settings` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `setting_key` varchar(100) NOT NULL,
    `setting_value` text DEFAULT NULL,
    `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
    PRIMARY KEY (`id`),
    UNIQUE KEY `setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ── Pastikan tabel system_info ada ───────────────────────────
@mysqli_query($conn, "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `last_login` TIMESTAMP NULL DEFAULT NULL");
@mysqli_query($conn, "ALTER TABLE `users` ADD COLUMN IF NOT EXISTS `is_active` TINYINT(1) NOT NULL DEFAULT 1");

// ── Helpers ───────────────────────────────────────────────────
function esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES); }

function catat_audit($conn, $aksi, $modul, $id_target = null, $data_lama = null, $data_baru = null) {
    $username = mysqli_real_escape_string($conn, $_SESSION['username']);
    $role     = mysqli_real_escape_string($conn, $_SESSION['role']);
    $id_user  = (int)($_SESSION['id_user'] ?? 0);
    $ip       = mysqli_real_escape_string($conn, $_SERVER['REMOTE_ADDR'] ?? '');
    $aksi_e   = mysqli_real_escape_string($conn, $aksi);
    $modul_e  = mysqli_real_escape_string($conn, $modul);
    $lama_val = $data_lama ? "'".mysqli_real_escape_string($conn, json_encode($data_lama, JSON_UNESCAPED_UNICODE))."'" : 'NULL';
    $baru_val = $data_baru ? "'".mysqli_real_escape_string($conn, json_encode($data_baru, JSON_UNESCAPED_UNICODE))."'" : 'NULL';
    $id_t     = $id_target ? (int)$id_target : 'NULL';
    mysqli_query($conn, "INSERT INTO audit_log (id_user,username,role,aksi,modul,id_target,data_lama,data_baru,ip_address)
        VALUES ($id_user,'$username','$role','$aksi_e','$modul_e',$id_t,$lama_val,$baru_val,'$ip')");
}

function get_setting($conn, $key, $default = '') {
    $k = mysqli_real_escape_string($conn, $key);
    $r = mysqli_fetch_assoc(mysqli_query($conn, "SELECT setting_value FROM app_settings WHERE setting_key='$k' LIMIT 1"));
    return $r ? ($r['setting_value'] ?? $default) : $default;
}

function set_setting($conn, $key, $value) {
    $k = mysqli_real_escape_string($conn, $key);
    $v = mysqli_real_escape_string($conn, $value);
    mysqli_query($conn, "INSERT INTO app_settings (setting_key, setting_value)
        VALUES ('$k','$v')
        ON DUPLICATE KEY UPDATE setting_value='$v'");
}

function time_ago($ts) {
    if (!$ts) return '<span class="text-muted">—</span>';
    $diff = time() - strtotime($ts);
    if ($diff < 60)    return $diff . 'd lalu';
    if ($diff < 3600)  return floor($diff/60) . 'm lalu';
    if ($diff < 86400) return floor($diff/3600) . 'j lalu';
    return date('d/m/y H:i', strtotime($ts));
}

// ── Notif unread ──────────────────────────────────────────────
$notif_unread = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM notifications WHERE to_role='Super Admin' AND is_read=0"))[0];
$jadwal_dekat = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"))[0];
$stok_kritis  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang WHERE stok<=1"))[0];
$total_audit  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM audit_log"))[0];
$logins_today = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE() AND status='success'"))[0];

// ── Tangani POST ──────────────────────────────────────────────
$success_msg = '';
$error_msg   = '';
$active_tab  = $_GET['tab'] ?? 'profil';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tab = $_POST['tab'] ?? 'profil';
    $active_tab = $tab;

    // ── Tab: Profil Sistem ────────────────────────────────────
    if ($tab === 'profil') {
    $fields = ['nama_mentor','jabatan_mentor','nama_teknisi','jabatan_teknisi','kota_ba'];    
    $data_lama = [];
        $data_baru = [];
        foreach ($fields as $f) {
            $data_lama[$f] = get_setting($conn, $f);
            $val = trim($_POST[$f] ?? '');
            set_setting($conn, $f, $val);
            $data_baru[$f] = $val;
        }
        catat_audit($conn, 'UPDATE SETTINGS', 'Pengaturan Sistem', null, $data_lama, $data_baru);
        $success_msg = 'Pengaturan profil sistem berhasil disimpan.';
    }

    // ── Tab: Keamanan ─────────────────────────────────────────
    if ($tab === 'keamanan') {
        $fields_k = ['session_timeout','max_login_attempt','lockout_duration','min_password_length','require_strong_password'];
        $data_lama = []; $data_baru = [];
        foreach ($fields_k as $f) {
            $data_lama[$f] = get_setting($conn, $f);
            $val = trim($_POST[$f] ?? '');
            set_setting($conn, $f, $val);
            $data_baru[$f] = $val;
        }
        catat_audit($conn, 'UPDATE SETTINGS', 'Pengaturan Keamanan', null, $data_lama, $data_baru);
        $success_msg = 'Pengaturan keamanan berhasil disimpan.';
    }

    // ── Tab: Notifikasi ───────────────────────────────────────
    if ($tab === 'notifikasi') {
        $fields_n = ['notif_stok_kritis','notif_jadwal_dekat','notif_login_gagal','batas_stok_kritis','batas_hari_jadwal'];
        $data_lama = []; $data_baru = [];
        foreach ($fields_n as $f) {
            $data_lama[$f] = get_setting($conn, $f);
            $val = trim($_POST[$f] ?? '0');
            set_setting($conn, $f, $val);
            $data_baru[$f] = $val;
        }
        catat_audit($conn, 'UPDATE SETTINGS', 'Pengaturan Notifikasi', null, $data_lama, $data_baru);
        $success_msg = 'Pengaturan notifikasi berhasil disimpan.';
    }

    // ── Tab: Ganti Password ───────────────────────────────────
    if ($tab === 'password') {
        $pw_lama   = $_POST['pw_lama']   ?? '';
        $pw_baru   = $_POST['pw_baru']   ?? '';
        $pw_konfirm= $_POST['pw_konfirm']?? '';
        $id_user   = (int)($_SESSION['id_user'] ?? 0);

        // Baca setting keamanan dari database
        $min_pass_len   = max(1, (int) get_setting($conn, 'min_password_length', 6));
        $require_strong = get_setting($conn, 'require_strong_password', '0');

        if (!$pw_lama || !$pw_baru || !$pw_konfirm) {
            $error_msg = 'Semua field password wajib diisi.';
        } elseif ($pw_baru !== $pw_konfirm) {
            $error_msg = 'Password baru dan konfirmasi tidak cocok.';
        } elseif (strlen($pw_baru) < $min_pass_len) {
            $error_msg = "Password baru minimal $min_pass_len karakter.";
        } elseif ($require_strong == '1' && (
            !preg_match('/[A-Z]/', $pw_baru) ||
            !preg_match('/[0-9]/', $pw_baru) ||
            !preg_match('/[^A-Za-z0-9]/', $pw_baru)
        )) {
            $error_msg = 'Password harus mengandung huruf besar, angka, dan karakter spesial.';
        } else {
            $row = mysqli_fetch_assoc(mysqli_query($conn,"SELECT password FROM users WHERE id_user=$id_user LIMIT 1"));
            $hash_match = ($row && (password_verify($pw_lama, $row['password']) || $row['password'] === md5($pw_lama) || $row['password'] === $pw_lama));
            if (!$hash_match) {
                $error_msg = 'Password lama tidak sesuai.';
            } else {
                $new_hash = password_hash($pw_baru, PASSWORD_DEFAULT);
                $new_hash_e = mysqli_real_escape_string($conn, $new_hash);
                mysqli_query($conn,"UPDATE users SET password='$new_hash_e' WHERE id_user=$id_user");
                catat_audit($conn, 'GANTI PASSWORD', 'users', $id_user);
                $success_msg = 'Password berhasil diperbarui.';
            }
        }
    }

    // ── Tab: Reset Data ───────────────────────────────────────
    if ($tab === 'reset' && isset($_POST['confirm_reset'])) {
        $target = $_POST['reset_target'] ?? '';
        if ($target === 'audit_log') {
            mysqli_query($conn,"TRUNCATE TABLE audit_log");
            catat_audit($conn,'RESET DATA','audit_log');
            $success_msg = 'Audit log berhasil direset.';
        } elseif ($target === 'login_log') {
            mysqli_query($conn,"TRUNCATE TABLE login_log");
            catat_audit($conn,'RESET DATA','login_log');
            $success_msg = 'Login log berhasil direset.';
        } elseif ($target === 'notifications') {
            mysqli_query($conn,"TRUNCATE TABLE notifications");
            catat_audit($conn,'RESET DATA','notifications');
            $success_msg = 'Semua notifikasi berhasil dihapus.';
        }
    }

    // Redirect agar POST tidak terulang
    if ($success_msg) {
        $_SESSION['settings_msg'] = ['type'=>'success','text'=>$success_msg];
        header("Location: superadmin_settings.php?tab=$active_tab");
        exit;
    }
}

// Ambil flash message
if (isset($_SESSION['settings_msg'])) {
    $flash = $_SESSION['settings_msg'];
    unset($_SESSION['settings_msg']);
    if ($flash['type'] === 'success') $success_msg = $flash['text'];
}

// ── Load semua settings ───────────────────────────────────────
$s = [];
$keys = ['nama_mentor','jabatan_mentor','nama_teknisi','jabatan_teknisi','kota_ba',
         'session_timeout','max_login_attempt','lockout_duration','min_password_length','require_strong_password',
         'notif_stok_kritis','notif_jadwal_dekat','notif_login_gagal','batas_stok_kritis','batas_hari_jadwal'];
$defaults = [
    'session_timeout'       => '120',
    'max_login_attempt'     => '5',
    'lockout_duration'      => '15',
    'min_password_length'   => '6',
    'require_strong_password'=> '0',
    'notif_stok_kritis'     => '1',
    'notif_jadwal_dekat'    => '1',
    'notif_login_gagal'     => '1',
    'batas_stok_kritis'     => '1',
    'batas_hari_jadwal'     => '7',
];
foreach ($keys as $k) {
    $s[$k] = get_setting($conn, $k, $defaults[$k] ?? '');
}

// ── Info sistem ───────────────────────────────────────────────
$db_size = mysqli_fetch_assoc(mysqli_query($conn,
    "SELECT ROUND(SUM(data_length+index_length)/1024/1024,2) AS size
     FROM information_schema.TABLES WHERE table_schema='pemeliharaan_monitoring'"))['size'] ?? 0;
$total_tables = (int)mysqli_fetch_row(mysqli_query($conn,
    "SELECT COUNT(*) FROM information_schema.TABLES WHERE table_schema='pemeliharaan_monitoring'"))[0];
$last_audit = mysqli_fetch_assoc(mysqli_query($conn,"SELECT created_at FROM audit_log ORDER BY id DESC LIMIT 1"));

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Super Admin — Pengaturan Sistem</title>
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
    --sidebar-w:260px;
    --header-h:64px;
    --radius:10px;
    --radius-lg:14px;
    --shadow-sm:0 1px 3px rgba(0,0,0,0.08);
    --shadow:0 4px 16px rgba(0,0,0,0.10);
    --shadow-lg:0 12px 32px rgba(0,0,0,0.15);
}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg-base);color:var(--text-1);min-height:100vh;font-size:13.5px;line-height:1.55}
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

/* ── CARD ── */
.card{background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);margin-bottom:18px;overflow:hidden;box-shadow:var(--shadow-sm)}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:15px 20px;border-bottom:1.5px solid #93c5fd;flex-wrap:wrap;gap:8px;background:#dbeafe;}
.card-title{font-weight:700;font-size:13.5px;color:#1e3a6e;display:flex;align-items:center;gap:8px;}
.card-sub{font-size:11.5px;color:#5a6e99;margin-top:2px;}
.card-body{padding:22px 24px}

/* ── ALERT ── */
.alert{padding:12px 16px;border-radius:var(--radius);font-size:13px;font-weight:500;display:flex;align-items:center;gap:10px;margin-bottom:20px;border:1px solid transparent}
.alert-success{background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.alert-error{background:#ffe4e6;color:#9f1239;border-color:#fda4af}
.alert-warning{background:#fef3c7;color:#92400e;border-color:#fcd34d}

/* ── TABS ── */
.tabs-wrapper{display:flex;gap:20px;margin-bottom:22px;align-items:flex-start}
.tabs-nav{display:flex;flex-direction:column;gap:2px;background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);padding:10px;width:210px;flex-shrink:0;box-shadow:var(--shadow-sm);position:sticky;top:calc(var(--header-h) + 16px)}
.tabs-nav-label{font-size:9.5px;font-weight:700;color:var(--text-4);letter-spacing:.12em;text-transform:uppercase;padding:6px 10px 4px;margin-top:6px}
.tabs-nav-label:first-child{margin-top:2px}
.tabs-nav-divider{height:1px;background:var(--border-soft);margin:8px 0}
.tab-btn{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:8px;border:1px solid transparent;font-size:13px;font-weight:500;color:var(--text-2);text-decoration:none;transition:all .15s;cursor:pointer;position:relative}
.tab-btn:hover{background:#eff6ff;color:#1d4ed8}
.tab-btn.active{background:linear-gradient(135deg,#eff6ff,#dbeafe);color:#1d4ed8;border-color:#93c5fd;font-weight:700;box-shadow:var(--shadow-sm)}
.tab-btn.active::before{content:'';position:absolute;left:0;top:50%;transform:translateY(-50%);width:3px;height:20px;background:#1d4ed8;border-radius:0 3px 3px 0}
.tab-btn.danger{color:#dc2626}
.tab-btn.danger:hover{background:#fff1f2;color:#dc2626}
.tab-btn.danger.active{background:linear-gradient(135deg,#fff1f2,#ffe4e6);color:#dc2626;border-color:#fca5a5}
.tab-btn.danger.active::before{background:#dc2626}
.tab-icon-wrap{width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;background:var(--bg-raised);border:1px solid var(--border);transition:all .15s}
.tab-btn.active .tab-icon-wrap{background:rgba(59,130,246,0.12);border-color:#bfdbfe}
.tab-btn.danger.active .tab-icon-wrap{background:rgba(220,38,38,0.08);border-color:#fecdd3}
.tab-btn:hover .tab-icon-wrap{background:#dbeafe;border-color:#93c5fd}
.tab-btn.danger:hover .tab-icon-wrap{background:#ffe4e6;border-color:#fca5a5}
.tab-label{flex:1;line-height:1.3}
.tab-arrow{font-size:10px;color:var(--text-4);opacity:0;transition:opacity .15s,transform .15s;transform:translateX(-4px)}
.tab-btn.active .tab-arrow,.tab-btn:hover .tab-arrow{opacity:1;transform:translateX(0)}
.tabs-content{flex:1;min-width:0}

/* ── INFO CARDS ── */
.info-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;margin-bottom:22px}
.info-card{border-radius:var(--radius-lg);padding:18px 16px 16px;position:relative;overflow:hidden;color:#fff;box-shadow:var(--shadow);transition:transform .2s,box-shadow .2s;cursor:default}
.info-card:hover{transform:translateY(-4px);box-shadow:var(--shadow-lg)}
.info-card::after{content:'';position:absolute;top:-30px;right:-30px;width:110px;height:110px;border-radius:50%;background:rgba(255,255,255,0.12);pointer-events:none}
.info-card::before{content:'';position:absolute;bottom:-20px;left:-20px;width:80px;height:80px;border-radius:50%;background:rgba(255,255,255,0.08);pointer-events:none}
.info-card.ic-violet{background:var(--grad-violet)}
.info-card.ic-blue  {background:var(--grad-blue)}
.info-card.ic-teal  {background:linear-gradient(135deg,#0ea5e9 0%,#38bdf8 100%)}
.info-card.ic-amber {background:var(--grad-amber)}
.ic-icon-wrap{width:44px;height:44px;border-radius:12px;background:rgba(255,255,255,0.22);display:flex;align-items:center;justify-content:center;font-size:20px;margin-bottom:14px;position:relative;z-index:1;border:1px solid rgba(255,255,255,0.3)}
.ic-label{font-size:10px;font-weight:700;opacity:.85;text-transform:uppercase;letter-spacing:.04em;position:relative;z-index:1;margin-bottom:5px;white-space:normal;word-break:break-word;line-height:1.3}
.ic-value{font-size:24px;font-weight:800;line-height:1;letter-spacing:-.02em;position:relative;z-index:1}
.ic-sub{font-size:12px;opacity:.8;margin-top:5px;position:relative;z-index:1}

/* ── FORM ── */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:18px}
.form-grid-1{display:grid;grid-template-columns:1fr;gap:16px}
.form-group{display:flex;flex-direction:column;gap:5px}
.form-label{font-size:12.5px;font-weight:700;color:var(--text-2)}
.form-label span{color:#f43f5e;margin-left:2px}
.form-hint{font-size:11.5px;color:var(--text-4);margin-top:2px}
.form-input{padding:9px 13px;border:1px solid var(--border);border-radius:8px;font-size:13.5px;font-family:inherit;color:var(--text-1);background:var(--bg-surface);transition:border-color .15s,box-shadow .15s;outline:none;width:100%}
.form-input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.12)}
.form-input:disabled{background:#f8fafc;color:var(--text-3);cursor:not-allowed}
.form-select{padding:9px 13px;border:1px solid var(--border);border-radius:8px;font-size:13.5px;font-family:inherit;color:var(--text-1);background:var(--bg-surface);transition:border-color .15s;outline:none;width:100%;cursor:pointer;appearance:none;background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%23718096'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='M19 9l-7 7-7-7'/%3E%3C/svg%3E");background-repeat:no-repeat;background-position:right 10px center;background-size:16px;padding-right:36px}
.form-select:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.12)}
.form-textarea{padding:9px 13px;border:1px solid var(--border);border-radius:8px;font-size:13.5px;font-family:inherit;color:var(--text-1);background:var(--bg-surface);transition:border-color .15s;outline:none;width:100%;resize:vertical;min-height:80px}
.form-textarea:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.12)}

/* ── TOGGLE ── */
.toggle-group{display:flex;align-items:center;justify-content:space-between;padding:12px 16px;background:var(--bg-raised);border:1px solid var(--border);border-radius:var(--radius);transition:background .15s}
.toggle-group:hover{background:#f0f7ff}
.toggle-label{font-size:13px;font-weight:600;color:var(--text-1)}
.toggle-desc{font-size:11.5px;color:var(--text-3);margin-top:2px}
.toggle-switch{position:relative;width:44px;height:24px;flex-shrink:0}
.toggle-switch input{opacity:0;width:0;height:0}
.toggle-track{position:absolute;inset:0;background:#cbd5e0;border-radius:24px;cursor:pointer;transition:background .2s}
.toggle-switch input:checked + .toggle-track{background:#3b82f6}
.toggle-track::before{content:'';position:absolute;width:18px;height:18px;background:#fff;border-radius:50%;top:3px;left:3px;transition:transform .2s;box-shadow:0 1px 3px rgba(0,0,0,0.2)}
.toggle-switch input:checked + .toggle-track::before{transform:translateX(20px)}

/* ── BADGE ── */
.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:600;white-space:nowrap;border:1px solid transparent}
.badge-green{background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-blue{background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}
.badge-amber{background:#fef3c7;color:#92400e;border-color:#fcd34d}
.badge-rose{background:#ffe4e6;color:#9f1239;border-color:#fda4af}
.badge-gray{background:#f1f5f9;color:var(--text-2);border-color:var(--border)}
.badge-super{background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}
.badge-violet{background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}

/* ── BUTTON ── */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;border:1px solid transparent;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;transition:all .15s;white-space:nowrap;font-family:inherit;line-height:1}
.btn svg{width:14px;height:14px}
.btn-primary{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-color:#1d4ed8;box-shadow:0 2px 8px rgba(59,130,246,0.35)}
.btn-primary:hover{background:linear-gradient(135deg,#1e40af,#2563eb);box-shadow:0 4px 14px rgba(59,130,246,0.45)}
.btn-secondary{background:#fff;color:var(--text-2);border-color:var(--border)}
.btn-secondary:hover{background:#f0f7ff;color:#1d4ed8;border-color:#93c5fd}
.btn-danger{background:#fff1f2;color:#e11d48;border-color:#fecdd3}
.btn-danger:hover{background:#ffe4e6;border-color:#fca5a5}
.btn-sm{padding:7px 14px;font-size:12.5px}
.btn-xs{padding:5px 10px;font-size:11.5px;border-radius:6px}

/* ── DIVIDER ── */
.divider{border:none;border-top:1px solid var(--border);margin:22px 0}

/* ── TABLE ── */
.tbl-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:13px}
thead th{background:#f8fafc;color:var(--text-3);font-size:10.5px;font-weight:700;letter-spacing:.09em;text-transform:uppercase;padding:10px 16px;border-bottom:1px solid var(--border);text-align:left;white-space:nowrap}
tbody tr{border-bottom:1px solid var(--border-soft);transition:background .12s}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:#f0f7ff}
tbody td{padding:10px 16px;vertical-align:middle;color:var(--text-1)}
.text-muted{color:var(--text-3);font-size:12px}

/* ── DANGER ZONE ── */
.danger-zone{border:2px solid #fca5a5;border-radius:var(--radius-lg);overflow:hidden}
.danger-zone-header{background:#fff1f2;padding:14px 20px;border-bottom:1px solid #fecdd3;display:flex;align-items:center;gap:10px}
.danger-zone-title{font-weight:700;font-size:13.5px;color:#e11d48}
.danger-zone-body{padding:20px}
.reset-item{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;background:var(--bg-raised);border:1px solid var(--border);border-radius:var(--radius);margin-bottom:10px;flex-wrap:wrap;gap:10px}
.reset-item:last-child{margin-bottom:0}
.reset-item-info .ri-title{font-weight:600;font-size:13px;color:var(--text-1)}
.reset-item-info .ri-desc{font-size:12px;color:var(--text-3);margin-top:2px}

/* ── PASSWORD STRENGTH ── */
.pw-strength{height:4px;border-radius:4px;background:var(--border);margin-top:6px;overflow:hidden}
.pw-strength-fill{height:100%;border-radius:4px;transition:width .3s,background .3s;width:0}

/* ── INFO BLOCK ── */
.info-block{background:var(--bg-raised);border:1px solid var(--border);border-radius:var(--radius);padding:16px 18px}
.info-block-row{display:flex;align-items:flex-start;justify-content:space-between;padding:8px 0;border-bottom:1px solid var(--border-soft);gap:12px;flex-wrap:wrap}
.info-block-row:last-child{border-bottom:none;padding-bottom:0}
.info-block-row:first-child{padding-top:0}
.ibr-label{font-size:12px;font-weight:600;color:var(--text-3);flex-shrink:0;min-width:140px}
.ibr-value{font-size:12.5px;color:var(--text-1);font-weight:500;text-align:right}

/* ── RESPONSIVE ── */
@media(max-width:960px){
    .main-wrapper.pushed{margin-left:0}
    .content{padding:16px}
    .topbar{padding:0 16px}
    .form-grid{grid-template-columns:1fr}
    .role-chip,.clock-chip{display:none}
    .tabs-wrapper{flex-direction:column}
    .tabs-nav{width:100%;position:static;flex-direction:row;flex-wrap:wrap;padding:6px}
    .tabs-nav-label,.tabs-nav-divider{display:none}
    .tab-btn{padding:8px 12px;font-size:12px;flex:1;min-width:calc(50% - 4px);justify-content:center}
    .tab-label{display:none}
    .tab-arrow{display:none}
    .tab-icon-wrap{width:26px;height:26px;font-size:13px}
}
@media(max-width:600px){
    .info-grid{grid-template-columns:1fr 1fr}
}
::-webkit-scrollbar{width:5px;height:5px}
::-webkit-scrollbar-track{background:transparent}
::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}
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
        <a class="nav-item" href="superadmin_dashboard.php">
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
        <a class="nav-item active" href="superadmin_settings.php">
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

<!-- MAIN -->
<div class="main-wrapper" id="mainWrapper">

    <header class="topbar">
        <div class="topbar-left">
            <button class="hamburger-btn" id="hamburgerBtn" onclick="toggleSidebar()" type="button">
                <span class="ham-line"></span>
                <span class="ham-line"></span>
                <span class="ham-line"></span>
            </button>
            <div>
                <div class="topbar-title">⚙️ Pengaturan Sistem</div>
                <div class="topbar-sub"><?= date('l, d F Y') ?> — Konfigurasi & Preferensi Aplikasi</div>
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

        <div class="section-hd">
            <div>
                <div class="section-title">Pengaturan Sistem</div>
                <div class="section-sub">Kelola konfigurasi aplikasi, keamanan, dan preferensi sistem</div>
            </div>
            <a href="superadmin_dashboard.php" class="btn btn-secondary btn-sm">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Kembali
            </a>
        </div>

        <?php if($success_msg): ?>
        <div class="alert alert-success">✅ <?= esc($success_msg) ?></div>
        <?php endif; ?>
        <?php if($error_msg): ?>
        <div class="alert alert-error">❌ <?= esc($error_msg) ?></div>
        <?php endif; ?>

        <!-- INFO CARDS -->
        <div class="info-grid">
            <div class="info-card ic-violet">
                <div class="ic-icon-wrap">🗄️</div>
                <div class="ic-label">Ukuran Database</div>
                <div class="ic-value"><?= $db_size ?> MB</div>
                <div class="ic-sub"><?= $total_tables ?> tabel aktif</div>
            </div>
            <div class="info-card ic-blue">
                <div class="ic-icon-wrap">🐘</div>
                <div class="ic-label">PHP Version</div>
                <div class="ic-value"><?= PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION ?></div>
                <div class="ic-sub"><?= php_uname('s') ?></div>
            </div>
            <div class="info-card ic-teal">
                <div class="ic-icon-wrap">⏱️</div>
                <div class="ic-label">Server Time</div>
                <div class="ic-value" style="font-size:22px"><?= date('H:i:s') ?></div>
                <div class="ic-sub"><?= date('d M Y') ?></div>
            </div>
            <div class="info-card ic-amber">
                <div class="ic-icon-wrap">📋</div>
                <div class="ic-label">Audit Terakhir</div>
                <div class="ic-value" style="font-size:20px"><?= $last_audit ? date('d/m/y', strtotime($last_audit['created_at'])) : '—' ?></div>
                <div class="ic-sub"><?= $last_audit ? time_ago($last_audit['created_at']) : 'Belum ada' ?></div>
            </div>
        </div>

        <!-- TABS LAYOUT -->
        <div class="tabs-wrapper">

        <!-- Sidebar Nav -->
        <nav class="tabs-nav">
            <div class="tabs-nav-label">Konfigurasi</div>
            <a href="?tab=profil" class="tab-btn <?= $active_tab==='profil' ? 'active' : '' ?>">
                <span class="tab-icon-wrap">🏢</span>
                <span class="tab-label">Profil Sistem</span>
                <span class="tab-arrow">›</span>
            </a>
            <a href="?tab=keamanan" class="tab-btn <?= $active_tab==='keamanan' ? 'active' : '' ?>">
                <span class="tab-icon-wrap">🔒</span>
                <span class="tab-label">Keamanan</span>
                <span class="tab-arrow">›</span>
            </a>
            <a href="?tab=notifikasi" class="tab-btn <?= $active_tab==='notifikasi' ? 'active' : '' ?>">
                <span class="tab-icon-wrap">🔔</span>
                <span class="tab-label">Notifikasi</span>
                <span class="tab-arrow">›</span>
            </a>
            <a href="?tab=password" class="tab-btn <?= $active_tab==='password' ? 'active' : '' ?>">
                <span class="tab-icon-wrap">🔑</span>
                <span class="tab-label">Ganti Password</span>
                <span class="tab-arrow">›</span>
            </a>
            <div class="tabs-nav-divider"></div>
            <div class="tabs-nav-label">Informasi</div>
            <a href="?tab=info" class="tab-btn <?= $active_tab==='info' ? 'active' : '' ?>">
                <span class="tab-icon-wrap">ℹ️</span>
                <span class="tab-label">Info Sistem</span>
                <span class="tab-arrow">›</span>
            </a>
            <div class="tabs-nav-divider"></div>
            <div class="tabs-nav-label">Berbahaya</div>
            <a href="?tab=reset" class="tab-btn danger <?= $active_tab==='reset' ? 'active' : '' ?>">
                <span class="tab-icon-wrap">🗑️</span>
                <span class="tab-label">Reset Data</span>
                <span class="tab-arrow">›</span>
            </a>
        </nav>

        <!-- Tab Content -->
        <div class="tabs-content">

        <!-- ══ TAB: PROFIL SISTEM ══ -->
        <?php if($active_tab === 'profil'): ?>
        <form method="POST" action="?tab=profil">
            <input type="hidden" name="tab" value="profil">

           
            <div class="card" style="margin-bottom:18px">
                <div class="card-header">
                    <div>
                        <div class="card-title">👤 Profil Mentor & Teknisi</div>
                        <div class="card-sub">Ditampilkan di Berita Acara (BA) dokumen laporan</div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Nama Mentor</label>
                            <input type="text" name="nama_mentor" class="form-input" value="<?= esc($s['nama_mentor']) ?>" placeholder="Nama Mentor">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Jabatan Mentor</label>
                            <input type="text" name="jabatan_mentor" class="form-input" value="<?= esc($s['jabatan_mentor']) ?>" placeholder="Jabatan / Posisi">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nama Teknisi</label>
                            <input type="text" name="nama_teknisi" class="form-input" value="<?= esc($s['nama_teknisi']) ?>" placeholder="Nama Teknisi">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Jabatan Teknisi</label>
                            <input type="text" name="jabatan_teknisi" class="form-input" value="<?= esc($s['jabatan_teknisi']) ?>" placeholder="Jabatan / Posisi">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Kota (untuk BA)</label>
                            <input type="text" name="kota_ba" class="form-input" value="<?= esc($s['kota_ba']) ?>" placeholder="Gresik">
                            <div class="form-hint">Nama kota yang dicantumkan di header Berita Acara</div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:10px">
                <a href="?tab=profil" class="btn btn-secondary">Batalkan</a>
                <button type="submit" class="btn btn-primary">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Simpan Perubahan
                </button>
            </div>
        </form>

        <!-- ══ TAB: KEAMANAN ══ -->
        <?php elseif($active_tab === 'keamanan'): ?>
        <form method="POST" action="?tab=keamanan">
            <input type="hidden" name="tab" value="keamanan">
            <div class="card" style="margin-bottom:18px">
                <div class="card-header">
                    <div>
                        <div class="card-title">🔒 Konfigurasi Keamanan Login</div>
                        <div class="card-sub">Atur batas percobaan, durasi kunci, dan kekuatan password</div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-grid" style="margin-bottom:20px">
                        <div class="form-group">
                            <label class="form-label">Batas Percobaan Login Gagal</label>
                            <input type="number" name="max_login_attempt" class="form-input" value="<?= esc($s['max_login_attempt']) ?>" min="1" max="20">
                            <div class="form-hint">Jumlah maksimum percobaan login gagal sebelum akun dikunci (default: 5)</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Durasi Kunci Akun (menit)</label>
                            <input type="number" name="lockout_duration" class="form-input" value="<?= esc($s['lockout_duration']) ?>" min="1" max="1440">
                            <div class="form-hint">Berapa menit akun terkunci setelah melebihi batas percobaan (default: 15)</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Timeout Sesi (menit)</label>
                            <input type="number" name="session_timeout" class="form-input" value="<?= esc($s['session_timeout']) ?>" min="5" max="480">
                            <div class="form-hint">Sesi otomatis berakhir setelah tidak aktif selama X menit (default: 120)</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Panjang Password Minimum</label>
                            <input type="number" name="min_password_length" class="form-input" value="<?= esc($s['min_password_length']) ?>" min="4" max="32">
                            <div class="form-hint">Minimal karakter untuk password user baru (default: 6)</div>
                        </div>
                    </div>

                    <hr class="divider" style="margin-top:0">

                    <div style="display:flex;flex-direction:column;gap:10px">
                        <div class="toggle-group">
                            <div>
                                <div class="toggle-label">🔐 Wajib Password Kuat</div>
                                <div class="toggle-desc">Password harus mengandung huruf besar, angka, dan karakter khusus</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="require_strong_password" value="1" <?= $s['require_strong_password'] == '1' ? 'checked' : '' ?>>
                                <span class="toggle-track"></span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="alert alert-warning">
                ⚠️ Perubahan pengaturan keamanan tidak berlaku surut untuk sesi yang sedang aktif. Pengguna yang sedang login tidak terpengaruh.
            </div>

            <div style="display:flex;justify-content:flex-end;gap:10px">
                <a href="?tab=keamanan" class="btn btn-secondary">Batalkan</a>
                <button type="submit" class="btn btn-primary">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Simpan Keamanan
                </button>
            </div>
        </form>

        <!-- ══ TAB: NOTIFIKASI ══ -->
        <?php elseif($active_tab === 'notifikasi'): ?>
        <form method="POST" action="?tab=notifikasi">
            <input type="hidden" name="tab" value="notifikasi">
            <div class="card" style="margin-bottom:18px">
                <div class="card-header">
                    <div>
                        <div class="card-title">🔔 Pengaturan Notifikasi Sistem</div>
                        <div class="card-sub">Tentukan trigger notifikasi otomatis yang masuk ke panel Super Admin</div>
                    </div>
                </div>
                <div class="card-body">
                    <div style="display:flex;flex-direction:column;gap:10px;margin-bottom:22px">
                        <div class="toggle-group">
                            <div>
                                <div class="toggle-label">📦 Notifikasi Stok Kritis</div>
                                <div class="toggle-desc">Kirim notifikasi saat stok barang mencapai batas kritis</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="notif_stok_kritis" value="1" <?= $s['notif_stok_kritis'] == '1' ? 'checked' : '' ?>>
                                <span class="toggle-track"></span>
                            </label>
                        </div>
                        <div class="toggle-group">
                            <div>
                                <div class="toggle-label">📅 Notifikasi Jadwal Mendatang</div>
                                <div class="toggle-desc">Ingatkan jadwal maintenance yang akan segera jatuh tempo</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="notif_jadwal_dekat" value="1" <?= $s['notif_jadwal_dekat'] == '1' ? 'checked' : '' ?>>
                                <span class="toggle-track"></span>
                            </label>
                        </div>
                        <div class="toggle-group">
                            <div>
                                <div class="toggle-label">🚨 Notifikasi Login Gagal</div>
                                <div class="toggle-desc">Alert saat ada percobaan login yang gagal berulang</div>
                            </div>
                            <label class="toggle-switch">
                                <input type="checkbox" name="notif_login_gagal" value="1" <?= $s['notif_login_gagal'] == '1' ? 'checked' : '' ?>>
                                <span class="toggle-track"></span>
                            </label>
                        </div>
                    </div>

                    <hr class="divider" style="margin-top:0">
                    <div style="font-size:12px;font-weight:700;color:var(--text-3);margin-bottom:12px;text-transform:uppercase;letter-spacing:.08em">Ambang Batas Trigger</div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Batas Stok Kritis (unit)</label>
                            <input type="number" name="batas_stok_kritis" class="form-input" value="<?= esc($s['batas_stok_kritis']) ?>" min="0" max="100">
                            <div class="form-hint">Notifikasi stok kritis muncul saat stok ≤ nilai ini (default: 1)</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Batas Hari Jadwal (hari)</label>
                            <input type="number" name="batas_hari_jadwal" class="form-input" value="<?= esc($s['batas_hari_jadwal']) ?>" min="1" max="30">
                            <div class="form-hint">Notifikasi muncul X hari sebelum jadwal maintenance (default: 7)</div>
                        </div>
                    </div>
                </div>
            </div>

            <div style="display:flex;justify-content:flex-end;gap:10px">
                <a href="?tab=notifikasi" class="btn btn-secondary">Batalkan</a>
                <button type="submit" class="btn btn-primary">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Simpan Notifikasi
                </button>
            </div>
        </form>

        <!-- ══ TAB: GANTI PASSWORD ══ -->
        <?php elseif($active_tab === 'password'): ?>
        <form method="POST" action="?tab=password" id="pw-form">
            <input type="hidden" name="tab" value="password">
            <div class="card" style="margin-bottom:18px;max-width:520px">
                <div class="card-header">
                    <div>
                        <div class="card-title">🔑 Ganti Password Akun</div>
                        <div class="card-sub">Perbarui password akun Super Admin Anda</div>
                    </div>
                </div>
                <div class="card-body">
                    <div class="form-grid-1">
                        <div class="form-group">
                            <label class="form-label">Password Lama <span>*</span></label>
                            <input type="password" name="pw_lama" class="form-input" required autocomplete="current-password" placeholder="••••••••">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Password Baru <span>*</span></label>
                            <input type="password" name="pw_baru" id="pw_baru" class="form-input" required autocomplete="new-password" placeholder="••••••••" oninput="checkStrength(this.value)">
                            <div class="pw-strength"><div class="pw-strength-fill" id="pw-strength-fill"></div></div>
                            <div class="form-hint" id="pw-strength-label">Minimal <?= (int)get_setting($conn,'min_password_length',6) ?> karakter<?= get_setting($conn,'require_strong_password','0')=='1' ? ', harus ada huruf besar, angka &amp; karakter spesial' : '' ?></div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Konfirmasi Password Baru <span>*</span></label>
                            <input type="password" name="pw_konfirm" id="pw_konfirm" class="form-input" required autocomplete="new-password" placeholder="••••••••" oninput="checkMatch()">
                            <div class="form-hint" id="pw-match-label"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="alert alert-warning" style="max-width:520px">
                🔒 Setelah mengganti password, Anda akan tetap login. Harap simpan password baru di tempat yang aman.
            </div>

            <div style="display:flex;gap:10px;margin-top:18px">
                <a href="?tab=password" class="btn btn-secondary">Batalkan</a>
                <button type="submit" class="btn btn-primary">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z"/></svg>
                    Update Password
                </button>
            </div>
        </form>

        <!-- ══ TAB: INFO SISTEM ══ -->
        <?php elseif($active_tab === 'info'): ?>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-bottom:18px" class="resp-grid">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">🖥️ Informasi Server</div>
                </div>
                <div class="card-body">
                    <div class="info-block">
                        <div class="info-block-row">
                            <span class="ibr-label">PHP Version</span>
                            <span class="ibr-value"><span class="badge badge-green"><?= phpversion() ?></span></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Web Server</span>
                            <span class="ibr-value"><?= esc($_SERVER['SERVER_SOFTWARE'] ?? 'Apache') ?></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Operating System</span>
                            <span class="ibr-value"><?= PHP_OS ?></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Server Time</span>
                            <span class="ibr-value"><?= date('d M Y H:i:s') ?></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Memory Limit</span>
                            <span class="ibr-value"><?= ini_get('memory_limit') ?></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Max Upload Size</span>
                            <span class="ibr-value"><?= ini_get('upload_max_filesize') ?></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Session Status</span>
                            <span class="ibr-value"><span class="badge badge-green">✅ Aktif</span></span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div class="card-title">🗄️ Informasi Database</div>
                </div>
                <div class="card-body">
                    <div class="info-block">
                        <div class="info-block-row">
                            <span class="ibr-label">Database</span>
                            <span class="ibr-value"><span class="badge badge-blue">pemeliharaan_monitoring</span></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">MySQL Version</span>
                            <span class="ibr-value"><?= esc(mysqli_get_server_info($conn)) ?></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Jumlah Tabel</span>
                            <span class="ibr-value"><?= $total_tables ?> tabel</span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Ukuran DB</span>
                            <span class="ibr-value"><strong><?= $db_size ?> MB</strong></span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Charset</span>
                            <span class="ibr-value">utf8mb4</span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Host</span>
                            <span class="ibr-value">localhost</span>
                        </div>
                        <div class="info-block-row">
                            <span class="ibr-label">Koneksi</span>
                            <span class="ibr-value"><span class="badge badge-green">✅ Tersambung</span></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:18px">
            <div class="card-header">
                <div class="card-title">📊 Statistik Data Sistem</div>
            </div>
            <div class="card-body">
                <?php
                $stats_tables = [
                    ['users','id_user','👥 Users','badge-blue'],
                    ['jadwal_maintenance','id_jadwal','🛠️ Jadwal Maintenance','badge-teal'],
                    ['barang','id_barang','📦 Barang','badge-green'],
                    ['audit_log','id','📋 Audit Log','badge-violet'],
                    ['login_log','id','🔐 Login Log','badge-amber'],
                    ['notifications','id','🔔 Notifikasi','badge-rose'],
                    ['app_settings','id','⚙️ Settings','badge-gray'],
                ];
                ?>
                <?php
                        $stat_styles = [
                            'users'               => ['bg'=>'linear-gradient(135deg,#3b82f6,#60a5fa)',   'shadow'=>'rgba(59,130,246,0.35)'],
                            'jadwal_maintenance'  => ['bg'=>'linear-gradient(135deg,#0ea5e9,#38bdf8)',   'shadow'=>'rgba(14,165,233,0.35)'],
                            'barang'              => ['bg'=>'linear-gradient(135deg,#10b981,#34d399)',   'shadow'=>'rgba(16,185,129,0.35)'],
                            'audit_log'           => ['bg'=>'linear-gradient(135deg,#8b5cf6,#a78bfa)',   'shadow'=>'rgba(139,92,246,0.35)'],
                            'login_log'           => ['bg'=>'linear-gradient(135deg,#f59e0b,#fbbf24)',   'shadow'=>'rgba(245,158,11,0.35)'],
                            'notifications'       => ['bg'=>'linear-gradient(135deg,#f43f5e,#fb7185)',   'shadow'=>'rgba(244,63,94,0.35)'],
                            'app_settings'        => ['bg'=>'linear-gradient(135deg,#64748b,#94a3b8)',   'shadow'=>'rgba(100,116,139,0.35)'],
                        ];
                        ?>
                        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px">
                        <?php foreach($stats_tables as [$tbl,$pk,$label,$bc]):
                            $st = $stat_styles[$tbl] ?? ['bg'=>'linear-gradient(135deg,#64748b,#94a3b8)','shadow'=>'rgba(100,116,139,0.3)'];
                    $cnt_q = @mysqli_query($conn,"SELECT COUNT(*) FROM `$tbl`");
                    $cnt   = $cnt_q ? (int)mysqli_fetch_row($cnt_q)[0] : '—';
                    // Cek apakah kolom created_at ada sebelum query
                    $col_check = @mysqli_query($conn,"SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='pemeliharaan_monitoring' AND TABLE_NAME='$tbl' AND COLUMN_NAME='created_at' LIMIT 1");
                    $has_created_at = ($col_check && mysqli_num_rows($col_check) > 0);
                    $latest = null;
                    if ($has_created_at) {
                        $latest_q = @mysqli_query($conn,"SELECT MAX(created_at) as t FROM `$tbl`");
                        $latest = $latest_q ? (mysqli_fetch_assoc($latest_q)['t'] ?? null) : null;
                    }
                ?>
                <div style="background:<?= $st['bg'] ?>;border-radius:var(--radius);padding:16px 18px;color:#fff;box-shadow:0 4px 16px <?= $st['shadow'] ?>;position:relative;overflow:hidden;transition:transform .2s;" onmouseover="this.style.transform='translateY(-4px)'" onmouseout="this.style.transform='translateY(0)'">
                    <div style="position:absolute;top:-18px;right:-18px;width:72px;height:72px;border-radius:50%;background:rgba(255,255,255,0.12);pointer-events:none;"></div>
                    <?php
    $parts = explode(' ', $label, 2);
    $emoji_stat = $parts[0] ?? '';
    $text_stat  = $parts[1] ?? $label;
?>
<div style="font-size:24px;margin-bottom:6px;position:relative;z-index:1;"><?= $emoji_stat ?></div>
<div style="font-size:11px;font-weight:700;opacity:.85;text-transform:uppercase;letter-spacing:.08em;margin-bottom:4px;position:relative;z-index:1;"><?= esc($text_stat) ?></div>
                    <div style="font-size:28px;font-weight:800;line-height:1;letter-spacing:-.03em;position:relative;z-index:1;"><?= number_format($cnt) ?></div>
                    <div style="font-size:11px;opacity:.75;margin-top:5px;position:relative;z-index:1;">record<?= $cnt != 1 ? 's' : '' ?><?= $latest ? ' · '.date('d/m/y', strtotime($latest)) : '' ?></div>
                </div>
                <?php endforeach; ?>
                </div>
            </div>
        </div>

       
        <!-- ══ TAB: RESET DATA ══ -->
        <?php elseif($active_tab === 'reset'): ?>
        <div class="alert alert-warning">
            ⚠️ <strong>Perhatian!</strong> Operasi reset bersifat permanen dan tidak dapat dibatalkan. Pastikan Anda sudah melakukan backup data sebelum melanjutkan.
        </div>

        <div class="danger-zone">
            <div class="danger-zone-header">
                <span style="font-size:18px">🚨</span>
                <div>
                    <div class="danger-zone-title">Zona Berbahaya — Reset Data</div>
                    <div style="font-size:11.5px;color:#f87171;margin-top:2px">Tindakan di bawah ini tidak dapat dibatalkan</div>
                </div>
            </div>
            <div class="danger-zone-body">

                <!-- Reset Audit Log -->
                <div class="reset-item">
                    <div class="reset-item-info">
                        <div class="ri-title">📋 Reset Audit Log</div>
                        <div class="ri-desc">Hapus seluruh riwayat audit trail sistem. Data perubahan tidak dapat dipulihkan.</div>
                        <div style="margin-top:6px">
                            <?php $cnt_al = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM audit_log"))[0]; ?>
                            <span class="badge badge-amber"><?= number_format($cnt_al) ?> record</span>
                        </div>
                    </div>
                    <form method="POST" action="?tab=reset" onsubmit="return confirmReset('seluruh Audit Log (<?= $cnt_al ?> record)')">
                        <input type="hidden" name="tab" value="reset">
                        <input type="hidden" name="reset_target" value="audit_log">
                        <input type="hidden" name="confirm_reset" value="1">
                        <button type="submit" class="btn btn-danger btn-sm">🗑️ Reset Audit Log</button>
                    </form>
                </div>

                <!-- Reset Login Log -->
                <div class="reset-item">
                    <div class="reset-item-info">
                        <div class="ri-title">🔐 Reset Login Log</div>
                        <div class="ri-desc">Hapus seluruh riwayat aktivitas login dan logout semua pengguna.</div>
                        <div style="margin-top:6px">
                            <?php $cnt_ll = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log"))[0]; ?>
                            <span class="badge badge-amber"><?= number_format($cnt_ll) ?> record</span>
                        </div>
                    </div>
                    <form method="POST" action="?tab=reset" onsubmit="return confirmReset('seluruh Login Log (<?= $cnt_ll ?> record)')">
                        <input type="hidden" name="tab" value="reset">
                        <input type="hidden" name="reset_target" value="login_log">
                        <input type="hidden" name="confirm_reset" value="1">
                        <button type="submit" class="btn btn-danger btn-sm">🗑️ Reset Login Log</button>
                    </form>
                </div>

                <!-- Hapus Notifikasi -->
                <div class="reset-item">
                    <div class="reset-item-info">
                        <div class="ri-title">🔔 Hapus Semua Notifikasi</div>
                        <div class="ri-desc">Bersihkan seluruh notifikasi sistem yang ada di panel semua role.</div>
                        <div style="margin-top:6px">
                            <?php $cnt_nf = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM notifications"))[0]; ?>
                            <span class="badge badge-amber"><?= number_format($cnt_nf) ?> notifikasi</span>
                        </div>
                    </div>
                    <form method="POST" action="?tab=reset" onsubmit="return confirmReset('seluruh Notifikasi (<?= $cnt_nf ?> item)')">
                        <input type="hidden" name="tab" value="reset">
                        <input type="hidden" name="reset_target" value="notifications">
                        <input type="hidden" name="confirm_reset" value="1">
                        <button type="submit" class="btn btn-danger btn-sm">🗑️ Hapus Notifikasi</button>
                    </form>
                </div>

            </div>
        </div>
        <?php endif; ?>

        </div><!-- /.tabs-content -->
        </div><!-- /.tabs-wrapper -->

    </main>
</div>

<script>
// ── Sidebar ────────────────────────────────────────────────────
const sidebar      = document.getElementById('sidebar');
const mainWrapper  = document.getElementById('mainWrapper');
const hamburgerBtn = document.getElementById('hamburgerBtn');
const overlay      = document.getElementById('overlay');
function isMobile() { return window.innerWidth <= 960; }
function openSidebar() { sidebar.classList.add('open'); hamburgerBtn.classList.add('active'); if (!isMobile()) mainWrapper.classList.add('pushed'); else overlay.classList.add('show'); }
function closeSidebar() { sidebar.classList.remove('open'); hamburgerBtn.classList.remove('active'); mainWrapper.classList.remove('pushed'); overlay.classList.remove('show'); }
function toggleSidebar() { sidebar.classList.contains('open') ? closeSidebar() : openSidebar(); }
function closeMobileSidebar() { closeSidebar(); }
window.addEventListener('resize', () => { if (isMobile()) mainWrapper.classList.remove('pushed'); });

// ── Clock ──────────────────────────────────────────────────────
function updateClock() {
    const el = document.getElementById('live-clock');
    if (el) el.textContent = new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit',second:'2-digit'}) + ' WIB';
}
setInterval(updateClock, 1000);
updateClock();

// ── Password Strength ──────────────────────────────────────────
function checkStrength(val) {
    const fill  = document.getElementById('pw-strength-fill');
    const label = document.getElementById('pw-strength-label');
    if (!fill) return;
    const minLen = <?= (int)get_setting($conn,'min_password_length',6) ?>;
    const needStrong = <?= get_setting($conn,'require_strong_password','0')=='1' ? 'true' : 'false' ?>;
    let score = 0;
    if (val.length >= minLen) score++;
    if (val.length >= 10)     score++;
    if (/[A-Z]/.test(val))   score++;
    if (/[0-9]/.test(val))   score++;
    if (/[^A-Za-z0-9]/.test(val)) score++;
    const hintBase = `Minimal ${minLen} karakter` + (needStrong ? ', huruf besar + angka + karakter spesial' : '');
    const levels = [
        {pct:'0%',   color:'#e2e8f0', text: hintBase},
        {pct:'20%',  color:'#f43f5e', text:'Sangat lemah'},
        {pct:'40%',  color:'#f59e0b', text:'Lemah'},
        {pct:'60%',  color:'#eab308', text:'Sedang'},
        {pct:'80%',  color:'#10b981', text:'Kuat'},
        {pct:'100%', color:'#059669', text:'Sangat kuat ✅'},
    ];
    const lv = val.length === 0 ? levels[0] : levels[Math.min(score, 5)];
    fill.style.width = lv.pct;
    fill.style.background = lv.color;
    label.textContent = lv.text;
    label.style.color = lv.color === '#e2e8f0' ? 'var(--text-4)' : lv.color;
}

function checkMatch() {
    const baru   = document.getElementById('pw_baru');
    const konfirm= document.getElementById('pw_konfirm');
    const label  = document.getElementById('pw-match-label');
    if (!baru || !konfirm || !label) return;
    if (konfirm.value === '') { label.textContent = ''; return; }
    if (baru.value === konfirm.value) {
        label.textContent = '✅ Password cocok';
        label.style.color = '#10b981';
    } else {
        label.textContent = '❌ Password tidak cocok';
        label.style.color = '#f43f5e';
    }
}

// ── Reset Confirm ──────────────────────────────────────────────
function confirmReset(target) {
    return confirm(`⚠️ KONFIRMASI RESET\n\nAnda akan menghapus ${target}.\n\nTindakan ini TIDAK DAPAT DIBATALKAN.\n\nLanjutkan?`);
}

// ── Auto-dismiss alert ─────────────────────────────────────────
window.addEventListener('load', () => {
    const alerts = document.querySelectorAll('.alert-success');
    alerts.forEach(el => {
        setTimeout(() => {
            el.style.transition = 'opacity .5s,transform .5s';
            el.style.opacity = '0';
            el.style.transform = 'translateY(-6px)';
            setTimeout(() => el.remove(), 500);
        }, 4000);
    });

    // Responsive grid for info tab
    const rg = document.querySelector('.resp-grid');
    if (rg && window.innerWidth <= 768) rg.style.gridTemplateColumns = '1fr';
});
</script>
</body>
</html>