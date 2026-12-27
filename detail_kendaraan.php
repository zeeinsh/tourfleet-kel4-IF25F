<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/app/config/database.php';

$idKendaraan = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$tglMulai = trim($_GET['tgl_mulai'] ?? '');
$tglSelesai = trim($_GET['tgl_selesai'] ?? '');
$sewaError = trim($_GET['error'] ?? '');

$unit = null;
$dbError = '';
$jadwalTerpakai = [];
$unitBentrok = false;

$conn = getDBConnection();

if ($idKendaraan <= 0) {
    $dbError = 'ID kendaraan tidak valid.';
} elseif (!$conn) {
    $dbError = 'Koneksi basis data belum tersedia.';
} else {
    $sql = 'SELECT id_kendaraan, kode_unit, plat_nomor, nama_unit, jenis_kendaraan,
                   kapasitas_kursi, tarif_per_hari, tarif_driver_per_hari,
                   foto_url, deskripsi, status_unit
            FROM kendaraan
            WHERE id_kendaraan = ?
            LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $idKendaraan);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $unit = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);
    } else {
        $dbError = 'Gagal menyiapkan query detail kendaraan.';
    }

    if ($unit) {
        $jadwalSql = "SELECT tanggal_mulai, tanggal_selesai, status_sewa
                      FROM penyewaan
                      WHERE id_kendaraan = ?
                        AND status_sewa IN ('menunggu_pembayaran', 'menunggu_verifikasi', 'dikonfirmasi', 'berjalan')
                        AND tanggal_selesai >= CURDATE()
                      ORDER BY tanggal_mulai ASC";
        $jadwalStmt = mysqli_prepare($conn, $jadwalSql);
        if ($jadwalStmt) {
            mysqli_stmt_bind_param($jadwalStmt, 'i', $idKendaraan);
            mysqli_stmt_execute($jadwalStmt);
            $jadwalRes = mysqli_stmt_get_result($jadwalStmt);
            while ($jRow = mysqli_fetch_assoc($jadwalRes)) {
                $jadwalTerpakai[] = $jRow;
            }
            mysqli_stmt_close($jadwalStmt);
        }
    }
}

$durasiHari = 0;
$tanggalValid = false;
$tanggalPesan = '';

if ($tglMulai !== '' || $tglSelesai !== '') {
    $d1 = DateTime::createFromFormat('Y-m-d', $tglMulai);
    $d2 = DateTime::createFromFormat('Y-m-d', $tglSelesai);

    $d1Ok = $d1 && $d1->format('Y-m-d') === $tglMulai;
    $d2Ok = $d2 && $d2->format('Y-m-d') === $tglSelesai;

    if (!$d1Ok || !$d2Ok) {
        $tanggalPesan = 'Format tanggal tidak valid.';
    } elseif ($d2 < $d1) {
        $tanggalPesan = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
    } else {
        $durasiHari = (int) $d1->diff($d2)->days + 1;
        $tanggalValid = true;

        if ($conn && $unit) {
            $cekBentrokSql = "SELECT COUNT(*) AS jumlah
                              FROM penyewaan
                              WHERE id_kendaraan = ?
                                AND status_sewa IN ('menunggu_pembayaran', 'menunggu_verifikasi', 'dikonfirmasi', 'berjalan')
                                AND tanggal_mulai <= ?
                                AND tanggal_selesai >= ?";
            $cekStmt = mysqli_prepare($conn, $cekBentrokSql);
            if ($cekStmt) {
                mysqli_stmt_bind_param($cekStmt, 'iss', $idKendaraan, $tglSelesai, $tglMulai);
                mysqli_stmt_execute($cekStmt);
                $cekRes = mysqli_stmt_get_result($cekStmt);
                $cekRow = mysqli_fetch_assoc($cekRes);
                $unitBentrok = ((int) ($cekRow['jumlah'] ?? 0)) > 0;
                mysqli_stmt_close($cekStmt);
            }
        }
    }
}

function formatRupiah(float $nominal): string
{
    return 'Rp ' . number_format($nominal, 0, ',', '.');
}

