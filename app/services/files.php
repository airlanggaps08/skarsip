<?php

declare(strict_types=1);

const MAX_UPLOAD = 5 * 1024 * 1024;

function storageDir(string $kind): string
{
    if (!in_array($kind, ['sk', 'bukti', 'rekap', 'tmp'], true)) {
        throw new InvalidArgumentException('Direktori penyimpanan tidak dikenal.');
    }
    return ROOT_DIR . '/storage/' . $kind;
}

function prepareStorage(string $kind): string
{
    $path = storageDir($kind);
    if (!is_dir($path) && !mkdir($path, 0770, true) && !is_dir($path)) {
        throw new RuntimeException('Direktori penyimpanan belum dapat ditulis.');
    }
    return $path;
}

function filePath(string $kind, string $key): string
{
    if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/iD', $key)) {
        throw new InvalidArgumentException('Kunci berkas tidak valid.');
    }
    return storageDir($kind) . '/' . $key;
}

function promotePrivate(string $temporary, string $kind, string $key): void
{
    prepareStorage($kind);
    $path = filePath($kind, $key);
    if (file_exists($path) || !rename($temporary, $path)) {
        throw new RuntimeException('Berkas gagal disimpan.');
    }
    $GLOBALS['transactionFiles'][] = $path;
}

