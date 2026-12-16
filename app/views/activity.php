<?php

declare(strict_types=1);

function activityNotice(string $error): void
{
    if ($error !== ''): ?><p class="notice notice-error" role="alert"><?= e($error) ?></p><?php endif;
}

function activityPagination(string $route, array $params, int $page, int $last): void
{
    if ($last <= 1) {
        return;
    } ?>
    <nav class="pagination" aria-label="Halaman hasil">
        <?php if ($page > 1): ?><a class="btn" href="<?= e(url($route, $params + ['halaman' => $page - 1])) ?>">Sebelumnya</a><?php endif; ?>
        <span class="muted">Halaman <?= $page ?> dari <?= $last ?></span>
        <?php if ($page < $last): ?><a class="btn" href="<?= e(url($route, $params + ['halaman' => $page + 1])) ?>">Berikutnya</a><?php endif; ?>
    </nav>
<?php }

function slotTime(array $slot): string
{
    $days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
    return $days[$slot['hari'] - 1] . ', ' . substr($slot['jam_mulai'], 0, 5) . '–' . substr($slot['jam_selesai'], 0, 5);
}

function selectedActivity(string $name, mixed $initial = null): array
{
    return post() ? array_map('strval', array_filter((array) ($_POST[$name] ?? []), 'is_scalar')) : ($initial === null ? [] : [(string) $initial]);
}

function activityChecklist(array $items, string $idKey, string $name, string $legend, array $selected): void
{ ?>
    <fieldset>
        <legend><?= e($legend) ?></legend>
        <?php if (!$items): ?><p class="muted">Belum ada pilihan yang tersedia.</p><?php endif; ?>
        <div class="checks">
            <?php foreach ($items as $item): ?>
                <label class="check"><input type="checkbox" name="<?= e($name) ?>[]" value="<?= e($item[$idKey]) ?>" <?= in_array((string) $item[$idKey], $selected, true) ? 'checked' : '' ?>><?= e($item['label']) ?></label>
            <?php endforeach; ?>
        </div>
    </fieldset>
<?php }

function meetingSlotsView(array $slots, int $page, int $last): void
{ ?>
    <section class="panel">
        <h2>Slot mengajar</h2>
        <?php if (!$slots): ?>
            <p class="empty">Belum ada slot mengajar.</p>
        <?php else: ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Tabel slot mengajar">
                <table>
                    <thead><tr><th scope="col">Mata kuliah</th><th scope="col">Kelas</th><th scope="col">Semester</th><th scope="col">Jadwal</th><th scope="col">Riwayat</th></tr></thead>
                    <tbody>
                    <?php foreach ($slots as $slot): ?>
                        <tr>
                            <td><?= e($slot['mata_kuliah']) ?></td><td><?= e($slot['nama_kelas'] . ' · ' . $slot['kelompok']) ?></td>
                            <td><?= e($slot['semester']) ?></td><td><?= e(slotTime($slot)) ?></td>
                            <td><a class="btn" href="<?= e(url('pertemuan', ['id_jadwal' => $slot['id_jadwal']])) ?>">Lihat pertemuan</a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php activityPagination('pertemuan', [], $page, $last); ?>
    </section>
<?php }

