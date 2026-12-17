<?php
// ================================================================
// SUPER ADMIN — Manajemen User (CRUD lengkap)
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

// Pastikan kolom is_active ada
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

// ── PROSES HAPUS ─────────────────────────────────────────────
if (isset($_POST['hapus_id'])) {
    $hid = (int)$_POST['hapus_id'];
    // Jangan hapus diri sendiri
    if ($hid === (int)($_SESSION['id_user'] ?? 0)) {
        $_SESSION['flash'] = ['type'=>'danger','msg'=>'Tidak bisa menghapus akun yang sedang login.'];
    } else {
        $old = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id_user=$hid"));
        if ($old) {
            mysqli_query($conn, "DELETE FROM users WHERE id_user=$hid");
            catat_audit($conn, 'HAPUS USER', 'users', $hid, ['username'=>$old['username'],'role'=>$old['role']]);
            $_SESSION['flash'] = ['type'=>'success','msg'=>'User "'.$old['username'].'" berhasil dihapus.'];
        }
    }
    header("Location: superadmin_users.php");
    exit;
}

// ── PROSES TOGGLE AKTIF ───────────────────────────────────────
if (isset($_POST['toggle_id'])) {
    $tid     = (int)$_POST['toggle_id'];
    $row     = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id_user=$tid"));
    if ($row) {
        $new_status = $row['is_active'] ? 0 : 1;
        mysqli_query($conn, "UPDATE users SET is_active=$new_status WHERE id_user=$tid");
        catat_audit($conn, 'TOGGLE USER', 'users', $tid, ['is_active'=>$row['is_active']], ['is_active'=>$new_status]);
        $_SESSION['flash'] = ['type'=>'success','msg'=>'Status user "'.$row['username'].'" diperbarui.'];
    }
    header("Location: superadmin_users.php");
    exit;
}

// ── PROSES SIMPAN (TAMBAH / EDIT) ────────────────────────────
$error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_user'])) {
    $id_user_f = (int)($_POST['id_user_f'] ?? 0);
    $username  = trim($_POST['username'] ?? '');
    $role      = trim($_POST['role'] ?? '');
    $password  = trim($_POST['password'] ?? '');
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    // Validasi
    if ($username === '' || $role === '') {
        $error_msg = 'Username dan Role wajib diisi.';
    } elseif ($id_user_f === 0 && $password === '') {
        $error_msg = 'Password wajib diisi untuk user baru.';
    } elseif (!in_array($role, ['Super Admin','Admin','Staff'])) {
        $error_msg = 'Role tidak valid.';
    } else {
        $username_e = mysqli_real_escape_string($conn, $username);
        $role_e     = mysqli_real_escape_string($conn, $role);

        if ($id_user_f > 0) {
            // EDIT — cek duplikat username (kecuali diri sendiri)
            $dup = mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM users WHERE username='$username_e' AND id_user!=$id_user_f"));
            if ($dup[0] > 0) {
                $error_msg = 'Username sudah digunakan oleh user lain.';
            } else {
                $old = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id_user=$id_user_f"));
                if ($password !== '') {
                    $pass_e = mysqli_real_escape_string($conn, $password);
                    mysqli_query($conn, "UPDATE users SET username='$username_e', role='$role_e', password='$pass_e', is_active=$is_active WHERE id_user=$id_user_f");
                } else {
                    mysqli_query($conn, "UPDATE users SET username='$username_e', role='$role_e', is_active=$is_active WHERE id_user=$id_user_f");
                }
                $new = mysqli_fetch_assoc(mysqli_query($conn, "SELECT id_user,username,role,is_active FROM users WHERE id_user=$id_user_f"));
                catat_audit($conn, 'EDIT USER', 'users', $id_user_f,
                    ['username'=>$old['username'],'role'=>$old['role']],
                    ['username'=>$new['username'],'role'=>$new['role']]);
                $_SESSION['flash'] = ['type'=>'success','msg'=>'User "'.$username.'" berhasil diperbarui.'];
                header("Location: superadmin_users.php");
                exit;
            }
        } else {
            // TAMBAH — cek duplikat
            $dup = mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM users WHERE username='$username_e'"));
            if ($dup[0] > 0) {
                $error_msg = 'Username sudah digunakan. Pilih username lain.';
            } else {
                $pass_e = mysqli_real_escape_string($conn, $password);
                mysqli_query($conn, "INSERT INTO users (username, password, role, is_active) VALUES ('$username_e','$pass_e','$role_e',$is_active)");
                $new_id = (int)mysqli_insert_id($conn);
                catat_audit($conn, 'TAMBAH USER', 'users', $new_id, null, ['username'=>$username,'role'=>$role]);
                $_SESSION['flash'] = ['type'=>'success','msg'=>'User baru "'.$username.'" ('.$role.') berhasil ditambahkan.'];
                header("Location: superadmin_users.php");
                exit;
            }
        }
    }
}

