<?php
declare(strict_types=1);

function arcTaskForm(int $sk, array $versions): void
{
    $activityId = arcFilterId('id_kegiatan');
    $periodId = arcFilterId('id_periode');
    $activity = $activityId ? row('SELECT * FROM kegiatan WHERE id_kegiatan=?', [$activityId]) : null;
    $period = $periodId ? row('SELECT * FROM periode WHERE id_periode=?', [$periodId]) : null;
    if (!$activity || !$period || ($activity['jenis_kegiatan'] === 'MENGAJAR' && $period['jenis_periode'] !== 'SEMESTER')) {
        if ($activity && $period) { ?><p class="notice notice-error" role="alert">Penugasan mengajar memerlukan periode semester.</p><?php } ?>
        <form method="get" class="stack">
            <input type="hidden" name="hal" value="sk-detail"><input type="hidden" name="id" value="<?= $sk ?>"><input type="hidden" name="mode" value="tugas">
            <div class="form-grid">
                <?php arcSelect('Kegiatan', 'id_kegiatan', all("SELECT id_kegiatan,CONCAT(nama,' · ',jenis_kegiatan) AS pilihan FROM kegiatan ORDER BY nama,id_kegiatan"), 'id_kegiatan', 'pilihan', $activityId); ?>
                <?php arcSelect('Periode penetapan', 'id_periode', arcPeriods(), 'id_periode', 'nama', $periodId); ?>
            </div>
            <?php arcFormButtons('Lanjut', 'sk-detail', ['id' => $sk]); ?>
        </form>
        <?php
        return;
    }
    $people = arcActivePeople();
    $roles = all('SELECT id_peran,nama FROM peran_tugas WHERE aktif=1 ORDER BY nama,id_peran');
    $teaching = $activity['jenis_kegiatan'] === 'MENGAJAR';
    $slots = $teaching ? arcSlots('k.id_periode=?', [$periodId]) : [];
    foreach ($slots as &$slot) {
        $slot['pilihan'] = $slot['mata_kuliah'] . ' · Kelas ' . $slot['nama_kelas'] . ' (' . $slot['kelompok'] . ') · ' . arcSlotTitle($slot);
    }
    unset($slot);
    $existing = all('SELECT p.id_penugasan,p.mulai_berlaku,p.akhir_berlaku,d.nama AS dosen,r.nama AS peran FROM penugasan p JOIN dosen d ON d.id_dosen=p.id_dosen JOIN peran_tugas r ON r.id_peran=p.id_peran WHERE p.id_kegiatan=? AND p.id_periode=? ORDER BY d.nama,p.id_penugasan', [$activityId, $periodId]);
    ?>
    <div class="actions"><p><strong><?= e($activity['nama']) ?></strong> · <?= e($period['nama']) ?></p><?php arcLink('sk-detail', 'Ganti kegiatan atau periode', ['id' => $sk, 'mode' => 'tugas']); ?></div>
    <?php if ($existing) { ?>
        <section class="panel">
            <div class="section-head"><h2>Penugasan yang sudah tercatat</h2><?php arcLink('sk-detail', 'Tautkan penugasan', ['id' => $sk, 'mode' => 'tautkan', 'id_kegiatan' => $activityId, 'id_periode' => $periodId]); ?></div>
            <?php arcMatchingTasks($existing); ?>
        </section>
    <?php } ?>
    <?php arcPost('buat-tugas', ['id' => $sk], false, "tugas-$sk"); ?>
        <input type="hidden" name="id_kegiatan" value="<?= $activityId ?>"><input type="hidden" name="id_periode" value="<?= $periodId ?>">
        <div class="form-grid">
            <?php arcSelect('Versi dasar penugasan', 'id_versi', $versions, 'id_versi', 'pilihan', input('id_versi', (string) ($versions[0]['id_versi'] ?? ''))); ?>
            <?php arcSelect('Peran tugas', 'id_peran', $roles, 'id_peran', 'nama', input('id_peran')); ?>
            <?php arcField('Mulai berlaku', 'mulai_berlaku', input('mulai_berlaku', $period['tgl_awal']), 'date'); ?>
            <?php arcField('Akhir berlaku (opsional)', 'akhir_berlaku', input('akhir_berlaku'), 'date', false); ?>
        </div>
        <?php arcTextarea('Uraian tugas', 'uraian', input('uraian', $activity['nama']), false); ?>
        <?php arcCheckList('Dosen yang ditugaskan', 'dosen', $people, 'id_dosen', 'pilihan', arcSelected('dosen'), 'Belum ada dosen aktif.'); ?>
        <?php if ($teaching) {
            arcCheckList('Slot kelas pada semester ini', 'jadwal', $slots, 'id_jadwal', 'pilihan', arcSelected('jadwal'), 'Belum ada slot kelas pada semester ini.');
            if (!$slots) { ?><p><?php arcLink('kelas', 'Atur kelas dan jadwal', ['periode' => $periodId]); ?></p><?php }
        } ?>
        <?php arcFormButtons('Simpan penugasan', 'sk-detail', ['id' => $sk], !$people || !$roles || ($teaching && !$slots)); ?>
    </form>
    <?php
}

