
<?php

$host = "localhost";
$user = "root";
$password = "";
$database = "toku_coffee";
$port = 3306;

$conn = new mysqli(
    $host,
    $user,
    $password,
    $database,
    $port
);

if ($conn->connect_error) {
    die("Koneksi database gagal: " . $conn->connect_error);
}

$conn->set_charset("utf8mb4");

/* Fitur tambahan: tabel baru, integrasi inventaris & keuangan otomatis */
$fiturTambahan = __DIR__ . '/fitur_tambahan.php';
if (is_file($fiturTambahan)) {
    require_once $fiturTambahan;
    ftBoot($conn);
}

?>
