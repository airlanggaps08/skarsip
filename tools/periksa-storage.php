<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../app/bootstrap.php';
require ROOT_DIR . '/app/services/files.php';
require ROOT_DIR . '/app/controllers/report.php';

const STORAGE_TEMP_MAX_AGE = 3600;

function reconciliationFiles(): array
{
    $pdo = db();
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
    try {
        $expected = [
            'sk' => array_column(all('SELECT id_versi AS id, kunci_file FROM versi_sk'), 'id', 'kunci_file'),
            'bukti' => array_column(all('SELECT id_bukti AS id, kunci_file FROM bukti_kegiatan'), 'id', 'kunci_file'),
            'rekap' => [],
        ];
        foreach (all('SELECT id_laporan, putaran_terkini FROM laporan_kinerja WHERE putaran_terkini > 0') as $report) {
            $id = (int) $report['id_laporan'];
            for ($round = 1; $round <= (int) $report['putaran_terkini']; $round++) {
                $expected['rekap'][reportSnapshotKey($id, $round)] = "laporan $id, putaran $round";
            }
        }
        $pdo->commit();
        return $expected;
    } catch (Throwable $problem) {
        $pdo->rollBack();
        throw $problem;
    }
}

function directoryFiles(string $kind): iterable
{
    $dir = storageDir($kind);
    if (!is_dir($dir)) {
        return;
    }
    foreach (new FilesystemIterator($dir, FilesystemIterator::SKIP_DOTS) as $file) {
        $name = $file->getFilename();
        if (($file->isFile() || $file->isLink()) && !in_array($name, ['.gitignore', '.gitkeep'], true)) {
            yield $name => $file;
        }
    }
}

try {
    $expected = reconciliationFiles();
    $issues = 0;
    foreach ($expected as $kind => $files) {
        foreach ($files as $name => $id) {
            try {
                $path = filePath($kind, $name);
            } catch (InvalidArgumentException) {
                fwrite(STDOUT, "Kunci berkas tidak valid   $kind (ID $id)\n");
                $issues++;
                continue;
            }
            if (!is_file($path) || !is_readable($path)) {
                fwrite(STDOUT, "Hilang atau tidak terbaca   $kind/$name (ID $id)\n");
                $issues++;
            }
        }
        foreach (directoryFiles($kind) as $name => $file) {
            if (!array_key_exists($name, $files)) {
                fwrite(STDOUT, "Tanpa referensi            $kind/$name\n");
                $issues++;
            }
        }
        fwrite(STDOUT, sprintf("%s memiliki %d rujukan berkas.\n", $kind, count($files)));
    }

    $cutoff = time() - STORAGE_TEMP_MAX_AGE;
    foreach (directoryFiles('tmp') as $name => $file) {
        if ($file->getMTime() < $cutoff) {
            fwrite(STDOUT, "Berkas sementara > 1 jam  tmp/$name\n");
            $issues++;
        }
    }
    fwrite(STDOUT, "$issues temuan. Pemeriksaan selesai.\n");
    exit($issues === 0 ? 0 : 1);
} catch (Throwable $problem) {
    fwrite(STDERR, 'Pemeriksaan gagal. ' . $problem->getMessage() . "\n");
    exit(2);
}
