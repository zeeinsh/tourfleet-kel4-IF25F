<?php

require_once __DIR__ . '/../models/Kendaraan.php';
require_once __DIR__ . '/../models/Penyewaan.php';
require_once __DIR__ . '/../models/Pengembalian.php';

class SewaService
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    /**
     * Ambil satu unit armada sebagai instance subclass Kendaraan
     */
    public function getKendaraanById(int $idKendaraan): ?Kendaraan
    {
        $sql = 'SELECT id_kendaraan, kode_unit, plat_nomor, nama_unit, jenis_kendaraan,
                       kapasitas_kursi, tarif_per_hari, tarif_driver_per_hari,
                       foto_url, deskripsi, status_unit
                FROM kendaraan
                WHERE id_kendaraan = ?
                LIMIT 1';
        $stmt = mysqli_prepare($this->conn, $sql);
        if (!$stmt) {
            return null;
        }

        mysqli_stmt_bind_param($stmt, 'i', $idKendaraan);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        return $row ? Kendaraan::fromArray($row) : null;
    }

    /**
     * Cek apakah kendaraan memiliki jadwal bentrok pada rentang tanggal tertentu
     */
    public function isJadwalBentrok(int $idKendaraan, string $tglMulai, string $tglSelesai): bool
    {
        $sql = "SELECT COUNT(*) AS jumlah
                FROM penyewaan
                WHERE id_kendaraan = ?
                  AND status_sewa IN ('menunggu_pembayaran', 'menunggu_verifikasi', 'dikonfirmasi', 'berjalan')
                  AND tanggal_mulai <= ?
                  AND tanggal_selesai >= ?";
        $stmt = mysqli_prepare($this->conn, $sql);
        if (!$stmt) {
            return true;
        }

        mysqli_stmt_bind_param($stmt, 'iss', $idKendaraan, $tglSelesai, $tglMulai);
        mysqli_stmt_execute($stmt);
        $res = mysqli_stmt_get_result($stmt);
        $row = mysqli_fetch_assoc($res);
        mysqli_stmt_close($stmt);

        return ((int) ($row['jumlah'] ?? 0)) > 0;
    }

    /**
     * Hitung estimasi biaya sewa menggunakan method OOP pada class Kendaraan
     */
    public function hitungEstimasiBiaya(Kendaraan $kendaraan, string $tglMulai, string $tglSelesai, bool $pakaiDriver): array
    {
        $durasi = Penyewaan::hitungDurasiHari($tglMulai, $tglSelesai);
        $biayaUnit = $kendaraan->getTarifPerHari() * $durasi;
        $biayaDriver = $pakaiDriver ? ($kendaraan->getTarifDriverPerHari() * $durasi) : 0.0;
        $total = $kendaraan->hitungBiayaSewa($durasi, $pakaiDriver);

        return [
            'durasi_hari' => $durasi,
            'biaya_unit' => $biayaUnit,
            'biaya_driver' => $biayaDriver,
            'total_biaya' => $total,
        ];
    }

    /**
     * Hitung denda pengembalian menggunakan polymorphism persentase denda tiap jenis kendaraan
     */
    public function hitungDendaPengembalian(
        Kendaraan $kendaraan,
        string $tglSelesai,
        string $tglKembaliAktual,
        float $dendaKerusakan = 0.0
    ): Pengembalian {
        $hariTerlambat = Pengembalian::hitungHariTerlambat($tglSelesai, $tglKembaliAktual);
        $dendaTerlambat = $kendaraan->hitungDendaKeterlambatan($hariTerlambat);

        return new Pengembalian([
            'tanggal_kembali_aktual' => $tglKembaliAktual,
            'hari_terlambat' => $hariTerlambat,
            'denda_keterlambatan' => $dendaTerlambat,
            'denda_kerusakan' => max(0.0, $dendaKerusakan),
        ]);
    }
}