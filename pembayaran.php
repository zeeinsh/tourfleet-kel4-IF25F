<?php
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth_guard.php';

requireLogin('login.php');

$userId = (int) ($_SESSION['user_id'] ?? 0);
$userNama = $_SESSION['nama'] ?? '';
$idPenyewaan = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($_POST['id_penyewaan'] ?? 0);
$justCreated = isset($_GET['created']) && $_GET['created'] === '1';

if ($idPenyewaan <= 0) {
    header('Location: riwayat_sewa.php');
    exit;
}

$conn = getDBConnection();
$error = '';
$success = '';

function ambilDataSewa(mysqli $conn, int $idPenyewaan, int $userId): ?array
{
    $sql = 'SELECT s.id_penyewaan, s.kode_sewa, s.tanggal_mulai, s.tanggal_selesai,
                   s.durasi_hari, s.pakai_driver, s.tarif_harian_snapshot,
                   s.biaya_driver_snapshot, s.total_biaya, s.status_sewa, s.catatan,
                   k.kode_unit, k.plat_nomor, k.nama_unit, k.jenis_kendaraan, k.kapasitas_kursi
            FROM penyewaan s
            JOIN pelanggan pl ON s.id_pelanggan = pl.id_pelanggan
            JOIN kendaraan k ON s.id_kendaraan = k.id_kendaraan
            WHERE s.id_penyewaan = ? AND pl.id_pengguna = ?
            LIMIT 1';
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) return null;
    mysqli_stmt_bind_param($stmt, 'ii', $idPenyewaan, $userId);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $row = mysqli_fetch_assoc($res);
    mysqli_stmt_close($stmt);
    return $row ?: null;
}

$sewa = ambilDataSewa($conn, $idPenyewaan, $userId);
if (!$sewa) {
    header('Location: riwayat_sewa.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $metodeBayar = trim($_POST['metode_bayar'] ?? '');
    $jumlahBayar = (float) ($_POST['jumlah_bayar'] ?? 0);
    $allowedMetode = ['Transfer Bank BNI', 'Transfer Bank BRI', 'QRIS', 'Tunai di Kantor'];

    if (!in_array($sewa['status_sewa'], ['menunggu_pembayaran', 'menunggu_verifikasi'], true)) {
        $error = 'Status penyewaan ini tidak memerlukan konfirmasi pembayaran baru.';
    } elseif (!in_array($metodeBayar, $allowedMetode, true)) {
        $error = 'Pilih metode pembayaran yang tersedia.';
    } elseif ($jumlahBayar <= 0) {
        $error = 'Nominal pembayaran tidak valid.';
    } else {
        $buktiNamaFile = null;
        $hasFile = isset($_FILES['bukti_bayar']) && $_FILES['bukti_bayar']['error'] !== UPLOAD_ERR_NO_FILE;

        if ($metodeBayar !== 'Tunai di Kantor' && !$hasFile) {
            $error = 'Silakan unggah foto/file bukti pembayaran.';
        } elseif ($hasFile) {
            $file = $_FILES['bukti_bayar'];
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $error = 'Terjadi kesalahan saat mengunggah file bukti bayar.';
            } elseif ($file['size'] > 2 * 1024 * 1024) {
                $error = 'Ukuran file bukti bayar maksimal 2 MB.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $finfo->file($file['tmp_name']);
                $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
                if (!isset($mimeMap[$mime])) {
                    $error = 'Format bukti bayar harus JPG, PNG, WEBP, atau PDF.';
                } else {
                    $uploadDir = __DIR__ . '/uploads/bukti_bayar';
                    if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                    $ext = $mimeMap[$mime];
                    $buktiNamaFile = 'bukti_' . $sewa['kode_sewa'] . '_' . time() . '.' . $ext;
                    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $buktiNamaFile)) {
                        $error = 'Gagal menyimpan file bukti pembayaran ke server.';
                    }
                }
            }
        }

        if ($error === '') {
            mysqli_begin_transaction($conn);
            try {
                $insStmt = mysqli_prepare($conn, 'INSERT INTO pembayaran (id_penyewaan, jumlah_bayar, metode_bayar, bukti_bayar_url, status_bayar) VALUES (?, ?, ?, ?, ?)');
                $statusBayar = 'menunggu';
                mysqli_stmt_bind_param($insStmt, 'idsss', $idPenyewaan, $jumlahBayar, $metodeBayar, $buktiNamaFile, $statusBayar);
                if (!mysqli_stmt_execute($insStmt)) throw new Exception('Gagal menyimpan data pembayaran.');
                mysqli_stmt_close($insStmt);

                $updStmt = mysqli_prepare($conn, "UPDATE penyewaan SET status_sewa = 'menunggu_verifikasi' WHERE id_penyewaan = ?");
                mysqli_stmt_bind_param($updStmt, 'i', $idPenyewaan);
                if (!mysqli_stmt_execute($updStmt)) throw new Exception('Gagal memperbarui status transaksi.');
                mysqli_stmt_close($updStmt);

                mysqli_commit($conn);
                $success = 'Konfirmasi pembayaran berhasil dikirim. Admin akan segera memverifikasi pembayaranmu.';
                $sewa = ambilDataSewa($conn, $idPenyewaan, $userId);
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = $e->getMessage();
            }
        }
    }
}

