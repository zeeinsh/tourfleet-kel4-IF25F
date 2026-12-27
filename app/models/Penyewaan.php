<?php

class Penyewaan
{
    private ?int $idPenyewaan;
    private string $kodeSewa;
    private int $idPelanggan;
    private int $idKendaraan;
    private string $tanggalMulai;
    private string $tanggalSelesai;
    private int $durasiHari;
    private bool $pakaiDriver;
    private float $tarifHarianSnapshot;
    private float $biayaDriverSnapshot;
    private float $totalBiaya;
    private string $statusSewa;
    private string $catatan;

    public function __construct(array $data)
    {
        $this->idPenyewaan = isset($data['id_penyewaan']) ? (int) $data['id_penyewaan'] : null;
        $this->kodeSewa = (string) ($data['kode_sewa'] ?? self::generateKodeSewa());
        $this->idPelanggan = (int) ($data['id_pelanggan'] ?? 0);
        $this->idKendaraan = (int) ($data['id_kendaraan'] ?? 0);
        $this->tanggalMulai = (string) ($data['tanggal_mulai'] ?? '');
        $this->tanggalSelesai = (string) ($data['tanggal_selesai'] ?? '');
        $this->durasiHari = (int) ($data['durasi_hari'] ?? self::hitungDurasiHari($this->tanggalMulai, $this->tanggalSelesai));
        $this->pakaiDriver = !empty($data['pakai_driver']);
        $this->tarifHarianSnapshot = (float) ($data['tarif_harian_snapshot'] ?? 0);
        $this->biayaDriverSnapshot = (float) ($data['biaya_driver_snapshot'] ?? 0);
        $this->totalBiaya = isset($data['total_biaya'])
            ? (float) $data['total_biaya']
            : ($this->tarifHarianSnapshot + ($this->pakaiDriver ? $this->biayaDriverSnapshot : 0.0)) * $this->durasiHari;
        $this->statusSewa = (string) ($data['status_sewa'] ?? 'menunggu_pembayaran');
        $this->catatan = (string) ($data['catatan'] ?? '');
    }

    public static function generateKodeSewa(): string
    {
        return 'SEWA-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    public static function hitungDurasiHari(string $tglMulai, string $tglSelesai): int
    {
        $d1 = DateTime::createFromFormat('Y-m-d', $tglMulai);
        $d2 = DateTime::createFromFormat('Y-m-d', $tglSelesai);

        if (!$d1 || !$d2 || $d2 < $d1) {
            return 0;
        }

        return (int) $d1->diff($d2)->days + 1;
    }

    public function getLabelStatus(): string
    {
        return ucwords(str_replace('_', ' ', $this->statusSewa));
    }

    public function getIdPenyewaan(): ?int { return $this->idPenyewaan; }
    public function getKodeSewa(): string { return $this->kodeSewa; }
    public function getIdPelanggan(): int { return $this->idPelanggan; }
    public function getIdKendaraan(): int { return $this->idKendaraan; }
    public function getTanggalMulai(): string { return $this->tanggalMulai; }
    public function getTanggalSelesai(): string { return $this->tanggalSelesai; }
    public function getDurasiHari(): int { return $this->durasiHari; }
    public function isPakaiDriver(): bool { return $this->pakaiDriver; }
    public function getTarifHarianSnapshot(): float { return $this->tarifHarianSnapshot; }
    public function getBiayaDriverSnapshot(): float { return $this->biayaDriverSnapshot; }
    public function getTotalBiaya(): float { return $this->totalBiaya; }
    public function getStatusSewa(): string { return $this->statusSewa; }
    public function getCatatan(): string { return $this->catatan; }
}