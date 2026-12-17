<?php
session_start();
if (!isset($_SESSION['username']) || $_SESSION['role'] != "Staff") {
    header("Location: login.php"); exit;
}
$conn = mysqli_connect("localhost","root","","pemeliharaan_monitoring");
$total_jadwal   = mysqli_num_rows(mysqli_query($conn,"SELECT id_jadwal FROM jadwal_maintenance"));
$total_barang   = mysqli_num_rows(mysqli_query($conn,"SELECT * FROM barang"));
$total_riwayat  = mysqli_num_rows(mysqli_query($conn,"SELECT id_jadwal FROM jadwal_maintenance WHERE status='selesai'"));
$total_mendekat = mysqli_num_rows(mysqli_query($conn,"SELECT id_jadwal FROM jadwal_maintenance WHERE status!='selesai' AND tanggal_maintenance BETWEEN CURDATE() AND DATE_ADD(CURDATE(),INTERVAL 7 DAY)"));
$riwayat  = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status='selesai' ORDER BY tanggal_maintenance DESC LIMIT 50");
$riwayat2 = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status='selesai' ORDER BY tanggal_maintenance DESC LIMIT 50");
$upcoming = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status!='selesai' ORDER BY tanggal_maintenance ASC LIMIT 6");
/* Barang: diurutkan A-Z nama_barang */
$barang_data = mysqli_query($conn,"SELECT * FROM barang ORDER BY nama_barang ASC");
/* Jadwal aktif (belum selesai): diurutkan A-Z nama_perangkat */
$jadwal_aktif = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status!='selesai' ORDER BY nama_perangkat ASC");
/* Jadwal selesai: diurutkan A-Z nama_perangkat */
$jadwal_selesai = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status='selesai' ORDER BY nama_perangkat ASC");
$foto_base = (isset($_SERVER['HTTPS'])&&$_SERVER['HTTPS']==='on'?'https':'http').'://'.$_SERVER['HTTP_HOST'].'/pemeliharaan_monitoring/uploads/foto_service/';
$uname    = htmlspecialchars($_SESSION['username']);
$initials = strtoupper(substr($_SESSION['username'],0,2));
$pct_selesai  = $total_jadwal>0 ? round(($total_riwayat/$total_jadwal)*100) : 0;
$pct_mendekat = $total_jadwal>0 ? round(($total_mendekat/$total_jadwal)*100) : 0;
$pct_belum    = $total_jadwal>0 ? round((($total_jadwal-$total_riwayat)/$total_jadwal)*100) : 0;

/* Siapkan array barang & jadwal untuk JS */
$barang_arr = [];
while($b=mysqli_fetch_assoc($barang_data)) $barang_arr[] = $b;
$jadwal_aktif_arr = [];
while($j=mysqli_fetch_assoc($jadwal_aktif)) $jadwal_aktif_arr[] = $j;
$jadwal_selesai_arr = [];
while($j=mysqli_fetch_assoc($jadwal_selesai)) $jadwal_selesai_arr[] = $j;

/* Hitung alert barang */
$total_kosong  = 0;
$total_restock = 0;
foreach($barang_arr as $b){
    $s = (int)($b['stok'] ?? 0);
    if($s === 0) $total_kosong++;
    elseif($s <= 1) $total_restock++;
}
$barang_alert = $total_kosong + $total_restock;
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>Pemeliharaan dan Monitoring — Staff Portal</title>
<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800;900&family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js"></script>



