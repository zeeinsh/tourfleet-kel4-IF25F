# TourFleet — Sistem Penyewaan Kendaraan Pariwisata

**TourFleet** adalah aplikasi berbasis web (PHP & MySQL) untuk mengelola penyewaan kendaraan pariwisata (Mobil Pariwisata, Isuzu Elf, dan Bus). Project ini dikembangkan sebagai tugas akhir Semester 3 oleh **Kelompok 4 (Kelas IF25F)** yang mengintegrasikan 4 mata kuliah: **Pemrograman Web**, **Pemrograman Berorientasi Objek (PBO)**, **Basis Data**, dan **ADBO**.

## Anggota Kelompok 4 (Kelas F)
1. **Muhammad Iqbal Aufasaif** — NIM: `25416255201160` (Kelas F)
2. **Muhammad Faris Al-Bana** — NIM: `25416255201226` (Kelas F)
3. **Aditya Devandra** — NIM: `25416255201215` (Kelas F)

## Fitur Utama

### Pelanggan
- **Katalog Armada:** Menampilkan daftar kendaraan beserta filter jenis, kapasitas kursi, tarif harian, dan biaya driver.
- **Pemesanan & Validasi Jadwal:** Pengajuan sewa kendaraan dengan perhitungan otomatis durasi dan total biaya.
- **Pembayaran:** Unggah bukti pembayaran langsung dari halaman transaksi.
- **Riwayat Sewa & Invoice:** Memantau status pesanan secara *real-time*, membatalkan pesanan yang belum dibayar, serta mencetak invoice (`cetak_invoice.php`).

### Admin
- **Dashboard Operasional:** Ringkasan total armada, antrean verifikasi pembayaran, sewa aktif, dan pendapatan tervalidasi.
- **Verifikasi Pembayaran:** Validasi atau tolak bukti bayar pelanggan.
- **Manajemen Status & Pengembalian:** Update status sewa (`dikonfirmasi` → `berjalan` → `selesai`) beserta perhitungan denda keterlambatan dan kerusakan unit.
- **Kelola Armada:** CRUD data unit kendaraan dan foto armada (`admin/kendaraan.php`).
- **Laporan Keuangan:** Rekap transaksi dan pendapatan lengkap dengan fitur cetak (`admin/laporan.php`).
- **Notifikasi Email Otomatis:** Pengiriman ringkasan invoice otomatis ke email pelanggan menggunakan **PHPMailer (SMTP Gmail)** saat pesanan dikonfirmasi.

## Teknologi yang Digunakan
- **Backend:** PHP (Native + OOP MVC/Service Layer)
- **Database:** MySQL / MariaDB
- **Frontend:** HTML5, CSS3, JavaScript
- **Library:** [PHPMailer](https://github.com/PHPMailer/PHPMailer) (via Composer)

## Struktur Folder
```text
empatMatkul/
├── admin/                  # Panel operasional admin (Dashboard, Armada, Laporan)
├── app/
│   ├── config/             # Koneksi database (database.php)
│   ├── helpers/            # Auth guard & SMTP Mail Helper (PHPMailer)
│   ├── models/             # Kelas PBO (Kendaraan, Penyewaan, Pembayaran, Pengembalian)
│   └── services/           # Business logic layer (SewaService.php)
├── assets/
│   ├── css/                # Stylesheet utama
│   ├── img/                # Foto armada & destinasi
│   └── js/                 # Script interaktif frontend
├── DB/                     # File dump database (empatmatkul.sql)
├── uploads/bukti_bayar/    # Penyimpanan bukti transfer pelanggan
├── cetak_invoice.php       # Halaman cetak invoice (print-friendly)
├── detail_kendaraan.php    # Detail armada & form pengajuan sewa
├── index.php               # Halaman utama / katalog armada
├── login.php & register.php
├── pembayaran.php          # Halaman unggah bukti pembayaran
├── riwayat_sewa.php        # Riwayat penyewaan pelanggan
└── sewa_proses.php         # Proses simpan pengajuan sewa