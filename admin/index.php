<?php
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth_guard.php';
require_once __DIR__ . '/../app/helpers/mail_helper.php';

requireRole('admin', '../login.php');

$adminNama = $_SESSION['nama'] ?? 'Admin';
$conn = getDBConnection();

$success = '';
$error = '';

// Proses aksi admin (verifikasi pembayaran, ubah status sewa, atau pengembalian unit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'verifikasi_bayar') {
        $idPembayaran = (int) ($_POST['id_pembayaran'] ?? 0);
        $idPenyewaan = (int) ($_POST['id_penyewaan'] ?? 0);
        $keputusan = $_POST['keputusan'] ?? '';
        $catatanAdmin = trim($_POST['catatan_admin'] ?? '');

        if ($idPembayaran <= 0 || $idPenyewaan <= 0 || !in_array($keputusan, ['valid', 'ditolak'], true)) {
            $error = 'Data verifikasi pembayaran tidak valid.';
        } else {
            mysqli_begin_transaction($conn);
            try {
                $updBayarSql = 'UPDATE pembayaran SET status_bayar = ?, catatan_admin = ? WHERE id_pembayaran = ?';
                $stmtBayar = mysqli_prepare($conn, $updBayarSql);
                mysqli_stmt_bind_param($stmtBayar, 'ssi', $keputusan, $catatanAdmin, $idPembayaran);
                if (!mysqli_stmt_execute($stmtBayar)) {
                    throw new Exception('Gagal memperbarui status pembayaran.');
                }
                mysqli_stmt_close($stmtBayar);

                $statusSewaBaru = $keputusan === 'valid' ? 'dikonfirmasi' : 'menunggu_pembayaran';
                $updSewaSql = 'UPDATE penyewaan SET status_sewa = ? WHERE id_penyewaan = ?';
                $stmtSewa = mysqli_prepare($conn, $updSewaSql);
                mysqli_stmt_bind_param($stmtSewa, 'si', $statusSewaBaru, $idPenyewaan);
                if (!mysqli_stmt_execute($stmtSewa)) {
                    throw new Exception('Gagal memperbarui status penyewaan.');
                }
                mysqli_stmt_close($stmtSewa);

                mysqli_commit($conn);

                if ($keputusan === 'valid') {
                    $success = 'Pembayaran divalidasi dan pesanan dikonfirmasi.';

                    $qInv = mysqli_prepare(
                        $conn,
                        'SELECT s.id_penyewaan, s.kode_sewa, s.tanggal_mulai, s.tanggal_selesai, s.total_biaya,
                                u.nama AS nama_pelanggan, u.email, k.nama_unit
                         FROM penyewaan s
                         JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
                         JOIN pengguna u ON pl.id_pengguna = u.id_pengguna
                         JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
                         WHERE s.id_penyewaan = ?
                         LIMIT 1'
                    );
                    if ($qInv) {
                        mysqli_stmt_bind_param($qInv, 'i', $idPenyewaan);
                        mysqli_stmt_execute($qInv);
                        $resInv = mysqli_stmt_get_result($qInv);
                        $dataInv = mysqli_fetch_assoc($resInv);
                        mysqli_stmt_close($qInv);

                        if ($dataInv && !empty($dataInv['email'])) {
                            $kirim = kirimInvoiceEmail($dataInv);
                            if ($kirim['ok']) {
                                $success .= ' Invoice juga telah dikirim ke email pelanggan.';
                            } else {
                                $success .= ' (Email gagal dikirim: ' . $kirim['error'] . ')';
                            }
                        }
                    }
                } else {
                    $success = 'Pembayaran ditolak; pelanggan diminta mengunggah ulang bukti bayar.';
                }
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = $e->getMessage();
            }
        }
    } elseif ($aksi === 'ubah_status_sewa') {
        $idPenyewaan = (int) ($_POST['id_penyewaan'] ?? 0);
        $idKendaraan = (int) ($_POST['id_kendaraan'] ?? 0);
        $statusBaru = $_POST['status_baru'] ?? '';

        if ($idPenyewaan <= 0 || !in_array($statusBaru, ['berjalan', 'dibatalkan'], true)) {
            $error = 'Perubahan status penyewaan tidak valid.';
        } else {
            mysqli_begin_transaction($conn);
            try {
                $stmtSewa = mysqli_prepare($conn, 'UPDATE penyewaan SET status_sewa = ? WHERE id_penyewaan = ?');
                mysqli_stmt_bind_param($stmtSewa, 'si', $statusBaru, $idPenyewaan);
                if (!mysqli_stmt_execute($stmtSewa)) {
                    throw new Exception('Gagal mengubah status penyewaan.');
                }
                mysqli_stmt_close($stmtSewa);

                if ($idKendaraan > 0) {
                    $statusUnitBaru = $statusBaru === 'berjalan' ? 'disewa' : 'tersedia';
                    $stmtUnit = mysqli_prepare($conn, 'UPDATE kendaraan SET status_unit = ? WHERE id_kendaraan = ?');
                    mysqli_stmt_bind_param($stmtUnit, 'si', $statusUnitBaru, $idKendaraan);
                    mysqli_stmt_execute($stmtUnit);
                    mysqli_stmt_close($stmtUnit);
                }

                mysqli_commit($conn);
                $success = 'Status penyewaan diperbarui menjadi ' . str_replace('_', ' ', $statusBaru) . '.';
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = $e->getMessage();
            }
        }
    } elseif ($aksi === 'proses_kembali') {
        $idPenyewaan = (int) ($_POST['id_penyewaan'] ?? 0);
        $idKendaraan = (int) ($_POST['id_kendaraan'] ?? 0);
        $tglKembaliAktual = trim($_POST['tanggal_kembali_aktual'] ?? '');
        $dendaKerusakan = max(0, (float) ($_POST['denda_kerusakan'] ?? 0));
        $kondisiUnit = trim($_POST['kondisi_unit'] ?? 'Baik, lengkap tanpa kerusakan');

        if ($idPenyewaan <= 0 || $tglKembaliAktual === '') {
            $error = 'Tanggal pengembalian aktual wajib diisi.';
        } else {
            $cekSql = 'SELECT tanggal_selesai, tarif_harian_snapshot FROM penyewaan WHERE id_penyewaan = ? LIMIT 1';
            $cekStmt = mysqli_prepare($conn, $cekSql);
            mysqli_stmt_bind_param($cekStmt, 'i', $idPenyewaan);
            mysqli_stmt_execute($cekStmt);
            $cekRes = mysqli_stmt_get_result($cekStmt);
            $sewaRow = mysqli_fetch_assoc($cekRes);
            mysqli_stmt_close($cekStmt);

            if (!$sewaRow) {
                $error = 'Data penyewaan tidak ditemukan.';
            } else {
                $dSelesai = new DateTime($sewaRow['tanggal_selesai']);
                $dAktualDate = new DateTime(date('Y-m-d', strtotime($tglKembaliAktual)));

                $hariTerlambat = 0;
                if ($dAktualDate > $dSelesai) {
                    $hariTerlambat = (int) $dSelesai->diff($dAktualDate)->days;
                }

                $dendaTerlambat = $hariTerlambat * ((float) $sewaRow['tarif_harian_snapshot'] * 0.5);
                $totalDenda = $dendaTerlambat + $dendaKerusakan;
                $waktuAktualSql = date('Y-m-d H:i:s', strtotime($tglKembaliAktual));

                mysqli_begin_transaction($conn);
                try {
                    $insKembaliSql = 'INSERT INTO pengembalian (
                                          id_penyewaan, tanggal_kembali_aktual, hari_terlambat,
                                          denda_keterlambatan, denda_kerusakan, total_denda, kondisi_unit
                                      ) VALUES (?, ?, ?, ?, ?, ?, ?)
                                      ON DUPLICATE KEY UPDATE
                                          tanggal_kembali_aktual = VALUES(tanggal_kembali_aktual),
                                          hari_terlambat = VALUES(hari_terlambat),
                                          denda_keterlambatan = VALUES(denda_keterlambatan),
                                          denda_kerusakan = VALUES(denda_kerusakan),
                                          total_denda = VALUES(total_denda),
                                          kondisi_unit = VALUES(kondisi_unit)';
                    $stmtKembali = mysqli_prepare($conn, $insKembaliSql);
                    mysqli_stmt_bind_param(
                        $stmtKembali,
                        'isiddds',
                        $idPenyewaan,
                        $waktuAktualSql,
                        $hariTerlambat,
                        $dendaTerlambat,
                        $dendaKerusakan,
                        $totalDenda,
                        $kondisiUnit
                    );
                    if (!mysqli_stmt_execute($stmtKembali)) {
                        throw new Exception('Gagal menyimpan data pengembalian.');
                    }
                    mysqli_stmt_close($stmtKembali);

                    $stmtSewa = mysqli_prepare($conn, "UPDATE penyewaan SET status_sewa = 'selesai' WHERE id_penyewaan = ?");
                    mysqli_stmt_bind_param($stmtSewa, 'i', $idPenyewaan);
                    mysqli_stmt_execute($stmtSewa);
                    mysqli_stmt_close($stmtSewa);

                    if ($idKendaraan > 0) {
                        $stmtUnit = mysqli_prepare($conn, "UPDATE kendaraan SET status_unit = 'tersedia' WHERE id_kendaraan = ?");
                        mysqli_stmt_bind_param($stmtUnit, 'i', $idKendaraan);
                        mysqli_stmt_execute($stmtUnit);
                        mysqli_stmt_close($stmtUnit);
                    }

                    mysqli_commit($conn);
                    $success = 'Pengembalian berhasil dicatat. Total denda: Rp ' . number_format($totalDenda, 0, ',', '.');
                } catch (Throwable $e) {
                    mysqli_rollback($conn);
                    $error = $e->getMessage();
                }
            }
        }
    }
}

