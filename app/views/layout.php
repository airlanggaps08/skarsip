<?php
$account = user();
$home = admin() ? 'arsip' : 'tugas-saya';
$route = $GLOBALS['activeMenu'] ?? input('hal', $account ? $home : 'login');
$message = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

$navigation = admin() ? [
    'Arsip dan penugasan' => [
        'arsip' => ['Arsip SK', ['arsip-sk', 'sk-detail', 'sk-baru', 'arsip-prodi', 'tugas-detail']],
        'kelas' => ['Kelas dan jadwal', ['jadwal']],
        'koreksi' => ['Koreksi arsip', ['koreksi-detail']],
    ],
    'Pelaksanaan' => [
        'pertemuan' => ['Pertemuan', ['pertemuan-detail']],
        'bukti' => ['Bukti kegiatan', ['bukti-baru', 'bukti-detail']],
    ],
    'Pelaporan' => [
        'laporan' => ['Laporan kinerja', ['laporan-detail']],
        'rekap' => ['Rekap prodi', []],
    ],
    'Administrasi' => [
        'referensi' => ['Referensi', []],
        'akun' => ['Akun', []],
    ],
] : [
    'Tugas dan SK' => [
        'tugas-saya' => ['Tugas Saya', ['tugas-detail']],
        'sk-diterima' => ['SK Diterima', []],
        'koreksi' => ['Koreksi arsip', ['koreksi-baru', 'koreksi-detail']],
    ],
    'Pelaksanaan' => [
        'pertemuan' => ['Pertemuan', ['pertemuan-detail']],
        'bukti' => ['Bukti kegiatan', ['bukti-baru', 'bukti-detail']],
    ],
    'Pelaporan' => [
        'laporan' => ['Laporan Saya', ['laporan-detail']],
        'pemeriksaan' => ['Pemeriksaan Saya', []],
        'rekap' => ['Rekap Tugas', []],
    ],
];

$menuIcons = [
    'arsip' => 'folder',
    'kelas' => 'calendar',
    'tugas-saya' => 'task',
    'sk-diterima' => 'envelope',
    'laporan' => 'report',
    'pemeriksaan' => 'review',
    'rekap' => 'chart',
];

$renderMenu = static function (string $class) use ($navigation, $menuIcons, $route): void { ?>
    <nav class="<?= e($class) ?> navigasi" aria-label="Menu utama">
        <?php foreach ($navigation as $group => $links): ?>
            <div class="nav-group">
                <p class="nav-group-label"><?= e($group) ?></p>
                <?php foreach ($links as $target => [$label, $children]): ?>
                    <?php $current = $route === $target ? 'page' : (in_array($route, $children, true) ? 'location' : ''); ?>
                    <a class="nav-link<?= $current ? ' nav-link-current' : '' ?>" href="<?= e(url($target)) ?>"<?= $current ? ' aria-current="' . e($current) . '"' : '' ?>>
                        <span class="menu-icon<?= isset($menuIcons[$target]) ? ' menu-icon-' . e($menuIcons[$target]) : '' ?>" aria-hidden="true"></span>
                        <span><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    </nav>
<?php };
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · Arsip SK Dosen</title>
    <link rel="stylesheet" href="assets/app.css?v=skarsip-logo-2">
</head>
<body class="<?= $print ? 'print-page' : ($account ? 'app-page' : 'guest-page') ?>">
<?php if ($print): ?>
    <header class="print-bar navigasi"><a class="btn" href="<?= e(url(isset($_GET['id']) ? 'laporan-detail' : 'rekap', array_intersect_key($_GET, ['id' => true, 'putaran' => true, 'jenis' => true, 'periode' => true]))) ?>">Kembali</a><p>Untuk mencetak atau menyimpan PDF, pilih Cetak dari menu peramban.</p></header>
    <main id="konten" class="print-content"><?php $body(); ?></main>
<?php elseif ($account): ?>
    <a class="skip-link" href="#konten">Lewati ke konten</a>
    <header class="topbar navigasi">
        <a class="brand" href="<?= e(url($home)) ?>"><span class="brand-crop"><img class="brand-logo" src="assets/skarsip-logo.jpeg" alt="SKarsip"></span></a>
        <div class="account-area">
            <span class="account-name"><strong title="<?= e($account['nama']) ?>"><?= e($account['nama']) ?></strong><small><?= admin() ? 'Pengelola prodi' : 'Dosen' ?></small></span>
            <form method="post" action="<?= e(url('keluar')) ?>"><?php csrf(); ?><button class="btn logout" type="submit">Keluar</button></form>
        </div>
    </header>
    <div class="app-shell">
        <div class="desktop-menu navigasi"><?php $renderMenu('sidebar'); ?></div>
        <details class="mobile-menu navigasi">
            <summary class="summary-toggle">Menu aplikasi</summary>
            <?php $renderMenu('mobile-links'); ?>
        </details>
        <main class="workspace" id="konten" tabindex="-1">
            <header class="page-heading"><h1><?= e($title) ?></h1></header>
            <?php if ($message): ?><p class="notice notice-<?= e($message[1]) ?>" role="status"><?= e($message[0]) ?></p><?php endif; ?>
            <div class="page-content"><?php $body(); ?></div>
        </main>
    </div>
<?php else: ?>
    <main class="login-shell">
        <section class="login-identity">
            <div class="brand"><span class="brand-crop"><img class="brand-logo" src="assets/skarsip-logo.jpeg" alt="SKarsip"></span></div>
            <div class="login-story">
                <h1>Kelola penugasan<br>dengan lebih mudah.</h1>
                <p>Simpan surat, temukan tugas mengajar, dan siapkan laporan kinerja dari satu ruang kerja.</p>
                <ul class="login-features">
                    <li><span aria-hidden="true">✓</span> Arsip SK terpusat dan mudah dicari</li>
                    <li><span aria-hidden="true">✓</span> Penugasan terhubung ke jadwal</li>
                    <li><span aria-hidden="true">✓</span> Laporan kinerja lebih terarah</li>
                </ul>
            </div>
        </section>
        <section class="login-card" aria-labelledby="login-title">
            <h2 id="login-title">Selamat datang</h2>
            <p class="login-form-intro">Masuk untuk melanjutkan ke akun Anda.</p>
            <?php if ($message): ?><p class="notice notice-<?= e($message[1]) ?>" role="status"><?= e($message[0]) ?></p><?php endif; ?>
            <?php $body(); ?>
        </section>
    </main>
<?php endif; ?>
</body>
</html>
