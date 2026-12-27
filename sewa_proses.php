<?php
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth_guard.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

requireLogin('login.php');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$userRole = $_SESSION['role'] ?? '';

$idKendaraan = isset($_POST['id_kendaraan']) ? (int) $_POST['id_kendaraan'] : 0;
$tanggalMulai = trim($_POST['tanggal_mulai'] ?? '');
$tanggalSelesai = trim($_POST['tanggal_selesai'] ?? '');
$pakaiDriver = isset($_POST['pakai_driver']) && $_POST['pakai_driver'] === '1' ? 1 : 0;
$catatan = trim($_POST['catatan'] ?? '');

function redirectWithError(int $idKendaraan, string $tglMulai, string $tglSelesai, string $pesan): void
{
    $params = [
        'id' => $idKendaraan,
        'error' => $pesan,
    ];
    if ($tglMulai !== '') {
        $params['tgl_mulai'] = $tglMulai;
    }
    if ($tglSelesai !== '') {
        $params['tgl_selesai'] = $tglSelesai;
    }

    header('Location: detail_kendaraan.php?' . http_build_query($params));
    exit;
}

if ($idKendaraan <= 0) {
    header('Location: index.php');
    exit;
}

if ($userRole !== 'pelanggan') {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Hanya akun pelanggan yang dapat mengajukan penyewaan.');
}

// 1. Validasi tanggal
$d1 = DateTime::createFromFormat('Y-m-d', $tanggalMulai);
$d2 = DateTime::createFromFormat('Y-m-d', $tanggalSelesai);

$d1Valid = $d1 && $d1->format('Y-m-d') === $tanggalMulai;
$d2Valid = $d2 && $d2->format('Y-m-d') === $tanggalSelesai;

if (!$d1Valid || !$d2Valid) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Tanggal mulai dan tanggal selesai wajib diisi dengan format yang valid.');
}

$hariIni = new DateTime('today');
if ($d1 < $hariIni) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Tanggal mulai sewa tidak boleh sebelum hari ini.');
}

if ($d2 < $d1) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.');
}

$durasiHari = (int) $d1->diff($d2)->days + 1;

$conn = getDBConnection();
if (!$conn) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Koneksi basis data gagal.');
}

// 2. Ambil data kendaraan
$unitSql = 'SELECT id_kendaraan, tarif_per_hari, tarif_driver_per_hari, status_unit
            FROM kendaraan
            WHERE id_kendaraan = ?
            LIMIT 1';
$unitStmt = mysqli_prepare($conn, $unitSql);
if (!$unitStmt) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Gagal memverifikasi data kendaraan.');
}

mysqli_stmt_bind_param($unitStmt, 'i', $idKendaraan);
mysqli_stmt_execute($unitStmt);
$unitRes = mysqli_stmt_get_result($unitStmt);
$unit = mysqli_fetch_assoc($unitRes);
mysqli_stmt_close($unitStmt);

if (!$unit) {
    header('Location: index.php');
    exit;
}

if ($unit['status_unit'] !== 'tersedia') {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Unit kendaraan ini sedang tidak tersedia untuk disewa.');
}

// 3. Pastikan jadwal tidak bentrok dengan transaksi aktif
$bentrokSql = "SELECT COUNT(*) AS jumlah
               FROM penyewaan
               WHERE id_kendaraan = ?
                 AND status_sewa IN ('menunggu_pembayaran', 'menunggu_verifikasi', 'dikonfirmasi', 'berjalan')
                 AND tanggal_mulai <= ?
                 AND tanggal_selesai >= ?";
$bentrokStmt = mysqli_prepare($conn, $bentrokSql);
if (!$bentrokStmt) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Gagal mengecek jadwal ketersediaan.');
}

mysqli_stmt_bind_param($bentrokStmt, 'iss', $idKendaraan, $tanggalSelesai, $tanggalMulai);
mysqli_stmt_execute($bentrokStmt);
$bentrokRes = mysqli_stmt_get_result($bentrokStmt);
$bentrokRow = mysqli_fetch_assoc($bentrokRes);
mysqli_stmt_close($bentrokStmt);

if (((int) ($bentrokRow['jumlah'] ?? 0)) > 0) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Maaf, unit sudah terbooking pada rentang tanggal yang kamu pilih.');
}

// 4. Ambil atau buat profil pelanggan untuk user yang login
$pelangganId = 0;
$pelSql = 'SELECT id_pelanggan FROM pelanggan WHERE id_pengguna = ? LIMIT 1';
$pelStmt = mysqli_prepare($conn, $pelSql);
if ($pelStmt) {
    mysqli_stmt_bind_param($pelStmt, 'i', $userId);
    mysqli_stmt_execute($pelStmt);
    $pelRes = mysqli_stmt_get_result($pelStmt);
    $pelRow = mysqli_fetch_assoc($pelRes);
    mysqli_stmt_close($pelStmt);

    if ($pelRow) {
        $pelangganId = (int) $pelRow['id_pelanggan'];
    }
}

if ($pelangganId <= 0) {
    $insPelSql = 'INSERT INTO pelanggan (id_pengguna) VALUES (?)';
    $insPelStmt = mysqli_prepare($conn, $insPelSql);
    if ($insPelStmt) {
        mysqli_stmt_bind_param($insPelStmt, 'i', $userId);
        if (mysqli_stmt_execute($insPelStmt)) {
            $pelangganId = (int) mysqli_insert_id($conn);
        }
        mysqli_stmt_close($insPelStmt);
    }
}

if ($pelangganId <= 0) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Profil pelanggan tidak ditemukan.');
}

// 5. Hitung biaya & simpan transaksi penyewaan
$tarifHarian = (float) $unit['tarif_per_hari'];
$biayaDriverHarian = $pakaiDriver === 1 ? (float) $unit['tarif_driver_per_hari'] : 0.0;
$totalBiaya = ($tarifHarian + $biayaDriverHarian) * $durasiHari;

$kodeSewa = 'SEWA-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
$statusAwal = 'menunggu_pembayaran';

$insertSql = 'INSERT INTO penyewaan (
                  kode_sewa,
                  id_pelanggan,
                  id_kendaraan,
                  tanggal_mulai,
                  tanggal_selesai,
                  durasi_hari,
                  pakai_driver,
                  tarif_harian_snapshot,
                  biaya_driver_snapshot,
                  total_biaya,
                  status_sewa,
                  catatan
              ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

$insertStmt = mysqli_prepare($conn, $insertSql);
if (!$insertStmt) {
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Gagal menyiapkan penyimpanan transaksi sewa.');
}

mysqli_stmt_bind_param(
    $insertStmt,
    'siissiidddss',
    $kodeSewa,
    $pelangganId,
    $idKendaraan,
    $tanggalMulai,
    $tanggalSelesai,
    $durasiHari,
    $pakaiDriver,
    $tarifHarian,
    $biayaDriverHarian,
    $totalBiaya,
    $statusAwal,
    $catatan
);

if (!mysqli_stmt_execute($insertStmt)) {
    mysqli_stmt_close($insertStmt);
    redirectWithError($idKendaraan, $tanggalMulai, $tanggalSelesai, 'Gagal menyimpan pengajuan penyewaan.');
}

$idPenyewaanBaru = (int) mysqli_insert_id($conn);
mysqli_stmt_close($insertStmt);

header('Location: pembayaran.php?id=' . $idPenyewaanBaru . '&created=1');
exit;