function meetingHistoryView(array $slot, string $date, array $actors, ?array $existing, array $meetings, int $page, int $last, string $error): void
{
    $id = (int) $slot['id_jadwal'];
    $dosen = (int) (user()['id_dosen'] ?? 0);
    $own = array_filter($actors, static fn (array $person): bool => (int) $person['id_dosen'] === $dosen);
    foreach ($actors as &$actor) {
        $actor['label'] = $actor['nama'] . ' · ' . $actor['peran'];
    }
    unset($actor);
    ?>
    <div class="actions"><a class="btn btn-quiet" href="<?= e(url('pertemuan')) ?>">Kembali ke semua slot</a></div>
    <section class="record-heading">
        <dl class="record-meta">
            <div><dt>Kelas</dt><dd><?= e($slot['nama_kelas'] . ' · ' . $slot['kelompok']) ?></dd></div>
            <div><dt>Semester</dt><dd><?= e($slot['semester']) ?></dd></div>
            <div><dt>Jadwal</dt><dd><?= e(slotTime($slot)) ?></dd></div>
        </dl>
        <div class="actions report-links"><a href="#riwayat-pertemuan">Lihat riwayat pertemuan</a></div>
    </section>
    <?php if (!admin()): ?>
        <section class="panel" id="catat-pertemuan" tabindex="-1">
            <h2>Catat pertemuan</h2>
            <?php activityNotice($error); ?>
            <form class="filter" method="get" action="index.php#catat-pertemuan">
                <input type="hidden" name="hal" value="pertemuan"><input type="hidden" name="id_jadwal" value="<?= $id ?>">
                <label class="field">Tanggal aktual <input aria-describedby="tanggal-pertemuan-bantuan" type="date" name="tgl_aktual" value="<?= e($date) ?>" min="<?= e($slot['tgl_awal']) ?>" max="<?= e($slot['tgl_akhir']) ?>" required></label>
                <button class="btn<?= $date ? '' : ' btn-primary' ?>" type="submit">Cek tanggal</button>
            </form>
            <p id="tanggal-pertemuan-bantuan" class="help">Cek tanggal untuk melihat siapa yang bisa dicatat sebagai pelaksana.</p>
            <?php if ($existing): ?>
                <p class="notice notice-info">Pertemuan pada tanggal ini sudah tercatat. <a href="<?= e(url('pertemuan-detail', ['id' => $existing['id_pertemuan']])) ?>">Buka pertemuan</a>.</p>
            <?php elseif ($own): ?>
                <form class="stack" method="post" action="<?= e(url('catat-pertemuan')) ?>">
                    <?php csrf(); ?>
                    <input type="hidden" name="id_jadwal" value="<?= $id ?>"><input type="hidden" name="tgl_aktual" value="<?= e($date) ?>">
                    <label class="field">Topik pertemuan <input name="topik" value="<?= e(input('topik')) ?>" maxlength="200" required></label>
                    <?php activityChecklist($actors, 'id_penugasan', 'pelaksana', 'Pelaksana yang hadir', selectedActivity('pelaksana', reset($own)['id_penugasan'])); ?>
                    <div class="actions"><button class="btn btn-primary" type="submit">Catat pertemuan</button></div>
                </form>
            <?php elseif ($date && !$error): ?>
                <p class="muted">Tidak ada penugasan Anda yang berlaku pada tanggal ini.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <section class="panel" id="riwayat-pertemuan" tabindex="-1">
        <h2>Riwayat pertemuan</h2>
        <?php if (!$meetings): ?><p class="empty">Belum ada pertemuan yang tercatat.</p><?php else: ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Tabel pertemuan">
                <table>
                    <thead><tr><th scope="col">Tanggal aktual</th><th scope="col">Topik</th><th scope="col">Pelaksana</th><th scope="col">Status</th><th scope="col">Detail</th></tr></thead>
                    <tbody>
                    <?php foreach ($meetings as $meeting): ?>
                        <tr><td><?= e($meeting['tgl_aktual']) ?></td><td><?= e($meeting['topik']) ?></td><td><?= e($meeting['jumlah_pelaksana']) ?> dosen</td>
                            <td><span class="badge <?= e(statusTone($meeting['status_pelaksanaan'])) ?>"><?= e($meeting['status_pelaksanaan']) ?></span></td>
                            <td><a class="btn" href="<?= e(url('pertemuan-detail', ['id' => $meeting['id_pertemuan']])) ?>">Detail</a></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php activityPagination('pertemuan', ['id_jadwal' => $id, 'tgl_aktual' => $date], $page, $last); ?>
    </section>
<?php }

