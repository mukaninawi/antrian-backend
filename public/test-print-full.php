<?php
// Panggil autoloader composer
require __DIR__ . '/../vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;
use Mike42\Escpos\PrintConnectors\FilePrintConnector;
use Mike42\Escpos\EscposImage;

try {
    // Simulasi data untuk test print
    $fullCode = "A-001";
    $categoryName = "CASH COUNTER";
    $waitingPeople = 2;
    
    // Format tanggal ringkas
    $months = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'
    ];
    $day = date('d');
    $month = $months[(int)date('n')];
    $year = date('Y');
    $time = date('H:i');
    $dateTime = "$day $month $year - $time";

    // --- 1. GENERATE DYNAMIC BOX IMAGE (GD Library Built-in Font) ---
    $smallWidth = 560;
    $smallHeight = 130;
    $im = imagecreatetruecolor($smallWidth, $smallHeight);

    // Definisi Warna
    $white = imagecolorallocate($im, 255, 255, 255);
    $black = imagecolorallocate($im, 0, 0, 0);

    // Background Putih
    imagefilledrectangle($im, 0, 0, $smallWidth, $smallHeight, $white);

    // Buat Bingkai Kotak (Garis ganda)
    imagerectangle($im, 2, 2, $smallWidth - 3, $smallHeight - 3, $black);
    imagerectangle($im, 3, 3, $smallWidth - 4, $smallHeight - 4, $black);

    // Render Teks (Efek bold buatan dengan cetak tumpuk)
    $numCode = strtoupper($fullCode);
    imagestring($im, 5, 25, 45, $numCode, $black);
    imagestring($im, 5, 26, 45, $numCode, $black);
    imagestring($im, 5, 25, 46, $numCode, $black);

    // Teks Kanan Kotak
    imagestring($im, 5, 220, 30, strtoupper($categoryName), $black);
    imagestring($im, 4, 220, 60, $dateTime, $black);
    imagestring($im, 4, 220, 85, "Di depan: " . $waitingPeople . " orang", $black);

    // Simpan gambar kotak sementara
    $tempImagePath = __DIR__ . '/public/temp/test_ticket_box_' . time() . '.png';
    if (!file_exists(dirname($tempImagePath))) {
        mkdir(dirname($tempImagePath), 0777, true);
    }
    imagepng($im, $tempImagePath);
    imagedestroy($im);

    // --- 2. KONEKSI PRINTER ESC/POS ---
    $connectorType = 'windows'; // Ubah ke 'linux' jika menggunakan Linux
    if ($connectorType === 'linux') {
        $connector = new FilePrintConnector('/dev/usb/lp0');
    } else {
        $connector = new WindowsPrintConnector('EPSONT82'); // Sesuaikan nama printer
    }

    $printer = new Printer($connector);
    $printer->initialize();
    
    // --- 3. HEADER: LOGO & CABANG ---
    try {
        $logoPath = __DIR__ . '/public/assets/JNE Logo - Black.png'; 
        if (file_exists($logoPath)) {
            $logo = EscposImage::load($logoPath, false);
            $printer->bitImage($logo); // Cetak logo
        } else {
            $printer->setEmphasis(true);
            $printer->text("JNE EXPRESS - CILIWUNG\n");
            $printer->setEmphasis(false);
        }
    } catch (\Exception $imgEx) {
        $printer->setEmphasis(true);
        $printer->text("JNE EXPRESS - CILIWUNG\n");
        $printer->setEmphasis(false);
    }

    $printer->feed(1);
    $printer->setJustification(Printer::JUSTIFY_RIGHT);
    $printer->setEmphasis(true);
    $printer->text("CABANG UTAMA\n");
    $printer->setEmphasis(false);
    $printer->feed(1);

    // --- 4. CETAK KOTAK NOMOR ANTRIAN ---
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $boxImage = EscposImage::load($tempImagePath, false);
    $printer->bitImage($boxImage);
    $printer->feed(1);

    // --- 5. FOOTER ---
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->text("Mohon tunggu panggilan - JNE 36th\n");
    
    // Potong kertas
    $printer->cut();
    $printer->close();

    // Hapus file temporary
    if (file_exists($tempImagePath)) {
        unlink($tempImagePath);
    }

    echo "<h3>Sukses! Test print full desain berhasil dikirim ke printer.</h3>";

} catch (Exception $e) {
    if (isset($tempImagePath) && file_exists($tempImagePath)) {
        unlink($tempImagePath);
    }
    echo "<h3>Gagal Test Print:</h3>";
    echo "<p>" . $e->getMessage() . "</p>";
}