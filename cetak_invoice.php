<?php
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth_guard.php';

requireLogin('login.php');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$userRole = $_SESSION['role'] ?? '';
$idPenyewaan = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($idPenyewaan <= 0) {
    header('Location: ' . ($userRole === 'admin' ? 'admin/index.php' : 'riwayat_sewa.php'));
    exit;
}

$conn = getDBConnection();
$sewa = null;

if ($conn) {
    if ($userRole === 'admin') {
        $sql = 'SELECT s.id_penyewaan, s.kode_sewa, s.tanggal_mulai, s.tanggal_selesai,
                       s.durasi_hari, s.pakai_driver, s.tarif_harian_snapshot,
                       s.biaya_driver_snapshot, s.total_biaya, s.status_sewa, s.catatan, s.created_at,
                       u.nama AS nama_pelanggan, u.email, u.no_telepon,
                       k.kode_unit, k.plat_nomor, k.nama_unit, k.jenis_kendaraan, k.kapasitas_kursi,
                       COALESCE(pg.hari_terlambat, 0) AS hari_terlambat,
                       COALESCE(pg.denda_keterlambatan, 0) AS denda_keterlambatan,
                       COALESCE(pg.denda_kerusakan, 0) AS denda_kerusakan,
                       COALESCE(pg.total_denda, 0) AS total_denda,
                       pg.tanggal_kembali_aktual, pg.kondisi_unit
                FROM penyewaan s
                JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
                JOIN pengguna u ON pl.id_pengguna = u.id_pengguna
                JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
                LEFT JOIN pengembalian pg ON s.id_penyewaan = pg.id_penyewaan
                WHERE s.id_penyewaan = ?
                LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $idPenyewaan);
            mysqli_stmt_execute($stmt);
            $sewa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
            mysqli_stmt_close($stmt);
        }
    } else {
        $sql = 'SELECT s.id_penyewaan, s.kode_sewa, s.tanggal_mulai, s.tanggal_selesai,
                       s.durasi_hari, s.pakai_driver, s.tarif_harian_snapshot,
                       s.biaya_driver_snapshot, s.total_biaya, s.status_sewa, s.catatan, s.created_at,
                       u.nama AS nama_pelanggan, u.email, u.no_telepon,
                       k.kode_unit, k.plat_nomor, k.nama_unit, k.jenis_kendaraan, k.kapasitas_kursi,
                       COALESCE(pg.hari_terlambat, 0) AS hari_terlambat,
                       COALESCE(pg.denda_keterlambatan, 0) AS denda_keterlambatan,
                       COALESCE(pg.denda_kerusakan, 0) AS denda_kerusakan,
                       COALESCE(pg.total_denda, 0) AS total_denda,
                       pg.tanggal_kembali_aktual, pg.kondisi_unit
                FROM penyewaan s
                JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
                JOIN pengguna u ON pl.id_pengguna = u.id_pengguna
                JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
                LEFT JOIN pengembalian pg ON s.id_penyewaan = pg.id_penyewaan
                WHERE s.id_penyewaan = ? AND pl.id_pengguna = ?
                LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ii', $idPenyewaan, $userId);
            mysqli_stmt_execute($stmt);
            $sewa = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
            mysqli_stmt_close($stmt);
        }
    }
}

if (!$sewa) {
    header('Location: ' . ($userRole === 'admin' ? 'admin/index.php' : 'riwayat_sewa.php'));
    exit;
}

$totalBayarValid = 0.0;
$pembayaranList = [];
$bayarStmt = mysqli_prepare($conn, 'SELECT tanggal_bayar, jumlah_bayar, metode_bayar, status_bayar FROM pembayaran WHERE id_penyewaan = ? ORDER BY id_pembayaran ASC');
if ($bayarStmt) {
    mysqli_stmt_bind_param($bayarStmt, 'i', $idPenyewaan);
    mysqli_stmt_execute($bayarStmt);
    $bayarRes = mysqli_stmt_get_result($bayarStmt);
    while ($b = mysqli_fetch_assoc($bayarRes)) {
        $pembayaranList[] = $b;
        if ($b['status_bayar'] === 'valid') $totalBayarValid += (float) $b['jumlah_bayar'];
    }
    mysqli_stmt_close($bayarStmt);
}

$durasi = (int) $sewa['durasi_hari'];
$biayaUnit = (float) $sewa['tarif_harian_snapshot'] * $durasi;
$biayaDriver = ((int) $sewa['pakai_driver'] === 1) ? ((float) $sewa['biaya_driver_snapshot'] * $durasi) : 0.0;
$subtotalSewa = (float) $sewa['total_biaya'];
$totalDenda = (float) $sewa['total_denda'];
$grandTotal = $subtotalSewa + $totalDenda;
$sisaTagihan = max(0.0, $grandTotal - $totalBayarValid);

