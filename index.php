<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/app/config/database.php';

$jenisFilter = $_GET['jenis'] ?? 'semua';
$cariUnit = trim($_GET['cari'] ?? '');
$tglMulai = $_GET['tgl_mulai'] ?? '';
$tglSelesai = $_GET['tgl_selesai'] ?? '';
$loggedOutNotice = isset($_GET['logout']) && $_GET['logout'] === '1';

$allowedJenis = ['semua', 'mobil_pariwisata', 'elf', 'bus'];
if (!in_array($jenisFilter, $allowedJenis, true)) {
    $jenisFilter = 'semua';
}

$durasiHari = 0;
$tanggalValid = false;
$tanggalError = '';

if ($tglMulai !== '' || $tglSelesai !== '') {
    $d1 = DateTime::createFromFormat('Y-m-d', $tglMulai);
    $d2 = DateTime::createFromFormat('Y-m-d', $tglSelesai);

    $d1Valid = $d1 && $d1->format('Y-m-d') === $tglMulai;
    $d2Valid = $d2 && $d2->format('Y-m-d') === $tglSelesai;

    if (!$d1Valid || !$d2Valid) {
        $tanggalError = 'Format tanggal tidak valid.';
    } elseif ($d2 < $d1) {
        $tanggalError = 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.';
    } else {
        $durasiHari = (int) $d1->diff($d2)->days + 1;
        $tanggalValid = true;
    }
}

$isLoggedIn = isset($_SESSION['user_id']);
$userId = (int) ($_SESSION['user_id'] ?? 0);
$userNama = $_SESSION['nama'] ?? '';
$userRole = $_SESSION['role'] ?? '';

$kendaraanList = [];
$bookedUnitIds = [];
$pendingSewa = null;
$dbError = '';

$conn = getDBConnection();

