<?php
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/auth_guard.php';

requireRole('admin', '../login.php');

$adminNama = $_SESSION['nama'] ?? 'Admin';
$conn = getDBConnection();

$success = '';
$error = '';
$editUnit = null;

$allowedJenis = ['mobil_pariwisata', 'elf', 'bus'];
$allowedStatus = ['tersedia', 'disewa', 'perawatan'];

function prosesUploadFotoArmada(array $file, ?string $fotoLama = null): array
{
    if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'filename' => $fotoLama];
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Gagal mengunggah gambar kendaraan (kode: ' . $file['error'] . ').'];
    }

    if ($file['size'] > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Ukuran foto kendaraan maksimal 3 MB.'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $mimeMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    if (!isset($mimeMap[$mime])) {
        return ['ok' => false, 'error' => 'Format foto harus JPG, PNG, atau WEBP.'];
    }

    $uploadDir = dirname(__DIR__) . '/assets/img/kendaraan';
    if (!is_dir($uploadDir) && !@mkdir($uploadDir, 0775, true)) {
        return ['ok' => false, 'error' => 'Folder assets/img/kendaraan tidak bisa dibuat. Periksa permission folder di XAMPP.'];
    }

    if (!is_writable($uploadDir)) {
        return ['ok' => false, 'error' => 'Folder assets/img/kendaraan tidak memiliki izin tulis (permission denied).'];
    }

    $newFilename = 'unit_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3)) . '.' . $mimeMap[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $newFilename)) {
        return ['ok' => false, 'error' => 'Gagal memindahkan file foto kendaraan ke folder tujuan.'];
    }

    if (!empty($fotoLama)) {
        $oldPath = $uploadDir . '/' . basename($fotoLama);
        if (is_file($oldPath)) @unlink($oldPath);
    }

    return ['ok' => true, 'filename' => $newFilename];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $conn) {
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'tambah' || $aksi === 'edit') {
        $idKendaraan = (int) ($_POST['id_kendaraan'] ?? 0);
        $kodeUnit = strtoupper(trim($_POST['kode_unit'] ?? ''));
        $platNomor = strtoupper(trim($_POST['plat_nomor'] ?? ''));
        $namaUnit = trim($_POST['nama_unit'] ?? '');
        $jenisKendaraan = $_POST['jenis_kendaraan'] ?? '';
        $kapasitasKursi = (int) ($_POST['kapasitas_kursi'] ?? 0);
        $tarifPerHari = (float) ($_POST['tarif_per_hari'] ?? 0);
        $tarifDriver = max(0, (float) ($_POST['tarif_driver_per_hari'] ?? 0));
        $statusUnit = $_POST['status_unit'] ?? 'tersedia';
        $deskripsi = trim($_POST['deskripsi'] ?? '');

        if ($kodeUnit === '' || $platNomor === '' || $namaUnit === '') {
            $error = 'Kode unit, plat nomor, dan nama unit wajib diisi.';
        } elseif (!in_array($jenisKendaraan, $allowedJenis, true)) {
            $error = 'Jenis kendaraan tidak valid.';
        } elseif ($kapasitasKursi <= 0 || $tarifPerHari <= 0) {
            $error = 'Kapasitas kursi dan tarif sewa per hari harus lebih dari 0.';
        } elseif (!in_array($statusUnit, $allowedStatus, true)) {
            $error = 'Status unit tidak valid.';
        } else {
            if ($aksi === 'tambah') {
                $upload = prosesUploadFotoArmada($_FILES['foto_url'] ?? []);
                if (!$upload['ok']) {
                    $error = $upload['error'];
                } else {
                    $fotoFilename = $upload['filename'];
                    $stmt = mysqli_prepare($conn, 'INSERT INTO kendaraan (kode_unit, plat_nomor, nama_unit, jenis_kendaraan, kapasitas_kursi, tarif_per_hari, tarif_driver_per_hari, foto_url, deskripsi, status_unit) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                    if ($stmt) {
                        mysqli_stmt_bind_param($stmt, 'ssssiddsss', $kodeUnit, $platNomor, $namaUnit, $jenisKendaraan, $kapasitasKursi, $tarifPerHari, $tarifDriver, $fotoFilename, $deskripsi, $statusUnit);
                        if (mysqli_stmt_execute($stmt)) $success = 'Unit kendaraan baru berhasil ditambahkan.';
                        else $error = 'Gagal menambah unit (pastikan kode unit dan plat nomor belum terdaftar).';
                        mysqli_stmt_close($stmt);
                    }
                }
            } elseif ($aksi === 'edit' && $idKendaraan > 0) {
                $cekStmt = mysqli_prepare($conn, 'SELECT foto_url FROM kendaraan WHERE id_kendaraan = ? LIMIT 1');
                mysqli_stmt_bind_param($cekStmt, 'i', $idKendaraan);
                mysqli_stmt_execute($cekStmt);
                $existing = mysqli_fetch_assoc(mysqli_stmt_get_result($cekStmt));
                mysqli_stmt_close($cekStmt);

                if (!$existing) {
                    $error = 'Data unit kendaraan tidak ditemukan.';
                } else {
                    $upload = prosesUploadFotoArmada($_FILES['foto_url'] ?? [], $existing['foto_url']);
                    if (!$upload['ok']) {
                        $error = $upload['error'];
                    } else {
                        $fotoFilename = $upload['filename'];
                        $stmt = mysqli_prepare($conn, 'UPDATE kendaraan SET kode_unit = ?, plat_nomor = ?, nama_unit = ?, jenis_kendaraan = ?, kapasitas_kursi = ?, tarif_per_hari = ?, tarif_driver_per_hari = ?, foto_url = ?, deskripsi = ?, status_unit = ? WHERE id_kendaraan = ?');
                        if ($stmt) {
                            mysqli_stmt_bind_param($stmt, 'ssssiddsssi', $kodeUnit, $platNomor, $namaUnit, $jenisKendaraan, $kapasitasKursi, $tarifPerHari, $tarifDriver, $fotoFilename, $deskripsi, $statusUnit, $idKendaraan);
                            if (mysqli_stmt_execute($stmt)) $success = 'Data unit kendaraan berhasil diperbarui.';
                            else $error = 'Gagal memperbarui unit (periksa duplikasi kode unit/plat nomor).';
                            mysqli_stmt_close($stmt);
                        }
                    }
                }
            }
        }
    } elseif ($aksi === 'hapus') {
        $idKendaraan = (int) ($_POST['id_kendaraan'] ?? 0);
        if ($idKendaraan > 0) {
            $cekSewaStmt = mysqli_prepare($conn, 'SELECT COUNT(*) AS jml FROM penyewaan WHERE id_kendaraan = ?');
            mysqli_stmt_bind_param($cekSewaStmt, 'i', $idKendaraan);
            mysqli_stmt_execute($cekSewaStmt);
            $jmlSewa = (int) (mysqli_fetch_assoc(mysqli_stmt_get_result($cekSewaStmt))['jml'] ?? 0);
            mysqli_stmt_close($cekSewaStmt);

            if ($jmlSewa > 0) {
                $error = 'Unit tidak bisa dihapus karena sudah memiliki riwayat penyewaan. Ubah statusnya ke "perawatan" jika tidak beroperasi.';
            } else {
                $fotoStmt = mysqli_prepare($conn, 'SELECT foto_url FROM kendaraan WHERE id_kendaraan = ? LIMIT 1');
                mysqli_stmt_bind_param($fotoStmt, 'i', $idKendaraan);
                mysqli_stmt_execute($fotoStmt);
                $fotoRow = mysqli_fetch_assoc(mysqli_stmt_get_result($fotoStmt));
                mysqli_stmt_close($fotoStmt);

                $delStmt = mysqli_prepare($conn, 'DELETE FROM kendaraan WHERE id_kendaraan = ?');
                mysqli_stmt_bind_param($delStmt, 'i', $idKendaraan);
                if (mysqli_stmt_execute($delStmt)) {
                    if (!empty($fotoRow['foto_url'])) {
                        $oldPath = __DIR__ . '/../assets/img/kendaraan/' . basename($fotoRow['foto_url']);
                        if (is_file($oldPath)) @unlink($oldPath);
                    }
                    $success = 'Unit kendaraan berhasil dihapus.';
                } else {
                    $error = 'Gagal menghapus unit kendaraan.';
                }
                mysqli_stmt_close($delStmt);
            }
        }
    }
}