function formatRupiah(float $nominal): string
{
    return 'Rp ' . number_format($nominal, 0, ',', '.');
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?= htmlspecialchars($sewa['kode_sewa'], ENT_QUOTES, 'UTF-8') ?> — Nusantara Travel</title>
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
                    }
                }
            }
        }
    </script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <style>
        @media print {
            body { background: #fff !important; padding: 0 !important; }
            .no-print { display: none !important; }
            .invoice-card { box-shadow: none !important; border: none !important; max-width: 100% !important; padding: 16px !important; }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-800 py-8 px-4 antialiased">

    <div class="no-print max-w-3xl mx-auto mb-5 flex justify-between items-center gap-3">
        <a href="<?= $userRole === 'admin' ? 'admin/index.php' : 'riwayat_sewa.php' ?>" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white border border-slate-200 text-navy font-bold text-sm hover:bg-slate-50 transition-colors">
            <i class="ph-bold ph-arrow-left"></i> Kembali
        </a>
        <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm shadow-sm transition-all">
            <i class="ph-bold ph-printer"></i> Cetak / Simpan PDF
        </button>
    </div>

    <div class="invoice-card max-w-3xl mx-auto bg-white rounded-3xl border border-slate-200 shadow-xl p-8 sm:p-10">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-4 border-b-2 border-navy pb-6 mb-7">
            <div class="flex items-center gap-3">
                <div class="w-12 h-12 rounded-2xl bg-amberGold flex items-center justify-center text-navy">
                    <i class="ph-fill ph-compass text-3xl"></i>
                </div>
                <div>
                    <div class="text-2xl font-extrabold text-navy tracking-tight leading-none">Nusantara<span class="text-amberGold">Travel</span></div>
                    <p class="text-xs font-medium text-slate-500 mt-1">Layanan Penyewaan Kendaraan Pariwisata &amp; Eksekutif</p>
                </div>
            </div>
            <div class="sm:text-right">
                <div class="text-xs font-bold uppercase tracking-widest text-slate-400">Invoice Sewa</div>
                <div class="text-xl font-extrabold text-amberGold-hover mt-0.5"><?= htmlspecialchars($sewa['kode_sewa'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-xs text-slate-500 mt-1">
                    Status: <strong class="text-navy capitalize"><?= htmlspecialchars(str_replace('_', ' ', $sewa['status_sewa']), ENT_QUOTES, 'UTF-8') ?></strong>
                </div>
            </div>
        </div>

        <!-- Info Grid -->
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 mb-8 text-sm">
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100">
                <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">Ditagihkan Kepada</h3>
                <div class="font-extrabold text-navy text-base"><?= htmlspecialchars($sewa['nama_pelanggan'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-slate-600 mt-0.5"><?= htmlspecialchars($sewa['email'] ?? '-', ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-slate-600"><?= htmlspecialchars($sewa['no_telepon'] ?? '-', ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100">
                <h3 class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mb-2">Detail Armada &amp; Jadwal</h3>
                <div class="font-extrabold text-navy text-base"><?= htmlspecialchars($sewa['nama_unit'], ENT_QUOTES, 'UTF-8') ?> <span class="text-xs font-semibold text-slate-500">(<?= htmlspecialchars($sewa['plat_nomor'], ENT_QUOTES, 'UTF-8') ?>)</span></div>
                <div class="text-slate-600 mt-0.5"><?= htmlspecialchars($sewa['tanggal_mulai'], ENT_QUOTES, 'UTF-8') ?> s.d. <?= htmlspecialchars($sewa['tanggal_selesai'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-slate-600">Durasi: <strong><?= $durasi ?> hari</strong> &bull; <?= ((int) $sewa['pakai_driver'] === 1) ? 'Dengan Driver' : 'Tanpa Driver' ?></div>
            </div>
        </div>

        <!-- Tabel Rincian -->
        <div class="overflow-x-auto mb-6">
            <table class="w-full text-sm text-left border-collapse">
                <thead>
                    <tr class="border-b-2 border-slate-200 bg-slate-50 text-xs font-bold uppercase tracking-wider text-slate-500">
                        <th class="py-3 px-4 rounded-tl-xl">Deskripsi</th>
                        <th class="py-3 px-4 text-right">Tarif / Hari</th>
                        <th class="py-3 px-4 text-right">Durasi</th>
                        <th class="py-3 px-4 text-right rounded-tr-xl">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr>
                        <td class="py-3.5 px-4 font-semibold text-navy">Sewa <?= htmlspecialchars($sewa['nama_unit'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($sewa['kode_unit'], ENT_QUOTES, 'UTF-8') ?>)</td>
                        <td class="py-3.5 px-4 text-right text-slate-600"><?= formatRupiah((float) $sewa['tarif_harian_snapshot']) ?></td>
                        <td class="py-3.5 px-4 text-right text-slate-600"><?= $durasi ?> hr</td>
                        <td class="py-3.5 px-4 text-right font-bold text-navy"><?= formatRupiah($biayaUnit) ?></td>
                    </tr>
                    <?php if ((int) $sewa['pakai_driver'] === 1): ?>
                        <tr>
                            <td class="py-3.5 px-4 font-semibold text-navy">Layanan Driver Pariwisata</td>
                            <td class="py-3.5 px-4 text-right text-slate-600"><?= formatRupiah((float) $sewa['biaya_driver_snapshot']) ?></td>
                            <td class="py-3.5 px-4 text-right text-slate-600"><?= $durasi ?> hr</td>
                            <td class="py-3.5 px-4 text-right font-bold text-navy"><?= formatRupiah($biayaDriver) ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ((float) $sewa['denda_keterlambatan'] > 0): ?>
                        <tr>
                            <td class="py-3.5 px-4 font-semibold text-rose-700">Denda Keterlambatan (<?= (int) $sewa['hari_terlambat'] ?> hari)</td>
                            <td class="py-3.5 px-4 text-right">-</td>
                            <td class="py-3.5 px-4 text-right">-</td>
                            <td class="py-3.5 px-4 text-right font-bold text-rose-700"><?= formatRupiah((float) $sewa['denda_keterlambatan']) ?></td>
                        </tr>
                    <?php endif; ?>
                    <?php if ((float) $sewa['denda_kerusakan'] > 0): ?>
                        <tr>
                            <td class="py-3.5 px-4 font-semibold text-rose-700">Denda Kerusakan / Kondisi Unit</td>
                            <td class="py-3.5 px-4 text-right">-</td>
                            <td class="py-3.5 px-4 text-right">-</td>
                            <td class="py-3.5 px-4 text-right font-bold text-rose-700"><?= formatRupiah((float) $sewa['denda_kerusakan']) ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Ringkasan -->
        <div class="sm:w-80 sm:ml-auto space-y-2 text-sm mb-8">
            <div class="flex justify-between py-1 border-b border-slate-100">
                <span class="text-slate-500">Subtotal Sewa</span>
                <span class="font-semibold text-navy"><?= formatRupiah($subtotalSewa) ?></span>
            </div>
            <div class="flex justify-between py-1 border-b border-slate-100">
                <span class="text-slate-500">Total Denda</span>
                <span class="font-semibold text-navy"><?= formatRupiah($totalDenda) ?></span>
            </div>
            <div class="flex justify-between py-1 border-b border-slate-100">
                <span class="text-slate-500">Pembayaran Tervalidasi</span>
                <span class="font-semibold text-emerald-700"><?= formatRupiah($totalBayarValid) ?></span>
            </div>
            <div class="flex justify-between items-center pt-3 border-t-2 border-navy">
                <span class="font-extrabold text-navy text-base">Total Tagihan</span>
                <span class="font-extrabold text-amberGold-hover text-xl"><?= formatRupiah($grandTotal) ?></span>
            </div>
            <?php if ($sisaTagihan > 0): ?>
                <div class="flex justify-between pt-1 text-rose-600 font-bold">
                    <span>Sisa Belum Lunas</span>
                    <span><?= formatRupiah($sisaTagihan) ?></span>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($pembayaranList)): ?>
            <div class="mb-6">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2.5">Riwayat Pembayaran</h3>
                <table class="w-full text-xs text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-500">
                            <th class="py-2.5 px-3">Tanggal</th>
                            <th class="py-2.5 px-3">Metode</th>
                            <th class="py-2.5 px-3">Status</th>
                            <th class="py-2.5 px-3 text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($pembayaranList as $pb): ?>
                            <tr>
                                <td class="py-2.5 px-3 text-slate-600"><?= htmlspecialchars($pb['tanggal_bayar'] ?? '-', ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="py-2.5 px-3 font-semibold text-navy"><?= htmlspecialchars($pb['metode_bayar'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="py-2.5 px-3 capitalize"><?= htmlspecialchars($pb['status_bayar'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="py-2.5 px-3 text-right font-bold text-navy"><?= formatRupiah((float) $pb['jumlah_bayar']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="pt-5 border-t border-dashed border-slate-300 flex flex-wrap justify-between gap-2 text-xs text-slate-400">
            <span>Dicetak pada: <?= date('d M Y H:i') ?></span>
            <span>Terima kasih telah menggunakan <strong class="text-navy">Nusantara Travel</strong>.</span>
        </div>
    </div>
</body>
</html>