// ── MODE EDIT ─────────────────────────────────────────────────
$edit_data = null;
if (isset($_GET['edit']) && (int)$_GET['edit'] > 0) {
    $eid       = (int)$_GET['edit'];
    $edit_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM users WHERE id_user=$eid"));
}

$show_form = (isset($_GET['action']) && $_GET['action'] === 'add') || $edit_data !== null || $error_msg !== '';

// ── FLASH ─────────────────────────────────────────────────────
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ── SEARCH ────────────────────────────────────────────────────
$q            = trim($_GET['q'] ?? '');
$filter_role  = trim($_GET['filter_role'] ?? '');
$where_parts  = [];
if ($q !== '')           $where_parts[] = "username LIKE '%".mysqli_real_escape_string($conn,$q)."%'";
if ($filter_role !== '') $where_parts[] = "role='".mysqli_real_escape_string($conn,$filter_role)."'";
$where_sql    = $where_parts ? 'WHERE '.implode(' AND ',$where_parts) : '';

// ── DATA ──────────────────────────────────────────────────────
$users_result = mysqli_query($conn, "
    SELECT u.*,
           IFNULL(l.last_login_time, u.last_login) as last_login_time,
           IFNULL(l.total_login, 0) as total_login
    FROM users u
    LEFT JOIN (
        SELECT username, MAX(login_at) as last_login_time, COUNT(*) as total_login
        FROM login_log WHERE status='success'
        GROUP BY username
    ) l ON u.username = l.username
    $where_sql
    ORDER BY FIELD(u.role,'Super Admin','Admin','Staff'), u.id_user ASC");
$users_list = [];
while ($r = mysqli_fetch_assoc($users_result)) $users_list[] = $r;

$total_users = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM users"))[0];
$admin_count = count(array_filter($users_list, fn($u) => $u['role'] === 'Admin'));
$staff_count = count(array_filter($users_list, fn($u) => $u['role'] === 'Staff'));
$super_count = count(array_filter($users_list, fn($u) => $u['role'] === 'Super Admin'));
$active_count= count(array_filter($users_list, fn($u) => ($u['is_active']??1) == 1));

$notif_unread = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM notifications WHERE to_role='Super Admin' AND is_read=0"))[0];
$stok_kritis  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang WHERE stok<=1"))[0];
$total_audit  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM audit_log"))[0];
$logins_today = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE() AND status='success'"))[0];
$jadwal_dekat = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"))[0];

function time_ago($ts) {
    if (!$ts) return '<span style="color:#a0aec0">Belum pernah</span>';
    $diff = time() - strtotime($ts);
    if ($diff < 60)    return $diff.'d lalu';
    if ($diff < 3600)  return floor($diff/60).'m lalu';
    if ($diff < 86400) return floor($diff/3600).'j lalu';
    return date('d/m/y H:i', strtotime($ts));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manajemen User — Super Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
    --bg-base:#f0f4f8;--bg-surface:#ffffff;--bg-raised:#f8fafc;
    --border:#e2e8f0;--border-soft:#edf2f7;
    --text-1:#1a202c;--text-2:#4a5568;--text-3:#718096;--text-4:#a0aec0;
    --grad-blue:linear-gradient(135deg,#3b82f6 0%,#60a5fa 100%);
    --grad-green:linear-gradient(135deg,#10b981 0%,#34d399 100%);
    --grad-violet:linear-gradient(135deg,#8b5cf6 0%,#a78bfa 100%);
    --grad-amber:linear-gradient(135deg,#f59e0b 0%,#fbbf24 100%);
    --sidebar-w:260px;--header-h:64px;--radius:10px;--radius-lg:14px;
    --shadow-sm:0 1px 3px rgba(0,0,0,0.08);--shadow:0 4px 16px rgba(0,0,0,0.10);--shadow-lg:0 12px 32px rgba(0,0,0,0.15);
}
body{font-family:'Plus Jakarta Sans',sans-serif;background:var(--bg-base);color:var(--text-1);min-height:100vh;font-size:13.5px;line-height:1.55;}
.overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.45);z-index:290;backdrop-filter:blur(2px);}
.overlay.show{display:block}

/* SIDEBAR */
.sidebar{width:var(--sidebar-w);background:var(--bg-surface);border-right:1px solid var(--border);min-height:100vh;position:fixed;top:0;left:0;bottom:0;display:flex;flex-direction:column;z-index:300;box-shadow:4px 0 24px rgba(0,0,0,0.08);transition:transform .3s cubic-bezier(.4,0,.2,1);transform:translateX(calc(-1 * var(--sidebar-w)));}
.sidebar.open{transform:translateX(0)}
.sb-logo-area{padding:18px 20px 14px;border-bottom:1px solid var(--border);background:linear-gradient(135deg,#1d4ed8 0%,#3b82f6 100%);flex-shrink:0;}
.sb-logo{display:flex;align-items:center;gap:12px}
.sb-logo-mark{width:42px;height:42px;background:rgba(255,255,255,0.2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;color:#fff;border:2px solid rgba(255,255,255,0.35);}
.sb-app-name{font-weight:700;font-size:14px;color:#fff}
.sb-app-sub{font-size:11px;color:rgba(255,255,255,0.7);margin-top:2px}
.sb-user{margin:14px 14px 0;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #bfdbfe;border-radius:var(--radius);padding:11px 13px;display:flex;align-items:center;gap:10px;}
.sb-avatar{width:36px;height:36px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;color:#fff;flex-shrink:0;}
.sb-uname{font-weight:700;font-size:13px;color:#1e40af}
.sb-urole{font-size:10.5px;color:#3b82f6;font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-top:1px;}
.sb-nav{padding:14px 12px;flex:1;overflow-y:auto}
.sb-section-label{font-size:9.5px;font-weight:700;color:var(--text-4);letter-spacing:.12em;text-transform:uppercase;padding:0 8px;margin:14px 0 5px;}
.sb-section-label:first-child{margin-top:0}
.nav-item{display:flex;align-items:center;gap:10px;padding:9px 11px;border-radius:8px;color:var(--text-2);text-decoration:none;font-size:13px;font-weight:500;transition:all .15s;margin-bottom:2px;border:1px solid transparent;}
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

/* MAIN */
.main-wrapper{margin-left:0;display:flex;flex-direction:column;min-height:100vh;transition:margin-left .3s cubic-bezier(.4,0,.2,1);}
.main-wrapper.pushed{margin-left:var(--sidebar-w)}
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
.role-chip{background:linear-gradient(135deg,#eff6ff,#dbeafe);color:#1d4ed8;border:1px solid #93c5fd;padding:6px 13px;border-radius:20px;font-size:11px;font-weight:700;letter-spacing:.07em;text-transform:uppercase;}

.content{padding:24px 28px;flex:1}
.section-hd{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px;}
.section-title{font-size:20px;font-weight:800;color:var(--text-1);letter-spacing:-.02em}
.section-sub{font-size:12.5px;color:var(--text-3);margin-top:3px}

/* STAT CARDS */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:22px;}
.stat-card{border-radius:var(--radius-lg);padding:18px 20px;position:relative;overflow:hidden;color:#fff;box-shadow:var(--shadow);transition:transform .2s;}
.stat-card:hover{transform:translateY(-3px)}
.stat-card::after{content:'';position:absolute;top:-25px;right:-25px;width:90px;height:90px;border-radius:50%;background:rgba(255,255,255,0.12);pointer-events:none;}
.sc-icon{font-size:22px;margin-bottom:10px;position:relative;z-index:1;}
.sc-value{font-size:30px;font-weight:800;line-height:1;position:relative;z-index:1;}
.sc-label{font-size:10.5px;font-weight:700;opacity:.85;margin-top:4px;text-transform:uppercase;letter-spacing:.08em;position:relative;z-index:1;}
.sc-blue{background:var(--grad-blue)}
.sc-green{background:var(--grad-green)}
.sc-violet{background:var(--grad-violet)}
.sc-amber{background:var(--grad-amber)}

/* CARD */
.card{background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);margin-bottom:18px;overflow:hidden;box-shadow:var(--shadow-sm);}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:15px 20px;border-bottom:1.5px solid #93c5fd;flex-wrap:wrap;gap:8px;background:#dbeafe;}
.card-title{font-weight:700;font-size:13.5px;color:#1e3a6e;}
/* FORM */
.form-panel{background:var(--bg-surface);border:1.5px solid #93c5fd;border-radius:var(--radius-lg);padding:24px;margin-bottom:20px;box-shadow:0 8px 24px rgba(59,130,246,0.12);animation:slideIn .2s ease;}
@keyframes slideIn{from{opacity:0;transform:translateY(-10px)}to{opacity:1;transform:translateY(0)}}
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
.form-grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;}
.form-group{display:flex;flex-direction:column;gap:6px;}
.form-group.full{grid-column:1/-1}
label{font-size:12.5px;font-weight:600;color:var(--text-2);}
.form-control{padding:9px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:#fff;transition:border-color .15s,box-shadow .15s;outline:none;}
.form-control:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.15);}
.form-control::placeholder{color:var(--text-4)}
.form-hint{font-size:11.5px;color:var(--text-4);margin-top:2px;}
.req{color:#f43f5e;margin-left:2px}
.toggle-wrap{display:flex;align-items:center;gap:10px;margin-top:4px;}
.toggle-wrap input[type=checkbox]{width:18px;height:18px;cursor:pointer;accent-color:#1d4ed8;}
.pass-wrap{position:relative;}
.pass-wrap input{padding-right:40px;}
.pass-toggle{position:absolute;right:10px;top:50%;transform:translateY(-50%);background:none;border:none;cursor:pointer;color:var(--text-4);font-size:13px;padding:0;}

/* BUTTON */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:8px;border:1px solid transparent;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;transition:all .15s;white-space:nowrap;font-family:inherit;line-height:1;}
.btn svg{width:14px;height:14px}
.btn-primary{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-color:#1d4ed8;box-shadow:0 2px 8px rgba(59,130,246,0.35);}
.btn-primary:hover{background:linear-gradient(135deg,#1e40af,#2563eb);}
.btn-secondary{background:#fff;color:var(--text-2);border-color:var(--border)}
.btn-secondary:hover{background:#f0f7ff;color:#1d4ed8;border-color:#93c5fd}
.btn-danger{background:#fff1f2;color:#e11d48;border-color:#fecdd3}
.btn-danger:hover{background:#ffe4e6}
.btn-success{background:linear-gradient(135deg,#10b981,#34d399);color:#fff;border-color:#10b981;}
.btn-success:hover{background:linear-gradient(135deg,#059669,#10b981);}
.btn-warning{background:#fef3c7;color:#92400e;border-color:#fcd34d}
.btn-warning:hover{background:#fde68a}
.btn-sm{padding:7px 14px;font-size:12.5px}
.btn-xs{padding:5px 10px;font-size:11.5px;border-radius:6px}

/* TABLE */
.tbl-wrap{overflow-x:auto}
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

/* BADGE */
.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:600;white-space:nowrap;border:1px solid transparent;}
.badge-super{background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}
.badge-admin{background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}
.badge-staff{background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-green{background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-gray{background:#f1f5f9;color:var(--text-2);border-color:var(--border)}

/* ALERT */
.alert{padding:12px 16px;border-radius:10px;font-size:13px;font-weight:500;margin-bottom:16px;display:flex;align-items:center;gap:10px;}
.alert-success{background:#d1fae5;color:#065f46;border:1px solid #6ee7b7;}
.alert-danger{background:#ffe4e6;color:#9f1239;border:1px solid #fda4af;}

/* STATUS DOT */
.dot{width:8px;height:8px;border-radius:50%;display:inline-block;flex-shrink:0}
.dot-green{background:#10b981;box-shadow:0 0 6px rgba(16,185,129,.5)}
.dot-gray{background:#a0aec0}

/* AVATAR */
.u-avatar{width:34px;height:34px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:12px;color:#fff;flex-shrink:0;}
.av-super{background:linear-gradient(135deg,#7c3aed,#a78bfa)}
.av-admin{background:linear-gradient(135deg,#1d4ed8,#60a5fa)}
.av-staff{background:linear-gradient(135deg,#065f46,#34d399)}

.empty-state{text-align:center;padding:40px;color:var(--text-4);font-size:13px}

::-webkit-scrollbar{width:5px;height:5px}
::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}

@media(max-width:960px){
    .main-wrapper.pushed{margin-left:0}
    .form-grid,.form-grid-3{grid-template-columns:1fr}
    .content{padding:16px}
    .topbar{padding:0 16px}
    .role-chip{display:none}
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
        </a>
        <div class="sb-section-label">Manajemen</div>
        <a class="nav-item active" href="superadmin_users.php">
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
            <button class="hamburger-btn" id="hamburgerBtn" onclick="toggleSidebar()" type="button">
                <span class="ham-line"></span><span class="ham-line"></span><span class="ham-line"></span>
            </button>
            <div>
                <div class="topbar-title">👥 Manajemen User</div>
                <div class="topbar-sub">Kelola akun Admin dan Staff sistem</div>
            </div>
        </div>
        <div class="topbar-right">
            <div class="role-chip">▲ SUPER ADMIN</div>
        </div>
    </header>

    <main class="content">

        <!-- FLASH -->
        <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
            <?= $flash['type'] === 'success' ? '✅' : '❌' ?> <?= esc($flash['msg']) ?>
        </div>
        <?php endif; ?>
        <?php if ($error_msg): ?>
        <div class="alert alert-danger">❌ <?= esc($error_msg) ?></div>
        <?php endif; ?>

        <!-- SECTION HEADER -->
        <div class="section-hd">
            <div>
                <div class="section-title">Manajemen User</div>
                <div class="section-sub">Total <?= $total_users ?> akun terdaftar dalam sistem</div>
            </div>
            <?php if (!$show_form): ?>
            <a href="superadmin_users.php?action=add" class="btn btn-primary">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Tambah User
            </a>
            <?php endif; ?>
        </div>

        <!-- STAT MINI -->
        <div class="stats-grid">
            <div class="stat-card sc-blue">
                <div class="sc-icon">👥</div>
                <div class="sc-value"><?= $total_users ?></div>
                <div class="sc-label">Total User</div>
            </div>
            <div class="stat-card sc-violet">
                <div class="sc-icon">🛡</div>
                <div class="sc-value"><?= $super_count ?></div>
                <div class="sc-label">Super Admin</div>
            </div>
            <div class="stat-card sc-blue" style="background:linear-gradient(135deg,#0ea5e9,#38bdf8)">
                <div class="sc-icon">⚙️</div>
                <div class="sc-value"><?= $admin_count ?></div>
                <div class="sc-label">Admin</div>
            </div>
            <div class="stat-card sc-green">
                <div class="sc-icon">👷</div>
                <div class="sc-value"><?= $staff_count ?></div>
                <div class="sc-label">Staff</div>
            </div>
            <div class="stat-card sc-amber">
                <div class="sc-icon">✅</div>
                <div class="sc-value"><?= $active_count ?></div>
                <div class="sc-label">Aktif</div>
            </div>
        </div>

        <!-- ══ FORM TAMBAH / EDIT ══ -->
        <?php if ($show_form): ?>
        <div class="form-panel">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:18px;flex-wrap:wrap;gap:10px;">
                <div>
                    <div style="font-size:16px;font-weight:800;color:var(--text-1)">
                        <?= $edit_data ? '✏️ Edit User' : '➕ Tambah User Baru' ?>
                    </div>
                    <div style="font-size:12px;color:var(--text-3);margin-top:2px">
                        <?= $edit_data ? 'Perbarui informasi akun pengguna' : 'Isi form berikut untuk membuat akun baru' ?>
                    </div>
                </div>
                <a href="superadmin_users.php" class="btn btn-secondary btn-sm">✕ Batal</a>
            </div>

            <form method="POST" action="superadmin_users.php" id="formUser">
                <?php if ($edit_data): ?>
                <input type="hidden" name="id_user_f" value="<?= $edit_data['id_user'] ?>">
                <?php else: ?>
                <input type="hidden" name="id_user_f" value="0">
                <?php endif; ?>
                <input type="hidden" name="save_user" value="1">

                <div class="form-grid" style="margin-bottom:14px">
                    <div class="form-group">
                        <label>Username <span class="req">*</span></label>
                        <input type="text" name="username" class="form-control"
                               placeholder="Masukkan username unik"
                               value="<?= esc($edit_data['username'] ?? '') ?>"
                               autocomplete="off" required>
                        <div class="form-hint">Hanya huruf, angka, dan underscore. Wajib unik.</div>
                    </div>
                    <div class="form-group">
                        <label>Role <span class="req">*</span></label>
                        <select name="role" class="form-control" required>
                            <option value="">— Pilih Role —</option>
                            <option value="Super Admin" <?= (($edit_data['role'] ?? '') === 'Super Admin') ? 'selected' : '' ?>>▲ Super Admin</option>
                            <option value="Admin"       <?= (($edit_data['role'] ?? '') === 'Admin')       ? 'selected' : '' ?>>⚙️ Admin</option>
                            <option value="Staff"       <?= (($edit_data['role'] ?? '') === 'Staff')       ? 'selected' : '' ?>>👷 Staff</option>
                        </select>
                    </div>
                </div>

                <div class="form-grid" style="margin-bottom:14px">
                    <div class="form-group">
                        <label>
                            Password <?= $edit_data ? '' : '<span class="req">*</span>' ?>
                        </label>
                        <div class="pass-wrap">
                            <input type="password" name="password" id="passInput" class="form-control"
                                   placeholder="<?= $edit_data ? 'Kosongkan jika tidak ingin diubah' : 'Buat password baru' ?>"
                                   autocomplete="new-password" <?= $edit_data ? '' : 'required' ?>>
                            <button type="button" class="pass-toggle" onclick="togglePass()" title="Tampilkan/sembunyikan password"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg></button>
                        </div>
                        <?php if ($edit_data): ?>
                        <div class="form-hint">⚠ Kosongkan jika tidak ingin mengubah password.</div>
                        <?php else: ?>
                        <div class="form-hint">Minimal 6 karakter, kombinasikan huruf dan angka.</div>
                        <?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label>Konfirmasi Password</label>
                        <div class="pass-wrap">
                            <input type="password" name="password_confirm" id="passConfirm" class="form-control"
                                   placeholder="Ketik ulang password"
                                   autocomplete="new-password">
                            <button type="button" class="pass-toggle" onclick="togglePassConfirm()" title="Tampilkan/sembunyikan"><svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg></button>
                        </div>
                        <div class="form-hint" id="passMatch" style="display:none;color:#10b981">✅ Password cocok</div>
                    </div>
                </div>

                <div style="margin-bottom:20px">
                    <label style="display:block;margin-bottom:8px">Status Akun</label>
                    <div class="toggle-wrap">
                        <input type="checkbox" name="is_active" id="isActive"
                               <?= (($edit_data['is_active'] ?? 1) == 1) ? 'checked' : '' ?>>
                        <label for="isActive" style="margin:0;cursor:pointer;font-weight:500">
                            Akun <strong>Aktif</strong> — user dapat login ke sistem
                        </label>
                    </div>
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap">
                    <button type="submit" class="btn btn-success" id="btnSubmit">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <?= $edit_data ? 'Simpan Perubahan' : 'Buat Akun' ?>
                    </button>
                    <a href="superadmin_users.php" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <!-- ══ TABEL USER ══ -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">👤 Daftar Akun Pengguna</div>
                <span style="font-size:12px;color:var(--text-3)"><?= count($users_list) ?> user</span>
            </div>
            <!-- FILTER -->
            <div style="padding:14px 20px;border-bottom:1px solid var(--border);background:var(--bg-raised)">
                <form method="GET" action="superadmin_users.php" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
                    <div style="position:relative;flex:1;min-width:180px">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="position:absolute;left:10px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:var(--text-4)"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <input type="text" name="q" class="form-control" style="padding-left:34px" placeholder="Cari username..." value="<?= esc($q) ?>">
                    </div>
                    <select name="filter_role" class="form-control" style="min-width:140px">
                        <option value="">Semua Role</option>
                        <option value="Super Admin" <?= $filter_role==='Super Admin'?'selected':'' ?>>Super Admin</option>
                        <option value="Admin"       <?= $filter_role==='Admin'?'selected':'' ?>>Admin</option>
                        <option value="Staff"       <?= $filter_role==='Staff'?'selected':'' ?>>Staff</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">🔍 Filter</button>
                    <?php if ($q || $filter_role): ?>
                    <a href="superadmin_users.php" class="btn btn-secondary btn-sm">✕ Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>User</th>
                            <th>Role</th>
                            <th>Password</th>
                            <th>Status</th>
                            <th>Login Terakhir</th>
                            <th>Total Login</th>
                            <th>Terdaftar</th>
                            <th style="text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php $no = 1; foreach ($users_list as $u):
                        $avc_map = ['Super Admin'=>'av-super','Admin'=>'av-admin','Staff'=>'av-staff'];
                        $avc = $avc_map[$u['role']] ?? 'av-staff';
                        $rb_map = ['Super Admin'=>'badge-super','Admin'=>'badge-admin','Staff'=>'badge-staff'];
                        $rb = $rb_map[$u['role']] ?? 'badge-gray';
                        $isActive = ($u['is_active'] ?? 1) == 1;
                        $isSelf   = $u['id_user'] == ($_SESSION['id_user'] ?? 0);
                    ?>
                    <tr>
                        <td class="text-muted"><?= $no++ ?></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:9px">
                                <div class="u-avatar <?= $avc ?>"><?= strtoupper(substr($u['username'],0,2)) ?></div>
                                <div>
                                    <div style="font-weight:600"><?= esc($u['username']) ?></div>
                                    <div style="font-size:11px;color:var(--text-4)">ID #<?= $u['id_user'] ?>
                                        <?php if ($isSelf): ?><span style="color:#1d4ed8;font-weight:700"> · Anda</span><?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </td>
                        <td><span class="badge <?= $rb ?>"><?= esc($u['role']) ?></span></td>
                        <td>
                            <div style="display:flex;align-items:center;gap:6px">
                                <span id="pw_text_<?= $u['id_user'] ?>" style="font-family:monospace;font-size:12px;color:var(--text-1)">••••••••</span>
                                <button type="button"
                                    onclick="togglePw(<?= $u['id_user'] ?>)"
                                    data-pw="<?= esc($u['password']) ?>"
                                    id="pw_btn_<?= $u['id_user'] ?>"
                                    title="Tampilkan/Sembunyikan"
                                    style="background:none;border:none;cursor:pointer;color:var(--text-4);padding:0;line-height:1;display:flex;align-items:center">
                                    <svg id="pw_icon_<?= $u['id_user'] ?>" xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                </button>
                            </div>
                        </td>
                        <td>
                            <?php if ($isActive): ?>
                            <div style="display:flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;color:#10b981">
                                <span class="dot dot-green"></span> Aktif
                            </div>
                            <?php else: ?>
                            <div style="display:flex;align-items:center;gap:6px;font-size:12.5px;color:var(--text-3)">
                                <span class="dot dot-gray"></span> Nonaktif
                            </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted"><?= time_ago($u['last_login_time'] ?? null) ?></td>
                        <td><strong><?= (int)$u['total_login'] ?></strong> <span class="text-muted">kali</span></td>
                        <td class="text-muted"><?= date('d/m/y', strtotime($u['created_at'])) ?></td>
                        <td>
                            <div style="display:flex;gap:5px;justify-content:center;flex-wrap:wrap">
                                <a href="superadmin_users.php?edit=<?= $u['id_user'] ?>" class="btn btn-secondary btn-xs">✏️ Edit</a>
                                <!-- Toggle Aktif/Nonaktif -->
                                <?php if (!$isSelf): ?>
                                <form method="POST" onsubmit="return confirm('<?= $isActive ? 'Nonaktifkan' : 'Aktifkan' ?> user ini?')">
                                    <input type="hidden" name="toggle_id" value="<?= $u['id_user'] ?>">
                                    <button type="submit" class="btn btn-xs <?= $isActive ? 'btn-warning' : 'btn-success' ?>">
                                        <?= $isActive ? '🔒 Nonaktif' : '🔓 Aktifkan' ?>
                                    </button>
                                </form>
                                <form method="POST" onsubmit="return confirm('HAPUS user \'<?= esc($u['username']) ?>\'? Tindakan ini tidak dapat dibatalkan.')">
                                    <input type="hidden" name="hapus_id" value="<?= $u['id_user'] ?>">
                                    <button type="submit" class="btn btn-danger btn-xs">🗑</button>
                                </form>
                                <?php else: ?>
                                <span class="text-muted" style="font-size:11px;padding:5px 6px">(akun aktif)</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($users_list)): ?>
                    <tr><td colspan="9"><div class="empty-state">Tidak ada user ditemukan 📭</div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- INFO BOX -->
        <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px 18px;font-size:12.5px;color:#1e40af;line-height:1.7">
            <strong>ℹ️ Catatan:</strong> Password disimpan sesuai input (belum di-hash). Untuk produksi, disarankan menggunakan <code>password_hash()</code> dan <code>password_verify()</code>.
            Hapus user hanya jika tidak ada data terkait (jadwal, log) atau pastikan constraint FK sudah di-handle.
        </div>

    </main>
</div>

<script>
// Toggle tampil/sembunyikan password di tabel
const pwVisible = {};
function togglePw(id) {
    const span = document.getElementById('pw_text_' + id);
    const btn  = document.getElementById('pw_btn_' + id);
    if (!span || !btn) return;
    if (pwVisible[id]) {
        span.textContent = '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022';
        btn.innerHTML    = '<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"15\" height=\"15\" fill=\"none\" viewBox=\"0 0 24 24\" stroke=\"currentColor\"><path stroke-linecap=\"round\" stroke-linejoin=\"round\" stroke-width=\"2\" d=\"M15 12a3 3 0 11-6 0 3 3 0 016 0z\"/><path stroke-linecap=\"round\" stroke-linejoin=\"round\" stroke-width=\"2\" d=\"M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z\"/></svg>';
        pwVisible[id]    = false;
    } else {
        span.textContent = btn.getAttribute('data-pw');
        btn.innerHTML    = '<svg xmlns=\"http://www.w3.org/2000/svg\" width=\"15\" height=\"15\" fill=\"none\" viewBox=\"0 0 24 24\" stroke=\"currentColor\"><path stroke-linecap=\"round\" stroke-linejoin=\"round\" stroke-width=\"2\" d=\"M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21\"/></svg>';
        pwVisible[id]    = true;
    }
}

// Sidebar
const sidebar     = document.getElementById('sidebar');
const mainWrapper = document.getElementById('mainWrapper');
const hamburgerBtn= document.getElementById('hamburgerBtn');
const overlay     = document.getElementById('overlay');
function isMobile(){ return window.innerWidth <= 960; }
function openSidebar(){ sidebar.classList.add('open'); hamburgerBtn.classList.add('active'); if(!isMobile()) mainWrapper.classList.add('pushed'); else overlay.classList.add('show'); }
function closeSidebar(){ sidebar.classList.remove('open'); hamburgerBtn.classList.remove('active'); mainWrapper.classList.remove('pushed'); overlay.classList.remove('show'); }
function toggleSidebar(){ sidebar.classList.contains('open') ? closeSidebar() : openSidebar(); }
function closeMobileSidebar(){ closeSidebar(); }
window.addEventListener('resize', ()=>{ if(isMobile()) mainWrapper.classList.remove('pushed'); });

// Toggle password visibility
function togglePass(){
    const i = document.getElementById('passInput');
    i.type = i.type === 'password' ? 'text' : 'password';
}
function togglePassConfirm(){
    const i = document.getElementById('passConfirm');
    i.type = i.type === 'password' ? 'text' : 'password';
}

// Password match checker
const passInput   = document.getElementById('passInput');
const passConfirm = document.getElementById('passConfirm');
const passMatch   = document.getElementById('passMatch');
function checkMatch(){
    if (!passConfirm || !passInput) return;
    const val = passInput.value;
    const confirm = passConfirm.value;
    if (!passMatch) return;
    if (confirm.length === 0){ passMatch.style.display='none'; passConfirm.style.borderColor=''; return; }
    if (val === confirm){
        passMatch.style.display='block';
        passMatch.style.color='#10b981';
        passMatch.textContent='✅ Password cocok';
        passConfirm.style.borderColor='#10b981';
    } else {
        passMatch.style.display='block';
        passMatch.style.color='#f43f5e';
        passMatch.textContent='❌ Password tidak cocok';
        passConfirm.style.borderColor='#f43f5e';
    }
}
if (passInput)   passInput.addEventListener('input', checkMatch);
if (passConfirm) passConfirm.addEventListener('input', checkMatch);

// Validasi form sebelum submit
const formUser = document.getElementById('formUser');
if (formUser) {
    formUser.addEventListener('submit', function(e){
        const pc = document.getElementById('passConfirm');
        const pi = document.getElementById('passInput');
        if (pi && pc && pi.value !== '' && pc.value !== '' && pi.value !== pc.value) {
            e.preventDefault();
            alert('Password dan konfirmasi tidak cocok!');
        }
    });
}
</script>
</body>
</html>