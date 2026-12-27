<?php

abstract class Kendaraan
{
    protected int $idKendaraan;
    protected string $kodeUnit;
    protected string $platNomor;
    protected string $namaUnit;
    protected string $jenisKendaraan;
    protected int $kapasitasKursi;
    protected float $tarifPerHari;
    protected float $tarifDriverPerHari;
    protected ?string $fotoUrl;
    protected string $deskripsi;
    protected string $statusUnit;

    public function __construct(array $data)
    {
        $this->idKendaraan = (int) ($data['id_kendaraan'] ?? 0);
        $this->kodeUnit = (string) ($data['kode_unit'] ?? '');
        $this->platNomor = (string) ($data['plat_nomor'] ?? '');
        $this->namaUnit = (string) ($data['nama_unit'] ?? '');
        $this->jenisKendaraan = (string) ($data['jenis_kendaraan'] ?? '');
        $this->kapasitasKursi = (int) ($data['kapasitas_kursi'] ?? 0);
        $this->tarifPerHari = (float) ($data['tarif_per_hari'] ?? 0);
        $this->tarifDriverPerHari = (float) ($data['tarif_driver_per_hari'] ?? 0);
        $this->fotoUrl = !empty($data['foto_url']) ? (string) $data['foto_url'] : null;
        $this->deskripsi = (string) ($data['deskripsi'] ?? '');
        $this->statusUnit = (string) ($data['status_unit'] ?? 'tersedia');
    }

    /**
     * Factory Method (Polymorphism): membuat instance subclass sesuai jenis_kendaraan
     */
    public static function fromArray(array $row): Kendaraan
    {
        return match ($row['jenis_kendaraan'] ?? '') {
            'mobil_pariwisata' => new MobilPariwisata($row),
            'elf' => new Elf($row),
            'bus' => new BusPariwisata($row),
            default => new MobilPariwisata($row),
        };
    }

    abstract public function getLabelJenis(): string;

    /**
     * Persentase denda keterlambatan per hari dari tarif harian
     */
    abstract public function getPersentaseDendaPerHari(): float;

    public function hitungBiayaSewa(int $durasiHari, bool $pakaiDriver = false): float
    {
        if ($durasiHari <= 0) {
            return 0.0;
        }

        $tarifTotalHarian = $this->tarifPerHari + ($pakaiDriver ? $this->tarifDriverPerHari : 0.0);
        return $tarifTotalHarian * $durasiHari;
    }

    public function hitungDendaKeterlambatan(int $hariTerlambat): float
    {
        if ($hariTerlambat <= 0) {
            return 0.0;
        }

        return $hariTerlambat * ($this->tarifPerHari * $this->getPersentaseDendaPerHari());
    }

    public function isTersedia(): bool
    {
        return $this->statusUnit === 'tersedia';
    }

    // Getter (Encapsulation)
    public function getIdKendaraan(): int { return $this->idKendaraan; }
    public function getKodeUnit(): string { return $this->kodeUnit; }
    public function getPlatNomor(): string { return $this->platNomor; }
    public function getNamaUnit(): string { return $this->namaUnit; }
    public function getJenisKendaraan(): string { return $this->jenisKendaraan; }
    public function getKapasitasKursi(): int { return $this->kapasitasKursi; }
    public function getTarifPerHari(): float { return $this->tarifPerHari; }
    public function getTarifDriverPerHari(): float { return $this->tarifDriverPerHari; }
    public function getFotoUrl(): ?string { return $this->fotoUrl; }
    public function getDeskripsi(): string { return $this->deskripsi; }
    public function getStatusUnit(): string { return $this->statusUnit; }
}

class MobilPariwisata extends Kendaraan
{
    public function getLabelJenis(): string
    {
        return 'Mobil Pariwisata';
    }

    public function getPersentaseDendaPerHari(): float
    {
        return 0.50; // 50% dari tarif harian
    }
}

class Elf extends Kendaraan
{
    public function getLabelJenis(): string
    {
        return 'Elf';
    }

    public function getPersentaseDendaPerHari(): float
    {
        return 0.50; // 50% dari tarif harian
    }
}

class BusPariwisata extends Kendaraan
{
    public function getLabelJenis(): string
    {
        return 'Bus Pariwisata';
    }

    public function getPersentaseDendaPerHari(): float
    {
        return 0.60; // 60% dari tarif harian (kapasitas & operasional bus lebih besar)
    }
}