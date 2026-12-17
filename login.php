<?php
session_start();
$error      = '';
$is_locked  = false;

if (isset($_GET['error'])) {
    if ($_GET['error'] === 'wrong_password') {
        $sisa  = isset($_GET['sisa']) ? (int)$_GET['sisa'] : null;
        $error = 'Password yang Anda masukkan salah.';
        if ($sisa !== null && $sisa > 0) {
            $error .= ' Sisa percobaan: <strong>' . $sisa . 'x</strong>.';
        }
    } elseif ($_GET['error'] === 'user_not_found') {
        $sisa  = isset($_GET['sisa']) ? (int)$_GET['sisa'] : null;
        $error = 'Username tidak ditemukan.';
        if ($sisa !== null && $sisa > 0) {
            $error .= ' Sisa percobaan: <strong>' . $sisa . 'x</strong>.';
        }
    } elseif ($_GET['error'] === 'locked') {
        $menit     = isset($_GET['menit']) ? (int)$_GET['menit'] : 1;
        // Pakai secs (detik tepat) kalau ada, fallback ke menit*60
        $secs      = isset($_GET['secs']) ? (int)$_GET['secs'] : ($menit * 60);
        $is_locked = true;
        $error     = 'Akses dari perangkat ini dikunci sementara karena terlalu banyak percobaan login gagal. '
                   . 'Coba lagi dalam <strong>' . $menit . ' menit</strong>.';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Login — Sistem Pemeliharaan &amp; Monitoring</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&family=Sora:wght@300;400;600&display=swap" rel="stylesheet">

    <style>
        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        :root {
            --blue:         #1d5adc;
            --blue-light:   #4a86f7;
            --accent:       #1d5adc;
            --glass-border: rgba(26,93,200,0.15);
            --text:         #02103e;
            --muted:        #000000;
            --input-bg:     #f0f5ff;
            --input-focus:  #e4edff;
        }

        body {
            min-height: 100vh;
            margin: 0;
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: url('/pemeliharaan_monitoring/Background.jpg') no-repeat center center fixed;
            background-size: cover;
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }

        body::before {
            content: '';
            position: fixed;
            inset: 0;
            background: rgba(10, 25, 60, 0.65);
            pointer-events: none;
        }

        .card {
            position: relative;
            z-index: 1;
            width: 380px;
            padding: 44px 40px 40px;
            border-radius: 24px;
            background: #ffffff;
            border: 1px solid var(--glass-border);
            box-shadow:
                0 2px 8px  rgba(26,93,200,0.08),
                0 24px 60px rgba(20,40,90,0.22),
                0 0 0 1px  rgba(26,93,200,0.06);
            animation: cardIn 0.7s cubic-bezier(0.22,1,0.36,1) both;
        }

        @keyframes cardIn {
            from { opacity: 0; transform: translateY(32px) scale(0.97); }
            to   { opacity: 1; transform: translateY(0)    scale(1); }
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0; left: 10%; right: 10%;
            height: 3px;
            border-radius: 3px;
            background: linear-gradient(90deg, transparent, var(--blue-light), var(--blue), var(--blue-light), transparent);
        }

        .logo-wrap {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 28px;
            animation: fadeUp 0.6s 0.15s both;
        }

        .logo-wrap img {
            width: 220px;
            margin-bottom: 0px;
        }

        .badge-title {
            font-family: 'Sora', sans-serif;
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.18em;
            text-transform: uppercase;
            color: var(--accent);
            background: #e8f0fe;
            border: 1px solid #00214d;
            padding: 5px 14px;
            border-radius: 100px;
        }

        .heading {
            text-align: center;
            margin-bottom: 28px;
            animation: fadeUp 0.6s 0.25s both;
        }

        .heading h2 {
            font-size: 22px;
            font-weight: 700;
            color: var(--text);
            letter-spacing: -0.01em;
            line-height: 1.25;
            margin-bottom: 6px;
        }

        .heading p {
            font-size: 12.5px;
            color: var(--muted);
            font-weight: 400;
        }

        .divider {
            height: 1px;
            background: linear-gradient(90deg, transparent, #003e90, transparent);
            margin-bottom: 28px;
            animation: fadeUp 0.6s 0.3s both;
        }

        .form-group {
            margin-bottom: 14px;
            animation: fadeUp 0.6s both;
        }
        .form-group:nth-child(1) { animation-delay: 0.35s; }
        .form-group:nth-child(2) { animation-delay: 0.42s; }

        label {
            display: block;
            font-size: 11.5px;
            font-weight: 600;
            color: var(--muted);
            letter-spacing: 0.06em;
            text-transform: uppercase;
            margin-bottom: 7px;
        }

        .input-wrap {
            position: relative;
        }

        .input-wrap .icon {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #003e90;
            font-size: 15px;
            pointer-events: none;
            transition: color 0.25s;
        }

        .input-wrap input {
            width: 100%;
            padding: 12px 42px 12px 40px;
            background: var(--input-bg);
            border: 1.5px solid #003e90;
            border-radius: 12px;
            color: var(--text);
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 13.5px;
            font-weight: 400;
            outline: none;
            transition: border-color 0.25s, background 0.25s, box-shadow 0.25s;
        }

        .input-wrap input.input-locked {
            border-color: #e53e3e;
            background: #fff5f5;
            color: #9b2020;
        }

        .input-wrap input::placeholder { color: #003e90; }

        .input-wrap input:focus {
            border-color: var(--accent);
            background: var(--input-focus);
            box-shadow: 0 0 0 3px rgba(29,90,220,0.10);
        }

        .input-wrap:focus-within .icon { color: var(--accent); }

        .toggle-pw {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            background: none;
            border: none;
            cursor: pointer;
            color: #003e90;
            font-size: 15px;
            padding: 4px;
            transition: color 0.2s;
            display: flex;
            align-items: center;
        }
        .toggle-pw:hover { color: var(--accent); }
        .toggle-pw:disabled { opacity: 0.4; cursor: not-allowed; }

        .error-msg {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-top: 10px;
            padding: 10px 13px;
            border-radius: 10px;
            font-size: 12.5px;
            font-weight: 500;
            line-height: 1.55;
            animation: fadeUp 0.4s ease both;
        }

        .error-msg.type-error {
            background: #fff0f0;
            border: 1px solid #fca5a5;
            color: #c0392b;
        }

        .error-msg.type-locked {
            background: #fff7ed;
            border: 1px solid #fdba74;
            color: #9a3412;
        }

        .error-msg i {
            font-size: 14px;
            flex-shrink: 0;
            margin-top: 2px;
        }

        .lockout-timer {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 12px;
            padding: 11px 14px;
            background: #fff7ed;
            border: 1px solid #fdba74;
            border-radius: 10px;
            font-size: 13px;
            font-weight: 600;
            color: #9a3412;
            animation: fadeUp 0.4s ease both;
        }

        .lockout-timer i { font-size: 16px; }

        #countdown-text {
            font-variant-numeric: tabular-nums;
            letter-spacing: .04em;
            font-size: 15px;
            color: #c2410c;
        }

        .btn-login {
            width: 100%;
            margin-top: 8px;
            padding: 13px;
            border: none;
            border-radius: 12px;
            background: linear-gradient(135deg, var(--blue-light) 0%, var(--blue) 100%);
            color: #fff;
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-size: 14px;
            font-weight: 600;
            letter-spacing: 0.02em;
            cursor: pointer;
            position: relative;
            overflow: hidden;
            transition: transform 0.2s, box-shadow 0.2s, opacity 0.2s;
            box-shadow: 0 4px 20px rgba(29, 90, 220, 0.35);
            animation: fadeUp 0.6s 0.52s both;
        }

        .btn-login:disabled {
            opacity: 0.45;
            cursor: not-allowed;
            transform: none !important;
            box-shadow: none !important;
            background: linear-gradient(135deg, #f87171 0%, #dc2626 100%);
        }

        .btn-login::after {
            content: '';
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, rgba(255,255,255,0.18), transparent);
            opacity: 0;
            transition: opacity 0.2s;
        }

        .btn-login:not(:disabled):hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 28px rgba(29,90,220,0.45);
        }
        .btn-login:not(:disabled):hover::after { opacity: 1; }
        .btn-login:active { transform: translateY(0); }

        .card-footer {
            text-align: center;
            margin-top: 22px;
            font-size: 11px;
            color: var(--muted);
            animation: fadeUp 0.6s 0.6s both;
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(14px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @media (max-width: 440px) {
            .card { width: 92vw; padding: 36px 28px 32px; }
        }
    </style>
</head>

<body>
    <div class="card">

        <div class="logo-wrap">
            <img src="/pemeliharaan_monitoring/nexora.jpg" alt="Logo Nexora">
            <span class="badge-title">Pemeliharaan &amp; Monitoring</span>
        </div>

        <div class="heading">
            <h2>Selamat Datang</h2>
            <p>Masuk ke sistem untuk melanjutkan</p>
        </div>

        <div class="divider"></div>

        <form method="POST" action="proses_login.php" id="loginForm">

            <div class="form-group">
                <label for="username">Username</label>
                <div class="input-wrap">
                    <input
                        type="text"
                        id="username"
                        name="username"
                        placeholder="Masukkan username"
                        required
                        <?= $is_locked ? 'disabled' : '' ?>
                        class="<?= $is_locked ? 'input-locked' : '' ?>"
                        autocomplete="username"
                    >
                    <i class="bi bi-person icon"></i>
                </div>
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="input-wrap">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        placeholder="Masukkan password"
                        required
                        <?= $is_locked ? 'disabled' : '' ?>
                        class="<?= $is_locked ? 'input-locked' : '' ?>"
                        autocomplete="current-password"
                    >
                    <i class="bi bi-lock icon"></i>
                    <button
                        type="button"
                        class="toggle-pw"
                        onclick="togglePassword()"
                        aria-label="Tampilkan password"
                        <?= $is_locked ? 'disabled' : '' ?>
                    >
                        <i class="bi bi-eye" id="eyeIcon"></i>
                    </button>
                </div>

                <?php if ($error): ?>
                <div class="error-msg <?= $is_locked ? 'type-locked' : 'type-error' ?>">
                    <i class="bi <?= $is_locked ? 'bi-shield-lock-fill' : 'bi-exclamation-circle-fill' ?>"></i>
                    <span><?= $error ?></span>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($is_locked): ?>
            <div class="lockout-timer">
                <i class="bi bi-hourglass-split"></i>
                <span>Buka kunci dalam: <span id="countdown-text">--:--</span></span>
            </div>
            <?php endif; ?>

            <button
                type="submit"
                class="btn-login"
                id="btnLogin"
                <?= $is_locked ? 'disabled' : '' ?>
            >
                <?php if ($is_locked): ?>
                    <i class="bi bi-shield-lock" style="margin-right:7px;"></i>
                    Akses Dikunci
                <?php else: ?>
                    <i class="bi bi-box-arrow-in-right" style="margin-right:7px;"></i>
                    Masuk
                <?php endif; ?>
            </button>

        </form>

        <div class="card-footer">
            PT. Nexora Teknologi Nusantara
        </div>

    </div>

    <script>
        function togglePassword() {
            const pw   = document.getElementById('password');
            const icon = document.getElementById('eyeIcon');
            if (pw.type === 'password') {
                pw.type = 'text';
                icon.classList.replace('bi-eye', 'bi-eye-slash');
            } else {
                pw.type = 'password';
                icon.classList.replace('bi-eye-slash', 'bi-eye');
            }
        }

        <?php if ($is_locked): ?>
        (function () {
            // Pakai detik tepat dari server (secs), bukan estimasi dari menit
            let remaining = <?= $secs ?? ($menit * 60) ?>;

            const countdownEl = document.getElementById('countdown-text');

            function pad(n) { return String(n).padStart(2, '0'); }

            function tick() {
                if (remaining <= 0) {
                    // Waktu habis → redirect ke login bersih (tanpa parameter error)
                    window.location.href = 'login.php';
                    return;
                }
                const m = Math.floor(remaining / 60);
                const s = remaining % 60;
                countdownEl.textContent = pad(m) + ':' + pad(s);
                remaining--;
                setTimeout(tick, 1000);
            }
            tick();
        })();
        <?php endif; ?>
    </script>
</body>
</html>