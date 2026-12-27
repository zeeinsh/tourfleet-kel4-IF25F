<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load PHPMailer via Composer
$autoloadPath = __DIR__ . '/../../vendor/autoload.php';
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
} else {
    // Alternatif jika install PHPMailer secara manual di app/libraries/PHPMailer/src/
    require_once __DIR__ . '/../libraries/PHPMailer/src/Exception.php';
    require_once __DIR__ . '/../libraries/PHPMailer/src/PHPMailer.php';
    require_once __DIR__ . '/../libraries/PHPMailer/src/SMTP.php';
}

function kirimInvoiceEmail(array $dataInvoice): array
{
    $emailTujuan = trim($dataInvoice['email'] ?? '');
    if ($emailTujuan === '' || !filter_var($emailTujuan, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Alamat email pelanggan tidak valid.'];
    }

    $mail = new PHPMailer(true);

    try {
        // Konfigurasi SMTP Gmail
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'zensynnn@gmail.com';
        $mail->Password   = 'YOUR_16_CHAR_APP_PASSWORD';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;
        $mail->CharSet    = 'UTF-8';

        // Pengirim & Penerima
        $mail->setFrom($mail->Username, 'Nusantara Travel');
        $mail->addAddress($emailTujuan, $dataInvoice['nama_pelanggan'] ?? 'Pelanggan');

        // Format data invoice
        $idPenyewaan    = (int) ($dataInvoice['id_penyewaan'] ?? 0);
        $kodeSewa       = htmlspecialchars($dataInvoice['kode_sewa'] ?? '-', ENT_QUOTES, 'UTF-8');
        $namaPelanggan  = htmlspecialchars($dataInvoice['nama_pelanggan'] ?? 'Pelanggan', ENT_QUOTES, 'UTF-8');
        $namaUnit       = htmlspecialchars($dataInvoice['nama_unit'] ?? '-', ENT_QUOTES, 'UTF-8');
        $tanggalMulai   = htmlspecialchars($dataInvoice['tanggal_mulai'] ?? '-', ENT_QUOTES, 'UTF-8');
        $tanggalSelesai = htmlspecialchars($dataInvoice['tanggal_selesai'] ?? '-', ENT_QUOTES, 'UTF-8');
        $totalFormatted = 'Rp ' . number_format((float) ($dataInvoice['total_biaya'] ?? 0), 0, ',', '.');
        $linkInvoice    = 'http://localhost/empatMatkul/cetak_invoice.php?id=' . $idPenyewaan;

        // Konten Email (Tema Nusantara Travel: Navy & Amber Gold)
        $mail->isHTML(true);
        $mail->Subject = 'Invoice Pesanan Dikonfirmasi - ' . ($dataInvoice['kode_sewa'] ?? '') . ' | Nusantara Travel';
        $mail->Body    = "
        <!DOCTYPE html>
        <html lang='id'>
        <head>
            <meta charset='UTF-8'>
            <meta name='viewport' content='width=device-width, initial-scale=1.0'>
        </head>
        <body style='margin:0; padding:24px 12px; background-color:#F1F5F9; font-family: \"Segoe UI\", Roboto, Helvetica, Arial, sans-serif; color:#1E293B;'>
            <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0'>
                <tr>
                    <td align='center'>
                        <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0' style='max-width:560px; background-color:#FFFFFF; border-radius:16px; overflow:hidden; border:1px solid #E2E8F0; box-shadow:0 10px 25px rgba(11,37,69,0.08);'>
                            
                            <!-- Header Navy Nusantara Travel -->
                            <tr>
                                <td style='background:linear-gradient(135deg, #061529 0%, #0B2545 100%); background-color:#0B2545; padding:28px 32px;'>
                                    <div style='font-size:24px; font-weight:800; color:#FFFFFF; letter-spacing:-0.5px; line-height:1.2;'>
                                        Nusantara<span style='color:#F59E0B;'>Travel</span>
                                    </div>
                                    <div style='font-size:11px; font-weight:600; color:#CBD5E1; letter-spacing:1.4px; text-transform:uppercase; margin-top:4px;'>
                                        Executive Fleet &bull; Layanan Penyewaan Armada Pariwisata
                                    </div>
                                </td>
                            </tr>

                            <!-- Isi Email -->
                            <tr>
                                <td style='padding:32px;'>
                                    <div style='font-size:18px; font-weight:700; color:#0B2545; margin-bottom:12px;'>
                                        Halo {$namaPelanggan},
                                    </div>
                                    <p style='font-size:14px; line-height:1.6; color:#475569; margin:0 0 24px 0;'>
                                        Pembayaran Anda telah kami validasi dan pesanan Anda sudah <strong style='color:#059669;'>dikonfirmasi</strong>. Berikut ringkasan invoice perjalanan Anda:
                                    </p>

                                    <!-- Kotak Ringkasan -->
                                    <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0' style='background-color:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px; margin-bottom:28px;'>
                                        <tr>
                                            <td style='padding:14px 18px; font-size:13px; color:#64748B; border-bottom:1px solid #E2E8F0;'>Kode Sewa</td>
                                            <td align='right' style='padding:14px 18px; font-size:13px; font-weight:700; color:#0B2545; border-bottom:1px solid #E2E8F0;'>{$kodeSewa}</td>
                                        </tr>
                                        <tr>
                                            <td style='padding:14px 18px; font-size:13px; color:#64748B; border-bottom:1px solid #E2E8F0;'>Armada</td>
                                            <td align='right' style='padding:14px 18px; font-size:13px; font-weight:700; color:#0B2545; border-bottom:1px solid #E2E8F0;'>{$namaUnit}</td>
                                        </tr>
                                        <tr>
                                            <td style='padding:14px 18px; font-size:13px; color:#64748B; border-bottom:1px solid #E2E8F0;'>Jadwal Sewa</td>
                                            <td align='right' style='padding:14px 18px; font-size:13px; font-weight:700; color:#0B2545; border-bottom:1px solid #E2E8F0;'>{$tanggalMulai} s.d. {$tanggalSelesai}</td>
                                        </tr>
                                        <tr>
                                            <td style='padding:16px 18px; font-size:14px; font-weight:700; color:#0B2545;'>Total Biaya</td>
                                            <td align='right' style='padding:16px 18px; font-size:18px; font-weight:800; color:#D97706;'>{$totalFormatted}</td>
                                        </tr>
                                    </table>

                                    <!-- Tombol CTA Amber Gold -->
                                    <table role='presentation' width='100%' cellspacing='0' cellpadding='0' border='0'>
                                        <tr>
                                            <td align='center'>
                                                <a href='{$linkInvoice}' style='display:inline-block; background-color:#F59E0B; color:#0B2545; text-decoration:none; font-size:14px; font-weight:800; padding:14px 28px; border-radius:10px;'>
                                                    Lihat &amp; Cetak Invoice
                                                </a>
                                            </td>
                                        </tr>
                                    </table>
                                </td>
                            </tr>

                            <!-- Footer -->
                            <tr>
                                <td style='background-color:#F8FAFC; border-top:1px solid #E2E8F0; padding:18px 32px; text-align:center; font-size:12px; color:#94A3B8;'>
                                    Terima kasih telah menggunakan <strong style='color:#0B2545;'>Nusantara Travel</strong>.<br>
                                    Jika ada pertanyaan mengenai jadwal atau penjemputan, silakan hubungi admin kami.
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        ";

        // Versi teks biasa (fallback)
        $mail->AltBody = "Halo {$namaPelanggan},\n\n"
            . "Pesanan {$dataInvoice['kode_sewa']} ({$dataInvoice['nama_unit']}) telah dikonfirmasi.\n"
            . "Jadwal: {$dataInvoice['tanggal_mulai']} s.d. {$dataInvoice['tanggal_selesai']}\n"
            . "Total Biaya: {$totalFormatted}\n\n"
            . "Lihat Invoice: {$linkInvoice}\n\n"
            . "Terima kasih telah menggunakan Nusantara Travel.";

        $mail->send();
        return ['ok' => true];
    } catch (Exception $e) {
        return ['ok' => false, 'error' => $mail->ErrorInfo];
    }
}