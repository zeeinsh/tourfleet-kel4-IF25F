<?php
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth_guard.php';

if (isLoggedIn()) {
    header('Location: index.php');
    exit;
}

$error = '';
$nama = '';
$email = '';
$noTelepon = '';
$nomorIdentitas = '';
$alamat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama = trim($_POST['nama'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $noTelepon = trim($_POST['no_telepon'] ?? '');
    $nomorIdentitas = trim($_POST['nomor_identitas'] ?? '');
    $alamat = trim($_POST['alamat'] ?? '');
    $password = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi_password'] ?? '';

    if ($nama === '' || $email === '' || $password === '') {
        $error = 'Nama lengkap, email, dan password wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter.';
    } elseif ($password !== $konfirmasi) {
        $error = 'Konfirmasi password tidak cocok.';
    } else {
        $conn = getDBConnection();

        $cekSql = 'SELECT id_pengguna FROM pengguna WHERE LOWER(email) = LOWER(?) LIMIT 1';
        $cekStmt = mysqli_prepare($conn, $cekSql);
        mysqli_stmt_bind_param($cekStmt, 's', $email);
        mysqli_stmt_execute($cekStmt);
        $cekRes = mysqli_stmt_get_result($cekStmt);
        $sudahAda = mysqli_fetch_assoc($cekRes);
        mysqli_stmt_close($cekStmt);

        if ($sudahAda) {
            $error = 'Email sudah terdaftar. Silakan gunakan email lain atau login.';
        } else {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            $role = 'pelanggan';

            mysqli_begin_transaction($conn);

            try {
                $insUserSql = 'INSERT INTO pengguna (nama, email, no_telepon, password_hash, role)
                               VALUES (?, ?, ?, ?, ?)';
                $insUserStmt = mysqli_prepare($conn, $insUserSql);
                if (!$insUserStmt) {
                    throw new Exception('Gagal menyiapkan query pengguna.');
                }
                mysqli_stmt_bind_param($insUserStmt, 'sssss', $nama, $email, $noTelepon, $passwordHash, $role);
                if (!mysqli_stmt_execute($insUserStmt)) {
                    throw new Exception('Gagal menyimpan akun pengguna.');
                }
                $idPenggunaBaru = (int) mysqli_insert_id($conn);
                mysqli_stmt_close($insUserStmt);

                $insPelangganSql = 'INSERT INTO pelanggan (id_pengguna, nomor_identitas, alamat)
                                    VALUES (?, ?, ?)';
                $insPelangganStmt = mysqli_prepare($conn, $insPelangganSql);
                if (!$insPelangganStmt) {
                    throw new Exception('Gagal menyiapkan query pelanggan.');
                }
                mysqli_stmt_bind_param($insPelangganStmt, 'iss', $idPenggunaBaru, $nomorIdentitas, $alamat);
                if (!mysqli_stmt_execute($insPelangganStmt)) {
                    throw new Exception('Gagal menyimpan profil pelanggan.');
                }
                mysqli_stmt_close($insPelangganStmt);

                mysqli_commit($conn);
                header('Location: login.php?registered=1');
                exit;
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = 'Pendaftaran gagal: ' . $e->getMessage();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun — Nusantara Travel</title>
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
</head>
<body class="min-h-screen bg-gradient-to-br from-navy-dark via-navy to-[#164273] flex items-center justify-center p-4 sm:p-6 antialiased">

    <div class="w-full max-w-5xl bg-white rounded-3xl shadow-2xl overflow-hidden grid grid-cols-1 md:grid-cols-12">
        <!-- Panel Kiri -->
        <aside class="md:col-span-5 bg-gradient-to-br from-navy-dark via-navy to-navy-light text-white p-8 sm:p-10 flex flex-col justify-between relative overflow-hidden">
            <div class="absolute -bottom-16 -right-16 w-56 h-56 rounded-full bg-amberGold/15 blur-2xl pointer-events-none"></div>
            <div class="flex items-center gap-2.5 relative z-10">
                <div class="w-10 h-10 rounded-xl bg-amberGold flex items-center justify-center text-navy shadow-md">
                    <i class="ph-fill ph-compass text-2xl"></i>
                </div>
                <div class="flex flex-col">
                    <span class="font-extrabold text-xl tracking-tight leading-none">Nusantara<span class="text-amberGold">Travel</span></span>
                    <span class="text-[10px] font-medium tracking-widest uppercase opacity-75">Executive Fleet</span>
                </div>
            </div>

            <div class="my-10 md:my-0 relative z-10">
                <h1 class="text-3xl font-extrabold leading-tight mb-3">Mulai Perjalanan Wisata Lebih Mudah</h1>
                <p class="text-sm text-slate-300 leading-relaxed">Buat akun pelanggan untuk memesan armada, memantau status pembayaran, dan melihat riwayat sewa.</p>
            </div>

            <a href="index.php" class="inline-flex items-center gap-2 text-sm font-semibold text-amberGold hover:underline relative z-10">
                <i class="ph-bold ph-arrow-left"></i> Kembali ke katalog
            </a>
        </aside>

        <!-- Panel Kanan Form -->
        <main class="md:col-span-7 p-8 sm:p-10">
            <div class="mb-6">
                <h2 class="text-2xl font-extrabold text-navy mb-1">Daftar Akun</h2>
                <p class="text-sm text-slate-500">Lengkapi data diri untuk membuat akun pelanggan.</p>
            </div>

            <?php if ($error !== ''): ?>
                <div class="mb-5 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="register.php" novalidate class="space-y-4">
                <div>
                    <label for="nama" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Nama Lengkap</label>
                    <input type="text" id="nama" name="nama" value="<?= htmlspecialchars($nama, ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="email" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Email</label>
                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                    </div>
                    <div>
                        <label for="no_telepon" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">No. Telepon / WA</label>
                        <input type="text" id="no_telepon" name="no_telepon" placeholder="08xxxxxxxxxx" value="<?= htmlspecialchars($noTelepon, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                    </div>
                </div>

                <div>
                    <label for="nomor_identitas" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">NIK / No. Identitas (Opsional)</label>
                    <input type="text" id="nomor_identitas" name="nomor_identitas" value="<?= htmlspecialchars($nomorIdentitas, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                </div>

                <div>
                    <label for="alamat" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Alamat</label>
                    <input type="text" id="alamat" name="alamat" value="<?= htmlspecialchars($alamat, ENT_QUOTES, 'UTF-8') ?>" class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="password" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Password</label>
                        <div class="relative">
                            <input type="password" id="password" name="password" placeholder="Min. 6 karakter" required class="w-full pl-4 pr-16 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                            <button type="button" class="btn-toggle-pass absolute right-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-500 hover:text-navy" data-target="password">Lihat</button>
                        </div>
                    </div>
                    <div>
                        <label for="konfirmasi_password" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1">Konfirmasi Password</label>
                        <div class="relative">
                            <input type="password" id="konfirmasi_password" name="konfirmasi_password" placeholder="Ulangi password" required class="w-full pl-4 pr-16 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                            <button type="button" class="btn-toggle-pass absolute right-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-500 hover:text-navy" data-target="konfirmasi_password">Lihat</button>
                        </div>
                    </div>
                </div>

                <button type="submit" class="w-full py-3.5 rounded-xl font-bold text-navy bg-amberGold hover:bg-amberGold-hover shadow-md hover:shadow-lg transition-all mt-2">
                    Daftar Sekarang
                </button>
            </form>

            <p class="mt-5 text-sm text-center text-slate-500">
                Sudah punya akun? <a href="login.php" class="font-bold text-amberGold-hover hover:underline">Masuk di sini</a>
            </p>
        </main>
    </div>

    <script>
        document.querySelectorAll('.btn-toggle-pass').forEach((btn) => {
            btn.addEventListener('click', () => {
                const input = document.getElementById(btn.dataset.target);
                if (!input) return;
                const isHidden = input.type === 'password';
                input.type = isHidden ? 'text' : 'password';
                btn.textContent = isHidden ? 'Sembunyi' : 'Lihat';
            });
        });
    </script>
</body>
</html>