function meetingDetailView(array $meeting, array $slot, array $people, bool $mayClose): void
{ ?>
    <div class="actions"><a class="btn btn-quiet" href="<?= e(url('pertemuan', ['id_jadwal' => $slot['id_jadwal']])) ?>#riwayat-pertemuan">Kembali ke riwayat</a></div>
    <section class="panel">
        <dl>
            <dt>Mata kuliah</dt><dd><?= e($slot['mata_kuliah'] . ' · ' . $slot['nama_kelas']) ?></dd>
            <dt>Tanggal aktual</dt><dd><?= e($meeting['tgl_aktual']) ?></dd>
            <dt>Topik</dt><dd><?= e($meeting['topik']) ?></dd>
            <dt>Status</dt><dd><span class="badge <?= e(statusTone($meeting['status_pelaksanaan'])) ?>"><?= e($meeting['status_pelaksanaan']) ?></span></dd>
        </dl>
        <h2>Pelaksana tercatat</h2>
        <ul class="list-disc pl-5">
            <?php foreach ($people as $person): ?><li><?= e($person['nama'] . ' · ' . $person['peran']) ?></li><?php endforeach; ?>
        </ul>
        <?php if ($mayClose && $meeting['status_pelaksanaan'] === 'BERLANGSUNG'): ?>
            <form class="actions" method="post" action="<?= e(url('tutup-pertemuan')) ?>">
                <?php csrf(); ?><input type="hidden" name="id" value="<?= e($meeting['id_pertemuan']) ?>">
                <button class="btn btn-primary" type="submit">Tandai selesai</button>
            </form>
        <?php endif; ?>
    </section>
<?php }

function evidenceListView(array $items, string $search, int $task, int $page, int $last): void
{ ?>
    <?php if (!admin() || $task): ?><div class="heading-actions">
        <?php if (!admin()): ?><a class="btn btn-primary" href="<?= e(url('bukti-baru', $task ? ['id_penugasan' => $task] : [])) ?>">Tambah bukti</a><?php endif; ?>
        <?php if ($task): ?><a class="btn btn-quiet" href="<?= e(url('tugas-detail', ['id' => $task])) ?>">Kembali ke penugasan</a><?php endif; ?>
    </div><?php endif; ?>
    <section class="panel">
        <form class="filter" method="get" action="index.php">
            <input type="hidden" name="hal" value="bukti">
            <?php if ($task): ?><input type="hidden" name="id_penugasan" value="<?= $task ?>"><?php endif; ?>
            <label class="field">Cari judul bukti <input type="search" name="q" maxlength="100" value="<?= e($search) ?>"></label>
            <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><a class="btn" href="<?= e(url('bukti')) ?>">Reset</a></div>
        </form>
    </section>
    <section class="panel">
        <h2>Daftar bukti</h2>
        <?php if (!$items): ?><p class="empty">Belum ada bukti yang cocok.</p><?php else: ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Tabel bukti">
                <table>
                    <thead><tr><th scope="col">Judul</th><th scope="col">Tanggal kegiatan</th><th scope="col">Pengunggah</th><th scope="col">Detail</th></tr></thead>
                    <tbody><?php foreach ($items as $item): ?>
                        <tr><td><?= e($item['judul']) ?></td><td><?= e($item['tgl_kegiatan']) ?></td><td><?= e($item['pengunggah']) ?></td>
                            <td><a class="btn" href="<?= e(url('bukti-detail', ['id' => $item['id_bukti']])) ?>">Detail</a></td></tr>
                    <?php endforeach; ?></tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php activityPagination('bukti', ['q' => $search] + ($task ? ['id_penugasan' => $task] : []), $page, $last); ?>
    </section>
<?php }

function evidenceNewView(array $tasks, string $error): void
{
    $selectedTask = positiveId(input('id_penugasan'));
    $fromTask = $selectedTask && in_array($selectedTask, array_map('intval', array_column($tasks, 'id_penugasan')), true);
    ?>
    <section class="panel">
        <?php activityNotice($error); ?>
        <form class="stack" method="post" action="<?= e(url('unggah-bukti')) ?>" enctype="multipart/form-data">
            <?php csrf(); once('bukti-baru', false); ?>
            <?php if ($fromTask): ?><input type="hidden" name="id_penugasan" value="<?= $selectedTask ?>"><?php endif; ?>
            <div class="form-grid">
                <label class="field">Judul bukti <input name="judul" value="<?= e(input('judul')) ?>" maxlength="200" required></label>
                <label class="field">Tanggal kegiatan <input type="date" name="tgl_kegiatan" value="<?= e(input('tgl_kegiatan')) ?>" required></label>
                <label class="field field-wide">Berkas <input type="file" name="berkas" accept="application/pdf,image/jpeg,image/png" required aria-describedby="bukti-help">
                    <span id="bukti-help" class="help">PDF, JPEG, atau PNG. Maksimal 5 MiB.</span>
                </label>
            </div>
            <?php activityChecklist($tasks, 'id_penugasan', 'penugasan', 'Penugasan yang didukung', selectedActivity('penugasan', $fromTask ? $selectedTask : null)); ?>
            <?php if (!$tasks): ?><p class="help">Bukti perlu dikaitkan dengan penugasan Anda. <a href="<?= e(url('tugas-saya')) ?>">Lihat Tugas Saya</a>.</p><?php endif; ?>
            <div class="actions"><button class="btn btn-primary" type="submit" <?= $tasks ? '' : 'disabled' ?>>Simpan bukti</button><a class="btn" href="<?= e(url('bukti', $fromTask ? ['id_penugasan' => $selectedTask] : [])) ?>">Batal</a></div>
        </form>
    </section>
<?php }