function arcMatchingTasks(array $items): void
{
    ?>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Penugasan yang sudah tercatat"><table><thead><tr><th scope="col">Dosen</th><th scope="col">Peran</th><th scope="col">Mulai</th><th scope="col">Akhir</th></tr></thead><tbody>
    <?php foreach ($items as $task) { ?>
        <tr><td><?php arcLink('tugas-detail', $task['dosen'], ['id' => $task['id_penugasan']]); ?></td><td><?= e($task['peran']) ?></td>
            <td><?= arcDisplayDate($task['mulai_berlaku']) ?></td><td><?= arcDisplayDate($task['akhir_berlaku']) ?></td></tr>
    <?php } ?>
    </tbody></table></div>
    <?php
}

function arcCreateTasks(): void
{
    requireAdmin();
    $sk = uid();
    arcGetSk($sk);
    arcFormAction(function () use ($sk) {
        once("tugas-$sk");
        $version = arcId('id_versi', 'versi dasar SK');
        $activity = arcId('id_kegiatan', 'kegiatan');
        $role = arcId('id_peran', 'peran');
        $period = arcId('id_periode', 'periode');
        $start = arcDate('mulai_berlaku', 'tanggal mulai berlaku');
        $end = arcDate('akhir_berlaku', 'tanggal akhir berlaku', false);
        $description = arcText('uraian', 'uraian', 2000, false);
        $people = ids('dosen');
        $slotIds = ids('jadwal');
        if (!$people || ($end && $end < $start)) { fail('Pilih sedikitnya satu dosen dan periksa tanggal mulai serta akhir.'); }
        $slots = $slotIds ? arcSlots('j.id_jadwal IN (' . arcMarks($slotIds) . ')', $slotIds) : [];
        if (count($slots) !== count($slotIds)) { fail('Pilihan slot kelas tidak sah.'); }
        tx(function () use ($sk, $version, $activity, $role, $period, $start, $end, $description, $people, $slots) {
            arcLockVersion($sk, $version);
            $activityRow = row('SELECT * FROM kegiatan WHERE id_kegiatan=? FOR UPDATE', [$activity]);
            $periodRow = row('SELECT * FROM periode WHERE id_periode=? FOR UPDATE', [$period]);
            if (!$activityRow || !$periodRow) { fail('Kegiatan atau periode penetapan tidak tersedia.'); }
            $teaching = $activityRow['jenis_kegiatan'] === 'MENGAJAR';
            if ($teaching && (!$slots || $periodRow['jenis_periode'] !== 'SEMESTER')) { fail('Pilih minimal satu slot dari semester penugasan mengajar.'); }
            if (!$teaching && $slots) { fail('Slot kelas hanya dapat ditetapkan untuk kegiatan mengajar.'); }
            foreach ($slots as $slot) {
                if ((int) $slot['id_periode'] !== $period) { fail('Pilihan slot harus berasal dari semester penugasan.'); }
            }
            arcLockSchedule($slots);
            $valid = array_filter(arcLockRows('dosen', 'id_dosen', $people), fn ($d) => (bool) $d['aktif']);
            if (count($valid) !== count($people) || !val('SELECT 1 FROM peran_tugas WHERE id_peran=? AND aktif=1', [$role])) { fail('Pilih dosen dan peran tugas yang aktif.'); }
            arcTeachingConflict($slots, $people);
            foreach ($valid as $person) {
                $dosen = $person['id_dosen'];
                if (val('SELECT 1 FROM penugasan WHERE id_dosen=? AND id_kegiatan=? AND id_peran=? AND id_periode=? AND mulai_berlaku=? AND (akhir_berlaku <=> ?) LIMIT 1', [$dosen, $activity, $role, $period, $start, $end])) {
                    fail('Penugasan yang cocok sudah tercatat untuk ' . $person['nama'] . '. Gunakan Tautkan penugasan untuk menambah dasar SK.');
                }
                run("INSERT INTO penugasan (id_dosen,id_kegiatan,id_peran,id_periode,uraian,mulai_berlaku,akhir_berlaku,status) VALUES (?,?,?,?,?,?,?,'BERLAKU')", [
                    $dosen, $activity, $role, $period, $description ?: $activityRow['nama'], $start, $end,
                ]);
                $task = (int) db()->lastInsertId();
                run("INSERT INTO dasar_penugasan (id_versi,id_penugasan,jenis_rujukan) VALUES (?,?,'AWAL')", [$version, $task]);
                foreach ($slots as $slot) {
                    run('INSERT INTO alokasi_mengajar (id_penugasan,id_jadwal) VALUES (?,?)', [$task, $slot['id_jadwal']]);
                }
            }
        });
        flash(count($people) . ' penugasan dan dasar SK tersimpan.');
        go('sk-detail', ['id' => $sk]);
    }, fn () => arcSkDetail('tugas'));
}

