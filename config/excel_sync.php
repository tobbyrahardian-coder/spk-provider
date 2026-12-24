<?php
declare(strict_types=1);

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Membuat ulang workbook berdasarkan data terbaru pada database.
 * Mengembalikan null jika berhasil, atau pesan kesalahan jika gagal.
 */
function syncExcelWorkbook(PDO $pdo): ?string
{
    $template = __DIR__ . '/../Spreadsheet_Perhitungan_SAW_Provider_Internet_Kelompok_2.xlsx';
    $storage = __DIR__ . '/../storage';
    $output  = $storage . '/hasil_saw_provider.xlsx';

    try {
        if (!is_file($template)) {
            throw new RuntimeException('File template Excel tidak ditemukan.');
        }
        if (!is_dir($storage) && !mkdir($storage, 0755, true) && !is_dir($storage)) {
            throw new RuntimeException('Folder storage tidak dapat dibuat.');
        }
        if (!is_writable($storage)) {
            throw new RuntimeException('Folder storage tidak memiliki izin tulis.');
        }

        $providers = $pdo->query('SELECT id, code, name FROM providers ORDER BY code')->fetchAll(PDO::FETCH_ASSOC);
        $criteria  = $pdo->query('SELECT id, code, name, weight, attribute FROM criteria ORDER BY code')->fetchAll(PDO::FETCH_ASSOC);
        $assessmentRows = $pdo->query('SELECT provider_id, criterion_id, score FROM assessments')->fetchAll(PDO::FETCH_ASSOC);

        $matrix = [];
        foreach ($assessmentRows as $row) {
            $matrix[(int)$row['provider_id']][(int)$row['criterion_id']] = (float)$row['score'];
        }

        $complete = count($providers) > 0 && count($criteria) > 0;
        foreach ($providers as $provider) {
            foreach ($criteria as $criterion) {
                if (!isset($matrix[(int)$provider['id']][(int)$criterion['id']])) {
                    $complete = false;
                    break 2;
                }
            }
        }

        $normalized = [];
        $parts = [];
        $results = [];
        if ($complete) {
            foreach ($criteria as $criterion) {
                $values = [];
                foreach ($providers as $provider) {
                    $values[] = $matrix[(int)$provider['id']][(int)$criterion['id']];
                }
                $extreme = $criterion['attribute'] === 'benefit' ? max($values) : min($values);
                foreach ($providers as $provider) {
                    $pid = (int)$provider['id'];
                    $cid = (int)$criterion['id'];
                    $x = $matrix[$pid][$cid];
                    $normalized[$pid][$cid] = ($extreme == 0 || ($criterion['attribute'] === 'cost' && $x == 0))
                        ? 0.0
                        : ($criterion['attribute'] === 'benefit' ? $x / $extreme : $extreme / $x);
                }
            }

            foreach ($providers as $provider) {
                $pid = (int)$provider['id'];
                $total = 0.0;
                foreach ($criteria as $criterion) {
                    $cid = (int)$criterion['id'];
                    $value = (float)$criterion['weight'] * $normalized[$pid][$cid];
                    $parts[$pid][$cid] = $value;
                    $total += $value;
                }
                $results[] = [
                    'id' => $pid,
                    'code' => (string)$provider['code'],
                    'name' => (string)$provider['name'],
                    'value' => $total,
                    'parts' => $parts[$pid],
                ];
            }
            usort($results, static fn($a, $b) => $b['value'] <=> $a['value']);
        }

        $spreadsheet = IOFactory::load($template);
        $sheetData = $spreadsheet->getSheetByName('Dataset Uji');
        $sheetNorm = $spreadsheet->getSheetByName('Normalisasi');
        $sheetPref = $spreadsheet->getSheetByName('Nilai Preferensi');
        $sheetRank = $spreadsheet->getSheetByName('Pemeringkatan');
        if (!$sheetData || !$sheetNorm || !$sheetPref || !$sheetRank) {
            throw new RuntimeException('Struktur sheet pada template Excel tidak sesuai.');
        }

        $providerCount = count($providers);
        $criterionCount = count($criteria);
        $lastCriterionCol = 1 + $criterionCount;
        $dataCodeCol = $lastCriterionCol + 1;
        $dataLastCol = max(6, $dataCodeCol);
        $weightRow = max(10, 4 + $providerCount + 2);
        $attributeRow = $weightRow + 1;
        $noteRow = max(10, 4 + $providerCount + 2);

        // Bersihkan nilai lama tanpa menghapus format bawaan template.
        foreach ([$sheetData, $sheetNorm, $sheetPref, $sheetRank] as $sheet) {
            $clearLastRow = max(24, $sheet->getHighestDataRow());
            $clearLastCol = max(12, $criterionCount + 4);
            for ($r = 3; $r <= $clearLastRow; $r++) {
                for ($c = 1; $c <= $clearLastCol; $c++) {
                    $sheet->setCellValue(Coordinate::stringFromColumnIndex($c) . $r, null);
                }
            }
        }

        // Dataset Uji
        $sheetData->setCellValue('A3', 'Alternatif');
        foreach ($criteria as $i => $criterion) {
            $col = Coordinate::stringFromColumnIndex(2 + $i);
            $sheetData->setCellValue($col . '3', $criterion['code'] . ' - ' . $criterion['name']);
            $sheetData->setCellValue($col . $weightRow, (float)$criterion['weight']);
            $sheetData->setCellValue($col . $attributeRow, ucfirst((string)$criterion['attribute']));
        }
        $sheetData->setCellValue(Coordinate::stringFromColumnIndex($dataCodeCol) . '3', 'Kode');
        $sheetData->setCellValue('A' . $weightRow, 'Bobot Kriteria');
        $sheetData->setCellValue('A' . $attributeRow, 'Atribut');
        $sheetData->setCellValue('A' . ($attributeRow + 2), 'Jumlah bobot');
        $sheetData->setCellValue(Coordinate::stringFromColumnIndex(2) . ($attributeRow + 2), array_sum(array_map(static fn($c) => (float)$c['weight'], $criteria)));

        foreach ($providers as $i => $provider) {
            $row = 4 + $i;
            if ($row > 7) {
                $sheetData->duplicateStyle($sheetData->getStyle('A7:' . Coordinate::stringFromColumnIndex($dataLastCol) . '7'), 'A' . $row . ':' . Coordinate::stringFromColumnIndex($dataLastCol) . $row);
            }
            $sheetData->setCellValue('A' . $row, $provider['name']);
            foreach ($criteria as $j => $criterion) {
                $col = Coordinate::stringFromColumnIndex(2 + $j);
                $pid = (int)$provider['id']; $cid = (int)$criterion['id'];
                $sheetData->setCellValue($col . $row, $matrix[$pid][$cid] ?? null);
            }
            $sheetData->setCellValue(Coordinate::stringFromColumnIndex($dataCodeCol) . $row, $provider['code']);
        }

        // Sheet Normalisasi
        $sheetNorm->setCellValue('A3', 'Alternatif');
        foreach ($criteria as $i => $criterion) {
            $col = Coordinate::stringFromColumnIndex(2 + $i);
            $sheetNorm->setCellValue($col . '3', $criterion['code'] . ' (' . ucfirst((string)$criterion['attribute']) . ')');
        }
        $normCodeCol = Coordinate::stringFromColumnIndex($criterionCount + 2);
        $sheetNorm->setCellValue($normCodeCol . '3', 'Kode');
        foreach ($providers as $i => $provider) {
            $row = 4 + $i;
            $lastCol = Coordinate::stringFromColumnIndex($criterionCount + 2);
            if ($row > 7) $sheetNorm->duplicateStyle($sheetNorm->getStyle('A7:' . $lastCol . '7'), 'A' . $row . ':' . $lastCol . $row);
            $sheetNorm->setCellValue('A' . $row, $provider['name']);
            $sheetNorm->setCellValue($normCodeCol . $row, $provider['code']);
            if ($complete) {
                foreach ($criteria as $j => $criterion) {
                    $col = Coordinate::stringFromColumnIndex(2 + $j);
                    $sheetNorm->setCellValue($col . $row, $normalized[(int)$provider['id']][(int)$criterion['id']]);
                }
            }
        }
        $sheetNorm->setCellValue('A' . $noteRow, 'Rumus');
        $sheetNorm->setCellValue('A' . ($noteRow + 1), 'Cost = nilai minimum kolom / nilai alternatif. Benefit = nilai alternatif / nilai maksimum kolom.');

        // Sheet Nilai Preferensi
        $sheetPref->setCellValue('A3', 'Alternatif');
        foreach ($criteria as $i => $criterion) {
            $col = Coordinate::stringFromColumnIndex(2 + $i);
            $sheetPref->setCellValue($col . '3', $criterion['code'] . ' × ' . number_format((float)$criterion['weight'], 4, '.', ''));
        }
        $prefValueCol = Coordinate::stringFromColumnIndex($criterionCount + 2);
        $prefCodeCol = Coordinate::stringFromColumnIndex($criterionCount + 3);
        $sheetPref->setCellValue($prefValueCol . '3', 'Nilai SAW');
        $sheetPref->setCellValue($prefCodeCol . '3', 'Kode');
        foreach ($providers as $i => $provider) {
            $row = 4 + $i;
            $lastCol = $prefCodeCol;
            if ($row > 7) $sheetPref->duplicateStyle($sheetPref->getStyle('A7:' . $lastCol . '7'), 'A' . $row . ':' . $lastCol . $row);
            $sheetPref->setCellValue('A' . $row, $provider['name']);
            $sheetPref->setCellValue($prefCodeCol . $row, $provider['code']);
            if ($complete) {
                foreach ($criteria as $j => $criterion) {
                    $col = Coordinate::stringFromColumnIndex(2 + $j);
                    $sheetPref->setCellValue($col . $row, $parts[(int)$provider['id']][(int)$criterion['id']]);
                }
                $sheetPref->setCellValue($prefValueCol . $row, (float)$results[array_search((int)$provider['id'], array_column($results, 'id'), true)]['value']);
            }
        }
        $sheetPref->setCellValue('A' . $noteRow, 'Keterangan');
        $sheetPref->setCellValue('A' . ($noteRow + 1), 'Nilai SAW dihitung dari penjumlahan hasil normalisasi dikalikan bobot setiap kriteria.');

        // Sheet Pemeringkatan
        $sheetRank->setCellValue('A3', 'Peringkat');
        $sheetRank->setCellValue('B3', 'Alternatif');
        $sheetRank->setCellValue('C3', 'Nilai Preferensi');
        $sheetRank->setCellValue('D3', 'Kode');
        if ($complete) {
            foreach ($results as $i => $result) {
                $row = 4 + $i;
                if ($row > 7) $sheetRank->duplicateStyle($sheetRank->getStyle('A7:D7'), 'A' . $row . ':D' . $row);
                $sheetRank->setCellValue('A' . $row, $i + 1);
                $sheetRank->setCellValue('B' . $row, $result['name']);
                $sheetRank->setCellValue('C' . $row, $result['value']);
                $sheetRank->setCellValue('D' . $row, $result['code']);
            }
        }
        $sheetRank->setCellValue('A' . $noteRow, 'Interpretasi');
        $sheetRank->setCellValue('A' . ($noteRow + 1), 'Alternatif dengan nilai preferensi tertinggi menempati peringkat pertama.');

        // Memastikan Excel menghitung ulang jika workbook kelak berisi formula tambahan.
        $spreadsheet->getCalculationEngine()->disableCalculationCache();
        $spreadsheet->getProperties()->setTitle('Hasil Perhitungan SAW Provider Internet');

        $temp = $output . '.tmp';
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save($temp);
        if (!rename($temp, $output)) {
            @unlink($temp);
            throw new RuntimeException('File Excel hasil tidak dapat disimpan.');
        }
        return null;
    } catch (Throwable $e) {
        error_log('Sinkronisasi Excel SPK gagal: ' . $e->getMessage());
        return $e->getMessage();
    }
}

function flashExcelSync(PDO $pdo, string $successMessage): void
{
    $error = syncExcelWorkbook($pdo);
    if ($error === null) {
        flash('success', $successMessage . ' File Excel juga berhasil diperbarui.');
    } else {
        flash('warning', $successMessage . ' Namun file Excel belum berhasil diperbarui: ' . $error);
    }
}