if ($conn) {
    // Cek jika pelanggan punya transaksi yang menunggu pembayaran
    if ($isLoggedIn && $userRole === 'pelanggan' && $userId > 0) {
        $pendingSql = "SELECT s.id_penyewaan, s.kode_sewa, k.nama_unit
                       FROM penyewaan s
                       JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
                       JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
                       WHERE pl.id_pengguna = ?
                         AND s.status_sewa = 'menunggu_pembayaran'
                       ORDER BY s.id_penyewaan DESC
                       LIMIT 1";
        $pendingStmt = mysqli_prepare($conn, $pendingSql);
        if ($pendingStmt) {
            mysqli_stmt_bind_param($pendingStmt, 'i', $userId);
            mysqli_stmt_execute($pendingStmt);
            $pendingRes = mysqli_stmt_get_result($pendingStmt);
            $pendingSewa = mysqli_fetch_assoc($pendingRes) ?: null;
            mysqli_stmt_close($pendingStmt);
        }
    }

    // Cek unit bentrok jika rentang tanggal dipilih
    if ($tanggalValid) {
        $bentrokSql = "SELECT DISTINCT id_kendaraan
                       FROM penyewaan
                       WHERE status_sewa IN ('menunggu_pembayaran', 'menunggu_verifikasi', 'dikonfirmasi', 'berjalan')
                         AND tanggal_mulai <= ?
                         AND tanggal_selesai >= ?";
        $bentrokStmt = mysqli_prepare($conn, $bentrokSql);

        if ($bentrokStmt) {
            mysqli_stmt_bind_param($bentrokStmt, 'ss', $tglSelesai, $tglMulai);
            mysqli_stmt_execute($bentrokStmt);
            $bentrokRes = mysqli_stmt_get_result($bentrokStmt);

            while ($bRow = mysqli_fetch_assoc($bentrokRes)) {
                $bookedUnitIds[(int) $bRow['id_kendaraan']] = true;
            }
            mysqli_stmt_close($bentrokStmt);
        }
    }

    // Query daftar kendaraan sesuai filter
    $sql = 'SELECT id_kendaraan, kode_unit, plat_nomor, nama_unit, jenis_kendaraan,
                   kapasitas_kursi, tarif_per_hari, tarif_driver_per_hari,
                   foto_url, deskripsi, status_unit
            FROM kendaraan';
    $conditions = [];
    $types = '';
    $params = [];

    if ($jenisFilter !== 'semua') {
        $conditions[] = 'jenis_kendaraan = ?';
        $types .= 's';
        $params[] = $jenisFilter;
    }

    if ($cariUnit !== '') {
        $conditions[] = '(nama_unit LIKE ? OR kode_unit LIKE ? OR plat_nomor LIKE ?)';
        $likeCari = '%' . $cariUnit . '%';
        $types .= 'sss';
        $params[] = $likeCari;
        $params[] = $likeCari;
        $params[] = $likeCari;
    }

    if (!empty($conditions)) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }

    $sql .= ' ORDER BY id_kendaraan ASC';
    $stmt = mysqli_prepare($conn, $sql);

    if ($stmt) {
        if ($types !== '') {
            mysqli_stmt_bind_param($stmt, $types, ...$params);
        }
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        while ($row = mysqli_fetch_assoc($result)) {
            $kendaraanList[] = $row;
        }
        mysqli_stmt_close($stmt);
    } else {
        $dbError = 'Gagal menyiapkan query data kendaraan.';
    }
} else {
    $dbError = 'Koneksi basis data belum tersedia.';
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

function buildFilterUrl(array $overrides = []): string
{
    global $jenisFilter, $cariUnit, $tglMulai, $tglSelesai;

    $query = [
        'jenis' => array_key_exists('jenis', $overrides) ? $overrides['jenis'] : $jenisFilter,
        'cari' => array_key_exists('cari', $overrides) ? $overrides['cari'] : $cariUnit,
        'tgl_mulai' => array_key_exists('tgl_mulai', $overrides) ? $overrides['tgl_mulai'] : $tglMulai,
        'tgl_selesai' => array_key_exists('tgl_selesai', $overrides) ? $overrides['tgl_selesai'] : $tglSelesai,
    ];

    $clean = [];
    foreach ($query as $k => $v) {
        if ($v !== '') {
            $clean[$k] = $v;
        }
    }

    return 'index.php' . (!empty($clean) ? '?' . http_build_query($clean) : '') . '#armada';
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nusantara Travel — Penyewaan Armada &amp; Travel Eksekutif</title>

    <!-- Google Fonts: Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Plus Jakarta Sans"', 'sans-serif'],
                    },
                    colors: {
                        navy: {
                            DEFAULT: '#0B2545',
                            light: '#133B6B',
                            dark: '#061529',
                        },
                        amberGold: {
                            DEFAULT: '#F59E0B',
                            hover: '#D97706',
                            light: '#FEF3C7',
                        },
                        surface: '#F8FAFC',
                    },
                    boxShadow: {
                        'soft': '0 10px 30px -10px rgba(11, 37, 69, 0.08)',
                        'float': '0 20px 40px -15px rgba(11, 37, 69, 0.15)',
                    }
                }
            }
        }
    </script>

    <!-- Phosphor Icons -->
    <script src="https://unpkg.com/@phosphor-icons/web"></script>

    <style>
        body {
            background-color: #F8FAFC;
            color: #1E293B;
            font-family: 'Plus Jakarta Sans', sans-serif;
        }
        .navbar-scrolled {
            background-color: rgba(255, 255, 255, 0.94);
            backdrop-filter: blur(12px);
            -webkit-backdrop-filter: blur(12px);
            box-shadow: 0 4px 20px -2px rgba(11, 37, 69, 0.08);
        }
        .hero-bg {
            background: linear-gradient(135deg, #061529 0%, #0B2545 55%, #164273 100%);
            position: relative;
            overflow: hidden;
        }
        .hero-bg::before {
            content: '';
            position: absolute;
            top: -20%;
            right: -10%;
            width: 600px;
            height: 600px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(245, 158, 11, 0.14) 0%, rgba(245, 158, 11, 0) 70%);
            pointer-events: none;
        }
        .hero-bg::after {
            content: '';
            position: absolute;
            bottom: -30%;
            left: -10%;
            width: 500px;
            height: 500px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(56, 189, 248, 0.1) 0%, rgba(56, 189, 248, 0) 70%);
            pointer-events: none;
        }
        .fleet-card {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .fleet-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 35px -10px rgba(11, 37, 69, 0.12);
        }
    </style>
