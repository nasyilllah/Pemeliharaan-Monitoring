<?php
// ================================================================
// SUPER ADMIN — Manajemen Data Barang (Inventaris IT)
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


// ── Handler: Ekspor CSV ───────────────────────────────────────
if (isset($_GET['export_csv'])) {
    $q_csv           = trim($_GET['q'] ?? '');
    $filter_jenis_csv = trim($_GET['filter_jenis'] ?? '');
    $filter_stok_csv  = trim($_GET['filter_stok'] ?? '');
    $where_parts_csv  = [];

    if ($q_csv !== '')
        $where_parts_csv[] = "(nama_barang LIKE '%".mysqli_real_escape_string($conn,$q_csv)."%'
                               OR kode_barang LIKE '%".mysqli_real_escape_string($conn,$q_csv)."%'
                               OR lokasi LIKE '%".mysqli_real_escape_string($conn,$q_csv)."%')";
    if ($filter_jenis_csv !== '')
        $where_parts_csv[] = "jenis='".mysqli_real_escape_string($conn,$filter_jenis_csv)."'";
    if ($filter_stok_csv === 'kritis') $where_parts_csv[] = "stok <= 1";
    if ($filter_stok_csv === 'kosong') $where_parts_csv[] = "stok = 0";
    if ($filter_stok_csv === 'aman')   $where_parts_csv[] = "stok > 1";

    $where_csv = $where_parts_csv ? 'WHERE '.implode(' AND ',$where_parts_csv) : '';
    $res_csv   = mysqli_query($conn, "SELECT * FROM barang $where_csv ORDER BY nama_barang ASC");

    $filename = 'inventaris_barang_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Pragma: no-cache');
    header('Expires: 0');

    // BOM agar Excel bisa baca karakter UTF-8 (huruf Indonesia)
    echo "\xEF\xBB\xBF";

    $out = fopen('php://output', 'w');

    // Header kolom
    fputcsv($out, [
        'No', 'Kode Barang', 'Nama Barang', 'Jenis / Kategori',
        'Lokasi', 'Stok (Unit)', 'Harga Satuan (Rp)',
        'Nilai Total (Rp)', 'Tanggal Ditambahkan', 'Terakhir Diupdate'
    ], ';');

    $no_csv = 1;
    while ($row = mysqli_fetch_assoc($res_csv)) {
        $nilai_total = (int)$row['stok'] * (int)$row['harga'];
        fputcsv($out, [
            $no_csv++,
            $row['kode_barang'],
            $row['nama_barang'],
            $row['jenis'] ?: '-',
            $row['lokasi'] ?: '-',
            (int)$row['stok'],
            (int)$row['harga'],
            $nilai_total,
            $row['created_at'] ? date('d/m/Y H:i', strtotime($row['created_at'])) : '-',
            $row['updated_at'] ? date('d/m/Y H:i', strtotime($row['updated_at'])) : '-',
        ], ';');
    }

    fclose($out);

    catat_audit($conn, 'EKSPOR CSV', 'barang', null, null, [
        'filter_q'     => $q_csv,
        'filter_jenis' => $filter_jenis_csv,
        'filter_stok'  => $filter_stok_csv,
    ]);
    exit;
}

// Pastikan kolom tambahan ada
@mysqli_query($conn, "ALTER TABLE `barang` ADD COLUMN IF NOT EXISTS `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP");
@mysqli_query($conn, "ALTER TABLE `barang` ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP");

// ── Helpers ───────────────────────────────────────────────────
function esc($s) { return htmlspecialchars($s ?? '', ENT_QUOTES); }
function fmt_rp($n) { return 'Rp '.number_format((float)$n, 0, ',', '.'); }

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

// ── Auto-generate kode barang ─────────────────────────────────
function generate_kode($conn) {
    $row = mysqli_fetch_row(mysqli_query($conn, "SELECT MAX(id_barang) FROM barang"));
    $next = ((int)$row[0]) + 1;
    return 'BRG-' . str_pad($next, 4, '0', STR_PAD_LEFT);
}

// ── Lokasi Options ────────────────────────────────────────────
function lokasiOptions($sel) {
    $list = [
        'CCR #34','CCR CNG','CCR PLTGU','CCR PLTU #12','CCR PLTU #3,4','CCR PLTU #34',
        'CCTV','CNG','CR Mekanik PLTGU','Gudang','Inventory',
        'Inventory Kontrol dan Gudang','Inventory, Sekertaris SM dan RendalHar',
        'K3','K3 Keamanan','K3 Keamanan dan Stand By Sinfo','Keamanan',
        'Keamanan (Bawean)','Keamanan dan Listrik','Keuangan','Kimia Lab, Sinfo',
        'Kontrol PLTGU','Leader CCR PLTGU','Lingkungan',
        'Listrik PLTGU dan Stand By Sinfo','Listrik PLTU',
        'Listrik PLTU dan Stand By Sinfo','Manajer Operasi','Mekanik PLTGU',
        'Mekanik PLTGU dan Rendalop PLTGU','Mekanik PLTU','MMRK','MO',
        'MO dan Ruang Ir. Sutomo','Omamo','One Gate','Pengadaan',
        'Pengadaan, Kimia Lab, Sinfo','PTW PLTGU dan Stand By Sinfo',
        'PTW PLTU CCR 1-2','RendalHar','RendalHar Omamo','RendalOp','Rendalhar',
        'Ruang Ir. Muchtar Azis','Ruang Ir. Sutomo','Samsul Bahri','Sarana','SDM',
        'Sekertariat','Sekertariat dan RendalHar','Sekertaris SM','Sekretariat',
        'Sinfo','SM dan Stand By Sinfo','SO','Stand By Sinfo',
        'Stand By Sinfo dan SDM','Stand By Sinfo dan Samsul Bahri',
        'Standby Sinfo','System Owner','Umum'
    ];
    echo '<option value="">-- Pilih Lokasi --</option>';
    foreach ($list as $l) {
        $selected = ($sel === $l) ? ' selected' : '';
        echo '<option value="'.htmlspecialchars($l, ENT_QUOTES).'"'.$selected.'>'.htmlspecialchars($l, ENT_QUOTES).'</option>';
    }
}

// ── Jenis Options ─────────────────────────────────────────────
function jenisOptions($sel) {
    $list = ['CCTV','MATERIAL OPERASI','MATERIAL SINFO','PC SUPPORT','PRINTER','PROYEKTOR','TONER'];
    echo '<option value="">-- Pilih Jenis --</option>';
    foreach ($list as $j) {
        $selected = (strtoupper($sel) === $j) ? ' selected' : '';
        echo '<option value="'.htmlspecialchars($j, ENT_QUOTES).'"'.$selected.'>'.htmlspecialchars($j, ENT_QUOTES).'</option>';
    }
}

// ── PROSES HAPUS ─────────────────────────────────────────────
if (isset($_POST['hapus_id'])) {
    $hid = (int)$_POST['hapus_id'];
    $old = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM barang WHERE id_barang=$hid"));
    if ($old) {
        mysqli_query($conn, "DELETE FROM barang WHERE id_barang=$hid");
        catat_audit($conn, 'HAPUS BARANG', 'barang', $hid, [
            'kode_barang' => $old['kode_barang'],
            'nama_barang' => $old['nama_barang']
        ]);
        $_SESSION['flash'] = ['type'=>'success','msg'=>'Barang "'.$old['nama_barang'].'" berhasil dihapus.'];
    }
    header("Location: superadmin_barang.php");
    exit;
}

// ── PROSES SIMPAN (TAMBAH / EDIT) ────────────────────────────
$error_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_barang'])) {
    $id_barang_f  = (int)($_POST['id_barang_f'] ?? 0);
    $kode_barang  = trim($_POST['kode_barang'] ?? '');
    $nama_barang  = trim($_POST['nama_barang'] ?? '');
    $lokasi       = trim($_POST['lokasi'] ?? '');
    $jenis        = trim($_POST['jenis'] ?? '');
    $stok         = (int)($_POST['stok'] ?? 0);
    $harga        = (int)preg_replace('/[^0-9]/', '', $_POST['harga'] ?? '0');

    if ($kode_barang === '' || $nama_barang === '') {
        $error_msg = 'Kode Barang dan Nama Barang wajib diisi.';
    } elseif ($stok < 0) {
        $error_msg = 'Stok tidak boleh negatif.';
    } elseif ($harga < 0) {
        $error_msg = 'Harga tidak boleh negatif.';
    } else {
        $kode_e  = mysqli_real_escape_string($conn, $kode_barang);
        $nama_e  = mysqli_real_escape_string($conn, $nama_barang);
        $lokasi_e = mysqli_real_escape_string($conn, $lokasi);
        $jenis_e  = mysqli_real_escape_string($conn, $jenis);

        if ($id_barang_f > 0) {
            $dup = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM barang WHERE kode_barang='$kode_e' AND id_barang!=$id_barang_f"));
            if ($dup[0] > 0) {
                $error_msg = 'Kode barang sudah digunakan oleh barang lain.';
            } else {
                $old = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM barang WHERE id_barang=$id_barang_f"));
                mysqli_query($conn, "UPDATE barang SET kode_barang='$kode_e', nama_barang='$nama_e', lokasi='$lokasi_e', jenis='$jenis_e', stok=$stok, harga=$harga, updated_at=NOW() WHERE id_barang=$id_barang_f");                $new = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM barang WHERE id_barang=$id_barang_f"));
                catat_audit($conn, 'EDIT BARANG', 'barang', $id_barang_f,
                    ['kode_barang'=>$old['kode_barang'],'nama_barang'=>$old['nama_barang'],'stok'=>$old['stok']],
                    ['kode_barang'=>$new['kode_barang'],'nama_barang'=>$new['nama_barang'],'stok'=>$new['stok']]);
                $_SESSION['flash'] = ['type'=>'success','msg'=>'Barang "'.$nama_barang.'" berhasil diperbarui.'];
                header("Location: superadmin_barang.php");
                exit;
            }
        } else {
            $dup = mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM barang WHERE kode_barang='$kode_e'"));
            if ($dup[0] > 0) {
                $error_msg = 'Kode barang sudah digunakan. Pilih kode lain.';
            } else {
                mysqli_query($conn, "INSERT INTO barang (kode_barang, nama_barang, lokasi, jenis, stok, harga) VALUES ('$kode_e','$nama_e','$lokasi_e','$jenis_e',$stok,$harga)");
                $new_id = (int)mysqli_insert_id($conn);
                catat_audit($conn, 'TAMBAH BARANG', 'barang', $new_id, null, [
                    'kode_barang' => $kode_barang,
                    'nama_barang' => $nama_barang,
                    'stok'        => $stok
                ]);
                $_SESSION['flash'] = ['type'=>'success','msg'=>'Barang baru "'.$nama_barang.'" berhasil ditambahkan.'];
                header("Location: superadmin_barang.php");
                exit;
            }
        }
    }
}

