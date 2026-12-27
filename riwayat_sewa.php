<?php
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth_guard.php';

requireRole('pelanggan', 'login.php');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$userNama = $_SESSION['nama'] ?? 'Pelanggan';
$conn = getDBConnection();

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $aksi = $_POST['aksi'] ?? '';
    $idPenyewaan = (int) ($_POST['id_penyewaan'] ?? 0);

    if ($aksi === 'batalkan_pesanan' && $idPenyewaan > 0) {
        $sqlBatal = "UPDATE penyewaan s
                     JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
                     SET s.status_sewa = 'dibatalkan'
                     WHERE s.id_penyewaan = ?
                       AND pl.id_pengguna = ?
                       AND s.status_sewa = 'menunggu_pembayaran'";
        $stmtBatal = mysqli_prepare($conn, $sqlBatal);
        if ($stmtBatal) {
            mysqli_stmt_bind_param($stmtBatal, 'ii', $idPenyewaan, $userId);
            if (mysqli_stmt_execute($stmtBatal) && mysqli_stmt_affected_rows($stmtBatal) > 0) {
                $success = 'Pengajuan sewa berhasil dibatalkan.';
            } else {
                $error = 'Pesanan tidak dapat dibatalkan (mungkin sudah diproses atau dibayar).';
            }
            mysqli_stmt_close($stmtBatal);
        }
    }
}

$riwayatList = [];