function evidenceDetailView(array $item, array $links, array $candidates, string $error): void
{ ?>
    <div class="actions"><a class="btn btn-quiet" href="<?= e(url('bukti')) ?>">Kembali ke daftar bukti</a></div>
    <section class="record-heading">
        <div class="section-head"><h2><?= e($item['judul']) ?></h2><a class="btn btn-primary" href="<?= e(url('berkas-bukti', ['id' => $item['id_bukti']])) ?>">Buka berkas</a></div>
        <dl class="record-meta"><div><dt>Tanggal kegiatan</dt><dd><?= e($item['tgl_kegiatan']) ?></dd></div>
            <div><dt>Pengunggah</dt><dd><?= e($item['pengunggah']) ?></dd></div>
            <div><dt>Nama berkas</dt><dd><?= e($item['nama_asli']) ?></dd></div></dl>
        <?php if ($links): ?>
            <h3>Penugasan tertaut</h3>
            <ul class="list-disc pl-5"><?php foreach ($links as $task): ?><li><a href="<?= e(url('tugas-detail', ['id' => $task['id_penugasan']])) ?>"><?= e($task['dosen'] . ' · ' . $task['kegiatan']) ?></a></li><?php endforeach; ?></ul>
        <?php endif; ?>
    </section>
    <?php if (admin()): ?>
        <section class="panel">
            <h2>Tautkan bukti bersama</h2>
            <?php activityNotice($error); ?>
            <?php if ($candidates): ?>
                <form class="stack" method="post" action="<?= e(url('tautkan-bukti')) ?>">
                    <?php csrf(); ?><input type="hidden" name="id" value="<?= e($item['id_bukti']) ?>">
                    <?php activityChecklist($candidates, 'id_penugasan', 'penugasan', 'Tugas dari kegiatan yang sama', selectedActivity('penugasan')); ?>
                    <div class="actions"><button class="btn btn-primary" type="submit">Tautkan bukti</button></div>
                </form>
            <?php else: ?><p class="muted">Tidak ada penugasan tambahan pada kegiatan yang sama.</p><?php endif; ?>
        </section>
    <?php endif; ?>
<?php }

