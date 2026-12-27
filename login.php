<?php
require_once __DIR__ . '/app/config/database.php';
require_once __DIR__ . '/app/helpers/auth_guard.php';

if (isLoggedIn()) {
    if (($_SESSION['role'] ?? '') === 'admin') {
        header('Location: admin/index.php');
    } else {
        header('Location: index.php');
    }
    exit;
}

$registeredSuccess = isset($_GET['registered']) && $_GET['registered'] === '1';
$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Email dan password wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Format email tidak valid.';
    } else {
        $conn = getDBConnection();
        $sql = 'SELECT id_pengguna, nama, email, password_hash, role
                FROM pengguna
                WHERE LOWER(email) = LOWER(?)
                LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 's', $email);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);
            $user = mysqli_fetch_assoc($result);
            mysqli_stmt_close($stmt);

            if ($user && password_verify($password, $user['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $user['id_pengguna'];
                $_SESSION['nama'] = $user['nama'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['role'] = $user['role'];

                if ($user['role'] === 'admin') {
                    header('Location: admin/index.php');
                } else {
                    header('Location: index.php');
                }
                exit;
            } else {
                $error = 'Email atau password salah.';
            }
        } else {
            $error = 'Gagal memproses permintaan login.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — Nusantara Travel</title>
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

    <div class="w-full max-w-4xl bg-white rounded-3xl shadow-2xl overflow-hidden grid grid-cols-1 md:grid-cols-12">
        <!-- Panel Kiri Brand -->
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
                <h1 class="text-3xl font-extrabold leading-tight mb-3">Selamat Datang Kembali</h1>
                <p class="text-sm text-slate-300 leading-relaxed">Masuk untuk cek ketersediaan armada, ajukan sewa wisata, atau kelola transaksi perjalanan Anda.</p>
            </div>

            <a href="index.php" class="inline-flex items-center gap-2 text-sm font-semibold text-amberGold hover:underline relative z-10">
                <i class="ph-bold ph-arrow-left"></i> Kembali ke katalog
            </a>
        </aside>

        <!-- Panel Kanan Form -->
        <main class="md:col-span-7 p-8 sm:p-12 flex flex-col justify-center">
            <div class="mb-7">
                <h2 class="text-2xl font-extrabold text-navy mb-1">Masuk ke Akun</h2>
                <p class="text-sm text-slate-500">Gunakan email dan password yang sudah terdaftar.</p>
            </div>

            <?php if ($registeredSuccess): ?>
                <div class="mb-5 p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium">
                    Registrasi berhasil! Silakan masuk menggunakan akun kamu.
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="mb-5 p-3.5 rounded-xl bg-red-50 border border-red-200 text-red-700 text-sm font-medium">
                    <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="login.php" novalidate class="space-y-4">
                <div>
                    <label for="email" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Email</label>
                    <input type="email" id="email" name="email" placeholder="nama@email.com" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" required autocomplete="email" class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                </div>

                <div>
                    <label for="password" class="block text-xs font-bold text-slate-600 uppercase tracking-wider mb-1.5">Password</label>
                    <div class="relative">
                        <input type="password" id="password" name="password" placeholder="Masukkan password" required autocomplete="current-password" class="w-full pl-4 pr-20 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-navy focus:outline-none focus:ring-2 focus:ring-amberGold">
                        <button type="button" class="btn-toggle-pass absolute right-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-500 hover:text-navy" data-target="password">Lihat</button>
                    </div>
                </div>

                <button type="submit" class="w-full py-3.5 rounded-xl font-bold text-navy bg-amberGold hover:bg-amberGold-hover shadow-md hover:shadow-lg transition-all mt-2">
                    Masuk Sekarang
                </button>
            </form>

            <p class="mt-6 text-sm text-center text-slate-500">
                Belum punya akun? <a href="register.php" class="font-bold text-amberGold-hover hover:underline">Daftar sekarang</a>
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