if ($conn) {
    $sql = "SELECT s.id_penyewaan, s.kode_sewa, s.tanggal_mulai, s.tanggal_selesai,
                   s.durasi_hari, s.pakai_driver, s.total_biaya, s.status_sewa, s.created_at,
                   k.nama_unit, k.plat_nomor, k.jenis_kendaraan, k.kapasitas_kursi,
                   COALESCE(pg.total_denda, 0) AS total_denda,
                   (
                       SELECT pb.status_bayar
                       FROM pembayaran pb
                       WHERE pb.id_penyewaan = s.id_penyewaan
                       ORDER BY pb.id_pembayaran DESC
                       LIMIT 1
                   ) AS status_bayar_terakhir
            FROM penyewaan s
            JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
            JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
            LEFT JOIN pengembalian pg ON s.id_penyewaan = pg.id_penyewaan
            WHERE pl.id_pengguna = ?
            ORDER BY s.id_penyewaan DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $userId);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $riwayatList[] = $row;
        }
        mysqli_stmt_close($stmt);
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
    <title>Riwayat Sewa — Nusantara Travel</title>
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

    <header class="sticky top-0 z-50 bg-navy text-white shadow-lg">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <a href="index.php" class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-amberGold flex items-center justify-center text-navy">
                    <i class="ph-fill ph-compass text-2xl"></i>
                </div>
                <div class="flex flex-col">
                    <span class="font-extrabold text-xl tracking-tight leading-none">Nusantara<span class="text-amberGold">Travel</span></span>
                    <span class="text-[10px] font-medium tracking-widest uppercase opacity-75">Executive Fleet</span>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-7 text-sm font-semibold">
                <a href="index.php" class="hover:text-amberGold transition-colors">Beranda</a>
                <a href="index.php#armada" class="hover:text-amberGold transition-colors">Armada</a>
                <a href="riwayat_sewa.php" class="text-amberGold">Riwayat Sewa</a>
            </nav>

            <div class="flex items-center gap-3">
                <span class="hidden sm:inline text-xs opacity-80">Halo, <?= htmlspecialchars($userNama, ENT_QUOTES, 'UTF-8') ?></span>
                <a href="logout.php" class="px-4 py-2 text-sm font-semibold rounded-xl border border-white/25 hover:bg-white/10 transition-colors">Logout</a>
            </div>
        </div>
    </header>

    <main class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex-1 w-full">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 mb-8">
            <div>
                <span class="text-xs font-bold uppercase tracking-widest text-amberGold-hover">Akun Pelanggan</span>
                <h1 class="text-3xl font-extrabold text-navy mt-1">Riwayat Penyewaan Saya</h1>
            </div>
            <a href="index.php#armada" class="inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm shadow-sm transition-all">
                <i class="ph-bold ph-plus"></i> Sewa Armada Lain
            </a>
        </div>

        <?php if ($success !== ''): ?>
            <div class="mb-5 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
                <?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="mb-5 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <?php if (empty($riwayatList)): ?>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-14 text-center">
                <i class="ph-duotone ph-ticket text-5xl text-slate-300 mb-3"></i>
                <p class="text-slate-500 font-medium mb-5">Kamu belum memiliki riwayat penyewaan armada.</p>
                <a href="index.php#armada" class="inline-flex items-center px-6 py-3 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm shadow-sm">Pilih Armada Sekarang</a>
            </div>
        <?php else: ?>
            <div class="space-y-4">
                <?php foreach ($riwayatList as $row): ?>
                    <?php
                        $idSewa = (int) $row['id_penyewaan'];
                        $statusSewa = $row['status_sewa'];
                        $totalTagihan = (float) $row['total_biaya'] + (float) $row['total_denda'];
                    ?>
                    <article class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6 hover:border-amberGold/40 transition-colors">
                        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4">
                            <div>
                                <div class="text-xs font-semibold text-slate-400 mb-1">
                                    <?= htmlspecialchars($row['kode_sewa'], ENT_QUOTES, 'UTF-8') ?>
                                    <?php if (!empty($row['status_bayar_terakhir'])): ?>
                                        &bull; Pembayaran: <strong class="text-navy"><?= htmlspecialchars(ucfirst($row['status_bayar_terakhir']), ENT_QUOTES, 'UTF-8') ?></strong>
                                    <?php endif; ?>
                                </div>
                                <h2 class="text-xl font-extrabold text-navy mb-1">
                                    <?= htmlspecialchars($row['nama_unit'], ENT_QUOTES, 'UTF-8') ?>
                                    <span class="text-sm font-semibold text-slate-400">(<?= htmlspecialchars($row['plat_nomor'], ENT_QUOTES, 'UTF-8') ?>)</span>
                                </h2>
                                <p class="text-sm text-slate-500">
                                    Jadwal: <strong class="text-slate-700"><?= htmlspecialchars($row['tanggal_mulai'], ENT_QUOTES, 'UTF-8') ?> s.d. <?= htmlspecialchars($row['tanggal_selesai'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    (<?= (int) $row['durasi_hari'] ?> hari) &bull;
                                    <?= ((int) $row['pakai_driver'] === 1) ? 'Dengan Driver' : 'Tanpa Driver' ?>
                                </p>
                                <p class="text-sm mt-2 text-slate-600">
                                    Total Tagihan: <strong class="text-lg text-navy"><?= formatRupiah($totalTagihan) ?></strong>
                                    <?php if ((float) $row['total_denda'] > 0): ?>
                                        <span class="text-rose-600 text-xs font-semibold">(Termasuk denda <?= formatRupiah((float) $row['total_denda']) ?>)</span>
                                    <?php endif; ?>
                                </p>
                            </div>

                            <span class="shrink-0 w-fit px-3.5 py-1.5 rounded-full text-xs font-bold capitalize <?= badgeClass($statusSewa) ?>">
                                <?= htmlspecialchars(str_replace('_', ' ', $statusSewa), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>

                        <div class="flex flex-wrap gap-2.5 mt-5 pt-4 border-t border-slate-100">
                            <?php if ($statusSewa === 'menunggu_pembayaran'): ?>
                                <a href="pembayaran.php?id=<?= $idSewa ?>" class="px-4 py-2 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-xs shadow-sm">Lanjut Bayar</a>
                                <form method="POST" action="riwayat_sewa.php" onsubmit="return confirm('Yakin ingin membatalkan pengajuan sewa ini?');">
                                    <input type="hidden" name="aksi" value="batalkan_pesanan">
                                    <input type="hidden" name="id_penyewaan" value="<?= $idSewa ?>">
                                    <button type="submit" class="px-4 py-2 rounded-xl border border-rose-200 text-rose-600 hover:bg-rose-50 font-bold text-xs">Batalkan</button>
                                </form>
                            <?php elseif ($statusSewa === 'menunggu_verifikasi'): ?>
                                <a href="pembayaran.php?id=<?= $idSewa ?>" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-navy font-bold text-xs">Lihat Pembayaran</a>
                            <?php endif; ?>
                            <a href="cetak_invoice.php?id=<?= $idSewa ?>" target="_blank" class="px-4 py-2 rounded-xl border border-slate-200 hover:border-navy text-navy font-bold text-xs inline-flex items-center gap-1.5">
                                <i class="ph-bold ph-printer"></i> Cetak Invoice
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </main>

    <footer class="bg-navy-dark text-slate-400 py-8 text-center text-xs mt-12">
        <p>&copy; <?= date('Y') ?> Nusantara Travel &mdash; Project Akhir Semester 3</p>
    </footer>
</body>
</html>