// ── MODE EDIT ─────────────────────────────────────────────────
$edit_data = null;
if (isset($_GET['edit']) && (int)$_GET['edit'] > 0) {
    $eid       = (int)$_GET['edit'];
    $edit_data = mysqli_fetch_assoc(mysqli_query($conn, "SELECT * FROM barang WHERE id_barang=$eid"));
}

$show_form = (isset($_GET['action']) && $_GET['action'] === 'add') || $edit_data !== null || $error_msg !== '';

// ── FLASH ─────────────────────────────────────────────────────
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// ── SEARCH & FILTER ──────────────────────────────────────────
$q           = trim($_GET['q'] ?? '');
$filter_jenis = trim($_GET['filter_jenis'] ?? '');
$filter_stok  = trim($_GET['filter_stok'] ?? '');
$where_parts  = [];
if ($q !== '')           $where_parts[] = "(nama_barang LIKE '%".mysqli_real_escape_string($conn,$q)."%' OR kode_barang LIKE '%".mysqli_real_escape_string($conn,$q)."%' OR lokasi LIKE '%".mysqli_real_escape_string($conn,$q)."%')";
if ($filter_jenis !== '') $where_parts[] = "jenis='".mysqli_real_escape_string($conn,$filter_jenis)."'";
if ($filter_stok === 'kritis') $where_parts[] = "stok <= 1";
if ($filter_stok === 'kosong')  $where_parts[] = "stok = 0";
if ($filter_stok === 'aman')    $where_parts[] = "stok > 1";
$where_sql = $where_parts ? 'WHERE '.implode(' AND ',$where_parts) : '';

// ── DATA BARANG ───────────────────────────────────────────────
$sort_map = ['nama' => 'nama_barang ASC', 'stok_asc' => 'stok ASC', 'stok_desc' => 'stok DESC', 'harga_desc' => 'harga DESC', 'baru' => 'created_at DESC'];
$sort = trim($_GET['sort'] ?? 'nama');
$order_sql = $sort_map[$sort] ?? 'nama_barang ASC';

// ── PAGINATION ────────────────────────────────────────────────
$per_page   = 15;
$page       = max(1, (int)($_GET['page'] ?? 1));
$total_rows = (int)mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM barang $where_sql"))[0];
$total_pages = max(1, ceil($total_rows / $per_page));
$offset     = ($page - 1) * $per_page;

$barang_result = mysqli_query($conn, "SELECT * FROM barang $where_sql ORDER BY $order_sql LIMIT $per_page OFFSET $offset");
$barang_list = [];
while ($r = mysqli_fetch_assoc($barang_result)) $barang_list[] = $r;

// ── ALL BARANG (untuk print semua — tanpa limit) ──────────────
$all_barang_result = mysqli_query($conn, "SELECT * FROM barang $where_sql ORDER BY $order_sql");
$all_barang = [];
while ($b = mysqli_fetch_assoc($all_barang_result)) $all_barang[] = $b;

// ── STATISTIK ─────────────────────────────────────────────────
$total_barang  = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang"))[0];
$stok_kosong   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang WHERE stok=0"))[0];
$stok_kritis   = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang WHERE stok<=1"))[0];
$total_nilai   = (float)mysqli_fetch_row(mysqli_query($conn,"SELECT SUM(stok * harga) FROM barang"))[0];
$total_stok    = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT SUM(stok) FROM barang"))[0];

// Jenis unik untuk filter
$jenis_result = mysqli_query($conn,"SELECT DISTINCT jenis FROM barang WHERE jenis!='' ORDER BY jenis ASC");
$jenis_options = [];
while ($r = mysqli_fetch_row($jenis_result)) $jenis_options[] = $r[0];

// Sidebar badges
$logins_today = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM login_log WHERE DATE(login_at)=CURDATE() AND status='success'"))[0];
$jadwal_dekat = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"))[0];

// Auto-generate kode untuk form tambah baru
$next_kode = generate_kode($conn);

// Filter info untuk print
$filter_info_parts = [];
if ($q) $filter_info_parts[] = 'Cari: "'.$q.'"';
if ($filter_jenis) $filter_info_parts[] = 'Jenis: '.$filter_jenis;
$filter_info_str = implode(' | ', $filter_info_parts);

$print_date = date('d/m/Y H:i');
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Data Barang — Super Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>
<style>

