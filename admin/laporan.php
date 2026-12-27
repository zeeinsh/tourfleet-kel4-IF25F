<?php
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth_guard.php';

requireRole('admin', '../login.php');

$adminNama = $_SESSION['nama'] ?? 'Admin';
$conn = getDBConnection();

$tglAwal = $_GET['tgl_awal'] ?? date('Y-m-01');
$tglAkhir = $_GET['tgl_akhir'] ?? date('Y-m-t');

$transaksiList = [];
$ringkasan = [
    'total_transaksi' => 0,
    'total_selesai' => 0,
    'total_pendapatan' => 0.0,
    'total_denda' => 0.0,
];

if ($conn) {
    $sql = "SELECT s.id_penyewaan, s.kode_sewa, s.tanggal_mulai, s.tanggal_selesai,
                   s.durasi_hari, s.total_biaya, s.status_sewa,
                   u.nama AS nama_pelanggan,
                   k.nama_unit, k.plat_nomor, k.jenis_kendaraan,
                   COALESCE(pg.total_denda, 0) AS total_denda,
                   COALESCE((
                       SELECT SUM(pb.jumlah_bayar)
                       FROM pembayaran pb
                       WHERE pb.id_penyewaan = s.id_penyewaan AND pb.status_bayar = 'valid'
                   ), 0) AS bayar_valid
            FROM penyewaan s
            JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
            JOIN pengguna u ON pl.id_pengguna = u.id_pengguna
            JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
            LEFT JOIN pengembalian pg ON s.id_penyewaan = pg.id_penyewaan
            WHERE s.tanggal_mulai BETWEEN ? AND ?
            ORDER BY s.tanggal_mulai DESC, s.id_penyewaan DESC";

    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'ss', $tglAwal, $tglAkhir);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        while ($row = mysqli_fetch_assoc($res)) {
            $transaksiList[] = $row;
            $ringkasan['total_transaksi']++;
            if ($row['status_sewa'] === 'selesai') $ringkasan['total_selesai']++;
            $ringkasan['total_pendapatan'] += (float) $row['bayar_valid'];
            $ringkasan['total_denda'] += (float) $row['total_denda'];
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
        'menunggu_pembayaran' => 'bg-amber-100 text-amber-800',
        'menunggu_verifikasi' => 'bg-sky-100 text-sky-800',
        'dikonfirmasi', 'selesai' => 'bg-emerald-100 text-emerald-800',
        'berjalan' => 'bg-indigo-100 text-indigo-800',
        'dibatalkan' => 'bg-rose-100 text-rose-800',
        default => 'bg-slate-100 text-slate-700',
    };
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Penyewaan — Nusantara Travel Admin</title>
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
    <style>
        @media print {
            .no-print { display: none !important; }
            body { background: #fff !important; }
        }
    </style>
</head>
<body class="bg-[#F8FAFC] text-slate-800 antialiased flex flex-col min-h-screen">

    <header class="sticky top-0 z-50 bg-navy text-white shadow-lg no-print">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <a href="index.php" class="flex items-center gap-2.5">
                <div class="w-10 h-10 rounded-xl bg-amberGold flex items-center justify-center text-navy">
                    <i class="ph-fill ph-compass text-2xl"></i>
                </div>
                <div class="flex flex-col">
                    <span class="font-extrabold text-xl tracking-tight leading-none">Nusantara<span class="text-amberGold">Travel</span></span>
                    <span class="text-[10px] font-bold tracking-widest uppercase text-amberGold/90">Admin Panel</span>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-7 text-sm font-semibold">
                <a href="index.php" class="hover:text-amberGold transition-colors">Dashboard</a>
                <a href="kendaraan.php" class="hover:text-amberGold transition-colors">Kelola Armada</a>
                <a href="laporan.php" class="text-amberGold">Laporan</a>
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
                <span class="text-xs font-bold uppercase tracking-widest text-amberGold-hover">Rekapitulasi Keuangan &amp; Operasional</span>
                <h1 class="text-3xl font-extrabold text-navy mt-1">Laporan Penyewaan Nusantara Travel</h1>
                <p class="text-sm text-slate-500 mt-1">
                    Periode: <strong class="text-navy"><?= htmlspecialchars($tglAwal, ENT_QUOTES, 'UTF-8') ?></strong> s.d.
                    <strong class="text-navy"><?= htmlspecialchars($tglAkhir, ENT_QUOTES, 'UTF-8') ?></strong>
                </p>
            </div>
            <button type="button" onclick="window.print()" class="no-print inline-flex items-center justify-center gap-1.5 px-5 py-2.5 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm shadow-sm">
                <i class="ph-bold ph-printer"></i> Cetak Laporan
            </button>
        </div>

        <form method="GET" action="laporan.php" class="no-print bg-white rounded-2xl border border-slate-100 shadow-soft p-5 mb-8 grid grid-cols-1 sm:grid-cols-3 gap-4 items-end">
            <div>
                <label class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Tanggal Mulai Dari</label>
                <input type="date" name="tgl_awal" value="<?= htmlspecialchars($tglAwal, ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 uppercase mb-1.5">Sampai Tanggal</label>
                <input type="date" name="tgl_akhir" value="<?= htmlspecialchars($tglAkhir, ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy">
            </div>
            <div class="flex gap-2">
                <button type="submit" class="flex-1 py-2.5 px-5 rounded-xl bg-navy hover:bg-navy-light text-white font-bold text-sm">Tampilkan</button>
                <a href="laporan.php" class="py-2.5 px-4 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-sm">Bulan Ini</a>
            </div>
        </form>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Transaksi</span>
                <div class="text-3xl font-extrabold text-navy mt-2"><?= $ringkasan['total_transaksi'] ?></div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Transaksi Selesai</span>
                <div class="text-3xl font-extrabold text-emerald-600 mt-2"><?= $ringkasan['total_selesai'] ?></div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Pembayaran Tervalidasi</span>
                <div class="text-2xl font-extrabold text-navy mt-2"><?= formatRupiah($ringkasan['total_pendapatan']) ?></div>
            </div>
            <div class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6">
                <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Denda Terkumpul</span>
                <div class="text-2xl font-extrabold text-amberGold-hover mt-2"><?= formatRupiah($ringkasan['total_denda']) ?></div>
            </div>
        </div>

        <section class="bg-white rounded-2xl border border-slate-100 shadow-soft p-6 sm:p-8">
            <h2 class="text-lg font-extrabold text-navy mb-4">Rincian Transaksi Periode Ini</h2>
            <?php if (empty($transaksiList)): ?>
                <p class="text-sm text-slate-500">Tidak ada data transaksi pada rentang tanggal yang dipilih.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm text-left border-collapse">
                        <thead>
                            <tr class="border-b-2 border-slate-200 text-xs font-bold uppercase tracking-wider text-slate-500 bg-slate-50">
                                <th class="py-3 px-4 rounded-tl-xl">Kode Sewa</th>
                                <th class="py-3 px-4">Pelanggan</th>
                                <th class="py-3 px-4">Armada</th>
                                <th class="py-3 px-4">Jadwal</th>
                                <th class="py-3 px-4">Status</th>
                                <th class="py-3 px-4 text-right">Biaya Sewa</th>
                                <th class="py-3 px-4 text-right">Bayar Valid</th>
                                <th class="py-3 px-4 text-right rounded-tr-xl">Denda</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            <?php foreach ($transaksiList as $row): ?>
                                <tr class="hover:bg-slate-50/70">
                                    <td class="py-3.5 px-4 font-bold text-navy"><?= htmlspecialchars($row['kode_sewa'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="py-3.5 px-4"><?= htmlspecialchars($row['nama_pelanggan'], ENT_QUOTES, 'UTF-8') ?></td>
                                    <td class="py-3.5 px-4">
                                        <div class="font-semibold text-navy"><?= htmlspecialchars($row['nama_unit'], ENT_QUOTES, 'UTF-8') ?></div>
                                        <div class="text-xs text-slate-400"><?= htmlspecialchars($row['plat_nomor'], ENT_QUOTES, 'UTF-8') ?></div>
                                    </td>
                                    <td class="py-3.5 px-4 text-xs text-slate-600">
                                        <?= htmlspecialchars($row['tanggal_mulai'], ENT_QUOTES, 'UTF-8') ?> s.d.<br>
                                        <?= htmlspecialchars($row['tanggal_selesai'], ENT_QUOTES, 'UTF-8') ?> (<?= (int) $row['durasi_hari'] ?> hr)
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <span class="px-2.5 py-1 rounded-full text-[11px] font-bold capitalize <?= badgeClass($row['status_sewa']) ?>">
                                            <?= htmlspecialchars(str_replace('_', ' ', $row['status_sewa']), ENT_QUOTES, 'UTF-8') ?>
                                        </span>
                                    </td>
                                    <td class="py-3.5 px-4 text-right font-semibold text-navy"><?= formatRupiah((float) $row['total_biaya']) ?></td>
                                    <td class="py-3.5 px-4 text-right font-semibold text-emerald-700"><?= formatRupiah((float) $row['bayar_valid']) ?></td>
                                    <td class="py-3.5 px-4 text-right font-semibold text-amberGold-hover"><?= formatRupiah((float) $row['total_denda']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </main>

    <footer class="no-print bg-navy-dark text-slate-400 py-8 text-center text-xs mt-12">
        <p>&copy; <?= date('Y') ?> Nusantara Travel Admin &mdash; Project Akhir Semester 3</p>
    </footer>
</body>
</html>