function arcTaskLinkForm(int $sk, array $versions): void
{
    $q = arcSearch();
    $activity = arcFilterId('id_kegiatan');
    $period = arcFilterId('id_periode');
    $params = [$activity, $activity, $period, $period];
    $where = 'WHERE (?=0 OR p.id_kegiatan=?) AND (?=0 OR p.id_periode=?)';
    if ($q !== '') {
        $where .= " AND (d.nama LIKE ? ESCAPE '=' OR k.nama LIKE ? ESCAPE '=' OR r.nama LIKE ? ESCAPE '=')";
        array_push($params, ...array_fill(0, 3, arcLike($q)));
    }
    $tasks = all("SELECT p.id_penugasan,CONCAT(d.nama,' · ',k.nama,' · ',r.nama,' · ',p.mulai_berlaku,' s.d. ',COALESCE(p.akhir_berlaku,'seterusnya')) AS pilihan
        FROM penugasan p JOIN dosen d ON d.id_dosen=p.id_dosen JOIN kegiatan k ON k.id_kegiatan=p.id_kegiatan JOIN peran_tugas r ON r.id_peran=p.id_peran
        $where ORDER BY d.nama,k.nama,p.mulai_berlaku DESC,p.id_penugasan", $params);
    ?>
    <form method="get" class="filter">
        <input type="hidden" name="hal" value="sk-detail"><input type="hidden" name="id" value="<?= $sk ?>"><input type="hidden" name="mode" value="tautkan">
        <input type="hidden" name="id_kegiatan" value="<?= $activity ?>"><input type="hidden" name="id_periode" value="<?= $period ?>">
        <?php arcField('Dosen, kegiatan, atau peran', 'q', $q, 'search', false, 'maxlength="100"'); ?>
        <div class="actions"><button class="btn">Cari tugas</button><?php arcLink('sk-detail', 'Reset', ['id' => $sk, 'mode' => 'tautkan'], 'btn'); ?></div>
    </form>
    <?php arcPost('tautkan-tugas', ['id' => $sk, 'q' => $q, 'id_kegiatan' => $activity, 'id_periode' => $period], false, "tautkan-$sk"); ?>
        <?php arcSelect('Versi SK', 'id_versi', $versions, 'id_versi', 'pilihan', input('id_versi', (string) ($versions[0]['id_versi'] ?? ''))); ?>
        <?php arcEnum('Jenis rujukan', 'jenis_rujukan', ['PERUBAHAN' => 'Dasar perubahan', 'AWAL' => 'Dasar awal'], input('jenis_rujukan', 'PERUBAHAN')); ?>
        <?php arcCheckList('Penugasan yang sudah tercatat', 'penugasan', $tasks, 'id_penugasan', 'pilihan', arcSelected('penugasan'), 'Tidak ada penugasan yang cocok.'); ?>
        <?php arcFormButtons('Tautkan penugasan', 'sk-detail', ['id' => $sk], !$tasks); ?>
    </form>
    <?php
}

function arcLinkTasks(): void
{
    requireAdmin();
    $sk = uid();
    arcGetSk($sk);
    arcFormAction(function () use ($sk) {
        once("tautkan-$sk");
        $version = arcId('id_versi', 'versi SK');
        $kind = input('jenis_rujukan');
        $ids = ids('penugasan');
        if (!$ids || !in_array($kind, ['AWAL', 'PERUBAHAN'], true)) { fail('Pilih jenis rujukan dan sedikitnya satu penugasan.'); }
        tx(function () use ($sk, $version, $ids, $kind) {
            arcLockVersion($sk, $version);
            $tasks = arcLockRows('penugasan', 'id_penugasan', $ids);
            if (count($tasks) !== count($ids)) { fail('Pilih penugasan yang terdaftar.'); }
            foreach ($tasks as $task) {
                run('INSERT INTO dasar_penugasan (id_versi,id_penugasan,jenis_rujukan) VALUES (?,?,?) ON DUPLICATE KEY UPDATE jenis_rujukan=dasar_penugasan.jenis_rujukan', [$version, $task['id_penugasan'], $kind]);
            }
        });
        flash('Dasar SK terhubung ke penugasan yang dipilih.');
        go('sk-detail', ['id' => $sk]);
    }, fn () => arcSkDetail('tautkan'));
}

function arcTaskUnderSk(int $sk, int $task): array
{
    $data = row('SELECT p.*,d.nama AS dosen,k.nama AS kegiatan FROM penugasan p JOIN dosen d ON d.id_dosen=p.id_dosen JOIN kegiatan k ON k.id_kegiatan=p.id_kegiatan
        WHERE p.id_penugasan=? AND EXISTS(SELECT 1 FROM dasar_penugasan b JOIN versi_sk v ON v.id_versi=b.id_versi WHERE b.id_penugasan=p.id_penugasan AND v.id_sk=?)', [$task, $sk]);
    return $data ?? notFound();
}

function arcTaskEndForm(int $sk): void
{
    $task = arcTaskUnderSk($sk, uid('penugasan'));
    ?>
    <p><strong><?= e($task['dosen']) ?></strong> · <?= e($task['kegiatan']) ?></p>
    <?php if ($task['status'] === 'DIAKHIRI') { ?><p class="badge">DIAKHIRI pada <?= arcDisplayDate($task['akhir_berlaku']) ?></p><?php return; } ?>
    <p class="muted">Tanggal akhir berlaku termasuk dalam masa penugasan. Riwayat tetap tersedia pada pencarian periode lampau.</p>
    <?php arcPost('akhiri-tugas', ['id' => $sk, 'penugasan' => $task['id_penugasan']]); ?>
        <?php arcField('Tanggal akhir berlaku', 'akhir_berlaku', input('akhir_berlaku', $task['akhir_berlaku'] ?? ''), 'date', true, 'min="' . e($task['mulai_berlaku']) . '"'); ?>
        <?php arcFormButtons('Konfirmasi akhiri penugasan', 'sk-detail', ['id' => $sk]); ?>
    </form>
    <?php
}

function arcEndTask(): void
{
    requireAdmin();
    $sk = uid();
    $taskId = uid('penugasan');
    arcTaskUnderSk($sk, $taskId);
    arcFormAction(function () use ($sk, $taskId) {
        $end = arcDate('akhir_berlaku', 'tanggal akhir berlaku');
        tx(function () use ($taskId, $end) {
            $task = arcLockRows('penugasan', 'id_penugasan', [$taskId])[0];
            if ($task['status'] !== 'BERLAKU') { fail('Penugasan ini sudah diakhiri.', 409); }
            if ($end < $task['mulai_berlaku']) { fail('Tanggal akhir harus sama dengan atau sesudah tanggal mulai.'); }
            if (val('SELECT 1 FROM pelaksana_pertemuan x JOIN pertemuan_kuliah t ON t.id_pertemuan=x.id_pertemuan WHERE x.id_penugasan=? AND t.tgl_aktual>? LIMIT 1', [$taskId, $end])) {
                fail('Tanggal akhir mendahului pertemuan yang sudah tercatat untuk penugasan ini.');
            }
            run("UPDATE penugasan SET status='DIAKHIRI',akhir_berlaku=? WHERE id_penugasan=?", [$end, $taskId]);
        });
        flash('Penugasan diakhiri dan riwayatnya tersimpan.');
        go('sk-detail', ['id' => $sk]);
    }, fn () => arcSkDetail('akhiri'));
}

function arcTasks(): void
{
    $isAdmin = admin();
    $route = $isAdmin ? 'arsip-prodi' : 'tugas-saya';
    if (!$isAdmin) { requireDosen(); }
    $q = arcSearch();
    $periods = arcPeriods(true);
    $periodId = arcFilterId('periode');
    if (!$isAdmin && input('periode') === '') {
        $today = date('Y-m-d');
        foreach ($periods as $period) {
            if ($period['tgl_awal'] <= $today && $period['tgl_akhir'] >= $today) { $periodId = (int) $period['id_periode']; break; }
        }
        $periodId = $periodId ?: (int) ($periods[0]['id_periode'] ?? 0);
    }
    $kind = arcFilterId('jenis');
    $dosen = $isAdmin ? arcFilterId('dosen') : (int) user()['id_dosen'];
    $urut = input('urut');
    $source = 'FROM dasar_penugasan b JOIN versi_sk v ON v.id_versi=b.id_versi JOIN surat_keputusan s ON s.id_sk=v.id_sk WHERE b.id_penugasan=p.id_penugasan';
    $courses = 'FROM alokasi_mengajar a JOIN jadwal_mengajar j ON j.id_jadwal=a.id_jadwal JOIN kelas_kuliah c ON c.id_kelas=j.id_kelas JOIN mata_kuliah m ON m.kode_mk=c.kode_mk WHERE a.id_penugasan=p.id_penugasan';
    $owners = ' FROM penugasan p JOIN dosen d ON d.id_dosen=p.id_dosen JOIN kegiatan k ON k.id_kegiatan=p.id_kegiatan JOIN peran_tugas r ON r.id_peran=p.id_peran JOIN periode i ON i.id_periode=p.id_periode WHERE 1=1';
    $params = [];
    if ($dosen) { $owners .= ' AND p.id_dosen=?'; $params[] = $dosen; }
    if ($periodId) {
        $owners .= ' AND EXISTS(SELECT 1 FROM periode f WHERE f.id_periode=? AND p.mulai_berlaku<=f.tgl_akhir AND (p.akhir_berlaku IS NULL OR p.akhir_berlaku>=f.tgl_awal))';
        $params[] = $periodId;
    }
    if ($kind && $q !== '') {
        $owners .= " AND EXISTS(SELECT 1 $source AND s.id_jenis_sk=? AND (s.nomor_sk LIKE ? ESCAPE '=' OR k.nama LIKE ? ESCAPE '=' OR EXISTS(SELECT 1 $courses AND m.nama LIKE ? ESCAPE '=')))";
        array_push($params, $kind, ...array_fill(0, 3, arcLike($q)));
    } elseif ($kind) {
        $owners .= " AND EXISTS(SELECT 1 $source AND s.id_jenis_sk=?)";
        $params[] = $kind;
    } elseif ($q !== '') {
        $owners .= " AND (k.nama LIKE ? ESCAPE '=' OR EXISTS(SELECT 1 $source AND s.nomor_sk LIKE ? ESCAPE '=') OR EXISTS(SELECT 1 $courses AND m.nama LIKE ? ESCAPE '='))";
        array_push($params, ...array_fill(0, 3, arcLike($q)));
    }
    $order = match ($urut) {
        'kegiatan' => 'k.nama ASC,p.id_penugasan ASC', 'kegiatan-turun' => 'k.nama DESC,p.id_penugasan DESC',
        'periode' => 'i.tgl_awal ASC,p.id_penugasan ASC', 'periode-turun' => 'i.tgl_awal DESC,p.id_penugasan DESC',
        default => 'p.mulai_berlaku DESC,p.id_penugasan DESC',
    };
    $total = (int) val('SELECT COUNT(*)' . $owners, $params);
    $current = min(arcPageNumber(), max(1, (int) ceil($total / 20)));
    $offset = ($current - 1) * 20;
    $items = all("SELECT p.*,d.nama AS dosen,k.nama AS kegiatan,r.nama AS peran,i.nama AS periode,
        (SELECT GROUP_CONCAT(DISTINCT m.nama ORDER BY m.nama SEPARATOR ', ') $courses) AS mata_kuliah
        $owners ORDER BY $order LIMIT 20 OFFSET $offset", $params);
    $filters = ['q' => $q, 'periode' => $periodId, 'jenis' => $kind ?: '', 'dosen' => $isAdmin ? ($dosen ?: '') : '', 'urut' => $urut];
    page($isAdmin ? 'Arsip Prodi' : 'Tugas Saya', function () use ($isAdmin, $route, $q, $periodId, $kind, $dosen, $periods, $items, $filters, $total, $current) {
        $context = array_filter($filters + ['halaman' => $current > 1 ? $current : ''], fn ($value) => $value !== '');
        ?><div class="stack">
        <?php if ($isAdmin) { ?><p><?php arcLink('arsip', 'Kembali ke Arsip SK'); ?></p><?php } ?>
        <form method="get" class="panel filter-panel" aria-label="Pencarian penugasan">
            <input name="hal" type="hidden" value="<?= e($route) ?>">
            <?php if ($filters['urut'] !== '') { ?><input name="urut" type="hidden" value="<?= e($filters['urut']) ?>"><?php } ?>
            <div class="filter-main">
                <?php arcSelect('Semester', 'periode', [['id_periode' => 0, 'nama' => 'Semua semester'], ...$periods], 'id_periode', 'nama', $periodId, false, ''); ?>
                <?php arcField('Cari tugas', 'q', $q, 'search', false, 'maxlength="100" placeholder="Nomor SK, kegiatan, atau mata kuliah"'); ?>
                <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><?php arcLink($route, 'Reset', [], 'btn btn-quiet'); ?></div>
            </div>
            <details<?= ($kind || ($isAdmin && $dosen)) ? ' open' : '' ?>>
                <summary class="summary-toggle">Filter tambahan</summary>
                <div class="filter-options">
                    <?php arcSelect('Jenis SK', 'jenis', all('SELECT id_jenis_sk,nama FROM jenis_sk ORDER BY nama,id_jenis_sk'), 'id_jenis_sk', 'nama', $kind, false, 'Semua jenis'); ?>
                    <?php if ($isAdmin) { arcSelect('Dosen', 'dosen', all('SELECT id_dosen,nama FROM dosen ORDER BY nama,id_dosen'), 'id_dosen', 'nama', $dosen, false, 'Semua dosen'); } ?>
                </div>
                <div class="extra-filter-actions"><button class="btn btn-primary" type="submit">Terapkan filter</button></div>
            </details>
        </form>
        <section class="panel">
            <div class="section-head"><h2>Daftar penugasan</h2><span class="muted"><?= $total ?> tugas</span></div>
            <?php if (!$items) { ?><div class="empty"><p>Tidak ada tugas yang cocok.</p><?php arcLink($route, 'Reset filter'); ?></div><?php } else { ?>
            <p class="table-hint">Geser tabel untuk melihat kolom lain.</p>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Daftar penugasan"><table class="worklist-table"><thead><tr><?php if ($isAdmin) { ?><th scope="col">Dosen</th><?php } ?>
                <th scope="col"><?php arcSortLink($route, $filters, 'kegiatan', 'Kegiatan atau mata kuliah'); ?></th><th scope="col">Peran</th>
                <th scope="col"><?php arcSortLink($route, $filters, 'periode', 'Periode penetapan'); ?></th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead><tbody>
            <?php foreach ($items as $item) { ?>
                <tr><?php if ($isAdmin) { ?><td><?= e($item['dosen']) ?></td><?php } ?>
                    <td class="font-semibold"><?= e($item['mata_kuliah'] ?: $item['kegiatan']) ?><?php if ($item['mata_kuliah'] && $item['mata_kuliah'] !== $item['kegiatan']) { ?><div class="muted"><?= e($item['kegiatan']) ?></div><?php } ?></td>
                    <td><?= e($item['peran']) ?></td><td><?= e($item['periode']) ?></td><td><span class="badge <?= e(statusTone($item['status'])) ?>"><?= e($item['status']) ?></span></td>
                    <td><?php arcLink('tugas-detail', 'Detail', ['id' => $item['id_penugasan'], 'daftar' => $context], 'btn btn-quiet'); ?></td></tr>
            <?php } ?></tbody></table></div>
            <?php arcPagination($route, $filters, $total, $current); } ?>
        </section></div><?php
    });
}

function arcTaskDetail(): void
{
    $id = uid();
    $scope = admin() ? '' : ' AND p.id_dosen=?';
    $params = admin() ? [$id] : [$id, user()['id_dosen']];
    $task = row("SELECT p.*,d.nama AS dosen,k.nama AS kegiatan,k.jenis_kegiatan,r.nama AS peran,i.nama AS periode FROM penugasan p
        JOIN dosen d ON d.id_dosen=p.id_dosen JOIN kegiatan k ON k.id_kegiatan=p.id_kegiatan JOIN peran_tugas r ON r.id_peran=p.id_peran JOIN periode i ON i.id_periode=p.id_periode
        WHERE p.id_penugasan=? $scope", $params);
    if (!$task) { notFound(); }
    $sources = all('SELECT b.jenis_rujukan,v.id_versi,v.no_versi,v.nama_asli,v.status_versi,s.id_sk,s.nomor_sk,s.perihal,s.tgl_penetapan,u.nama AS penerbit
        FROM dasar_penugasan b JOIN versi_sk v ON v.id_versi=b.id_versi JOIN surat_keputusan s ON s.id_sk=v.id_sk JOIN unit u ON u.id_unit=s.id_unit_penerbit
        WHERE b.id_penugasan=? ORDER BY s.tgl_penetapan DESC,s.id_sk DESC,v.no_versi DESC', [$id]);
    $slots = arcSlots('EXISTS(SELECT 1 FROM alokasi_mengajar a WHERE a.id_jadwal=j.id_jadwal AND a.id_penugasan=?)', [$id]);
    $evidence = all('SELECT b.id_bukti,b.judul,b.tgl_kegiatan FROM bukti_kegiatan b JOIN bukti_penugasan x ON x.id_bukti=b.id_bukti WHERE x.id_penugasan=? ORDER BY b.tgl_kegiatan DESC,b.id_bukti DESC', [$id]);
    $activeSource = null;
    foreach ($sources as $source) {
        if ($source['status_versi'] === 'AKTIF') { $activeSource = $source; break; }
    }
    page('Detail penugasan', function () use ($task, $sources, $activeSource, $slots, $evidence, $id) {
        $backFields = admin() ? ['q', 'periode', 'jenis', 'dosen', 'urut', 'halaman'] : ['q', 'periode', 'jenis', 'urut', 'halaman'];
        $back = arcBackFilters($backFields, ['kegiatan', 'kegiatan-turun', 'periode', 'periode-turun']);
        ?><div class="stack">
        <p><?php arcLink(admin() ? 'arsip-prodi' : 'tugas-saya', admin() ? 'Kembali ke Arsip Prodi' : 'Kembali ke Tugas Saya', $back); ?></p>
        <section class="panel stack">
            <header class="record-heading">
                <div>
                    <h2><?= e($task['kegiatan']) ?></h2>
                    <?php if ($task['uraian'] !== $task['kegiatan']) { ?><p><?= e($task['uraian']) ?></p><?php } ?>
                </div>
                <div class="heading-actions actions">
                    <span class="badge <?= e(statusTone($task['status'])) ?>"><?= e($task['status']) ?></span>
                    <?php if ($activeSource) { arcOpenPdf((int) $activeSource['id_versi'], 'Buka SK aktif', 'btn btn-primary'); } ?>
                </div>
            </header>
            <dl class="record-meta">
                <div><dt>Dosen</dt><dd><?= e($task['dosen']) ?></dd></div>
                <div><dt>Peran</dt><dd><?= e($task['peran']) ?></dd></div>
                <div><dt>Periode penetapan</dt><dd><?= e($task['periode']) ?></dd></div>
                <div><dt>Masa berlaku</dt><dd><?= arcDisplayDate($task['mulai_berlaku']) ?> – <?= $task['akhir_berlaku'] ? arcDisplayDate($task['akhir_berlaku']) : 'Seterusnya' ?></dd></div>
                <?php if ($activeSource) { ?><div><dt>SK aktif</dt><dd><?= e($activeSource['nomor_sk']) ?> · Versi <?= e($activeSource['no_versi']) ?></dd></div><?php } ?>
            </dl>
        </section>
        <section class="panel"><h2>Dasar SK</h2>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Dasar surat penugasan"><table><thead><tr><th scope="col">Nomor dan perihal</th><th scope="col">Penetapan</th><th scope="col">Versi</th><th scope="col">Rujukan</th><th scope="col">Aksi</th></tr></thead><tbody>
            <?php foreach ($sources as $source) { ?>
                <tr><td><strong><?= e($source['nomor_sk']) ?></strong><div><?= e($source['perihal']) ?></div><div class="muted"><?= e($source['penerbit']) ?></div></td>
                    <td><?= arcDisplayDate($source['tgl_penetapan']) ?></td><td><?= e($source['no_versi']) ?> · <?= e($source['status_versi']) ?><div class="muted"><?= e($source['nama_asli']) ?></div></td>
                    <td><?= e($source['jenis_rujukan']) ?></td><td><div class="actions"><?php arcOpenPdf((int) $source['id_versi']);
                        if (admin()) { arcLink('sk-detail', 'Detail SK', ['id' => $source['id_sk']]); } else { arcLink('koreksi-baru', 'Ajukan koreksi', ['id_versi' => $source['id_versi']]); } ?></div></td></tr>
            <?php } ?></tbody></table></div>
        </section>
        <?php if ($task['jenis_kegiatan'] === 'MENGAJAR') { ?>
            <section class="panel"><h2>Jadwal mengajar</h2>
            <?php if (!$slots) { ?><p class="empty">Belum ada slot yang dialokasikan.</p><?php } else { ?>
                <div class="table-wrap" tabindex="0" role="region" aria-label="Jadwal penugasan"><table><thead><tr><th scope="col">Mata kuliah</th><th scope="col">Waktu</th><th scope="col">Lokasi</th><th scope="col">Aksi</th></tr></thead><tbody>
                <?php foreach ($slots as $slot) { ?><tr><td><?= e($slot['mata_kuliah']) ?><div class="muted">Kelas <?= e($slot['nama_kelas']) ?> · <?= e($slot['kelompok']) ?></div></td>
                    <td><?= e(arcSlotTitle($slot)) ?></td><td><?php arcSlotLocation($slot); ?></td><td><?php arcLink('pertemuan', 'Pertemuan', ['id_jadwal' => $slot['id_jadwal']]); ?></td></tr><?php } ?>
                </tbody></table></div>
            <?php } ?></section>
        <?php } ?>
        <section class="panel"><div class="section-head"><h2>Bukti kegiatan</h2><?php arcLink('bukti', 'Lihat bukti', ['id_penugasan' => $id], 'btn'); ?></div>
            <?php if (!$evidence) { ?><p class="empty">Belum ada bukti untuk penugasan ini.</p><?php } else { ?>
                <div class="table-wrap" tabindex="0" role="region" aria-label="Bukti penugasan"><table><thead><tr><th scope="col">Bukti</th><th scope="col">Tanggal kegiatan</th></tr></thead><tbody>
                <?php foreach ($evidence as $item) { ?><tr><td><?php arcLink('bukti-detail', $item['judul'], ['id' => $item['id_bukti']]); ?></td><td><?= arcDisplayDate($item['tgl_kegiatan']) ?></td></tr><?php } ?>
                </tbody></table></div>
            <?php } ?>
        </section></div><?php
    });
}