<style>
/* ── BARCODE / QR MODAL (screen only) ── */
.barcode-modal-overlay {
  display:none; position:fixed; inset:0; z-index:600;
  background:rgba(5,10,20,0.82); backdrop-filter:blur(10px);
  align-items:center; justify-content:center; padding:20px;
}
.barcode-modal-overlay.open { display:flex; animation:qrFadeIn 0.2s ease; }
@keyframes qrFadeIn { from{opacity:0;transform:scale(0.95)} to{opacity:1;transform:scale(1)} }
.barcode-modal {
  background:#fff; border-radius:24px; width:100%; max-width:460px;
  max-height:90vh; overflow-y:auto;
  box-shadow:0 40px 80px rgba(0,0,0,0.5);
  animation:modalSlideUp 0.3s cubic-bezier(.34,1.56,.64,1);
}
@keyframes modalSlideUp { from{opacity:0;transform:translateY(30px) scale(0.97)} to{opacity:1;transform:translateY(0) scale(1)} }
.bm-header {
  display:flex; align-items:flex-start; justify-content:space-between;
  padding:22px 24px 16px; border-bottom:1px solid #e2e8f0; gap:12px;
}
.bm-title { font-family:'Manrope',sans-serif; font-size:17px; font-weight:900; color:#0c1526; }
.bm-sub   { font-size:12px; color:#8898b0; margin-top:3px; }
.bm-close {
  width:34px; height:34px; border-radius:10px; border:1px solid #e2e8f0;
  background:#f8fafc; color:#64748b; display:flex; align-items:center;
  justify-content:center; cursor:pointer; font-size:18px; flex-shrink:0;
  transition:all 0.15s;
}
.bm-close:hover { background:#fee2e2; color:#be123c; border-color:#fecdd3; }
.bm-body { padding:24px; display:flex; flex-direction:column; gap:20px; }
.bm-barcode-wrap {
  display:flex; flex-direction:column; align-items:center; gap:12px;
  background:#f8fafc; border:1px solid #e2e8f0; border-radius:16px; padding:24px 20px;
}
#bm-qr-canvas { display:flex; justify-content:center; align-items:center; min-height:180px; }
#bm-qr-canvas img,#bm-qr-canvas canvas { border-radius:8px; border:4px solid white; box-shadow:0 2px 12px rgba(0,0,0,0.12); }
.bm-qr-labels { display:flex; flex-direction:column; align-items:center; gap:4px; }
.bm-qr-label {
  font-family:'DM Mono',monospace; font-size:12px; font-weight:600;
  color:#475569; background:#e2e8f0; border-radius:6px; padding:3px 12px; letter-spacing:0.07em;
}
.bm-qr-scan-hint {
  display:inline-flex; align-items:center; gap:6px;
  font-size:11px; font-weight:700; color:#059669;
  background:#f0fdf4; border:1px solid #86efac; border-radius:100px; padding:5px 14px;
}
.bm-qr-scan-hint svg { width:12px; height:12px; }
.bm-info { display:flex; flex-direction:column; gap:0; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden; }
.bm-info-row {
  display:flex; align-items:center; justify-content:space-between;
  padding:10px 14px; font-size:13px; border-bottom:1px solid #f1f5f9; gap:12px;
}
.bm-info-row:last-child { border-bottom:none; }
.bm-info-label { color:#8898b0; font-weight:600; flex-shrink:0; }
.bm-info-val   { color:#0c1526; font-weight:700; text-align:right; }
.bm-stok-badge {
  display:inline-flex; align-items:center; gap:5px;
  font-size:11px; font-weight:800; padding:4px 11px; border-radius:100px;
  text-transform:uppercase; letter-spacing:0.04em;
}
.bm-stok-badge.a { background:#f0fdf4; color:#166534; border:1px solid #bbf7d0; }
.bm-stok-badge.p { background:#fffbeb; color:#92400e; border:1px solid #fde68a; }
.bm-stok-badge.r { background:#fff1f2; color:#9f1239; border:1px solid #fecdd3; }
.bm-actions { display:flex; gap:10px; }
.bm-btn {
  flex:1; display:flex; align-items:center; justify-content:center; gap:8px;
  padding:11px 18px; border-radius:12px; border:none; cursor:pointer;
  font-family:'Manrope',sans-serif; font-size:13px; font-weight:800; transition:all 0.2s;
}
.bm-btn-print {
  background:linear-gradient(135deg,#1650dc,#4a80f5); color:white;
  box-shadow:0 4px 14px rgba(22,80,220,0.35);
}
.bm-btn-print:hover { transform:translateY(-2px); box-shadow:0 8px 22px rgba(22,80,220,0.5); }
.bm-btn-print svg { width:15px; height:15px; }
.bm-btn-all {
  width:100%; display:flex; align-items:center; justify-content:center; gap:8px;
  padding:11px 18px; border-radius:12px; border:1px solid #e2e8f0; cursor:pointer;
  background:#f8fafc; color:#475569;
  font-family:'Manrope',sans-serif; font-size:13px; font-weight:800;
  transition:all 0.2s; margin-top:2px;
}
.bm-btn-all:hover { background:#f1f5f9; border-color:#cbd5e1; }
.bm-btn-all svg { width:14px; height:14px; }

/* Print button on card */
.bc-print-btn {
  display:flex; align-items:center; justify-content:center; gap:6px;
  margin-top:12px; width:100%; padding:8px; border-radius:10px;
  border:1px solid #c7d2fe; background:linear-gradient(135deg,#ede9fe,#ddd6fe);
  color:#5b21b6; font-family:'Manrope',sans-serif; font-size:11.5px; font-weight:800;
  cursor:pointer; transition:all 0.18s;
}
.bc-print-btn:hover { background:linear-gradient(135deg,#ddd6fe,#c4b5fd); transform:translateY(-1px); box-shadow:0 4px 12px rgba(91,33,182,0.2); }
.bc-print-btn svg { width:13px; height:13px; }

/* Scan button di navbar/header section */
.scan-top-btn{
  display:inline-flex;align-items:center;gap:8px;
  background:linear-gradient(135deg,#059669,#34d399);color:white;
  font-size:11.5px;font-weight:800;padding:8px 16px;border-radius:100px;
  border:none;cursor:pointer;transition:all 0.2s;letter-spacing:0.03em;
  box-shadow:0 4px 14px rgba(5,150,105,0.3);
}
.scan-top-btn:hover{transform:translateY(-2px);box-shadow:0 8px 22px rgba(5,150,105,0.45)}
.scan-top-btn svg{width:14px;height:14px}

*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#eef1f6;--surface:#fff;--border:#e2e8f0;
  --t1:#0c1526;--t2:#334155;--t3:#8898b0;
  --navy:#060f1e;
  --blue:#1650dc;--blue2:#4a80f5;
  --teal:#00c9a0;--amber:#f59e0b;--violet:#7c3aed;--rose:#f43f5e;
  --nav-h:64px;--r:18px;--r-sm:10px;
}
html{scroll-behavior:smooth}
body{font-family:'DM Sans',sans-serif;background:var(--bg);color:var(--t1);overflow-x:hidden}

/* ─── NAV ─── */
.nav{
  position:fixed;top:0;left:0;right:0;height:var(--nav-h);z-index:200;
  background:rgba(5,12,25,0.97);backdrop-filter:blur(20px);
  border-bottom:1px solid rgba(255,255,255,0.06);
  display:flex;align-items:center;justify-content:space-between;padding:0 32px;
  transition:box-shadow 0.3s;
}
.nav.scrolled{box-shadow:0 4px 40px rgba(0,0,0,0.55)}
.nav-left{display:flex;align-items:center;gap:14px}
.nav-logo{height:100px;width:auto;object-fit:contain}
.nav-sep{width:1px;height:22px;background:rgba(255,255,255,0.1)}
.nav-brand{font-family:'Manrope',sans-serif;font-size:13px;font-weight:800;color:#fff;line-height:1.25}
.nav-brand small{display:block;font-size:9.5px;font-weight:500;color:rgba(255,255,255,0.28);letter-spacing:0.1em;text-transform:uppercase}
.nav-links{display:flex;align-items:center;gap:2px}
.nl{display:flex;align-items:center;gap:8px;padding:8px 14px;border-radius:9px;
  color:rgba(255,255,255,0.42);font-size:13px;font-weight:600;
  background:none;border:none;cursor:pointer;transition:all 0.15s;position:relative}
.nl svg{width:15px;height:15px;flex-shrink:0}
.nl:hover{background:rgba(255,255,255,0.07);color:rgba(255,255,255,0.88)}
.nl.active{background:rgba(74,128,245,0.15);color:#7ab0ff;border:1px solid rgba(74,128,245,0.25)}
.nl-dot{position:absolute;top:7px;right:7px;width:5px;height:5px;border-radius:50%;background:#f59e0b;animation:pdot 2s infinite}
@keyframes pdot{0%,100%{opacity:1;transform:scale(1)}50%{opacity:0.4;transform:scale(1.6)}}
.nav-right{display:flex;align-items:center;gap:12px}
.ltime{font-size:12px;color:rgba(255,255,255,0.32);font-weight:600;font-variant-numeric:tabular-nums;letter-spacing:0.02em}
.uchip{display:flex;align-items:center;gap:9px;background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.09);border-radius:100px;padding:5px 14px 5px 5px}
.uav{width:32px;height:32px;border-radius:50%;background:linear-gradient(135deg,#f59e0b,#ef4444);display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:900;color:white}
.uname{font-size:12.5px;font-weight:700;color:rgba(255,255,255,0.9)}
.urole{font-size:10px;color:#fbbf24;font-weight:600}
.nlogout{display:flex;align-items:center;gap:6px;padding:7px 14px;border-radius:9px;background:rgba(244,63,94,0.1);color:#fda4af;font-size:12px;font-weight:700;border:1px solid rgba(244,63,94,0.18);text-decoration:none;transition:all 0.15s}
.nlogout:hover{background:rgba(244,63,94,0.2);color:#fecdd3}
.nlogout svg{width:13px;height:13px}


/* ─── WRAP ─── */
.wrap{position:relative;z-index:1;padding-top:var(--nav-h)}
.iban{display:flex;align-items:center;gap:10px;background:#fefce8;border-bottom:1px solid #fde68a;padding:10px 40px;font-size:12.5px;color:#92400e;font-weight:600}
.iban svg{width:14px;height:14px;color:#d97706;flex-shrink:0}

/* ═══════════════════════════════════
   HERO
═══════════════════════════════════ */
.hero{
  position:relative;overflow:hidden;
  background:linear-gradient(155deg,#050d1c 0%,#091628 45%,#0a0f22 75%,#0e0820 100%);
  min-height:640px;
  display:grid;
  grid-template-columns:1fr 520px;
  align-items:center;
  gap:0;
  padding:80px 64px 80px 64px;
}
.hero-grid{
  position:absolute;inset:0;pointer-events:none;z-index:0;
  background-image:
    linear-gradient(rgba(74,128,245,0.06) 1px,transparent 1px),
    linear-gradient(90deg,rgba(74,128,245,0.06) 1px,transparent 1px);
  background-size:56px 56px;
  mask-image:radial-gradient(ellipse 90% 90% at 50% 50%,black 20%,transparent 85%);
  animation:gridMove 18s linear infinite;
}
@keyframes gridMove{from{background-position:0 0}to{background-position:56px 56px}}
.gorb{position:absolute;border-radius:50%;pointer-events:none;filter:blur(90px);z-index:0}
.gorb-1{width:520px;height:520px;top:-160px;left:-80px;background:radial-gradient(circle,rgba(22,80,220,0.22),transparent 70%);animation:orbF 11s ease-in-out infinite}
.gorb-2{width:400px;height:400px;bottom:-80px;right:300px;background:radial-gradient(circle,rgba(0,201,160,0.14),transparent 70%);animation:orbF 14s ease-in-out infinite reverse}
.gorb-3{width:320px;height:320px;top:25%;right:120px;background:radial-gradient(circle,rgba(124,58,237,0.1),transparent 70%);animation:orbF 9s ease-in-out infinite 1.5s}
@keyframes orbF{0%,100%{transform:scale(1) translateY(0)}50%{transform:scale(1.12) translateY(-18px)}}
.hpts{position:absolute;inset:0;pointer-events:none;z-index:0;overflow:hidden}
.hp{position:absolute;border-radius:50%;animation:hpF linear infinite}
@keyframes hpF{0%{transform:translateY(0) scale(1);opacity:0}8%{opacity:1}92%{opacity:1}100%{transform:translateY(-110vh) scale(0.4);opacity:0}}
#hglobe{
  position:absolute;right:40px;top:50%;transform:translateY(-50%);
  width:560px;height:560px;opacity:0.12;pointer-events:none;z-index:1;
}
.hero-l{position:relative;z-index:2}
.live-pill{
  display:inline-flex;align-items:center;gap:9px;
  background:rgba(0,201,160,0.08);border:1px solid rgba(0,201,160,0.22);
  border-radius:100px;padding:6px 16px 6px 9px;margin-bottom:30px;
}
.lp-dot{width:7px;height:7px;border-radius:50%;background:#00c9a0;box-shadow:0 0 0 0 rgba(0,201,160,0.5);animation:liveping 1.5s ease-out infinite}
@keyframes liveping{0%{box-shadow:0 0 0 0 rgba(0,201,160,0.5)}70%{box-shadow:0 0 0 9px rgba(0,201,160,0)}100%{box-shadow:0 0 0 0 rgba(0,201,160,0)}}
.lp-text{font-family:'DM Mono',monospace;font-size:10.5px;font-weight:500;letter-spacing:0.09em;text-transform:uppercase;color:#5eead4}
.hero-title{
  font-family:'Manrope',sans-serif;
  font-size:66px;font-weight:900;line-height:1.0;
  letter-spacing:-0.035em;color:#fff;margin-bottom:10px;
}
.hero-title .hl{
  display:block;
  background:linear-gradient(110deg,#5b9fff 0%,#00c9a0 45%,#a78bfa 90%);
  background-size:250% 100%;
  -webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text;
  animation:hltg 6s ease infinite;
}
@keyframes hltg{0%,100%{background-position:0% 50%}50%{background-position:100% 50%}}
.hero-eyebrow{
  font-family:'DM Mono',monospace;font-size:10px;color:rgba(255,255,255,0.18);
  letter-spacing:0.14em;text-transform:uppercase;margin-top:8px;
}
.hero-desc{
  font-size:16px;line-height:1.9;color:rgba(255,255,255,0.42);
  margin:26px 0 36px;max-width:460px;font-weight:400;
}
.hctas{display:flex;gap:13px;flex-wrap:wrap;margin-bottom:44px}
.hbtn{
  display:inline-flex;align-items:center;gap:9px;
  padding:13px 24px;border-radius:12px;
  font-family:'Manrope',sans-serif;font-size:14px;font-weight:700;
  text-decoration:none;cursor:pointer;border:none;transition:all 0.22s;
}
.hbtn-p{
  background:linear-gradient(135deg,#1650dc,#4a80f5);color:white;
  box-shadow:0 8px 24px rgba(22,80,220,0.45);
}
.hbtn-p:hover{transform:translateY(-3px);box-shadow:0 14px 36px rgba(22,80,220,0.65)}
.hbtn-s{
  background:rgba(255,255,255,0.05);color:rgba(255,255,255,0.72);
  border:1px solid rgba(255,255,255,0.12);
}
.hbtn-s:hover{background:rgba(255,255,255,0.1);color:#fff}
.hbtn svg{width:16px;height:16px}
.stat-strip{
  display:grid;grid-template-columns:repeat(4,1fr);
  border:1px solid rgba(255,255,255,0.07);border-radius:16px;
  background:rgba(255,255,255,0.03);backdrop-filter:blur(10px);overflow:hidden;
  max-width:480px;
}
.ssi{padding:18px 14px;text-align:center;position:relative;transition:background 0.2s}
.ssi:not(:last-child)::after{content:'';position:absolute;right:0;top:22%;bottom:22%;width:1px;background:rgba(255,255,255,0.06)}
.ssi:hover{background:rgba(255,255,255,0.05)}
.ssi-n{font-family:'Manrope',sans-serif;font-size:28px;font-weight:900;line-height:1;margin-bottom:4px;letter-spacing:-0.02em}
.ssi-n.c1{background:linear-gradient(135deg,#5b9fff,#93c5fd);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
.ssi-n.c2{background:linear-gradient(135deg,#00c9a0,#6ee7b7);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
.ssi-n.c3{background:linear-gradient(135deg,#f59e0b,#fcd34d);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
.ssi-n.c4{background:linear-gradient(135deg,#a78bfa,#ddd6fe);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
.ssi-l{font-size:10px;font-weight:600;letter-spacing:0.08em;text-transform:uppercase;color:rgba(255,255,255,0.28)}
.hero-r{position:relative;z-index:2;display:flex;justify-content:flex-end;align-items:center}
.dash-wrap{position:relative;width:430px}
.dm{
  border-radius:20px;overflow:hidden;
  background:rgba(255,255,255,0.04);border:1px solid rgba(255,255,255,0.1);
  backdrop-filter:blur(18px);
  box-shadow:0 40px 80px rgba(0,0,0,0.6),0 0 0 1px rgba(255,255,255,0.04) inset;
  animation:dmfloat 6s ease-in-out infinite;
}
@keyframes dmfloat{0%,100%{transform:translateY(0)}50%{transform:translateY(-11px)}}
.dm-top{
  display:flex;align-items:center;justify-content:space-between;
  padding:13px 16px;background:rgba(6,15,30,0.7);border-bottom:1px solid rgba(255,255,255,0.06);
}
.dm-dots{display:flex;gap:6px}
.dm-dot{width:9px;height:9px;border-radius:50%}
.dm-dot.r{background:#ff5f57}.dm-dot.y{background:#febc2e}.dm-dot.g{background:#28c840}
.dm-ttl{font-family:'DM Mono',monospace;font-size:9px;color:rgba(255,255,255,0.22);letter-spacing:0.12em;text-transform:uppercase}
.dm-online{display:flex;align-items:center;gap:5px;font-size:9px;font-weight:700;color:#00c9a0}
.dm-od{width:5px;height:5px;border-radius:50%;background:#00c9a0;animation:pdot 1.5s infinite}
.dm-body{padding:14px;display:grid;grid-template-columns:1fr 1fr;gap:9px}
.dmc{border-radius:11px;padding:12px;position:relative;overflow:hidden}
.dmc.bl{background:linear-gradient(135deg,rgba(22,80,220,0.3),rgba(74,128,245,0.12));border:1px solid rgba(74,128,245,0.2)}
.dmc.gr{background:linear-gradient(135deg,rgba(0,160,120,0.3),rgba(0,201,160,0.12));border:1px solid rgba(0,201,160,0.2)}
.dmc.am{background:linear-gradient(135deg,rgba(200,100,0,0.3),rgba(245,158,11,0.12));border:1px solid rgba(245,158,11,0.2)}
.dmc.vi{background:linear-gradient(135deg,rgba(100,30,200,0.3),rgba(167,139,250,0.12));border:1px solid rgba(167,139,250,0.2)}
.dmc-l{font-size:8.5px;font-weight:700;color:rgba(255,255,255,0.28);text-transform:uppercase;letter-spacing:0.08em;margin-bottom:4px}
.dmc-n{font-family:'Manrope',sans-serif;font-size:28px;font-weight:900;line-height:1;letter-spacing:-0.02em;margin-bottom:2px}
.dmc.bl .dmc-n{color:#93c5fd} .dmc.gr .dmc-n{color:#6ee7b7} .dmc.am .dmc-n{color:#fcd34d} .dmc.vi .dmc-n{color:#c4b5fd}
.dmc-s{font-size:8px;color:rgba(255,255,255,0.2)}
.dmc-bars{display:flex;align-items:flex-end;gap:3px;height:22px;margin-top:7px}
.dmc-bar{border-radius:2px;flex:1}
.dmc.bl .dmc-bar{background:rgba(147,197,253,0.35)} .dmc.gr .dmc-bar{background:rgba(110,231,183,0.35)}
.dmc.am .dmc-bar{background:rgba(252,211,77,0.35)} .dmc.vi .dmc-bar{background:rgba(196,181,253,0.35)}
.dmc-upcoming{grid-column:1/-1;border-radius:11px;padding:11px 13px;background:rgba(255,255,255,0.03);border:1px solid rgba(255,255,255,0.06)}
.dmc-up-hdr{display:flex;align-items:center;justify-content:space-between;margin-bottom:8px}
.dmc-up-t{font-size:9px;font-weight:700;color:rgba(255,255,255,0.25);text-transform:uppercase;letter-spacing:0.08em}
.dmc-up-dot{width:5px;height:5px;border-radius:50%;background:#f59e0b;animation:pdot 2s infinite}
.dmc-urow{display:flex;align-items:center;gap:8px;padding:5px 0;border-bottom:1px solid rgba(255,255,255,0.04)}
.dmc-urow:last-child{border-bottom:none}
.dmc-urow-em{font-size:13px;flex-shrink:0}
.dmc-urow-n{font-size:9.5px;color:rgba(255,255,255,0.48);flex:1;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.dmc-urow-t{font-size:8px;font-weight:700;padding:2px 7px;border-radius:4px;flex-shrink:0}
.dmc-urow-t.ov{background:rgba(244,63,94,0.2);color:#fda4af}
.dmc-urow-t.so{background:rgba(245,158,11,0.2);color:#fcd34d}
.dmc-urow-t.la{background:rgba(74,128,245,0.2);color:#93c5fd}
.dm-badge{position:absolute;pointer-events:none;border-radius:12px;padding:9px 14px;box-shadow:0 10px 30px rgba(0,0,0,0.4)}
.dm-badge-tr{
  top:-12px;right:-16px;
  background:linear-gradient(135deg,#009e78,#00c9a0);
  animation:bf1 5s ease-in-out infinite;
}
@keyframes bf1{0%,100%{transform:translateY(0) rotate(2deg)}50%{transform:translateY(-10px) rotate(0deg)}}
.dm-badge-tr .bv{font-family:'Manrope',sans-serif;font-size:20px;font-weight:900;color:white;line-height:1}
.dm-badge-tr .bl{font-size:8px;color:rgba(255,255,255,0.65);text-transform:uppercase;letter-spacing:0.06em;font-weight:700;margin-top:2px}
.dm-badge-bl{
  bottom:16px;left:-18px;
  background:rgba(6,15,30,0.94);border:1px solid rgba(74,128,245,0.3);
  display:flex;align-items:center;gap:8px;
  animation:bf2 6.5s ease-in-out infinite;
}
@keyframes bf2{0%,100%{transform:translateY(0)}50%{transform:translateY(8px)}}
.dm-badge-bl .bd{width:8px;height:8px;border-radius:50%;background:#4a80f5;animation:pdot 2s infinite;flex-shrink:0}
.dm-badge-bl .bt{font-size:10px;font-weight:700;color:rgba(255,255,255,0.8)}
.dm-badge-bl .bs{font-size:8px;color:rgba(255,255,255,0.3);margin-top:1px}

/* ═══════════════════════════════════
   SECTION COMMONS
═══════════════════════════════════ */
.sec{padding:56px 56px}
.sec-hdr{margin-bottom:34px}
.sec-label{display:flex;align-items:center;gap:8px;margin-bottom:8px}
.sec-label-bar{width:3px;height:16px;border-radius:2px;flex-shrink:0}
.sec-label-txt{font-family:'DM Mono',monospace;font-size:10px;font-weight:500;letter-spacing:0.12em;text-transform:uppercase;color:var(--t3)}
.sec-title{font-family:'Manrope',sans-serif;font-size:30px;font-weight:800;color:var(--t1);letter-spacing:-0.025em;margin-bottom:5px}
.sec-sub{font-size:14px;color:var(--t3);font-weight:400}

/* ═══════════════════════════════════
   STAT CARDS BENTO
═══════════════════════════════════ */
.stats-bento{display:grid;grid-template-columns:repeat(4,1fr);gap:16px}
.sc{
  border-radius:20px;padding:28px 26px 22px;position:relative;overflow:hidden;
  cursor:pointer;text-decoration:none;display:block;
  transition:transform 0.3s cubic-bezier(.34,1.56,.64,1),box-shadow 0.28s;
}
.sc:hover{transform:translateY(-7px)}
.sc-1{background:linear-gradient(148deg,#102465 0%,#1a3e8c 55%,#2563eb 100%);box-shadow:0 10px 36px rgba(37,99,235,0.35)}
.sc-2{background:linear-gradient(148deg,#054034 0%,#065f48 55%,#059669 100%);box-shadow:0 10px 36px rgba(5,150,105,0.33)}
.sc-3{background:linear-gradient(148deg,#1e1b4b 0%,#3730a3 55%,#6d28d9 100%);box-shadow:0 10px 36px rgba(109,40,217,0.33)}
.sc-4{background:linear-gradient(148deg,#431407 0%,#9a3412 55%,#ea580c 100%);box-shadow:0 10px 36px rgba(234,88,12,0.3)}
.sc::before{content:'';position:absolute;inset:0;background-image:url("data:image/svg+xml,%3Csvg viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.75' numOctaves='4' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.04'/%3E%3C/svg%3E");opacity:0.6;pointer-events:none}
.sc-gc{position:absolute;border-radius:50%;pointer-events:none}
.sc-gc1{width:200px;height:200px;top:-50px;right:-50px;background:rgba(255,255,255,0.08);animation:gcpulse 4.5s ease-in-out infinite}
.sc-gc2{width:140px;height:140px;bottom:-40px;left:-20px;background:rgba(255,255,255,0.05)}
@keyframes gcpulse{0%,100%{transform:scale(1)}50%{transform:scale(1.12)}}
.sc-spark{position:absolute;bottom:0;left:0;right:0;height:52px;opacity:0.18;pointer-events:none;z-index:0}
.sc-icon{width:48px;height:48px;border-radius:14px;background:rgba(255,255,255,0.16);display:flex;align-items:center;justify-content:center;margin-bottom:18px;position:relative;z-index:1;box-shadow:0 4px 12px rgba(0,0,0,0.2)}
.sc-icon svg{width:23px;height:23px;color:white}
.sc-lbl{font-size:10.5px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;color:rgba(255,255,255,0.5);margin-bottom:4px;position:relative;z-index:1}
.sc-num{font-family:'Manrope',sans-serif;font-size:54px;font-weight:900;color:#fff;line-height:1;letter-spacing:-0.04em;position:relative;z-index:1;margin-bottom:4px;text-shadow:0 2px 20px rgba(0,0,0,0.3)}
.sc-desc{font-size:12.5px;color:rgba(255,255,255,0.38);position:relative;z-index:1}
.sc-arrow{position:absolute;bottom:18px;right:18px;z-index:2;width:34px;height:34px;border-radius:50%;background:rgba(255,255,255,0.14);border:1px solid rgba(255,255,255,0.2);display:flex;align-items:center;justify-content:center;opacity:0;transform:scale(0.8);transition:all 0.2s}
.sc-arrow svg{width:15px;height:15px;color:white}
.sc:hover .sc-arrow{opacity:1;transform:scale(1)}

/* ── PROGRESS RINGS ── */
.progress-row{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:18px}
.prog-card{background:var(--surface);border:1px solid var(--border);border-radius:20px;padding:24px;position:relative;overflow:hidden;transition:box-shadow 0.2s,transform 0.2s}
.prog-card:hover{box-shadow:0 8px 28px rgba(0,0,0,0.08);transform:translateY(-2px)}
.prog-card::before{content:'';position:absolute;top:0;left:0;right:0;height:3px}
.prog-card.p1::before{background:linear-gradient(90deg,#059669,#34d399)}
.prog-card.p2::before{background:linear-gradient(90deg,#d97706,#fcd34d)}
.prog-card.p3::before{background:linear-gradient(90deg,#dc2626,#fca5a5)}
.prog-top{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:16px}
.prog-info .prog-title{font-family:'Manrope',sans-serif;font-size:14.5px;font-weight:800;color:var(--t1);margin-bottom:3px}
.prog-info .prog-sub{font-size:12px;color:var(--t3)}
.prog-pct{font-family:'Manrope',sans-serif;font-size:34px;font-weight:900;letter-spacing:-0.03em;line-height:1}
.prog-card.p1 .prog-pct{color:#059669} .prog-card.p2 .prog-pct{color:#d97706} .prog-card.p3 .prog-pct{color:#dc2626}
.prog-ring-row{display:flex;align-items:center;gap:16px}
.prog-ring-row svg{width:58px;height:58px;flex-shrink:0}
.prog-ring-track{fill:none;stroke:#f1f5f9;stroke-width:6}
.prog-ring-fill{fill:none;stroke-width:6;stroke-linecap:round;transform:rotate(-90deg);transform-origin:50% 50%;stroke-dasharray:138.2;stroke-dashoffset:138.2;transition:stroke-dashoffset 1.6s cubic-bezier(.22,1,.36,1) 0.3s}
.prog-card.p1 .prog-ring-fill{stroke:url(#rg1)} .prog-card.p2 .prog-ring-fill{stroke:url(#rg2)} .prog-card.p3 .prog-ring-fill{stroke:url(#rg3)}
.prog-bar-wrap{flex:1}
.prog-bar-lbl{font-size:11.5px;color:var(--t3);margin-bottom:7px}
.pbg{height:7px;border-radius:100px;background:#f1f5f9;overflow:hidden;margin-bottom:7px}
.pbar{height:100%;border-radius:100px;width:0;transition:width 1.5s cubic-bezier(.22,1,.36,1)}
.prog-note{font-size:11px;color:var(--t3)}

.sdiv{height:1px;background:linear-gradient(90deg,transparent,var(--border) 30%,var(--border) 70%,transparent);margin:0 56px}

/* ── SEARCH BAR ── */
.search-box{
  display:flex;align-items:center;gap:10px;
  background:var(--surface);border:1px solid var(--border);border-radius:12px;
  padding:10px 16px;margin-bottom:16px;max-width:400px;
  transition:border-color 0.15s,box-shadow 0.15s;
}
.search-box:focus-within{border-color:#4a80f5;box-shadow:0 0 0 3px rgba(74,128,245,0.12)}
.search-box svg{width:16px;height:16px;color:var(--t3);flex-shrink:0}
.search-box input{border:none;outline:none;font-size:13.5px;color:var(--t1);background:transparent;flex:1;font-family:'DM Sans',sans-serif}
.search-box input::placeholder{color:var(--t3)}

/* ── CARD ── */
.card{background:var(--surface);border:1px solid var(--border);border-radius:20px;overflow:hidden}
.card-h{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;border-bottom:1px solid var(--border);gap:12px}
.card-t{font-family:'Manrope',sans-serif;font-size:15px;font-weight:800;color:var(--t1);letter-spacing:-0.01em}
.card-s{font-size:12px;color:var(--t3);margin-top:3px}
.rotag{display:inline-flex;align-items:center;gap:5px;background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;font-size:10px;font-weight:700;padding:4px 10px;border-radius:100px;letter-spacing:0.04em;text-transform:uppercase;flex-shrink:0}
.rotag svg{width:11px;height:11px}

/* ── ALERT BUTTON (header barang) ── */
.alert-btn{
  display:inline-flex;align-items:center;gap:8px;
  background:linear-gradient(135deg,#fff1f2,#ffe4e6);
  border:1px solid #fecdd3;color:#be123c;
  font-size:11px;font-weight:800;padding:7px 14px;border-radius:100px;
  cursor:pointer;transition:all 0.2s;letter-spacing:0.03em;
  position:relative;
}
.alert-btn:hover{background:linear-gradient(135deg,#ffe4e6,#fecdd3);box-shadow:0 4px 14px rgba(190,18,60,0.22);transform:translateY(-1px)}
.alert-btn svg{width:13px;height:13px}
.alert-btn .abadge{
  position:absolute;top:-7px;right:-7px;
  width:19px;height:19px;border-radius:50%;
  background:#be123c;color:white;font-size:9px;font-weight:900;
  display:flex;align-items:center;justify-content:center;
  border:2px solid #fff;
  animation:alertpop 1.6s ease-in-out infinite;
}
@keyframes alertpop{0%,100%{transform:scale(1)}50%{transform:scale(1.2)}}

/* TABLE */
.twrap{overflow-x:auto}
table{width:100%;border-collapse:collapse}
thead th{background:#fafbfd;padding:11px 16px;text-align:left;font-size:10.5px;font-weight:800;letter-spacing:0.07em;text-transform:uppercase;color:var(--t3);border-bottom:1px solid var(--border);white-space:nowrap}
tbody tr{border-bottom:1px solid #f1f5f9;transition:background 0.12s}
tbody tr:last-child{border-bottom:none}
tbody tr:hover{background:#f8faff}
tbody td{padding:12px 16px;font-size:13px;color:var(--t1);vertical-align:middle}
.nb{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:8px;background:var(--bg);font-size:11px;font-weight:800;color:var(--t3)}
.dr{display:flex;align-items:center;gap:9px}
.dd{width:8px;height:8px;border-radius:50%;background:#10b981;flex-shrink:0}
.dn{font-size:13px;font-weight:600}
.ltag{display:inline-flex;align-items:center;gap:4px;font-size:11px;background:#f0f9ff;color:#0369a1;padding:3px 9px;border-radius:100px;border:1px solid #bae6fd;font-weight:600}
.ltag svg{width:10px;height:10px}
.jtag{display:inline-block;font-size:11px;padding:3px 9px;border-radius:6px;font-weight:600}
.jtag.k{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}
.jtag.p{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.jtag.d{background:#f8fafc;color:#475569;border:1px solid #e2e8f0}

/* ── STATUS TAGS ── */
.stag{display:inline-flex;align-items:center;gap:5px;font-size:11.5px;font-weight:700;padding:5px 10px;border-radius:100px}
.stag.s  {background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.stag.b  {background:#fff7ed;color:#9a3412;border:1px solid #fed7aa}
.stag.pr {background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe}
.stag.tj {background:#f0f9ff;color:#0369a1;border:1px solid #bae6fd}
.stag.dt {background:#fdf4ff;color:#7e22ce;border:1px solid #e9d5ff}
.sdot{width:6px;height:6px;border-radius:50%}
.sdot.s  {background:#16a34a}
.sdot.b  {background:#ea580c}
.sdot.pr {background:#2563eb}
.sdot.tj {background:#0369a1}
.sdot.dt {background:#7e22ce}

.thumb{width:42px;height:42px;border-radius:9px;object-fit:cover;cursor:pointer;border:1px solid var(--border);transition:transform 0.15s;display:block}
.thumb:hover{transform:scale(1.1);box-shadow:0 4px 12px rgba(0,0,0,0.15)}
.ttd{max-height:34px;max-width:72px;border-radius:7px;border:1px solid var(--border);background:#fff;cursor:pointer;display:block;transition:transform 0.15s}
.ttd:hover{transform:scale(1.06)}
.ec{font-size:12px;color:var(--t3)}

/* ── SELESAI DIVIDER ── */
.selesai-divider{
  display:flex;align-items:center;gap:16px;
  padding:20px 22px 14px;
  border-top:2px dashed #e2e8f0;
  margin-top:8px;
}
.selesai-divider-badge{
  display:inline-flex;align-items:center;gap:7px;
  background:linear-gradient(135deg,#f0fdf4,#dcfce7);
  border:1px solid #86efac;
  border-radius:100px;
  padding:6px 14px 6px 8px;
  font-size:11px;font-weight:800;color:#166534;
  letter-spacing:0.04em;text-transform:uppercase;
  flex-shrink:0;
}
.selesai-divider-badge svg{width:14px;height:14px}
.selesai-divider-line{flex:1;height:1px;background:linear-gradient(90deg,#86efac,transparent)}
.selesai-divider-count{
  font-size:11px;font-weight:700;color:var(--t3);
  background:var(--bg);border:1px solid var(--border);
  border-radius:100px;padding:4px 12px;flex-shrink:0;
}

/* Baris selesai: sedikit dibedakan secara visual */
tbody tr.row-selesai{background:#fafffe}
tbody tr.row-selesai:hover{background:#f0fdf4}
tbody tr.row-selesai td{opacity:0.82}

/* ── TOGGLE SELESAI BUTTON ── */
.toggle-selesai-btn{
  display:inline-flex;align-items:center;gap:8px;
  background:linear-gradient(135deg,#f0fdf4,#dcfce7);
  border:1px solid #86efac;color:#166534;
  font-size:11.5px;font-weight:800;padding:7px 16px;border-radius:100px;
  cursor:pointer;transition:all 0.2s;letter-spacing:0.03em;
  flex-shrink:0;
}
.toggle-selesai-btn:hover{background:linear-gradient(135deg,#dcfce7,#bbf7d0);box-shadow:0 4px 14px rgba(22,163,74,0.2)}
.toggle-selesai-btn svg{width:13px;height:13px;transition:transform 0.3s}
.toggle-selesai-btn.collapsed svg.chevron{transform:rotate(-90deg)}

/* ── PAGINATION ── */
.pagination{display:flex;align-items:center;justify-content:space-between;padding:14px 20px;border-top:1px solid var(--border)}
.pg-info{font-size:12.5px;color:var(--t3)}
.pg-btns{display:flex;align-items:center;gap:6px}
.pg-btn{
  display:flex;align-items:center;justify-content:center;
  width:34px;height:34px;border-radius:9px;border:1px solid var(--border);
  background:var(--surface);color:var(--t2);font-size:13px;font-weight:600;
  cursor:pointer;transition:all 0.15s;font-family:'Manrope',sans-serif;
}
.pg-btn:hover:not(:disabled){background:var(--bg);border-color:#cbd5e1}
.pg-btn.active{background:#1650dc;color:white;border-color:#1650dc;box-shadow:0 3px 10px rgba(22,80,220,0.35)}
.pg-btn:disabled{opacity:0.35;cursor:not-allowed}
.pg-btn svg{width:14px;height:14px}

/* UPCOMING grid */
.ugrid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;padding:22px}
.uc{border-radius:16px;padding:20px;border:1px solid var(--border);background:var(--surface);transition:all 0.22s;position:relative;overflow:hidden}
.uc::before{content:'';position:absolute;top:0;left:0;right:0;height:3px}
.uc.ov::before{background:linear-gradient(90deg,#ef4444,#fca5a5)}
.uc.so::before{background:linear-gradient(90deg,#f59e0b,#fcd34d)}
.uc.la::before{background:linear-gradient(90deg,#3b82f6,#93c5fd)}
.uc:hover{transform:translateY(-4px);box-shadow:0 12px 32px rgba(0,0,0,0.1)}
.uc-h{display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:12px;gap:8px}
.uc-em{font-size:24px;line-height:1}
.ucb{font-size:10px;font-weight:800;padding:4px 10px;border-radius:100px;letter-spacing:0.04em;text-transform:uppercase}
.ucb.ov{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}
.ucb.so{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
.ucb.la{background:#eff6ff;color:#1e40af;border:1px solid #bfdbfe}
.uc-name{font-family:'Manrope',sans-serif;font-size:14px;font-weight:800;color:var(--t1);margin-bottom:4px}
.uc-sub{font-size:12px;color:var(--t3);line-height:1.5}
.uc-dt{margin-top:12px;padding-top:12px;border-top:1px solid #f1f5f9;font-size:11.5px;color:var(--t3);display:flex;align-items:center;gap:5px}
.uc-dt svg{width:12px;height:12px}
.uc-dt strong{color:var(--t2);font-weight:700}

/* BARANG grid */
.bgrid{display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:16px;padding:20px}
.bc{border-radius:16px;border:1px solid var(--border);background:var(--surface);padding:20px;transition:all 0.22s;position:relative;overflow:hidden}
.bc::before{content:'';position:absolute;top:0;left:0;right:0;height:3px;background:linear-gradient(90deg,#4f46e5,#818cf8)}
.bc:hover{transform:translateY(-4px);box-shadow:0 12px 32px rgba(0,0,0,0.09);border-color:#c7d2fe}
.bc-ic{width:46px;height:46px;border-radius:12px;background:linear-gradient(135deg,#ede9fe,#ddd6fe);display:flex;align-items:center;justify-content:center;margin-bottom:13px}
.bc-ic svg{width:22px;height:22px;color:#6d28d9}
.bc-name{font-family:'Manrope',sans-serif;font-size:13.5px;font-weight:800;color:var(--t1);margin-bottom:4px;line-height:1.35}
.bc-fields{margin-top:10px;display:flex;flex-direction:column;gap:5px}
.bcf{display:flex;align-items:baseline;justify-content:space-between;font-size:11.5px}
.bcf-l{color:var(--t3);font-weight:500}
.bcf-v{color:var(--t2);font-weight:700;text-align:right;max-width:55%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.bcst{display:inline-flex;align-items:center;gap:5px;margin-top:10px;font-size:10.5px;font-weight:800;letter-spacing:0.04em;text-transform:uppercase;padding:4px 11px;border-radius:100px}
.bcst.a{background:#f0fdf4;color:#166534;border:1px solid #bbf7d0}
.bcst.r{background:#fff1f2;color:#9f1239;border:1px solid #fecdd3}
.bcst.p{background:#fffbeb;color:#92400e;border:1px solid #fde68a}
.bcst.d{background:#f8fafc;color:#475569;border:1px solid #e2e8f0}
.bcst-dot{width:5px;height:5px;border-radius:50%;background:currentColor}

/* TIMELINE */
.tl{position:relative;padding:22px 26px}
.tl-ln{position:absolute;left:45px;top:0;bottom:0;width:2px;background:linear-gradient(180deg,#4f46e5,#818cf8,transparent)}
.tl-item{display:flex;align-items:flex-start;gap:18px;margin-bottom:20px;position:relative;opacity:0;transform:translateX(-12px);transition:opacity 0.5s,transform 0.5s}
.tl-item.vis{opacity:1;transform:translateX(0)}
.tl-dot{width:20px;height:20px;border-radius:50%;flex-shrink:0;margin-top:2px;z-index:1;display:flex;align-items:center;justify-content:center;background:#10b981;box-shadow:0 0 0 4px var(--bg)}
.tl-dot svg{width:10px;height:10px;color:white}
.tl-bd{flex:1;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:12px 16px;transition:all 0.2s}
.tl-bd:hover{box-shadow:0 4px 16px rgba(0,0,0,0.07);border-color:#c7d2fe}
.tl-name{font-family:'Manrope',sans-serif;font-size:13.5px;font-weight:800;color:var(--t1)}
.tl-meta{font-size:11.5px;color:var(--t3);margin-top:4px;display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.tl-meta span{display:flex;align-items:center;gap:3px}
.tl-meta svg{width:11px;height:11px}

/* EMPTY state */
.empty-state{padding:48px 20px;text-align:center;color:var(--t3);font-size:13px}
.empty-state svg{width:40px;height:40px;margin:0 auto 12px;display:block;opacity:0.3}

/* FOOTER */
.footer{background:var(--navy);padding:36px 56px;display:flex;align-items:center;justify-content:space-between;gap:20px;flex-wrap:wrap;margin-top:60px}
.footer-l{display:flex;align-items:center;gap:18px}
.footer-logo{height:100px;width:auto;object-fit:contain;filter:brightness(0.7) grayscale(0.3)}
.footer-copy{font-size:12.5px;color:rgba(255,255,255,0.3);line-height:1.7}
.footer-copy strong{font-family:'Manrope',sans-serif;color:rgba(255,255,255,0.55)}
.footer-r{display:flex;align-items:center;gap:8px}
.fbadge{font-size:11px;font-weight:700;padding:5px 12px;border-radius:100px;background:rgba(255,255,255,0.06);border:1px solid rgba(255,255,255,0.1);color:rgba(255,255,255,0.35)}

/* LIGHTBOX */
.lb{display:none;position:fixed;inset:0;background:rgba(0,0,0,0.92);z-index:300;align-items:center;justify-content:center}
.lb.open{display:flex}
.lb img{max-width:90vw;max-height:88vh;border-radius:12px;box-shadow:0 24px 64px rgba(0,0,0,0.5)}
.lb-x{position:absolute;top:16px;right:20px;color:white;background:rgba(255,255,255,0.1);border:none;border-radius:50%;width:44px;height:44px;display:flex;align-items:center;justify-content:center;font-size:28px;cursor:pointer;transition:background 0.15s}
.lb-x:hover{background:rgba(255,255,255,0.2)}

/* SCROLL TOP */
.stb{position:fixed;bottom:28px;right:28px;z-index:200;width:46px;height:46px;border-radius:50%;background:var(--blue);color:white;border:none;box-shadow:0 6px 20px rgba(22,80,220,0.45);cursor:pointer;display:flex;align-items:center;justify-content:center;opacity:0;transform:translateY(10px);transition:all 0.25s}
.stb.show{opacity:1;transform:translateY(0)}
.stb:hover{background:#1d4ed8;transform:translateY(-3px) !important}
.stb svg{width:18px;height:18px}

/* ═══════════════════════════════════
   STOCK ALERT POPUP MODAL
═══════════════════════════════════ */
.modal-overlay{
  display:none;position:fixed;inset:0;z-index:500;
  background:rgba(5,10,20,0.7);backdrop-filter:blur(6px);
  align-items:center;justify-content:center;padding:20px;
}
.modal-overlay.open{display:flex;animation:modalFadeIn 0.25s ease}
@keyframes modalFadeIn{from{opacity:0}to{opacity:1}}
.modal{
  background:var(--surface);border-radius:24px;width:100%;max-width:580px;
  max-height:85vh;display:flex;flex-direction:column;
  box-shadow:0 40px 80px rgba(0,0,0,0.4),0 0 0 1px rgba(0,0,0,0.08);
  animation:modalSlideUp 0.3s cubic-bezier(.34,1.56,.64,1);
  overflow:hidden;
}
@keyframes modalSlideUp{from{opacity:0;transform:translateY(30px) scale(0.97)}to{opacity:1;transform:translateY(0) scale(1)}}
.modal-header{
  padding:24px 26px 20px;
  background:linear-gradient(135deg,#fff1f2,#fff5f5);
  border-bottom:1px solid #fecdd3;
  flex-shrink:0;
}
.modal-header-top{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:12px}
.modal-icon{width:48px;height:48px;border-radius:14px;background:linear-gradient(135deg,#fda4af,#fb7185);display:flex;align-items:center;justify-content:center;flex-shrink:0;box-shadow:0 6px 16px rgba(244,63,94,0.3)}
.modal-icon svg{width:24px;height:24px;color:white}
.modal-title{font-family:'Manrope',sans-serif;font-size:18px;font-weight:900;color:#881337;letter-spacing:-0.01em;margin-bottom:3px}
.modal-sub{font-size:12.5px;color:#be123c;opacity:0.7}
.modal-close{width:36px;height:36px;border-radius:10px;border:1px solid #fecdd3;background:#fff1f2;color:#be123c;display:flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0;transition:all 0.15s;font-size:18px}
.modal-close:hover{background:#fecdd3;color:#881337}
.modal-stats{display:flex;gap:10px}
.mstat{flex:1;border-radius:12px;padding:12px 14px;text-align:center}
.mstat.kosong{background:rgba(190,18,60,0.08);border:1px solid #fecdd3}
.mstat.restock{background:rgba(194,65,12,0.08);border:1px solid #fed7aa}
.mstat-n{font-family:'Manrope',sans-serif;font-size:28px;font-weight:900;line-height:1;margin-bottom:2px}
.mstat.kosong .mstat-n{color:#be123c}
.mstat.restock .mstat-n{color:#c2410c}
.mstat-l{font-size:10px;font-weight:700;letter-spacing:0.06em;text-transform:uppercase;opacity:0.6}
.mstat.kosong .mstat-l{color:#be123c}
.mstat.restock .mstat-l{color:#c2410c}
.modal-body{overflow-y:auto;flex:1;padding:20px 26px}
.modal-section{margin-bottom:22px}
.modal-section:last-child{margin-bottom:0}
.modal-section-title{display:flex;align-items:center;gap:8px;font-family:'Manrope',sans-serif;font-size:12px;font-weight:800;letter-spacing:0.07em;text-transform:uppercase;margin-bottom:12px;padding-bottom:8px;border-bottom:1px solid var(--border)}
.modal-section.kosong-sec .modal-section-title{color:#be123c}
.modal-section.restock-sec .modal-section-title{color:#c2410c}
.modal-section-title svg{width:13px;height:13px}
.modal-item{
  display:flex;align-items:center;gap:12px;
  padding:12px 14px;border-radius:12px;margin-bottom:8px;border:1px solid;
  transition:all 0.15s;
}
.modal-item:last-child{margin-bottom:0}
.modal-item:hover{transform:translateX(3px)}
.modal-item.kosong{background:#fff5f5;border-color:#fecdd3}
.modal-item.restock{background:#fff7ed;border-color:#fed7aa}
.mi-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.modal-item.kosong .mi-icon{background:#fecdd3}
.modal-item.restock .mi-icon{background:#fed7aa}
.mi-icon svg{width:17px;height:17px}
.modal-item.kosong .mi-icon svg{color:#be123c}
.modal-item.restock .mi-icon svg{color:#c2410c}
.mi-body{flex:1;min-width:0}
.mi-name{font-family:'Manrope',sans-serif;font-size:13px;font-weight:800;color:var(--t1);white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-bottom:2px}
.mi-meta{font-size:11px;color:var(--t3)}
.mi-badge{font-size:10px;font-weight:800;padding:4px 10px;border-radius:100px;flex-shrink:0;letter-spacing:0.04em;text-transform:uppercase}
.modal-item.kosong .mi-badge{background:#be123c;color:white}
.modal-item.restock .mi-badge{background:#c2410c;color:white}
.modal-footer{padding:16px 26px;border-top:1px solid var(--border);display:flex;justify-content:flex-end;flex-shrink:0}
.modal-footer-btn{
  display:inline-flex;align-items:center;gap:8px;
  padding:10px 22px;border-radius:11px;border:none;cursor:pointer;
  background:linear-gradient(135deg,#1650dc,#4a80f5);color:white;
  font-family:'Manrope',sans-serif;font-size:13px;font-weight:800;
  box-shadow:0 4px 14px rgba(22,80,220,0.35);transition:all 0.2s;
}
.modal-footer-btn:hover{transform:translateY(-2px);box-shadow:0 8px 22px rgba(22,80,220,0.5)}
.modal-footer-btn svg{width:14px;height:14px}

@keyframes fadeUp{from{opacity:0;transform:translateY(18px)}to{opacity:1;transform:translateY(0)}}
.fi{animation:fadeUp 0.55s ease both}
.fi1{animation-delay:.08s}.fi2{animation-delay:.16s}.fi3{animation-delay:.24s}.fi4{animation-delay:.32s}

/* ── SELESAI ROWS COLLAPSE ANIMATION ── */
.selesai-rows-wrap{transition:opacity 0.3s}
.selesai-rows-wrap.hiding{opacity:0.3}

@media(max-width:1200px){
  .hero{grid-template-columns:1fr;padding:60px 32px 70px}
  .hero-r{justify-content:center}.dash-wrap{width:100%;max-width:420px}
  #hglobe{display:none}
  .stats-bento{grid-template-columns:1fr 1fr}
  .progress-row{grid-template-columns:1fr}
}
@media(max-width:768px){
  .sec,.footer{padding:36px 20px}.sdiv{margin:0 20px}
  .hero-title{font-size:42px}
  .stats-bento{grid-template-columns:1fr 1fr}
  .ugrid{grid-template-columns:1fr}
  .nav{padding:0 16px}.nl span:not(:first-child){display:none}.ltime{display:none}
}
@media(max-width:520px){.stats-bento{grid-template-columns:1fr}}

/* ── PERINGATAN STATUS TIDAK WAJAR ── */
.warn-badge {
  display:inline-flex;align-items:center;gap:5px;
  font-size:10.5px;font-weight:800;padding:4px 10px;border-radius:100px;
  background:#fffbeb;color:#92400e;border:1px solid #fde68a;
  cursor:pointer;transition:all 0.15s;
}
.warn-badge:hover{background:#fef3c7;box-shadow:0 2px 8px rgba(245,158,11,0.25)}
.warn-badge svg{width:11px;height:11px;flex-shrink:0}

.warn-tooltip {
  display:none;position:fixed;z-index:9999;
  background:#1c1917;color:#fef3c7;
  font-size:12px;font-weight:600;line-height:1.5;
  padding:10px 14px;border-radius:10px;max-width:260px;
  box-shadow:0 8px 24px rgba(0,0,0,0.4);
  pointer-events:none;
}
.warn-tooltip.show{display:block}
.warn-tooltip::before{
  content:'';position:absolute;top:-5px;left:16px;
  width:10px;height:10px;background:#1c1917;
  transform:rotate(45deg);border-radius:2px;
}
@keyframes spin { from{transform:rotate(0deg)} to{transform:rotate(360deg)} }
</style>
</head>
<body>

<!-- SVG gradient defs -->
<svg width="0" height="0" style="position:absolute">
  <defs>
    <linearGradient id="rg1" x1="0%" y1="0%" x2="100%" y2="0%"><stop offset="0%" stop-color="#059669"/><stop offset="100%" stop-color="#34d399"/></linearGradient>
    <linearGradient id="rg2" x1="0%" y1="0%" x2="100%" y2="0%"><stop offset="0%" stop-color="#d97706"/><stop offset="100%" stop-color="#fcd34d"/></linearGradient>
    <linearGradient id="rg3" x1="0%" y1="0%" x2="100%" y2="0%"><stop offset="0%" stop-color="#dc2626"/><stop offset="100%" stop-color="#fca5a5"/></linearGradient>
  </defs>
</svg>

<!-- NAV -->
<nav class="nav" id="mainNav">
  <div class="nav-left">
    <img src="/pemeliharaan_monitoring/nexora.jpg" alt="PJB" class="nav-logo">
    <div class="nav-sep"></div>
</div>
</div>
</div>
</div>
</div>
  </div>
  <div class="nav-links">
    <button class="nl active" onclick="goTo('hero')">
      <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
      <span>Dashboard</span>
    </button>
    <button class="nl" onclick="goTo('jadwal-sec')">
      <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
      <span>Jadwal Service</span>
      <?php if($total_mendekat>0):?><span class="nl-dot"></span><?php endif;?>
    </button>
    <button class="nl" onclick="goTo('barang-sec')">
      <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
      <span>Data Barang</span>
    </button>
    <button class="nl" onclick="goTo('riwayat-sec')">
      <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
      <span>Riwayat</span>
    </button>
  </div>
      <div class="nav-right">
          <div class="ltime" id="ltime"></div>

          <?php if (isset($_SESSION['sa_backup_username'])): ?>
          <a href="superadmin_dashboard.php?kembali_sa=1"
            style="display:inline-flex;align-items:center;gap:7px;padding:7px 14px;border-radius:9px;background:rgba(245,158,11,0.12);color:#fbbf24;border:1px solid rgba(245,158,11,0.25);font-size:12px;font-weight:700;text-decoration:none;transition:all 0.15s;"
            onmouseover="this.style.background='rgba(245,158,11,0.22)'"
            onmouseout="this.style.background='rgba(245,158,11,0.12)'">
              ← Kembali ke Super Admin
          </a>
          <?php endif; ?>

          <div class="uchip">
      <div class="uav"><?php echo $initials;?></div>
      <div><div class="uname"><?php echo $uname;?></div><div class="urole">Staff</div></div>
    </div>
    <a href="logout.php" class="nlogout">
      <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
      Keluar
    </a>
  </div>
</nav>

<div class="wrap">
  <!-- ═══ HERO ═══ -->
  <section id="hero">
    <div class="hero">
      <div class="gorb gorb-1"></div>
      <div class="gorb gorb-2"></div>
      <div class="gorb gorb-3"></div>
      <div class="hero-grid"></div>
      <div class="hpts" id="hpts"></div>

      <!-- Globe -->
      <svg id="hglobe" viewBox="0 0 400 400" xmlns="http://www.w3.org/2000/svg">
        <g transform="translate(200,200)">
          <circle r="180" fill="none" stroke="#4a80f5" stroke-width="0.7" opacity="0.5"/>
          <ellipse rx="180" ry="54" fill="none" stroke="#4a80f5" stroke-width="0.55" opacity="0.4"/>
          <ellipse rx="180" ry="108" fill="none" stroke="#4a80f5" stroke-width="0.55" opacity="0.35"/>
          <ellipse rx="180" ry="155" fill="none" stroke="#4a80f5" stroke-width="0.45" opacity="0.3"/>
          <ellipse rx="54" ry="180" fill="none" stroke="#00c9a0" stroke-width="0.55" opacity="0.4"/>
          <ellipse rx="108" ry="180" fill="none" stroke="#00c9a0" stroke-width="0.55" opacity="0.35"/>
          <ellipse rx="155" ry="180" fill="none" stroke="#00c9a0" stroke-width="0.45" opacity="0.3"/>
          <line x1="0" y1="-180" x2="0" y2="180" stroke="#4a80f5" stroke-width="0.55" opacity="0.4"/>
          <line x1="-180" y1="0" x2="180" y2="0" stroke="#00c9a0" stroke-width="0.55" opacity="0.4"/>
          <circle cx="55" cy="-75" r="4.5" fill="#4a80f5" opacity="0.9"/>
          <circle cx="-105" cy="45" r="3.5" fill="#00c9a0" opacity="0.85"/>
          <circle cx="125" cy="65" r="5" fill="#f59e0b" opacity="0.85"/>
          <circle cx="-45" cy="-115" r="3.5" fill="#a78bfa" opacity="0.8"/>
          <circle cx="85" cy="125" r="4" fill="#4a80f5" opacity="0.7"/>
          <line x1="55" y1="-75" x2="125" y2="65" stroke="#4a80f5" stroke-width="0.8" opacity="0.25" stroke-dasharray="4 4"/>
          <line x1="-105" y1="45" x2="-45" y2="-115" stroke="#00c9a0" stroke-width="0.8" opacity="0.25" stroke-dasharray="4 4"/>
          <circle cx="125" cy="65" r="8" fill="none" stroke="#f59e0b" stroke-width="1"><animate attributeName="r" values="5;18" dur="2s" repeatCount="indefinite"/><animate attributeName="opacity" values="0.8;0" dur="2s" repeatCount="indefinite"/></circle>
          <circle cx="55" cy="-75" r="8" fill="none" stroke="#4a80f5" stroke-width="1"><animate attributeName="r" values="4;15" dur="2.5s" repeatCount="indefinite" begin="0.8s"/><animate attributeName="opacity" values="0.8;0" dur="2.5s" repeatCount="indefinite" begin="0.8s"/></circle>
        </g>
        <circle cx="200" cy="200" r="192" fill="none" stroke="url(#gg)" stroke-width="1.5" stroke-dasharray="7 11" opacity="0.35">
          <animateTransform attributeName="transform" type="rotate" from="0 200 200" to="360 200 200" dur="28s" repeatCount="indefinite"/>
        </circle>
        <defs><linearGradient id="gg" x1="0%" y1="0%" x2="100%" y2="100%"><stop offset="0%" stop-color="#4a80f5"/><stop offset="100%" stop-color="#00c9a0"/></linearGradient></defs>
      </svg>

      <!-- LEFT -->
      <div class="hero-l fi fi1">
        <div class="live-pill">
          <span class="lp-dot"></span>
          <span class="lp-text">Live · Monitoring Real-Time</span>
        </div>
        <h1 class="hero-title">
          Pemeliharaan dan<br>
          <span class="hl">Monitoring Perangkat IT</span>
        </h1>
        <div class="hero-eyebrow">// Pemeliharaan dan Monitoring Perangkat IT · PT. Nexora Teknologi Nusantara</div>
        <p class="hero-desc">Cek jadwal service, lihat inventaris, dan pantau riwayat perbaikan perangkat IT — semua dalam satu dashboard yang mudah dipahami dan selalu up-to-date.</p>
        <div class="hctas">
          <button class="hbtn hbtn-p" onclick="goTo('jadwal-sec')">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
            Lihat Jadwal Service
          </button>
          <button class="hbtn hbtn-s" onclick="goTo('barang-sec')">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg>
            Data Inventaris
          </button>
        </div>
        <div class="stat-strip">
          <div class="ssi"><div class="ssi-n c1"><span class="cn-h" data-t="<?php echo $total_jadwal;?>">0</span></div><div class="ssi-l">Jadwal</div></div>
          <div class="ssi"><div class="ssi-n c2"><span class="cn-h" data-t="<?php echo $total_barang;?>">0</span></div><div class="ssi-l">Perangkat</div></div>
          <div class="ssi"><div class="ssi-n c3"><span class="cn-h" data-t="<?php echo $total_riwayat;?>">0</span></div><div class="ssi-l">Selesai</div></div>
          <div class="ssi"><div class="ssi-n c4"><span class="cn-h" data-t="<?php echo $total_mendekat;?>">0</span></div><div class="ssi-l">Mendekat</div></div>
        </div>
      </div>

      <!-- RIGHT — Dashboard mockup -->
      <div class="hero-r fi fi3">
        <div class="dash-wrap">
          <div class="dm">
            <div class="dm-top">
              <div class="dm-dots"><div class="dm-dot r"></div><div class="dm-dot y"></div><div class="dm-dot g"></div></div>
              <div class="dm-ttl">IT Maintenance Dashboard</div>
              <div class="dm-online"><span class="dm-od"></span> Online</div>
            </div>
            <div class="dm-body">
              <div class="dmc bl">
                <div class="dmc-l">Total Jadwal</div>
                <div class="dmc-n"><?php echo $total_jadwal;?></div>
                <div class="dmc-s">Semua maintenance</div>
                <div class="dmc-bars"><div class="dmc-bar" style="height:35%"></div><div class="dmc-bar" style="height:55%"></div><div class="dmc-bar" style="height:45%"></div><div class="dmc-bar" style="height:75%"></div><div class="dmc-bar" style="height:60%"></div><div class="dmc-bar" style="height:90%"></div><div class="dmc-bar" style="height:70%"></div></div>
              </div>
              <div class="dmc gr">
                <div class="dmc-l">Perangkat IT</div>
                <div class="dmc-n"><?php echo $total_barang;?></div>
                <div class="dmc-s">Unit terdaftar</div>
                <div class="dmc-bars"><div class="dmc-bar" style="height:50%"></div><div class="dmc-bar" style="height:65%"></div><div class="dmc-bar" style="height:80%"></div><div class="dmc-bar" style="height:60%"></div><div class="dmc-bar" style="height:95%"></div><div class="dmc-bar" style="height:75%"></div><div class="dmc-bar" style="height:85%"></div></div>
              </div>
              <div class="dmc am">
                <div class="dmc-l">Selesai</div>
                <div class="dmc-n"><?php echo $total_riwayat;?></div>
                <div class="dmc-s"><?php echo $pct_selesai;?>% dari total</div>
                <div class="dmc-bars"><div class="dmc-bar" style="height:40%"></div><div class="dmc-bar" style="height:70%"></div><div class="dmc-bar" style="height:55%"></div><div class="dmc-bar" style="height:85%"></div><div class="dmc-bar" style="height:65%"></div><div class="dmc-bar" style="height:90%"></div><div class="dmc-bar" style="height:78%"></div></div>
              </div>
              <div class="dmc vi">
                <div class="dmc-l">Mendekat</div>
                <div class="dmc-n"><?php echo $total_mendekat;?></div>
                <div class="dmc-s">Dalam 7 hari</div>
                <div class="dmc-bars"><div class="dmc-bar" style="height:25%"></div><div class="dmc-bar" style="height:50%"></div><div class="dmc-bar" style="height:35%"></div><div class="dmc-bar" style="height:60%"></div><div class="dmc-bar" style="height:45%"></div><div class="dmc-bar" style="height:70%"></div><div class="dmc-bar" style="height:55%"></div></div>
              </div>
              <div class="dmc-upcoming">
                <div class="dmc-up-hdr">
                  <span class="dmc-up-t">Jadwal Mendatang</span>
                  <span class="dmc-up-dot"></span>
                </div>
                <?php
                $uq2 = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status!='selesai' ORDER BY tanggal_maintenance ASC LIMIT 3");
                if(mysqli_num_rows($uq2)==0):
                ?>
                <div class="dmc-urow">
                  <span class="dmc-urow-em">✅</span>
                  <span class="dmc-urow-n">Semua jadwal selesai</span>
                  <span class="dmc-urow-t la">–</span>
                </div>
                <?php else: while($urow=mysqli_fetch_assoc($uq2)):
                  $dd=(int)((strtotime($urow['tanggal_maintenance'])-strtotime('today'))/86400);
                  $tc=$dd<0?'ov':($dd<=3?'so':'la');
                  $em=$dd<0?'🔴':($dd<=3?'🟡':'🔵');
                  $tl=$dd<0?'Terlambat':($dd==0?'Hari ini':($dd==1?'Besok':$dd.'h lagi'));
                ?>
                <div class="dmc-urow">
                  <span class="dmc-urow-em"><?php echo $em;?></span>
                  <span class="dmc-urow-n"><?php echo htmlspecialchars($urow['nama_perangkat']);?></span>
                  <span class="dmc-urow-t <?php echo $tc;?>"><?php echo $tl;?></span>
                </div>
                <?php endwhile; endif;?>
              </div>
            </div>
          </div>
          <div class="dm-badge dm-badge-tr">
            <div class="bv"><?php echo $pct_selesai;?>%</div>
            <div class="bl">Selesai</div>
          </div>
          <div class="dm-badge dm-badge-bl">
            <span class="bd"></span>
            <div><div class="bt">Sistem Aktif</div><div class="bs">Real-time sync</div></div>
          </div>
        </div>
      </div>
    </div>
  </section>
<div class="warn-tooltip" id="warnTooltip"></div>
  <!-- ═══ STATS ═══ -->
  <section class="sec" id="stats-sec">
    <div class="sec-hdr fi">
      <div class="sec-label">
        <div class="sec-label-bar" style="background:linear-gradient(180deg,#4a80f5,#00c9a0)"></div>
        <span class="sec-label-txt">Overview</span>
      </div>
      <h2 class="sec-title">Ringkasan Data</h2>
      <p class="sec-sub">Statistik sistem pemeliharaan IT saat ini</p>
    </div>
    <div class="stats-bento">
      <a href="#jadwal-sec" onclick="goTo('jadwal-sec');return false" class="sc sc-1 fi fi1">
        <div class="sc-gc sc-gc1"></div><div class="sc-gc sc-gc2"></div>
        <svg class="sc-spark" viewBox="0 0 200 52" preserveAspectRatio="none"><polyline points="0,42 28,30 56,38 84,16 112,26 140,9 168,20 200,4" fill="none" stroke="rgba(255,255,255,0.35)" stroke-width="2.5"/><polygon points="0,52 0,42 28,30 56,38 84,16 112,26 140,9 168,20 200,4 200,52" fill="rgba(255,255,255,0.07)"/></svg>
        <div class="sc-icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></div>
        <div class="sc-lbl">Total Jadwal</div>
        <div class="sc-num"><span class="cnum" data-t="<?php echo $total_jadwal;?>">0</span></div>
        <div class="sc-desc">Semua jadwal maintenance</div>
        <div class="sc-arrow"><svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></svg></div>
      </a>
      <a href="#barang-sec" onclick="goTo('barang-sec');return false" class="sc sc-2 fi fi2">
        <div class="sc-gc sc-gc1"></div><div class="sc-gc sc-gc2"></div>
        <svg class="sc-spark" viewBox="0 0 200 52" preserveAspectRatio="none"><polyline points="0,44 28,32 56,40 84,18 112,30 140,12 168,22 200,6" fill="none" stroke="rgba(255,255,255,0.35)" stroke-width="2.5"/><polygon points="0,52 0,44 28,32 56,40 84,18 112,30 140,12 168,22 200,6 200,52" fill="rgba(255,255,255,0.07)"/></svg>
        <div class="sc-icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/><path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/></svg></div>
        <div class="sc-lbl">Total Barang</div>
        <div class="sc-num"><span class="cnum" data-t="<?php echo $total_barang;?>">0</span></div>
        <div class="sc-desc">Perangkat IT terdaftar</div>
        <div class="sc-arrow"><svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></svg></div>
      </a>
      <a href="#riwayat-sec" onclick="goTo('riwayat-sec');return false" class="sc sc-3 fi fi3">
        <div class="sc-gc sc-gc1"></div><div class="sc-gc sc-gc2"></div>
        <svg class="sc-spark" viewBox="0 0 200 52" preserveAspectRatio="none"><polyline points="0,44 28,26 56,36 84,14 112,24 140,7 168,17 200,3" fill="none" stroke="rgba(255,255,255,0.35)" stroke-width="2.5"/><polygon points="0,52 0,44 28,26 56,36 84,14 112,24 140,7 168,17 200,3 200,52" fill="rgba(255,255,255,0.07)"/></svg>
        <div class="sc-icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg></div>
        <div class="sc-lbl">Total Riwayat</div>
        <div class="sc-num"><span class="cnum" data-t="<?php echo $total_riwayat;?>">0</span></div>
        <div class="sc-desc">Service yang sudah selesai</div>
        <div class="sc-arrow"><svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></svg></div>
      </a>
      <a href="#jadwal-sec" onclick="goTo('jadwal-sec');return false" class="sc sc-4 fi fi4">
        <div class="sc-gc sc-gc1"></div><div class="sc-gc sc-gc2"></div>
        <svg class="sc-spark" viewBox="0 0 200 52" preserveAspectRatio="none"><polyline points="0,46 28,36 56,44 84,22 112,34 140,15 168,26 200,9" fill="none" stroke="rgba(255,255,255,0.35)" stroke-width="2.5"/><polygon points="0,52 0,46 28,36 56,44 84,22 112,34 140,15 168,26 200,9 200,52" fill="rgba(255,255,255,0.07)"/></svg>
        <div class="sc-icon"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg></div>
        <div class="sc-lbl">Jadwal Mendekat</div>
        <div class="sc-num"><span class="cnum" data-t="<?php echo $total_mendekat;?>">0</span></div>
        <div class="sc-desc">Dalam 7 hari ke depan</div>
        <div class="sc-arrow"><svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></svg></div>
      </a>
    </div>
    <div class="progress-row">
      <div class="prog-card p1 fi fi1">
        <div class="prog-top">
          <div class="prog-info"><div class="prog-title">Tingkat Penyelesaian</div><div class="prog-sub">Service yang sudah selesai</div></div>
          <div class="prog-pct"><?php echo $pct_selesai;?>%</div>
        </div>
        <div class="prog-ring-row">
          <svg viewBox="0 0 56 56"><circle class="prog-ring-track" cx="28" cy="28" r="22"/><circle class="prog-ring-fill" cx="28" cy="28" r="22" data-pct="<?php echo $pct_selesai;?>"/></svg>
          <div class="prog-bar-wrap">
            <div class="prog-bar-lbl"><?php echo $total_riwayat;?> dari <?php echo $total_jadwal;?> selesai</div>
            <div class="pbg"><div class="pbar" data-w="<?php echo $pct_selesai;?>" style="background:linear-gradient(90deg,#059669,#34d399)"></div></div>
            <div class="prog-note">Target penyelesaian semua jadwal</div>
          </div>
        </div>
      </div>
      <div class="prog-card p2 fi fi2">
        <div class="prog-top">
          <div class="prog-info"><div class="prog-title">Jadwal Mendekat</div><div class="prog-sub">Dalam 7 hari ke depan</div></div>
          <div class="prog-pct"><?php echo $pct_mendekat;?>%</div>
        </div>
        <div class="prog-ring-row">
          <svg viewBox="0 0 56 56"><circle class="prog-ring-track" cx="28" cy="28" r="22"/><circle class="prog-ring-fill" cx="28" cy="28" r="22" data-pct="<?php echo $pct_mendekat;?>"/></svg>
          <div class="prog-bar-wrap">
            <div class="prog-bar-lbl"><?php echo $total_mendekat;?> jadwal segera dilaksanakan</div>
            <div class="pbg"><div class="pbar" data-w="<?php echo $pct_mendekat;?>" style="background:linear-gradient(90deg,#d97706,#fcd34d)"></div></div>
            <div class="prog-note">Perlu persiapan segera</div>
          </div>
        </div>
      </div>
      <div class="prog-card p3 fi fi3">
        <div class="prog-top">
          <div class="prog-info"><div class="prog-title">Belum Dikerjakan</div><div class="prog-sub">Menunggu pelaksanaan</div></div>
          <div class="prog-pct"><?php echo $pct_belum;?>%</div>
        </div>
        <div class="prog-ring-row">
          <svg viewBox="0 0 56 56"><circle class="prog-ring-track" cx="28" cy="28" r="22"/><circle class="prog-ring-fill" cx="28" cy="28" r="22" data-pct="<?php echo $pct_belum;?>"/></svg>
          <div class="prog-bar-wrap">
            <div class="prog-bar-lbl"><?php echo ($total_jadwal-$total_riwayat);?> jadwal pending</div>
            <div class="pbg"><div class="pbar" data-w="<?php echo $pct_belum;?>" style="background:linear-gradient(90deg,#dc2626,#fca5a5)"></div></div>
            <div class="prog-note">Segera jadwalkan pelaksanaan</div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <div class="sdiv"></div>

  <!-- ═══ JADWAL SERVICE ═══ -->
  <section class="sec" id="jadwal-sec">
    <div class="sec-hdr fi">
      <div class="sec-label">
        <div class="sec-label-bar" style="background:linear-gradient(180deg,#0891b2,#22d3ee)"></div>
        <span class="sec-label-txt">Schedule</span>
      </div>
      <h2 class="sec-title">Jadwal Service</h2>
      <p class="sec-sub">Semua jadwal pemeliharaan perangkat IT</p>
    </div>

    <!-- Upcoming -->
    <div class="card fi" style="margin-bottom:18px">
      <div class="card-h"><div><div class="card-t">Jadwal Mendatang</div><div class="card-s">6 jadwal terdekat yang belum selesai</div></div></div>
      <div class="ugrid">
      <?php
      $uq3 = mysqli_query($conn,"SELECT * FROM jadwal_maintenance WHERE status!='selesai' ORDER BY tanggal_maintenance ASC LIMIT 6");
      if(mysqli_num_rows($uq3)==0):?>
        <div class="empty-state" style="grid-column:1/-1">
          <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4"/><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
          Semua jadwal sudah selesai 🎉
        </div>
      <?php else: while($u=mysqli_fetch_assoc($uq3)):
        $tgl=$u['tanggal_maintenance'];
        $sel=(int)((strtotime($tgl)-strtotime('today'))/86400);
        $cls=$sel<0?'ov':($sel<=3?'so':'la');
        $em=$sel<0?'🔴':($sel<=3?'🟡':'🔵');
        $lbl=$sel<0?'Terlambat '.abs($sel).'h':($sel==0?'Hari ini!':($sel==1?'Besok':$sel.' hari lagi'));
      ?>
        <div class="uc <?php echo $cls;?>">
          <div class="uc-h"><span class="uc-em"><?php echo $em;?></span><span class="ucb <?php echo $cls;?>"><?php echo $lbl;?></span></div>
          <div class="uc-name"><?php echo htmlspecialchars($u['nama_perangkat']);?></div>
          <div class="uc-sub"><?php echo htmlspecialchars($u['jenis']);?><?php if(!empty($u['lokasi'])):?> · <?php echo htmlspecialchars($u['lokasi']);?><?php endif;?></div>
          <div class="uc-dt"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg><strong><?php echo date('d M Y',strtotime($tgl));?></strong></div>
        </div>
      <?php endwhile; endif;?>
      </div>
    </div>

    <!-- ═══════════════════════════════════
         TABEL JADWAL — Aktif di atas, Selesai di bawah
    ═══════════════════════════════════ -->
    <div class="card fi">
      <div class="card-h">
        <div>
          <div class="card-t">Semua Jadwal Maintenance</div>
          <div class="card-s" id="jadwal-count-lbl">
            <?php
            $total_aktif  = count($jadwal_aktif_arr);
            $total_sel    = count($jadwal_selesai_arr);
            echo $total_aktif.' aktif &amp; '.$total_sel.' selesai · Urutan A–Z';
            ?>
          </div>
        </div>
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
          <button class="toggle-selesai-btn" id="toggleSelesaiBtn" onclick="toggleSelesai()">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
            Sembunyikan Selesai
            <svg class="chevron" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>
          </button>
          <div class="rotag">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
            Lihat Saja
          </div>
        </div>
      </div>

      <div style="padding:16px 20px 0">
        <div class="search-box">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
          <input type="text" id="jadwal-search" placeholder="Cari perangkat, lokasi, jenis, atau status…" oninput="filterJadwal()">
        </div>
      </div>
      <div class="twrap">
        <table>
          <thead>
            <tr>
              <th>No</th>
              <th>Perangkat</th>
              <th>Lokasi</th>
              <th>Tanggal</th>
              <th>Jenis</th>
              <th>Status</th>
              <th>Foto</th>
              <th>TTD Pelaksana</th>
              <th>TTD PJ</th>
            </tr>
          </thead>
          <tbody id="jadwal-tbody">

            <!-- ── BAGIAN AKTIF (belum selesai) ── -->
            <?php
            $no_aktif = 1;
            if(count($jadwal_aktif_arr) === 0):
            ?>
            <tr class="row-aktif">
              <td colspan="9" class="empty-state" style="padding:28px 20px;text-align:center;color:var(--t3);font-size:13px">
                <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" style="width:32px;height:32px;margin:0 auto 8px;display:block;opacity:0.3"><path d="M9 12l2 2 4-4"/><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                Semua jadwal sudah selesai ✅
              </td>
            </tr>
            <?php else: foreach($jadwal_aktif_arr as $r):
              $status_raw = strtolower(trim($r['status'] ?? ''));
              switch($status_raw) {
                case 'proses':    $sc = 'pr'; $sl = 'Proses';    break;
                case 'terjadwal': $sc = 'tj'; $sl = 'Terjadwal'; break;
                case 'ditunda':   $sc = 'dt'; $sl = 'Ditunda';   break;
                default:          $sc = 'b';  $sl = 'Belum';     break;
              }
              $jl = strtolower($r['jenis'] ?? '');
              $jc = strpos($jl,'korektif')!==false ? 'k' : (strpos($jl,'preventif')!==false ? 'p' : 'd');
              $fs = !empty($r['foto_bukti']) ? $foto_base.htmlspecialchars($r['foto_bukti']) : '';
            ?>
            <tr class="row-aktif">
              <td><span class="nb"><?php echo str_pad($no_aktif++,2,'0',STR_PAD_LEFT);?></span></td>
              <td>
                <div class="dr">
                  <span class="dd"></span>
                  <span class="dn"><?php echo htmlspecialchars($r['nama_perangkat']);?></span>
                </div>
              </td>
              <td>
                <?php if(!empty($r['lokasi'])):?>
                  <span class="ltag">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    <?php echo htmlspecialchars($r['lokasi']);?>
                  </span>
                <?php else:?><span class="ec">—</span><?php endif;?>
              </td>
              <td style="font-size:12px;color:var(--t2);white-space:nowrap"><?php echo date('d M Y',strtotime($r['tanggal_maintenance']));?></td>
              <td><span class="jtag <?php echo $jc;?>"><?php echo htmlspecialchars($r['jenis']);?></span></td>
              <td>
                <span class="stag <?php echo $sc;?>">
                  <span class="sdot <?php echo $sc;?>"></span>
                  <?php echo $sl;?>
                </span>
              </td>
              <td><?php if($fs):?><img src="<?php echo $fs;?>" class="thumb" onclick="openLb(this.src)"><?php else:?><span class="ec">—</span><?php endif;?></td>
              <td><?php if(!empty($r['tanda_tangan_pelaksana'])):?><img src="<?php echo htmlspecialchars($r['tanda_tangan_pelaksana']);?>" class="ttd" onclick="openLb(this.src)"><?php else:?><span class="ec">—</span><?php endif;?></td>
              <td><?php if(!empty($r['tanda_tangan_pj'])):?><img src="<?php echo htmlspecialchars($r['tanda_tangan_pj']);?>" class="ttd" onclick="openLb(this.src)"><?php else:?><span class="ec">—</span><?php endif;?></td>
            </tr>
            <?php endforeach; endif;?>

            <!-- ══ DIVIDER: SELESAI ══ -->
            <?php if(count($jadwal_selesai_arr) > 0): ?>
            <tr class="row-selesai-divider" id="selesai-divider-row">
              <td colspan="9" style="padding:0">
                <div class="selesai-divider">
                  <div class="selesai-divider-badge">
                    <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                    Sudah Selesai
                  </div>
                  <div class="selesai-divider-line"></div>
                  <div class="selesai-divider-count"><?php echo count($jadwal_selesai_arr);?> jadwal</div>
                </div>
              </td>
            </tr>

            <!-- ── BAGIAN SELESAI ── -->
            <?php
            $no_selesai = 1;
            foreach($jadwal_selesai_arr as $r):
              $jl = strtolower($r['jenis'] ?? '');
              $jc = strpos($jl,'korektif')!==false ? 'k' : (strpos($jl,'preventif')!==false ? 'p' : 'd');
              $fs = !empty($r['foto_bukti']) ? $foto_base.htmlspecialchars($r['foto_bukti']) : '';
            ?>
            <tr class="row-selesai">
              <td><span class="nb" style="background:#f0fdf4;color:#16a34a"><?php echo str_pad($no_selesai++,2,'0',STR_PAD_LEFT);?></span></td>
              <td>
                <div class="dr">
                  <span class="dd" style="background:#10b981"></span>
                  <span class="dn"><?php echo htmlspecialchars($r['nama_perangkat']);?></span>
                </div>
              </td>
              <td>
                <?php if(!empty($r['lokasi'])):?>
                  <span class="ltag">
                    <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg>
                    <?php echo htmlspecialchars($r['lokasi']);?>
                  </span>
                <?php else:?><span class="ec">—</span><?php endif;?>
              </td>
              <td style="font-size:12px;color:var(--t2);white-space:nowrap"><?php echo date('d M Y',strtotime($r['tanggal_maintenance']));?></td>
              <td><span class="jtag <?php echo $jc;?>"><?php echo htmlspecialchars($r['jenis']);?></span></td>
              <td>
                  <span class="stag s">
                    <span class="sdot s"></span>
                    Selesai
                  </span>
                  <?php
                  $tgl_maint = strtotime($r['tanggal_maintenance']);
                  $today     = strtotime('today');
                  if($tgl_maint > $today):
                    $selisih = (int)(($tgl_maint - $today) / 86400);
                  ?>
                  <span class="warn-badge" 
                        onmouseenter="showWarn(event,'⚠️ Status tidak wajar: jadwal ini ditandai selesai padahal tanggal maintenance masih <?php echo $selisih;?> hari lagi (<?php echo date('d M Y',$tgl_maint);?>). Kemungkinan ada kesalahan input oleh admin.')"
                        onmouseleave="hideWarn()">
                    <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                      <path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                      <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
                    </svg>
                    Cek Tanggal
                  </span>
                  <?php endif;?>
                </td>
              <td><?php if($fs):?><img src="<?php echo $fs;?>" class="thumb" onclick="openLb(this.src)"><?php else:?><span class="ec">—</span><?php endif;?></td>
              <td><?php if(!empty($r['tanda_tangan_pelaksana'])):?><img src="<?php echo htmlspecialchars($r['tanda_tangan_pelaksana']);?>" class="ttd" onclick="openLb(this.src)"><?php else:?><span class="ec">—</span><?php endif;?></td>
              <td><?php if(!empty($r['tanda_tangan_pj'])):?><img src="<?php echo htmlspecialchars($r['tanda_tangan_pj']);?>" class="ttd" onclick="openLb(this.src)"><?php else:?><span class="ec">—</span><?php endif;?></td>
            </tr>
            <?php endforeach;?>
            <?php endif;?>

          </tbody>
        </table>
        <div id="jadwal-empty" class="empty-state" style="display:none">
          <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
          Tidak ada data yang cocok dengan pencarian.
        </div>
      </div>
    </div>
  </section>

  <div class="sdiv"></div>

  <!-- ═══ DATA BARANG ═══ -->
<!-- LIGHTBOX -->
<div class="lb" id="lb" onclick="closeLb()">
  <button class="lb-x" onclick="closeLb()">✕</button>
  <img id="lb-img" src="" alt="">
</div>

<!-- SCROLL TOP -->
<button class="stb" id="stb" onclick="window.scrollTo({top:0,behavior:'smooth'})">
  <svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M18 15l-6-6-6 6"/></svg>
</button>

<section class="sec" id="barang-sec">
  <div class="sec-hdr fi">
    <div class="sec-label">
      <div class="sec-label-bar" style="background:linear-gradient(180deg,#7c3aed,#a78bfa)"></div>
      <span class="sec-label-txt">Inventory</span>
    </div>
    <h2 class="sec-title">Data Barang</h2>
    <p class="sec-sub">Inventaris perangkat IT ·</p>
  </div>
  <div class="card fi">
    <div class="card-h">
      <div>
        <div class="card-t">Daftar Inventaris Perangkat</div>
        <div class="card-s" id="barang-count-lbl">Menampilkan 1–10 dari <?php echo count($barang_arr);?> data ·</div>
      </div>
      <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">

        <!-- TAMBAHAN: Print Semua Barcode -->
        <button class="bm-btn-all" style="width:auto;margin-top:0;border-radius:100px;padding:8px 16px" onclick="printAllBarcodes()">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
          Print Semua
        </button>
        <?php if($barang_alert > 0): ?>
        <button class="alert-btn" onclick="openStockModal()" title="Lihat peringatan stok">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
          Peringatan Stok
          <span class="abadge"><?php echo $barang_alert;?></span>
        </button>
        <?php endif; ?>
        <div class="rotag">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>
          Lihat Saja
        </div>
      </div>
    </div>
    <div style="padding:16px 20px 0">
      <div class="search-box">
        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
        <input type="text" id="barang-search" placeholder="Cari nama, kode, lokasi, atau jenis…" oninput="filterBarang()">
      </div>
    </div>
    <div class="bgrid" id="barang-grid">
      <?php
      foreach($barang_arr as $b):
        $stok  = (int)($b['stok'] ?? 0);
        if($stok === 0)     { $kc='r'; $kl='Stok Kosong'; }
        elseif($stok <= 1)  { $kc='p'; $kl='Perlu Restock'; }
        else                { $kc='a'; $kl=$stok.' Unit'; }
        $nm   = htmlspecialchars($b['nama_barang'] ?? '—');
        $kb   = htmlspecialchars($b['kode_barang'] ?? '');
        $lk   = htmlspecialchars($b['lokasi'] ?? '');
        $jns  = htmlspecialchars($b['jenis'] ?? '');
        $srch = strtolower($nm.' '.$kb.' '.$lk.' '.$jns);
        /* Buat barcode value: kode_barang jika ada, fallback ke id */
        $bc_val = !empty($b['kode_barang']) ? $b['kode_barang'] : 'BRG-'.str_pad($b['id_barang'] ?? rand(100,999), 6, '0', STR_PAD_LEFT);
      ?>
      <div class="bc" data-search="<?php echo htmlspecialchars($srch);?>"
           data-kode="<?php echo htmlspecialchars($bc_val);?>"
           data-nama="<?php echo $nm;?>"
           data-lokasi="<?php echo $lk;?>"
           data-jenis="<?php echo $jns;?>"
           data-stok="<?php echo $stok;?>"
           data-stok-kelas="<?php echo $kc;?>"
           data-stok-label="<?php echo $kl;?>"
           style="display:none">
        <div class="bc-ic"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/></svg></div>
        <div class="bc-name"><?php echo $nm;?></div>
        <div class="bc-fields">
          <?php if($kb):?><div class="bcf"><span class="bcf-l">Kode</span><span class="bcf-v"><?php echo $kb;?></span></div><?php endif;?>
          <?php if($lk):?><div class="bcf"><span class="bcf-l">Lokasi</span><span class="bcf-v"><?php echo $lk;?></span></div><?php endif;?>
          <?php if($jns):?><div class="bcf"><span class="bcf-l">Jenis</span><span class="bcf-v"><?php echo $jns;?></span></div><?php endif;?>
          <div class="bcf"><span class="bcf-l">Stok</span><span class="bcf-v" style="font-weight:800;color:<?php echo $stok===0?'#be123c':($stok<=1?'#c2410c':'#15803d');?>"><?php echo $stok;?> unit</span></div>
        </div>
        <div class="bcst <?php echo $kc;?>"><span class="bcst-dot"></span><?php echo $kl;?></div>
       
        <!-- TAMBAHAN: Tombol Print Barcode per item -->
        <button class="bc-print-btn" onclick="openBarcodeModal(this.closest('.bc'))">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="3" width="5" height="5" rx="1"/><rect x="16" y="3" width="5" height="5" rx="1"/><rect x="3" y="16" width="5" height="5" rx="1"/><path d="M21 16h-3a2 2 0 00-2 2v3M21 21v.01M13 3v3M13 9v.01M13 13h5M13 17v3M3 13h5M9 13v5"/></svg>
          Print Barcode
        </button>
      </div>
      <?php endforeach;?>
    </div>
    <div id="barang-empty" class="empty-state" style="display:none">
      <svg fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
      Tidak ada barang yang cocok dengan pencarian.
    </div>
    <div class="pagination" id="barang-pagination">
      <div class="pg-info" id="pg-info">–</div>
      <div class="pg-btns" id="pg-btns"></div>
    </div>
  </div>
</section>

  <!-- ═══ RIWAYAT ═══ -->
  <section class="sec" id="riwayat-sec">
    <div class="sec-hdr fi">
      <div class="sec-label">
        <div class="sec-label-bar" style="background:linear-gradient(180deg,#059669,#34d399)"></div>
        <span class="sec-label-txt">History</span>
      </div>
      <h2 class="sec-title">Riwayat Service</h2>
      <p class="sec-sub">Timeline service yang sudah selesai dikerjakan</p>
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:start">
      <div class="card fi">
        <div class="card-h"><div><div class="card-t">Timeline Riwayat</div><div class="card-s">50 riwayat terbaru</div></div></div>
        <div class="tl">
          <div class="tl-ln"></div>
          <?php if(mysqli_num_rows($riwayat)==0):?>
            <div class="empty-state">Belum ada riwayat service.</div>
          <?php else: while($r=mysqli_fetch_assoc($riwayat)):?>
          <div class="tl-item">
            <div class="tl-dot"><svg fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><polyline points="20 6 9 17 4 12"/></svg></div>
            <div class="tl-bd">
              <div class="tl-name"><?php echo htmlspecialchars($r['nama_perangkat']);?></div>
              <div class="tl-meta">
                <span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg><?php echo date('d M Y',strtotime($r['tanggal_maintenance']));?></span>
                <?php if(!empty($r['jenis'])):?><span><?php echo htmlspecialchars($r['jenis']);?></span><?php endif;?>
                <?php if(!empty($r['lokasi'])):?><span><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z"/><circle cx="12" cy="10" r="3"/></svg><?php echo htmlspecialchars($r['lokasi']);?></span><?php endif;?>
              </div>
            </div>
          </div>
          <?php endwhile; endif;?>
        </div>
      </div>
      <div class="card fi" style="animation-delay:.15s">
        <div class="card-h">
          <div><div class="card-t">Detail Bukti Service</div><div class="card-s">Foto & tanda tangan pelaksana</div></div>
          <div class="rotag"><svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>Lihat Saja</div>
        </div>
        <div class="twrap">
          <table>
            <thead><tr><th>Perangkat</th><th>Tanggal</th><th>Foto</th><th>TTD</th></tr></thead>
            <tbody>
            <?php if(mysqli_num_rows($riwayat2)==0):?>
              <tr><td colspan="4" class="empty-state">Belum ada data.</td></tr>
            <?php else: while($r=mysqli_fetch_assoc($riwayat2)):
              $fs=!empty($r['foto_bukti'])?$foto_base.htmlspecialchars($r['foto_bukti']):'';
            ?>
              <tr>
                <td><div class="dr"><span class="dd"></span><span style="font-size:12px;font-weight:600"><?php echo htmlspecialchars($r['nama_perangkat']);?></span></div></td>
                <td style="font-size:11px;color:var(--t2);white-space:nowrap"><?php echo date('d M Y',strtotime($r['tanggal_maintenance']));?></td>
                <td><?php if($fs):?><img src="<?php echo $fs;?>" class="thumb" onclick="openLb(this.src)"><?php else:?><span class="ec">—</span><?php endif;?></td>
                <td>
                  <?php if(!empty($r['tanda_tangan_pelaksana'])):?><img src="<?php echo htmlspecialchars($r['tanda_tangan_pelaksana']);?>" class="ttd" onclick="openLb(this.src)" style="margin-bottom:3px"><?php endif;?>
                  <?php if(!empty($r['tanda_tangan_pj'])):?><img src="<?php echo htmlspecialchars($r['tanda_tangan_pj']);?>" class="ttd" onclick="openLb(this.src)"><?php endif;?>
                  <?php if(empty($r['tanda_tangan_pelaksana'])&&empty($r['tanda_tangan_pj'])):?><span class="ec">—</span><?php endif;?>
                </td>
              </tr>
            <?php endwhile; endif;?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>

  <footer class="footer">
    <div class="footer-l">
      <img src="/pemeliharaan_monitoring/nexora.jpg" alt="PJB" class="footer-logo">
      <div class="footer-copy"><strong>Sistem Monitoring Pemeliharaan IT</strong><br>PT Nexora Teknologi Nusantara &copy; <?php echo date('Y');?> · Hak cipta dilindungi · Dibuat untuk efisiensi kerja</div>
    </div>
    <div class="footer-r">
      <span class="fbadge">Staff Portal</span>
      <span class="fbadge">Read Only</span>
      <span class="fbadge" id="ftime"></span>
    </div>
  </footer>
</div>

<!-- ════ STOCK ALERT MODAL ════ -->
<div class="modal-overlay" id="stockModal" onclick="handleOverlayClick(event)">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-header-top">
        <div style="display:flex;align-items:center;gap:12px">
          <div class="modal-icon">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
              <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
          </div>
          <div>
            <div class="modal-title">⚠️ Peringatan Stok</div>
            <div class="modal-sub">Barang berikut perlu segera diperhatikan</div>
          </div>
        </div>
        <button class="modal-close" onclick="closeStockModal()">✕</button>
      </div>
      <div class="modal-stats">
        <div class="mstat kosong">
          <div class="mstat-n"><?php echo $total_kosong; ?></div>
          <div class="mstat-l">Stok Kosong</div>
        </div>
        <div class="mstat restock">
          <div class="mstat-n"><?php echo $total_restock; ?></div>
          <div class="mstat-l">Perlu Restock</div>
        </div>
      </div>
    </div>
    <div class="modal-body">

      <?php $kosong_list = array_filter($barang_arr, function($b){ return (int)($b['stok']??0) === 0; }); ?>
      <?php if(count($kosong_list) > 0): ?>
      <div class="modal-section kosong-sec">
        <div class="modal-section-title">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
          </svg>
          Stok Kosong (0 unit)
        </div>
        <?php foreach($kosong_list as $b): ?>
        <div class="modal-item kosong">
          <div class="mi-icon">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/>
              <path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/>
            </svg>
          </div>
          <div class="mi-body">
            <div class="mi-name"><?php echo htmlspecialchars($b['nama_barang']); ?></div>
            <div class="mi-meta"><?php echo htmlspecialchars($b['kode_barang']??''); ?> · <?php echo htmlspecialchars($b['lokasi']??'—'); ?></div>
          </div>
          <span class="mi-badge">KOSONG</span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <?php $restock_list = array_filter($barang_arr, function($b){ $s=(int)($b['stok']??0); return $s>0 && $s<=1; }); ?>
      <?php if(count($restock_list) > 0): ?>
      <div class="modal-section restock-sec">
        <div class="modal-section-title">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path d="M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
            <line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>
          </svg>
          Perlu Restock (≤ 1 unit)
        </div>
        <?php foreach($restock_list as $b): ?>
        <div class="modal-item restock">
          <div class="mi-icon">
            <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/>
              <path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/>
            </svg>
          </div>
          <div class="mi-body">
            <div class="mi-name"><?php echo htmlspecialchars($b['nama_barang']); ?></div>
            <div class="mi-meta"><?php echo htmlspecialchars($b['kode_barang']??''); ?> · <?php echo htmlspecialchars($b['lokasi']??'—'); ?> · Sisa <?php echo (int)$b['stok']; ?> unit</div>
          </div>
          <span class="mi-badge">RESTOCK</span>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

    </div>
    <div class="modal-footer">
      <button class="modal-footer-btn" onclick="closeStockModal(); goTo('barang-sec')">
        <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
          <path d="M20 7H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V9a2 2 0 00-2-2z"/>
          <path d="M16 21V5a2 2 0 00-2-2h-4a2 2 0 00-2 2v16"/>
        </svg>
        Lihat Data Barang
      </button>
    </div>
  </div>
</div>

<!-- ════ BARCODE MODAL ════ -->
<div class="barcode-modal-overlay" id="barcodeModal" onclick="handleBarcodeOverlayClick(event)">
  <div class="barcode-modal">
    <div class="bm-header">
      <div>
        <div class="bm-title">QR Code Barang</div>
        <div class="bm-sub" id="bm-subtitle">—</div>
      </div>
      <button class="bm-close" onclick="closeBarcodeModal()">✕</button>
    </div>
    <div class="bm-body">
      <div class="bm-barcode-wrap">
        <div id="bm-qr-canvas"></div>
        <div class="bm-qr-labels">
          <span class="bm-qr-label" id="bm-kode-label">—</span>
        </div>
        <div class="bm-qr-scan-hint">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2"/>
            <rect x="7" y="7" width="10" height="10" rx="1"/>
          </svg>
          Scan untuk melihat detail barang
        </div>
      </div>
      <div class="bm-info">
        <div class="bm-info-row"><span class="bm-info-label">Kode</span><span class="bm-info-val" id="bm-kode">—</span></div>
        <div class="bm-info-row"><span class="bm-info-label">Nama</span><span class="bm-info-val" id="bm-nama">—</span></div>
        <div class="bm-info-row"><span class="bm-info-label">Lokasi</span><span class="bm-info-val" id="bm-lokasi">—</span></div>
        <div class="bm-info-row"><span class="bm-info-label">Jenis</span><span class="bm-info-val" id="bm-jenis">—</span></div>
        <div class="bm-info-row" style="border-bottom:none"><span class="bm-info-label">Stok</span><span id="bm-stok-wrap">—</span></div>
      </div>
      <div class="bm-actions">
        <button class="bm-btn bm-btn-print" onclick="doPrintSingle()">
          <svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <polyline points="6 9 6 2 18 2 18 9"/>
            <path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/>
            <rect x="6" y="14" width="12" height="8"/>
          </svg>
          Print QR Ini
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ════ PRINT AREA SINGLE ════ -->
<div id="print-single-wrapper" style="display:none">
  <div class="ps-card">
    <div class="ps-logo">PT Nexora Teknologi Nusantara<br>IT Maintenance</div>
    <hr class="ps-divider">
    <div class="ps-nama"   id="ps-nama"></div>
    <div class="ps-lokasi" id="ps-lokasi"></div>
    <hr class="ps-divider">
    <div class="ps-kode-label">Kode Barang</div>
    <div class="ps-kode" id="ps-kode"></div>
    <div class="ps-qr"   id="ps-qrcode"></div>
    <div class="ps-scan">Scan QR Code untuk melihat informasi stok barang</div>
  </div>
</div>

<!-- ════ PRINT AREA ALL ════ -->
<div id="print-all-wrapper" style="display:none"></div>

<!-- ══════════════════════════════════════
     PRINT STYLESHEET SINGLE
══════════════════════════════════════ -->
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
    .ps-logo { font-size: 8px; font-weight: 600; color: #777; font-family: sans-serif; letter-spacing: .04em; display: block; margin-top: 0.8mm; margin-bottom: 0.1mm; line-height: 1.25; white-space: normal; width: 100%; }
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

<!-- ══════════════════════════════════════
     PRINT STYLESHEET ALL — A4 Portrait, 4 kolom × 5 baris
══════════════════════════════════════ -->
<style id="print-style-all" media="not all">
@page { size:A4 portrait; margin:0; }
@media print {
    * { -webkit-print-color-adjust:exact !important; print-color-adjust:exact !important; }
    html,body { margin:0; padding:0; background:white; width:210mm; overflow:visible; }
    body > * { display:none !important; }
    #print-all-wrapper { display:block !important; }
    #print-all-wrapper {
        position:absolute; top:0; left:0; width:210mm;
        background:white; overflow:visible;
    }
    .pa-page {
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
    .pa-page:last-child { page-break-after:avoid; break-after:avoid; }
    .pa-header { text-align:center; margin-bottom:2mm; font-size:7px; color:#444; font-family:sans-serif; line-height:1.4; flex-shrink:0; }
    .pa-header h2 { font-size:9px; font-weight:700; color:#000; margin-bottom:1px; }
    .pa-grid {
        display:grid;
        grid-template-columns:repeat(4, 1fr);
        grid-template-rows:repeat(4, 1fr);
        gap:2mm;
        width:100%;
        flex:1;
        min-height:0;
        max-height:255mm;
    }
    .pa-card {
        border:1px solid #2a2a2a; border-radius:2px;
        padding:0.5mm 1mm; text-align:center;
        page-break-inside:avoid; break-inside:avoid;
        background:white; width:100%; overflow:hidden;
        box-sizing:border-box; display:flex; flex-direction:column;
        align-items:center; justify-content:center; gap:0; min-height:0;
    }
    .pa-logo { font-size:8px; font-weight:600; color:#777; font-family:sans-serif; letter-spacing:.04em; display:block; margin-top:0.8mm; margin-bottom:0.1mm; line-height:1.25; white-space:normal; width:100%; }
    .pa-divider { border:none; border-top:.4px dashed #bbb; margin:0.1mm 0; display:block; width:90%; }
    .pa-nama { font-size: 7px; font-weight: 700; line-height: 1.4; font-family: sans-serif; overflow: hidden; width: 100%; word-break: break-word; color: #000; margin: 0.2mm 0; display: block; max-height: 14mm; }
    .pa-lokasi { font-size:8px; color:#555; font-family:sans-serif; display:block; overflow:hidden; white-space:nowrap; text-overflow:ellipsis; width:100%; line-height:1.5; margin-bottom:0.1mm; }
    .pa-kode-label { font-size:7px; color:#888; margin-top:0.1mm; text-transform:uppercase; letter-spacing:.07em; font-family:sans-serif; display:block; line-height:1.1; }
    .pa-kode { font-size:7px; font-weight:700; font-family:monospace; letter-spacing:.1em; display:block; color:#000; line-height:1.3; margin-bottom:0; }
    .pa-qr { display:flex; justify-content:center; align-items:center; flex:0 0 auto; width:100%; padding:0 0.5mm; }
    .pa-qr canvas, .pa-qr img { width:90% !important; height:auto !important; max-width:130px; max-height:130px; display:block; }
    .pa-scan { font-size:6px; color:#5f5f5f; font-family:sans-serif; display:block; line-height:1.5; margin-top:1mm; margin-bottom:1mm; white-space:nowrap; }
}
</style>
<?php


/*
 * ============================================================
 *  JS SECTION — Ganti semua JS lama dari /* QR MODAL * /
 *  sampai akhir </script> dengan blok berikut.
 *
 *  PENTING: Juga ganti CDN di <head> menjadi:
 *  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
 * ============================================================
 */

?>
<script>

/* ── WARN TOOLTIP ── */
function showWarn(e, msg) {
  var t = document.getElementById('warnTooltip');
  t.textContent = msg;
  t.classList.add('show');
  var x = e.clientX + 12, y = e.clientY - 10;
  if (x + 270 > window.innerWidth) x = e.clientX - 270;
  t.style.left = x + 'px'; t.style.top = y + 'px';
}
function hideWarn() { document.getElementById('warnTooltip').classList.remove('show'); }

/* ── PARTIKEL ── */
(function(){
  var c=document.getElementById('hpts'); if(!c) return;
  var colors=['rgba(74,128,245,.7)','rgba(0,201,160,.7)','rgba(167,139,250,.6)','rgba(245,158,11,.6)'];
  for(var i=0;i<36;i++){
    var p=document.createElement('div'), sz=Math.random()*3+1;
    p.className='hp';
    p.style.cssText='width:'+sz+'px;height:'+sz+'px;background:'+colors[i%4]+';left:'+Math.random()*100+'%;bottom:-10px;animation-duration:'+(Math.random()*18+14)+'s;animation-delay:-'+(Math.random()*22)+'s;';
    c.appendChild(p);
  }
})();

/* ── CLOCK ── */
function ck(){
  var d=new Date();
  var t=d.toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit',second:'2-digit'});
  ['ltime','ftime'].forEach(function(id){var e=document.getElementById(id); if(e) e.textContent=t;});
} ck(); setInterval(ck,1000);

/* ── SCROLL TO ── */
function goTo(id){
  var el=document.getElementById(id); if(!el) return;
  var nh=document.getElementById('mainNav').offsetHeight;
  window.scrollTo({top:el.getBoundingClientRect().top+pageYOffset-nh-8,behavior:'smooth'});
}

/* ── NAV ACTIVE ── */
var secs=['hero','stats-sec','jadwal-sec','barang-sec','riwayat-sec'];
var nls=document.querySelectorAll('.nl');
window.addEventListener('scroll',function(){
  var nav=document.getElementById('mainNav');
  nav.classList.toggle('scrolled',scrollY>50);
  var sp=pageYOffset+120, ai=0;
  secs.forEach(function(id,i){var s=document.getElementById(id); if(!s) return; if(sp>=s.offsetTop) ai=i;});
  var ni=ai===1?0:ai===2?1:ai===3?2:ai===4?3:0;
  nls.forEach(function(l,i){l.classList.toggle('active',i===ni);});
  document.getElementById('stb').classList.toggle('show',scrollY>400);
},{passive:true});

/* ── HERO COUNTER ── */
(function(){
  document.querySelectorAll('.cn-h').forEach(function(el){
    var t=parseInt(el.getAttribute('data-t'))||0, s=16, steps=700/s, inc=t/steps, cur=0;
    var iv=setInterval(function(){cur+=inc; if(cur>=t){cur=t;clearInterval(iv);} el.textContent=Math.round(cur);},s);
  });
})();

/* ── STATS COUNTER + RING + BAR ── */
var counted=false;
window.addEventListener('scroll',function(){
  if(counted) return;
  var ss=document.getElementById('stats-sec'); if(!ss) return;
  if(scrollY+innerHeight>ss.offsetTop+80){
    counted=true;
    document.querySelectorAll('.cnum').forEach(function(el){
      var t=parseInt(el.getAttribute('data-t'))||0, s=16, steps=1100/s, inc=t/steps, cur=0;
      var iv=setInterval(function(){cur+=inc; if(cur>=t){cur=t;clearInterval(iv);} el.textContent=Math.round(cur);},s);
    });
    document.querySelectorAll('.pbar').forEach(function(b){b.style.width=b.getAttribute('data-w')+'%';});
    document.querySelectorAll('.prog-ring-fill').forEach(function(ring){
      var pct=parseFloat(ring.getAttribute('data-pct'))||0;
      var circ=2*Math.PI*22;
      ring.style.strokeDasharray=circ;
      ring.style.strokeDashoffset=circ*(1-pct/100);
    });
  }
},{passive:true});

/* ── TIMELINE REVEAL ── */
function revTl(){
  document.querySelectorAll('.tl-item').forEach(function(el,i){
    if(el.getBoundingClientRect().top<innerHeight-40)
      setTimeout(function(){el.classList.add('vis');},i*55);
  });
}
window.addEventListener('scroll',revTl,{passive:true}); revTl();

/* ── LIGHTBOX ── */
function openLb(src){document.getElementById('lb-img').src=src; document.getElementById('lb').classList.add('open');}
function closeLb(){document.getElementById('lb').classList.remove('open');}
window.addEventListener('keydown',function(e){
  if(e.key==='Escape'){closeLb(); closeStockModal(); closeBarcodeModal();}
});

/* ── STOCK MODAL ── */
function openStockModal(){
  var m=document.getElementById('stockModal');
  if(m){m.classList.add('open'); document.body.style.overflow='hidden';}
}
function closeStockModal(){
  var m=document.getElementById('stockModal');
  if(m){m.classList.remove('open'); document.body.style.overflow='';}
}
function handleOverlayClick(e){
  if(e.target===document.getElementById('stockModal')) closeStockModal();
}
<?php if($barang_alert > 0): ?>
window.addEventListener('DOMContentLoaded',function(){ setTimeout(openStockModal,1000); });
<?php endif; ?>

/* ── TOGGLE SELESAI ── */
var selesaiVisible=true;
function toggleSelesai(){
  selesaiVisible=!selesaiVisible;
  var btn=document.getElementById('toggleSelesaiBtn');
  var rows=document.querySelectorAll('tr.row-selesai');
  var divRow=document.getElementById('selesai-divider-row');
  rows.forEach(function(tr){tr.style.display=selesaiVisible?'':'none';});
  if(divRow) divRow.style.display=selesaiVisible?'':'none';
  if(selesaiVisible){
    btn.innerHTML='<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg> Sembunyikan Selesai <svg class="chevron" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>';
    btn.classList.remove('collapsed');
  } else {
    btn.innerHTML='<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 11-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg> Tampilkan Selesai <svg class="chevron" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M6 9l6 6 6-6"/></svg>';
    btn.classList.add('collapsed');
  }
}

/* ── JADWAL SEARCH ── */
function filterJadwal(){
  var q=document.getElementById('jadwal-search').value.toLowerCase().trim();
  var allRows=document.querySelectorAll('#jadwal-tbody tr.row-aktif, #jadwal-tbody tr.row-selesai');
  var divRow=document.getElementById('selesai-divider-row');
  var visAktif=0, visSelesai=0;
  allRows.forEach(function(tr){
    var txt=tr.textContent.toLowerCase();
    var isSelesai=tr.classList.contains('row-selesai');
    var show=!q||txt.includes(q);
    if(isSelesai&&!selesaiVisible&&!q) show=false;
    tr.style.display=show?'':'none';
    if(show){if(isSelesai) visSelesai++; else visAktif++;}
  });
  if(divRow) divRow.style.display=(visSelesai>0)?'':'none';
  var total=visAktif+visSelesai;
  var lbl=document.getElementById('jadwal-count-lbl');
  if(q){lbl.textContent='Ditemukan '+total+' hasil · '+visAktif+' aktif, '+visSelesai+' selesai';}
  else{lbl.textContent='<?php echo count($jadwal_aktif_arr); ?> aktif & <?php echo count($jadwal_selesai_arr); ?> selesai · Urutan A–Z';}
  document.getElementById('jadwal-empty').style.display=(total===0&&q)?'block':'none';
}

/* ══════════════════════════════════════════════════════════
   BARANG PAGINATION + SEARCH
══════════════════════════════════════════════════════════ */
var BARANG_PER_PAGE=10;
var barangPage=1;
var barangFiltered=[];

function initBarang(){
  barangFiltered=Array.from(document.querySelectorAll('#barang-grid .bc'));
  renderBarang();
}
function filterBarang(){
  var q=document.getElementById('barang-search').value.toLowerCase().trim();
  var cards=Array.from(document.querySelectorAll('#barang-grid .bc'));
  barangFiltered=q?cards.filter(function(c){return c.getAttribute('data-search').includes(q);}):cards;
  barangPage=1; renderBarang();
}
function renderBarang(){
  var cards=Array.from(document.querySelectorAll('#barang-grid .bc'));
  cards.forEach(function(c){c.style.display='none';});
  var total=barangFiltered.length;
  var totalPages=Math.max(1,Math.ceil(total/BARANG_PER_PAGE));
  if(barangPage>totalPages) barangPage=totalPages;
  var start=(barangPage-1)*BARANG_PER_PAGE;
  var end=Math.min(start+BARANG_PER_PAGE,total);
  barangFiltered.slice(start,end).forEach(function(c){c.style.display='';});
  document.getElementById('barang-empty').style.display=(total===0)?'block':'none';
  var lbl=document.getElementById('barang-count-lbl');
  lbl.textContent=total===0?'Tidak ada data':'Menampilkan '+(start+1)+'–'+end+' dari '+total+' data · Urutan A–Z';
  var pgInfo=document.getElementById('pg-info');
  var pgBtns=document.getElementById('pg-btns');
  pgInfo.textContent='Halaman '+barangPage+' dari '+totalPages;
  var html='';
  html+='<button class="pg-btn" onclick="goBarangPage('+(barangPage-1)+')" '+(barangPage===1?'disabled':'')+' title="Sebelumnya"><svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M15 18l-6-6 6-6"/></svg></button>';
  var sp=Math.max(1,barangPage-2), ep=Math.min(totalPages,sp+4);
  if(sp>1){html+='<button class="pg-btn" onclick="goBarangPage(1)">1</button>'; if(sp>2) html+='<button class="pg-btn" disabled style="border:none;cursor:default">…</button>';}
  for(var i=sp;i<=ep;i++){html+='<button class="pg-btn'+(i===barangPage?' active':'')+'" onclick="goBarangPage('+i+')">'+i+'</button>';}
  if(ep<totalPages){if(ep<totalPages-1) html+='<button class="pg-btn" disabled style="border:none;cursor:default">…</button>'; html+='<button class="pg-btn" onclick="goBarangPage('+totalPages+')">'+totalPages+'</button>';}
  html+='<button class="pg-btn" onclick="goBarangPage('+(barangPage+1)+')" '+(barangPage===totalPages?'disabled':'')+' title="Berikutnya"><svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path d="M9 18l6-6-6-6"/></svg></button>';
  pgBtns.innerHTML=html;
  document.getElementById('barang-pagination').style.display=(totalPages<=1&&total<=BARANG_PER_PAGE)?'none':'flex';
}
function goBarangPage(p){
  var totalPages=Math.max(1,Math.ceil(barangFiltered.length/BARANG_PER_PAGE));
  if(p<1||p>totalPages) return;
  barangPage=p; renderBarang();
  var sec=document.getElementById('barang-sec');
  if(sec) window.scrollTo({top:sec.getBoundingClientRect().top+pageYOffset-80,behavior:'smooth'});
}
window.addEventListener('DOMContentLoaded',function(){ initBarang(); });

/* ══════════════════════════════════════════════════════════
   QR HELPERS
══════════════════════════════════════════════════════════ */
function buildQrText(nama, kode, jenis, lokasi, stok) {
  return 'Nama Barang : ' + nama +
         '\nKode Barang : ' + kode +
         '\nJenis       : ' + (jenis||'-') +
         '\nLokasi      : ' + (lokasi||'-') +
         '\nStok        : ' + stok + ' unit';
}
function escHtml(str) {
  var d=document.createElement('div');
  d.appendChild(document.createTextNode(str||''));
  return d.innerHTML;
}

/* ══════════════════════════════════════════════════════════
   BARCODE MODAL (single preview)
══════════════════════════════════════════════════════════ */
var currentBarang = {};

function openBarcodeModal(card) {
  currentBarang = {
    kode:      card.getAttribute('data-kode')       || '',
    nama:      card.getAttribute('data-nama')       || '—',
    lokasi:    card.getAttribute('data-lokasi')     || '',
    jenis:     card.getAttribute('data-jenis')      || '',
    stok:      card.getAttribute('data-stok')       || '0',
    stokKelas: card.getAttribute('data-stok-kelas') || 'a',
    stokLabel: card.getAttribute('data-stok-label') || '',
  };

  document.getElementById('bm-subtitle').textContent   = currentBarang.nama;
  document.getElementById('bm-kode-label').textContent = currentBarang.kode || '—';
  document.getElementById('bm-kode').textContent       = currentBarang.kode || '—';
  document.getElementById('bm-nama').textContent       = currentBarang.nama || '—';
  document.getElementById('bm-lokasi').textContent     = currentBarang.lokasi || '—';
  document.getElementById('bm-jenis').textContent      = currentBarang.jenis  || '—';

  var s  = parseInt(currentBarang.stok) || 0;
  var kc = currentBarang.stokKelas || (s===0?'r':s<=1?'p':'a');
  var kl = currentBarang.stokLabel || (s===0?'Stok Kosong':s<=1?'Perlu Restock':s+' Unit');
  document.getElementById('bm-stok-wrap').innerHTML =
    '<span class="bm-stok-badge '+kc+'">' +
      '<span style="width:6px;height:6px;border-radius:50%;background:currentColor;display:inline-block;margin-right:5px"></span>' +
      kl + '</span>';

  /* Render QR preview */
  var wrap = document.getElementById('bm-qr-canvas');
  wrap.innerHTML = '';
  new QRCode(wrap, {
    text: buildQrText(currentBarang.nama, currentBarang.kode, currentBarang.jenis, currentBarang.lokasi, currentBarang.stok),
    width:200, height:200, colorDark:'#000000', colorLight:'#ffffff',
    correctLevel: QRCode.CorrectLevel.M
  });

  document.getElementById('barcodeModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeBarcodeModal() {
  document.getElementById('barcodeModal').classList.remove('open');
  document.body.style.overflow = '';
}
function handleBarcodeOverlayClick(e) {
  if(e.target===document.getElementById('barcodeModal')) closeBarcodeModal();
}

/* ══════════════════════════════════════════════════════════
   PRINT SINGLE  (identik dengan data_barang.php → doPrint)
══════════════════════════════════════════════════════════ */
function doPrintSingle() {
    const { kode, nama, jenis, lokasi, stok } = currentBarang;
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

/* ══════════════════════════════════════════════════════════
   PRINT ALL  (identik dengan data_barang.php → doPrintAll)
══════════════════════════════════════════════════════════ */
/* Data semua barang dari PHP (sama persis seperti di admin) */
var allBarangData = <?php
  echo json_encode(array_map(function($b){
    return [
      'kode'   => $b['kode_barang'],
      'nama'   => $b['nama_barang'],
      'jenis'  => $b['jenis'] ?? '',
      'lokasi' => $b['lokasi'] ?? '',
      'stok'   => (int)($b['stok'] ?? 0),
    ];
  }, $barang_arr));
?>;

var PRINT_DATE_STAFF = new Date().toLocaleDateString('id-ID', {day:'2-digit',month:'2-digit',year:'numeric'}) + ' ' + new Date().toLocaleTimeString('id-ID',{hour:'2-digit',minute:'2-digit'});

function createCardToGrid(item, index, grid) {
  return new Promise(function(resolve) {
    var safeId = 'paqr_' + index;
    var card = document.createElement('div');
    card.className = 'pa-card';
    card.innerHTML =
      '<div class="pa-logo">PT Nexora Teknologi Nusantara<br>IT Maintenance</div>' +
      '<hr class="pa-divider">' +
      '<span class="pa-nama">'       + escHtml(item.nama)   + '</span>' +
      '<span class="pa-lokasi">'     + (item.lokasi ? '📍 ' + escHtml(item.lokasi) : '—') + '</span>' +
      '<hr class="pa-divider">' +
      '<span class="pa-kode-label">Kode Barang</span>' +
      '<span class="pa-kode">'       + escHtml(item.kode)   + '</span>' +
      '<div class="pa-qr" id="'      + safeId               + '"></div>' +
      '<span class="pa-scan">Scan QR Code untuk melihat informasi stok barang</span>';
    grid.appendChild(card);

    var qrContainer = document.getElementById(safeId);
    try {
      new QRCode(qrContainer, {
        text: buildQrText(item.nama, item.kode, item.jenis, item.lokasi, item.stok),
        width: 120, height: 120,
        colorDark: '#000000', colorLight: '#ffffff',
        correctLevel: QRCode.CorrectLevel.M
      });
    } catch(e) { resolve(); return; }

    var attempts = 0;
    function waitForQr() {
      var canvas = qrContainer.querySelector('canvas');
      var img    = qrContainer.querySelector('img');
      if (canvas) { resolve(); return; }
      if (img) {
        if (img.complete && img.naturalWidth > 0) { resolve(); return; }
        img.onload = function() { resolve(); };
        img.onerror = function() { resolve(); };
        return;
      }
      if (++attempts < 60) setTimeout(waitForQr, 50); else resolve();
    }
    setTimeout(waitForQr, 30);
  });
}

async function printAllBarcodes() {
  if (allBarangData.length === 0) {
    alert('Tidak ada data barang untuk dicetak.');
    return;
  }

  var btn = document.querySelector('[onclick="printAllBarcodes()"]');
  var origHtml = btn ? btn.innerHTML : '';
  if (btn) {
    btn.disabled = true;
    btn.innerHTML =
      '<svg fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" ' +
      'style="width:14px;height:14px;animation:spin 1s linear infinite">' +
      '<path d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" opacity=".25"/>' +
      '<path d="M21 12a9 9 0 01-9 9"/></svg> Menyiapkan QR...';
  }

  var wrapper = document.getElementById('print-all-wrapper');
  wrapper.innerHTML = '';

  var ITEMS_PER_PAGE = 16;
  var totalPages = Math.ceil(allBarangData.length / ITEMS_PER_PAGE);
  var globalIndex = 0;

  for (var p = 0; p < totalPages; p++) {
    var page = document.createElement('div');
    page.className = 'pa-page';

    var headerDiv = document.createElement('div');
    headerDiv.className = 'pa-header';
    headerDiv.innerHTML =
      '<h2>PT Nexora Teknologi Nusantara — IT Maintenance</h2>' +
      '<div>Label QR Code Inventaris Barang &nbsp;|&nbsp; Dicetak: ' + PRINT_DATE_STAFF + '</div>' +
      '<div>Halaman ' + (p + 1) + ' / ' + totalPages + '</div>';
    page.appendChild(headerDiv);

    var grid = document.createElement('div');
    grid.className = 'pa-grid';
    page.appendChild(grid);
    wrapper.appendChild(page);

    var pageItems = allBarangData.slice(p * ITEMS_PER_PAGE, (p + 1) * ITEMS_PER_PAGE);
    for (var i = 0; i < pageItems.length; i++) {
      await createCardToGrid(pageItems[i], globalIndex, grid);
      globalIndex++;
    }
  }

  await new Promise(function(r) { setTimeout(r, 800); });

  document.getElementById('print-style-all').media    = 'print';
  document.getElementById('print-style-single').media = 'not all';

  await new Promise(function(r) { setTimeout(r, 150); });
  window.print();

  function restoreAll() {
    document.getElementById('print-style-all').media = 'not all';
    if (btn) {
      btn.disabled = false;
      btn.innerHTML = origHtml;
    }
  }
  window.addEventListener('afterprint', restoreAll, { once: true });
  setTimeout(restoreAll, 5000);
}
</script>
</body>
</html>