.thead-warning th {
    background: linear-gradient(135deg, #fff7ed, #ffedd5) !important;
    color: #9a3412 !important;
    border-bottom: 2px solid #f97316 !important;
    border-right: 1px solid #fed7aa;
}
.thead-warning th:last-child {
    border-right: none;
}

*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
    --bg-base:#f0f4f8;--bg-surface:#ffffff;--bg-raised:#f8fafc;
    --border:#e2e8f0;--border-soft:#edf2f7;
    --text-1:#1a202c;--text-2:#4a5568;--text-3:#718096;--text-4:#a0aec0;
    --grad-blue:linear-gradient(135deg,#3b82f6 0%,#60a5fa 100%);
    --grad-green:linear-gradient(135deg,#10b981 0%,#34d399 100%);
    --grad-violet:linear-gradient(135deg,#8b5cf6 0%,#a78bfa 100%);
    --grad-amber:linear-gradient(135deg,#f59e0b 0%,#fbbf24 100%);
    --grad-red:linear-gradient(135deg,#f43f5e 0%,#fb7185 100%);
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

.notif-chip{position:relative;width:38px;height:38px;border-radius:50%;background:var(--bg-raised);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;cursor:pointer;transition:background .15s;text-decoration:none;flex-shrink:0;}
.notif-chip:hover{background:#eff6ff;border-color:#93c5fd}
.notif-chip svg{width:17px;height:17px;color:var(--text-2)}
.notif-dot{position:absolute;top:5px;right:5px;width:8px;height:8px;background:#f43f5e;border-radius:50%;border:2px solid var(--bg-surface);}

.content{padding:24px 28px;flex:1}
.section-hd{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:20px;flex-wrap:wrap;gap:10px;}
.section-title{font-size:20px;font-weight:800;color:var(--text-1);letter-spacing:-.02em}
.section-sub{font-size:12.5px;color:var(--text-3);margin-top:3px}

/* STAT CARDS */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:14px;margin-bottom:22px;}
.stat-card{border-radius:var(--radius-lg);padding:18px 20px;position:relative;overflow:hidden;color:#fff;box-shadow:var(--shadow);transition:transform .2s;}
.stat-card:hover{transform:translateY(-3px)}
.stat-card-blue{background:var(--grad-blue)}
.stat-card-green{background:var(--grad-green)}
.stat-card-amber{background:var(--grad-amber)}
.stat-card-violet{background:var(--grad-violet)}
.stat-card-red{background:var(--grad-red)}
.stat-val{font-size:28px;font-weight:800;letter-spacing:-.03em;line-height:1}
.stat-label{font-size:11.5px;font-weight:500;opacity:.85;margin-top:6px}
.stat-icon{position:absolute;right:14px;top:14px;font-size:28px;opacity:.55;filter:drop-shadow(0 1px 2px rgba(0,0,0,0.15));}

/* CARD */
.card{background:var(--bg-surface);border:1px solid var(--border);border-radius:var(--radius-lg);box-shadow:var(--shadow-sm);margin-bottom:22px;width:100%;}
.card-hd{padding:16px 20px;border-bottom:1.5px solid #93c5fd;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;background:#dbeafe;}
.card-title{font-size:14px;font-weight:700;color:#1e3a6e;}
.card-body{padding:20px}

/* FORM */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
.form-grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:14px}
.form-group{display:flex;flex-direction:column;gap:5px;}
.form-label{font-size:12px;font-weight:600;color:var(--text-2)}
.form-control{padding:9px 12px;border:1.5px solid var(--border);border-radius:8px;font-size:13px;font-family:inherit;color:var(--text-1);background:#fff;transition:border-color .15s,box-shadow .15s;outline:none;}
.filter-inline .search-wrap  { flex: 1; min-width: 180px; max-width: 300px; }
.form-control:focus{border-color:#3b82f6;box-shadow:0 0 0 3px rgba(59,130,246,0.15);}
.form-control::placeholder{color:var(--text-4)}
.form-hint{font-size:11.5px;color:var(--text-4);margin-top:2px;}
.req{color:#f43f5e;margin-left:2px}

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
.btn-teal{background:linear-gradient(135deg,#0d9488,#14b8a6);color:#fff;border-color:#0d9488;box-shadow:0 2px 8px rgba(13,148,136,0.3);}
.btn-teal:hover{background:linear-gradient(135deg,#0f766e,#0d9488);}
.btn-print-row{background:#f0fdf4;color:#15803d;border-color:#86efac;font-size:12px;}
.btn-print-row:hover{background:#dcfce7;border-color:#4ade80;}
.btn-sm{padding:7px 14px;font-size:12.5px}
.btn-xs{padding:5px 10px;font-size:11.5px;border-radius:6px}

/* TABLE */
/* TABLE */
.tbl-wrap{overflow-x:auto;width:100%;}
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
    transition:background .18s ease, box-shadow .18s ease, transform .12s ease;
}
tbody tr:last-child{border-bottom:none;}
tbody tr:hover{
    background:linear-gradient(90deg,#eff6ff 0%,#f0f9ff 100%);
    box-shadow:inset 3px 0 0 #3b82f6;
    transform:none;
}
tbody tr:hover td{color:var(--text-1);}
tbody td{
    padding:12px 14px;
    vertical-align:middle;
    color:var(--text-1);
    border-right:1px solid #e8f0fe;
    transition:background .18s ease;
    background:transparent;
}
tbody td:last-child{border-right:none;}
.text-muted{color:var(--text-3);font-size:12px;}
tbody td.text-muted{color:var(--text-1);}

/* BADGE */
.badge{display:inline-flex;align-items:center;gap:4px;padding:2px 9px;border-radius:20px;font-size:11px;font-weight:600;white-space:nowrap;border:1px solid transparent;}
.badge-green{background:#d1fae5;color:#065f46;border-color:#6ee7b7}
.badge-gray{background:#f1f5f9;color:var(--text-2);border-color:var(--border)}
.badge-red{background:#ffe4e6;color:#9f1239;border-color:#fda4af}
.badge-amber{background:#fef3c7;color:#92400e;border-color:#fcd34d}
.badge-blue{background:#dbeafe;color:#1d4ed8;border-color:#93c5fd}
.badge-violet{background:#ede9fe;color:#6d28d9;border-color:#c4b5fd}
.badge-teal{background:#ccfbf1;color:#134e4a;border-color:#5eead4}

/* ALERT */
.alert{padding:12px 16px;border-radius:10px;font-size:13px;font-weight:500;margin-bottom:16px;display:flex;align-items:center;gap:10px;}
.alert-success{background:#d1fae5;color:#065f46;border:1px solid #6ee7b7;}
.alert-danger{background:#ffe4e6;color:#9f1239;border:1px solid #fda4af;}
.alert-warning{background:#fef3c7;color:#92400e;border:1px solid #fcd34d;}

/* STOK badge */
.stok-pill{display:inline-flex;align-items:center;gap:5px;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:700;}
.stok-aman{background:#d1fae5;color:#065f46}
.stok-kritis{background:#fef3c7;color:#92400e}
.stok-kosong{background:#ffe4e6;color:#9f1239}

/*Search and Filter*/
.filter-bar{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:16px;}
.filter-bar .form-control{padding:7px 11px;font-size:12.5px;}
.search-wrap{position:relative;flex:1;min-width:180px;}
.search-wrap input.form-control { width: 100%; }
.search-wrap input{padding-left:34px;}
.search-wrap svg{position:absolute;left:10px;top:50%;transform:translateY(-50%);width:15px;height:15px;color:var(--text-4)}

/* KODE TAG */
.kode-tag{font-family:'Courier New',monospace;font-size:12px;background:#f1f5f9;color:#475569;padding:2px 8px;border-radius:5px;border:1px solid var(--border);font-weight:700;}

.empty-state{text-align:center;padding:40px;color:var(--text-4);font-size:13px}
::-webkit-scrollbar{width:5px;height:5px}
::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}

/* PAGINATION */
.pagination{display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-top:14px;}
.page-btn{display:inline-flex;align-items:center;justify-content:center;min-width:34px;height:34px;padding:0 8px;border-radius:8px;border:1px solid var(--border);font-size:12.5px;font-weight:600;color:var(--text-2);background:#fff;text-decoration:none;transition:all .15s;}
.page-btn:hover{background:#eff6ff;color:#1d4ed8;border-color:#93c5fd}
.page-btn.active{background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;border-color:#1d4ed8;}
.page-btn.disabled{opacity:.4;pointer-events:none;}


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
.notif-panel.open{display:flex;animation:fadeInDown .2s ease;}
@keyframes fadeInDown{from{opacity:0;transform:translateY(-8px)}to{opacity:1;transform:translateY(0)}}
.notif-panel-head{padding:13px 16px;border-bottom:1px solid var(--border);font-weight:700;font-size:13px;color:var(--text-1);display:flex;align-items:center;justify-content:space-between;background:var(--bg-raised);flex-shrink:0;}
.notif-scroll-area{overflow-y:auto;flex:1;max-height:360px;}
.notif-scroll-area::-webkit-scrollbar{width:4px}
.notif-scroll-area::-webkit-scrollbar-thumb{background:#cbd5e0;border-radius:4px}
.notif-item-title{font-weight:600;font-size:13px;color:var(--text-1);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.notif-item-msg{font-size:12px;color:var(--text-2);margin-top:2px;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;}
.notif-item-time{font-size:11px;color:var(--text-4);margin-top:4px;}
.notif-item.unread{border-left:3px solid #3b82f6;background:#f8fbff;}

/* ── MODAL ── */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(15,23,42,0.55);z-index:500;align-items:center;justify-content:center;padding:16px;}
.modal-overlay.open{display:flex;}
.modal{background:#fff;border-radius:18px;width:100%;max-width:520px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,0.2);animation:modalIn .25s ease;}
@keyframes modalIn{from{opacity:0;transform:scale(0.95) translateY(10px)}to{opacity:1;transform:scale(1) translateY(0)}}
.modal-hd{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;border-bottom:1px solid var(--border);position:sticky;top:0;background:#fff;z-index:1;border-radius:18px 18px 0 0;}
.modal-title{font-size:16px;font-weight:700;}
.modal-close{width:30px;height:30px;border-radius:8px;border:none;background:var(--bg-raised);cursor:pointer;display:flex;align-items:center;justify-content:center;color:var(--text-3);transition:background .15s;font-size:16px;}
.modal-close:hover{background:var(--border)}
.modal-body{padding:22px;display:flex;flex-direction:column;gap:16px;}
.modal-ft{display:flex;justify-content:flex-end;gap:10px;padding:16px 22px;border-top:1px solid var(--border);position:sticky;bottom:0;background:#fff;border-radius:0 0 18px 18px;}
.modal-cancel{padding:9px 18px;border-radius:8px;border:1px solid var(--border);background:#fff;font-size:13px;font-weight:600;color:var(--text-2);cursor:pointer;font-family:inherit;}
.modal-cancel:hover{background:var(--bg-raised)}

/* ── QR PREVIEW MODAL ── */
.qr-preview-box{display:flex;flex-direction:column;align-items:center;gap:10px;background:var(--bg-raised);border:1px solid var(--border);border-radius:12px;padding:22px 18px;}
.qr-preview-box .prev-nama{font-size:14px;font-weight:700;text-align:center;color:var(--text-1);line-height:1.3;}
.qr-preview-box .prev-kode{font-size:12px;color:var(--text-3);font-family:monospace;background:#f1f5f9;padding:3px 10px;border-radius:6px;border:1px solid var(--border);}
#preview-qrcode img,#preview-qrcode canvas{border-radius:8px;border:4px solid white;box-shadow:0 2px 12px rgba(0,0,0,0.12);}
.qr-info-row{display:inline-flex;align-items:center;gap:6px;font-size:11.5px;color:#065f46;background:#d1fae5;border:1px solid #6ee7b7;padding:6px 12px;border-radius:100px;font-weight:600;margin-top:2px;}

/* ── PRINT ALL MODAL ── */
.pa-info-box{display:flex;align-items:flex-start;gap:12px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:14px 16px;}
.pa-info-box svg{width:18px;height:18px;color:#15803d;flex-shrink:0;margin-top:1px;}
.pa-info-text{font-size:13px;color:#15803d;font-weight:500;line-height:1.5;}
.pa-summary{background:var(--bg-raised);border:1px solid var(--border);border-radius:10px;padding:16px;}
.pa-summary-title{font-size:11px;font-weight:700;color:var(--text-3);text-transform:uppercase;letter-spacing:.08em;margin-bottom:10px;}
.pa-stat-row{display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--border-soft);}
.pa-stat-row:last-child{border-bottom:none;padding-bottom:0;}
.pa-stat-label{font-size:13px;color:var(--text-2);}
.pa-stat-val{font-size:13px;font-weight:700;color:var(--text-1);}
.progress-wrap{background:var(--border);border-radius:100px;height:6px;margin-top:8px;overflow:hidden;display:none;}
.progress-inner{height:6px;background:linear-gradient(90deg,#10b981,#3b82f6);border-radius:100px;transition:width .3s ease;width:0%;}
.progress-lbl{font-size:11.5px;color:var(--text-3);margin-top:5px;display:none;}

/* ── PRINT AREAS (hidden on screen) ── */
#print-single-wrapper,
#print-all-wrapper{display:none !important;}

@keyframes spin{from{transform:rotate(0deg)}to{transform:rotate(360deg)}}

@media(max-width:960px){
    .main-wrapper.pushed{margin-left:0}
    .form-grid,.form-grid-3{grid-template-columns:1fr}
    .content{padding:16px}
    .topbar{padding:0 16px}
    .role-chip{display:none}
    .stats-grid{grid-template-columns:repeat(2,1fr)}
}
@media(max-width:480px){
    .stats-grid{grid-template-columns:1fr}
}

/* ── TAB NAVIGATION ── */
.tab-nav{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:20px;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;}
.tab-nav::-webkit-scrollbar{display:none}
.tab-btn{display:inline-flex;align-items:center;gap:7px;padding:10px 18px;border:none;border-bottom:2.5px solid transparent;margin-bottom:-2px;background:none;cursor:pointer;font-family:inherit;font-size:13px;font-weight:600;color:var(--text-3);transition:all .2s;white-space:nowrap;border-radius:0;}
.tab-btn svg{width:15px;height:15px;flex-shrink:0;}
.tab-btn:hover{color:var(--text-1);background:#f8fafc;}
.tab-btn.active{color:#1d4ed8;border-bottom-color:#1d4ed8;}
.tab-btn .tab-count{display:inline-flex;align-items:center;justify-content:center;min-width:20px;height:20px;padding:0 6px;border-radius:10px;font-size:10.5px;font-weight:700;background:#dbeafe;color:#1d4ed8;transition:all .2s;}
.tab-btn.active .tab-count{background:#1d4ed8;color:#fff;}
.tab-btn.tab-danger .tab-count{background:#ffe4e6;color:#e11d48;}
.tab-btn.active.tab-danger .tab-count{background:#e11d48;color:#fff;}
.tab-pane{display:none;animation:tabFadeIn .18s ease;}
.tab-pane.active{display:block;}
@keyframes tabFadeIn{from{opacity:0;transform:translateY(4px)}to{opacity:1;transform:translateY(0)}}
</style>

<!-- PRINT SINGLE STYLE -->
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
    .ps-logo { font-size: 8px; font-weight: 600; color: #777; font-family: sans-serif; letter-spacing: .04em; display: block; margin-top: 0.8mm; margin-bottom: 0.1mm; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; width: 100%; }
    .ps-divider { border: none; border-top: 0.4px dashed #bbb; margin: 0.1mm 0; display: block; width: 90%; }
    .ps-nama { font-size: 7px; font-weight: 700; line-height: 1.4; font-family: sans-serif; overflow: hidden; width: 100%; word-break: break-word; color: #000; margin: 0.2mm 0; display: block; max-height: 14mm; }
    .ps-lokasi { font-size: 8px; color: #555; font-family: sans-serif; display: block; overflow: hidden; white-space: nowrap; text-overflow: ellipsis; width: 100%; line-height: 1.5; margin-bottom: 0.1mm; }
    .ps-kode-label { font-size: 7px; color: #888; margin-top: 0.1mm; text-transform: uppercase; letter-spacing: .07em; font-family: sans-serif; display: block; line-height: 1.1; }
    .ps-kode { font-size: 7px; font-weight: 700; font-family: monospace; letter-spacing: .1em; display: block; color: #000; line-height: 1.3; margin-bottom: 0; }
    .ps-qr { display: flex; justify-content: center; align-items: center; flex: 0 0 auto; width: 100%; padding: 0 0.5mm; }
    .ps-qr canvas, .ps-qr img { width: 90% !important; height: auto !important; max-width: 130px; max-height: 130px; display: block; }
    .ps-scan { font-size: 6px; color: #5f5f5f; font-family: sans-serif; display: block; line-height: 1.5; margin-top: 1mm; margin-bottom: 1mm; white-space: nowrap; }
}
</style>

<!-- PRINT ALL STYLE -->
<style id="print-style-all" media="not all">
@page{size:A4 portrait;margin:0;}
@media print{
    *{-webkit-print-color-adjust:exact !important;print-color-adjust:exact !important;}
    html,body{margin:0;padding:0;background:white;width:210mm;overflow:visible;}
    body > *{display:none !important;}
    #print-all-wrapper{display:block !important;}
    #print-all-wrapper{position:absolute;top:0;left:0;width:210mm;background:white;overflow:visible;}

    .pa-page{
        width:210mm;
        height:297mm;
        padding:8mm 8mm 30mm 8mm;
        box-sizing:border-box;
        page-break-after:always;
        break-after:page;
        overflow:hidden;
        background:white;
        display:flex;
        flex-direction:column;
    }
    .pa-page:last-child{page-break-after:avoid;break-after:avoid;}

    .pa-header{text-align:center;margin-bottom:2mm;font-size:7px;color:#444;font-family:sans-serif;line-height:1.4;flex-shrink:0;}
    .pa-header h2{font-size:9px;font-weight:700;color:#000;margin-bottom:1px;}

    .pa-grid{
        display:grid;
        grid-template-columns:repeat(4, 1fr);
        grid-template-rows:repeat(4, 1fr);
        gap:2mm;
        width:100%;
        flex:1;
        min-height:0;
        max-height:255mm;
    }

    .pa-card{
        border:1px solid #2a2a2a;
        border-radius:2px;
        padding:0.5mm 1mm;
        text-align:center;
        page-break-inside:avoid;
        break-inside:avoid;
        background:white;
        width:100%;
        overflow:hidden;
        box-sizing:border-box;
        display:flex;
        flex-direction:column;
        align-items:center;
        justify-content:center;
        gap:0;
        min-height:0;
    }

    .pa-logo{font-size:8px;font-weight:600;color:#777;font-family:sans-serif;letter-spacing:.04em;display:block;margin-top:0.8mm;margin-bottom:0.1mm;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;width:100%;}
    .pa-divider{border:none;border-top:.4px dashed #bbb;margin:0.1mm 0;display:block;width:90%;}
    .pa-nama { font-size: 7px; font-weight: 700; line-height: 1.4; font-family: sans-serif; overflow: hidden; width: 100%; word-break: break-word; color: #000; margin: 0.2mm 0; display: block; max-height: 14mm; }
    .pa-lokasi{font-size:8px;color:#555;font-family:sans-serif;display:block;overflow:hidden;white-space:nowrap;text-overflow:ellipsis;width:100%;line-height:1.5;margin-bottom:0.1mm;}
    .pa-kode-label{font-size:7px;color:#888;margin-top:0.1mm;text-transform:uppercase;letter-spacing:.07em;font-family:sans-serif;display:block;line-height:1.1;}
    .pa-kode{font-size:7px;font-weight:700;font-family:monospace;letter-spacing:.1em;display:block;color:#000;line-height:1.3;margin-bottom:0;}

    .pa-qr{display:flex;justify-content:center;align-items:center;flex:0 0 auto;width:100%;padding:0 0.5mm;}
    .pa-qr canvas,.pa-qr img{width:90% !important;height:auto !important;max-width:130px;max-height:130px;display:block;}

    .pa-scan{font-size:6px;color:#5f5f5f;font-family:sans-serif;display:block;line-height:1.5;margin-top:1mm;margin-bottom:1mm;white-space:nowrap;}
    .pa-jenis{display:none !important;}
}

/* Header tabel Barang Butuh Perhatian */
.tbl-kritis thead th {
    background: linear-gradient(135deg, #fff3cd, #ffe69c);
    color: #7c4a00;
    font-size: 11px;
    font-weight: 800;
    letter-spacing: .09em;
    text-transform: uppercase;
    padding: 12px 14px;
    border-bottom: 2px solid #f59e0b;
    border-top: 1px solid #fcd34d;
    text-align: left;
    white-space: nowrap;
}
.tbl-kritis thead th:not(:last-child) {
    border-right: 1px solid #fcd34d;
}
.tbl-kritis tbody td {
    border-right: 1px solid #fef3c7;
}
.tbl-kritis tbody td:last-child {
    border-right: none;
}
.tbl-kritis {
    border: 1px solid #fcd34d;
}
.tbl-kritis thead th {
    background: #fff7ed !important;
    color: #9a3412 !important;
    border-bottom: 2px solid #fed7aa !important;
    border-right: 1px solid #fed7aa !important;
}
.tbl-kritis thead th:last-child {
    border-right: none !important;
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
        <a class="nav-item" href="superadmin_users.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
            Manajemen User
        </a>
        <a class="nav-item" href="superadmin_jadwal.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
            Jadwal Maintenance
            <?php if($jadwal_dekat > 0): ?><span class="nav-badge"><?= $jadwal_dekat ?></span><?php endif; ?>
        </a>
        <a class="nav-item active" href="superadmin_barang.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
            Data Barang
            <?php if($stok_kritis > 0): ?><span class="nav-badge"><?= $stok_kritis ?></span><?php endif; ?>
        </a>
        <div class="sb-section-label">Sistem</div>
        <a class="nav-item" href="superadmin_settings.php">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><circle stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" cx="12" cy="12" r="3"/></svg>
            Pengaturan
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
        <a href="logout.php" class="logout-btn">
            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
            Logout
        </a>
    </div>
</aside>

<!-- MAIN WRAPPER -->
<div class="main-wrapper" id="mainWrapper">
    <!-- TOPBAR -->
    <header class="topbar">
        <div class="topbar-left">
            <button class="hamburger-btn" id="hamburgerBtn" onclick="toggleSidebar()">
                <div class="ham-line"></div>
                <div class="ham-line"></div>
                <div class="ham-line"></div>
            </button>
            <div>
                <div class="topbar-title">📦 Data Barang</div>
                <div class="topbar-sub">Inventaris spare part & barang IT</div>
            </div>
        </div>
        <div class="topbar-right">
            <span class="role-chip">Super Admin</span>
    </header>

    <!-- CONTENT -->
    <main class="content">

        <!-- FLASH MESSAGE -->
        <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?>">
            <?= $flash['type'] === 'success' ? '✅' : '❌' ?> <?= esc($flash['msg']) ?>
        </div>
        <?php endif; ?>

        <!-- PERINGATAN STOK KRITIS -->
        <?php if ($stok_kritis > 0): ?>
        <div class="alert alert-warning">
            ⚠️ <strong><?= $stok_kritis ?> barang</strong> memiliki stok kritis (≤ 1 unit). Segera lakukan pengadaan.
            <a href="#" onclick="switchTab('daftar');document.querySelector('[name=filter_stok]').value='kritis';document.getElementById('form-filter').submit();return false;" style="margin-left:8px;color:#92400e;font-weight:700;text-decoration:underline">Lihat →</a>
        </div>
        <?php endif; ?>

<!-- SECTION HEADER -->
        <div class="section-hd" style="margin-bottom:20px">
            <div>
                <div class="section-title">Inventaris Barang IT</div>
                <div class="section-sub">Total <?= $total_barang ?> barang terdaftar · <?= $total_rows ?> ditampilkan</div>
            </div>
            <?php
            $qs_export = http_build_query(array_filter([
                'export_csv'   => '1',
                'q'            => $q,
                'filter_jenis' => $filter_jenis,
                'filter_stok'  => $filter_stok,
            ], 'strlen'));
            ?>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
                <a href="superadmin_barang.php?<?= $qs_export ?>" class="btn btn-success">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                    </svg>
                    Ekspor CSV (<?= count($all_barang) ?>)
                </a>
                <button class="btn btn-teal" onclick="openModal('print-all')">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                    Print Semua QR (<?= count($all_barang) ?>)
                </button>
                <button class="btn btn-primary" onclick="switchTab('tambah')">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                    Tambah Barang
                </button>
            </div>
        </div>

        <!-- STAT CARDS -->
        <div class="stats-grid" style="margin-bottom:28px">
            <div class="stat-card stat-card-blue">
                <div class="stat-icon">📦</div>
                <div class="stat-val"><?= $total_barang ?></div>
                <div class="stat-label">Total Jenis Barang</div>
            </div>
            <div class="stat-card stat-card-green">
                <div class="stat-icon">🗄️</div>
                <div class="stat-val"><?= number_format($total_stok) ?></div>
                <div class="stat-label">Total Unit Stok</div>
            </div>
            <div class="stat-card stat-card-amber">
                <div class="stat-icon">⚠️</div>
                <div class="stat-val"><?= $stok_kritis ?></div>
                <div class="stat-label">Stok Kritis (≤1)</div>
            </div>
            <div class="stat-card stat-card-red">
                <div class="stat-icon">🚫</div>
                <div class="stat-val"><?= $stok_kosong ?></div>
                <div class="stat-label">Stok Habis</div>
            </div>
            <div class="stat-card stat-card-violet">
                <div class="stat-icon">💰</div>
                <div class="stat-val" style="font-size:18px;letter-spacing:-.01em"><?= fmt_rp($total_nilai) ?></div>
                <div class="stat-label">Total Nilai Inventaris</div>
            </div>
        </div>

        <!-- ══ TAB NAVIGATION ══ -->
        <nav class="tab-nav" id="mainTabNav">
            <button class="tab-btn active" id="tab-btn-daftar" onclick="switchTab('daftar')">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                Daftar Barang
                <span class="tab-count"><?= $total_rows ?></span>
            </button>
            <button class="tab-btn <?= ($stok_kritis > 0) ? 'tab-danger' : '' ?>" id="tab-btn-statistik" onclick="switchTab('statistik')">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                Statistik
                <?php if ($stok_kritis > 0): ?>
                <span class="tab-count"><?= $stok_kritis ?></span>
                <?php endif; ?>
            </button>
        </nav>

        <!-- ══ TAB: DAFTAR BARANG ══ -->
        <div class="tab-pane <?= $show_form ? '' : 'active' ?>" id="tab-daftar">

        <!-- FILTER & SEARCH -->
        <div class="card">
            <div class="card-hd">
                <div class="card-title">🗂️ Daftar Barang</div>
                <div style="font-size:12px;color:var(--text-3)"><?= $total_rows ?> hasil ditemukan</div>
            </div>
            <div style="padding:14px 20px;border-bottom:1px solid var(--border);background:var(--bg-raised)">
                <form method="GET" action="superadmin_barang.php" id="form-filter" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end">
                    <input type="hidden" name="_tab" value="daftar">
                    <div class="search-wrap">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <input type="text" name="q" class="form-control" placeholder="Cari nama, kode, lokasi..." value="<?= esc($q) ?>">
                    </div>
                    <select name="filter_jenis" class="form-control" style="min-width:160px">
                        <option value="">Semua Jenis</option>
                        <?php foreach ($jenis_options as $jo): ?>
                        <option value="<?= esc($jo) ?>" <?= $filter_jenis === $jo ? 'selected' : '' ?>><?= esc($jo) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <select name="filter_stok" class="form-control" style="min-width:140px">
                        <option value="">Semua Stok</option>
                        <option value="aman"   <?= $filter_stok==='aman'   ? 'selected':'' ?>>Stok Aman</option>
                        <option value="kritis" <?= $filter_stok==='kritis' ? 'selected':'' ?>>Stok Kritis</option>
                        <option value="kosong" <?= $filter_stok==='kosong' ? 'selected':'' ?>>Stok Habis</option>
                    </select>
                    <select name="sort" class="form-control" style="min-width:150px">
                        <option value="nama"       <?= $sort==='nama'       ? 'selected':'' ?>>Nama A–Z</option>
                        <option value="stok_asc"   <?= $sort==='stok_asc'   ? 'selected':'' ?>>Stok Terendah</option>
                        <option value="stok_desc"  <?= $sort==='stok_desc'  ? 'selected':'' ?>>Stok Tertinggi</option>
                        <option value="harga_desc" <?= $sort==='harga_desc' ? 'selected':'' ?>>Harga Tertinggi</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">🔍 Filter</button>
                    <?php if ($q !== '' || $filter_jenis !== '' || $filter_stok !== ''): ?>
                    <a href="superadmin_barang.php" class="btn btn-secondary btn-sm">✕ Reset</a>
                    <?php endif; ?>
                   

                </form>
            </div>

<!-- TABLE -->
            <div class="tbl-wrap">
                <table>
                    <thead>
                        <tr>
                            <th style="width:40px">No</th>
                            <th>Kode</th>
                            <th>Nama Barang</th>
                            <th>Jenis</th>
                            <th>Lokasi</th>
                            <th>Stok</th>
                            <th>Harga Satuan</th>
                            <th>Nilai Total</th>
                            <th>Ditambahkan</th>
                            <th style="text-align:center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    $jenis_color = [
                        'CCTV'            => 'badge-blue',
                        'PRINTER'         => 'badge-violet',
                        'TONER'           => 'badge-teal',
                        'PC SUPPORT'      => 'badge-green',
                        'PROYEKTOR'       => 'badge-amber',
                        'MATERIAL SINFO'  => 'badge-gray',
                    ];
                    $no = 1;
                    foreach ($barang_list as $b):
                        $stok_int = (int)$b['stok'];
                        if ($stok_int === 0) {
                            $stok_class = 'stok-kosong'; $stok_icon = '🚫';
                        } elseif ($stok_int <= 1) {
                            $stok_class = 'stok-kritis'; $stok_icon = '⚠️';
                        } else {
                            $stok_class = 'stok-aman'; $stok_icon = '';
                        }
                        $jenis_badge = $jenis_color[strtoupper($b['jenis'])] ?? 'badge-gray';
                        $nilai_total = (int)$b['stok'] * (int)$b['harga'];
                        $kode_js   = addslashes($b['kode_barang']);
                        $nama_js   = addslashes($b['nama_barang']);
                        $jenis_js  = addslashes($b['jenis']);
                        $lokasi_js = addslashes($b['lokasi']);
                    ?>
                    <tr>
                        <td class="text-muted"><?= $no++ ?></td>
                        <td><span class="kode-tag"><?= esc($b['kode_barang']) ?></span></td>
                        <td>
                            <div style="font-weight:600;max-width:240px;line-height:1.4"><?= esc($b['nama_barang']) ?></div>
                        </td>
                        <td>
                            <?php if ($b['jenis'] !== ''): ?>
                            <span class="badge <?= $jenis_badge ?>"><?= esc($b['jenis']) ?></span>
                            <?php else: ?>
                            <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-muted" style="max-width:160px;line-height:1.4"><?= $b['lokasi'] !== '' ? esc($b['lokasi']) : '<span style="color:var(--text-4)">—</span>' ?></td>
                        <td>
                            <span class="stok-pill <?= $stok_class ?>">
                                <?= $stok_icon ?> <?= $stok_int ?> unit
                            </span>
                        </td>
                        <td style="font-size:12.5px"><?= $b['harga'] > 0 ? fmt_rp($b['harga']) : '<span class="text-muted">—</span>' ?></td>
                        <td style="font-size:12.5px;font-weight:600"><?= $nilai_total > 0 ? fmt_rp($nilai_total) : '<span class="text-muted">—</span>' ?></td>
                        <td class="text-muted">
                            <?php if ($b['updated_at']): ?>
                                <span title="Diedit: <?= date('d/m/y H:i', strtotime($b['updated_at'])) ?>">
                                <?= date('d/m/y', strtotime($b['updated_at'])) ?>
                                </span>
                            <?php elseif ($b['created_at']): ?>
                                <?= date('d/m/y', strtotime($b['created_at'])) ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                           <td>
                                <div style="display:flex;gap:5px;justify-content:center;align-items:center;">
                                <button type="button"
                                    class="btn btn-print-row btn-xs"
                                    onclick="openPrint('<?= $kode_js ?>','<?= $nama_js ?>','<?= $jenis_js ?>','<?= $lokasi_js ?>',<?= $stok_int ?>)">
                                    🖨️
                                </button>
                                <a href="superadmin_barang.php?edit=<?= $b['id_barang'] ?>" class="btn btn-secondary btn-xs">✏️ Edit</a>

                                <form method="POST" onsubmit="return confirm('Hapus barang \'<?= addslashes(esc($b['nama_barang'])) ?>\'?\nTindakan ini tidak dapat dibatalkan.')">
                                    <input type="hidden" name="hapus_id" value="<?= $b['id_barang'] ?>">
                                    <button type="submit" class="btn btn-danger btn-xs">🗑</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($barang_list)): ?>
                    <tr><td colspan="10"><div class="empty-state">Tidak ada barang ditemukan 📭</div></td></tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- PAGINATION -->
            <div style="padding:14px 20px;border-top:1px solid var(--border);display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div style="font-size:12px;color:var(--text-3)">
                    Menampilkan <strong><?= $offset+1 ?>–<?= min($offset+$per_page,$total_rows) ?></strong> dari <strong><?= $total_rows ?></strong> barang
                    <?php if (!empty($barang_list)): ?>
                    · Nilai tampilan: <strong style="color:var(--text-1)"><?= fmt_rp(array_sum(array_map(fn($b)=>(int)$b['stok']*(int)$b['harga'],$barang_list))) ?></strong>
                    <?php endif; ?>
                </div>
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php
                    $qs_base = http_build_query(array_filter(['q'=>$q,'filter_jenis'=>$filter_jenis,'filter_stok'=>$filter_stok,'sort'=>$sort],'strlen'));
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
                <?php endif; ?>
            </div>
        </div>

        <!-- INFO BOX -->
        <div style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:10px;padding:14px 18px;font-size:12.5px;color:#1e40af;line-height:1.7">
            <strong>ℹ️ Catatan:</strong> Stok kritis ditandai jika jumlah unit ≤ 1. Nilai inventaris dihitung dari <code>stok × harga satuan</code>.
            Perubahan data barang otomatis tercatat di Audit Trail. Gunakan tombol 🖨️ untuk print label QR per barang, atau <strong>Print Semua QR</strong> untuk mencetak semua sekaligus.
        </div>

        </div><!-- /tab-pane#tab-daftar -->

        <!-- ══ TAB: TAMBAH / EDIT BARANG ══ -->
        <div class="tab-pane <?= $show_form ? 'active' : '' ?>" id="tab-tambah">
        <div class="card">
            <div class="card-hd">
                <div class="card-title"><?= $edit_data ? '✏️ Edit Barang — '.esc($edit_data['nama_barang']) : '➕ Tambah Barang Baru' ?></div>
                <?php if ($edit_data): ?>
                <a href="superadmin_barang.php" class="btn btn-secondary btn-sm">✕ Batal Edit</a>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($error_msg !== ''): ?>
                <div class="alert alert-danger">❌ <?= esc($error_msg) ?></div>
                <?php endif; ?>
                <form method="POST" id="formBarang">
                    <input type="hidden" name="save_barang" value="1">
                    <input type="hidden" name="id_barang_f" value="<?= $edit_data ? $edit_data['id_barang'] : 0 ?>">

                    <div class="form-grid" style="margin-bottom:14px">
                        <div class="form-group">
                            <label class="form-label">Kode Barang <span class="req">*</span></label>
                            <input type="text" name="kode_barang" class="form-control"
                                value="<?= esc($edit_data['kode_barang'] ?? $next_kode) ?>"
                                placeholder="Contoh: BRG-0001" required>
                            <div class="form-hint">Kode unik, tidak boleh duplikat</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Nama Barang <span class="req">*</span></label>
                            <input type="text" name="nama_barang" class="form-control"
                                value="<?= esc($edit_data['nama_barang'] ?? '') ?>"
                                placeholder="Masukkan nama barang" required>
                        </div>
                    </div>

                    <div class="form-grid-3" style="margin-bottom:14px">
                        <div class="form-group">
                            <label class="form-label">Jenis / Kategori</label>
                            <select name="jenis" class="form-control">
                                <?php jenisOptions($edit_data['jenis'] ?? ''); ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Stok <span class="req">*</span></label>
                            <input type="number" name="stok" class="form-control" min="0"
                                value="<?= (int)($edit_data['stok'] ?? 0) ?>"
                                required>
                            <div class="form-hint">Jumlah unit yang tersedia</div>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Harga Satuan (Rp)</label>
                            <input type="text" name="harga" id="hargaInput" class="form-control"
                                value="<?= (int)($edit_data['harga'] ?? 0) ?>"
                                placeholder="0">
                            <div class="form-hint">Harga per unit, isi 0 jika belum diketahui</div>
                        </div>
                    </div>

                    <div class="form-group" style="margin-bottom:20px">
                        <label class="form-label">Lokasi Penyimpanan</label>
                        <select name="lokasi" class="form-control">
                            <?php lokasiOptions($edit_data['lokasi'] ?? ''); ?>
                        </select>
                        <div class="form-hint">Pilih lokasi fisik barang atau ruangan penyimpanan</div>
                    </div>

                    <div style="display:flex;gap:10px;flex-wrap:wrap">
                        <button type="submit" class="btn btn-primary">
                            <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            <?= $edit_data ? 'Simpan Perubahan' : 'Tambah Barang' ?>
                        </button>
                        <button type="button" class="btn btn-secondary" onclick="switchTab('daftar')">Batal</button>
                    </div>
                </form>
            </div>
        </div>
        </div><!-- /tab-pane#tab-tambah -->

        <!-- ══ TAB: STATISTIK ══ -->
        <div class="tab-pane" id="tab-statistik">

        <?php if ($stok_kritis > 0): ?>
        <div class="alert alert-warning" style="margin-bottom:16px">
            ⚠️ Terdapat <strong><?= $stok_kritis ?> barang</strong> dengan stok kritis (≤ 1 unit). Segera lakukan tindakan pengadaan.
        </div>
        <?php endif; ?>

<!-- Breakdown per Jenis -->
        <div style="border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(59,130,246,0.12);border:1.5px solid #bfdbfe;margin-bottom:18px;">
            <div style="background:linear-gradient(135deg,#eff6ff 0%,#dbeafe 60%,#bfdbfe 100%);padding:16px 22px;display:flex;align-items:center;justify-content:space-between;border-bottom:1px solid #bfdbfe;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <div style="width:36px;height:36px;background:linear-gradient(135deg,#1d4ed8,#3b82f6);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;box-shadow:0 2px 8px rgba(59,130,246,0.4);">🏷️</div>
                    <div>
                        <div style="font-size:14px;font-weight:800;color:#1e40af;">Breakdown per Jenis Barang</div>
                        <div style="font-size:11.5px;color:#3b82f6;margin-top:1px;">Distribusi inventaris berdasarkan kategori barang</div>
                    </div>
                </div>
                <span style="background:linear-gradient(135deg,#1d4ed8,#3b82f6);color:#fff;font-size:11px;font-weight:800;padding:4px 14px;border-radius:20px;box-shadow:0 2px 8px rgba(59,130,246,0.35);">
                    📦 <?= count($jenis_options) ?> kategori
                </span>
            </div>
            <div style="overflow-x:auto;background:#fff;">
            <?php
            $by_jenis = mysqli_query($conn,
                "SELECT jenis, COUNT(*) as cnt_jenis, SUM(stok) as total_unit,
                        SUM(stok * harga) as total_nilai_j,
                        SUM(CASE WHEN stok=0 THEN 1 ELSE 0 END) as habis,
                        SUM(CASE WHEN stok<=1 AND stok>0 THEN 1 ELSE 0 END) as kritis_j
                 FROM barang GROUP BY jenis ORDER BY cnt_jenis DESC");
            ?>
            <table style="width:100%;border-collapse:collapse;font-size:13px;table-layout:fixed;">
                <colgroup>
                    <col style="width:22%">
                    <col style="width:13%">
                    <col style="width:13%">
                    <col style="width:13%">
                    <col style="width:13%">
                    <col style="width:26%">
                </colgroup>
                <thead>
                    <tr style="background:linear-gradient(135deg,#eff6ff,#dbeafe);">
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#1e40af;border-bottom:1px solid #bfdbfe;border-right:1px solid #bfdbfe;white-space:nowrap;">Jenis / Kategori</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#1e40af;border-bottom:1px solid #bfdbfe;border-right:1px solid #bfdbfe;text-align:center;white-space:nowrap;">Jumlah Item</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#1e40af;border-bottom:1px solid #bfdbfe;border-right:1px solid #bfdbfe;text-align:center;white-space:nowrap;">Total Unit</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#1e40af;border-bottom:1px solid #bfdbfe;border-right:1px solid #bfdbfe;text-align:center;white-space:nowrap;">Habis</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#1e40af;border-bottom:1px solid #bfdbfe;border-right:1px solid #bfdbfe;text-align:center;white-space:nowrap;">Kritis</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#1e40af;border-bottom:1px solid #bfdbfe;text-align:left;white-space:nowrap;">Nilai Total</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $jenis_clr = ['CCTV'=>'badge-blue','PRINTER'=>'badge-violet','TONER'=>'badge-teal','PC SUPPORT'=>'badge-green','PROYEKTOR'=>'badge-amber','MATERIAL SINFO'=>'badge-gray'];
                $no_j = 1;
                while ($jrow = mysqli_fetch_assoc($by_jenis)):
                    $jbadge = $jenis_clr[strtoupper($jrow['jenis'] ?? '')] ?? 'badge-gray';
                    $row_bg_j = '#ffffff';
                ?>
                <tr style="background:#ffffff;border-right:1px solid #bfdbfe;transition:background .18s ease,box-shadow .18s ease;"
                    onmouseover="this.style.background='linear-gradient(90deg,#eff6ff,#f0f9ff)';this.style.boxShadow='inset 3px 0 0 #3b82f6';"
                    onmouseout="this.style.background='#ffffff';this.style.boxShadow='none';">
                    <td style="padding:12px 16px;border-right:1px solid #bfdbfe;">
                        <?php if ($jrow['jenis']): ?>
                        <span class="badge <?= $jbadge ?>"><?= esc($jrow['jenis']) ?></span>
                        <?php else: ?><span style="color:#a0aec0;">—</span><?php endif; ?>
                    </td>
                    <td style="padding:12px 16px;text-align:center;font-weight:400;color:#1a202c;font-size:13px;border-right:1px solid #bfdbfe;"><?= $jrow['cnt_jenis'] ?></td>
                    <td style="padding:12px 16px;text-align:center;border-right:1px solid #bfdbfe;">
                       <span style="background:#eff6ff;color:#1a202c;border:1px solid #bfdbfe;padding:2px 10px;border-radius:20px;font-size:12px;font-weight:400;"><?= number_format($jrow['total_unit']) ?> unit</span>
                    </td>
                    <td style="padding:12px 16px;text-align:center;border-right:1px solid #bfdbfe;">
                        <?php if ($jrow['habis'] > 0): ?>
                        <span style="display:inline-flex;align-items:center;gap:4px;background:linear-gradient(135deg,#ffe4e6,#fecdd3);color:#9f1239;border:1.5px solid #fda4af;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:800;">🚫 <?= $jrow['habis'] ?></span>
                        <?php else: ?><span style="color:#a0aec0;">—</span><?php endif; ?>
                    </td>
                    <td style="padding:12px 16px;text-align:center;border-right:1px solid #bfdbfe;">
                        <?php if ($jrow['kritis_j'] > 0): ?>
                        <span style="display:inline-flex;align-items:center;gap:4px;background:linear-gradient(135deg,#fef3c7,#fde68a);color:#92400e;border:1.5px solid #fcd34d;padding:3px 10px;border-radius:20px;font-size:12px;font-weight:800;">⚠️ <?= $jrow['kritis_j'] ?></span>
                        <?php else: ?><span style="color:#a0aec0;">—</span><?php endif; ?>
                    </td>
                    <td style="padding:12px 16px;font-size:12.5px;font-weight:700;color:#1a202c;">
                        <?= $jrow['total_nilai_j'] > 0 ? fmt_rp($jrow['total_nilai_j']) : '<span style="color:#a0aec0">—</span>' ?>
                    </td>
                </tr>
                <?php $no_j++; endwhile; ?>
                </tbody>
            </table>
            </div>
            <div style="background:linear-gradient(135deg,#eff6ff,#dbeafe);padding:10px 20px;border-top:1px solid #bfdbfe;">
                <span style="font-size:11.5px;color:#1e40af;">💡 Total nilai inventaris keseluruhan: <strong><?= fmt_rp($total_nilai) ?></strong></span>
            </div>
        </div>

        <!-- Daftar Stok Kritis -->
        <?php if ($stok_kritis > 0): ?>
        <div style="border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(249,115,22,0.15);border:1.5px solid #fed7aa;margin-bottom:22px;">
            <div style="background:linear-gradient(135deg,#fff7ed 0%,#ffedd5 60%,#fed7aa 100%);padding:16px 22px;display:flex;align-items:center;justify-content:space-between;border-bottom:2px solid #fed7aa;">
                <div style="display:flex;align-items:center;gap:10px;">
                    <div style="width:36px;height:36px;background:linear-gradient(135deg,#f97316,#ea580c);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;box-shadow:0 2px 8px rgba(249,115,22,0.4);">🚨</div>
                    <div>
                        <div style="font-size:14px;font-weight:800;color:#c2410c;">Barang Butuh Perhatian</div>
                        <div style="font-size:11.5px;color:#ea580c;margin-top:1px;">Stok kritis ≤ 1 unit — segera lakukan pengadaan</div>
                    </div>
                </div>
                <span style="background:linear-gradient(135deg,#f97316,#ea580c);color:#fff;font-size:11px;font-weight:800;padding:4px 14px;border-radius:20px;box-shadow:0 2px 8px rgba(249,115,22,0.35);">
                    ⚠️ <?= $stok_kritis ?> item kritis
                </span>
            </div>
            <div style="overflow-x:auto;background:#fff;">
            <?php
            $kritis_page     = max(1, (int)($_GET['kritis_page'] ?? 1));
                $kritis_per_page = 10;
                $kritis_total    = (int)mysqli_fetch_row(mysqli_query($conn,"SELECT COUNT(*) FROM barang WHERE stok <= 1"))[0];
                $kritis_pages    = max(1, ceil($kritis_total / $kritis_per_page));
                $kritis_offset   = ($kritis_page - 1) * $kritis_per_page;

                $kritis_rows = mysqli_query($conn,
                    "SELECT * FROM barang WHERE stok <= 1 ORDER BY stok ASC, nama_barang ASC 
                    LIMIT $kritis_per_page OFFSET $kritis_offset");
            ?>
            <table class="tbl-kritis" style="width:100%;border-collapse:collapse;font-size:13px;table-layout:fixed;">
                    <col style="width:28%">
                    <col style="width:14%">
                    <col style="width:22%">
                    <col style="width:12%">
                    <col style="width:10%">
                </colgroup>
                <thead>
                    <tr>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#9a3412 !important;background:#fff7ed !important;border-bottom:2px solid #fed7aa !important;border-right:1px solid #fed7aa;white-space:nowrap;">Kode</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#9a3412 !important;background:#fff7ed !important;border-bottom:2px solid #fed7aa !important;border-right:1px solid #fed7aa;white-space:nowrap;">Nama Barang</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#9a3412 !important;background:#fff7ed !important;border-bottom:2px solid #fed7aa !important;border-right:1px solid #fed7aa;white-space:nowrap;">Jenis</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#9a3412 !important;background:#fff7ed !important;border-bottom:2px solid #fed7aa !important;border-right:1px solid #fed7aa;white-space:nowrap;">Lokasi</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#9a3412 !important;background:#fff7ed !important;border-bottom:2px solid #fed7aa !important;border-right:1px solid #fed7aa;text-align:center;white-space:nowrap;">Stok</th>
                        <th style="padding:11px 16px;font-size:10.5px;font-weight:800;letter-spacing:.1em;text-transform:uppercase;color:#9a3412 !important;background:#fff7ed !important;border-bottom:2px solid #fed7aa !important;text-align:center;white-space:nowrap;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                <?php $no_kr = 1; while ($kr = mysqli_fetch_assoc($kritis_rows)):
                    $is_kosong = $kr['stok'] == 0;
                  $row_bg = '#ffffff';
                ?>
                <tr style="background:#ffffff;border-bottom:2px solid #fed7aa;transition:background .18s ease,box-shadow .18s ease;"
                    onmouseover="this.style.background='linear-gradient(90deg,#fff7ed,#fffbf5)';this.style.boxShadow='inset 3px 0 0 #f97316';"
                    onmouseout="this.style.background='#ffffff';this.style.boxShadow='none';">
                    <td style="padding:12px 16px;border-right:1px solid #fed7aa;">
                        <span style="font-family:'Courier New',monospace;font-size:12px;background:<?= $is_kosong ? '#fff1f2' : '#fef3c7' ?>;color:<?= $is_kosong ? '#9f1239' : '#92400e' ?>;padding:3px 9px;border-radius:6px;border:1px solid <?= $is_kosong ? '#fda4af' : '#fcd34d' ?>;font-weight:700;">
                            <?= esc($kr['kode_barang']) ?>
                        </span>
                    </td>
                    <td style="padding:12px 16px;font-weight:700;color:#1a202c;border-right:1px solid #fed7aa;"><?= esc($kr['nama_barang']) ?></td>
                    <td style="padding:12px 16px;border-right:1px solid #fed7aa;">
                        <?php if ($kr['jenis']): ?>
                        <span style="background:#f1f5f9;color:#475569;border:1px solid #e2e8f0;padding:2px 10px;border-radius:20px;font-size:11px;font-weight:600;"><?= esc($kr['jenis']) ?></span>
                        <?php else: ?><span style="color:#a0aec0;">—</span><?php endif; ?>
                    </td>
                    <td style="padding:12px 16px;color:#4a5568;font-size:12.5px;border-right:1px solid #fed7aa;">
                        <?= $kr['lokasi'] ? esc($kr['lokasi']) : '<span style="color:#a0aec0">—</span>' ?>
                    </td>
                    <td style="padding:12px 16px;text-align:center;border-right:1px solid #fed7aa;">
                        <?php if ($is_kosong): ?>
                        <span style="display:inline-flex;align-items:center;gap:5px;background:linear-gradient(135deg,#ffe4e6,#fecdd3);color:#9f1239;border:1.5px solid #fda4af;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:800;">🚫 Habis</span>
                        <?php else: ?>
                        <span style="display:inline-flex;align-items:center;gap:5px;background:linear-gradient(135deg,#fef3c7,#fde68a);color:#92400e;border:1.5px solid #fcd34d;padding:4px 12px;border-radius:20px;font-size:12px;font-weight:800;">⚠️ <?= $kr['stok'] ?> unit</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:12px 16px;text-align:center;">
                        <a href="superadmin_barang.php?edit=<?= $kr['id_barang'] ?>"
                           style="display:inline-flex;align-items:center;gap:6px;background:linear-gradient(135deg,#f97316,#ea580c);color:#fff;padding:6px 14px;border-radius:8px;font-size:12px;font-weight:700;text-decoration:none;box-shadow:0 2px 8px rgba(249,115,22,0.3);"
                           onmouseover="this.style.opacity='.85'"
                           onmouseout="this.style.opacity='1'">
                            ✏️ Update Stok
                        </a>
                    </td>
                </tr>
                <?php $no_kr++; endwhile; ?>
                </tbody>
            </table>
            </div>

            <?php
            $qs_kritis = http_build_query(array_filter([
                'q'            => $q,
                'filter_jenis' => $filter_jenis,
                'filter_stok'  => $filter_stok,
                '_tab'         => 'statistik',
            ], 'strlen'));
            ?>

            <?php if ($kritis_pages > 1): ?>
            <div style="padding:12px 20px;border-top:1px solid #fed7aa;background:#fff;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px;">
                <div style="font-size:12px;color:#92400e;">
                    Menampilkan <strong><?= $kritis_offset + 1 ?>–<?= min($kritis_offset + $kritis_per_page, $kritis_total) ?></strong>
                    dari <strong><?= $kritis_total ?></strong> barang kritis
                </div>
                <div style="display:flex;gap:5px;flex-wrap:wrap;">
                    <?php if ($kritis_page > 1): ?>
                    <a href="?<?= $qs_kritis ?>&kritis_page=<?= $kritis_page - 1 ?>#tab-statistik"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid #fcd34d;font-size:12.5px;font-weight:600;color:#92400e;background:#fff;text-decoration:none;"
                       onmouseover="this.style.background='#fef3c7'" onmouseout="this.style.background='#fff'">‹</a>
                    <?php endif; ?>

                    <?php for ($kp = max(1, $kritis_page - 2); $kp <= min($kritis_pages, $kritis_page + 2); $kp++): ?>
                    <a href="?<?= $qs_kritis ?>&kritis_page=<?= $kp ?>#tab-statistik"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid <?= $kp === $kritis_page ? '#f97316' : '#fcd34d' ?>;font-size:12.5px;font-weight:600;color:<?= $kp === $kritis_page ? '#fff' : '#92400e' ?>;background:<?= $kp === $kritis_page ? 'linear-gradient(135deg,#f97316,#ea580c)' : '#fff' ?>;text-decoration:none;box-shadow:<?= $kp === $kritis_page ? '0 2px 8px rgba(249,115,22,0.35)' : 'none' ?>;"
                       onmouseover="<?= $kp !== $kritis_page ? "this.style.background='#fef3c7'" : '' ?>"
                       onmouseout="<?= $kp !== $kritis_page ? "this.style.background='#fff'" : '' ?>"><?= $kp ?></a>
                    <?php endfor; ?>

                    <?php if ($kritis_page < $kritis_pages): ?>
                    <a href="?<?= $qs_kritis ?>&kritis_page=<?= $kritis_page + 1 ?>#tab-statistik"
                       style="display:inline-flex;align-items:center;justify-content:center;min-width:32px;height:32px;padding:0 8px;border-radius:7px;border:1px solid #fcd34d;font-size:12.5px;font-weight:600;color:#92400e;background:#fff;text-decoration:none;"
                       onmouseover="this.style.background='#fef3c7'" onmouseout="this.style.background='#fff'">›</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>

            <div style="background:linear-gradient(135deg,#fff7ed,#ffedd5);padding:10px 20px;border-top:1px solid #fed7aa;">
                <span style="font-size:11.5px;color:#9a3412;">💡 Klik <strong>Update Stok</strong> untuk segera memperbarui jumlah unit barang yang kritis.</span>
            </div>
        </div>
        <?php endif; ?>
                   
        </div><!-- /tab-pane#tab-statistik -->

    </main>
</div>

<!-- ═══════════════════════════════════════
     MODAL PRINT SINGLE
═══════════════════════════════════════ -->
<div class="modal-overlay" id="modal-print">
    <div class="modal" style="max-width:440px">
        <div class="modal-hd">
            <div class="modal-title">🖨️ Print Label QR Code</div>
            <button class="modal-close" onclick="closeModal('print')">✕</button>
        </div>
        <div class="modal-body">
            <p style="font-size:13px;color:var(--text-3);">Preview label — QR code berisi informasi lengkap barang:</p>
            <div class="qr-preview-box">
                <div class="prev-nama" id="preview-nama" style="font-size:14px;font-weight:700;text-align:center;color:var(--text-1);line-height:1.3;"></div>
                <div class="prev-kode" id="preview-kode" style="font-size:12px;color:var(--text-3);font-family:monospace;background:#f1f5f9;padding:3px 10px;border-radius:6px;border:1px solid var(--border);"></div>
                <div id="preview-qrcode" style="margin:10px 0;"></div>
                <div id="preview-info" style="font-size:12px;color:var(--text-3);text-align:center;"></div>
                <div class="qr-info-row">
                    <svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width:13px;height:13px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    QR berisi: Nama · Kode · Jenis · Lokasi · Stok
                </div>
            </div>
        </div>
        <div class="modal-ft">
            <button type="button" class="modal-cancel" onclick="closeModal('print')">Tutup</button>
            <button type="button" class="btn btn-primary" onclick="doPrintSingle()">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Cetak Sekarang
            </button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════
     MODAL PRINT ALL
═══════════════════════════════════════ -->
<div class="modal-overlay" id="modal-print-all">
    <div class="modal" style="max-width:500px">
        <div class="modal-hd">
            <div class="modal-title">🖨️ Print Semua Label QR Code</div>
            <button class="modal-close" onclick="closeModal('print-all')">✕</button>
        </div>
        <div class="modal-body">
            <div class="pa-info-box">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <div class="pa-info-text">Fitur ini akan mencetak <strong>semua label QR</strong> sesuai data yang ditampilkan saat ini (termasuk filter aktif). Format A4 portrait, 4 kolom × 5 baris = 20 label per halaman.</div>
            </div>
            <div class="pa-summary">
                <div class="pa-summary-title">Ringkasan Data</div>
                <div class="pa-stat-row">
                    <span class="pa-stat-label">Total label dicetak</span>
                    <span class="pa-stat-val"><?= count($all_barang) ?> label</span>
                </div>
                <div class="pa-stat-row">
                    <span class="pa-stat-label">Jumlah halaman</span>
                    <span class="pa-stat-val"><?= ceil(count($all_barang)/20) ?: 1 ?> halaman (20 label/hal)</span>
                </div>
                <div class="pa-stat-row">
                    <span class="pa-stat-label">Filter aktif</span>
                    <span class="pa-stat-val"><?= $filter_info_str ?: 'Tidak ada (semua barang)' ?></span>
                </div>
                <div class="pa-stat-row" style="border-bottom:none;padding-bottom:0">
                    <span class="pa-stat-label">Progres pembuatan QR</span>
                    <span class="pa-stat-val" id="pa-pct-lbl">Siap</span>
                </div>
                <div class="progress-wrap" id="pa-progress-wrap"><div class="progress-inner" id="pa-progress-bar"></div></div>
                <div class="progress-lbl" id="pa-progress-lbl">Membuat QR code...</div>
            </div>
        </div>
        <div class="modal-ft">
            <button type="button" class="modal-cancel" onclick="closeModal('print-all')">Batal</button>
            <button type="button" class="btn btn-teal" id="btn-do-print-all" onclick="doPrintAll()">
                <svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Cetak Semua Sekarang
            </button>
        </div>
    </div>
</div>

<!-- ═══════════════════════════════════════
     PRINT AREA — SINGLE (hidden on screen)
═══════════════════════════════════════ -->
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

<!-- ═══════════════════════════════════════
     PRINT AREA — ALL (diisi oleh JS)
═══════════════════════════════════════ -->
<div id="print-all-wrapper"></div>

<script>
// ── Sidebar ───────────────────────────────────────────────────
const sidebar      = document.getElementById('sidebar');
const mainWrapper  = document.getElementById('mainWrapper');
const hamburgerBtn = document.getElementById('hamburgerBtn');
const overlay      = document.getElementById('overlay');
function isMobile(){ return window.innerWidth <= 960; }
function openSidebar(){ sidebar.classList.add('open'); hamburgerBtn.classList.add('active'); if(!isMobile()) mainWrapper.classList.add('pushed'); else overlay.classList.add('show'); }
function closeSidebar(){ sidebar.classList.remove('open'); hamburgerBtn.classList.remove('active'); mainWrapper.classList.remove('pushed'); overlay.classList.remove('show'); }
function toggleSidebar(){ sidebar.classList.contains('open') ? closeSidebar() : openSidebar(); }
function closeMobileSidebar(){ closeSidebar(); }
window.addEventListener('resize', ()=>{ if(isMobile()) mainWrapper.classList.remove('pushed'); });

// ── Tab Switching ─────────────────────────────────────────────
function switchTab(tabId) {
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    const pane = document.getElementById('tab-' + tabId);
    const btn  = document.getElementById('tab-btn-' + tabId);
    if (pane) pane.classList.add('active');
    if (btn)  btn.classList.add('active');
    // Scroll tab button into view on mobile
    if (btn) btn.scrollIntoView({behavior:'smooth',block:'nearest',inline:'center'});
}
// Auto-activate correct tab on page load
(function(){
    const urlParams = new URLSearchParams(window.location.search);
    const hasEdit   = urlParams.has('edit');
    const hasAction = urlParams.get('action') === 'add';
    const tabParam  = urlParams.get('_tab');
    const hasKritis = urlParams.has('kritis_page');
    if (hasEdit || hasAction) {
        switchTab('tambah');
    } else if (hasKritis || tabParam === 'statistik') {
        switchTab('statistik');
    } else if (tabParam) {
        switchTab(tabParam);
    }
})();



// ── Format harga input (rupiah) ───────────────────────────────
const hargaInput = document.getElementById('hargaInput');
if (hargaInput) {
    hargaInput.addEventListener('input', function(){
        let raw = this.value.replace(/[^0-9]/g,'');
        this.value = raw ? parseInt(raw).toLocaleString('id-ID') : '0';
    });
    const formBarang = document.getElementById('formBarang');
    if (formBarang) {
        formBarang.addEventListener('submit', function(){
            hargaInput.value = hargaInput.value.replace(/[^0-9]/g,'') || '0';
        });
    }
}


// ── MODAL ─────────────────────────────────────────────────────
function openModal(t)  { document.getElementById('modal-'+t).classList.add('open'); }
function closeModal(t) { document.getElementById('modal-'+t).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(o => {
    o.addEventListener('click', e => { if(e.target === o) o.classList.remove('open'); });
});

// ── QR HELPERS ────────────────────────────────────────────────
function buildQrText(nama, kode, jenis, lokasi, stok) {
    return 'Nama Barang : ' + nama
         + '\nKode Barang : ' + kode
         + '\nJenis       : ' + (jenis||'-')
         + '\nLokasi      : ' + (lokasi||'-')
         + '\nStok        : ' + stok + ' unit';
}
function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}

// ═══════════════════════════════════════
// PRINT SINGLE
// ═══════════════════════════════════════
let _printData = {};

function openPrint(kode, nama, jenis, lokasi, stok) {
    _printData = { kode, nama, jenis, lokasi, stok };
    document.getElementById('preview-nama').textContent = nama;
    document.getElementById('preview-kode').textContent = kode;
    document.getElementById('preview-info').textContent = (jenis||'') + (lokasi ? ' · ' + lokasi : '');
    const c = document.getElementById('preview-qrcode');
    c.innerHTML = '';
    new QRCode(c, {
        text: buildQrText(nama, kode, jenis, lokasi, stok),
        width: 180, height: 180,
        colorDark: '#000000', colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });
    openModal('print');
}

function doPrintSingle() {
    const { kode, nama, jenis, lokasi, stok } = _printData;
    document.getElementById('ps-nama').textContent   = nama;
    document.getElementById('ps-lokasi').textContent = lokasi ? '📍 ' + lokasi : '';
    document.getElementById('ps-kode').textContent   = kode;
    const qrEl = document.getElementById('ps-qrcode');
    qrEl.innerHTML = '';
    new QRCode(qrEl, {
        text: buildQrText(nama, kode, jenis, lokasi, stok),
        width: 120,
        height: 120,
        colorDark: '#000000', colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
    });
    setTimeout(() => {
        document.getElementById('print-style-single').media = 'print';
        document.getElementById('print-style-all').media    = 'not all';
        setTimeout(() => {
            window.print();
            const restore = () => { document.getElementById('print-style-single').media = 'not all'; };
            window.addEventListener('afterprint', restore, { once: true });
            setTimeout(restore, 4000);
        }, 250);
    }, 600);
}

// ═══════════════════════════════════════
// PRINT ALL — A4, 4 kolom × 5 baris = 20 per halaman
// ═══════════════════════════════════════
const allBarangData = <?php echo json_encode(array_map(function($b){
    return [
        'kode'   => $b['kode_barang'],
        'nama'   => $b['nama_barang'],
        'jenis'  => $b['jenis'],
        'lokasi' => $b['lokasi'],
        'stok'   => (int)$b['stok']
    ];
}, $all_barang)); ?>;

const PRINT_DATE  = '<?php echo $print_date; ?>';
const FILTER_INFO = '<?php echo addslashes($filter_info_str); ?>';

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
                width: 120,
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
    const pctLbl   = document.getElementById('pa-pct-lbl');
    const progWrap = document.getElementById('pa-progress-wrap');
    const progBar  = document.getElementById('pa-progress-bar');
    const progLbl  = document.getElementById('pa-progress-lbl');

    btn.disabled = true;
    btn.innerHTML = '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width:14px;height:14px;animation:spin 1s linear infinite"><path d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" opacity=".25"/><path d="M21 12a9 9 0 01-9 9"/></svg> Membuat QR...';
    progWrap.style.display = 'block';
    progLbl.style.display  = 'block';
    pctLbl.textContent     = '0%';

    const wrapper = document.getElementById('print-all-wrapper');
    wrapper.innerHTML = '';

    const ITEMS_PER_PAGE = 16;
    const totalPages     = Math.ceil(allBarangData.length / ITEMS_PER_PAGE);
    let   globalIndex    = 0;

    for (let p = 0; p < totalPages; p++) {
        const page = document.createElement('div');
        page.className = 'pa-page';

        // Header tiap halaman
        const headerDiv = document.createElement('div');
        headerDiv.className = 'pa-header';
        headerDiv.innerHTML =
            '<h2>PT Nexora Teknologi Nusantara — IT Maintenance</h2>' +
            '<div>Label QR Code Inventaris Barang &nbsp;|&nbsp; Dicetak: ' + PRINT_DATE +
            (FILTER_INFO ? ' &nbsp;|&nbsp; Filter: ' + FILTER_INFO : '') + '</div>' +
            '<div>Halaman ' + (p + 1) + ' / ' + totalPages + '</div>';
        page.appendChild(headerDiv);

        const grid = document.createElement('div');
        grid.className = 'pa-grid';
        page.appendChild(grid);
        wrapper.appendChild(page);

        const pageItems = allBarangData.slice(p * ITEMS_PER_PAGE, (p + 1) * ITEMS_PER_PAGE);
        for (let i = 0; i < pageItems.length; i++) {
            await createCardToGrid(pageItems[i], globalIndex, grid);
            globalIndex++;
            const pct = Math.round((globalIndex / allBarangData.length) * 100);
            progBar.style.width = pct + '%';
            pctLbl.textContent  = pct + '%';
            progLbl.textContent = 'Membuat QR ' + globalIndex + ' / ' + allBarangData.length + '...';
        }
    }

    progLbl.textContent = 'Semua QR siap! Membuka dialog cetak...';
    pctLbl.textContent  = '100% ✓';
    await new Promise(r => setTimeout(r, 700));

    document.getElementById('print-style-all').media    = 'print';
    document.getElementById('print-style-single').media = 'not all';
    await new Promise(r => setTimeout(r, 200));
    window.print();

    function restoreAll() {
        document.getElementById('print-style-all').media = 'not all';
        btn.disabled = false;
        btn.innerHTML =
            '<svg fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width:14px;height:14px;"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>' +
            ' Cetak Semua Sekarang';
        progWrap.style.display = 'none';
        progLbl.style.display  = 'none';
        progBar.style.width    = '0%';
        pctLbl.textContent     = 'Siap';
    }
    window.addEventListener('afterprint', restoreAll, { once: true });
    setTimeout(restoreAll, 4000);
}
</script>

<script>
function tandaiDibaca() {
    fetch('superadmin_barang.php?mark_read=1', { method: 'GET' })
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
                if (badge) badge.style.display = 'none';
                setTimeout(() => document.getElementById('notif-panel').classList.remove('open'), 600);
            }
        })
        .catch(() => {
            setTimeout(() => document.getElementById('notif-panel').classList.remove('open'), 400);
        });
}
</script>

</body>
</html>