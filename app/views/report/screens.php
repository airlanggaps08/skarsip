<?php
declare(strict_types=1);

function reportStatus(string $status): string
{
    return [
        'DRAF' => 'Draf', 'DIAJUKAN' => 'Diajukan', 'DIPERIKSA' => 'Diperiksa',
        'REVISI' => 'Perlu revisi', 'DISETUJUI' => 'Disetujui', 'TERBUKA' => 'Menunggu keputusan',
        'DITANGGAPI' => 'Ditanggapi',
    ][$status] ?? $status;
}

function reportDate(?string $value): string
{
    return $value ? (new DateTimeImmutable($value))->format('d/m/Y') : 'Tidak tercatat';
}

function reportStatusView(string $status): void
{
    $class = match ($status) {
        'TERBUKA' => statusTone('DIPERIKSA'),
        'DITANGGAPI' => statusTone('SELESAI'),
        default => statusTone($status),
    };
    ?><span class="badge <?= e($class) ?>"><?= e(reportStatus($status)) ?></span><?php
}

function reportListView(
    string $route,
    array $periods,
    array $statuses,
    array $filter,
    array $rows,
    int $currentPage,
    int $pages
): void {
    $isReviewList = $route === 'pemeriksaan';
    $isOwnerList = !$isReviewList && !admin();
    $hasFilters = $filter['periode'] || $filter['status'];
    if ($isOwnerList) { ?>
        <section class="panel">
            <h2>Buat draf</h2>
            <?php if ($periods) { ?>
                <form method="post" action="<?= e(url('buat-draf')) ?>" class="filter">
                    <?php csrf(); ?>
                    <div class="field">
                        <label for="buat-draf-periode">Periode laporan</label>
                        <select name="periode" id="buat-draf-periode" required>
                            <option value="">Pilih periode</option>
                            <?php options($periods, 'id_periode', 'nama'); ?>
                        </select>
                    </div>
                    <button class="btn btn-primary">Buka draf</button>
                </form>
            <?php } else { ?>
                <p class="empty">Belum ada periode laporan.</p>
            <?php } ?>
        </section>
    <?php } ?>
    <section class="panel stack" aria-labelledby="daftar-laporan">
        <h2 id="daftar-laporan"><?= $isReviewList ? 'Daftar pemeriksaan' : 'Daftar laporan' ?></h2>
        <form method="get" action="index.php" class="filter report-filter" aria-label="Filter daftar">
            <input type="hidden" name="hal" value="<?= e($route) ?>">
            <input type="hidden" name="urut" value="<?= e($filter['urut']) ?>">
            <div class="field">
                <label for="laporan-filter-periode">Periode</label>
                <select name="periode" id="laporan-filter-periode">
                    <option value="">Semua periode</option>
                    <?php options($periods, 'id_periode', 'nama', $filter['periode']); ?>
                </select>
            </div>
            <div class="field">
                <label for="laporan-filter-status">Status</label>
                <select name="status" id="laporan-filter-status">
                    <option value="">Semua status</option>
                    <?php foreach ($statuses as $status) { ?>
                        <option value="<?= e($status) ?>" <?= $filter['status'] === $status ? 'selected' : '' ?>>
                            <?= e(reportStatus($status)) ?>
                        </option>
                    <?php } ?>
                </select>
            </div>
            <div class="actions">
                <button class="btn">Terapkan filter</button>
                <?php if ($hasFilters) { ?>
                    <a class="btn" href="<?= e(url($route, ['urut' => $filter['urut']])) ?>">Hapus filter</a>
                <?php } ?>
            </div>
        </form>
        <?php if (!$rows) { ?>
            <p class="empty"><?php
                $subject = $isReviewList ? 'pemeriksaan' : 'laporan';
                echo $hasFilters ? "Tidak ada $subject yang cocok dengan filter." : "Belum ada $subject.";
            ?></p>
        <?php } else { ?>
            <p class="table-hint">Geser tabel untuk melihat kolom lain.</p>
            <div class="table-wrap" tabindex="0" role="region" aria-labelledby="daftar-laporan">
                <table class="worklist-table">
                    <thead><tr>
                        <th scope="col"><a href="<?= e(url($route, array_replace($filter, ['urut' => 'periode']))) ?>">Periode</a></th>
                        <?php if (!$isOwnerList) { ?>
                            <th scope="col"><a href="<?= e(url($route, array_replace($filter, ['urut' => 'penyusun']))) ?>">Penyusun</a></th>
                        <?php } ?>
                        <th scope="col">Status</th>
                        <th scope="col">Putaran</th>
                        <th scope="col">Aksi</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($rows as $report) {
                        $detail = ['id' => $report['id_laporan']];
                        if ($isReviewList) {
                            $detail['putaran'] = $report['putaran'];
                        }
                        $status = $report['status_pemeriksaan'] ?? $report['status'];
                        $action = match (true) {
                            $isReviewList && $status === 'TERBUKA' => 'Periksa laporan',
                            $isOwnerList && $status === 'DRAF' => 'Buka draf',
                            $isOwnerList && $status === 'REVISI' => 'Perbaiki laporan',
                            default => 'Buka laporan',
                        };
                        $label = $action . ' ' . $report['dosen'] . ', ' . $report['periode'];
                        if (isset($detail['putaran'])) {
                            $label .= ', putaran ' . $detail['putaran'];
                        }
                        ?>
                        <tr>
                            <td><?= e($report['periode']) ?></td>
                            <?php if (!$isOwnerList) { ?><td><?= e($report['dosen']) ?></td><?php } ?>
                            <td><?php reportStatusView($status); ?></td>
                            <td><?= e(($report['putaran'] ?? $report['putaran_terkini']) ?: 'Belum ada') ?></td>
                            <td><a class="btn" href="<?= e(url('laporan-detail', $detail)) ?>" aria-label="<?= e($label) ?>"><?= e($action) ?></a></td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
            <?php if ($pages > 1) { ?>
                <nav class="actions" aria-label="Halaman laporan">
                    <?php if ($currentPage > 1) { ?>
                        <a class="btn" href="<?= e(url($route, $filter + ['page' => $currentPage - 1])) ?>">Sebelumnya</a>
                    <?php } ?>
                    <span class="muted">Halaman <?= e($currentPage) ?> dari <?= e($pages) ?></span>
                    <?php if ($currentPage < $pages) { ?>
                        <a class="btn" href="<?= e(url($route, $filter + ['page' => $currentPage + 1])) ?>">Berikutnya</a>
                    <?php } ?>
                </nav>
            <?php } ?>
        <?php } ?>
    </section>
    <?php
}

function reportHeaderView(
    array $report,
    string $role,
    array $rounds,
    int $active,
    string $guidance,
    array $sections,
    ?array $next = null
): void {
    $review = $rounds[$active] ?? [];
    $status = $review['hasil'] ?? ($role === 'reviewer' ? 'TERBUKA' : $report['status']);
    $backLabel = match ($role) {
        'reviewer' => 'Kembali ke Pemeriksaan Saya',
        'owner' => 'Kembali ke Laporan Saya',
        default => 'Kembali ke Laporan Prodi',
    };
    ?>
    <section class="panel stack">
        <div class="actions report-links navigasi">
            <a href="<?= e(url($role === 'reviewer' ? 'pemeriksaan' : 'laporan')) ?>"><?= e($backLabel) ?></a>
            <?php if ($active && $role === 'owner' && in_array($report['status'], ['DRAF', 'REVISI'], true)) { ?>
                <a href="<?= e(url('laporan-detail', ['id' => $report['id_laporan']])) ?>">Kembali ke draf</a>
            <?php } ?>
        </div>
        <div class="section-head">
            <div>
                <h2><?= e($report['periode']) ?></h2>
                <p class="muted"><?= e($report['dosen']) ?> · <?= e(reportDate($report['tgl_awal'])) ?> s.d. <?= e(reportDate($report['tgl_akhir'])) ?></p>
            </div>
            <?php reportStatusView($status); ?>
        </div>
        <?php if ($guidance !== '') { ?><p><?= e($guidance) ?></p><?php } ?>
        <?php if ($next) { ?>
            <div class="actions"><a class="btn btn-primary" href="<?= e($next[0]) ?>"><?= e($next[1]) ?></a></div>
        <?php } ?>
        <?php if ($sections) { ?>
            <nav class="actions report-links navigasi" aria-label="Bagian laporan">
                <?php foreach ($sections as $section => $label) { ?>
                    <a href="#<?= e($section) ?>"><?= e($label) ?></a>
                <?php } ?>
            </nav>
        <?php } ?>
        <?php if ($rounds && (!$active || count($rounds) > 1)) { ?>
            <nav class="actions navigasi" aria-label="Riwayat putaran">
                <?php foreach ($rounds as $history) { ?>
                    <a class="btn" <?= (int) $history['putaran'] === $active ? 'aria-current="page"' : '' ?>
                        href="<?= e(url('laporan-detail', ['id' => $report['id_laporan'], 'putaran' => $history['putaran']])) ?>">
                        Putaran <?= e($history['putaran']) ?>
                        <?php if ($history['hasil']) { ?>· <?= e(reportStatus($history['hasil'])) ?><?php } ?>
                    </a>
                <?php } ?>
            </nav>
        <?php } ?>
    </section>
    <?php
}

function reportDraftHidden(array $report, string $token): void
{
    csrf();
    ?>
    <input type="hidden" name="id" value="<?= e($report['id_laporan']) ?>">
    <input type="hidden" name="putaran" value="<?= e($report['putaran_terkini']) ?>">
    <input type="hidden" name="versi_draf" value="<?= e($token) ?>">
    <?php
}

function reportDraftView(
    array $report,
    array $rounds,
    array $tasks,
    array $evidence,
    array $notes,
    array $values,
    string $token,
    string $error
): void {
    $sections = ['penugasan' => 'Penugasan dan capaian', 'bukti-pelaksanaan' => 'Bukti pelaksanaan', 'pengajuan' => 'Pengajuan'];
    if ($notes) {
        $sections = ['jawaban-revisi' => 'Jawaban revisi'] + $sections;
    }
    $guidance = $notes
        ? 'Tanggapi setiap catatan pemeriksa sebelum mengajukan ulang.'
        : 'Pilih tugas dan isi capaiannya. Anda dapat menyimpan draf untuk dilanjutkan nanti.';
    reportHeaderView($report, 'owner', $rounds, 0, $guidance, $sections);
    $taskNames = [];
    foreach ($tasks as $task) {
        $taskNames[(int) $task['id_penugasan']] = $task['kegiatan'] . ' · ' . $task['peran'];
    }
    ?>
    <form method="post" action="<?= e(url('simpan-isi')) ?>" class="stack">
        <?php reportDraftHidden($report, $token); ?>
        <?php if ($error !== '') { ?><p role="alert" class="notice notice-error"><?= e($error) ?></p><?php } ?>
        <?php if ($notes) { ?>
            <section id="jawaban-revisi" tabindex="-1" class="panel stack">
                <h2>Jawaban revisi</h2>
                <?php foreach ($notes as $note) {
                    $key = (int) $note['id_catatan'];
                    ?>
                    <div class="field">
                        <label for="jawaban-<?= e($key) ?>"><?= e($note['bagian']) ?></label>
                        <p class="muted whitespace-pre-wrap"><?= e($note['uraian']) ?></p>
                        <textarea id="jawaban-<?= e($key) ?>" name="jawaban[<?= e($key) ?>]" maxlength="4000" rows="3"
                            placeholder="Tulis jawaban perbaikan"><?= e($values['jawaban'][$key] ?? '') ?></textarea>
                    </div>
                <?php } ?>
            </section>
        <?php } ?>
        <section id="penugasan" tabindex="-1" class="panel stack">
            <h2>Penugasan dan capaian</h2>
            <?php if (!$tasks) { ?>
                <p class="empty">Belum ada penugasan yang berlaku pada periode ini. Anda dapat menyimpan draf kosong.</p>
            <?php } ?>
            <?php foreach ($tasks as $task) {
                $key = (int) $task['id_penugasan'];
                ?>
                <div class="stack border-t border-slate-200 pt-4">
                    <label class="check">
                        <input type="checkbox" name="id_penugasan[]" value="<?= e($key) ?>"
                            <?= in_array($key, $values['tugas'], true) ? 'checked' : '' ?>>
                        <span id="nama-tugas-<?= e($key) ?>"><strong><?= e($task['kegiatan']) ?></strong> · <?= e($task['peran']) ?>
                            <span class="muted">(<?= e(reportDate($task['mulai_berlaku'])) ?><?= $task['akhir_berlaku']
                                ? ' s.d. ' . e(reportDate($task['akhir_berlaku'])) : ', tanpa tanggal akhir' ?>)</span>
                        </span>
                    </label>
                    <div class="field">
                        <label for="capaian-<?= e($key) ?>">Uraian capaian</label>
                        <textarea id="capaian-<?= e($key) ?>" name="capaian[<?= e($key) ?>]"
                            aria-describedby="nama-tugas-<?= e($key) ?>" maxlength="4000" rows="3"><?= e($values['capaian'][$key] ?? '') ?></textarea>
                    </div>
                </div>
            <?php } ?>
        </section>
        <section id="bukti-pelaksanaan" tabindex="-1" class="panel stack">
            <h2>Bukti pelaksanaan</h2>
            <?php if (!$evidence) { ?>
                <p class="empty">Belum ada bukti yang mendukung penugasan dalam periode ini.</p>
            <?php } else { ?>
                <p class="muted">Centang bukti yang mendukung tugas yang Anda pilih.</p>
                <div class="checks">
                    <?php foreach ($evidence as $item) {
                        $key = (int) $item['id_bukti'];
                        $supported = array_map(static fn (int $task): string => $taskNames[$task] ?? '', $item['tugas']);
                        ?>
                        <label class="check">
                            <input type="checkbox" name="id_bukti[]" value="<?= e($key) ?>"
                                <?= in_array($key, $values['bukti'], true) ? 'checked' : '' ?>>
                            <span><strong><?= e($item['judul']) ?></strong> · <?= e(reportDate($item['tgl_kegiatan'])) ?><br>
                                <span class="muted"><?= e(implode(', ', array_unique($supported))) ?></span></span>
                        </label>
                    <?php } ?>
                </div>
            <?php } ?>
        </section>
        <section id="pengajuan" tabindex="-1" class="panel stack aksi">
            <h2>Pengajuan</h2>
            <p class="muted">Periksa pilihan tugas, capaian, dan bukti sebelum mengirim.</p>
            <div class="actions">
                <button class="btn">Simpan draf</button>
                <button class="btn btn-primary" formaction="<?= e(url('kirim-laporan')) ?>"><?= $notes ? 'Ajukan ulang' : 'Ajukan laporan' ?></button>
            </div>
        </section>
    </form>
    <?php
}

function reportConfirmView(array $confirmation, bool $submit): void
{
    [$report, $values, $token, $removedTasks, $removedEvidence] = $confirmation;
    ?>
    <section class="panel stack">
        <?php if ($removedTasks) { ?>
            <p><?= e($removedTasks) ?> penugasan dan <?= e($removedEvidence) ?> lampiran akan dilepas dari draf.</p>
        <?php } ?>
        <?php if ($submit) { ?>
            <p>Pengajuan mengunci isi putaran ini untuk pemeriksaan.</p>
        <?php } ?>
        <form method="post" action="<?= e(url($submit ? 'kirim-laporan' : 'simpan-isi')) ?>" class="actions">
            <?php reportDraftHidden($report, $token); ?>
            <input type="hidden" name="konfirmasi" value="1">
            <?php foreach ($values['tugas'] as $task) { ?>
                <input type="hidden" name="id_penugasan[]" value="<?= e($task) ?>">
                <textarea name="capaian[<?= e($task) ?>]" hidden><?= e($values['capaian'][$task]) ?></textarea>
            <?php } ?>
            <?php foreach ($values['bukti'] as $evidence) { ?>
                <input type="hidden" name="id_bukti[]" value="<?= e($evidence) ?>">
            <?php } ?>
            <?php foreach ($values['jawaban'] as $note => $answer) { ?>
                <textarea name="jawaban[<?= e($note) ?>]" hidden><?= e($answer) ?></textarea>
            <?php } ?>
            <button class="btn btn-primary"><?= $submit ? 'Konfirmasi pengajuan' : 'Simpan perubahan' ?></button>
            <a class="btn" href="<?= e(url('laporan-detail', ['id' => $report['id_laporan']])) ?>">Batal</a>
        </form>
    </section>
    <?php
}

function reportSnapshotView(
    array $report,
    string $role,
    array $rounds,
    int $round,
    array $review,
    array $notes,
    ?array $snapshot,
    array $reviewers,
    string $error,
    int $noteSlots
): void {
    $header = $snapshot ? array_replace($report, array_intersect_key(
        $snapshot,
        array_flip(['dosen', 'periode', 'tgl_awal', 'tgl_akhir'])
    )) : $report;
    $isCurrent = $round === (int) $report['putaran_terkini'];
    $canAssign = $isCurrent && $role === 'admin' && $report['status'] === 'DIAJUKAN';
    $canDecide = $isCurrent && $role === 'reviewer' && !$review['hasil'] && $report['status'] === 'DIPERIKSA';
    $guidance = match (true) {
        !$snapshot => '',
        !$isCurrent => 'Ini salinan dari putaran sebelumnya.',
        $canDecide => 'Baca capaian dan bukti sebelum mencatat keputusan.',
        $report['status'] === 'DIAJUKAN' && $role === 'owner' => 'Pengelola akan menunjuk pemeriksa.',
        $report['status'] === 'DIPERIKSA' => 'Menunggu keputusan pemeriksa.',
        $report['status'] === 'REVISI' && $role === 'owner' => 'Buka kembali draf untuk memperbaiki laporan dan menjawab catatan.',
        $report['status'] === 'REVISI' && $role === 'admin' => 'Menunggu pengajuan ulang dari penyusun.',
        default => '',
    };
    $sections = $snapshot ? [
        'penugasan' => 'Penugasan dan capaian', 'bukti-pelaksanaan' => 'Bukti pelaksanaan', 'pemeriksaan' => 'Pemeriksaan',
    ] : [];
    $next = match (true) {
        $snapshot && $canAssign && $reviewers !== [] => ['#id-pemeriksa', 'Pilih pemeriksa'],
        $snapshot && $canDecide => ['#keputusan', 'Catat keputusan'],
        default => null,
    };
    reportHeaderView($header, $role, $rounds, $round, $guidance, $sections, $next);
    if (!$snapshot) { ?>
        <p role="alert" class="notice notice-error">Berkas salinan putaran <?= e($round) ?> tidak tersedia.</p>
        <?php return;
    }
    ?>
    <section class="panel stack">
        <div class="section-head">
            <div>
                <h2>Pengajuan putaran <?= e($round) ?></h2>
                <p class="muted">Diajukan <?= e(formatLocalTime($snapshot['diajukan_pada'])) ?></p>
            </div>
            <a class="btn<?= $isCurrent && $report['status'] === 'DISETUJUI' ? ' btn-primary' : '' ?> aksi"
                href="<?= e(url('cetak', ['id' => $report['id_laporan'], 'putaran' => $round])) ?>">Buka halaman cetak</a>
        </div>
        <?php reportSnapshotContent($snapshot); ?>
    </section>
    <section id="pemeriksaan" tabindex="-1" class="panel stack">
        <h2>Pemeriksaan</h2>
        <?php if ($error !== '') { ?><p role="alert" class="notice notice-error"><?= e($error) ?></p><?php } ?>
        <?php if ($review['pemeriksa']) { ?>
            <dl>
                <dt>Pemeriksa</dt><dd><?= e($review['pemeriksa']) ?></dd>
                <dt>Ditugaskan</dt><dd><?= e(formatLocalTime($review['ditugaskan_pada'])) ?></dd>
                <?php if ($review['hasil']) { ?>
                    <dt>Keputusan</dt><dd><?php reportStatusView($review['hasil']); ?></dd>
                    <dt>Selesai</dt><dd><?= e(formatLocalTime($review['selesai_pada'])) ?></dd>
                <?php } ?>
            </dl>
            <?php if ($review['komentar']) { ?><p class="whitespace-pre-wrap"><?= e($review['komentar']) ?></p><?php } ?>
        <?php } else { ?>
            <p class="muted">Menunggu penunjukan pemeriksa.</p>
        <?php } ?>
        <?php if ($notes) { ?>
            <h3>Catatan perbaikan</h3>
            <?php foreach ($notes as $note) { ?>
                <article class="border-t border-slate-200 pt-4">
                    <h4><?= e($note['bagian']) ?></h4>
                    <p class="whitespace-pre-wrap"><?= e($note['uraian']) ?></p>
                    <?php if ($note['jawaban']) { ?>
                        <p class="muted">Jawaban penyusun</p>
                        <p class="whitespace-pre-wrap"><?= e($note['jawaban']) ?></p>
                    <?php } ?>
                </article>
            <?php } ?>
        <?php } ?>
        <?php if ($canAssign) { ?>
            <?php if (!$reviewers) { ?>
                <p class="notice">Belum ada akun dosen aktif yang dapat memeriksa laporan ini.</p>
            <?php } else { ?>
                <form method="post" action="<?= e(url('tunjuk-pemeriksa')) ?>" class="filter aksi">
                    <?php reportRoundHidden($report, $round); ?>
                    <div class="field">
                        <label for="id-pemeriksa">Dosen pemeriksa</label>
                        <select name="id_pemeriksa" id="id-pemeriksa" required>
                            <option value="">Pilih pemeriksa</option>
                            <?php options($reviewers, 'id_dosen', 'nama', input('id_pemeriksa')); ?>
                        </select>
                    </div>
                    <button class="btn btn-primary">Tunjuk pemeriksa</button>
                </form>
            <?php } ?>
        <?php } ?>
        <?php if ($canDecide) {
            reportDecisionView($report, $round, $noteSlots);
        } ?>
    </section>
    <?php
}

function reportRoundHidden(array $report, int $round): void
{
    csrf();
    ?>
    <input type="hidden" name="id" value="<?= e($report['id_laporan']) ?>">
    <input type="hidden" name="putaran" value="<?= e($round) ?>">
    <?php
}

function reportReviewValue(string $field, int $index): string
{
    $fields = $_POST[$field] ?? [];
    $value = is_array($fields) ? ($fields[$index] ?? '') : '';
    return is_string($value) ? $value : '';
}

function reportDecisionView(array $report, int $round, int $noteSlots): void
{
    ?>
    <form id="keputusan" tabindex="-1" method="post" action="<?= e(url('putuskan')) ?>" class="stack aksi">
        <?php reportRoundHidden($report, $round); ?>
        <input type="hidden" name="jumlah_catatan" value="<?= e($noteSlots) ?>">
        <h3>Keputusan putaran <?= e($round) ?></h3>
        <div class="form-grid">
            <div class="field">
                <label for="hasil-pemeriksaan">Keputusan</label>
                <select name="hasil" id="hasil-pemeriksaan" required>
                    <option value="">Pilih keputusan</option>
                    <option value="DISETUJUI" <?= input('hasil') === 'DISETUJUI' ? 'selected' : '' ?>>Setujui laporan</option>
                    <option value="REVISI" <?= input('hasil') === 'REVISI' ? 'selected' : '' ?>>Minta revisi</option>
                </select>
            </div>
            <div class="field">
                <label for="komentar-pemeriksaan">Komentar umum <span class="muted">(opsional)</span></label>
                <textarea id="komentar-pemeriksaan" name="komentar" maxlength="4000" rows="2"><?= e(input('komentar')) ?></textarea>
            </div>
        </div>
        <fieldset class="stack">
            <legend>Catatan perbaikan</legend>
            <p class="muted">Isi setidaknya satu catatan jika meminta revisi.</p>
            <?php for ($i = 1; $i <= $noteSlots; $i++) { ?>
                <div class="form-grid">
                    <div class="field">
                        <label for="bagian-pemeriksaan-<?= e($i) ?>">Bagian<?= $noteSlots > 1 ? ' ' . e($i) : '' ?></label>
                        <input id="bagian-pemeriksaan-<?= e($i) ?>" name="bagian[<?= e($i) ?>]" maxlength="200"
                            value="<?= e(reportReviewValue('bagian', $i)) ?>">
                    </div>
                    <div class="field">
                        <label for="uraian-pemeriksaan-<?= e($i) ?>">Uraian<?= $noteSlots > 1 ? ' ' . e($i) : '' ?></label>
                        <textarea id="uraian-pemeriksaan-<?= e($i) ?>" name="uraian[<?= e($i) ?>]" maxlength="4000" rows="2"><?= e(reportReviewValue('uraian', $i)) ?></textarea>
                    </div>
                </div>
            <?php } ?>
        </fieldset>
        <div class="actions">
            <?php if ($noteSlots < 100) { ?>
                <button class="btn" name="tambah_catatan" value="1" formnovalidate>Tambah kolom catatan</button>
            <?php } ?>
            <button class="btn btn-primary">Tinjau keputusan</button>
        </div>
    </form>
    <?php
}

function reportDecisionConfirmView(array $report, int $round, string $decision, string $comment, array $notes): void
{
    $back = ['id' => $report['id_laporan'], 'putaran' => $round];
    ?>
    <section class="panel stack">
        <p>Putaran <?= e($round) ?> · <?= e($report['dosen']) ?> · <?= e($report['periode']) ?></p>
        <?php reportStatusView($decision); ?>
        <?php if ($comment) { ?><p class="whitespace-pre-wrap"><?= e($comment) ?></p><?php } ?>
        <?php foreach ($notes as [$section, $description]) { ?>
            <article>
                <h3><?= e($section) ?></h3>
                <p class="whitespace-pre-wrap"><?= e($description) ?></p>
            </article>
        <?php } ?>
        <form method="post" action="<?= e(url('putuskan')) ?>" class="actions">
            <?php reportRoundHidden($report, $round); ?>
            <input type="hidden" name="konfirmasi" value="1">
            <input type="hidden" name="jumlah_catatan" value="<?= e(count($notes)) ?>">
            <input type="hidden" name="hasil" value="<?= e($decision) ?>">
            <textarea name="komentar" hidden><?= e($comment) ?></textarea>
            <?php foreach ($notes as $index => [$section, $description]) { ?>
                <input type="hidden" name="bagian[<?= e($index + 1) ?>]" value="<?= e($section) ?>">
                <textarea name="uraian[<?= e($index + 1) ?>]" hidden><?= e($description) ?></textarea>
            <?php } ?>
            <button class="btn btn-primary">Konfirmasi keputusan</button>
            <a class="btn" href="<?= e(url('laporan-detail', $back)) ?>">Batal</a>
        </form>
    </section>
    <?php
}

function reportSnapshotContent(array $snapshot, bool $print = false): void
{
    ?>
    <section id="penugasan"<?= $print ? '' : ' tabindex="-1"' ?> class="stack">
        <h3>Penugasan dan capaian</h3>
        <?php foreach ($snapshot['tugas'] as $task) { ?>
            <article class="border-t border-slate-200 pt-4 space-y-2">
                <h4><?= e($task['kegiatan']) ?> · <?= e($task['peran']) ?></h4>
                <p class="muted"><?= e(reportDate($task['mulai_berlaku'])) ?><?= $task['akhir_berlaku']
                    ? ' s.d. ' . e(reportDate($task['akhir_berlaku'])) : ', tanpa tanggal akhir' ?></p>
                <p class="whitespace-pre-wrap"><?= e($task['uraian_capaian']) ?></p>
                <ul class="space-y-2">
                    <?php foreach ($task['sk'] as $source) { ?>
                        <li>
                            <strong><?= e($source['nomor_sk']) ?></strong> · <?= e($source['perihal']) ?> (versi <?= e($source['no_versi']) ?>)
                            <span class="muted"><?= e($source['nama_asli']) ?></span>
                            <?php if (!$print) { ?>
                                <form method="post" action="<?= e(url('buka-sk')) ?>" class="aksi inline">
                                    <?php csrf(); ?>
                                    <input type="hidden" name="id" value="<?= e($source['id_versi']) ?>">
                                    <button class="btn" aria-label="<?= e('Buka SK ' . $source['nomor_sk'] . ', versi ' . $source['no_versi']) ?>">Buka SK</button>
                                </form>
                            <?php } ?>
                        </li>
                    <?php } ?>
                </ul>
            </article>
        <?php } ?>
    </section>
    <section id="bukti-pelaksanaan"<?= $print ? '' : ' tabindex="-1"' ?> class="stack">
        <h3>Bukti pelaksanaan</h3>
        <?php if (!$snapshot['bukti']) { ?>
            <p class="muted">Tidak ada bukti yang dilampirkan pada putaran ini.</p>
        <?php } else { ?>
            <ul class="space-y-2">
                <?php foreach ($snapshot['bukti'] as $item) { ?>
                    <li>
                        <strong><?= e($item['judul']) ?></strong> · <?= e(reportDate($item['tgl_kegiatan'])) ?>
                        <span class="muted"><?= e($item['nama_asli']) ?></span>
                        <?php if (!$print) { ?>
                            <a class="btn aksi" href="<?= e(url('berkas-bukti', ['id' => $item['id_bukti']])) ?>"
                                aria-label="<?= e('Buka bukti ' . $item['judul']) ?>">Buka bukti</a>
                        <?php } ?>
                    </li>
                <?php } ?>
            </ul>
        <?php } ?>
    </section>
    <?php
}

function reportPrintView(int $round, array $review, ?array $snapshot): void
{
    ?>
    <h1>Laporan Kinerja</h1>
    <?php if (!$snapshot) { ?>
        <p role="alert" class="notice">Berkas salinan putaran <?= e($round) ?> tidak tersedia.</p>
        <?php return;
    } ?>
    <article class="panel stack">
        <div>
            <h2><?= e($snapshot['periode']) ?></h2>
            <p><?= e(reportDate($snapshot['tgl_awal'])) ?>–<?= e(reportDate($snapshot['tgl_akhir'])) ?></p>
        </div>
        <dl>
            <dt>Penyusun</dt><dd><?= e($snapshot['dosen']) ?></dd>
            <dt>Putaran</dt><dd><?= e($round) ?></dd>
            <dt>Diajukan</dt><dd><?= e(formatLocalTime($snapshot['diajukan_pada'])) ?></dd>
            <?php if ($review['hasil']) { ?>
                <dt>Keputusan</dt><dd><?= e(reportStatus($review['hasil'])) ?> · <?= e(formatLocalTime($review['selesai_pada'])) ?></dd>
            <?php } ?>
            <dt>Tanggal cetak</dt><dd><?= e(date('d/m/Y')) ?> WIB</dd>
        </dl>
        <?php reportSnapshotContent($snapshot, true); ?>
    </article>
    <?php
}

function reportAnalyticsTitle(string $kind): string
{
    return [
        'R1' => 'Penugasan dan SK per dosen',
        'R2' => 'SK menurut unit penerbit dan jenis',
        'R3' => 'Realisasi mengajar per kelas',
    ][$kind];
}

function reportArchiveOverviewView(array $overview): void
{ ?>
    <dl class="recap-metrics" aria-label="Ringkasan periode">
        <div><dt>Total SK</dt><dd><?= e($overview['total_sk']) ?></dd></div>
        <div><dt>Jumlah penugasan</dt><dd><?= e($overview['jumlah_tugas']) ?></dd></div>
        <div><dt>Pertemuan selesai</dt><dd><?= e($overview['pertemuan_selesai']) ?></dd></div>
    </dl>
    <?php if (!$overview['jenis_sk']): ?>
        <p class="empty">Belum ada SK yang ditetapkan pada periode ini.</p>
    <?php else: $scale = $overview['jenis_sk'][0]['jumlah_sk']; ?>
        <figure class="recap-chart" aria-labelledby="jumlah-sk-per-jenis">
            <figcaption id="jumlah-sk-per-jenis">Jumlah SK per jenis</figcaption>
            <p class="muted">Skala 0–<?= e($scale) ?> SK</p>
            <dl class="recap-chart-rows">
                <?php foreach ($overview['jenis_sk'] as $item): ?>
                    <div class="recap-chart-row">
                        <dt><?= e($item['jenis']) ?></dt>
                        <dd>
                            <meter min="0" max="<?= e($scale) ?>" value="<?= e($item['jumlah_sk']) ?>" aria-hidden="true"></meter>
                            <strong><?= e($item['jumlah_sk']) ?></strong>
                        </dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </figure>
    <?php endif;
}

function reportAnalyticsView(string $kind, array $periods, ?array $period, array $rows, bool $print, ?array $overview = null): void
{
    $filter = ['jenis' => $kind, 'periode' => $period['id_periode'] ?? ''];
    if (!$print) {
        ?>
        <section class="panel stack">
            <?php if (admin()) { ?>
                <nav class="actions" aria-label="Jenis rekap">
                    <?php foreach (['R1' => 'Tugas dan SK', 'R2' => 'SK per unit dan jenis', 'R3' => 'Realisasi mengajar'] as $key => $label) {
                        $next = ['jenis' => $key];
                        if ($period && ($key !== 'R3' || $period['jenis_periode'] === 'SEMESTER')) {
                            $next['periode'] = $period['id_periode'];
                        }
                        ?>
                        <a class="btn<?= $kind === $key ? ' btn-primary' : '' ?>"
                            <?= $kind === $key ? 'aria-current="page"' : '' ?> href="<?= e(url('rekap', $next)) ?>">
                            <?= e($label) ?>
                        </a>
                    <?php } ?>
                </nav>
            <?php } ?>
            <form method="get" action="index.php" class="filter report-filter" aria-label="Filter periode rekap">
                <input type="hidden" name="hal" value="rekap">
                <input type="hidden" name="jenis" value="<?= e($kind) ?>">
                <div class="field">
                    <label for="rekap-periode"><?= $kind === 'R3' ? 'Semester' : 'Periode' ?></label>
                    <select id="rekap-periode" name="periode">
                        <option value="">Periode terbaru</option>
                        <?php options($periods, 'id_periode', 'nama', $period['id_periode'] ?? ''); ?>
                    </select>
                </div>
                <button class="btn">Terapkan periode</button>
            </form>
        </section>
    <?php } else { ?>
        <h1><?= e(reportAnalyticsTitle($kind)) ?></h1>
    <?php } ?>
    <section class="panel stack">
        <div class="section-head">
            <div>
                <h2><?= e($print ? ($period['nama'] ?? 'Periode belum tersedia') : reportAnalyticsTitle($kind)) ?></h2>
                <?php if ($period) { ?>
                    <p class="muted"><?= $print ? '' : e($period['nama']) . ' · ' ?><?= e(reportDate($period['tgl_awal'])) ?>–<?= e(reportDate($period['tgl_akhir'])) ?></p>
                <?php } ?>
                <?php if ($print) { ?><p>Tanggal cetak <?= e(date('d/m/Y')) ?> WIB</p><?php } ?>
            </div>
            <?php if (!$print && $period) { ?>
                <a class="btn aksi" href="<?= e(url('cetak', $filter)) ?>">Buka halaman cetak</a>
            <?php } ?>
        </div>
        <?php
        if ($overview !== null) {
            reportArchiveOverviewView($overview);
        }
        $fields = match ($kind) {
            'R1' => ['nama' => 'Dosen', 'jumlah_tugas' => 'Jumlah tugas', 'jumlah_sk' => 'Jumlah SK'],
            'R2' => ['unit_penerbit' => 'Unit penerbit', 'jenis' => 'Jenis SK', 'jumlah_sk' => 'Jumlah SK'],
            'R3' => ['mata_kuliah' => 'Mata kuliah', 'nama_kelas' => 'Kelas', 'kelompok' => 'Kelompok',
                'slot_mingguan' => 'Slot mingguan', 'pertemuan_selesai' => 'Pertemuan selesai'],
        };
        if (!$rows) { ?>
            <?php if ($overview === null): ?><p class="empty">Tidak ada data rekap pada periode ini.</p><?php endif; ?>
        <?php } else { ?>
            <?php if ($overview !== null): ?><h3>Rincian per unit penerbit</h3><?php endif; ?>
            <p class="table-hint">Geser tabel untuk melihat kolom lain.</p>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Hasil rekap">
                <table>
                    <thead><tr>
                        <?php foreach ($fields as $label) { ?><th scope="col" class="whitespace-nowrap"><?= e($label) ?></th><?php } ?>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($rows as $item) { ?>
                        <tr>
                            <?php foreach ($fields as $key => $label) { ?><td><?= e($item[$key]) ?></td><?php } ?>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } ?>
    </section>
    <?php
}