function savePrivate(string $kind, string $key, string $contents): void
{
    if (!db()->inTransaction()) {
        throw new LogicException('Penyimpanan berkas harus berjalan di dalam transaksi.');
    }
    $tmp = prepareStorage('tmp') . '/' . bin2hex(random_bytes(24));
    try {
        if (file_put_contents($tmp, $contents, LOCK_EX) !== strlen($contents)) {
            throw new RuntimeException('Berkas sementara gagal ditulis.');
        }
        promotePrivate($tmp, $kind, $key);
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}

function upload(string $field, string $kind): array
{
    if (!db()->inTransaction()) {
        throw new LogicException('Unggahan harus disimpan di dalam transaksi.');
    }
    $entry = $_FILES[$field] ?? [];
    $error = $entry['error'] ?? UPLOAD_ERR_NO_FILE;
    if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        fail('Ukuran berkas maksimal 5 MiB. Pilih kembali berkas.');
    }
    if ($error !== UPLOAD_ERR_OK || !is_string($entry['tmp_name'] ?? null) || !is_uploaded_file($entry['tmp_name'])) {
        fail('Pilih berkas yang dapat diunggah.');
    }
    $size = (int) filesize($entry['tmp_name']);
    if ($size <= 0 || $size > MAX_UPLOAD) {
        fail('Pilih berkas berukuran lebih dari 0 dan maksimal 5 MiB.');
    }
    $name = basename(str_replace('\\', '/', $entry['name']));
    if (!preg_match('//u', $name) || preg_match('/[\x00-\x1F\x7F]/', $name) || mb_strlen($name) > 255) {
        fail('Nama berkas tidak valid. Ganti nama, lalu pilih kembali.');
    }
    $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $types = $kind === 'sk'
        ? ['pdf' => 'application/pdf']
        : ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($entry['tmp_name']);
    if (!isset($types[$extension]) || $mime !== $types[$extension]) {
        fail($kind === 'sk' ? 'Pilih berkas PDF yang valid.' : 'Pilih berkas PDF, JPEG, atau PNG yang valid.');
    }
    $key = bin2hex(random_bytes(24)) . '.' . $extension;
    $tmp = prepareStorage('tmp') . '/' . $key;
    try {
        if (!move_uploaded_file($entry['tmp_name'], $tmp)) {
            throw new RuntimeException('Unggahan tidak dapat disimpan.');
        }
        promotePrivate($tmp, $kind, $key);
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
    return ['kunci_file' => $key, 'nama_asli' => $name, 'mime' => $mime, 'ukuran_byte' => $size];
}

function skAccess(int $id): bool
{
    if (admin()) {
        return (bool) val('SELECT 1 FROM versi_sk WHERE id_versi = ?', [$id]);
    }
    $dosen = (int) (user()['id_dosen'] ?? 0);
    return $dosen > 0 && ((bool) val(
        'SELECT EXISTS(SELECT 1 FROM distribusi_sk WHERE id_versi = ? AND id_dosen = ?)
         OR EXISTS(SELECT 1 FROM dasar_penugasan dp JOIN penugasan p ON p.id_penugasan = dp.id_penugasan
                   WHERE dp.id_versi = ? AND p.id_dosen = ?)', [$id, $dosen, $id, $dosen]
    ) || (function_exists('reviewSnapshotAllows') && reviewSnapshotAllows($dosen, 'sk', $id)));
}

function evidenceAccess(int $id): bool
{
    if (admin()) {
        return (bool) val('SELECT 1 FROM bukti_kegiatan WHERE id_bukti = ?', [$id]);
    }
    $dosen = (int) (user()['id_dosen'] ?? 0);
    return $dosen > 0 && ((bool) val(
        'SELECT EXISTS(SELECT 1 FROM bukti_kegiatan WHERE id_bukti = ? AND id_pengunggah = ?)
         OR EXISTS(SELECT 1 FROM bukti_penugasan b JOIN penugasan p ON p.id_penugasan = b.id_penugasan
                   WHERE b.id_bukti = ? AND p.id_dosen = ?)', [$id, $dosen, $id, $dosen]
    ) || (function_exists('reviewSnapshotAllows') && reviewSnapshotAllows($dosen, 'bukti', $id)));
}

function openSk(): never
{
    $id = positiveId(input('id_versi', input('id'))) ?: notFound();
    if (!skAccess($id)) {
        notFound();
    }
    $now = time();
    $tickets = array_filter($_SESSION['sk_tickets'] ?? [], static fn (array $item): bool => $item['expires'] >= $now);
    if (count($tickets) >= 30) {
        array_shift($tickets);
    }
    $ticket = bin2hex(random_bytes(24));
    $tickets[$ticket] = ['id' => $id, 'expires' => $now + 600];
    $_SESSION['sk_tickets'] = $tickets;
    go('berkas', ['id' => $id, 'tiket' => $ticket]);
}

function readSk(): never
{
    $id = uid();
    $ticket = $_SESSION['sk_tickets'][input('tiket')] ?? null;
    if (!$ticket || $ticket['id'] !== $id || $ticket['expires'] < time() || !skAccess($id)) {
        notFound();
    }
    $file = row('SELECT kunci_file, nama_asli, mime FROM versi_sk WHERE id_versi = ?', [$id]) ?? notFound();
    sendFile('sk', $id, $file, static function () use ($id): void {
        if (!admin() && $_SERVER['REQUEST_METHOD'] === 'GET') {
            run('UPDATE distribusi_sk SET dibuka_pada = UTC_TIMESTAMP() WHERE id_versi = ? AND id_dosen = ? AND dibuka_pada IS NULL', [$id, user()['id_dosen']]);
        }
    });
}

function readEvidence(): never
{
    $id = uid();
    if (!evidenceAccess($id)) {
        notFound();
    }
    $file = row('SELECT kunci_file, nama_asli, mime FROM bukti_kegiatan WHERE id_bukti = ?', [$id]) ?? notFound();
    sendFile('bukti', $id, $file);
}

function sendFile(string $kind, int $id, array $file, ?callable $onOpen = null): never
{
    $path = filePath($kind, $file['kunci_file']);
    $handle = is_file($path) ? @fopen($path, 'rb') : false;
    if (!$handle) {
        error_log("Arsip SK: berkas {$kind} ID {$id} tidak tersedia.");
        fail('Berkas tidak tersedia. Hubungi pengelola program studi.', 404);
    }
    $size = (int) fstat($handle)['size'];
    $first = 0;
    $last = $size - 1;
    $range = $_SERVER['HTTP_RANGE'] ?? '';
    if ($range !== '') {
        if (preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $bounds) && ($bounds[1] !== '' || $bounds[2] !== '')) {
            if ($bounds[1] === '') {
                $first = max(0, $size - (int) $bounds[2]);
            } else {
                $first = (int) $bounds[1];
                $last = $bounds[2] === '' ? $last : min($last, (int) $bounds[2]);
            }
        } else {
            $first = $size;
        }
        if ($first > $last) {
            http_response_code(416);
            header('Content-Range: bytes */' . $size);
            fclose($handle);
            exit;
        }
    }
    if ($onOpen !== null) {
        $onOpen();
    }
    session_write_close();
    if ($range !== '') {
        http_response_code(206);
        header("Content-Range: bytes {$first}-{$last}/{$size}");
    }
    header('Content-Type: ' . $file['mime']);
    header('Content-Disposition: inline; filename="arsip-' . $id . '"; filename*=UTF-8\'\'' . rawurlencode($file['nama_asli']));
    header('Accept-Ranges: bytes');
    $remaining = $last - $first + 1;
    header('Content-Length: ' . $remaining);
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        fseek($handle, $first);
        while ($remaining > 0 && !feof($handle)) {
            $chunk = fread($handle, min($remaining, 8192));
            if (!$chunk) {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
        }
    }
    fclose($handle);
    exit;
}
