<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function pdfDemo(array $lines): string
{
    $escape = static fn(string $line): string => strtr($line, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    $stream = "BT\n/F1 17 Tf\n72 752 Td\n(" . $escape(array_shift($lines)) . ") Tj\n/F1 11 Tf\n";
    foreach ($lines as $line) {
        $stream .= "0 -24 Td\n(" . $escape($line) . ") Tj\n";
    }
    $stream .= "ET\n";

    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . 'endstream',
    ];
    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $id = $index + 1;
        $pdf .= "$id 0 obj\n$object\nendobj\n";
    }

    $xref = strlen($pdf);
    $size = count($objects) + 1;
    $pdf .= "xref\n0 $size\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }
    return $pdf . "trailer\n<< /Size $size /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

function simpanBerkasDemo(string $folder, string $filename, string $contents): void
{
    if (!is_dir($folder) && !mkdir($folder, 0770, true) && !is_dir($folder)) {
        throw new RuntimeException("Gagal menyiapkan direktori $folder.");
    }

    $destination = $folder . DIRECTORY_SEPARATOR . $filename;
    if (is_file($destination)) {
        if (file_get_contents($destination) !== $contents) {
            throw new RuntimeException("Berkas $destination sudah ada dengan isi berbeda.");
        }
        return;
    }

    $file = @fopen($destination, 'xb');
    if ($file === false) {
        throw new RuntimeException("Gagal membuat berkas $destination.");
    }
    $written = fwrite($file, $contents);
    fclose($file);
    if ($written !== strlen($contents)) {
        unlink($destination);
        throw new RuntimeException("Berkas $destination gagal ditulis lengkap.");
    }
}

try {
    $manifest = json_decode(file_get_contents(__DIR__ . '/berkas-demo.json'), true, 512, JSON_THROW_ON_ERROR);
    $storage = dirname(__DIR__) . '/storage';
    $count = 0;
    foreach (['sk', 'bukti', 'rekap'] as $kind) {
        $pattern = $kind === 'rekap' ? '/^[1-9]\d*-[1-9]\d*\.json$/D' : '/^demo-' . $kind . '-\d{3}\.pdf$/D';
        foreach ($manifest[$kind] as $filename => $entries) {
            if (!preg_match($pattern, $filename)) {
                throw new RuntimeException("Nama berkas demo tidak valid: $filename.");
            }
            $contents = $kind === 'rekap'
                ? json_encode($entries, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
                : pdfDemo($entries);
            simpanBerkasDemo($storage . '/' . $kind, $filename, $contents);
            $count++;
        }
    }
    fwrite(STDOUT, "$count berkas demo siap di storage.\n");
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