function correctionListView(array $items, string $status, int $page, int $last): void
{ ?>
    <?php if (!admin()): ?><div class="actions"><a class="btn btn-primary" href="<?= e(url('koreksi-baru')) ?>">Ajukan koreksi</a></div><?php endif; ?>
    <section class="panel">
        <form class="filter" method="get" action="index.php">
            <input type="hidden" name="hal" value="koreksi">
            <label class="field">Status <select name="status"><option value="">Semua status</option>
                <?php foreach (['DIAJUKAN', 'DIPROSES', 'SELESAI', 'DITOLAK'] as $option): ?><option <?= $option === $status ? 'selected' : '' ?>><?= e($option) ?></option><?php endforeach; ?>
            </select></label>
            <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><a class="btn" href="<?= e(url('koreksi')) ?>">Reset</a></div>
        </form>
    </section>
    <section class="panel">
        <h2><?= admin() ? 'Antrean koreksi' : 'Riwayat koreksi Anda' ?></h2>
        <?php if (!$items): ?><p class="empty">Belum ada koreksi pada status ini.</p><?php else: ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Tabel koreksi">
                <table>
                    <thead><tr><th scope="col">Surat</th><?php if (admin()): ?><th scope="col">Pengaju</th><?php endif; ?><th scope="col">Diajukan</th><th scope="col">Status</th><th scope="col">Detail</th></tr></thead>
                    <tbody><?php foreach ($items as $item): ?>
                        <tr><td><?= e($item['nomor_sk'] . ' · v' . $item['no_versi']) ?></td><?php if (admin()): ?><td><?= e($item['nama']) ?></td><?php endif; ?>
                            <td><?= e(formatLocalTime($item['diajukan_pada'])) ?></td><td><span class="badge <?= e(statusTone($item['status'])) ?>"><?= e($item['status']) ?></span></td>
                            <td><a class="btn" href="<?= e(url('koreksi-detail', ['id' => $item['id_koreksi']])) ?>">Detail</a></td></tr>
                    <?php endforeach; ?></tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php activityPagination('koreksi', ['status' => $status], $page, $last); ?>
    </section>
<?php }

function correctionNewView(?array $version, array $tasks, array $versions, string $error): void
{ ?>
    <section class="panel">
        <?php activityNotice($error); ?>
        <?php if (!$version): ?>
            <?php if ($versions): ?>
                <form class="stack" method="get" action="index.php">
                    <input type="hidden" name="hal" value="koreksi-baru">
                    <label class="field">Versi SK <select name="id_versi" required><option value="">Pilih versi yang akan dikoreksi</option><?php options($versions, 'id_versi', 'label'); ?></select></label>
                    <div class="actions"><button class="btn btn-primary" type="submit">Lanjutkan</button><a class="btn" href="<?= e(url('koreksi')) ?>">Batal</a></div>
                </form>
            <?php else: ?><p class="empty">Belum ada versi SK yang dapat dipilih.</p><?php endif; ?>
        <?php else: ?>
            <h2><?= e($version['nomor_sk'] . ' · v' . $version['no_versi']) ?></h2>
            <p><?= e($version['perihal']) ?></p>
            <form class="stack" method="post" action="<?= e(url('ajukan-koreksi')) ?>">
                <?php csrf(); once('koreksi-' . $version['id_versi'], false); ?>
                <input type="hidden" name="id_versi" value="<?= e($version['id_versi']) ?>">
                <label class="field">Uraian koreksi <textarea name="uraian" maxlength="4000" required><?= e(input('uraian')) ?></textarea></label>
                <?php if ($tasks): ?>
                    <fieldset class="stack">
                        <legend>Rincian penugasan (opsional)</legend>
                        <?php $selected = selectedActivity('penugasan'); foreach ($tasks as $task): $id = $task['id_penugasan']; ?>
                            <div class="record">
                                <label class="check"><input type="checkbox" name="penugasan[]" value="<?= e($id) ?>" <?= in_array((string) $id, $selected, true) ? 'checked' : '' ?>><?= e($task['label']) ?></label>
                                <label class="field">Perubahan untuk tugas ini (opsional)<input name="perubahan[<?= e($id) ?>]" maxlength="4000" value="<?= e(is_string($_POST['perubahan'][$id] ?? null) ? $_POST['perubahan'][$id] : '') ?>"></label>
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>
                <div class="actions"><button class="btn btn-primary" type="submit">Kirim koreksi</button><a class="btn" href="<?= e(url('koreksi')) ?>">Batal</a></div>
            </form>
        <?php endif; ?>
    </section>
<?php }

