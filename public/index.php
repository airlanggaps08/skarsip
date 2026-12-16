<?php

declare(strict_types=1);

require __DIR__ . '/../app/bootstrap.php';
require ROOT_DIR . '/app/services/auth.php';
require ROOT_DIR . '/app/services/files.php';

header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'self'");

try {
    startAuth();
    if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD', 'POST'], true)) {
        header('Allow: GET, HEAD, POST');
        fail('Gunakan tautan atau formulir aplikasi untuk membuka halaman ini.', 405);
    }
    $key = post() ? 'aksi' : 'hal';
    $route = $_GET[$key] ?? (post() ? '' : (user() ? (admin() ? 'arsip' : 'tugas-saya') : 'login'));
    if (!is_string($route)) {
        notFound();
    }
    if (!user() && !in_array($route, ['login', 'masuk'], true)) {
        go('login');
    }
    if (post()) {
        if (!in_array($route, ACTIONS, true)) {
            notFound();
        }
        if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_UPLOAD) {
            fail('Permintaan unggah terlalu besar. Pilih berkas maksimal 5 MiB.');
        }
        checkCsrf();
    } elseif (in_array($route, ACTIONS, true)) {
        header('Allow: POST');
        fail('Aksi ini harus dikirim melalui formulir aplikasi.', 405);
    }
    $routes = [
        'login' => 'loginForm', 'masuk' => 'loginSubmit', 'keluar' => 'logoutSubmit',
        'buka-sk' => 'openSk', 'berkas' => 'readSk', 'berkas-bukti' => 'readEvidence',
    ];
    if (user()) {
        foreach (['archive', 'activity', 'report'] as $module) {
            $path = ROOT_DIR . '/app/controllers/' . $module . '.php';
            if (is_file($path)) {
                $routes += require $path;
            }
        }
    }
    $handler = $routes[$route] ?? notFound();
    $handler();
} catch (DomainException $problem) {
    renderError($problem->getCode() ?: 422, $problem->getMessage());
} catch (Throwable $problem) {
    error_log((string) $problem);
    $code = $problem instanceof PDOException ? (int) ($problem->errorInfo[1] ?? 0) : 0;
    if (in_array($code, [1062, 1205, 1213], true)) {
        renderError(409, 'Data baru saja berubah atau sudah tersimpan. Muat ulang halaman sebelum mencoba kembali.');
    } elseif ($problem->getCode() === 503 || in_array($code, [1044, 1045, 1049, 2002], true)) {
        renderError(503, 'Periksa konfigurasi koneksi dan jalankan MySQL di Laragon.');
    } else {
        renderError(500, 'Aplikasi belum dapat menyelesaikan permintaan. Coba kembali atau hubungi pengelola.');
    }
}