$riwayatBayar = [];
$bayarStmt = mysqli_prepare($conn, 'SELECT id_pembayaran, tanggal_bayar, jumlah_bayar, metode_bayar, bukti_bayar_url, status_bayar, catatan_admin FROM pembayaran WHERE id_penyewaan = ? ORDER BY id_pembayaran DESC');
if ($bayarStmt) {
    mysqli_stmt_bind_param($bayarStmt, 'i', $idPenyewaan);
    mysqli_stmt_execute($bayarStmt);
    $bayarRes = mysqli_stmt_get_result($bayarStmt);
    while ($bRow = mysqli_fetch_assoc($bayarRes)) $riwayatBayar[] = $bRow;
    mysqli_stmt_close($bayarStmt);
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
    <title>Pembayaran <?= htmlspecialchars($sewa['kode_sewa'], ENT_QUOTES, 'UTF-8') ?> — Nusantara Travel</title>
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
                <a href="riwayat_sewa.php" class="text-amberGold">Riwayat Sewa</a>
            </nav>

            <div class="flex items-center gap-3">
                <span class="hidden sm:inline text-xs opacity-80">Halo, <?= htmlspecialchars($userNama, ENT_QUOTES, 'UTF-8') ?></span>
                <a href="logout.php" class="px-4 py-2 text-sm font-semibold rounded-xl border border-white/25 hover:bg-white/10 transition-colors">Logout</a>
            </div>
        </div>
    </header>

    <main class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-10 flex-1 w-full">
        <a href="riwayat_sewa.php" class="inline-flex items-center gap-2 text-sm font-bold text-navy hover:text-amberGold-hover mb-6">
            <i class="ph-bold ph-arrow-left"></i> Ke Riwayat Penyewaan
        </a>

        <?php if ($justCreated): ?>
            <div class="mb-5 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
                Pengajuan penyewaan berhasil dibuat dengan kode <strong><?= htmlspecialchars($sewa['kode_sewa'], ENT_QUOTES, 'UTF-8') ?></strong>. Silakan selesaikan pembayaran di bawah ini.
            </div>
        <?php endif; ?>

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

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            <section class="lg:col-span-7 bg-white rounded-2xl border border-slate-100 shadow-soft p-6 sm:p-8">
                <div class="flex items-center justify-between gap-3 mb-6">
                    <h2 class="text-xl font-extrabold text-navy">Rincian Tagihan Sewa</h2>
                    <span class="px-3 py-1 rounded-full text-xs font-bold capitalize <?= badgeClass($sewa['status_sewa']) ?>">
                        <?= htmlspecialchars(str_replace('_', ' ', $sewa['status_sewa']), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>

                <dl class="divide-y divide-slate-100 text-sm">
                    <div class="py-3 flex justify-between"><dt class="text-slate-500">Kode Sewa</dt><dd class="font-bold text-navy"><?= htmlspecialchars($sewa['kode_sewa'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                    <div class="py-3 flex justify-between"><dt class="text-slate-500">Armada</dt><dd class="font-bold text-navy"><?= htmlspecialchars($sewa['nama_unit'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars($sewa['plat_nomor'], ENT_QUOTES, 'UTF-8') ?>)</dd></div>
                    <div class="py-3 flex justify-between"><dt class="text-slate-500">Jadwal Sewa</dt><dd class="font-bold text-navy"><?= htmlspecialchars($sewa['tanggal_mulai'], ENT_QUOTES, 'UTF-8') ?> s.d. <?= htmlspecialchars($sewa['tanggal_selesai'], ENT_QUOTES, 'UTF-8') ?></dd></div>
                    <div class="py-3 flex justify-between"><dt class="text-slate-500">Durasi</dt><dd class="font-bold text-navy"><?= (int) $sewa['durasi_hari'] ?> hari</dd></div>
                    <div class="py-3 flex justify-between"><dt class="text-slate-500">Opsi Driver</dt><dd class="font-bold text-navy"><?= ((int) $sewa['pakai_driver'] === 1) ? 'Dengan Driver' : 'Lepas Kunci' ?></dd></div>
                    <div class="py-3 flex justify-between"><dt class="text-slate-500">Tarif Unit / Hari</dt><dd class="font-bold text-navy"><?= formatRupiah((float) $sewa['tarif_harian_snapshot']) ?></dd></div>
                    <div class="py-3 flex justify-between"><dt class="text-slate-500">Biaya Driver / Hari</dt><dd class="font-bold text-navy"><?= formatRupiah((float) $sewa['biaya_driver_snapshot']) ?></dd></div>
                    <div class="pt-4 flex justify-between items-center">
                        <dt class="font-bold text-navy">Total Tagihan</dt>
                        <dd class="text-2xl font-extrabold text-amberGold-hover"><?= formatRupiah((float) $sewa['total_biaya']) ?></dd>
                    </div>
                </dl>

                <div class="mt-6 p-4 rounded-2xl bg-sky-50 border border-sky-100 text-sm text-navy">
                    <strong class="block mb-1">Informasi Rekening Tujuan:</strong>
                    <div>BNI: <code class="bg-white px-2 py-0.5 rounded font-bold">1234-5678-90</code> a.n. PT Nusantara Travel</div>
                    <div class="mt-1">BRI: <code class="bg-white px-2 py-0.5 rounded font-bold">0987-01-002345-50-1</code> a.n. PT Nusantara Travel</div>
                </div>

                <?php if (!empty($riwayatBayar)): ?>
                    <div class="mt-6 space-y-2.5">
                        <h3 class="text-sm font-bold text-navy">Riwayat Pengajuan Pembayaran</h3>
                        <?php foreach ($riwayatBayar as $rb): ?>
                            <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50 text-xs sm:text-sm">
                                <div class="flex justify-between items-center mb-1">
                                    <strong class="text-navy"><?= htmlspecialchars($rb['metode_bayar'], ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold capitalize <?= badgeClass($rb['status_bayar']) ?>"><?= htmlspecialchars($rb['status_bayar'], ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div class="text-slate-600">Nominal: <strong><?= formatRupiah((float) $rb['jumlah_bayar']) ?></strong> &bull; <?= htmlspecialchars($rb['tanggal_bayar'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php if (!empty($rb['bukti_bayar_url'])): ?>
                                    <a href="uploads/bukti_bayar/<?= urlencode($rb['bukti_bayar_url']) ?>" target="_blank" class="inline-block mt-1.5 text-amberGold-hover font-bold hover:underline">Lihat Bukti Bayar &rarr;</a>
                                <?php endif; ?>
                                <?php if (!empty($rb['catatan_admin'])): ?>
                                    <div class="mt-1 text-slate-500">Catatan Admin: <?= htmlspecialchars($rb['catatan_admin'], ENT_QUOTES, 'UTF-8') ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>

            <section class="lg:col-span-5 bg-white rounded-2xl border border-slate-100 shadow-soft p-6 sm:p-8">
                <h2 class="text-xl font-extrabold text-navy mb-1">Konfirmasi Pembayaran</h2>
                <p class="text-sm text-slate-500 mb-6">Isi detail pembayaran dan unggah bukti transfer agar pesanan segera diverifikasi.</p>

                <?php if (in_array($sewa['status_sewa'], ['menunggu_pembayaran', 'menunggu_verifikasi'], true)): ?>
                    <form method="POST" action="pembayaran.php?id=<?= (int) $sewa['id_penyewaan'] ?>" enctype="multipart/form-data" class="space-y-4">
                        <input type="hidden" name="id_penyewaan" value="<?= (int) $sewa['id_penyewaan'] ?>">

                        <div>
                            <label for="metode_bayar" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Metode Pembayaran</label>
                            <select id="metode_bayar" name="metode_bayar" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                                <option value="Transfer Bank BNI">Transfer Bank BNI</option>
                                <option value="Transfer Bank BRI">Transfer Bank BRI</option>
                                <option value="QRIS">QRIS</option>
                                <option value="Tunai di Kantor">Tunai di Kantor</option>
                            </select>
                        </div>

                        <div>
                            <label for="jumlah_bayar" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Nominal yang Dibayarkan (Rp)</label>
                            <input type="number" id="jumlah_bayar" name="jumlah_bayar" step="1000" min="1000" value="<?= (int) round((float) $sewa['total_biaya']) ?>" required class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                        </div>

                        <div>
                            <label for="bukti_bayar" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Bukti Pembayaran (JPG, PNG, WEBP, PDF - Maks. 2MB)</label>
                            <input type="file" id="bukti_bayar" name="bukti_bayar" accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-slate-600">
                        </div>

                        <button type="submit" class="w-full py-3.5 rounded-xl font-bold text-navy bg-amberGold hover:bg-amberGold-hover shadow-md hover:shadow-lg transition-all">
                            Kirim Konfirmasi Pembayaran
                        </button>
                    </form>
                <?php else: ?>
                    <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-sm">
                        Status penyewaan saat ini adalah <strong><?= htmlspecialchars(str_replace('_', ' ', $sewa['status_sewa']), ENT_QUOTES, 'UTF-8') ?></strong>. Tidak ada tagihan baru yang perlu dikirim.
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <footer class="bg-navy-dark text-slate-400 py-8 text-center text-xs mt-12">
        <p>&copy; <?= date('Y') ?> Nusantara Travel &mdash; Project Akhir Semester 3</p>
    </footer>
</body>
</html>