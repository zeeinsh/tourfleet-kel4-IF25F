-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: localhost
-- Generation Time: Dec 23, 2026 at 01:15 PM
-- Server version: 10.4.28-MariaDB
-- PHP Version: 8.2.4

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `empatmatkul`
--

-- --------------------------------------------------------

--
-- Table structure for table `kendaraan`
--

CREATE TABLE `kendaraan` (
  `id_kendaraan` int(10) UNSIGNED NOT NULL,
  `kode_unit` varchar(20) NOT NULL,
  `plat_nomor` varchar(20) NOT NULL,
  `nama_unit` varchar(100) NOT NULL,
  `jenis_kendaraan` enum('mobil_pariwisata','elf','bus') NOT NULL,
  `kapasitas_kursi` int(10) UNSIGNED NOT NULL,
  `tarif_per_hari` decimal(12,2) NOT NULL,
  `tarif_driver_per_hari` decimal(12,2) NOT NULL DEFAULT 0.00,
  `foto_url` varchar(255) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `status_unit` enum('tersedia','disewa','perawatan') NOT NULL DEFAULT 'tersedia',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kendaraan`
--

INSERT INTO `kendaraan` (`id_kendaraan`, `kode_unit`, `plat_nomor`, `nama_unit`, `jenis_kendaraan`, `kapasitas_kursi`, `tarif_per_hari`, `tarif_driver_per_hari`, `foto_url`, `deskripsi`, `status_unit`, `created_at`) VALUES
(2, 'MOB-001', 'H 1421 AB', 'Toyota Innova Zenix', 'mobil_pariwisata', 7, 650000.00, 200000.00, 'innova-zenix.jpg', 'MPV nyaman dengan kabin lega, AC double blower, cocok untuk perjalanan keluarga atau dinas dalam dan luar kota.', 'tersedia', '2026-12-23 11:07:51'),
(3, 'MOB-002', 'H 1890 CD', 'Toyota HiAce Premio', 'mobil_pariwisata', 12, 1300000.00, 250000.00, 'hiace-premio.jpg', 'Minibus premium berkapasitas 12 kursi dengan suspensi empuk, reclining seat, dan bagasi luas untuk rombongan kecil.', 'tersedia', '2026-12-23 11:07:51'),
(4, 'ELF-001', 'H 7201 EF', 'Isuzu Elf Short NLR', 'elf', 15, 1100000.00, 250000.00, 'elf-short.jpg', 'Isuzu Elf short lincah untuk rute pegunungan maupun wisata kota. Dilengkapi AC merata, audio, dan colokan charger.', 'tersedia', '2026-12-23 11:07:51'),
(5, 'ELF-002', 'H 7455 GH', 'Isuzu Elf Long Giga', 'elf', 19, 1450000.00, 250000.00, 'elf-long.jpg', 'Isuzu Elf long berkapasitas 19 penumpang, pilihan hemat dan nyaman untuk rombongan study tour atau gathering kantor.', 'tersedia', '2026-12-23 11:07:51'),
(6, 'BUS-001', 'H 7812 JK', 'Medium Bus Pariwisata', 'bus', 31, 2400000.00, 350000.00, 'medium-bus.jpg', 'Medium bus 31 seat dengan fasilitas AC, TV LED, karaoke, microphone, dan bagasi samping yang lapang.', 'tersedia', '2026-12-23 11:07:51'),
(7, 'BUS-002', 'H 7999 LM', 'Big Bus Jetbus 5 SHD', 'bus', 45, 3800000.00, 450000.00, 'big-bus-shd.jpg', 'Bus pariwisata besar 45 seat (2-2) Super High Deck lengkap dengan AC, reclining seat, legrest, TV, audio, dan toilet.', 'disewa', '2026-12-23 11:07:51');

-- --------------------------------------------------------

--
-- Table structure for table `pelanggan`
--

CREATE TABLE `pelanggan` (
  `id_pelanggan` int(10) UNSIGNED NOT NULL,
  `id_pengguna` int(10) UNSIGNED NOT NULL,
  `nomor_identitas` varchar(30) DEFAULT NULL,
  `nomor_sim` varchar(30) DEFAULT NULL,
  `alamat` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pelanggan`
--

INSERT INTO `pelanggan` (`id_pelanggan`, `id_pengguna`, `nomor_identitas`, `nomor_sim`, `alamat`) VALUES
(1, 1, '3310073006060002', NULL, 'Teluk Jambe Timur'),
(2, 2, '3310073006060002', NULL, 'Teluk Jambe Timur');

-- --------------------------------------------------------

--
-- Table structure for table `pembayaran`
--

CREATE TABLE `pembayaran` (
  `id_pembayaran` int(10) UNSIGNED NOT NULL,
  `id_penyewaan` int(10) UNSIGNED NOT NULL,
  `tanggal_bayar` datetime NOT NULL DEFAULT current_timestamp(),
  `jumlah_bayar` decimal(12,2) NOT NULL,
  `metode_bayar` varchar(40) NOT NULL,
  `bukti_bayar_url` varchar(255) DEFAULT NULL,
  `status_bayar` enum('menunggu','valid','ditolak') NOT NULL DEFAULT 'menunggu',
  `catatan_admin` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pembayaran`
--

INSERT INTO `pembayaran` (`id_pembayaran`, `id_penyewaan`, `tanggal_bayar`, `jumlah_bayar`, `metode_bayar`, `bukti_bayar_url`, `status_bayar`, `catatan_admin`) VALUES
(5, 5, '2026-12-23 18:53:06', 1700000.00, 'Transfer Bank BNI', 'bukti_SEWA-20261223-A5D46A_1798026786.jpg', 'valid', ''),
(6, 6, '2026-12-23 19:00:12', 8500000.00, 'Transfer Bank BNI', 'bukti_SEWA-20261223-9E1209_1798027212.png', 'valid', '');

-- --------------------------------------------------------

--
-- Table structure for table `pengembalian`
--

CREATE TABLE `pengembalian` (
  `id_pengembalian` int(10) UNSIGNED NOT NULL,
  `id_penyewaan` int(10) UNSIGNED NOT NULL,
  `tanggal_kembali_aktual` datetime NOT NULL,
  `hari_terlambat` int(10) UNSIGNED NOT NULL DEFAULT 0,
  `denda_keterlambatan` decimal(12,2) NOT NULL DEFAULT 0.00,
  `denda_kerusakan` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_denda` decimal(12,2) NOT NULL DEFAULT 0.00,
  `kondisi_unit` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pengembalian`
--

INSERT INTO `pengembalian` (`id_pengembalian`, `id_penyewaan`, `tanggal_kembali_aktual`, `hari_terlambat`, `denda_keterlambatan`, `denda_kerusakan`, `total_denda`, `kondisi_unit`, `created_at`) VALUES
(2, 5, '2026-12-23 12:58:00', 0, 0.00, 10000.00, 10000.00, 'Baik, lengkap tanpa kerusakan', '2026-12-23 11:59:16');

-- --------------------------------------------------------

--
-- Table structure for table `pengguna`
--

CREATE TABLE `pengguna` (
  `id_pengguna` int(10) UNSIGNED NOT NULL,
  `nama` varchar(100) NOT NULL,
  `email` varchar(120) NOT NULL,
  `no_telepon` varchar(25) DEFAULT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','pelanggan') NOT NULL DEFAULT 'pelanggan',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pengguna`
--

INSERT INTO `pengguna` (`id_pengguna`, `nama`, `email`, `no_telepon`, `password_hash`, `role`, `created_at`) VALUES
(1, 'Admin', 'admin@gmail.com', '081575812041', '$2y$10$rQSmZPEA1fAURvR8CYosGeCa.5OmO2Rfwmp3MHuCHIsSd1oMS/Kbm', 'admin', '2026-11-30 12:36:35'),
(2, 'Iqbal Aufa', 'zensynnn@gmail.com', '081575812041', '$2y$10$XWzEytLzcRjNdfigNQeS7uTNIPttg57nC1Yd0MNl9mnXyfnluk4FK', 'pelanggan', '2026-12-21 13:04:36');

-- --------------------------------------------------------

--
-- Table structure for table `penyewaan`
--

CREATE TABLE `penyewaan` (
  `id_penyewaan` int(10) UNSIGNED NOT NULL,
  `kode_sewa` varchar(30) NOT NULL,
  `id_pelanggan` int(10) UNSIGNED NOT NULL,
  `id_kendaraan` int(10) UNSIGNED NOT NULL,
  `tanggal_mulai` date NOT NULL,
  `tanggal_selesai` date NOT NULL,
  `durasi_hari` int(10) UNSIGNED NOT NULL,
  `pakai_driver` tinyint(1) NOT NULL DEFAULT 0,
  `tarif_harian_snapshot` decimal(12,2) NOT NULL,
  `biaya_driver_snapshot` decimal(12,2) NOT NULL DEFAULT 0.00,
  `total_biaya` decimal(12,2) NOT NULL,
  `status_sewa` enum('menunggu_pembayaran','menunggu_verifikasi','dikonfirmasi','berjalan','selesai','dibatalkan') NOT NULL DEFAULT 'menunggu_pembayaran',
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `penyewaan`
--

INSERT INTO `penyewaan` (`id_penyewaan`, `kode_sewa`, `id_pelanggan`, `id_kendaraan`, `tanggal_mulai`, `tanggal_selesai`, `durasi_hari`, `pakai_driver`, `tarif_harian_snapshot`, `biaya_driver_snapshot`, `total_biaya`, `status_sewa`, `catatan`, `created_at`) VALUES
(5, 'SEWA-20261223-A5D46A', 2, 2, '2026-12-24', '2026-12-25', 2, 1, 650000.00, 200000.00, 1700000.00, 'selesai', '', '2026-12-23 11:51:54'),
(6, 'SEWA-20261223-9E1209', 2, 7, '2026-12-23', '2026-12-24', 2, 1, 3800000.00, 450000.00, 8500000.00, 'berjalan', '', '2026-12-23 11:59:58');

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_rekap_penyewaan`
-- (See below for the actual view)
--
CREATE TABLE `v_rekap_penyewaan` (
`id_penyewaan` int(10) unsigned
,`kode_sewa` varchar(30)
,`nama_pelanggan` varchar(100)
,`kode_unit` varchar(20)
,`nama_unit` varchar(100)
,`plat_nomor` varchar(20)
,`tanggal_mulai` date
,`tanggal_selesai` date
,`durasi_hari` int(10) unsigned
,`total_biaya` decimal(12,2)
,`total_denda` decimal(12,2)
,`grand_total` decimal(13,2)
,`status_sewa` enum('menunggu_pembayaran','menunggu_verifikasi','dikonfirmasi','berjalan','selesai','dibatalkan')
);

-- --------------------------------------------------------

--
-- Structure for view `v_rekap_penyewaan`
--
DROP TABLE IF EXISTS `v_rekap_penyewaan`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_rekap_penyewaan`  AS SELECT `s`.`id_penyewaan` AS `id_penyewaan`, `s`.`kode_sewa` AS `kode_sewa`, `p`.`nama` AS `nama_pelanggan`, `k`.`kode_unit` AS `kode_unit`, `k`.`nama_unit` AS `nama_unit`, `k`.`plat_nomor` AS `plat_nomor`, `s`.`tanggal_mulai` AS `tanggal_mulai`, `s`.`tanggal_selesai` AS `tanggal_selesai`, `s`.`durasi_hari` AS `durasi_hari`, `s`.`total_biaya` AS `total_biaya`, coalesce(`pg`.`total_denda`,0.00) AS `total_denda`, `s`.`total_biaya`+ coalesce(`pg`.`total_denda`,0.00) AS `grand_total`, `s`.`status_sewa` AS `status_sewa` FROM ((((`penyewaan` `s` join `pelanggan` `pl` on(`s`.`id_pelanggan` = `pl`.`id_pelanggan`)) join `pengguna` `p` on(`pl`.`id_pengguna` = `p`.`id_pengguna`)) join `kendaraan` `k` on(`s`.`id_kendaraan` = `k`.`id_kendaraan`)) left join `pengembalian` `pg` on(`s`.`id_penyewaan` = `pg`.`id_penyewaan`)) ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `kendaraan`
--
ALTER TABLE `kendaraan`
  ADD PRIMARY KEY (`id_kendaraan`),
  ADD UNIQUE KEY `kode_unit` (`kode_unit`),
  ADD UNIQUE KEY `plat_nomor` (`plat_nomor`),
  ADD KEY `idx_kendaraan_jenis_status` (`jenis_kendaraan`,`status_unit`);

--
-- Indexes for table `pelanggan`
--
ALTER TABLE `pelanggan`
  ADD PRIMARY KEY (`id_pelanggan`),
  ADD UNIQUE KEY `id_pengguna` (`id_pengguna`);

--
-- Indexes for table `pembayaran`
--
ALTER TABLE `pembayaran`
  ADD PRIMARY KEY (`id_pembayaran`),
  ADD KEY `fk_bayar_penyewaan` (`id_penyewaan`);

--
-- Indexes for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`id_pengembalian`),
  ADD UNIQUE KEY `id_penyewaan` (`id_penyewaan`);

--
-- Indexes for table `pengguna`
--
ALTER TABLE `pengguna`
  ADD PRIMARY KEY (`id_pengguna`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `penyewaan`
--
ALTER TABLE `penyewaan`
  ADD PRIMARY KEY (`id_penyewaan`),
  ADD UNIQUE KEY `kode_sewa` (`kode_sewa`),
  ADD KEY `fk_sewa_pelanggan` (`id_pelanggan`),
  ADD KEY `idx_sewa_tanggal` (`id_kendaraan`,`tanggal_mulai`,`tanggal_selesai`,`status_sewa`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `kendaraan`
--
ALTER TABLE `kendaraan`
  MODIFY `id_kendaraan` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- AUTO_INCREMENT for table `pelanggan`
--
ALTER TABLE `pelanggan`
  MODIFY `id_pelanggan` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `pembayaran`
--
ALTER TABLE `pembayaran`
  MODIFY `id_pembayaran` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `pengembalian`
--
ALTER TABLE `pengembalian`
  MODIFY `id_pengembalian` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `pengguna`
--
ALTER TABLE `pengguna`
  MODIFY `id_pengguna` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `penyewaan`
--
ALTER TABLE `penyewaan`
  MODIFY `id_penyewaan` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `pelanggan`
--
ALTER TABLE `pelanggan`
  ADD CONSTRAINT `fk_pelanggan_pengguna` FOREIGN KEY (`id_pengguna`) REFERENCES `pengguna` (`id_pengguna`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `pembayaran`
--
ALTER TABLE `pembayaran`
  ADD CONSTRAINT `fk_bayar_penyewaan` FOREIGN KEY (`id_penyewaan`) REFERENCES `penyewaan` (`id_penyewaan`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `pengembalian`
--
ALTER TABLE `pengembalian`
  ADD CONSTRAINT `fk_kembali_penyewaan` FOREIGN KEY (`id_penyewaan`) REFERENCES `penyewaan` (`id_penyewaan`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `penyewaan`
--
ALTER TABLE `penyewaan`
  ADD CONSTRAINT `fk_sewa_kendaraan` FOREIGN KEY (`id_kendaraan`) REFERENCES `kendaraan` (`id_kendaraan`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_sewa_pelanggan` FOREIGN KEY (`id_pelanggan`) REFERENCES `pelanggan` (`id_pelanggan`) ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
