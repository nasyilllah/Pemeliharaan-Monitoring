<?php
session_start();

// Catat logout ke login_log sebelum session dihapus
if (isset($_SESSION['username'], $_SESSION['role'])) {
    $conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");
    if ($conn) {
        mysqli_set_charset($conn, "utf8mb4");
        $u    = mysqli_real_escape_string($conn, $_SESSION['username']);
        $r    = mysqli_real_escape_string($conn, $_SESSION['role']);
        $id   = isset($_SESSION['id_user']) ? (int)$_SESSION['id_user'] : 'NULL';
        $ip   = mysqli_real_escape_string($conn, $_SERVER['REMOTE_ADDR'] ?? '');
        $ua   = mysqli_real_escape_string($conn, $_SERVER['HTTP_USER_AGENT'] ?? '');
        mysqli_query($conn,
            "INSERT INTO login_log (id_user, username, role, ip_address, user_agent, status)
             VALUES ($id, '$u', '$r', '$ip', '$ua', 'logout')"
        );
        mysqli_close($conn);
    }
}

session_destroy();
header("Location: login.php");
exit;
?>