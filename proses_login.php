<?php
session_start();

$conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");
if (!$conn) die("Koneksi gagal: " . mysqli_connect_error());
mysqli_set_charset($conn, "utf8mb4");

$username   = isset($_POST['username']) ? trim($_POST['username']) : '';
$password   = isset($_POST['password']) ? trim($_POST['password']) : '';
$ip         = $_SERVER['REMOTE_ADDR'] ?? '';
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

if ($username === '' || $password === '') {
    echo "<script>alert('Username dan password tidak boleh kosong!'); window.location='login.php';</script>";
    exit;
}

// ── Helper: ambil setting ──────────────────────────────────────
function get_setting($conn, $key, $default = '') {
    $k = mysqli_real_escape_string($conn, $key);
    $r = mysqli_fetch_assoc(mysqli_query($conn,
        "SELECT setting_value FROM app_settings WHERE setting_key='$k' LIMIT 1"));
    return $r ? ($r['setting_value'] ?? $default) : $default;
}

// ── Helper: catat login_log ────────────────────────────────────
function catat_login($conn, $id_user, $username, $role, $ip, $user_agent, $status) {
    $u    = mysqli_real_escape_string($conn, $username);
    $r    = mysqli_real_escape_string($conn, $role);
    $ip_e = mysqli_real_escape_string($conn, $ip);
    $ua_e = mysqli_real_escape_string($conn, $user_agent);
    $s    = ($status === 'success') ? 'success' : 'failed';
    $id   = $id_user ? (int)$id_user : 'NULL';
    mysqli_query($conn,
        "INSERT INTO login_log (id_user, username, role, ip_address, user_agent, status)
         VALUES ($id, '$u', '$r', '$ip_e', '$ua_e', '$s')"
    );
}

// ── Helper: cek apakah akun dinonaktifkan ──────────────────────
// Otomatis mendeteksi kolom status yang ada di tabel users.
// Nilai yang dianggap NONAKTIF: 0, nonaktif, non-aktif, tidak aktif,
// inactive, disabled, suspended, blocked, blokir, banned.
function akun_nonaktif($row) {
    $kolom_status  = ['status', 'status_akun', 'is_active', 'aktif', 'active', 'is_aktif'];
    $nilai_nonaktif = ['0', 'nonaktif', 'non-aktif', 'non aktif', 'tidak aktif',
                       'inactive', 'nonactive', 'non-active', 'disabled',
                       'suspended', 'blocked', 'blokir', 'banned'];

    foreach ($kolom_status as $kolom) {
        if (array_key_exists($kolom, $row)) {
            $val = strtolower(trim((string)($row[$kolom] ?? '')));
            return in_array($val, $nilai_nonaktif, true);
        }
    }
    return false; // tidak ada kolom status → dianggap aktif
}

// ── Baca settings keamanan ─────────────────────────────────────
$max_attempt      = max(1, (int) get_setting($conn, 'max_login_attempt', 5));
$lockout_duration = max(1, (int) get_setting($conn, 'lockout_duration', 15)); // menit

// ══════════════════════════════════════════════════════════════
// LOCKOUT PAKAI SESSION — tidak bergantung history database
// Session menyimpan:
//   $_SESSION['login_attempts']  → jumlah gagal dalam burst ini
//   $_SESSION['lockout_until']   → timestamp kapan lockout selesai (0 = tidak terkunci)
// ══════════════════════════════════════════════════════════════

if (!isset($_SESSION['login_attempts']))  $_SESSION['login_attempts']  = 0;
if (!isset($_SESSION['lockout_until']))   $_SESSION['lockout_until']   = 0;

// Cek apakah masih terkunci
if ($_SESSION['lockout_until'] > time()) {
    $remaining_secs = $_SESSION['lockout_until'] - time();
    $remaining_min  = ceil($remaining_secs / 60);

    catat_login($conn, null, $username, '', $ip, $user_agent, 'failed');
    header("Location: login.php?error=locked&menit=" . $remaining_min . "&secs=" . $remaining_secs);
    exit;
}

