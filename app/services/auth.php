<?php

declare(strict_types=1);

function startAuth(): void
{
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('ARSIP_SK');
    $basePath = dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php');
    session_set_cookie_params([
        'path' => rtrim(str_replace('\\', '/', $basePath), '/') . '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
    if (empty($_SESSION['account'])) {
        return;
    }
    if (time() - ($_SESSION['last_active'] ?? 0) < 1800) {
        $GLOBALS['currentUser'] = row(
            "SELECT a.id_akun, a.username, a.peran_akses, a.id_dosen, a.id_unit_pengelola,
                    COALESCE(d.nama, u.nama, a.username) AS nama
             FROM akun a LEFT JOIN dosen d ON d.id_dosen = a.id_dosen
             LEFT JOIN unit u ON u.id_unit = a.id_unit_pengelola
             WHERE a.id_akun = ? AND a.aktif = 1 AND (a.peran_akses = 'PENGELOLA' OR d.aktif = 1)",
            [$_SESSION['account']]
        );
    }
    if (!user()) {
        $_SESSION = [];
        session_regenerate_id(true);
        flash('Sesi berakhir. Masuk kembali untuk melanjutkan.', 'info');
        return;
    }
    $_SESSION['last_active'] = time();
}

function checkCsrf(): void
{
    $expected = $_SESSION['csrf'] ?? '';
    $submitted = $_POST['csrf'] ?? null;
    if (!$expected || !is_string($submitted) || !hash_equals($expected, $submitted)) {
        fail('Token formulir tidak valid. Muat ulang halaman sebelum mengirim kembali.', 403);
    }
}

function loginForm(string $error = '', string $username = ''): void
{
    if (user()) {
        go(admin() ? 'arsip' : 'tugas-saya');
    }
    page('Masuk', static function () use ($error, $username): void { ?>
        <p class="login-intro">Masuk dengan akun yang diberikan pengelola program studi.</p>
        <form class="stack" method="post" action="<?= e(url('masuk')) ?>">
            <?php csrf(); ?>
            <label class="field" for="username">Nama pengguna
                <input id="username" name="username" value="<?= e($username) ?>" autocomplete="username" maxlength="80" required>
            </label>
            <label class="field" for="password">Kata sandi
                <input id="password" name="password" type="password" autocomplete="current-password" required <?= $error ? 'aria-describedby="login-error"' : '' ?>>
            </label>
            <?php if ($error): ?><p id="login-error" role="alert" class="field-error"><?= e($error) ?></p><?php endif; ?>
            <button class="btn btn-primary" type="submit">Masuk</button>
        </form>
        <aside class="demo-accounts" aria-labelledby="demo-accounts-title">
            <h3 id="demo-accounts-title">Akun demo</h3>
            <dl class="demo-account-list">
                <div><dt>Pengelola</dt><dd><code>pengelola</code></dd></div>
                <div>
                    <dt>Dosen</dt>
                    <dd><code>rina</code>, <code>budi</code>, <code>tika</code>, <code>nadia</code>, <code>farhan</code>, <code>sari</code>, <code>dewi</code>, <code>bayu</code>, <code>arif</code></dd>
                </div>
                <div><dt>Kata sandi semua akun</dt><dd><code class="demo-password">DemoArsip123!</code></dd></div>
            </dl>
            <p class="demo-account-note">Data ini untuk demo. Perubahan pada akun bersama dapat terlihat oleh pengguna lain.</p>
        </aside>
    <?php });
}

function loginSubmit(): void
{
    $username = strtolower(trim(input('username')));
    $password = input('password');
    $account = strlen($username) <= 80 ? row(
        'SELECT a.id_akun, a.password_hash, a.peran_akses, a.aktif, d.aktif AS dosen_aktif
         FROM akun a LEFT JOIN dosen d ON d.id_dosen = a.id_dosen WHERE a.username = ?',
        [$username]
    ) : null;
    // Verify a dummy hash as well so a missing username takes the same password-check path.
    $verified = strlen($password) <= 4096 && password_verify($password, $account['password_hash'] ?? '$2y$10$3N6DdnHrnLrSmIawNyPDUukBBCkyFZFydEJu0QZM28z.LSyEJnWv6');
    if (!$verified || !$account || !$account['aktif'] || ($account['peran_akses'] === 'DOSEN' && !$account['dosen_aktif'])) {
        http_response_code(422);
        loginForm('Nama pengguna atau kata sandi tidak dapat digunakan.', substr($username, 0, 80));
        return;
    }
    session_regenerate_id(true);
    $_SESSION = ['account' => (int) $account['id_akun'], 'last_active' => time()];
    go($account['peran_akses'] === 'PENGELOLA' ? 'arsip' : 'tugas-saya');
}

function logoutSubmit(): never
{
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600, 'path' => $params['path'], 'secure' => $params['secure'],
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_destroy();
    go('login');
}

