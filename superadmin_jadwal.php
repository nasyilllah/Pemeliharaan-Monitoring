<?php
// ================================================================
// SUPER ADMIN — Jadwal Maintenance (CRUD lengkap)
// Sistem Pemeliharaan & Monitoring IT
// ================================================================
session_start();

if (!isset($_SESSION['username']) || $_SESSION['role'] !== 'Super Admin') {
    header("Location: login.php");
    exit;
}

// ── KONEKSI DATABASE (otomatis: server cPanel / localhost XAMPP) ──
if (file_exists('/home/nexorate/public_html/koneksi.php')) {
    // Di server (cPanel)
    require_once '/home/nexorate/public_html/koneksi.php';
} else {
    // Di localhost (XAMPP)
    $conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");
}
if (!$conn) die("Koneksi database gagal: " . mysqli_connect_error());
mysqli_set_charset($conn, "utf8mb4");

$upload_dir = __DIR__ . '/uploads/foto_service/';
if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);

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

// ── AUTO-SCHEDULE HELPER ──────────────────────────────────────
function buatJadwalOtomatis($conn, $row) {
    $interval = (int)$row['interval_bulan'];
    if ($interval <= 0) return;

    $tgl_berikut = date('Y-m-d', strtotime($row['tanggal_maintenance'] . " +{$interval} months"));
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

$status_list = ['Terjadwal', 'belum', 'proses', 'selesai', 'Ditunda'];

$jenis_list = [
    'Perawatan Rutin', 'Perbaikan', 'Penggantian Komponen', 'Instalasi',
    'Pemeriksaan', 'Pembersihan Debu', 'Pengurasan Baterai Port Switch',
    'Pembersihan/Pengecekan', 'Pengukuran Baterai UPS', 'Lainnya',
];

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
$interval_list = [
    0 => '— Tidak ada (manual) —',
    1 => 'Setiap 1 bulan sekali',
    2 => 'Setiap 2 bulan sekali',
    3 => 'Setiap 3 bulan sekali',
    4 => 'Setiap 4 bulan sekali',
    6 => 'Setiap 6 bulan sekali',
    12 => 'Setiap 12 bulan (tahunan)',
];

// ── PROSES FORM HAPUS ─────────────────────────────────────────
if (isset($_POST['hapus_id'])) {
    $hid = (int)$_POST['hapus_id'];
    $old = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM jadwal_maintenance WHERE id_jadwal=$hid"));
    if ($old) {
        // Hapus foto jika ada
        if (!empty($old['foto_bukti']) && file_exists($upload_dir . $old['foto_bukti'])) {
            unlink($upload_dir . $old['foto_bukti']);
        }
        mysqli_query($conn, "DELETE FROM jadwal_maintenance WHERE id_jadwal=$hid");
        catat_audit($conn, 'HAPUS JADWAL', 'jadwal_maintenance', $hid, $old);
        $_SESSION['flash'] = ['type'=>'success','msg'=>'Jadwal berhasil dihapus.'];
    }
    header("Location: superadmin_jadwal.php");
    exit;
}

// ── PROSES FORM SIMPAN (TAMBAH / EDIT) ───────────────────────
$error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_jadwal'])) {
    $id_jadwal  = (int)($_POST['id_jadwal'] ?? 0);
    $nama       = trim($_POST['nama_perangkat'] ?? '');
    $lokasi     = trim($_POST['lokasi'] ?? '');
    $tgl        = trim($_POST['tanggal_maintenance'] ?? '');
    $jenis      = trim($_POST['jenis'] ?? '');
    $status     = trim($_POST['status'] ?? 'Terjadwal');
    $interval   = (int)($_POST['interval_bulan'] ?? 0);
    $id_user_f  = (int)($_SESSION['id_user'] ?? 1);
    $ttd_pelaksana = trim($_POST['tanda_tangan_pelaksana'] ?? '');
    $ttd_pj        = trim($_POST['tanda_tangan_pj'] ?? '');

    // Validasi
    if ($nama === '' || $lokasi === '' || $tgl === '' || $jenis === '') {
        $error_msg = 'Nama perangkat, lokasi, tanggal, dan jenis wajib diisi.';
    } else {
        $nama_e   = mysqli_real_escape_string($conn, $nama);
        $lokasi_e = mysqli_real_escape_string($conn, $lokasi);
        $tgl_e    = mysqli_real_escape_string($conn, $tgl);
        $jenis_e  = mysqli_real_escape_string($conn, $jenis);
        $status_e = mysqli_real_escape_string($conn, $status);
        $ttd_pelaksana_e = mysqli_real_escape_string($conn, $ttd_pelaksana);
        $ttd_pj_e        = mysqli_real_escape_string($conn, $ttd_pj);

        // Handle foto upload
        $foto_bukti = '';
        if ($id_jadwal > 0) {
            $existing = mysqli_fetch_assoc(mysqli_query($conn, "SELECT foto_bukti FROM jadwal_maintenance WHERE id_jadwal=$id_jadwal"));
            $foto_bukti = $existing['foto_bukti'] ?? '';
        }

        if (!empty($_FILES['foto_bukti']['name'])) {
            $ext     = pathinfo($_FILES['foto_bukti']['name'], PATHINFO_EXTENSION);
            $allowed = ['jpg','jpeg','png','gif','webp'];
            if (in_array(strtolower($ext), $allowed) && $_FILES['foto_bukti']['size'] < 5*1024*1024) {
                // Hapus foto lama jika edit
                if ($foto_bukti && file_exists($upload_dir . $foto_bukti)) {
                    unlink($upload_dir . $foto_bukti);
                }
                $filename = 'foto_' . time() . '_' . uniqid() . '.' . $ext;
                move_uploaded_file($_FILES['foto_bukti']['tmp_name'], $upload_dir . $filename);
                $foto_bukti = $filename;
            } else {
                $error_msg = 'Format foto tidak valid atau ukuran melebihi 5MB.';
            }
        }

        if (!$error_msg) {
            $foto_e = mysqli_real_escape_string($conn, $foto_bukti);

            if ($id_jadwal > 0) {
                // EDIT
                $old = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM jadwal_maintenance WHERE id_jadwal=$id_jadwal"));

                // TTD: hanya update jika ada nilai baru
                $ttd_pelaksana_sql = $ttd_pelaksana ? ", tanda_tangan_pelaksana='$ttd_pelaksana_e'" : '';
                $ttd_pj_sql        = $ttd_pj        ? ", tanda_tangan_pj='$ttd_pj_e'"               : '';

                mysqli_query($conn, "UPDATE jadwal_maintenance SET
                    nama_perangkat='$nama_e', lokasi='$lokasi_e',
                    tanggal_maintenance='$tgl_e', jenis='$jenis_e',
                    foto_bukti='$foto_e', status='$status_e', interval_bulan=$interval,
                    updated_at=NOW()
                    $ttd_pelaksana_sql $ttd_pj_sql
                    WHERE id_jadwal=$id_jadwal");

                $new = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM jadwal_maintenance WHERE id_jadwal=$id_jadwal"));
                catat_audit($conn, 'EDIT JADWAL', 'jadwal_maintenance', $id_jadwal, $old, $new);

                if ($status === 'selesai' && ($old['status'] ?? '') !== 'selesai') {
                    buatJadwalOtomatis($conn, $new);
                }

                $_SESSION['flash'] = ['type'=>'success','msg'=>'Jadwal berhasil diperbarui.'];
            } else {
                // TAMBAH
                mysqli_query($conn, "INSERT INTO jadwal_maintenance
                    (id_user, nama_perangkat, lokasi, tanggal_maintenance, jenis, foto_bukti,
                     tanda_tangan_pelaksana, tanda_tangan_pj, status, interval_bulan)
                    VALUES ($id_user_f, '$nama_e', '$lokasi_e', '$tgl_e', '$jenis_e', '$foto_e',
                            '$ttd_pelaksana_e', '$ttd_pj_e', '$status_e', $interval)");

                $new_id = (int)mysqli_insert_id($conn);
                $new    = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM jadwal_maintenance WHERE id_jadwal=$new_id"));
                catat_audit($conn, 'TAMBAH JADWAL', 'jadwal_maintenance', $new_id, null, $new);

                if ($status === 'selesai') buatJadwalOtomatis($conn, $new);

                $_SESSION['flash'] = ['type'=>'success','msg'=>'Jadwal baru berhasil ditambahkan.'];
            }
            header("Location: superadmin_jadwal.php");
            exit;
        }
    }
}

// ── MODE EDIT ─────────────────────────────────────────────────
$edit_data = null;
if (isset($_GET['edit']) && (int)$_GET['edit'] > 0) {
    $eid       = (int)$_GET['edit'];
    $edit_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM jadwal_maintenance WHERE id_jadwal=$eid"));
}

$show_form = isset($_GET['action']) && $_GET['action'] === 'add';
if ($edit_data) $show_form = true;

// ── RIWAYAT SERVICE ───────────────────────────────────────────
$search_riwayat = trim($_GET['search_riwayat'] ?? '');
$where_riwayat  = "WHERE status = 'selesai'";
if ($search_riwayat !== '') {
    $sr = mysqli_real_escape_string($conn, $search_riwayat);
    $where_riwayat .= " AND (nama_perangkat LIKE '%$sr%' OR lokasi LIKE '%$sr%' OR jenis LIKE '%$sr%')";
}

$page_riwayat    = max(1, (int)($_GET['page_riwayat'] ?? 1));
$per_riwayat     = 10;
$total_riwayat   = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM jadwal_maintenance $where_riwayat"))[0];
$pages_riwayat   = max(1, ceil($total_riwayat / $per_riwayat));
$offset_riwayat  = ($page_riwayat - 1) * $per_riwayat;
$riwayat_rows    = mysqli_query($conn,
    "SELECT * FROM jadwal_maintenance $where_riwayat ORDER BY tanggal_maintenance DESC
     LIMIT $per_riwayat OFFSET $offset_riwayat"
);

$riwayat_export = mysqli_query($conn,
    "SELECT * FROM jadwal_maintenance $where_riwayat ORDER BY tanggal_maintenance DESC"
);

// URL base untuk foto dan logo (sesuaikan jika perlu)
$foto_base_url   = 'uploads/foto_service/';
$logo_url = 'nexora.jpg';

// Default nama penandatangan BA (bisa diubah sesuai kebutuhan)
function get_setting_jadwal($conn, $key, $default = '') {
    $k = mysqli_real_escape_string($conn, $key);
    $r = mysqli_fetch_assoc(mysqli_query($conn, "SELECT setting_value FROM app_settings WHERE setting_key='$k' LIMIT 1"));
    return $r ? ($r['setting_value'] ?? $default) : $default;
}

$nama_mentor     = get_setting_jadwal($conn, 'nama_mentor',     '');
$jabatan_mentor  = get_setting_jadwal($conn, 'jabatan_mentor',  'Asman Senior System Owner');
$nama_teknisi    = get_setting_jadwal($conn, 'nama_teknisi',    '');
$jabatan_teknisi = get_setting_jadwal($conn, 'jabatan_teknisi', 'Technician Teknologi & Informasi');
$kota_ba         = get_setting_jadwal($conn, 'kota_ba',         'Gresik');

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ── FILTER + SEARCH ───────────────────────────────────────────
$where_parts = [];
$filter_status = trim($_GET['filter_status'] ?? '');
$filter_jenis  = trim($_GET['filter_jenis'] ?? '');
$q             = trim($_GET['q'] ?? '');
if ($filter_status !== '') $where_parts[] = "status='".mysqli_real_escape_string($conn,$filter_status)."'";
if ($filter_jenis  !== '') $where_parts[] = "jenis='".mysqli_real_escape_string($conn,$filter_jenis)."'";
if ($q !== '')             $where_parts[] = "(nama_perangkat LIKE '%".mysqli_real_escape_string($conn,$q)."%' OR lokasi LIKE '%".mysqli_real_escape_string($conn,$q)."%')";
$where_sql = $where_parts ? 'WHERE '.implode(' AND ', $where_parts) : '';

// ── PAGINATION ────────────────────────────────────────────────
$per_page    = 15;
$page        = max(1, (int)($_GET['page'] ?? 1));
$total_rows  = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM jadwal_maintenance $where_sql"))[0];
$total_pages = max(1, ceil($total_rows / $per_page));
$offset      = ($page - 1) * $per_page;
$jadwal_rows = mysqli_query($conn, "SELECT j.*, u.username as nama_user
    FROM jadwal_maintenance j
    LEFT JOIN users u ON j.id_user = u.id_user
    $where_sql
    ORDER BY
        CASE WHEN j.status = 'selesai' THEN 1 ELSE 0 END ASC,
        j.nama_perangkat ASC
    LIMIT $per_page OFFSET $offset");

// Statistik
$total_jadwal  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance"))[0];
$total_selesai = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status='selesai'"))[0];
$total_proses  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status='proses'"))[0];
$total_dekat   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"))[0];

// ── Data: Jadwal Mendatang (7 hari ke depan, belum selesai) ───
$total_mendatang = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"))[0];
$page_mendatang  = max(1, (int)($_GET['page_mendatang'] ?? 1));
$per_mendatang   = 10;
$offset_mendatang = ($page_mendatang - 1) * $per_mendatang;
$pages_mendatang = max(1, ceil($total_mendatang / $per_mendatang));
$rows_mendatang  = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY) ORDER BY tanggal_maintenance ASC LIMIT $per_mendatang OFFSET $offset_mendatang");

// ── Data: Jadwal Terlewat (tanggal sudah lewat, belum selesai) ─
$total_terlewat  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance < CURDATE()"))[0];
$page_terlewat   = max(1, (int)($_GET['page_terlewat'] ?? 1));
$per_terlewat    = 10;
$offset_terlewat = ($page_terlewat - 1) * $per_terlewat;
$pages_terlewat  = max(1, ceil($total_terlewat / $per_terlewat));
$rows_terlewat   = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance < CURDATE() ORDER BY tanggal_maintenance DESC LIMIT $per_terlewat OFFSET $offset_terlewat");

// ── Total Perhatian (terlewat + mendatang) ────────────────────
$total_perhatian = $total_terlewat + $total_mendatang;

$notif_unread  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM notifications WHERE to_role='Super Admin' AND is_read=0"))[0];
$stok_kritis   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang WHERE stok<=1"))[0];
$total_audit   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM audit_log"))[0];
$logins_today  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE() AND status='success'"))[0];
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Jadwal Maintenance — Super Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/signature_pad@4.1.7/dist/signature_pad.umd.min.js"></script>
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
    --bg-base:#f0f4f8;--bg-surface:#ffffff;--bg-raised:#f8fafc;--bg-overlay:#eef2f7;
    --border:#e2e8f0;--border-soft:#edf2f7;
    --text-1:#1a202c;--text-2:#4a5568;--text-3:#1a202c;;--text-4:#a0aec0;
    --grad-blue:linear-gradient(135deg,#3b82f6 0%,#60a5fa 100%);
    --grad-green:linear-gradient(135deg,#10b981 0%,#34d399 100%);
    --grad-teal:linear-gradient(135deg,#0ea5e9 0%,#38bdf8 100%);
    --grad-amber:linear-gradient(135deg,#f59e0b 0%,#fbbf24 100%);
    --grad-rose:linear-gradient(135deg,#f43f5e 0%,#fb7185 100%);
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
.sb-logo-mark{width:42px;height:42px;background:rgba(255,255,255,0.2);border-radius:12px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:14px;color:#fff;border:2px solid rgba(255,255,255,0.35);flex-shrink:0;}
.sb-app-name{font-weight:700;font-size:14px;color:#fff}
.sb-app-sub{font-size:11px;color:rgba(255,255,255,0.7);margin-top:2px}
.sb-user{margin:14px 14px 0;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #bfdbfe;border-radius:var(--radius);padding:11px 13px;display:flex;align-items:center;gap:10px;}
.sb-avatar{width:36px;height:36px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;color:#fff;flex-shrink:0;}
.sb-uname{font-weight:700;font-size:13px;color:#1e40af}
.sb-urole{font-size:10.5px;color:#3b82f6;font-weight:700;letter-spacing:.06em;text-transform:uppercase;margin-top:1px;}
.sb-nav{padding:14px 12px;flex:1;overflow-y:auto}
.sb-section-label{font-size:9.5px;font-weight:700;color:var(--text-4);letter-spacing:.12em;text-transform:uppercase;padding:0 8px;margin:14px 0 5px;}
.sb-section-label:first-child{margin-top:0}
.nav-item{display:flex;align-items:center;gap:10px;padding:9px 11px;border-radius:8px;color:var(--text-2);text-decoration:none;font-size:13px;font-weight:500;transition:all .15s;margin-bottom:2px;cursor:pointer;border:1px solid transparent;}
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
.main-wrapper{margin-left:0;flex:1;display:flex;flex-direction:column;min-height:100vh;transition:margin-left .3s cubic-bezier(.4,0,.2,1);}
.main-wrapper.pushed{margin-left:var(--sidebar-w)}

/* TOPBAR */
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

/* STAT CARDS */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:14px;margin-bottom:22px;}
.stat-card{border-radius:var(--radius-lg);padding:18px 20px;position:relative;overflow:hidden;color:#fff;box-shadow:var(--shadow);transition:transform .2s;}
.stat-card:hover{transform:translateY(-3px)}
.stat-card::after{content:'';position:absolute;top:-25px;right:-25px;width:90px;height:90px;border-radius:50%;background:rgba(255,255,255,0.12);pointer-events:none;}
.sc-icon{font-size:22px;margin-bottom:10px;position:relative;z-index:1;}
.sc-value{font-size:30px;font-weight:800;line-height:1;letter-spacing:-.02em;position:relative;z-index:1;}
.sc-label{font-size:10.5px;font-weight:700;opacity:.85;margin-top:4px;text-transform:uppercase;letter-spacing:.08em;position:relative;z-index:1;}
.sc-blue{background:var(--grad-blue)}.sc-green{background:var(--grad-green)}.sc-teal{background:var(--grad-teal)}.sc-rose{background:var(--grad-rose)}.sc-amber{background:var(--grad-amber)}

/* CARD */
.card{background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);margin-bottom:18px;overflow:hidden;box-shadow:var(--shadow-sm);}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:15px 20px;border-bottom:1.5px solid #93c5fd;flex-wrap:wrap;gap:8px;background:#dbeafe;}
.card-title{font-weight:700;font-size:13.5px;color:#1e3a6e;}
.card-body{padding:20px}

/* FORM PANEL (inline) */
.form-panel{background:var(--bg-surface);border:1.5px solid #93c5fd;border-radius:var(--radius-lg);padding:24px;margin-bottom:20px;box-shadow:0 8px 24px rgba(59,130,246,0.12);animation:slideIn .2s ease;}
@keyframes slideIn{from{opacity:0;transform:translateY(-10px)}to{opacity:1;transform:translateY(0)}}

/* FORM */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
.form-grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px;}
.form-group{display:flex;flex-direction:column;gap:6px;}
.form-group.full{grid-column:1/-1}
label{font-size:12.5px;font-weight:600;color:var(--text-2);}
.form-control{padding:9px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:#fff;transition:border-color .15s,box-shadow .15s;outline:none;}
.form-control:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.15);}
.form-control::placeholder{color:var(--text-4)}
select.form-control{cursor:pointer}
.form-hint{font-size:11.5px;color:var(--text-4);margin-top:2px;}
.form-actions{display:flex;gap:10px;margin-top:6px;flex-wrap:wrap;}
.req{color:#f43f5e;margin-left:2px}

/* FILE UPLOAD */
.file-upload-area{border:2px dashed var(--border);border-radius:10px;padding:18px;text-align:center;cursor:pointer;transition:all .2s;background:var(--bg-raised);}
.file-upload-area:hover{border-color:#3b82f6;background:#eff6ff;}
.file-upload-area svg{width:26px;height:26px;color:var(--text-3);margin-bottom:8px;}
.file-upload-area p{font-size:13px;color:var(--text-3);}
.file-upload-area span{font-size:12px;color:#3b82f6;font-weight:600;}
.file-preview{margin-top:10px;border-radius:8px;max-height:120px;max-width:100%;object-fit:contain;display:none;border:1px solid var(--border);}
.file-existing{display:flex;align-items:center;gap:8px;background:#f0f9ff;border:1px solid #bae6fd;border-radius:8px;padding:8px 12px;margin-bottom:8px;font-size:12px;color:#0369a1;}
.file-existing img{width:36px;height:36px;object-fit:cover;border-radius:6px;border:1px solid var(--border);}

/* SIGNATURE PAD */
.sig-row{display:grid;grid-template-columns:1fr 1fr;gap:14px;}
.sig-col-title{font-size:11px;font-weight:700;color:#1e40af;text-transform:uppercase;letter-spacing:.06em;text-align:center;padding:7px 10px;background:#eff6ff;border:1px solid #bfdbfe;border-radius:8px;margin-bottom:6px;}
.sig-container{border:1.5px solid var(--border);border-radius:10px;overflow:hidden;background:#fff;}
.sig-canvas{width:100%;height:140px;display:block;cursor:crosshair;touch-action:none;}
.sig-toolbar{display:flex;gap:8px;padding:7px 10px;background:var(--bg-raised);border-top:1px solid var(--border);align-items:center;}
.sig-toolbar span{font-size:11px;color:var(--text-3);flex:1;}
.btn-sig-clear{padding:4px 10px;border-radius:6px;border:1px solid var(--border);background:var(--bg-surface);font-size:11px;font-weight:600;color:#f43f5e;cursor:pointer;font-family:inherit;transition:background .15s;}
.btn-sig-clear:hover{background:#fff1f2;}
.sig-existing{display:flex;align-items:center;gap:8px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:7px 10px;margin-bottom:6px;font-size:12px;color:#15803d;}
.sig-existing img{max-height:32px;max-width:80px;border:1px solid var(--border);border-radius:4px;background:#fff;}

/* INTERVAL INFO */
.interval-info{background:#f5f3ff;border:1px solid #ddd6fe;border-radius:8px;padding:9px 12px;font-size:12px;color:#6d28d9;display:flex;align-items:center;gap:8px;margin-top:4px;}
.interval-info svg{width:14px;height:14px;flex-shrink:0;}

/* FILTER BAR */
.filter-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px;}
.filter-bar .form-control{padding:7px 11px;font-size:12.5px;}
.search-wrap{position:relative;flex:1;min-width:180px;}
.search-wrap input{padding-left:34px;}
.search-wrap svg{position:absolute;left:10px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:var(--text-4)}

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
.btn-sm{padding:7px 14px;font-size:12.5px}
.btn-xs{padding:5px 10px;font-size:11.5px;border-radius:6px}

/* TABLE */
.tbl-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:13px;border:1px solid #bfdbfe;}
thead th{
    background:linear-gradient(135deg,#eff6ff 0%,#dbeafe 100%);
    color:#1e40af;
    font-size:10.5px;
    font-weight:700;
    letter-spacing:.09em;
    text-transform:uppercase;
    padding:11px 14px;
    border-bottom:2px solid #93c5fd;
    border-right:1px solid #bfdbfe;
    text-align:left;
    white-space:nowrap;
}
thead th:last-child{border-right:none;}
thead th:last-child{border-right:none;}
tbody tr{
    background:#ffffff;
    border-bottom:1px solid #e8f0fe;
    transition:background .18s ease,box-shadow .18s ease;
}
tbody tr:last-child{border-bottom:none;}
tbody tr:hover{
    background:linear-gradient(90deg,#eff6ff 0%,#f8fbff 100%) !important;
    box-shadow:inset 3px 0 0 #3b82f6;
}
tbody tr:hover td{color:var(--text-1) !important;}
tbody td{
    padding:10px 14px;
    vertical-align:middle;
    color:var(--text-1);
    border-right:1px solid #e8f0fe;
    background:transparent;
    transition:background .18s ease;
}
tbody td:last-child{border-right:none;}
.text-muted{color:var(--text-3);font-size:12px;}
 
/* ── Override: baris data tabel Perhatian tetap putih ── */
.tbl-terlewat tbody tr,
.tbl-mendatang tbody tr {
    background:#ffffff !important;
}
.tbl-terlewat tbody tr:hover {
    background:linear-gradient(90deg,#fff1f2 0%,#fff5f5 100%) !important;
    box-shadow:inset 3px 0 0 #f43f5e;
}
.tbl-mendatang tbody tr:hover {
    background:linear-gradient(90deg,#fffbeb 0%,#fefce8 100%) !important;
    box-shadow:inset 3px 0 0 #f59e0b;
}

/* BADGE */
.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:600;white-space:nowrap;border:1px solid transparent;}
.badge-green{background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-blue{background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}
.badge-amber{background:#fef3c7;color:#92400e;border-color:#fcd34d}
.badge-rose{background:#ffe4e6;color:#9f1239;border-color:#fda4af}
.badge-teal{background:#ccfbf1;color:#065f46;border-color:#5eead4}
.badge-gray{background:#f1f5f9;color:var(--text-2);border-color:var(--border)}
.badge-violet{background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}
.badge-orange{background:#fff7ed;color:#9a3412;border-color:#fdba74}

/* ALERT */
.alert{padding:12px 16px;border-radius:10px;font-size:13px;font-weight:500;margin-bottom:16px;display:flex;align-items:center;gap:10px;}
.alert-success{background:#d1fae5;color:#065f46;border:1px solid #6ee7b7;}
.alert-danger{background:#ffe4e6;color:#9f1239;border:1px solid #fda4af;}

/* MEDIA CELLS */
.thumb-foto{width:40px;height:40px;border-radius:8px;object-fit:cover;cursor:pointer;border:1px solid var(--border);transition:transform .15s;}
.thumb-foto:hover{transform:scale(1.08);}
.ttd-preview{max-height:36px;max-width:80px;border:1px solid var(--border);border-radius:6px;background:#fff;cursor:pointer;transition:transform .15s;}
.ttd-preview:hover{transform:scale(1.05);}
.no-foto{font-size:11px;color:var(--text-4);}

/* AUTO BADGE */
.auto-badge{display:inline-flex;align-items:center;gap:4px;font-size:10px;background:#fef3c7;color:#92400e;padding:2px 7px;border-radius:100px;border:1px solid #fde68a;font-weight:600;margin-left:4px;}
.lokasi-badge{display:inline-flex;align-items:center;gap:4px;font-size:11px;background:#f0f9ff;color:#0369a1;padding:2px 8px;border-radius:100px;border:1px solid #bae6fd;font-weight:500;}
.lokasi-badge svg{width:10px;height:10px;}

/* LIGHTBOX */
.lightbox{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.85);z-index:400;align-items:center;justify-content:center;}
.lightbox.open{display:flex;}
.lightbox img{max-width:90vw;max-height:90vh;border-radius:12px;box-shadow:0 20px 60px rgba(0,0,0,0.4);}
.lightbox-close{position:absolute;top:20px;right:24px;color:white;font-size:36px;cursor:pointer;background:none;border:none;line-height:1;}

/* PAGINATION */
.pagination{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:14px;}
.page-btn{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:34px;padding:0 8px;border-radius:8px;border:1px solid var(--border);font-size:12.5px;font-weight:600;color:var(--text-2);background:#fff;text-decoration:none;transition:all .15s;}
.page-btn:hover{background:#eff6ff;color:#1d4ed8;border-color:#93c5fd}
.page-btn.active{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-color:#1d4ed8;}
.page-btn.disabled{opacity:.4;pointer-events:none;}

.empty-state{text-align:center;padding:40px;color:var(--text-4);font-size:13px}
.section-hd{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px;}
.section-title{font-size:20px;font-weight:800;color:var(--text-1);letter-spacing:-.02em}
.section-sub{font-size:12.5px;color:var(--text-3);margin-top:3px}

/* ALERT WARNING */
.alert-warning{background:#fef3c7;color:#92400e;border:1px solid #fcd34d;}

/* ── TAB NAVIGATION ── */
.tab-nav{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:20px;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;}
.tab-nav::-webkit-scrollbar{display:none}
.tab-btn{display:inline-flex;align-items:center;gap:7px;padding:10px 18px;border:none;border-bottom:2.5px solid transparent;margin-bottom:-2px;background:none;cursor:pointer;font-family:inherit;font-size:13px;font-weight:600;color:var(--text-3);transition:all .2s;white-space:nowrap;border-radius:0;}
.tab-btn svg{width:15px;height:15px;flex-shrink:0;}
.tab-btn:hover{color:var(--text-1);background:#f8fafc;}
.tab-btn.active{color:#1d4ed8;border-bottom-color:#1d4ed8;}
.tab-btn .tab-count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;border-radius:10px;font-size:10.5px;font-weight:700;background:#dbeafe;color:#1d4ed8;transition:all .2s;}
.tab-btn.active .tab-count{background:#1d4ed8;color:#fff;}
.tab-btn.tab-warn .tab-count{background:#fef3c7;color:#92400e;}
.tab-btn.active.tab-warn .tab-count{background:#f59e0b;color:#fff;}
.tab-btn.tab-danger .tab-count{background:#ffe4e6;color:#e11d48;}
.tab-btn.active.tab-danger .tab-count{background:#e11d48;color:#fff;}
.tab-pane{display:none;animation:tabFadeIn .18s ease;}
.tab-pane.active{display:block;}
@keyframes tabFadeIn{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:translateY(0)}}

/* Perhatian section cards */
.perhatian-section-title{font-size:14px;font-weight:700;margin-bottom:12px;display:flex;align-items:center;gap:8px;}
.hari-badge{display:inline-flex;align-items:center;justify-content:center;background:#fef3c7;color:#92400e;border:1px solid #fcd34d;border-radius:6px;padding:2px 8px;font-size:11px;font-weight:700;white-space:nowrap;}
.hari-badge.merah{background:#ffe4e6;color:#9f1239;border-color:#fda4af;}

@media(max-width:960px){
    .main-wrapper.pushed{margin-left:0}
    .form-grid,.form-grid-3,.sig-row{grid-template-columns:1fr}
    .content{padding:16px}
    .topbar{padding:0 16px}
    .role-chip{display:none}
}
/* ── RIWAYAT SERVICE ── */
.btn-print-row{display:inline-flex;align-items:center;gap:4px;background:#f0fdf4;color:#15803d;border:1px solid #bbf7d0;padding:5px 10px;border-radius:7px;font-size:11px;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s;white-space:nowrap;}
.btn-print-row:hover{background:#dcfce7;}
.btn-print-row svg{width:12px;height:12px;}
.btn-export-pdf2{display:inline-flex;align-items:center;gap:6px;background:#fff1f2;color:#be123c;border:1px solid #fecdd3;padding:8px 14px;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer;font-family:inherit;transition:all .15s;white-space:nowrap;}
.btn-export-pdf2:hover{background:#ffe4e6;}
.device-cell-r{display:flex;align-items:center;gap:8px;}
.device-dot-r{width:7px;height:7px;border-radius:50%;background:#10b981;flex-shrink:0;}

/* Modal */
.modal-overlay-r{display:none;position:fixed;inset:0;background:rgba(15,23,42,0.65);z-index:500;align-items:center;justify-content:center;backdrop-filter:blur(4px);}
.modal-overlay-r.open{display:flex;}
.modal-box-r{background:white;border-radius:20px;padding:32px;width:500px;max-width:92vw;box-shadow:0 24px 60px rgba(0,0,0,0.3);animation:popIn2 .25s ease;}
@keyframes popIn2{from{opacity:0;transform:scale(0.94)}to{opacity:1;transform:scale(1)}}
.modal-title-r{font-size:16px;font-weight:700;color:#0f172a;margin-bottom:4px;}
.modal-sub-r{font-size:12px;color:#64748b;margin-bottom:22px;}
.modal-grid-r{display:grid;grid-template-columns:1fr 1fr;gap:16px;}
.modal-fg{display:flex;flex-direction:column;gap:6px;}
.modal-fg label{font-size:11px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:.05em;}
.modal-fg input{border:1.5px solid #e2e8f0;border-radius:8px;padding:9px 12px;font-size:13px;font-family:inherit;color:#0f172a;outline:none;transition:border-color .15s;}
.modal-fg input:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.1);}
.modal-divider-r{grid-column:1/-1;border:none;border-top:1px dashed #e2e8f0;margin:4px 0;}
.modal-actions-r{display:flex;gap:10px;margin-top:22px;justify-content:flex-end;}
.btn-modal-cancel-r{padding:9px 18px;border:1.5px solid #e2e8f0;border-radius:8px;background:white;color:#64748b;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;}
.btn-modal-cancel-r:hover{background:#f8fafc;}
.btn-modal-print-r{padding:9px 22px;border:none;border-radius:8px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:white;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;display:flex;align-items:center;gap:7px;}
.btn-modal-print-r:hover{filter:brightness(1.07);}

/* Loading overlay */
.loading-overlay-r{display:none;position:fixed;inset:0;background:rgba(15,23,42,0.72);z-index:400;align-items:center;justify-content:center;flex-direction:column;gap:16px;}
.loading-overlay-r.open{display:flex;}
.loading-spinner-r{width:48px;height:48px;border:4px solid rgba(255,255,255,.25);border-top-color:#fff;border-radius:50%;animation:spin2 .75s linear infinite;}
.loading-text-r{color:white;font-size:14px;font-weight:600;}
.loading-sub-r{color:rgba(255,255,255,.65);font-size:12px;}
@keyframes spin2{to{transform:rotate(360deg)}}

/* PDF PRINT AREA */
#pdf-print-area-r{position:fixed;top:0;left:-99999px;width:100%;visibility:hidden;pointer-events:none;z-index:-1;}

@media print{
    *{-webkit-print-color-adjust:exact!important;print-color-adjust:exact!important;}
     body{background:#fff!important;}  
    body>*{display:none!important;}
    #pdf-print-area-r{display:block!important;position:static!important;top:auto!important;left:auto!important;width:100%!important;visibility:visible!important;pointer-events:auto!important;z-index:auto!important;background:white;font-family:Arial,sans-serif;}
    #section-all-r{display:none;}
    #section-ba-r{display:none;}
    #pdf-print-area-r.mode-all #section-all-r{display:block;}
    #pdf-print-area-r.mode-ba  #section-ba-r{display:block;}

    /* ALL MODE */
    .pdf-kop-r{display:flex;align-items:center;justify-content:space-between;padding:10px 18px 8px;border-bottom:3px solid #0f2d6e;margin-bottom:0;}
    .pdf-kop-left-r{display:flex;align-items:center;gap:12px;}
    .pdf-kop-logo-r{height:46px;width:auto;object-fit:contain;display:block;}
    .pdf-kop-div-r{width:2px;height:40px;background:#0f2d6e!important;border-radius:2px;flex-shrink:0;}
    .pdf-kop-org-main-r{font-size:12px;font-weight:700;color:#0f2d6e!important;}
    .pdf-kop-org-sub-r{font-size:9px;color:#374151!important;margin-top:2px;}
    .pdf-kop-right-r{text-align:right;font-size:8px;color:#6b7280!important;line-height:1.6;}
    .pdf-title-bar-r{background:#0f2d6e!important;background:linear-gradient(135deg,#0f2d6e 0%,#1d4ed8 100%)!important;padding:7px 18px;display:flex;align-items:center;justify-content:space-between;margin:6px 18px 0;border-radius:4px 4px 0 0;}
    .pdf-title-text-r{font-size:11px;font-weight:700;color:#fff!important;letter-spacing:.04em;text-transform:uppercase;}
    .pdf-title-meta-r{font-size:8px;color:rgba(255,255,255,.85)!important;}
    .pdf-info-strip-r{display:flex;gap:0;background:#f8faff!important;margin:0 18px;border:1px solid #dde5f4;border-top:none;border-radius:0 0 4px 4px;}
    .pdf-info-item-r{flex:1;padding:5px 10px;border-right:1px solid #dde5f4;font-size:8px;}
    .pdf-info-item-r:last-child{border-right:none;}
    .pdf-info-label-r{color:#6b7280!important;font-weight:600;text-transform:uppercase;letter-spacing:.06em;font-size:7px;margin-bottom:1px;}
    .pdf-info-value-r{color:#0f172a!important;font-weight:700;font-size:8.5px;}
    .pdf-table-wrap-r{padding:6px 14px 8px;}
    .pdf-table-r{width:100%;border-collapse:collapse;font-size:7px;table-layout:fixed;}
    .pdf-table-r thead tr{background:#0f2d6e!important;}
    .pdf-table-r thead th{padding:5px;text-align:left;font-weight:700;color:#fff!important;font-size:6.5px;letter-spacing:.04em;text-transform:uppercase;border:1px solid #1d4ed8;background:#0f2d6e!important;word-wrap:break-word;vertical-align:middle;}
    .pdf-table-r tbody tr:nth-child(even) td{background:#f0f5ff!important;}
    .pdf-table-r tbody tr:nth-child(odd)  td{background:#fff!important;}
    .pdf-table-r tbody tr:last-child td{border-bottom:2px solid #0f2d6e;}
    .pdf-table-r td{padding:4px 5px;border:1px solid #dde5f4;color:#0f172a!important;vertical-align:middle;word-wrap:break-word;}
    .pdf-table-r td.center{text-align:center;}
    .pdf-table-r td.no-col{font-weight:700;color:#6b7280!important;text-align:center;font-size:7px;}
    .pdf-img-r{width:32px;height:32px;object-fit:cover;border-radius:3px;border:1px solid #dde5f4;display:block;margin:0 auto;}
    .pdf-ttd-r{max-width:55px;max-height:26px;object-fit:contain;display:block;margin:0 auto;background:#fff!important;border:1px solid #dde5f4;border-radius:2px;}
    .pdf-device-name-r{font-weight:700;font-size:7px;color:#0f172a!important;}
    .pdf-footer-r{margin:0 18px;padding:6px 0 8px;border-top:1px solid #dde5f4;display:flex;justify-content:space-between;align-items:flex-end;}
    .pdf-footer-left-r{font-size:7.5px;color:#6b7280!important;line-height:1.6;}

    /* BA MODE */
    .ba-kop-r{display:table;width:100%;border-collapse:collapse;border:1.5px solid #000;margin-bottom:10px;}
    .ba-kop-logo-cell-r{display:table-cell;width:90px;vertical-align:middle;padding:6px 10px;border-right:1.5px solid #000;}
    .ba-kop-logo-cell-r img{height:44px;width:auto;display:block;}
    .ba-kop-info-r{display:table-cell;vertical-align:top;padding:0;}
    .ba-kop-row-r{display:table;width:100%;border-collapse:collapse;border-bottom:1px solid #000;}
    .ba-kop-row-r:last-child{border-bottom:none;}
    .ba-kop-col-left-r{display:table-cell;padding:4px 8px;border-right:1px solid #000;font-size:9pt;vertical-align:middle;}
    .ba-kop-col-right-r{display:table-cell;width:200px;padding:4px 8px;font-size:9pt;vertical-align:middle;}
    .ba-body-r{padding:0 4px;}
    .ba-intro-r{font-size:10pt;margin-bottom:10px;line-height:1.6;}
    .ba-table-r{width:100%;border-collapse:collapse;margin-bottom:14px;font-size:9pt;table-layout:fixed;}
    .ba-table-r th{border:1px solid #000;padding:6px;text-align:center;background:#f0f0f0!important;font-weight:bold!important;color:#000!important;font-size:8.5pt;word-wrap:break-word;line-height:1.4;vertical-align:middle;}
    .ba-table-r th:last-child,
    .ba-table-r td:last-child {
    border-right: 1.5px solid #000 !important;
}
    .ba-table-r td{border:1px solid #000;padding:6px;vertical-align:middle;word-wrap:break-word;}
    .ba-table-r td.center{text-align:center;}
    .ba-table-r .col-ttd-r{width:22%;text-align:center;vertical-align:middle;padding:8px 4px!important;}
    .ba-table-r .col-ttd-r img{max-height:55px;max-width:130px;display:block;margin:0 auto;}
    .ba-closing-r{font-size:10pt;margin-bottom:16px;line-height:1.6;}
    .ba-ttd-section-r{display:flex;justify-content:space-around;margin-top:10px;gap:10px;}
    .ba-ttd-col-r{text-align:center;flex:1;}
    .ba-ttd-title-r{font-size:9pt;font-weight:bold;margin-bottom:4px;line-height:1.4;}
    .ba-ttd-img-wrap-r{height:80px;display:flex;align-items:flex-end;justify-content:center;padding-bottom:4px;}
    .ba-ttd-img-wrap-r img{max-height:75px;max-width:160px;}
    .ba-ttd-line-r{border-top:1px solid #000;width:160px;margin:0 auto 4px;}
    .ba-ttd-name-r{font-size:9.5pt;font-weight:bold;}
    .ba-ttd-role-r{font-size:8.5pt;}
    @page{margin:8mm 10mm;size:A4 portrait;}
}
.ba-table-r {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 14px;
    font-size: 9pt;
    table-layout: fixed;
    border: 1.5px solid #000; /* tambahkan ini */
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
            <?php if($total_audit > 0): ?><span class="nav-badge"><?= $total_audit ?></span><?php endif; ?>
        </a>
        <div class="sb-section-label">Manajemen</div>
        <a class="nav-item" href="superadmin_users.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            Manajemen User
        </a>
        <a class="nav-item active" href="superadmin_jadwal.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            Jadwal Maintenance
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
                <div class="topbar-title">📅 Jadwal Maintenance</div>
                <div class="topbar-sub">Kelola seluruh jadwal pemeliharaan perangkat IT</div>
            </div>
        </div>
        <div class="topbar-right">
            <div class="role-chip">▲ SUPER ADMIN</div>
        </div>
    </header>

    <main class="content">

        <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
            <?= $flash['type'] === 'success' ? '✅' : '❌' ?> <?= esc($flash['msg']) ?>
        </div>
        <?php endif; ?>

        <?php if ($error_msg): ?>
        <div class="alert alert-danger">❌ <?= esc($error_msg) ?></div>
        <?php endif; ?>

        <?php
        $total_perhatian = $total_terlewat + $total_mendatang;
        if ($total_perhatian > 0): ?>
        <div class="alert alert-warning" style="cursor:pointer;user-select:none;" onclick="switchTabJadwal('perhatian')">
            ⚠️
            <?php if ($total_terlewat > 0): ?>
            <strong><?= $total_terlewat ?> jadwal terlewat</strong>
            <?php endif; ?>
            <?php if ($total_terlewat > 0 && $total_mendatang > 0): ?> &amp; <?php endif; ?>
            <?php if ($total_mendatang > 0): ?>
            <strong><?= $total_mendatang ?> jadwal mendatang</strong> dalam 7 hari ke depan
            <?php endif; ?>
            belum diselesaikan.
            <span style="margin-left:8px;font-weight:700;text-decoration:underline;color:#92400e;cursor:pointer;" onclick="switchTabJadwal('perhatian')">Lihat →</span>
        </div>
        <?php endif; ?>

        <div class="section-hd">
            <div>
                <div class="section-title">Jadwal Maintenance</div>
                <div class="section-sub">Total <?= $total_jadwal ?> jadwal tercatat dalam sistem</div>
            </div>
            <?php if (!$show_form): ?>
            <a href="superadmin_jadwal.php?action=add" class="btn btn-primary">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Tambah Jadwal
            </a>
            <?php endif; ?>
        </div>

        <!-- STAT MINI -->
        <div class="stats-grid">
            <div class="stat-card sc-blue" style="cursor:pointer" onclick="switchTabJadwal('daftar')"><div class="sc-icon">📋</div><div class="sc-value"><?= $total_jadwal ?></div><div class="sc-label">Total Jadwal</div></div>
            <div class="stat-card sc-green" style="cursor:pointer" onclick="switchTabJadwal('daftar')"><div class="sc-icon">✅</div><div class="sc-value"><?= $total_selesai ?></div><div class="sc-label">Selesai</div></div>
            <div class="stat-card sc-teal" style="cursor:pointer" onclick="switchTabJadwal('daftar')"><div class="sc-icon">⚙️</div><div class="sc-value"><?= $total_proses ?></div><div class="sc-label">Proses</div></div>
            <div class="stat-card sc-rose" style="cursor:pointer" onclick="switchTabJadwal('perhatian')"><div class="sc-icon">⚠️</div><div class="sc-value"><?= $total_dekat ?></div><div class="sc-label">7 Hari Ke Depan</div></div>
            <div class="stat-card sc-amber" style="cursor:pointer" onclick="switchTabJadwal('daftar')"><div class="sc-icon">⏳</div><div class="sc-value"><?= $total_jadwal - $total_selesai ?></div><div class="sc-label">Belum Selesai</div></div>
        </div>

        <!-- ══ TAB NAVIGATION ══ -->
        <nav class="tab-nav" id="mainTabNav">
            <button class="tab-btn active" id="tab-btn-daftar" onclick="switchTabJadwal('daftar')">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                Daftar Jadwal
                <span class="tab-count"><?= $total_rows ?></span>
            </button>
            <button class="tab-btn <?= $total_terlewat > 0 ? 'tab-danger' : ($total_mendatang > 0 ? 'tab-warn' : '') ?>"
                    id="tab-btn-perhatian" onclick="switchTabJadwal('perhatian')">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                Perhatian
                <?php if ($total_perhatian > 0): ?>
                <span class="tab-count"><?= $total_perhatian ?></span>
                <?php endif; ?>
            </button>
            <button class="tab-btn" id="tab-btn-riwayat" onclick="switchTabJadwal('riwayat')">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                Riwayat Service
            </button>
        </nav>

        <!-- ══ TAB: DAFTAR JADWAL ══ -->
        <div class="tab-pane active" id="tab-daftar">

        <!-- ══ FORM TAMBAH / EDIT ══ -->
        <?php if ($show_form): ?>
        <div class="form-panel">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px;">
                <div>
                    <div style="font-size:16px;font-weight:800;color:var(--text-1)">
                        <?= $edit_data ? '✏️ Edit Jadwal' : '➕ Tambah Jadwal Baru' ?>
                    </div>
                    <div style="font-size:12px;color:var(--text-3);margin-top:2px">
                        <?= $edit_data ? 'Perbarui informasi jadwal maintenance' : 'Isi form berikut untuk menambahkan jadwal baru' ?>
                    </div>
                </div>
                <a href="superadmin_jadwal.php" class="btn btn-secondary btn-sm">✕ Batal</a>
            </div>

            <form method="POST" action="superadmin_jadwal.php" enctype="multipart/form-data">
                <?php if ($edit_data): ?>
                <input type="hidden" name="id_jadwal" value="<?= $edit_data['id_jadwal'] ?>">
                <?php else: ?>
                <input type="hidden" name="id_jadwal" value="0">
                <?php endif; ?>
                <input type="hidden" name="save_jadwal" value="1">
                <!-- Hidden fields untuk TTD (diisi oleh JS) -->
                <input type="hidden" name="tanda_tangan_pelaksana" id="ttd-data-pelaksana">
                <input type="hidden" name="tanda_tangan_pj" id="ttd-data-pj">

                <!-- Baris 1: Nama + Lokasi -->
                <div class="form-grid" style="margin-bottom:14px">
                    <div class="form-group">
                        <label>Nama Perangkat <span class="req">*</span></label>
                        <input type="text" name="nama_perangkat" class="form-control"
                               placeholder="cth: Switch Distribusi, UPS Switch, dll"
                               value="<?= esc($edit_data['nama_perangkat'] ?? '') ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Lokasi <span class="req">*</span></label>
                        <select name="lokasi" class="form-control" required>
                            <option value="">-- Pilih Lokasi --</option>
                            <?php foreach($daftar_lokasi as $lok): ?>
                            <option value="<?= esc($lok) ?>" <?= (($edit_data['lokasi'] ?? '') === $lok) ? 'selected' : '' ?>><?= esc($lok) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <!-- Baris 2: Tanggal + Jenis + Status -->
                <div class="form-grid-3" style="margin-bottom:14px">
                    <div class="form-group">
                        <label>Tanggal Maintenance <span class="req">*</span></label>
                        <input type="date" name="tanggal_maintenance" class="form-control"
                               value="<?= esc($edit_data['tanggal_maintenance'] ?? date('Y-m-d')) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Jenis Maintenance <span class="req">*</span></label>
                        <select name="jenis" class="form-control" required>
                            <option value="">— Pilih Jenis —</option>
                            <?php foreach($jenis_list as $j): ?>
                            <option value="<?= esc($j) ?>" <?= (($edit_data['jenis'] ?? '') === $j) ? 'selected' : '' ?>><?= esc($j) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status" class="form-control">
                            <?php foreach($status_list as $s): ?>
                            <option value="<?= esc($s) ?>" <?= (($edit_data['status'] ?? 'Terjadwal') === $s) ? 'selected' : '' ?>><?= esc(ucfirst($s)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-hint" style="color:#15803d;">💡 Ubah ke <strong>Selesai</strong> → jadwal berikutnya otomatis dibuat.</div>
                    </div>
                </div>

                <!-- Baris 3: Interval -->
                <div class="form-grid" style="margin-bottom:16px">
                    <div class="form-group">
                        <label>Interval Service Otomatis</label>
                        <select name="interval_bulan" class="form-control" id="interval-select" onchange="updateIntervalInfo()">
                            <?php foreach($interval_list as $val => $label): ?>
                            <option value="<?= $val ?>" <?= ((int)($edit_data['interval_bulan'] ?? 0) === $val) ? 'selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="interval-info" id="interval-info" style="display:none;">
                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 014-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 01-4 4H3"/></svg>
                            <span id="interval-text"></span>
                        </div>
                    </div>
                    <div></div>
                </div>

                <!-- ══ FOTO BUKTI SERVICE ══ -->
                <div class="form-group" style="margin-bottom:16px">
                    <label>Foto Bukti Service</label>
                    <?php if ($edit_data && !empty($edit_data['foto_bukti'])): ?>
                    <div class="file-existing">
                        <img src="uploads/foto_service/<?= esc($edit_data['foto_bukti']) ?>" alt="Foto saat ini" onclick="openLightbox(this.src)" style="cursor:pointer;">
                        <div>
                            <div style="font-weight:600;">Foto saat ini: <?= esc($edit_data['foto_bukti']) ?></div>
                            <div style="font-size:11px;opacity:.7;">Upload baru untuk mengganti foto yang ada.</div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="file-upload-area" id="drop-zona" onclick="document.getElementById('foto-input').click()">
                        <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 01-2 2H5a2 2 0 01-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                        <p><?= $edit_data && !empty($edit_data['foto_bukti']) ? 'Klik untuk ganti foto' : 'Klik atau drag foto ke sini' ?></p>
                        <span>JPG, PNG, WEBP — maks. 5 MB</span>
                        <img id="foto-preview" class="file-preview" alt="Preview">
                    </div>
                    <input type="file" name="foto_bukti" id="foto-input" accept="image/*" style="display:none" onchange="previewFoto(this)">
                </div>

                <!-- ══ TANDA TANGAN DIGITAL ══ -->
                <div class="form-group" style="margin-bottom:20px">
                    <label>Tanda Tangan Digital</label>
                    <div class="form-hint" style="margin-bottom:10px;">Gunakan mouse atau layar sentuh. <?= $edit_data ? 'Kosongkan untuk mempertahankan TTD lama.' : '' ?></div>
                    <div class="sig-row">
                        <!-- TTD Pelaksana -->
                        <div>
                            <div class="sig-col-title">✍️ TTD Pelaksana PM</div>
                            <?php if ($edit_data && !empty($edit_data['tanda_tangan_pelaksana'])): ?>
                            <div class="sig-existing">
                                <img src="<?= esc($edit_data['tanda_tangan_pelaksana']) ?>" alt="TTD Pelaksana" onclick="openLightbox(this.src)" style="cursor:pointer;">
                                <span>TTD Pelaksana sudah ada ✓ — Gambar ulang untuk mengganti.</span>
                            </div>
                            <?php endif; ?>
                            <div class="sig-container">
                                <canvas class="sig-canvas" id="sig-canvas-pelaksana"></canvas>
                                <div class="sig-toolbar">
                                    <span id="sig-hint-pelaksana">Tanda tangan di sini...</span>
                                    <button type="button" class="btn-sig-clear" onclick="clearSig('pelaksana')">Hapus</button>
                                </div>
                            </div>
                        </div>
                        <!-- TTD PJ -->
                        <div>
                            <div class="sig-col-title">✍️ TTD PJ Area Data Center</div>
                            <?php if ($edit_data && !empty($edit_data['tanda_tangan_pj'])): ?>
                            <div class="sig-existing">
                                <img src="<?= esc($edit_data['tanda_tangan_pj']) ?>" alt="TTD PJ" onclick="openLightbox(this.src)" style="cursor:pointer;">
                                <span>TTD PJ sudah ada ✓ — Gambar ulang untuk mengganti.</span>
                            </div>
                            <?php endif; ?>
                            <div class="sig-container">
                                <canvas class="sig-canvas" id="sig-canvas-pj"></canvas>
                                <div class="sig-toolbar">
                                    <span id="sig-hint-pj">Tanda tangan di sini...</span>
                                    <button type="button" class="btn-sig-clear" onclick="clearSig('pj')">Hapus</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tombol Simpan -->
                <div class="form-actions">
                    <button type="submit" class="btn btn-success" onclick="saveSigBeforeSubmit()">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        <?= $edit_data ? 'Simpan Perubahan' : 'Tambahkan Jadwal' ?>
                    </button>
                    <a href="superadmin_jadwal.php" class="btn btn-secondary">Batal</a>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <!-- ══ TABEL JADWAL ══ -->
        <div class="card">
            <div class="card-header">
                <div class="card-title">📋 Daftar Jadwal Maintenance</div>
                <span style="font-size:12px;color:var(--text-3)"><?= $total_rows ?> data ditemukan</span>
            </div>
            <div style="padding:14px 20px;border-bottom:1px solid var(--border);background:var(--bg-raised)">
                <form method="GET" action="superadmin_jadwal.php" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
                    <div class="search-wrap">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <input type="text" name="q" class="form-control" placeholder="Cari perangkat atau lokasi..." value="<?= esc($q) ?>">
                    </div>
                    <select name="filter_status" class="form-control" style="min-width:140px">
                        <option value="">Semua Status</option>
                        <?php foreach($status_list as $s): ?>
                        <option value="<?= esc($s) ?>" <?= $filter_status === $s ? 'selected' : '' ?>><?= esc(ucfirst($s)) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="filter_jenis" class="form-control" style="min-width:160px">
                        <option value="">Semua Jenis</option>
                        <?php foreach($jenis_list as $j): ?>
                        <option value="<?= esc($j) ?>" <?= $filter_jenis === $j ? 'selected' : '' ?>><?= esc($j) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">🔍 Filter</button>
                    <?php if ($q || $filter_status || $filter_jenis): ?>
                    <a href="superadmin_jadwal.php" class="btn btn-secondary btn-sm">✕ Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Perangkat</th>
                            <th>Lokasi</th>
                            <th style="min-width:110px;">Tanggal</th>
                            <th>Jenis</th>
                            <th>Foto Bukti</th>
                            <th>TTD Pelaksana</th>
                            <th>TTD PJ</th>
                            <th>Status</th>
                            <th>Interval</th>
                            <th>Dibuat</th>
                            <th style="text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $jenis_badge = [
                        'Perawatan Rutin'=>'badge-teal','Perbaikan'=>'badge-amber','Pemeriksaan'=>'badge-blue',
                        'Penggantian Komponen'=>'badge-rose','Instalasi'=>'badge-violet',
                        'Pembersihan Debu'=>'badge-teal','Pembersihan/Pengecekan'=>'badge-blue',
                        'Pengurasan Baterai Port Switch'=>'badge-orange','Pengukuran Baterai UPS'=>'badge-violet',
                        'Lainnya'=>'badge-gray'
                    ];
                    $status_badge = [
                        'selesai'=>'badge-green','proses'=>'badge-teal','Terjadwal'=>'badge-blue',
                        'Ditunda'=>'badge-amber','belum'=>'badge-gray'
                    ];
                    $no = $offset + 1;
                    $cnt = 0;
                    while ($r = mysqli_fetch_assoc($jadwal_rows)):
                        $cnt++;
                        $jb = $jenis_badge[$r['jenis']] ?? 'badge-gray';
                        $sb = $status_badge[$r['status']] ?? 'badge-gray';
                        $tgl_format = date('d M Y', strtotime($r['tanggal_maintenance']));
                        $is_past    = strtotime($r['tanggal_maintenance']) < strtotime('today') && $r['status'] !== 'selesai';
                        $is_soon    = strtotime($r['tanggal_maintenance']) <= strtotime('+7 days') && strtotime($r['tanggal_maintenance']) >= strtotime('today') && $r['status'] !== 'selesai';
                    ?>
                    <tr>
                        <td class="text-muted"><?= $no++ ?></td>
                        <td>
                            <div style="font-weight:600;font-size:13px">
                                <?= esc($r['nama_perangkat']) ?>
                                <?php if ($r['jadwal_induk']): ?>
                                <span class="auto-badge">🔄 Auto</span>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td>
                            <?php if (!empty($r['lokasi'])): ?>
                            <span class="lokasi-badge">
                                <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                <?= esc($r['lokasi']) ?>
                            </span>
                            <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                        </td>
                        <td style="white-space:nowrap;">
                            <span style="color:var(--text-1);">
                                <?= $tgl_format ?>
                            </span>
                            <?php if ($is_past): ?><div style="font-size:10.5px;color:#f43f5e">⚠ Terlewat</div><?php endif; ?>
                            <?php if ($is_soon && !$is_past): ?><div style="font-size:10.5px;color:#f59e0b">⏰ Segera</div><?php endif; ?>
                        </td>
                        <td style="font-size:13px;"><?= esc($r['jenis']) ?></td>
                        <!-- FOTO BUKTI -->
                        <td>
                            <?php if (!empty($r['foto_bukti'])): ?>
                            <img src="uploads/foto_service/<?= esc($r['foto_bukti']) ?>"
                                 class="thumb-foto" onclick="openLightbox(this.src)" alt="Foto Bukti" title="Klik untuk perbesar">
                            <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                        </td>
                        <!-- TTD PELAKSANA -->
                        <td>
                            <?php if (!empty($r['tanda_tangan_pelaksana'])): ?>
                            <img src="<?= esc($r['tanda_tangan_pelaksana']) ?>"
                                 class="ttd-preview" onclick="openLightbox(this.src)" alt="TTD Pelaksana" title="TTD Pelaksana PM">
                            <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                        </td>
                        <!-- TTD PJ -->
                        <td>
                            <?php if (!empty($r['tanda_tangan_pj'])): ?>
                            <img src="<?= esc($r['tanda_tangan_pj']) ?>"
                                 class="ttd-preview" onclick="openLightbox(this.src)" alt="TTD PJ" title="TTD PJ Area DC">
                            <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                        </td>
                        <td><span class="badge <?= $sb ?>"><?= esc(ucfirst($r['status'])) ?></span></td>
                        <td class="text-muted"><?= $r['interval_bulan'] > 0 ? $r['interval_bulan'].' bln' : '—' ?></td>
                        <td class="text-muted" style="white-space:nowrap;">
                            <?php if (!empty($r['updated_at'])): ?>
                                <span title="Diedit: <?= date('d/m/y H:i', strtotime($r['updated_at'])) ?>">
                                <?= date('d/m/y', strtotime($r['updated_at'])) ?>
                                </span>
                            <?php else: ?>
                                <?= date('d/m/y', strtotime($r['created_at'])) ?>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div style="display:flex;gap:5px;justify-content:center">
                                <a href="superadmin_jadwal.php?edit=<?= $r['id_jadwal'] ?>" class="btn btn-secondary btn-xs">✏️ Edit</a>
                                <form method="POST" action="superadmin_jadwal.php" onsubmit="return confirm('Hapus jadwal ini?')">
                                    <input type="hidden" name="hapus_id" value="<?= $r['id_jadwal'] ?>">
                                    <button type="submit" class="btn btn-danger btn-xs">🗑</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endwhile; ?>
                    <?php if ($cnt === 0): ?>
                    <tr><td colspan="12"><div class="empty-state">Tidak ada jadwal ditemukan 📭</div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- PAGINATION -->
            <?php if ($total_pages > 1): ?>
            <div style="padding:14px 20px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div style="font-size:12px;color:var(--text-3)">
                    Menampilkan <?= $offset+1 ?>–<?= min($offset+$per_page,$total_rows) ?> dari <?= $total_rows ?> data
                </div>
                <div class="pagination">
                    <?php
                    $qs_base = http_build_query(array_filter(['q'=>$q,'filter_status'=>$filter_status,'filter_jenis'=>$filter_jenis]));
                    if ($page > 1): ?>
                    <a href="?<?= $qs_base ?>&page=<?= $page-1 ?>" class="page-btn">‹</a>
                    <?php endif; ?>
                    <?php for ($p = max(1,$page-2); $p <= min($total_pages,$page+2); $p++): ?>
                    <a href="?<?= $qs_base ?>&page=<?= $p ?>" class="page-btn <?= $p===$page?'active':'' ?>"><?= $p ?></a>
                    <?php endfor; ?>
                    <?php if ($page < $total_pages): ?>
                    <a href="?<?= $qs_base ?>&page=<?= $page+1 ?>" class="page-btn">›</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div><!-- /card: Daftar Jadwal Maintenance -->
        </div><!-- /tab-pane#tab-daftar -->

        <!-- ══ TAB: PERHATIAN ══ -->
        <div class="tab-pane" id="tab-perhatian">

        <?php if ($total_terlewat === 0 && $total_mendatang === 0): ?>
        <div class="card">
            <div class="card-body" style="padding:40px;text-align:center;color:var(--text-4);">
                ✅ <strong style="color:var(--text-2)">Semua jadwal dalam kondisi baik!</strong><br>
                <span style="font-size:12.5px;margin-top:6px;display:block;">Tidak ada jadwal yang terlewat atau mendekati batas waktu.</span>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($total_terlewat > 0): ?>
        <div class="card" style="margin-bottom:18px;border-color:#fda4af;">
            <div class="card-header" style="background:#fff1f2;border-bottom-color:#fda4af;">
                <div>
                    <div class="card-title" style="color:#be123c;">🚨 Jadwal Terlewat</div>
                    <div style="font-size:12px;color:#e11d48;margin-top:2px;">Tanggal maintenance sudah lewat dan belum diselesaikan</div>
                </div>
                <span class="badge badge-rose"><?= $total_terlewat ?> jadwal</span>
            </div>
            <div class="tbl-wrap">
            <table class="tbl-terlewat">
                <thead>
                    <tr style="background:#fff1f2;">
                        <th style="background:transparent;color:#9f1239;border-bottom:2px solid #fda4af;border-right:1px solid #fda4af;">No</th>
                        <th style="background:transparent;color:#9f1239;border-bottom:2px solid #fda4af;border-right:1px solid #fda4af;">Perangkat</th>
                        <th style="background:transparent;color:#9f1239;border-bottom:2px solid #fda4af;border-right:1px solid #fda4af;">Lokasi</th>
                        <th style="background:transparent;color:#9f1239;border-bottom:2px solid #fda4af;border-right:1px solid #fda4af;">Tgl Maintenance</th>
                        <th style="background:transparent;color:#9f1239;border-bottom:2px solid #fda4af;border-right:1px solid #fda4af;">Telat</th>
                        <th style="background:transparent;color:#9f1239;border-bottom:2px solid #fda4af;border-right:1px solid #fda4af;">Jenis</th>
                        <th style="background:transparent;color:#9f1239;border-bottom:2px solid #fda4af;border-right:1px solid #fda4af;">Status</th>
                        <th style="background:transparent;color:#9f1239;border-bottom:2px solid #fda4af;text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $no_t = 1;
                while ($t = mysqli_fetch_assoc($rows_terlewat)):
                    $selisih = (int)floor((time() - strtotime($t['tanggal_maintenance'])) / 86400);
                    $sb_t = ['selesai'=>'badge-green','proses'=>'badge-teal','Terjadwal'=>'badge-blue','Ditunda'=>'badge-amber','belum'=>'badge-gray'][$t['status']] ?? 'badge-gray';
                ?>
                <tr style="background:#ffffff;">
                    <td class="text-muted"><?= $no_t++ ?></td>
                    <td style="font-weight:600;"><?= esc($t['nama_perangkat']) ?></td>
                    <td>
                        <?php if ($t['lokasi']): ?>
                        <span class="lokasi-badge">
                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                            <?= esc($t['lokasi']) ?>
                        </span>
                        <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                    </td>
                    <td style="white-space:nowrap;color:#e11d48;font-weight:600;"><?= date('d M Y', strtotime($t['tanggal_maintenance'])) ?></td>
                    <td><span class="hari-badge merah">+<?= $selisih ?> hari</span></td>
                    <td style="font-size:12.5px;"><?= esc($t['jenis']) ?></td>
                    <td><span class="badge <?= $sb_t ?>"><?= esc(ucfirst($t['status'])) ?></span></td>
                    <td style="text-align:center;">
                        <a href="superadmin_jadwal.php?edit=<?= $t['id_jadwal'] ?>" class="btn btn-secondary btn-xs">✏️ Update</a>
                    </td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
            </div>

            <?php if ($pages_terlewat > 1): ?>
            <?php
            $qs_terlewat = http_build_query(array_filter([
                'q'             => $q,
                'filter_status' => $filter_status,
                'filter_jenis'  => $filter_jenis,
                '_tab'          => 'perhatian',
            ], 'strlen'));
            ?>
            <div style="padding:12px 20px;border-top:1px solid #fda4af;background:#fff;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                <div style="font-size:12px;color:#9f1239;">
                    Menampilkan <strong><?= $offset_terlewat + 1 ?>–<?= min($offset_terlewat + $per_terlewat, $total_terlewat) ?></strong>
                    dari <strong><?= $total_terlewat ?></strong> jadwal terlewat
                </div>
                <div style="display:flex;gap:5px;flex-wrap:wrap;">
                    <?php if ($page_terlewat > 1): ?>
                    <a href="?<?= $qs_terlewat ?>&page_terlewat=<?= $page_terlewat - 1 ?>#tab-perhatian"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid #fda4af;font-size:12.5px;font-weight:600;color:#9f1239;background:#fff;text-decoration:none;"
                       onmouseover="this.style.background='#fff1f2'" onmouseout="this.style.background='#fff'">‹</a>
                    <?php endif; ?>
                    <?php for ($kp = max(1, $page_terlewat - 2); $kp <= min($pages_terlewat, $page_terlewat + 2); $kp++): ?>
                    <a href="?<?= $qs_terlewat ?>&page_terlewat=<?= $kp ?>#tab-perhatian"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid <?= $kp === $page_terlewat ? '#f43f5e' : '#fda4af' ?>;font-size:12.5px;font-weight:600;color:<?= $kp === $page_terlewat ? '#fff' : '#9f1239' ?>;background:<?= $kp === $page_terlewat ? 'linear-gradient(135deg,#f43f5e,#e11d48)' : '#fff' ?>;text-decoration:none;box-shadow:<?= $kp === $page_terlewat ? '0 2px 8px rgba(244,63,94,0.35)' : 'none' ?>;"
                       onmouseover="<?= $kp !== $page_terlewat ? "this.style.background='#fff1f2'" : '' ?>"
                       onmouseout="<?= $kp !== $page_terlewat ? "this.style.background='#fff'" : '' ?>"><?= $kp ?></a>
                    <?php endfor; ?>
                    <?php if ($page_terlewat < $pages_terlewat): ?>
                    <a href="?<?= $qs_terlewat ?>&page_terlewat=<?= $page_terlewat + 1 ?>#tab-perhatian"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid #fda4af;font-size:12.5px;font-weight:600;color:#9f1239;background:#fff;text-decoration:none;"
                       onmouseover="this.style.background='#fff1f2'" onmouseout="this.style.background='#fff'">›</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>
        <?php endif; ?>

        <?php if ($total_mendatang > 0): ?>
        <div class="card" style="border-color:#fcd34d;">
            <div class="card-header" style="background:#fffbeb;border-bottom-color:#fcd34d;">
                <div>
                    <div class="card-title" style="color:#b45309;">⏰ Jadwal Mendatang (7 Hari ke Depan)</div>
                    <div style="font-size:12px;color:#d97706;margin-top:2px;">Segera lakukan maintenance sesuai jadwal</div>
                </div>
                <span class="badge badge-amber"><?= $total_mendatang ?> jadwal</span>
            </div>
            <div class="tbl-wrap">
            <table class="tbl-mendatang">
                <thead>
                    <tr style="background:#fffbeb;">
                        <th style="background:transparent;color:#92400e;border-bottom:2px solid #fcd34d;border-right:1px solid #fcd34d;">No</th>
                        <th style="background:transparent;color:#92400e;border-bottom:2px solid #fcd34d;border-right:1px solid #fcd34d;">Perangkat</th>
                        <th style="background:transparent;color:#92400e;border-bottom:2px solid #fcd34d;border-right:1px solid #fcd34d;">Lokasi</th>
                        <th style="background:transparent;color:#92400e;border-bottom:2px solid #fcd34d;border-right:1px solid #fcd34d;">Tgl Maintenance</th>
                        <th style="background:transparent;color:#92400e;border-bottom:2px solid #fcd34d;border-right:1px solid #fcd34d;">Sisa Hari</th>
                        <th style="background:transparent;color:#92400e;border-bottom:2px solid #fcd34d;border-right:1px solid #fcd34d;">Jenis</th>
                        <th style="background:transparent;color:#92400e;border-bottom:2px solid #fcd34d;border-right:1px solid #fcd34d;">Status</th>
                        <th style="background:transparent;color:#92400e;border-bottom:2px solid #fcd34d;text-align:center;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $no_m = 1;
                while ($m = mysqli_fetch_assoc($rows_mendatang)):
                    $sisa = (int)ceil((strtotime($m['tanggal_maintenance']) - time()) / 86400);
                    $sisa = max(0, $sisa);
                    $sb_m = ['selesai'=>'badge-green','proses'=>'badge-teal','Terjadwal'=>'badge-blue','Ditunda'=>'badge-amber','belum'=>'badge-gray'][$m['status']] ?? 'badge-gray';
                    $row_bg = 'background:#ffffff;';
                ?>
                <tr style="<?= $row_bg ?>">
                    <td class="text-muted"><?= $no_m++ ?></td>
                    <td style="font-weight:600;"><?= esc($m['nama_perangkat']) ?></td>
                    <td>
                        <?php if ($m['lokasi']): ?>
                        <span class="lokasi-badge">
                            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                            <?= esc($m['lokasi']) ?>
                        </span>
                        <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                    </td>
                    <td style="white-space:nowrap;font-weight:600;color:#b45309;"><?= date('d M Y', strtotime($m['tanggal_maintenance'])) ?></td>
                    <td>
                        <?php if ($sisa === 0): ?>
                        <span class="hari-badge merah">Hari ini!</span>
                        <?php elseif ($sisa <= 2): ?>
                        <span class="hari-badge merah"><?= $sisa ?> hari lagi</span>
                        <?php else: ?>
                        <span class="hari-badge"><?= $sisa ?> hari lagi</span>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:12.5px;"><?= esc($m['jenis']) ?></td>
                    <td><span class="badge <?= $sb_m ?>"><?= esc(ucfirst($m['status'])) ?></span></td>
                    <td style="text-align:center;">
                        <a href="superadmin_jadwal.php?edit=<?= $m['id_jadwal'] ?>" class="btn btn-secondary btn-xs">✏️ Update</a>
                    </td>
                </tr>
                <?php endwhile; ?>
                </tbody>
            </table>
            </div>

            <?php if ($pages_mendatang > 1): ?>
            <?php
            $qs_mendatang = http_build_query(array_filter([
                'q'             => $q,
                'filter_status' => $filter_status,
                'filter_jenis'  => $filter_jenis,
                '_tab'          => 'perhatian',
            ], 'strlen'));
            ?>
            <div style="padding:12px 20px;border-top:1px solid #fcd34d;background:#fff;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                <div style="font-size:12px;color:#92400e;">
                    Menampilkan <strong><?= $offset_mendatang + 1 ?>–<?= min($offset_mendatang + $per_mendatang, $total_mendatang) ?></strong>
                    dari <strong><?= $total_mendatang ?></strong> jadwal mendatang
                </div>
                <div style="display:flex;gap:5px;flex-wrap:wrap;">
                    <?php if ($page_mendatang > 1): ?>
                    <a href="?<?= $qs_mendatang ?>&page_mendatang=<?= $page_mendatang - 1 ?>#tab-perhatian"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid #fcd34d;font-size:12.5px;font-weight:600;color:#92400e;background:#fff;text-decoration:none;"
                       onmouseover="this.style.background='#fef3c7'" onmouseout="this.style.background='#fff'">‹</a>
                    <?php endif; ?>
                    <?php for ($kp = max(1, $page_mendatang - 2); $kp <= min($pages_mendatang, $page_mendatang + 2); $kp++): ?>
                    <a href="?<?= $qs_mendatang ?>&page_mendatang=<?= $kp ?>#tab-perhatian"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid <?= $kp === $page_mendatang ? '#f59e0b' : '#fcd34d' ?>;font-size:12.5px;font-weight:600;color:<?= $kp === $page_mendatang ? '#fff' : '#92400e' ?>;background:<?= $kp === $page_mendatang ? 'linear-gradient(135deg,#f59e0b,#d97706)' : '#fff' ?>;text-decoration:none;box-shadow:<?= $kp === $page_mendatang ? '0 2px 8px rgba(245,158,11,0.35)' : 'none' ?>;"
                       onmouseover="<?= $kp !== $page_mendatang ? "this.style.background='#fef3c7'" : '' ?>"
                       onmouseout="<?= $kp !== $page_mendatang ? "this.style.background='#fff'" : '' ?>"><?= $kp ?></a>
                    <?php endfor; ?>
                    <?php if ($page_mendatang < $pages_mendatang): ?>
                    <a href="?<?= $qs_mendatang ?>&page_mendatang=<?= $page_mendatang + 1 ?>#tab-perhatian"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid #fcd34d;font-size:12.5px;font-weight:600;color:#92400e;background:#fff;text-decoration:none;"
                       onmouseover="this.style.background='#fef3c7'" onmouseout="this.style.background='#fff'">›</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>
        <?php endif; ?>

        </div><!-- /tab-pane#tab-perhatian -->

        <!-- ══ TAB: RIWAYAT SERVICE ══ -->
        <div class="tab-pane" id="tab-riwayat">

<!-- ══ RIWAYAT SERVICE ══ -->
        <div class="card" id="riwayat-service" style="scroll-margin-top:80px;">
            <div class="card-header">
                <div>
                    <div class="card-title">📂 Riwayat Service</div>
                    <div style="font-size:12px;color:var(--text-3);margin-top:2px;">Jadwal maintenance yang sudah selesai dikerjakan</div>
                </div>
                <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                    <form method="GET" action="superadmin_jadwal.php#riwayat-service" style="display:flex;align-items:center;">
                        <!-- pertahankan filter yang sudah ada -->
                        <?php if($filter_status): ?><input type="hidden" name="filter_status" value="<?= esc($filter_status) ?>"><?php endif; ?>
                        <?php if($filter_jenis): ?><input type="hidden" name="filter_jenis" value="<?= esc($filter_jenis) ?>"><?php endif; ?>
                        <?php if($q): ?><input type="hidden" name="q" value="<?= esc($q) ?>"><?php endif; ?>
                        <div style="position:relative;">
                            <svg style="position:absolute;left:10px;top:50%;transform:translateY(-50%);width:14px;height:14px;color:var(--text-4)" fill="none" stroke="currentColor" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/></svg>
                            <input type="text" name="search_riwayat" class="form-control"
                                   style="padding-left:32px;font-size:12.5px;min-width:180px;"
                                   placeholder="Cari riwayat..."
                                   value="<?= esc($search_riwayat) ?>"
                                   onchange="this.form.submit()">
                        </div>
                    </form>
                    <button class="btn-export-pdf2" onclick="exportPDF_r()">
                        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                        Export PDF
                    </button>
                </div>
            </div>
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>No</th>
                            <th>Perangkat</th>
                            <th>Lokasi</th>
                            <th style="min-width:110px;">Tanggal</th>
                            <th>Jenis</th>
                            <th>Foto Bukti</th>
                            <th>TTD Pelaksana</th>
                            <th>TTD PJ</th>
                            <th style="text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    mysqli_data_seek($riwayat_rows, 0);
                    if (mysqli_num_rows($riwayat_rows) == 0):
                    ?>
                        <tr><td colspan="9"><div class="empty-state">Belum ada service yang selesai 📭</div></td></tr>
                    <?php else:
                        $no_r = 1;
                        while ($r = mysqli_fetch_assoc($riwayat_rows)):
                            $foto_src_r = !empty($r['foto_bukti']) ? 'uploads/foto_service/' . htmlspecialchars($r['foto_bukti']) : '';
                    ?>
                        <tr>
                            <td class="text-muted" style="font-weight:600;font-size:12px;"><?= str_pad($no_r++, 2, '0', STR_PAD_LEFT) ?></td>
                            <td>
                                <div class="device-cell-r">
                                    <span class="device-dot-r"></span>
                                    <span style="font-weight:600;font-size:13px;"><?= esc($r['nama_perangkat']) ?></span>
                                </div>
                            </td>
                            <td>
                                <?php if (!empty($r['lokasi'])): ?>
                                <span class="lokasi-badge">
                                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <?= esc($r['lokasi']) ?>
                                </span>
                                <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                            </td>
                            <td class="text-muted" style="white-space:nowrap;"><?= date('d M Y', strtotime($r['tanggal_maintenance'])) ?></td>
                            <td style="font-size:12px;"><?= esc($r['jenis']) ?></td>
                            <td>
                                <?php if ($foto_src_r): ?>
                                <img src="<?= $foto_src_r ?>" class="thumb-foto" onclick="openLightbox(this.src)" title="Klik untuk perbesar" alt="Foto Bukti">
                                <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($r['tanda_tangan_pelaksana'])): ?>
                                <img src="<?= esc($r['tanda_tangan_pelaksana']) ?>" class="ttd-preview" onclick="openLightbox(this.src)" alt="TTD Pelaksana">
                                <?php else: ?><span class="no-foto">—</span><?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($r['tanda_tangan_pj'])): ?>
                                <img src="<?= esc($r['tanda_tangan_pj']) ?>" class="ttd-preview" onclick="openLightbox(this.src)" alt="TTD PJ">
                                <?php else: ?><span class="no-foto">—</span><?php endif; ?>
 </td>
                            <td style="text-align:center;">
                                <button type="button" class="btn-print-row" onclick="bukaPengaturanBA_r(<?= (int)$r['id_jadwal'] ?>)">
                                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                    Print BA
                                </button>
                            </td>
                        </tr>
                    <?php endwhile; endif; ?>
                    </tbody>
                </table>
            </div>

            <?php if ($pages_riwayat > 1):
                $qs_riwayat = http_build_query(array_filter([
                    'search_riwayat' => $search_riwayat,
                    'q'              => $q,
                    'filter_status'  => $filter_status,
                    'filter_jenis'   => $filter_jenis,
                ], 'strlen'));
            ?>
            <div style="padding:14px 20px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div style="font-size:12px;color:var(--text-3)">
                    Menampilkan <?= $offset_riwayat + 1 ?>–<?= min($offset_riwayat + $per_riwayat, $total_riwayat) ?> dari <?= $total_riwayat ?> data
                </div>
                <div class="pagination" style="margin-top:0;">
                    <?php if ($page_riwayat > 1): ?>
                    <a href="?<?= $qs_riwayat ?>&page_riwayat=<?= $page_riwayat - 1 ?>#riwayat-service" class="page-btn">‹</a>
                    <?php endif; ?>
                    <?php for ($pr = max(1, $page_riwayat - 2); $pr <= min($pages_riwayat, $page_riwayat + 2); $pr++): ?>
                    <a href="?<?= $qs_riwayat ?>&page_riwayat=<?= $pr ?>#riwayat-service" class="page-btn <?= $pr === $page_riwayat ? 'active' : '' ?>"><?= $pr ?></a>
                    <?php endfor; ?>
                    <?php if ($page_riwayat < $pages_riwayat): ?>
                    <a href="?<?= $qs_riwayat ?>&page_riwayat=<?= $page_riwayat + 1 ?>#riwayat-service" class="page-btn">›</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div><!-- /card riwayat -->
        </div><!-- /tab-pane#tab-riwayat -->

    </main>
</div><!-- /main-wrapper -->

<!-- LIGHTBOX -->
<div class="lightbox" id="lightbox" onclick="closeLightbox()">
    <button class="lightbox-close" onclick="closeLightbox()">×</button>
    <img id="lightbox-img" src="" alt="Preview">
</div>

<!-- LOADING -->
<div class="loading-overlay-r" id="loading-overlay-r">
    <div class="loading-spinner-r"></div>
    <div class="loading-text-r" id="loading-text-r">Memproses...</div>
    <div class="loading-sub-r" id="loading-sub-r"></div>
</div>

<!-- MODAL PENGATURAN BA -->
<div class="modal-overlay-r" id="modal-ba-r">
    <div class="modal-box-r">
        <div class="modal-title-r">⚙️ Pengaturan Berita Acara</div>
        <div class="modal-sub-r" id="modal-ba-subtitle-r">Periksa / ubah nama dan jabatan penandatangan sebelum mencetak</div>
        <div class="modal-grid-r">
            <div style="grid-column:1/-1;font-size:12px;font-weight:700;color:#0f2d6e;padding-bottom:4px;border-bottom:1px solid #e2e8f0;">👤 Penandatangan Kiri (Asman / System Owner)</div>
            <div class="modal-fg"><label>Nama Lengkap</label><input type="text" id="r-ttd1-nama"></div>
            <div class="modal-fg"><label>Jabatan / Bagian</label><input type="text" id="r-ttd1-jabatan"></div>
            <hr class="modal-divider-r">
            <div style="grid-column:1/-1;font-size:12px;font-weight:700;color:#0f2d6e;padding-bottom:4px;border-bottom:1px solid #e2e8f0;">👤 Penandatangan Kanan (Technician TI)</div>
            <div class="modal-fg"><label>Nama Lengkap</label><input type="text" id="r-ttd2-nama"></div>
            <div class="modal-fg"><label>Jabatan / Bagian</label><input type="text" id="r-ttd2-jabatan"></div>
            <hr class="modal-divider-r">
            <div class="modal-fg"><label>Kota Penerbitan</label><input type="text" id="r-ba-kota"></div>
            <div class="modal-fg"><label>Tahun Pelaksanaan</label><input type="text" id="r-ba-tahun"></div>
        </div>
        <div class="modal-actions-r">
            <button type="button" class="btn-modal-cancel-r" onclick="tutupModal_r()">Batal</button>
            <button type="button" class="btn-modal-print-r" onclick="cetakBA_r()">Cetak Berita Acara</button>
        </div>
    </div>
</div>

<!-- PDF PRINT AREA -->
<div id="pdf-print-area-r">

    <!-- MODE: EXPORT SEMUA -->
    <div id="section-all-r">
        <div class="pdf-kop-r">
            <div class="pdf-kop-left-r">
                <img id="pdf-logo-img-r" src="" alt="Logo" class="pdf-kop-logo-r">
                <div class="pdf-kop-div-r"></div>
                <div>
                    <div class="pdf-kop-org-main-r">PT Nexora Teknologi Nusantara</div>
                    <div class="pdf-kop-org-sub-r">Divisi IT — Sistem Pemeliharaan &amp; Monitoring</div>
                    <div class="pdf-kop-org-sub-r">Laporan Riwayat Service Perangkat</div>
                </div>
            </div>
            <div class="pdf-kop-right-r" id="pdf-kop-right-r"></div>
        </div>
        <div class="pdf-title-bar-r">
            <div class="pdf-title-text-r">Laporan Riwayat Service Perangkat IT</div>
            <div class="pdf-title-meta-r" id="pdf-title-meta-r"></div>
        </div>
        <div class="pdf-info-strip-r">
            <div class="pdf-info-item-r"><div class="pdf-info-label-r">Dicetak oleh</div><div class="pdf-info-value-r" id="pdf-info-admin-r"></div></div>
            <div class="pdf-info-item-r"><div class="pdf-info-label-r">Tanggal Cetak</div><div class="pdf-info-value-r" id="pdf-info-date-r"></div></div>
            <div class="pdf-info-item-r"><div class="pdf-info-label-r">Waktu Cetak</div><div class="pdf-info-value-r" id="pdf-info-time-r"></div></div>
            <div class="pdf-info-item-r"><div class="pdf-info-label-r">Total Record</div><div class="pdf-info-value-r" id="pdf-info-total-r"></div></div>
            <div class="pdf-info-item-r"><div class="pdf-info-label-r">Status</div><div class="pdf-info-value-r" style="color:#10b981;">✔ Selesai Dikerjakan</div></div>
        </div>
        <div class="pdf-table-wrap-r">
            <table class="pdf-table-r">
                <thead>
                    <tr>
                        <th style="width:5%;text-align:center;">No</th>
                        <th style="width:20%;">Nama Perangkat</th>
                        <th style="width:13%;">Lokasi</th>
                        <th style="width:12%;">Tanggal</th>
                        <th style="width:18%;">Jenis Service</th>
                        <th style="width:10%;text-align:center;">Foto Bukti</th>
                        <th style="width:11%;text-align:center;">TTD Pelaksana PM</th>
                        <th style="width:11%;text-align:center;">TTD PJ Data Center</th>
                    </tr>
                </thead>
                <tbody id="pdf-tbody-r"></tbody>
            </table>
        </div>
        <div class="pdf-footer-r">
            <div class="pdf-footer-left-r">
                <div>Dokumen ini dicetak secara otomatis oleh Sistem Pemeliharaan &amp; Monitoring.</div>
                <div style="margin-top:3px;color:#9ca3af;">© <?= date('Y') ?> PT Nexora Teknologi Nusantara. Seluruh data bersifat rahasia dan hanya untuk keperluan internal.</div>
            </div>
        </div>
    </div>

    <!-- MODE: BERITA ACARA -->
    <div id="section-ba-r">
        <div class="ba-kop-r">
            <div class="ba-kop-logo-cell-r"><img id="ba-logo-img-r" src="" alt="Logo"></div>
            <div class="ba-kop-info-r">
                <div class="ba-kop-row-r">
                    <div class="ba-kop-col-left-r" style="text-align:center;font-weight:bold;">PT Nexora Teknologi Nusantara</div>
                    <div class="ba-kop-col-right-r">No.Dokumen &nbsp;: FMG-07.1.4.2</div>
                </div>
                <div class="ba-kop-row-r">
                    <div class="ba-kop-col-left-r" style="text-align:center;font-weight:bold;">Nexora TN INTEGRATED MANAGEMENT SYSTEM</div>
                    <div class="ba-kop-col-right-r">Tanggal Terbit : 01 Oktober 2024</div>
                </div>
                <div class="ba-kop-row-r">
                    <div class="ba-kop-col-left-r" style="text-align:center;font-weight:bold;font-size:10pt;">FORMULIR</div>
                    <div class="ba-kop-col-right-r">Revisi &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: 00</div>
                </div>
                <div class="ba-kop-row-r">
                    <div class="ba-kop-col-left-r" id="ba-kop-judul-r" style="text-align:center;font-weight:bold;font-size:10pt;">BERITA ACARA PM</div>
                    <div class="ba-kop-col-right-r">Halaman &nbsp;&nbsp;&nbsp;: 1 dari 1</div>
                </div>
            </div>
        </div>

        <div class="ba-body-r">
            <p class="ba-intro-r" id="ba-intro-text-r"></p>
            <p class="ba-intro-r" style="margin-bottom:6px;">Perincian kegiatan PM sebagai berikut:</p>

            <table class="ba-table-r">
                <colgroup>
                    <col style="width:5%">
                    <col style="width:20%">
                    <col style="width:17%">
                    <col style="width:16%">
                    <col style="width:21%">
                    <col style="width:21%">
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
                <tbody id="ba-single-tbody-r"></tbody>
            </table>

            <p class="ba-closing-r">Demikian Berita Acara ini dibuat agar digunakan sebagaimana mestinya.</p>
            <p style="text-align:center;font-size:10pt;margin-bottom:4px;" id="ba-kota-tgl-r"></p>
            <p style="text-align:center;font-size:10pt;margin-bottom:20px;">Mengetahui,</p>

            <div class="ba-ttd-section-r">
                <div class="ba-ttd-col-r">
                    <div class="ba-ttd-title-r" id="ba-ttd-title-kiri-r"></div>
                    <div class="ba-ttd-img-wrap-r"></div>
                    <div class="ba-ttd-line-r"></div>
                    <div class="ba-ttd-name-r" id="ba-ttd-nama-kiri-r"></div>
                </div>
                <div class="ba-ttd-col-r">
                    <div class="ba-ttd-title-r" id="ba-ttd-title-kanan-r"></div>
                    <div class="ba-ttd-img-wrap-r"></div>
                    <div class="ba-ttd-line-r"></div>
                    <div class="ba-ttd-name-r" id="ba-ttd-nama-kanan-r"></div>
                </div>
            </div>
        </div>
    </div>
</div><!-- /#pdf-print-area-r -->

<!-- ═══ DATA PHP → JS ═══ -->
<script>
const FOTO_BASE_URL = <?= json_encode($foto_base_url) ?>;
const LOGO_URL      = <?= json_encode($logo_url) ?>;
const ADMIN_NAME    = <?= json_encode($_SESSION['username']) ?>;

const DEFAULT_NAMA_MENTOR    = <?= json_encode($nama_mentor) ?>;
const DEFAULT_JABATAN_MENTOR = <?= json_encode($jabatan_mentor) ?>;
const DEFAULT_NAMA_TI        = <?= json_encode($nama_teknisi) ?>;
const DEFAULT_JABATAN_TI     = <?= json_encode($jabatan_teknisi) ?>;
const DEFAULT_KOTA_BA        = <?= json_encode($kota_ba) ?>;

const riwayatMap  = {};
const riwayatData = [];
<?php
$bulan_id = ['','Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
$no_js = 1;
mysqli_data_seek($riwayat_export, 0);
while ($rx = mysqli_fetch_assoc($riwayat_export)) {
    $ts = strtotime($rx['tanggal_maintenance']);
    $item = [
        'id'             => (int)$rx['id_jadwal'],
        'no'             => $no_js++,
        'nama_perangkat' => $rx['nama_perangkat'],
        'lokasi'         => $rx['lokasi'] ?? '',
        'tanggal'        => date('d', $ts) . ' ' . $bulan_id[(int)date('n', $ts)] . ' ' . date('Y', $ts),
        'jenis'          => $rx['jenis'],
        'foto_bukti'     => $rx['foto_bukti'] ?? '',
        'ttd_pelaksana'  => $rx['tanda_tangan_pelaksana'] ?? '',
        'ttd_pj'         => $rx['tanda_tangan_pj'] ?? '',
    ];
    $json = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
    echo "riwayatMap[" . (int)$rx['id_jadwal'] . "] = $json;\n";
    echo "riwayatData.push($json);\n";
}
?>
</script>

<script>
/* ─── SIDEBAR ─── */
function toggleSidebar(){
    const sb = document.getElementById('sidebar');
    const mw = document.getElementById('mainWrapper');
    const hb = document.getElementById('hamburgerBtn');
    const ov = document.getElementById('overlay');
    const open = sb.classList.toggle('open');
    hb.classList.toggle('active', open);
    if (window.innerWidth > 960) { mw.classList.toggle('pushed', open); }
    else { ov.classList.toggle('show', open); }
}
function closeMobileSidebar(){
    document.getElementById('sidebar').classList.remove('open');
    document.getElementById('hamburgerBtn').classList.remove('active');
    document.getElementById('overlay').classList.remove('show');
    document.getElementById('mainWrapper').classList.remove('pushed');
}

/* ─── TAB ─── */
function switchTabJadwal(tab){
    ['daftar','perhatian','riwayat'].forEach(function(t){
        const pane = document.getElementById('tab-' + t);
        const btn  = document.getElementById('tab-btn-' + t);
        if (pane) pane.classList.toggle('active', t === tab);
        if (btn)  btn.classList.toggle('active', t === tab);
    });
    window.scrollTo({top: 0, behavior: 'smooth'});
}
(function(){
    const p = new URLSearchParams(location.search);
    if (p.has('search_riwayat') || p.has('page_riwayat') || location.hash === '#riwayat-service') switchTabJadwal('riwayat');
    else if (p.get('_tab') === 'perhatian' || p.has('page_terlewat') || p.has('page_mendatang') || location.hash === '#tab-perhatian') switchTabJadwal('perhatian');
})();

/* ─── LIGHTBOX ─── */
function openLightbox(src){ document.getElementById('lightbox-img').src = src; document.getElementById('lightbox').classList.add('open'); }
function closeLightbox(){ document.getElementById('lightbox').classList.remove('open'); }

/* ─── FORM: interval, preview foto ─── */
function updateIntervalInfo(){
    const sel  = document.getElementById('interval-select');
    const box  = document.getElementById('interval-info');
    const text = document.getElementById('interval-text');
    if (!sel || !box) return;
    const v = parseInt(sel.value, 10);
    if (v > 0) {
        text.textContent = 'Setelah status "Selesai", jadwal berikutnya dibuat otomatis ' + v + ' bulan kemudian.';
        box.style.display = 'flex';
    } else { box.style.display = 'none'; }
}
updateIntervalInfo();

function previewFoto(input){
    const img = document.getElementById('foto-preview');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e){ img.src = e.target.result; img.style.display = 'block'; };
        reader.readAsDataURL(input.files[0]);
    }
}

/* ─── SIGNATURE PAD ─── */
const sigPads = {};
function initSig(key){
    const canvas = document.getElementById('sig-canvas-' + key);
    if (!canvas || typeof SignaturePad === 'undefined') return;
    function resize(){
        const ratio = Math.max(window.devicePixelRatio || 1, 1);
        const data  = sigPads[key] && !sigPads[key].isEmpty() ? sigPads[key].toData() : null;
        canvas.width  = canvas.offsetWidth * ratio;
        canvas.height = canvas.offsetHeight * ratio;
        canvas.getContext('2d').scale(ratio, ratio);
        if (sigPads[key]) { sigPads[key].clear(); if (data) sigPads[key].fromData(data); }
    }
    sigPads[key] = new SignaturePad(canvas, { penColor: '#0f172a' });
    sigPads[key].addEventListener('beginStroke', function(){
        const h = document.getElementById('sig-hint-' + key);
        if (h) h.textContent = '✓ Tanda tangan terisi';
    });
    resize();
    window.addEventListener('resize', resize);
}
function clearSig(key){
    if (sigPads[key]) sigPads[key].clear();
    const h = document.getElementById('sig-hint-' + key);
    if (h) h.textContent = 'Tanda tangan di sini...';
}
function saveSigBeforeSubmit(){
    if (sigPads.pelaksana && !sigPads.pelaksana.isEmpty())
        document.getElementById('ttd-data-pelaksana').value = sigPads.pelaksana.toDataURL('image/png');
    if (sigPads.pj && !sigPads.pj.isEmpty())
        document.getElementById('ttd-data-pj').value = sigPads.pj.toDataURL('image/png');
}
initSig('pelaksana');
initSig('pj');

/* ─── HELPER ─── */
function escHtml(s){
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}
function showLoading(msg, sub){
    document.getElementById('loading-text-r').textContent = msg || 'Memproses...';
    document.getElementById('loading-sub-r').textContent  = sub || '';
    document.getElementById('loading-overlay-r').classList.add('open');
}
function hideLoading(){ document.getElementById('loading-overlay-r').classList.remove('open'); }
function imgUrlToBase64(url){
    return new Promise(function(resolve){
        if (!url) return resolve(null);
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = function(){
            try {
                const c = document.createElement('canvas');
                c.width = img.naturalWidth || img.width;
                c.height = img.naturalHeight || img.height;
                c.getContext('2d').drawImage(img, 0, 0);
                resolve(c.toDataURL('image/png'));
            } catch(e){ resolve(url); }
        };
        img.onerror = function(){ resolve(null); };
        img.src = url + (url.indexOf('?') > -1 ? '&' : '?') + '_cb=' + Date.now();
    });
}
function setPageStyle(css){
    let st = document.getElementById('ba-page-style-r');
    if (!st) { st = document.createElement('style'); st.id = 'ba-page-style-r'; document.head.appendChild(st); }
    st.textContent = css;
}

/* ─── MODAL BA ─── */
let _baId = null;
function bukaPengaturanBA_r(id){
    const d = riwayatMap[id];
    if (!d) { alert('Data tidak ditemukan.'); return; }
    _baId = id;
    document.getElementById('modal-ba-subtitle-r').textContent = 'Berita Acara untuk: ' + d.nama_perangkat + ' — ' + d.jenis;
    document.getElementById('r-ttd1-nama').value    = DEFAULT_NAMA_MENTOR;
    document.getElementById('r-ttd1-jabatan').value = DEFAULT_JABATAN_MENTOR;
    document.getElementById('r-ttd2-nama').value    = DEFAULT_NAMA_TI;
    document.getElementById('r-ttd2-jabatan').value = DEFAULT_JABATAN_TI;
    document.getElementById('r-ba-kota').value      = DEFAULT_KOTA_BA || 'Gresik';
    document.getElementById('r-ba-tahun').value     = new Date().getFullYear();
    document.getElementById('modal-ba-r').classList.add('open');
}
function tutupModal_r(){
    document.getElementById('modal-ba-r').classList.remove('open');
    _baId = null;
}
document.getElementById('modal-ba-r').addEventListener('click', function(e){ if (e.target === this) tutupModal_r(); });

/* ─── CETAK BA (single) ─── */
function cetakBA_r(){
    const d = riwayatMap[_baId];
    if (!d) { alert('Data tidak ditemukan.'); return; }

    const ttd1nama = document.getElementById('r-ttd1-nama').value.trim()    || '_______________';
    const ttd1jab  = document.getElementById('r-ttd1-jabatan').value.trim() || DEFAULT_JABATAN_MENTOR;
    const ttd2nama = document.getElementById('r-ttd2-nama').value.trim()    || '_______________';
    const ttd2jab  = document.getElementById('r-ttd2-jabatan').value.trim() || DEFAULT_JABATAN_TI;
    const kota     = document.getElementById('r-ba-kota').value.trim()      || DEFAULT_KOTA_BA || 'Gresik';
    const tahun    = document.getElementById('r-ba-tahun').value.trim()     || new Date().getFullYear();

    tutupModal_r();

    const area = document.getElementById('pdf-print-area-r');
    area.classList.remove('mode-all');
    area.classList.add('mode-ba');

    document.getElementById('ba-logo-img-r').src = LOGO_URL + (LOGO_URL.indexOf('?') > -1 ? '&' : '?') + '_cb=' + Date.now();
    document.getElementById('ba-kop-judul-r').textContent  = 'BERITA ACARA PM ' + d.nama_perangkat.toUpperCase();
    document.getElementById('ba-intro-text-r').textContent = 'Pada Tahun ' + tahun + ' telah dilaksanakan PM ' + d.jenis + ' ' + d.nama_perangkat + '.';
    document.getElementById('ba-kota-tgl-r').textContent   = kota + ', ' + d.tanggal;
    document.getElementById('ba-ttd-title-kiri-r').textContent  = ttd1jab;
    document.getElementById('ba-ttd-nama-kiri-r').textContent   = '( ' + ttd1nama + ' )';
    document.getElementById('ba-ttd-title-kanan-r').textContent = ttd2jab;
    document.getElementById('ba-ttd-nama-kanan-r').textContent  = '( ' + ttd2nama + ' )';

    const tbody = document.getElementById('ba-single-tbody-r');
    tbody.innerHTML = '';
    const tr = document.createElement('tr');
    tr.innerHTML =
        '<td class="center" style="font-weight:700;">1.</td>' +
        '<td style="font-size:9.5pt;">' + escHtml(d.nama_perangkat) + '</td>' +
        '<td class="center" style="font-size:9pt;word-wrap:break-word;">' + escHtml(d.tanggal) + '</td>' +
        '<td style="font-size:9pt;">' + escHtml(d.jenis) + '</td>' +
        '<td class="col-ttd-r">' + (d.ttd_pelaksana ? '<img src="' + escHtml(d.ttd_pelaksana) + '">' : '') + '</td>' +
        '<td class="col-ttd-r">' + (d.ttd_pj ? '<img src="' + escHtml(d.ttd_pj) + '">' : '') + '</td>';
    tbody.appendChild(tr);
    for (let i = 0; i < 4; i++) {
        const e = document.createElement('tr');
        e.innerHTML = '<td style="height:30px;">&nbsp;</td><td></td><td></td><td></td><td></td><td></td>';
        tbody.appendChild(e);
    }

    setPageStyle('@page { size: A4 portrait; margin: 10mm 18mm; }');
    setTimeout(function(){
        window.print();
        setTimeout(function(){ setPageStyle('@page { size: A4 portrait; margin: 8mm 10mm; }'); }, 1000);
    }, 400);
}

/* ─── EXPORT PDF MASSAL ─── */
async function exportPDF_r(){
    if (!riwayatData.length) { alert('Tidak ada data riwayat untuk diekspor.'); return; }
    const total = riwayatData.length;
    showLoading('Menyiapkan laporan PDF...', 'Memuat logo & gambar...');

    const area = document.getElementById('pdf-print-area-r');
    area.classList.remove('mode-ba');
    area.classList.add('mode-all');

    try {
        const now      = new Date();
        const tglShort = now.toLocaleDateString('id-ID', {day:'2-digit', month:'long', year:'numeric'});
        const jamCetak = now.toLocaleTimeString('id-ID', {hour:'2-digit', minute:'2-digit'});

        const logoB64 = await imgUrlToBase64(LOGO_URL);
        if (logoB64) document.getElementById('pdf-logo-img-r').src = logoB64;

        document.getElementById('pdf-kop-right-r').innerHTML = 'Tgl Terbit: ' + tglShort + '<br>Hal: 1 dari 1';
        document.getElementById('pdf-title-meta-r').textContent = 'Periode s.d. ' + tglShort + ' | Total ' + total + ' Record';
        document.getElementById('pdf-info-admin-r').textContent = ADMIN_NAME;
        document.getElementById('pdf-info-date-r').textContent  = tglShort;
        document.getElementById('pdf-info-time-r').textContent  = jamCetak + ' WIB';
        document.getElementById('pdf-info-total-r').textContent = total + ' data';

        const tbody = document.getElementById('pdf-tbody-r');
        tbody.innerHTML = '';
        for (let i = 0; i < total; i++) {
            const d = riwayatData[i];
            document.getElementById('loading-sub-r').textContent = (i + 1) + ' / ' + total + ' baris diproses';
            const fotoB64 = d.foto_bukti ? await imgUrlToBase64(FOTO_BASE_URL + d.foto_bukti) : null;

            const tr = document.createElement('tr');
            tr.innerHTML =
                '<td class="no-col">' + String(d.no).padStart(2, '0') + '</td>' +
                '<td><div class="pdf-device-name-r">' + escHtml(d.nama_perangkat) + '</div></td>' +
                '<td><span style="font-size:8px;">' + escHtml(d.lokasi) + '</span></td>' +
                '<td style="font-size:8px;">' + escHtml(d.tanggal) + '</td>' +
                '<td style="font-size:8px;">' + escHtml(d.jenis) + '</td>' +
                '<td class="center">' + (fotoB64 ? '<img src="' + fotoB64 + '" class="pdf-img-r">' : '') + '</td>' +
                '<td class="center">' + (d.ttd_pelaksana ? '<img src="' + escHtml(d.ttd_pelaksana) + '" class="pdf-ttd-r">' : '') + '</td>' +
                '<td class="center">' + (d.ttd_pj ? '<img src="' + escHtml(d.ttd_pj) + '" class="pdf-ttd-r">' : '') + '</td>';
            tbody.appendChild(tr);
        }

        hideLoading();
        setPageStyle('@page { size: A4 portrait; margin: 8mm 10mm; }');
        setTimeout(function(){ window.print(); }, 400);
    } catch (err) {
        hideLoading();
        alert('Gagal export PDF: ' + err.message);
    }
}
</script>

</body>
</html>