$editId = isset($_GET['edit']) ? (int) $_GET['edit'] : 0;
if ($editId > 0 && $conn) {
    $editStmt = mysqli_prepare($conn, 'SELECT * FROM kendaraan WHERE id_kendaraan = ? LIMIT 1');
    if ($editStmt) {
        mysqli_stmt_bind_param($editStmt, 'i', $editId);
        mysqli_stmt_execute($editStmt);
        $editUnit = mysqli_fetch_assoc(mysqli_stmt_get_result($editStmt)) ?: null;
        mysqli_stmt_close($editStmt);
    }
}

$daftarKendaraan = [];
if ($conn) {
    $res = mysqli_query($conn, 'SELECT * FROM kendaraan ORDER BY id_kendaraan ASC');
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) $daftarKendaraan[] = $row;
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
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Armada — Nusantara Travel Admin</title>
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
                    <span class="text-[10px] font-bold tracking-widest uppercase text-amberGold/90">Admin Panel</span>
                </div>
            </a>

            <nav class="hidden md:flex items-center gap-7 text-sm font-semibold">
                <a href="index.php" class="hover:text-amberGold transition-colors">Dashboard</a>
                <a href="kendaraan.php" class="text-amberGold">Kelola Armada</a>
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
                <span class="text-xs font-bold uppercase tracking-widest text-amberGold-hover">Manajemen Unit</span>
                <h1 class="text-3xl font-extrabold text-navy mt-1">Kelola Armada Kendaraan</h1>
            </div>
            <a href="index.php" class="inline-flex items-center gap-1.5 text-sm font-bold text-navy hover:text-amberGold-hover">
                <i class="ph-bold ph-arrow-left"></i> Kembali ke Dashboard
            </a>
        </div>

        <?php if ($success !== ''): ?>
            <div class="mb-6 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium"><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="mb-6 p-4 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-start">
            <!-- Form Tambah/Edit -->
            <section class="lg:col-span-5 bg-white rounded-2xl border border-slate-100 shadow-soft p-6 sm:p-7">
                <div class="flex justify-between items-center mb-5">
                    <h2 class="text-lg font-extrabold text-navy"><?= $editUnit ? 'Edit Unit Armada' : 'Tambah Unit Baru' ?></h2>
                    <?php if ($editUnit): ?>
                        <a href="kendaraan.php" class="text-xs font-bold text-rose-600 hover:underline">Batal Edit</a>
                    <?php endif; ?>
                </div>

                <form method="POST" action="kendaraan.php" enctype="multipart/form-data" class="space-y-4">
                    <input type="hidden" name="aksi" value="<?= $editUnit ? 'edit' : 'tambah' ?>">
                    <?php if ($editUnit): ?>
                        <input type="hidden" name="id_kendaraan" value="<?= (int) $editUnit['id_kendaraan'] ?>">
                    <?php endif; ?>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Kode Unit</label>
                            <input type="text" name="kode_unit" placeholder="UNIT-04" value="<?= htmlspecialchars($editUnit['kode_unit'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:ring-2 focus:ring-amberGold focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Plat Nomor</label>
                            <input type="text" name="plat_nomor" placeholder="T 1234 XY" value="<?= htmlspecialchars($editUnit['plat_nomor'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:ring-2 focus:ring-amberGold focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Nama Kendaraan</label>
                        <input type="text" name="nama_unit" placeholder="Toyota HiAce Commuter" value="<?= htmlspecialchars($editUnit['nama_unit'] ?? '', ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:ring-2 focus:ring-amberGold focus:outline-none">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Jenis Kendaraan</label>
                            <?php $selectedJenis = $editUnit['jenis_kendaraan'] ?? 'mobil_pariwisata'; ?>
                            <select name="jenis_kendaraan" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:ring-2 focus:ring-amberGold focus:outline-none">
                                <option value="mobil_pariwisata" <?= $selectedJenis === 'mobil_pariwisata' ? 'selected' : '' ?>>Mobil Pariwisata</option>
                                <option value="elf" <?= $selectedJenis === 'elf' ? 'selected' : '' ?>>Elf</option>
                                <option value="bus" <?= $selectedJenis === 'bus' ? 'selected' : '' ?>>Bus Pariwisata</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Kapasitas Kursi</label>
                            <input type="number" name="kapasitas_kursi" min="1" max="100" value="<?= (int) ($editUnit['kapasitas_kursi'] ?? 14) ?>" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:ring-2 focus:ring-amberGold focus:outline-none">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Tarif / Hari (Rp)</label>
                            <input type="number" name="tarif_per_hari" min="50000" step="10000" value="<?= (int) round((float) ($editUnit['tarif_per_hari'] ?? 1000000)) ?>" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:ring-2 focus:ring-amberGold focus:outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Driver / Hari (Rp)</label>
                            <input type="number" name="tarif_driver_per_hari" min="0" step="10000" value="<?= (int) round((float) ($editUnit['tarif_driver_per_hari'] ?? 200000)) ?>" required class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:ring-2 focus:ring-amberGold focus:outline-none">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Status Unit</label>
                        <?php $selectedStatus = $editUnit['status_unit'] ?? 'tersedia'; ?>
                        <select name="status_unit" class="w-full px-3 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm font-semibold text-navy focus:ring-2 focus:ring-amberGold focus:outline-none">
                            <option value="tersedia" <?= $selectedStatus === 'tersedia' ? 'selected' : '' ?>>Tersedia</option>
                            <option value="disewa" <?= $selectedStatus === 'disewa' ? 'selected' : '' ?>>Disewa</option>
                            <option value="perawatan" <?= $selectedStatus === 'perawatan' ? 'selected' : '' ?>>Perawatan</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Foto Unit (JPG/PNG/WEBP - Maks. 3MB)</label>
                        <input type="file" name="foto_url" accept=".jpg,.jpeg,.png,.webp" class="w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-600">
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-500 uppercase mb-1">Deskripsi Fasilitas</label>
                        <textarea name="deskripsi" rows="3" placeholder="AC dingin, reclining seat, bagasi luas..." class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:ring-2 focus:ring-amberGold focus:outline-none"><?= htmlspecialchars($editUnit['deskripsi'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                    </div>

                    <button type="submit" class="w-full py-3 rounded-xl bg-amberGold hover:bg-amberGold-hover text-navy font-bold text-sm shadow-md transition-all">
                        <?= $editUnit ? 'Simpan Perubahan Unit' : 'Tambah Unit Armada' ?>
                    </button>
                </form>
            </section>

            <!-- Daftar Unit -->
            <section class="lg:col-span-7 bg-white rounded-2xl border border-slate-100 shadow-soft p-6 sm:p-7">
                <h2 class="text-lg font-extrabold text-navy mb-5">Daftar Unit Terdaftar (<?= count($daftarKendaraan) ?>)</h2>
                <?php if (empty($daftarKendaraan)): ?>
                    <p class="text-sm text-slate-500">Belum ada unit kendaraan yang terdaftar.</p>
                <?php else: ?>
                    <div class="space-y-3.5">
                        <?php foreach ($daftarKendaraan as $u): ?>
                            <?php
                                $uid = (int) $u['id_kendaraan'];
                                $stClass = $u['status_unit'] === 'tersedia' ? 'bg-emerald-100 text-emerald-800' : ($u['status_unit'] === 'disewa' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800');
                            ?>
                            <div class="p-4 rounded-2xl border border-slate-200 bg-slate-50 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div>
                                    <div class="text-xs font-bold text-amberGold-hover">
                                        <?= htmlspecialchars(labelJenis($u['jenis_kendaraan']), ENT_QUOTES, 'UTF-8') ?> &bull; <?= (int) $u['kapasitas_kursi'] ?> Kursi
                                    </div>
                                    <h3 class="text-base font-extrabold text-navy mt-0.5"><?= htmlspecialchars($u['nama_unit'], ENT_QUOTES, 'UTF-8') ?></h3>
                                    <div class="text-xs text-slate-500">
                                        <?= htmlspecialchars($u['kode_unit'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars($u['plat_nomor'], ENT_QUOTES, 'UTF-8') ?>
                                    </div>
                                    <div class="text-xs text-slate-700 mt-1.5">
                                        Tarif: <strong class="text-navy"><?= formatRupiah((float) $u['tarif_per_hari']) ?>/hari</strong>
                                        <span class="text-slate-400">(+ Driver <?= formatRupiah((float) $u['tarif_driver_per_hari']) ?>/hari)</span>
                                    </div>
                                </div>

                                <div class="flex sm:flex-col items-center sm:items-end justify-between gap-2.5">
                                    <span class="px-3 py-1 rounded-full text-xs font-bold capitalize <?= $stClass ?>"><?= htmlspecialchars($u['status_unit'], ENT_QUOTES, 'UTF-8') ?></span>
                                    <div class="flex gap-2">
                                        <a href="kendaraan.php?edit=<?= $uid ?>" class="px-3.5 py-1.5 rounded-lg bg-white border border-slate-200 hover:border-navy text-navy font-bold text-xs">Edit</a>
                                        <form method="POST" action="kendaraan.php" onsubmit="return confirm('Yakin ingin menghapus unit ini?');">
                                            <input type="hidden" name="aksi" value="hapus">
                                            <input type="hidden" name="id_kendaraan" value="<?= $uid ?>">
                                            <button type="submit" class="px-3.5 py-1.5 rounded-lg border border-rose-200 text-rose-600 hover:bg-rose-50 font-bold text-xs">Hapus</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>

    <footer class="bg-navy-dark text-slate-400 py-8 text-center text-xs mt-12">
        <p>&copy; <?= date('Y') ?> Nusantara Travel Admin &mdash; Project Akhir Semester 3</p>
    </footer>
</body>
</html>