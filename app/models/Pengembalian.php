<?php

class Pengembalian
{
    private ?int $idPengembalian;
    private int $idPenyewaan;
    private string $tanggalKembaliAktual;
    private int $hariTerlambat;
    private float $dendaKeterlambatan;
    private float $dendaKerusakan;
    private float $totalDenda;
    private string $kondisiUnit;

    public function __construct(array $data)
    {
        $this->idPengembalian = isset($data['id_pengembalian']) ? (int) $data['id_pengembalian'] : null;
        $this->idPenyewaan = (int) ($data['id_penyewaan'] ?? 0);
        $this->tanggalKembaliAktual = (string) ($data['tanggal_kembali_aktual'] ?? date('Y-m-d H:i:s'));
        $this->hariTerlambat = (int) ($data['hari_terlambat'] ?? 0);
        $this->dendaKeterlambatan = (float) ($data['denda_keterlambatan'] ?? 0);
        $this->dendaKerusakan = max(0.0, (float) ($data['denda_kerusakan'] ?? 0));
        $this->totalDenda = $this->dendaKeterlambatan + $this->dendaKerusakan;
        $this->kondisiUnit = (string) ($data['kondisi_unit'] ?? 'Baik, lengkap tanpa kerusakan');
    }

    public static function hitungHariTerlambat(string $tanggalSelesai, string $tanggalKembaliAktual): int
    {
        $dSelesai = new DateTime(date('Y-m-d', strtotime($tanggalSelesai)));
        $dAktual = new DateTime(date('Y-m-d', strtotime($tanggalKembaliAktual)));

        if ($dAktual <= $dSelesai) {
            return 0;
        }

        return (int) $dSelesai->diff($dAktual)->days;
    }

    public function getIdPengembalian(): ?int { return $this->idPengembalian; }
    public function getIdPenyewaan(): int { return $this->idPenyewaan; }
    public function getTanggalKembaliAktual(): string { return $this->tanggalKembaliAktual; }
    public function getHariTerlambat(): int { return $this->hariTerlambat; }
    public function getDendaKeterlambatan(): float { return $this->dendaKeterlambatan; }
    public function getDendaKerusakan(): float { return $this->dendaKerusakan; }
    public function getTotalDenda(): float { return $this->totalDenda; }
    public function getKondisiUnit(): string { return $this->kondisiUnit; }
}