$stats = [
    'total_unit' => 0,
    'perlu_verifikasi' => 0,
    'sewa_aktif' => 0,
    'pendapatan_valid' => 0.0,
];

$pembayaranPending = [];
$daftarTransaksi = [];

if ($conn) {
    $q1 = mysqli_query($conn, 'SELECT COUNT(*) AS c FROM kendaraan');
    if ($q1) $stats['total_unit'] = (int) (mysqli_fetch_assoc($q1)['c'] ?? 0);

    $q2 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM pembayaran WHERE status_bayar = 'menunggu'");
    if ($q2) $stats['perlu_verifikasi'] = (int) (mysqli_fetch_assoc($q2)['c'] ?? 0);

    $q3 = mysqli_query($conn, "SELECT COUNT(*) AS c FROM penyewaan WHERE status_sewa IN ('dikonfirmasi', 'berjalan')");
    if ($q3) $stats['sewa_aktif'] = (int) (mysqli_fetch_assoc($q3)['c'] ?? 0);

    $q4 = mysqli_query($conn, "SELECT COALESCE(SUM(jumlah_bayar), 0) AS total FROM pembayaran WHERE status_bayar = 'valid'");
    if ($q4) $stats['pendapatan_valid'] = (float) (mysqli_fetch_assoc($q4)['total'] ?? 0);

    $bayarSql = "SELECT pb.id_pembayaran, pb.id_penyewaan, pb.tanggal_bayar, pb.jumlah_bayar,
                        pb.metode_bayar, pb.bukti_bayar_url,
                        s.kode_sewa, s.total_biaya,
                        u.nama AS nama_pelanggan, k.nama_unit
                 FROM pembayaran pb
                 JOIN penyewaan s ON pb.id_penyewaan = s.id_penyewaan
                 JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
                 JOIN pengguna u ON pl.id_pengguna = u.id_pengguna
                 JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
                 WHERE pb.status_bayar = 'menunggu'
                 ORDER BY pb.id_pembayaran ASC";
    $resBayar = mysqli_query($conn, $bayarSql);
    if ($resBayar) {
        while ($row = mysqli_fetch_assoc($resBayar)) $pembayaranPending[] = $row;
    }

    $sewaSql = "SELECT s.id_penyewaan, s.kode_sewa, s.id_kendaraan, s.tanggal_mulai, s.tanggal_selesai,
                       s.durasi_hari, s.pakai_driver, s.total_biaya, s.status_sewa,
                       u.nama AS nama_pelanggan, u.no_telepon,
                       k.nama_unit, k.plat_nomor,
                       COALESCE(pg.total_denda, 0) AS total_denda
                FROM penyewaan s
                JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
                JOIN pengguna u ON pl.id_pengguna = u.id_pengguna
                JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
                LEFT JOIN pengembalian pg ON s.id_penyewaan = pg.id_penyewaan
                ORDER BY s.id_penyewaan DESC";
    $resSewa = mysqli_query($conn, $sewaSql);
    if ($resSewa) {
        while ($row = mysqli_fetch_assoc($resSewa)) $daftarTransaksi[] = $row;
    }
}