function labelJenis(string $jenis): string
{
    return match ($jenis) {
        'mobil_pariwisata' => 'Mobil Pariwisata',
        'elf' => 'Elf',
        'bus' => 'Bus Pariwisata',
        default => 'Armada',
    };
}

$isLoggedIn = isset($_SESSION['user_id']);
$userNama = $_SESSION['nama'] ?? '';
$userRole = $_SESSION['role'] ?? '';
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $unit ? htmlspecialchars($unit['nama_unit'], ENT_QUOTES, 'UTF-8') . ' — ' : '' ?>Detail Armada — Nusantara Travel</title>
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
                        amberGold: { DEFAULT: '#F59E0B', hover: '#D97706', light: '#FEF3C7' },
                    },
                    boxShadow: { 'soft': '0 10px 30px -10px rgba(11, 37, 69, 0.08)' }
                }
            }
        }
    </script>
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
</head>
<body class="bg-[#F8FAFC] text-slate-800 antialiased flex flex-col min-h-screen">

    <!-- Navbar -->
    <header class="sticky top-0 z-50 bg-navy text-white shadow-lg">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-20 flex items-center justify-between">
            <a href="index.php" class="flex items-center gap-2.5 group">
                <div class="w-10 h-10 rounded-xl bg-amberGold flex items-center justify-center text-navy shadow-md group-hover:scale-105 transition-transform">
                    <i class="ph-fill ph-compass text-2xl"></i>
                </div>
                <div class="flex flex-col">
                    <span class="font-extrabold text-xl tracking-tight leading-none">Nusantara<span class="text-amberGold">Travel</span></span>
                    <span class="text-[10px] font-medium tracking-widest uppercase opacity-75">Executive Fleet</span>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-7 text-sm font-semibold">
                <a href="index.php" class="hover:text-amberGold transition-colors">Beranda</a>
                <a href="index.php#armada" class="text-amberGold">Armada</a>
                <?php if ($isLoggedIn): ?>
                    <?php if ($userRole === 'admin'): ?>
                        <a href="admin/index.php" class="hover:text-amberGold transition-colors">Dashboard Admin</a>
                    <?php else: ?>
                        <a href="riwayat_sewa.php" class="hover:text-amberGold transition-colors">Riwayat Sewa</a>
                    <?php endif; ?>
                <?php endif; ?>
            </nav>

            <div class="flex items-center gap-3">
                <?php if ($isLoggedIn): ?>
                    <span class="hidden sm:inline text-xs opacity-80">Halo, <?= htmlspecialchars($userNama, ENT_QUOTES, 'UTF-8') ?></span>
                    <a href="logout.php" class="px-4 py-2 text-sm font-semibold rounded-xl border border-white/25 hover:bg-white/10 transition-colors">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="px-4 py-2 text-sm font-semibold rounded-xl hover:bg-white/10 transition-colors">Masuk</a>
                    <a href="register.php" class="px-5 py-2 text-sm font-bold bg-amberGold hover:bg-amberGold-hover text-navy rounded-xl shadow-md transition-all">Daftar</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex-1 w-full">
        <a href="index.php#armada" class="inline-flex items-center gap-2 text-sm font-bold text-navy hover:text-amberGold-hover mb-6 transition-colors">
            <i class="ph-bold ph-arrow-left"></i> Kembali ke Katalog Armada
        </a>

        <?php if ($dbError !== '' || !$unit): ?>
            <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center shadow-soft">
                <i class="ph-duotone ph-warning-circle text-5xl text-slate-300 mb-3"></i>
                <p class="text-slate-600 font-medium mb-5"><?= htmlspecialchars($dbError !== '' ? $dbError : 'Data kendaraan tidak ditemukan.', ENT_QUOTES, 'UTF-8') ?></p>
                <a href="index.php" class="inline-flex items-center px-5 py-2.5 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm">Kembali ke Katalog</a>
            </div>
        <?php else: ?>
            <?php
                $tarifHari = (float) $unit['tarif_per_hari'];
                $tarifDriver = (float) $unit['tarif_driver_per_hari'];
                $statusUnit = $unit['status_unit'];
                $bisaDipesan = ($statusUnit === 'tersedia') && !$unitBentrok;
                $fotoPath = !empty($unit['foto_url']) ? 'assets/img/kendaraan/' . basename($unit['foto_url']) : '';
                $badgeColor = $bisaDipesan ? 'bg-emerald-500 text-white' : ($unitBentrok || $statusUnit === 'disewa' ? 'bg-amber-500 text-navy' : 'bg-rose-500 text-white');
                $badgeLabel = $unitBentrok ? 'Terbooking di Tanggal Ini' : ucfirst($statusUnit);
            ?>

            <?php if ($sewaError !== ''): ?>
                <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                    <?= htmlspecialchars($sewaError, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
                <!-- Kolom Kiri: Info Kendaraan -->
                <section class="lg:col-span-7 bg-white rounded-2xl border border-slate-100 shadow-soft overflow-hidden">
                    <div class="relative h-72 sm:h-96 bg-gradient-to-br from-navy via-[#133B6B] to-[#1D5B8E]">
                        <?php if ($fotoPath !== '' && file_exists(__DIR__ . '/' . $fotoPath)): ?>
                            <img src="<?= htmlspecialchars($fotoPath, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($unit['nama_unit'], ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-cover">
                            <div class="absolute inset-0 bg-gradient-to-t from-navy/70 via-transparent to-transparent"></div>
                        <?php else: ?>
                            <div class="w-full h-full flex items-center justify-center text-white/30">
                                <i class="ph-duotone ph-bus text-9xl"></i>
                            </div>
                        <?php endif; ?>
                        <div class="absolute top-4 left-4 right-4 flex justify-between items-start gap-2">
                            <span class="px-3.5 py-1.5 rounded-full bg-white/90 backdrop-blur-md text-navy text-xs font-bold uppercase tracking-wider shadow-sm">
                                <?= htmlspecialchars(labelJenis($unit['jenis_kendaraan']), ENT_QUOTES, 'UTF-8') ?>
                            </span>
                            <span class="px-3.5 py-1.5 rounded-full text-xs font-bold shadow-sm <?= $badgeColor ?>">
                                <?= htmlspecialchars($badgeLabel, ENT_QUOTES, 'UTF-8') ?>
                            </span>
                        </div>
                    </div>

                    <div class="p-6 sm:p-8">
                        <h1 class="text-2xl sm:text-3xl font-extrabold text-navy mb-2"><?= htmlspecialchars($unit['nama_unit'], ENT_QUOTES, 'UTF-8') ?></h1>
                        <p class="text-sm text-slate-600 leading-relaxed mb-6">
                            <?= nl2br(htmlspecialchars($unit['deskripsi'] ?? 'Armada pariwisata terawat siap digunakan.', ENT_QUOTES, 'UTF-8')) ?>
                        </p>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 p-4 rounded-2xl bg-slate-50 border border-slate-100 mb-6">
                            <div>
                                <span class="block text-[11px] font-bold uppercase text-slate-400">Kode Unit</span>
                                <strong class="text-sm text-navy"><?= htmlspecialchars($unit['kode_unit'], ENT_QUOTES, 'UTF-8') ?></strong>
                            </div>
                            <div>
                                <span class="block text-[11px] font-bold uppercase text-slate-400">Plat Nomor</span>
                                <strong class="text-sm text-navy"><?= htmlspecialchars($unit['plat_nomor'], ENT_QUOTES, 'UTF-8') ?></strong>
                            </div>
                            <div>
                                <span class="block text-[11px] font-bold uppercase text-slate-400">Kapasitas</span>
                                <strong class="text-sm text-navy"><?= (int) $unit['kapasitas_kursi'] ?> Kursi</strong>
                            </div>
                            <div>
                                <span class="block text-[11px] font-bold uppercase text-slate-400">Tarif / Hari</span>
                                <strong class="text-sm text-amberGold-hover"><?= formatRupiah($tarifHari) ?></strong>
                            </div>
                        </div>

                        <div>
                            <h3 class="text-sm font-bold text-navy mb-3 flex items-center gap-2">
                                <i class="ph-fill ph-calendar-check text-amberGold text-lg"></i>
                                Jadwal Terbooking Mendatang
                            </h3>
                            <?php if (empty($jadwalTerpakai)): ?>
                                <p class="text-sm text-slate-500 bg-emerald-50 border border-emerald-100 rounded-xl p-3.5">
                                    Belum ada jadwal sewa aktif mendatang untuk unit ini.
                                </p>
                            <?php else: ?>
                                <div class="space-y-2">
                                    <?php foreach ($jadwalTerpakai as $j): ?>
                                        <div class="flex items-center justify-between text-xs sm:text-sm p-3 rounded-xl bg-amber-50 border border-amber-100 text-amber-900">
                                            <span class="font-semibold"><?= htmlspecialchars($j['tanggal_mulai'], ENT_QUOTES, 'UTF-8') ?> s.d. <?= htmlspecialchars($j['tanggal_selesai'], ENT_QUOTES, 'UTF-8') ?></span>
                                            <span class="px-2.5 py-0.5 rounded-full bg-white text-amber-800 font-bold text-[11px] capitalize"><?= htmlspecialchars(str_replace('_', ' ', $j['status_sewa']), ENT_QUOTES, 'UTF-8') ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- Kolom Kanan: Form Sewa -->
                <aside class="lg:col-span-5 bg-white rounded-2xl border border-slate-100 shadow-soft p-6 sm:p-8 sticky top-28">
                    <h2 class="text-xl font-extrabold text-navy mb-1">Form Pengajuan Sewa</h2>
                    <p class="text-sm text-slate-500 mb-6">Pilih tanggal perjalanan dan opsi driver untuk melihat estimasi biaya.</p>

                    <?php if ($tanggalPesan !== ''): ?>
                        <div class="mb-4 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                            <?= htmlspecialchars($tanggalPesan, ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    <?php elseif ($unitBentrok): ?>
                        <div class="mb-4 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                            Unit sudah terbooking pada rentang tanggal tersebut. Silakan pilih tanggal lain.
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="sewa_proses.php" id="formSewa" class="space-y-4">
                        <input type="hidden" name="id_kendaraan" value="<?= (int) $unit['id_kendaraan'] ?>">

                        <div>
                            <label for="tgl_mulai_sewa" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Tanggal Mulai</label>
                            <input type="date" id="tgl_mulai_sewa" name="tanggal_mulai" value="<?= htmlspecialchars($tglMulai, ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                        </div>

                        <div>
                            <label for="tgl_selesai_sewa" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Tanggal Selesai</label>
                            <input type="date" id="tgl_selesai_sewa" name="tanggal_selesai" value="<?= htmlspecialchars($tglSelesai, ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                        </div>

                        <label for="pakai_driver" class="flex items-center gap-3 p-3.5 rounded-xl bg-slate-50 border border-slate-200 cursor-pointer hover:border-amberGold/50 transition-colors">
                            <input type="checkbox" id="pakai_driver" name="pakai_driver" value="1" class="w-5 h-5 accent-amber-500 rounded">
                            <span class="text-sm font-semibold text-navy">Gunakan Driver <span class="text-amberGold-hover">(+<?= formatRupiah($tarifDriver) ?>/hari)</span></span>
                        </label>

                        <div>
                            <label for="catatan" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Catatan Rute / Kebutuhan (Opsional)</label>
                            <textarea id="catatan" name="catatan" rows="3" placeholder="Contoh: Tujuan wisata Lembang, penjemputan di Karawang" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:outline-none focus:ring-2 focus:ring-amberGold"></textarea>
                        </div>

                        <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-2">
                            <div class="flex justify-between text-sm text-slate-600">
                                <span>Durasi</span>
                                <strong id="calcDurasi" class="text-navy"><?= $tanggalValid ? $durasiHari . ' hari' : '0 hari' ?></strong>
                            </div>
                            <div class="flex justify-between text-sm text-slate-600">
                                <span>Biaya Kendaraan</span>
                                <span id="calcKendaraan" class="font-semibold text-navy"><?= formatRupiah($tanggalValid ? $tarifHari * $durasiHari : 0) ?></span>
                            </div>
                            <div class="flex justify-between text-sm text-slate-600">
                                <span>Biaya Driver</span>
                                <span id="calcDriver" class="font-semibold text-navy">Rp 0</span>
                            </div>
                            <div class="pt-3 mt-2 border-t border-dashed border-slate-300 flex justify-between items-center">
                                <span class="font-bold text-navy">Estimasi Total</span>
                                <span id="calcTotal" class="text-xl font-extrabold text-navy"><?= formatRupiah($tanggalValid ? $tarifHari * $durasiHari : 0) ?></span>
                            </div>
                        </div>

                        <?php if (!$isLoggedIn): ?>
                            <a href="login.php" class="w-full py-3.5 rounded-xl font-bold text-navy bg-amberGold hover:bg-amberGold-hover shadow-md transition-all flex items-center justify-center gap-2">
                                <i class="ph-bold ph-sign-in"></i> Login untuk Mengajukan Sewa
                            </a>
                        <?php elseif ($statusUnit !== 'tersedia'): ?>
                            <button type="button" disabled class="w-full py-3.5 rounded-xl font-bold text-slate-400 bg-slate-100 cursor-not-allowed">
                                Unit Sedang Tidak Tersedia
                            </button>
                        <?php else: ?>
                            <button type="submit" id="btnSubmitSewa" <?= $unitBentrok ? 'disabled' : '' ?> class="w-full py-3.5 rounded-xl font-bold text-navy bg-amberGold hover:bg-amberGold-hover shadow-md hover:shadow-lg transition-all flex items-center justify-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed">
                                <i class="ph-bold ph-check-circle text-lg"></i>
                                <?= $unitBentrok ? 'Tanggal Bentrok' : 'Ajukan Penyewaan' ?>
                            </button>
                        <?php endif; ?>
                    </form>
                </aside>
            </div>
        <?php endif; ?>
    </main>

    <footer class="bg-navy-dark text-slate-400 py-8 text-center text-xs mt-12">
        <p>&copy; <?= date('Y') ?> Nusantara Travel &mdash; Project Akhir Semester 3</p>
    </footer>

    <?php if ($unit): ?>
    <script>
        (function () {
            const tarifHari = <?= json_encode((float) $unit['tarif_per_hari']) ?>;
            const tarifDriver = <?= json_encode((float) $unit['tarif_driver_per_hari']) ?>;
            const inputMulai = document.getElementById('tgl_mulai_sewa');
            const inputSelesai = document.getElementById('tgl_selesai_sewa');
            const checkDriver = document.getElementById('pakai_driver');
            const elDurasi = document.getElementById('calcDurasi');
            const elKendaraan = document.getElementById('calcKendaraan');
            const elDriver = document.getElementById('calcDriver');
            const elTotal = document.getElementById('calcTotal');

            function rupiah(val) {
                return 'Rp ' + Math.round(val).toLocaleString('id-ID');
            }

            function hitungEstimasi() {
                if (!inputMulai.value || !inputSelesai.value) {
                    elDurasi.textContent = '0 hari';
                    elKendaraan.textContent = rupiah(0);
                    elDriver.textContent = rupiah(0);
                    elTotal.textContent = rupiah(0);
                    return;
                }
                const d1 = new Date(inputMulai.value + 'T00:00:00');
                const d2 = new Date(inputSelesai.value + 'T00:00:00');
                if (isNaN(d1.getTime()) || isNaN(d2.getTime()) || d2 < d1) {
                    elDurasi.textContent = '0 hari';
                    elKendaraan.textContent = rupiah(0);
                    elDriver.textContent = rupiah(0);
                    elTotal.textContent = rupiah(0);
                    return;
                }
                const diffDays = Math.floor((d2 - d1) / (1000 * 60 * 60 * 24)) + 1;
                const pakaiDriver = checkDriver && checkDriver.checked;
                const biayaUnit = tarifHari * diffDays;
                const biayaSupir = pakaiDriver ? tarifDriver * diffDays : 0;
                elDurasi.textContent = diffDays + ' hari';
                elKendaraan.textContent = rupiah(biayaUnit);
                elDriver.textContent = rupiah(biayaSupir);
                elTotal.textContent = rupiah(biayaUnit + biayaSupir);
            }

            inputMulai?.addEventListener('change', hitungEstimasi);
            inputSelesai?.addEventListener('change', hitungEstimasi);
            checkDriver?.addEventListener('change', hitungEstimasi);
            hitungEstimasi();
        })();
    </script>
    <?php endif; ?>
</body>
</html>