function correctionDetailView(array $item, array $tasks, array $answers, string $error): void
{
    $id = $item['id_koreksi']; ?>
    <div class="actions"><a class="btn" href="<?= e(url('koreksi')) ?>">Kembali ke daftar koreksi</a>
        <?php if (skAccess((int) $item['id_versi'])): ?>
            <form method="post" action="<?= e(url('buka-sk')) ?>"><?php csrf(); ?><input type="hidden" name="id_versi" value="<?= e($item['id_versi']) ?>"><button class="btn" type="submit">Buka SK</button></form>
        <?php endif; ?>
    </div>
    <section class="panel">
        <h2><?= e($item['nomor_sk'] . ' · v' . $item['no_versi']) ?></h2>
        <dl><dt>Perihal</dt><dd><?= e($item['perihal']) ?></dd><dt>Pengaju</dt><dd><?= e($item['nama']) ?></dd>
            <dt>Diajukan</dt><dd><?= e(formatLocalTime($item['diajukan_pada'])) ?></dd>
            <dt>Status</dt><dd><span class="badge <?= e(statusTone($item['status'])) ?>"><?= e($item['status']) ?></span></dd>
            <dt>Uraian koreksi</dt><dd class="preserve"><?= e($item['uraian']) ?></dd>
            <?php if ($item['alasan_akhir']): ?><dt>Alasan keputusan</dt><dd class="preserve"><?= e($item['alasan_akhir']) ?></dd><?php endif; ?>
        </dl>
        <?php foreach ($tasks as $task): ?>
            <div class="record"><h3><?= e($task['kegiatan']) ?></h3><p class="preserve"><?= e($task['perubahan_diminta']) ?></p></div>
        <?php endforeach; ?>
    </section>
    <section class="panel">
        <h2>Tanggapan unit</h2>
        <?php if (!$answers): ?><p class="muted">Belum ada tanggapan.</p><?php endif; ?>
        <?php foreach ($answers as $answer): ?>
            <article class="record"><h3><?= e($answer['unit']) ?></h3><p class="muted"><?= e(formatLocalTime($answer['ditanggapi_pada'])) ?></p><p class="preserve"><?= e($answer['isi']) ?></p></article>
        <?php endforeach; ?>
    </section>
    <?php if (admin() && $item['status'] === 'DIAJUKAN'): ?>
        <form class="actions" method="post" action="<?= e(url('proses-koreksi')) ?>">
            <?php csrf(); ?><input type="hidden" name="id" value="<?= e($id) ?>"><button class="btn btn-primary" type="submit">Mulai proses</button>
        </form>
    <?php elseif (admin() && $item['status'] === 'DIPROSES'): ?>
        <section class="panel">
            <h2>Catat tanggapan</h2>
            <?php activityNotice($error); ?>
            <form class="stack" method="post" action="<?= e(url('tanggapi-koreksi')) ?>">
                <?php csrf(); ?><input type="hidden" name="id" value="<?= e($id) ?>">
                <label class="field">Status setelah tanggapan <select name="status">
                    <?php foreach (['DIPROSES' => 'Tetap diproses', 'SELESAI' => 'Selesai', 'DITOLAK' => 'Ditolak'] as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= input('status') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select></label>
                <label class="field">Isi tanggapan <textarea name="isi" maxlength="4000" required><?= e(input('isi')) ?></textarea></label>
                <label class="field">Alasan keputusan akhir <textarea name="alasan_akhir" maxlength="2000" aria-describedby="alasan-help"><?= e(input('alasan_akhir')) ?></textarea><span class="help" id="alasan-help">Isi saat memilih Selesai atau Ditolak.</span></label>
                <fieldset class="stack">
                    <legend>Perbaikan data (opsional jika selesai)</legend>
                    <label class="field">Perihal baru <input name="perihal_baru" value="<?= e(input('perihal_baru')) ?>" maxlength="200"></label>
                    <?php foreach ($tasks as $task): $taskId = $task['id_penugasan']; ?>
                        <label class="field">Uraian baru untuk <?= e($task['kegiatan']) ?><textarea name="uraian_baru[<?= e($taskId) ?>]" maxlength="4000"><?= e(is_string($_POST['uraian_baru'][$taskId] ?? null) ? $_POST['uraian_baru'][$taskId] : '') ?></textarea></label>
                    <?php endforeach; ?>
                </fieldset>
                <label class="check"><input type="checkbox" name="konfirmasi" value="1" <?= input('konfirmasi') === '1' ? 'checked' : '' ?>>Konfirmasi penutupan jika memilih Selesai atau Ditolak.</label>
                <div class="actions"><button class="btn btn-primary" type="submit">Simpan tanggapan</button></div>
            </form>
        </section>
    <?php endif; ?>
<?php }
