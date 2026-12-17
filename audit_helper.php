<?php
// ============================================================
// audit_helper.php
// Helper fungsi audit trail — include di setiap halaman
// yang melakukan perubahan data (tambah / edit / hapus)
// ============================================================

/**
 * Catat aktivitas ke tabel audit_log.
 *
 * @param mysqli  $conn       Koneksi database aktif
 * @param string  $aksi       Deskripsi aksi, contoh: 'TAMBAH BARANG', 'EDIT JADWAL', 'HAPUS BARANG'
 * @param string  $modul      Nama modul, contoh: 'barang', 'jadwal_maintenance', 'users'
 * @param int|null $id_target ID baris yang diubah/dihapus (null jika tidak relevan)
 * @param array|string|null $data_lama  Data sebelum perubahan (array atau JSON string)
 * @param array|string|null $data_baru  Data setelah perubahan (array atau JSON string)
 */
function catat_audit($conn, $aksi, $modul, $id_target = null, $data_lama = null, $data_baru = null) {
    // Ambil info user dari session
    $id_user  = isset($_SESSION['id_user'])  ? (int)$_SESSION['id_user']  : null;
    $username = $_SESSION['username'] ?? 'unknown';
    $role     = $_SESSION['role']     ?? 'unknown';

    // Deteksi IP (support proxy)
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR']
        ?? $_SERVER['HTTP_CLIENT_IP']
        ?? $_SERVER['REMOTE_ADDR']
        ?? null;
    // Ambil IP pertama saja jika ada koma (proxy chain)
    if ($ip && strpos($ip, ',') !== false) {
        $ip = trim(explode(',', $ip)[0]);
    }

    // Escape semua string
    $username_e = mysqli_real_escape_string($conn, $username);
    $role_e     = mysqli_real_escape_string($conn, $role);
    $aksi_e     = mysqli_real_escape_string($conn, $aksi);
    $modul_e    = mysqli_real_escape_string($conn, $modul);
    $ip_e       = mysqli_real_escape_string($conn, $ip ?? '');

    // Bangun nilai SQL untuk nullable integer
    $id_user_sql   = $id_user   !== null ? (int)$id_user   : 'NULL';
    $id_target_sql = $id_target !== null ? (int)$id_target : 'NULL';

    // Encode data ke JSON jika berupa array, atau escape jika string
    $encode = function($d) use ($conn) {
        if ($d === null) return 'NULL';
        $str = is_array($d)
            ? json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : (string)$d;
        return "'" . mysqli_real_escape_string($conn, $str) . "'";
    };

    $sql = "INSERT INTO audit_log
                (id_user, username, role, aksi, modul, id_target, data_lama, data_baru, ip_address)
            VALUES
                ({$id_user_sql},
                 '{$username_e}',
                 '{$role_e}',
                 '{$aksi_e}',
                 '{$modul_e}',
                 {$id_target_sql},
                 {$encode($data_lama)},
                 {$encode($data_baru)},
                 '{$ip_e}')";

    // Tidak die() agar proses utama tidak terganggu jika audit gagal
    mysqli_query($conn, $sql);
}