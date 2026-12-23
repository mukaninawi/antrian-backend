<?php
// test-print.php

require __DIR__ . '/../vendor/autoload.php';

use Mike42\Escpos\Printer;
use Mike42\Escpos\PrintConnectors\WindowsPrintConnector;

try {
    // Sesuaikan nama share printer Windows Anda di sini
    $printerName = 'EPSONT82';

    // Inisialisasi koneksi printer
    $connector = new WindowsPrintConnector($printerName);
    $printer = new Printer($connector);

    // Perintah cetak teks sederhana
    $printer->setJustification(Printer::JUSTIFY_CENTER);
    $printer->text("TEST CETAK BERHASIL!\n");
    $printer->text("Epson TM-T82 siap digunakan.\n\n");
    
    $printer->setJustification(Printer::JUSTIFY_LEFT);
    $printer->text("Waktu: " . date('d-m-Y H:i:s') . "\n");
    $printer->text("--------------------------------\n");
    $printer->text("Status: Koneksi Windows aman.\n");
    $printer->text("--------------------------------\n\n");

    // Perintah potong kertas
    $printer->cut();
    
    // Tutup koneksi printer
    $printer->close();

    echo "Sukses! Perintah cetak telah dikirim ke printer " . $printerName;

} catch (\Exception $e) {
    echo "Gagal mencetak: " . $e->getMessage();
}