function formatRupiah(float $nominal): string
{
    return 'Rp ' . number_format($nominal, 0, ',', '.');
}

function badgeClass(string $status): string
{
    return match ($status) {
        'menunggu_pembayaran', 'menunggu' => 'bg-amber-100 text-amber-800',
        'menunggu_verifikasi' => 'bg-sky-100 text-sky-800',
        'dikonfirmasi', 'valid', 'selesai' => 'bg-emerald-100 text-emerald-800',
        'berjalan' => 'bg-indigo-100 text-indigo-800',
        'ditolak', 'dibatalkan' => 'bg-rose-100 text-rose-800',
        default => 'bg-slate-100 text-slate-700',
    };
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin — Nusantara Travel</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['"Plus Jakarta Sans"', 'sans-serif'] },
                    colors: {
                        navy: { DEFAULT: '#0B2545', light: '#133B6B', dark: '#061529' },
                        amberGold: { DEFAULT: '#F59E0B', hover: '#D97706' },
                    },
                    boxShadow: { 'soft': '0 10px 30px -10px rgba(11, 37, 69, 0.08)' }
                }
            }
        }
    </script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
</head>
<body class="bg-[#F8FAFC] text-slate-800 antialiased flex flex-col min-h-screen">

    <!-- Navbar Admin -->
    <header class="sticky top-0 z-50 bg-navy text-white shadow-lg">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <a href="index.php" class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-amberGold flex items-center justify-center text-navy shadow-md">
                    <i class="ph-fill ph-compass text-2xl"></i>
                </div>
                <div class="flex flex-col">
                    <span class="font-extrabold text-xl tracking-tight leading-none">Nusantara<span class="text-amberGold">Travel</span></span>
                    <span class="text-[10px] font-bold tracking-widest uppercase text-amberGold/90">Admin Panel</span>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-7 text-sm font-semibold">
                <a href="index.php" class="text-amberGold">Dashboard</a>
                <a href="kendaraan.php" class="hover:text-amberGold transition-colors">Kelola Armada</a>
                <a href="laporan.php" class="hover:text-amberGold transition-colors">Laporan</a>
                <a href="../index.php" class="hover:text-amberGold transition-colors">Lihat Katalog</a>
            </nav>

            <div class="flex items-center gap-3">
                <span class="hidden sm:inline text-xs opacity-80">Halo, <?= htmlspecialchars($adminNama, ENT_QUOTES, 'UTF-8') ?></span>
                <a href="../logout.php" class="px-4 py-2 text-sm font-semibold rounded-xl border border-white/25 hover:bg-white/10 transition-colors">Logout</a>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex-1 w-full">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
            <div>
                <span class="text-xs font-bold uppercase tracking-widest text-amberGold-hover">Panel Operasional</span>
                <h1 class="text-3xl font-extrabold text-navy mt-1">Dashboard Penyewaan &amp; Verifikasi</h1>
            </div>
            <a href="kendaraan.php" class="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm shadow-sm transition-all">
                <i class="ph-bold ph-plus"></i> Kelola Unit Armada
            </a>
        </div>

        <?php if ($success !== ''): ?>
            <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <!-- Statistik -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Armada</span>
                <div class="text-3xl font-extrabold text-navy mt-2"><?= $stats['total_unit'] ?> <span class="text-base font-semibold text-slate-400">Unit</span></div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Menunggu Verifikasi</span>
                <div class="text-3xl font-extrabold text-amberGold-hover mt-2"><?= $stats['perlu_verifikasi'] ?></div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Sewa Aktif / Berjalan</span>
                <div class="text-3xl font-extrabold text-sky-600 mt-2"><?= $stats['sewa_aktif'] ?></div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Pembayaran Tervalidasi</span>
                <div class="text-2xl font-extrabold text-emerald-600 mt-2"><?= formatRupiah($stats['pendapatan_valid']) ?></div>
            </div>
        </div>

        <!-- Antrean Verifikasi -->
        <section class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6 sm:p-8 mb-8">
            <h2 class="text-xl font-extrabold text-navy mb-4 flex items-center gap-2">
                <i class="ph-fill ph-clock-countdown text-amberGold text-2xl"></i>
                Antrean Verifikasi Pembayaran (<?= count($pembayaranPending) ?>)
            </h2>

            <?php if (empty($pembayaranPending)): ?>
                <p class="text-sm text-slate-500 bg-slate-50 rounded-xl p-4 border border-slate-100">Tidak ada pembayaran yang menunggu verifikasi saat ini.</p>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($pembayaranPending as $pb): ?>
                        <div class="p-5 rounded-2xl border border-slate-200 bg-slate-50">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                                <div>
                                    <div class="font-bold text-navy">
                                        <?= htmlspecialchars($pb['kode_sewa'], ENT_QUOTES, 'UTF-8') ?> &mdash;
                                        <?= htmlspecialchars($pb['nama_pelanggan'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <div class="text-xs sm:text-sm text-slate-500 mt-0.5">
                                        Unit: <?= htmlspecialchars($pb['nama_unit'], ENT_QUOTES, 'UTF-8') ?> &bull;
                                        Metode: <?= htmlspecialchars($pb['metode_bayar'], ENT_QUOTES, 'UTF-8') ?> &bull;
                                        Nominal: <strong class="text-navy"><?= formatRupiah((float) $pb['jumlah_bayar']) ?></strong>
                                    </div>
                                </div>
                                <?php if (!empty($pb['bukti_bayar_url'])): ?>
                                    <a href="../uploads/bukti_bayar/<?= urlencode($pb['bukti_bayar_url']) ?>" target="_blank" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white border border-slate-200 hover:border-navy text-navy font-bold text-xs transition-colors w-fit">
                                        <i class="ph-bold ph-image"></i> Buka Bukti Bayar
                                    </a>
                                <?php endif; ?>
                            </div>

                            <form method="POST" action="index.php" class="flex flex-wrap gap-2.5 items-center">
                                <input type="hidden" name="aksi" value="verifikasi_bayar">
                                <input type="hidden" name="id_pembayaran" value="<?= (int) $pb['id_pembayaran'] ?>">
                                <input type="hidden" name="id_penyewaan" value="<?= (int) $pb['id_penyewaan'] ?>">
                                <input type="text" name="catatan_admin" placeholder="Catatan admin (opsional)" class="flex-1 min-w-[200px] px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:ring-2 focus:ring-amberGold">
                                <button type="submit" name="keputusan" value="valid" class="px-5 py-2.5 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-xs shadow-sm transition-all">Validasi &amp; Konfirmasi</button>
                                <button type="submit" name="keputusan" value="ditolak" class="px-4 py-2.5 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 font-bold text-xs transition-colors">Tolak</button>
                            </form>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Daftar Transaksi -->
        <section class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6 sm:p-8">
            <h2 class="text-xl font-extrabold text-navy mb-4 flex items-center gap-2">
                <i class="ph-fill ph-list-checks text-amberGold text-2xl"></i>
                Daftar Transaksi Penyewaan
            </h2>

            <?php if (empty($daftarTransaksi)): ?>
                <p class="text-sm text-slate-500">Belum ada transaksi penyewaan.</p>
            <?php else: ?>
                <div class="space-y-4">
                    <?php foreach ($daftarTransaksi as $tr): ?>
                        <?php
                            $idSewa = (int) $tr['id_penyewaan'];
                            $idUnit = (int) $tr['id_kendaraan'];
                            $statusSewa = $tr['status_sewa'];
                        ?>
                        <div class="p-5 rounded-2xl border border-slate-200 hover:border-amberGold/40 transition-colors">
                            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 mb-4">
                                <div>
                                    <div class="text-xs font-semibold text-slate-400">
                                        <?= htmlspecialchars($tr['kode_sewa'], ENT_QUOTES, 'UTF-8') ?> &bull;
                                        Pelanggan: <?= htmlspecialchars($tr['nama_pelanggan'], ENT_QUOTES, 'UTF-8') ?>
                                        <?= !empty($tr['no_telepon']) ? ' (' . htmlspecialchars($tr['no_telepon'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
                                    </div>
                                    <h3 class="text-lg font-extrabold text-navy mt-0.5">
                                        <?= htmlspecialchars($tr['nama_unit'], ENT_QUOTES, 'UTF-8') ?>
                                        <span class="text-sm font-semibold text-slate-400">(<?= htmlspecialchars($tr['plat_nomor'], ENT_QUOTES, 'UTF-8') ?>)</span>
                                    </h3>
                                    <div class="text-sm text-slate-500 mt-1">
                                        Jadwal: <strong class="text-slate-700"><?= htmlspecialchars($tr['tanggal_mulai'], ENT_QUOTES, 'UTF-8') ?> s.d. <?= htmlspecialchars($tr['tanggal_selesai'], ENT_QUOTES, 'UTF-8') ?></strong>
                                        (<?= (int) $tr['durasi_hari'] ?> hari) &bull;
                                        Total: <strong class="text-navy"><?= formatRupiah((float) $tr['total_biaya'] + (float) $tr['total_denda']) ?></strong>
                                        <?php if ((float) $tr['total_denda'] > 0): ?>
                                            <span class="text-rose-600 font-semibold text-xs">(Denda: <?= formatRupiah((float) $tr['total_denda']) ?>)</span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <span class="shrink-0 w-fit px-3 py-1 rounded-full text-xs font-bold capitalize <?= badgeClass($statusSewa) ?>">
                                    <?= htmlspecialchars(str_replace('_', ' ', $statusSewa), ENT_QUOTES, 'UTF-8') ?>
                                </span>
                            </div>

                            <div class="flex flex-wrap gap-2 items-center">
                                <?php if ($statusSewa === 'dikonfirmasi'): ?>
                                    <form method="POST" action="index.php" class="flex flex-wrap gap-2">
                                        <input type="hidden" name="aksi" value="ubah_status_sewa">
                                        <input type="hidden" name="id_penyewaan" value="<?= $idSewa ?>">
                                        <input type="hidden" name="id_kendaraan" value="<?= $idUnit ?>">
                                        <button type="submit" name="status_baru" value="berjalan" class="px-4 py-2 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-xs shadow-sm">Mulai Jalan (Serah-Terima Unit)</button>
                                        <button type="submit" name="status_baru" value="dibatalkan" class="px-4 py-2 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 font-bold text-xs">Batalkan</button>
                                    </form>
                                <?php endif; ?>
                                <a href="../cetak_invoice.php?id=<?= $idSewa ?>" target="_blank" class="px-4 py-2 rounded-xl border border-slate-200 hover:border-navy text-navy font-bold text-xs inline-flex items-center gap-1.5">
                                    <i class="ph-bold ph-printer"></i> Cetak Invoice
                                </a>
                            </div>

                            <?php if ($statusSewa === 'berjalan'): ?>
                                <form method="POST" action="index.php" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-end bg-slate-50 border border-slate-200 p-4 rounded-xl mt-4">
                                    <input type="hidden" name="aksi" value="proses_kembali">
                                    <input type="hidden" name="id_penyewaan" value="<?= $idSewa ?>">
                                    <input type="hidden" name="id_kendaraan" value="<?= $idUnit ?>">

                                    <div>
                                        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Tgl &amp; Jam Kembali</label>
                                        <input type="datetime-local" name="tanggal_kembali_aktual" value="<?= date('Y-m-d\TH:i') ?>" required class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs font-medium">
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Denda Kerusakan (Rp)</label>
                                        <input type="number" name="denda_kerusakan" value="0" min="0" step="10000" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs font-medium">
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Catatan Kondisi Unit</label>
                                        <input type="text" name="kondisi_unit" value="Baik, lengkap tanpa kerusakan" class="w-full px-3 py-2 bg-white border border-slate-200 rounded-lg text-xs font-medium">
                                    </div>

                                    <button type="submit" class="w-full py-2.5 px-4 rounded-lg bg-navy hover:bg-navy-light text-white font-bold text-xs transition-colors">Catat Pengembalian</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="bg-navy-dark text-slate-400 py-8 text-center text-xs mt-12">
        <p>&copy; <?= date('Y') ?> Nusantara Travel Admin &mdash; Project Akhir Semester 3</p>
    </footer>
</body>
</html>