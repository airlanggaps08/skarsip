<?php

declare(strict_types=1);

const ROOT_DIR = __DIR__ . '/..';
const ACTIONS = [
    'masuk', 'keluar', 'simpan-akun', 'reset-sandi', 'simpan-referensi', 'tambah-slot',
    'atur-alokasi', 'simpan-kelas', 'buat-sk', 'hapus-sk', 'tambah-versi', 'buat-tugas', 'tautkan-tugas',
    'akhiri-tugas', 'bagikan-sk', 'buka-sk', 'catat-pertemuan', 'tutup-pertemuan', 'unggah-bukti',
    'tautkan-bukti', 'ajukan-koreksi', 'proses-koreksi', 'tanggapi-koreksi', 'buat-draf',
    'simpan-isi', 'kirim-laporan', 'tunjuk-pemeriksa', 'putuskan',
];

date_default_timezone_set('Asia/Jakarta');

require ROOT_DIR . '/app/data/database.php';

function tx(callable $work): mixed
{
    $connection = db();
    if ($connection->inTransaction()) {
        return $work($connection);
    }
    $connection->beginTransaction();
    $GLOBALS['transactionFiles'] = [];
    try {
        $result = $work($connection);
        $connection->commit();
        return $result;
    } catch (Throwable $problem) {
        foreach ($GLOBALS['transactionFiles'] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        if ($connection->inTransaction()) {
            $connection->rollBack();
        }
        throw $problem;
    } finally {
        unset($GLOBALS['transactionFiles']);
    }
}

function post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function input(string $name, string|int|null $default = ''): string
{
    $value = (post() ? ($_POST[$name] ?? $_GET[$name] ?? $default) : ($_GET[$name] ?? $default));
    return is_scalar($value) ? (string) $value : (string) $default;
}

function positiveId(mixed $value): int
{
    if (!is_scalar($value) || !preg_match('/^[1-9][0-9]{0,9}$/D', (string) $value)) {
        return 0;
    }
    $id = (int) $value;
    return $id <= 4294967295 ? $id : 0;
}

function ids(string $name): array
{
    $values = $_POST[$name] ?? [];
    if (!is_array($values)) {
        fail('Pilihan tidak valid.');
    }
    $result = [];
    foreach ($values as $value) {
        $id = positiveId($value);
        if (!$id) {
            fail('Pilihan tidak valid.');
        }
        $result[$id] = $id;
    }
    return array_values($result);
}

function uid(string $name = 'id'): int
{
    return positiveId(input($name)) ?: notFound();
}

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function statusTone(string $status): string
{
    return match (strtoupper(trim($status))) {
        'AKTIF', 'BERLAKU', 'DISETUJUI', 'SELESAI' => 'badge-positive',
        'BERLANGSUNG', 'DIAJUKAN', 'DIPERIKSA', 'DIPROSES' => 'badge-progress',
        'REVISI' => 'badge-attention',
        'DITOLAK' => 'badge-negative',
        default => 'badge-neutral',
    };
}

function url(string $route, array $params = []): string
{
    $key = in_array($route, ACTIONS, true) ? 'aksi' : 'hal';
    return 'index.php?' . http_build_query([$key => $route] + $params, '', '&', PHP_QUERY_RFC3986);
}

function go(string $route, array $params = []): never
{
    header('Location: ' . url($route, $params), true, 303);
    exit;
}

function flash(string $message, string $kind = 'success'): void
{
    $_SESSION['flash'] = [$message, $kind];
}

function user(): array
{
    return $GLOBALS['currentUser'] ?? [];
}

function admin(): bool
{
    return (user()['peran_akses'] ?? '') === 'PENGELOLA';
}

function requireAdmin(): void
{
    if (!admin()) {
        fail('Aksi ini hanya tersedia untuk pengelola prodi.', 403);
    }
}

function requireDosen(): void
{
    if ((user()['peran_akses'] ?? '') !== 'DOSEN') {
        fail('Aksi ini hanya tersedia untuk dosen.', 403);
    }
}

function csrf(): void
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    echo '<input type="hidden" name="csrf" value="' . e($_SESSION['csrf']) . '">';
}

function once(string $scope, ?bool $consume = null): void
{
    $now = time();
    $tokens = &$_SESSION['operations'];
    $tokens ??= [];
    $tokens = array_filter($tokens, static fn (array $token): bool => $token[1] >= $now);
    if ($consume ?? post()) {
        $key = input('operation');
        if (($tokens[$key][0] ?? null) !== $scope) {
            fail('Formulir ini sudah diproses atau kedaluwarsa. Buka kembali formulir.', 409);
        }
        unset($tokens[$key]);
        return;
    }
    $key = bin2hex(random_bytes(24));
    $tokens[$key] = [$scope, $now + 1800];
    if (count($tokens) > 100) {
        array_shift($tokens);
    }
    echo '<input type="hidden" name="operation" value="' . e($key) . '">';
}

function fail(string $message, int $status = 422): never
{
    throw new DomainException($message, $status);
}

function notFound(): never
{
    fail('Halaman atau data yang Anda cari tidak tersedia.', 404);
}

function options(array $rows, string $idKey, string $labelKey, mixed $selected = ''): void
{
    foreach ($rows as $item) {
        echo '<option value="' . e($item[$idKey]) . '"' . ((string) $item[$idKey] === (string) $selected ? ' selected' : '') . '>' . e($item[$labelKey]) . '</option>';
    }
}

function utc(): string
{
    return gmdate('Y-m-d H:i:s');
}

function formatLocalTime(?string $value): string
{
    if (!$value) {
        return '—';
    }
    return (new DateTimeImmutable($value, new DateTimeZone('UTC')))
        ->setTimezone(new DateTimeZone('Asia/Jakarta'))->format('d/m/Y H:i') . ' WIB';
}

function validDate(string $value): bool
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value && (int) $date->format('Y') >= 1000;
}

function page(string $title, callable $body, bool $print = false): void
{
    ob_start();
    try {
        require ROOT_DIR . '/app/views/layout.php';
    } catch (Throwable $problem) {
        ob_end_clean();
        throw $problem;
    }
    echo ob_get_clean();
}

function renderError(int $status, string $message): void
{
    http_response_code($status);
    $titles = [403 => 'Akses ditolak', 404 => 'Halaman tidak tersedia', 405 => 'Metode tidak didukung', 409 => 'Data sudah berubah', 422 => 'Periksa isian', 503 => 'Aplikasi belum siap'];
    page($titles[$status] ?? 'Terjadi gangguan', static function () use ($message): void { ?>
        <section class="panel stack">
            <p role="alert"><?= e($message) ?></p>
            <div class="actions"><a class="btn" href="<?= e(url(user() ? (admin() ? 'arsip' : 'tugas-saya') : 'login')) ?>">Ke halaman utama</a></div>
        </section>
    <?php });
}