// Kalau lockout sudah selesai, reset counter
if ($_SESSION['lockout_until'] > 0 && $_SESSION['lockout_until'] <= time()) {
    $_SESSION['login_attempts'] = 0;
    $_SESSION['lockout_until']  = 0;
}

// ── Cari user (USERNAME CASE-SENSITIVE) ────────────────────────
// BINARY membuat perbandingan sensitif huruf besar/kecil,
// jadi "Admin" TIDAK akan cocok dengan "admin".
$username_esc = mysqli_real_escape_string($conn, $username);
$query        = mysqli_query($conn, "SELECT * FROM users WHERE BINARY username='$username_esc' LIMIT 1");

$row = ($query && mysqli_num_rows($query) > 0) ? mysqli_fetch_assoc($query) : null;

// Lapisan kedua: pastikan username persis sama di sisi PHP
if ($row && !hash_equals(trim($row['username']), $username)) {
    $row = null;
}

if ($row) {
    $db_pass = trim($row['password']);
    $db_role = trim($row['role']);

    $pass_ok = password_verify($password, $db_pass)
               || $db_pass === md5($password)
               || $db_pass === $password;

    if ($pass_ok) {

        // ── AKUN NONAKTIF → TOLAK LOGIN ──
        if (akun_nonaktif($row)) {
            catat_login($conn, $row['id_user'], $row['username'], $db_role, $ip, $user_agent, 'failed');
            echo "<script>alert('Akun Anda telah dinonaktifkan. Silakan hubungi Super Admin.'); window.location='login.php';</script>";
            exit;
        }

        // ── LOGIN SUKSES → reset counter ──
        $_SESSION['login_attempts'] = 0;
        $_SESSION['lockout_until']  = 0;

        session_regenerate_id(true);
        $_SESSION['username'] = trim($row['username']);
        $_SESSION['role']     = $db_role;
        $_SESSION['id_user']  = $row['id_user'];

        catat_login($conn, $row['id_user'], $row['username'], $db_role, $ip, $user_agent, 'success');
        $uid = (int)$row['id_user'];
        @mysqli_query($conn, "UPDATE users SET last_login=NOW() WHERE id_user=$uid");

        if     ($db_role === 'Admin')       header("Location: dashboard_admin.php");
        elseif ($db_role === 'Staff')       header("Location: dashboard_staff.php");
        elseif ($db_role === 'Super Admin') header("Location: superadmin_dashboard.php");
        else   echo "<script>alert('Role tidak dikenali!'); window.location='login.php';</script>";
        exit;

    } else {
        // ── PASSWORD SALAH ──
        catat_login($conn, $row['id_user'], $username, $db_role, $ip, $user_agent, 'failed');
        $_SESSION['login_attempts']++;
        $sisa = $max_attempt - $_SESSION['login_attempts'];

        if ($sisa <= 0) {
            $_SESSION['lockout_until'] = time() + ($lockout_duration * 60);
            header("Location: login.php?error=locked&menit=" . $lockout_duration . "&secs=" . ($lockout_duration * 60));
        } else {
            header("Location: login.php?error=wrong_password&sisa=" . $sisa);
        }
        exit;
    }

} else {
    // ── USERNAME TIDAK ADA / HURUF BESAR-KECIL TIDAK SAMA ──
    catat_login($conn, null, $username, '', $ip, $user_agent, 'failed');
    $_SESSION['login_attempts']++;
    $sisa = $max_attempt - $_SESSION['login_attempts'];

    if ($sisa <= 0) {
        $_SESSION['lockout_until'] = time() + ($lockout_duration * 60);
        header("Location: login.php?error=locked&menit=" . $lockout_duration . "&secs=" . ($lockout_duration * 60));
    } else {
        header("Location: login.php?error=user_not_found&sisa=" . $sisa);
    }
    exit;
}
?>