</head>
<body class="antialiased selection:bg-amberGold/30 selection:text-navy">

    <!-- ==================== 1. STICKY NAVBAR ==================== -->
    <header id="navbar" class="fixed top-0 left-0 right-0 z-50 transition-all duration-300 text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex items-center justify-between h-20">
                <!-- Logo -->
                <a href="index.php" class="flex items-center gap-2.5 group">
                    <div class="w-10 h-10 rounded-xl bg-amberGold flex items-center justify-center text-navy shadow-lg group-hover:scale-105 transition-transform">
                        <i class="ph-fill ph-compass text-2xl"></i>
                    </div>
                    <div class="flex flex-col">
                        <span class="font-extrabold text-xl tracking-tight leading-none">Nusantara<span class="text-amberGold">Travel</span></span>
                        <span class="text-[10px] font-medium tracking-widest uppercase opacity-75">Executive Fleet</span>
                    </div>
                </a>

                <!-- Desktop Navigation -->
                <nav class="hidden md:flex items-center gap-8 text-sm font-semibold">
                    <a href="#beranda" class="hover:text-amberGold transition-colors">Beranda</a>
                    <a href="#armada" class="hover:text-amberGold transition-colors">Armada</a>
                    <a href="#layanan" class="hover:text-amberGold transition-colors">Layanan</a>
                    <a href="#destinasi" class="hover:text-amberGold transition-colors">Rute Populer</a>
                    <?php if ($isLoggedIn): ?>
                        <?php if ($userRole === 'admin'): ?>
                            <a href="admin/index.php" class="hover:text-amberGold transition-colors">Dashboard Admin</a>
                            <a href="admin/laporan.php" class="hover:text-amberGold transition-colors">Laporan</a>
                        <?php else: ?>
                            <a href="riwayat_sewa.php" class="hover:text-amberGold transition-colors">Riwayat Sewa</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </nav>

                <!-- Auth Buttons -->
                <div class="hidden md:flex items-center gap-3">
                    <?php if ($isLoggedIn): ?>
                        <span class="text-xs font-medium opacity-80 mr-1">Halo, <?= htmlspecialchars($userNama, ENT_QUOTES, 'UTF-8') ?></span>
                        <a href="logout.php" class="px-4 py-2 text-sm font-semibold rounded-xl border border-current/25 hover:bg-white/10 transition-colors">
                            Logout
                        </a>
                    <?php else: ?>
                        <a href="login.php" class="px-4 py-2 text-sm font-semibold rounded-xl hover:bg-white/10 transition-colors">
                            Masuk
                        </a>
                        <a href="register.php" class="px-5 py-2.5 text-sm font-bold bg-amberGold hover:bg-amberGold-hover text-navy rounded-xl shadow-md transition-all hover:shadow-lg">
                            Daftar
                        </a>
                    <?php endif; ?>
                </div>

                <!-- Mobile Menu Button -->
                <button id="mobile-menu-btn" class="md:hidden p-2 rounded-xl hover:bg-white/10 transition-colors" aria-label="Menu">
                    <i class="ph ph-list text-2xl"></i>
                </button>
            </div>
        </div>

        <!-- Mobile Dropdown Menu -->
        <div id="mobile-menu" class="hidden md:hidden bg-white text-slate-800 border-t border-slate-100 shadow-xl px-4 pt-3 pb-5 space-y-2">
            <a href="#beranda" class="block px-4 py-2.5 rounded-xl font-semibold hover:bg-slate-50">Beranda</a>
            <a href="#armada" class="block px-4 py-2.5 rounded-xl font-semibold hover:bg-slate-50">Armada</a>
            <a href="#layanan" class="block px-4 py-2.5 rounded-xl font-semibold hover:bg-slate-50">Layanan</a>
            <a href="#destinasi" class="block px-4 py-2.5 rounded-xl font-semibold hover:bg-slate-50">Rute Populer</a>
            <?php if ($isLoggedIn): ?>
                <?php if ($userRole === 'admin'): ?>
                    <a href="admin/index.php" class="block px-4 py-2.5 rounded-xl font-semibold hover:bg-slate-50">Dashboard Admin</a>
                    <a href="admin/laporan.php" class="block px-4 py-2.5 rounded-xl font-semibold hover:bg-slate-50">Laporan</a>
                <?php else: ?>
                    <a href="riwayat_sewa.php" class="block px-4 py-2.5 rounded-xl font-semibold hover:bg-slate-50">Riwayat Sewa</a>
                <?php endif; ?>
                <div class="pt-3 border-t border-slate-100">
                    <a href="logout.php" class="block text-center py-2.5 rounded-xl font-bold text-navy border border-navy/20">Logout</a>
                </div>
            <?php else: ?>
                <div class="pt-3 flex gap-2 border-t border-slate-100">
                    <a href="login.php" class="flex-1 text-center py-2.5 rounded-xl font-bold text-navy border border-navy/20">Masuk</a>
                    <a href="register.php" class="flex-1 text-center py-2.5 rounded-xl font-bold bg-amberGold text-navy">Daftar</a>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- ==================== 2. HERO SECTION ==================== -->
    <section id="beranda" class="hero-bg pt-32 pb-28 lg:pt-40 lg:pb-36 text-white">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
            <?php if ($loggedOutNotice): ?>
                <div class="max-w-2xl mx-auto mb-6 px-4 py-3 rounded-xl bg-emerald-500/20 border border-emerald-400/30 text-emerald-100 text-sm text-center font-medium">
                    Kamu telah keluar dari akun.
                </div>
            <?php endif; ?>

            <?php if ($pendingSewa): ?>
                <div class="max-w-3xl mx-auto mb-6 px-5 py-3.5 rounded-2xl bg-amberGold/20 border border-amberGold/40 text-amber-100 text-sm flex flex-wrap items-center justify-between gap-3">
                    <span>
                        Kamu memiliki pengajuan sewa <strong><?= htmlspecialchars($pendingSewa['kode_sewa'], ENT_QUOTES, 'UTF-8') ?></strong>
                        (<?= htmlspecialchars($pendingSewa['nama_unit'], ENT_QUOTES, 'UTF-8') ?>) yang menunggu pembayaran.
                    </span>
                    <a href="pembayaran.php?id=<?= (int) $pendingSewa['id_penyewaan'] ?>" class="px-4 py-2 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-xs transition-colors">
                        Lanjut Bayar &rarr;
                    </a>
                </div>
            <?php endif; ?>

            <div class="max-w-3xl mx-auto text-center">
                <div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full bg-white/10 backdrop-blur-md border border-white/15 text-amberGold text-xs font-bold tracking-wide uppercase mb-6">
                    <i class="ph-fill ph-sparkle"></i>
                    Standar Baru Perjalanan Wisata &amp; Bisnis
                </div>
                <h1 class="text-4xl sm:text-5xl lg:text-6xl font-extrabold tracking-tight leading-[1.15] mb-6">
                    Perjalanan Nyaman ke Setiap Sudut <span class="text-amberGold">Nusantara</span>
                </h1>
                <p class="text-base sm:text-lg text-slate-300 leading-relaxed mb-10 max-w-2xl mx-auto">
                    Sewa armada pariwisata dan eksekutif terbaik mulai dari Big Bus SHD, Hiace Premio, hingga Innova Zenix. Harga transparan, unit terawat, dan sopir profesional berpengalaman.
                </p>
            </div>
        </div>
    </section>

    <!-- ==================== FLOATING BOOKING SEARCH BAR ==================== -->
    <div class="max-w-6xl mx-auto px-4 sm:px-6 -mt-16 relative z-20">
        <div class="bg-white rounded-2xl shadow-float border border-slate-100 p-4 sm:p-6">
            <form method="GET" action="index.php#armada" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5 items-end">
                <!-- Cari Nama / Plat -->
                <div>
                    <label for="cari" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1.5">Cari Nama / Plat</label>
                    <div class="relative">
                        <i class="ph ph-magnifying-glass absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                        <input
                            type="text"
                            id="cari"
                            name="cari"
                            placeholder="HiAce, Elf, T 1201"
                            value="<?= htmlspecialchars($cariUnit, ENT_QUOTES, 'UTF-8') ?>"
                            class="w-full pl-10 pr-3 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-amberGold focus:border-transparent"
                        >
                    </div>
                </div>

                <!-- Jenis Armada -->
                <div>
                    <label for="jenis" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1.5">Jenis Armada</label>
                    <div class="relative">
                        <i class="ph ph-bus absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-lg"></i>
                        <select id="jenis" name="jenis" class="w-full pl-10 pr-3 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-amberGold focus:border-transparent">
                            <option value="semua" <?= $jenisFilter === 'semua' ? 'selected' : '' ?>>Semua Armada</option>
                            <option value="bus" <?= $jenisFilter === 'bus' ? 'selected' : '' ?>>Bus Pariwisata</option>
                            <option value="elf" <?= $jenisFilter === 'elf' ? 'selected' : '' ?>>Elf</option>
                            <option value="mobil_pariwisata" <?= $jenisFilter === 'mobil_pariwisata' ? 'selected' : '' ?>>Mobil Pariwisata</option>
                        </select>
                    </div>
                </div>

                <!-- Tanggal Mulai -->
                <div>
                    <label for="tgl_mulai" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1.5">Tanggal Mulai</label>
                    <input
                        type="date"
                        id="tgl_mulai"
                        name="tgl_mulai"
                        value="<?= htmlspecialchars($tglMulai, ENT_QUOTES, 'UTF-8') ?>"
                        class="w-full px-3 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-amberGold focus:border-transparent"
                    >
                </div>

                <!-- Tanggal Selesai -->
                <div>
                    <label for="tgl_selesai" class="block text-xs font-bold text-slate-500 uppercase tracking-wider mb-1.5">Tanggal Selesai</label>
                    <input
                        type="date"
                        id="tgl_selesai"
                        name="tgl_selesai"
                        value="<?= htmlspecialchars($tglSelesai, ENT_QUOTES, 'UTF-8') ?>"
                        class="w-full px-3 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-slate-800 focus:outline-none focus:ring-2 focus:ring-amberGold focus:border-transparent"
                    >
                </div>

                <!-- Tombol Cari -->
                <div class="flex gap-2">
                    <button type="submit" class="flex-1 py-3.5 px-5 bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm rounded-xl shadow-md hover:shadow-lg transition-all flex items-center justify-center gap-1.5">
                        <i class="ph-bold ph-magnifying-glass text-base"></i>
                        Cari
                    </button>
                    <a href="index.php" class="py-3.5 px-3.5 bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold text-sm rounded-xl transition-colors" title="Reset Filter">
                        <i class="ph-bold ph-arrow-counter-clockwise text-base"></i>
                    </a>
                </div>
            </form>

            <?php if ($tanggalError !== ''): ?>
                <div class="mt-4 px-4 py-2.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                    <?= htmlspecialchars($tanggalError, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php elseif ($tanggalValid && $durasiHari > 0): ?>
                <div class="mt-4 px-4 py-2.5 rounded-xl bg-amberGold-light border border-amber-300 text-amber-900 text-sm font-medium">
                    Estimasi durasi sewa: <strong><?= $durasiHari ?> hari</strong>
                    (<?= htmlspecialchars($tglMulai, ENT_QUOTES, 'UTF-8') ?> s.d. <?= htmlspecialchars($tglSelesai, ENT_QUOTES, 'UTF-8') ?>).
                    Ketersediaan unit dicek otomatis terhadap jadwal sewa aktif.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ==================== 3. KEUNGGULAN LAYANAN ==================== -->
    <section id="layanan" class="py-20 lg:py-24">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-soft hover:border-amberGold/40 transition-colors">
                    <div class="w-12 h-12 rounded-xl bg-navy/5 text-navy flex items-center justify-center mb-4">
                        <i class="ph-fill ph-shield-check text-2xl"></i>
                    </div>
                    <h3 class="font-bold text-navy text-lg mb-1.5">Armada Terawat</h3>
                    <p class="text-sm text-slate-500 leading-relaxed">Inspeksi rutin, interior bersih wangi, dan standar keselamatan tinggi sebelum berangkat.</p>
                </div>

                <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-soft hover:border-amberGold/40 transition-colors">
                    <div class="w-12 h-12 rounded-xl bg-amberGold/15 text-amberGold-hover flex items-center justify-center mb-4">
                        <i class="ph-fill ph-steering-wheel text-2xl"></i>
                    </div>
                    <h3 class="font-bold text-navy text-lg mb-1.5">Sopir Berpengalaman</h3>
                    <p class="text-sm text-slate-500 leading-relaxed">Driver ramah, menguasai rute wisata &amp; antar kota di seluruh Indonesia.</p>
                </div>

                <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-soft hover:border-amberGold/40 transition-colors">
                    <div class="w-12 h-12 rounded-xl bg-navy/5 text-navy flex items-center justify-center mb-4">
                        <i class="ph-fill ph-tag text-2xl"></i>
                    </div>
                    <h3 class="font-bold text-navy text-lg mb-1.5">Harga Transparan</h3>
                    <p class="text-sm text-slate-500 leading-relaxed">Tarif sewa jelas di awal tanpa biaya tersembunyi, lengkap dengan invoice resmi.</p>
                </div>

                <div class="bg-white p-6 rounded-2xl border border-slate-100 shadow-soft hover:border-amberGold/40 transition-colors">
                    <div class="w-12 h-12 rounded-xl bg-amberGold/15 text-amberGold-hover flex items-center justify-center mb-4">
                        <i class="ph-fill ph-headset text-2xl"></i>
                    </div>
                    <h3 class="font-bold text-navy text-lg mb-1.5">Layanan 24/7</h3>
                    <p class="text-sm text-slate-500 leading-relaxed">Tim support siap membantu reservasi, perubahan jadwal, atau darurat kapan saja.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================== 4. KATALOG ARMADA (DATA ASLI DATABASE) ==================== -->
    <section id="armada" class="py-16 lg:py-24 bg-white border-y border-slate-100">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <!-- Header & Filter Tabs -->
            <div class="flex flex-col md:flex-row md:items-end justify-between gap-6 mb-12">
                <div>
                    <span class="text-xs font-bold uppercase tracking-widest text-amberGold-hover">Pilihan Kendaraan</span>
                    <h2 class="text-3xl sm:text-4xl font-extrabold text-navy mt-2">Armada Eksekutif Kami</h2>
                    <p class="text-slate-500 mt-2 max-w-xl">
                        Menampilkan <strong><?= count($kendaraanList) ?> unit</strong> sesuai kebutuhan perjalanan Anda.
                    </p>
                </div>

                <!-- Filter Tabs (Sinkron dengan PHP GET) -->
                <div class="inline-flex flex-wrap p-1.5 bg-slate-100 rounded-xl self-start md:self-auto gap-1">
                    <?php
                        $chips = [
                            'semua' => 'Semua',
                            'bus' => 'Bus',
                            'elf' => 'Elf',
                            'mobil_pariwisata' => 'Mobil Pariwisata',
                        ];
                    ?>
                    <?php foreach ($chips as $key => $label): ?>
                        <a
                            href="<?= htmlspecialchars(buildFilterUrl(['jenis' => $key]), ENT_QUOTES, 'UTF-8') ?>"
                            class="px-4 py-2 rounded-lg text-sm transition-all <?= $jenisFilter === $key ? 'bg-white text-navy shadow-sm font-bold' : 'text-slate-600 hover:text-navy font-semibold' ?>"
                        >
                            <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <?php if ($dbError !== ''): ?>
                <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                    <?= htmlspecialchars($dbError, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php elseif (empty($kendaraanList)): ?>
                <div class="text-center py-16 bg-slate-50 rounded-2xl border border-slate-200">
                    <i class="ph-duotone ph-car text-5xl text-slate-300 mb-3"></i>
                    <p class="text-slate-500 font-medium mb-4">Belum ada kendaraan yang cocok dengan filter atau pencarian saat ini.</p>
                    <a href="index.php#armada" class="inline-flex items-center px-5 py-2.5 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm transition-colors">
                        Tampilkan Semua Unit
                    </a>
                </div>
            <?php else: ?>
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-7">
                    <?php foreach ($kendaraanList as $unit): ?>
                        <?php
                            $unitId = (int) $unit['id_kendaraan'];
                            $tarifDasar = (float) $unit['tarif_per_hari'];
                            $estimasiTotal = $tanggalValid && $durasiHari > 0 ? $tarifDasar * $durasiHari : $tarifDasar;
                            $labelHarga = $tanggalValid && $durasiHari > 0 ? "Estimasi {$durasiHari} hari" : "Mulai dari";

                            $status = $unit['status_unit'];
                            $isBentrok = $tanggalValid && isset($bookedUnitIds[$unitId]);
                            $bisaDisewa = ($status === 'tersedia') && !$isBentrok;

                            $badgeStatus = $isBentrok ? 'Terbooking' : ucfirst($status);
                            $badgeClass = $bisaDisewa
                                ? 'bg-emerald-500 text-white'
                                : ($isBentrok || $status === 'disewa' ? 'bg-amber-500 text-navy' : 'bg-rose-500 text-white');

                            $fotoPath = !empty($unit['foto_url']) ? 'assets/img/kendaraan/' . basename($unit['foto_url']) : '';
                            $detailUrl = 'detail_kendaraan.php?id=' . $unitId . ($tanggalValid ? '&tgl_mulai=' . urlencode($tglMulai) . '&tgl_selesai=' . urlencode($tglSelesai) : '');
                        ?>
                        <article class="fleet-card bg-white rounded-2xl border border-slate-100 shadow-soft overflow-hidden flex flex-col">
                            <!-- Foto / Visual Unit -->
                            <div class="h-52 relative overflow-hidden bg-gradient-to-br from-navy via-[#133B6B] to-[#1D5B8E]">
                                <?php if ($fotoPath !== '' && file_exists(__DIR__ . '/' . $fotoPath)): ?>
                                    <img
                                        src="<?= htmlspecialchars($fotoPath, ENT_QUOTES, 'UTF-8') ?>"
                                        alt="<?= htmlspecialchars($unit['nama_unit'], ENT_QUOTES, 'UTF-8') ?>"
                                        class="w-full h-full object-cover"
                                    >
                                    <div class="absolute inset-0 bg-gradient-to-t from-navy/80 via-navy/10 to-transparent"></div>
                                <?php endif; ?>

                                <div class="absolute top-4 left-4 right-4 flex justify-between items-start gap-2">
                                    <span class="px-3 py-1 rounded-full bg-white/90 backdrop-blur-md text-navy text-xs font-bold tracking-wide shadow-sm">
                                        <?= htmlspecialchars(labelJenis($unit['jenis_kendaraan']), ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                    <span class="px-3 py-1 rounded-full text-xs font-bold shadow-sm <?= $badgeClass ?>">
                                        <?= htmlspecialchars($badgeStatus, ENT_QUOTES, 'UTF-8') ?>
                                    </span>
                                </div>

                                <div class="absolute bottom-3.5 left-4 right-4 flex items-end justify-between gap-2 text-white">
                                    <div>
                                        <h3 class="text-xl font-extrabold tracking-tight leading-tight"><?= htmlspecialchars($unit['nama_unit'], ENT_QUOTES, 'UTF-8') ?></h3>
                                        <p class="text-[11px] font-medium text-white/80">
                                            <?= htmlspecialchars($unit['kode_unit'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars($unit['plat_nomor'], ENT_QUOTES, 'UTF-8') ?>
                                        </p>
                                    </div>
                                    <span class="shrink-0 px-2.5 py-1 rounded-full bg-amberGold text-navy text-xs font-bold flex items-center gap-1 shadow-sm">
                                        <i class="ph-fill ph-users"></i> <?= (int) $unit['kapasitas_kursi'] ?> Kursi
                                    </span>
                                </div>
                            </div>

                            <!-- Body Kartu -->
                            <div class="p-5 flex-1 flex flex-col">
                                <p class="text-sm text-slate-500 leading-relaxed mb-5 line-clamp-2">
                                    <?= htmlspecialchars($unit['deskripsi'] ?? 'Armada terawat, bersih, dan siap menemani perjalanan wisata Anda.', ENT_QUOTES, 'UTF-8') ?>
                                </p>

                                <div class="mt-auto pt-4 border-t border-slate-100 flex items-end justify-between gap-2 mb-4">
                                    <div>
                                        <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider"><?= htmlspecialchars($labelHarga, ENT_QUOTES, 'UTF-8') ?></span>
                                        <span class="text-xl font-extrabold text-navy"><?= formatRupiah($estimasiTotal) ?></span>
                                        <?php if (!$tanggalValid): ?>
                                            <span class="text-xs text-slate-500 font-medium">/ hari</span>
                                        <?php endif; ?>
                                        <span class="block text-[11px] text-amberGold-hover font-semibold mt-0.5">
                                            + Driver <?= formatRupiah((float) $unit['tarif_driver_per_hari']) ?>/hari
                                        </span>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-2.5">
                                    <a href="<?= htmlspecialchars($detailUrl, ENT_QUOTES, 'UTF-8') ?>" class="text-center py-2.5 px-3 rounded-xl font-bold text-sm text-navy bg-slate-100 hover:bg-slate-200 transition-colors">
                                        Detail
                                    </a>
                                    <?php if ($bisaDisewa): ?>
                                        <a href="<?= htmlspecialchars($detailUrl, ENT_QUOTES, 'UTF-8') ?>" class="text-center py-2.5 px-3 rounded-xl font-bold text-sm text-navy bg-amberGold hover:bg-amberGold-hover shadow-sm transition-all">
                                            Sewa Sekarang
                                        </a>
                                    <?php else: ?>
                                        <a href="detail_kendaraan.php?id=<?= $unitId ?>" class="text-center py-2.5 px-3 rounded-xl font-bold text-sm text-slate-500 bg-slate-100 hover:bg-slate-200 transition-colors">
                                            Lihat Jadwal
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- ==================== 5. DESTINASI POPULER / RUTE FAVORIT ==================== -->
    <section id="destinasi" class="py-20 lg:py-24">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="text-center max-w-2xl mx-auto mb-12">
                <span class="text-xs font-bold uppercase tracking-widest text-amberGold-hover">Inspirasi Perjalanan</span>
                <h2 class="text-3xl sm:text-4xl font-extrabold text-navy mt-2">Rute &amp; Destinasi Favorit</h2>
                <p class="text-slate-500 mt-2">Layanan charter dan drop-off terpopuler bersama Nusantara Travel.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-4 gap-5 auto-rows-[210px]">
                <div class="md:col-span-2 md:row-span-2 rounded-2xl overflow-hidden relative group shadow-soft bg-gradient-to-br from-navy via-[#133B6B] to-[#0E7490]">
                    <img src="assets/img/destinasi/semarang-yogyakarta.jpg" alt="Semarang Yogyakarta" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    <div class="absolute inset-0 bg-gradient-to-t from-navy/90 via-navy/35 to-transparent"></div>
                    <div class="relative z-10 h-full p-7 flex flex-col justify-end text-white">
                        <span class="inline-block w-fit px-3 py-1 rounded-full bg-amberGold text-navy text-xs font-bold mb-3">Terfavorit</span>
                        <h3 class="text-2xl sm:text-3xl font-extrabold mb-1">Semarang &mdash; Yogyakarta</h3>
                        <p class="text-sm text-slate-200 max-w-md">Perjalanan wisata budaya, Malioboro, Borobudur, hingga tour kampus dengan armada nyaman.</p>
                    </div>
                </div>

                <div class="md:col-span-2 rounded-2xl overflow-hidden relative group shadow-soft bg-gradient-to-br from-[#0F2942] to-[#1E5288]">
                    <img src="assets/img/destinasi/dieng-wonosobo.jpg" alt="Dieng Plateau Wonosobo" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    <div class="absolute inset-0 bg-gradient-to-t from-navy/90 via-navy/35 to-transparent"></div>
                    <div class="relative z-10 h-full p-6 flex flex-col justify-end text-white">
                        <span class="text-amberGold text-xs font-bold uppercase tracking-wider mb-1">Wisata Alam</span>
                        <h3 class="text-xl font-bold">Dieng Plateau &amp; Wonosobo</h3>
                        <p class="text-xs text-slate-200 mt-1">Cocok untuk Hiace Premio &amp; Elf Long.</p>
                    </div>
                </div>

                <div class="rounded-2xl overflow-hidden relative group shadow-soft bg-gradient-to-br from-[#1B3A5C] to-[#2B5876]">
                    <img src="assets/img/destinasi/bali-overland.jpg" alt="Bali Overland" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    <div class="absolute inset-0 bg-gradient-to-t from-navy/90 via-navy/35 to-transparent"></div>
                    <div class="relative z-10 h-full p-6 flex flex-col justify-end text-white">
                        <h3 class="text-lg font-bold">Bali Overland</h3>
                        <p class="text-xs text-slate-200 mt-1">Paket Big Bus SHD</p>
                    </div>
                </div>

                <div class="rounded-2xl overflow-hidden relative group shadow-soft bg-gradient-to-br from-[#0B2545] to-[#3B4252]">
                    <img src="assets/img/destinasi/bandung-jakarta.jpg" alt="Bandung Jakarta" class="absolute inset-0 w-full h-full object-cover group-hover:scale-105 transition-transform duration-500">
                    <div class="absolute inset-0 bg-gradient-to-t from-navy/90 via-navy/35 to-transparent"></div>
                    <div class="relative z-10 h-full p-6 flex flex-col justify-end text-white">
                        <h3 class="text-lg font-bold">Bandung &amp; Jakarta</h3>
                        <p class="text-xs text-slate-200 mt-1">Dinas &amp; Family Trip</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ==================== 6. FOOTER ==================== -->
    <footer class="bg-navy-dark text-slate-300 pt-16 pb-10">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-10 pb-12 border-b border-white/10">
                <div class="md:col-span-2">
                    <div class="flex items-center gap-2.5 mb-4">
                        <div class="w-9 h-9 rounded-xl bg-amberGold flex items-center justify-center text-navy">
                            <i class="ph-fill ph-compass text-xl"></i>
                        </div>
                        <span class="font-extrabold text-xl text-white tracking-tight">Nusantara<span class="text-amberGold">Travel</span></span>
                    </div>
                    <p class="text-sm text-slate-400 leading-relaxed max-w-md">
                        Solusi penyewaan armada pariwisata dan perjalanan eksekutif terpercaya di Indonesia. Mengutamakan kenyamanan, ketepatan waktu, dan pelayanan prima di setiap kilometer perjalanan Anda.
                    </p>
                </div>

                <div>
                    <h4 class="text-white font-bold text-sm uppercase tracking-wider mb-4">Navigasi</h4>
                    <ul class="space-y-2.5 text-sm">
                        <li><a href="#beranda" class="hover:text-amberGold transition-colors">Beranda</a></li>
                        <li><a href="#armada" class="hover:text-amberGold transition-colors">Katalog Armada</a></li>
                        <li><a href="#layanan" class="hover:text-amberGold transition-colors">Keunggulan Layanan</a></li>
                        <li><a href="#destinasi" class="hover:text-amberGold transition-colors">Rute Populer</a></li>
                    </ul>
                </div>

                <div>
                    <h4 class="text-white font-bold text-sm uppercase tracking-wider mb-4">Hubungi Kami</h4>
                    <ul class="space-y-3 text-sm">
                        <li class="flex items-start gap-2.5">
                            <i class="ph-fill ph-map-pin text-amberGold text-lg mt-0.5"></i>
                            <span>Jl. Arteri Galuh Mas, Sirnabaya, Telukjambe Timur, Karawang</span>
                        </li>
                        <li class="flex items-center gap-2.5">
                            <i class="ph-fill ph-phone text-amberGold text-lg"></i>
                            <span>+62 812-7581-2041</span>
                        </li>
                        <li class="flex items-center gap-2.5">
                            <i class="ph-fill ph-envelope text-amberGold text-lg"></i>
                            <span>halo@nusantaratravel.id</span>
                        </li>
                    </ul>
                </div>
            </div>

            <div class="pt-8 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500">
                <p>&copy; <?= date('Y') ?> Nusantara Travel. Seluruh hak cipta dilindungi.</p>
                <p>Project Akhir Semester 3 Empat Matkuls</p>
            </div>
        </div>
    </footer>

    <script>
        // Sticky Navbar Glassmorphism Effect saat scroll
        window.addEventListener('scroll', () => {
            const navbar = document.getElementById('navbar');
            if (window.scrollY > 40) {
                navbar.classList.add('navbar-scrolled', 'text-navy');
                navbar.classList.remove('text-white');
            } else {
                navbar.classList.remove('navbar-scrolled', 'text-navy');
                navbar.classList.add('text-white');
            }
        });

        // Mobile Menu Toggle
        document.getElementById('mobile-menu-btn')?.addEventListener('click', () => {
            document.getElementById('mobile-menu').classList.toggle('hidden');
        });
    </script>
</body>
</html>