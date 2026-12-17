<?php
$conn = mysqli_connect("localhost", "root", "", "pemeliharaan_monitoring");

if (!$conn) {
    die("Koneksi gagal: " . mysqli_connect_error());
}
?>