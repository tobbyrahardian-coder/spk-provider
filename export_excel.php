<?php
declare(strict_types=1);
require_once __DIR__ . '/config/bootstrap.php';
requireLogin();
require_once __DIR__ . '/config/excel_sync.php';

$error = syncExcelWorkbook($pdo);
if ($error !== null) {
    http_response_code(500);
    exit('Gagal membuat file Excel: ' . htmlspecialchars($error, ENT_QUOTES, 'UTF-8'));
}

$file = __DIR__ . '/storage/hasil_saw_provider.xlsx';
if (!is_file($file)) {
    http_response_code(404);
    exit('File Excel belum tersedia.');
}

header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="Hasil_SAW_Provider_Internet.xlsx"');
header('Content-Length: ' . filesize($file));
header('Cache-Control: no-store, no-cache, must-revalidate');
readfile($file);
exit;
