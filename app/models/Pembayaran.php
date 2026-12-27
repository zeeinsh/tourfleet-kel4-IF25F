<?php

class Pembayaran
{
    private ?int $idPembayaran;
    private int $idPenyewaan;
    private ?string $tanggalBayar;
    private float $jumlahBayar;
    private string $metodeBayar;
    private ?string $buktiBayarUrl;
    private string $statusBayar;
    private string $catatanAdmin;

    public function __construct(array $data)
    {
        $this->idPembayaran = isset($data['id_pembayaran']) ? (int) $data['id_pembayaran'] : null;
        $this->idPenyewaan = (int) ($data['id_penyewaan'] ?? 0);
        $this->tanggalBayar = !empty($data['tanggal_bayar']) ? (string) $data['tanggal_bayar'] : null;
        $this->jumlahBayar = (float) ($data['jumlah_bayar'] ?? 0);
        $this->metodeBayar = (string) ($data['metode_bayar'] ?? '');
        $this->buktiBayarUrl = !empty($data['bukti_bayar_url']) ? (string) $data['bukti_bayar_url'] : null;
        $this->statusBayar = (string) ($data['status_bayar'] ?? 'menunggu');
        $this->catatanAdmin = (string) ($data['catatan_admin'] ?? '');
    }

    public function isValid(): bool
    {
        return $this->statusBayar === 'valid';
    }

    public function isMenunggu(): bool
    {
        return $this->statusBayar === 'menunggu';
    }

    public function isDitolak(): bool
    {
        return $this->statusBayar === 'ditolak';
    }

    public function getIdPembayaran(): ?int { return $this->idPembayaran; }
    public function getIdPenyewaan(): int { return $this->idPenyewaan; }
    public function getTanggalBayar(): ?string { return $this->tanggalBayar; }
    public function getJumlahBayar(): float { return $this->jumlahBayar; }
    public function getMetodeBayar(): string { return $this->metodeBayar; }
    public function getBuktiBayarUrl(): ?string { return $this->buktiBayarUrl; }
    public function getStatusBayar(): string { return $this->statusBayar; }
    public function getCatatanAdmin(): string { return $this->catatanAdmin; }
}