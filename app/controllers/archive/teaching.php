<?php
declare(strict_types=1);

function arcDay(int|string $day): string
{
    return [1 => 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'][(int) $day] ?? '';
}

function arcSlotTitle(array $slot): string
{
    return arcDay($slot['hari']) . ' ' . substr($slot['jam_mulai'], 0, 5) . '–' . substr($slot['jam_selesai'], 0, 5);
}

function arcClass(int $id): array
{
    $class = row('SELECT k.*,m.nama AS mata_kuliah,p.nama AS periode FROM kelas_kuliah k JOIN mata_kuliah m ON m.kode_mk=k.kode_mk JOIN periode p ON p.id_periode=k.id_periode WHERE k.id_kelas=?', [$id]);
    if (!$class) { notFound(); }
    return $class;
}

function arcSlots(string $where, array $params = []): array
{
    return all("SELECT j.*,k.id_periode,k.nama_kelas,k.kelompok,m.nama AS mata_kuliah,r.nama AS ruang,r.gedung
        FROM jadwal_mengajar j JOIN kelas_kuliah k ON k.id_kelas=j.id_kelas JOIN mata_kuliah m ON m.kode_mk=k.kode_mk
        LEFT JOIN ruang r ON r.id_ruang=j.id_ruang WHERE $where ORDER BY m.nama,k.nama_kelas,j.hari,j.jam_mulai,j.id_jadwal", $params);
}

function arcClasses(?string $forcedMode = null): void
{
    requireAdmin();
    $mode = $forcedMode ?? input('mode');
    if ($mode !== '') {
        if (!in_array($mode, ['baru', 'ubah'], true)) { notFound(); }
        arcClassForm($mode === 'ubah' ? arcClass(uid()) : null);
        return;
    }
    $q = arcSearch();
    $period = arcFilterId('periode');
    $where = ' WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $where .= " AND (m.nama LIKE ? ESCAPE '=' OR k.kode_mk LIKE ? ESCAPE '=' OR k.nama_kelas LIKE ? ESCAPE '=')";
        $params = array_fill(0, 3, arcLike($q));
    }
    if ($period) { $where .= ' AND k.id_periode=?'; $params[] = $period; }
    $from = ' FROM kelas_kuliah k JOIN mata_kuliah m ON m.kode_mk=k.kode_mk JOIN periode p ON p.id_periode=k.id_periode';
    $total = (int) val('SELECT COUNT(*)' . $from . $where, $params);
    $current = min(arcPageNumber(), max(1, (int) ceil($total / 20)));
    $offset = ($current - 1) * 20;
    $items = all("SELECT k.*,m.nama AS mata_kuliah,p.nama AS periode,(SELECT COUNT(*) FROM jadwal_mengajar j WHERE j.id_kelas=k.id_kelas) AS jumlah_slot $from $where ORDER BY p.tgl_awal DESC,m.nama,k.nama_kelas,k.id_kelas LIMIT 20 OFFSET $offset", $params);
    page('Kelas dan jadwal', function () use ($q, $period, $items, $total, $current) {
        ?><div class="stack">
        <div class="actions"><?php arcLink('kelas', 'Tambah kelas', ['mode' => 'baru'], 'btn btn-primary'); ?></div>
        <form class="filter panel" method="get">
            <input type="hidden" name="hal" value="kelas">
            <?php arcField('Mata kuliah, kode, atau kelas', 'q', $q, 'search', false, 'maxlength="100"'); ?>
            <?php arcSelect('Semester', 'periode', arcPeriods(true), 'id_periode', 'nama', $period, false, 'Semua semester'); ?>
            <div class="actions"><button class="btn btn-primary">Terapkan</button><?php arcLink('kelas', 'Reset', [], 'btn'); ?></div>
        </form>
        <section class="panel"><h2>Daftar kelas</h2>
        <?php if (!$items) { ?><p class="empty">Tidak ada kelas yang cocok.</p><?php } else { ?>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Daftar kelas"><table><thead><tr><th scope="col">Mata kuliah</th><th scope="col">Kelas</th><th scope="col">Semester</th><th scope="col">Slot</th><th scope="col">Aksi</th></tr></thead><tbody>
        <?php foreach ($items as $item) { ?>
            <tr><td><?= e($item['mata_kuliah']) ?><div class="muted"><?= e($item['kode_mk']) ?></div></td><td><?= e($item['nama_kelas']) ?><div class="muted"><?= e($item['kelompok']) ?></div></td>
                <td><?= e($item['periode']) ?></td><td><?= e($item['jumlah_slot']) ?></td><td><div class="actions"><?php arcLink('jadwal', 'Jadwal', ['id_kelas' => $item['id_kelas']]); arcLink('kelas', 'Ubah', ['id' => $item['id_kelas'], 'mode' => 'ubah']); ?></div></td></tr>
        <?php } ?></tbody></table></div>
        <?php arcPagination('kelas', ['q' => $q, 'periode' => $period ?: ''], $total, $current); } ?>
        </section></div><?php
    });
}

function arcClassForm(?array $class): void
{
    $courses = all('SELECT kode_mk,CONCAT(kode_mk," · ",nama) AS pilihan FROM mata_kuliah WHERE aktif=1 OR kode_mk=? ORDER BY nama,kode_mk', [$class['kode_mk'] ?? '']);
    page($class ? 'Ubah kelas' : 'Tambah kelas', function () use ($class, $courses) {
        ?><section class="panel stack">
        <?php arcFormError(); arcPost('simpan-kelas', $class ? ['id' => $class['id_kelas']] : []); ?>
            <div class="form-grid">
                <?php arcSelect('Mata kuliah', 'kode_mk', $courses, 'kode_mk', 'pilihan', input('kode_mk', $class['kode_mk'] ?? '')); ?>
                <?php arcSelect('Semester', 'periode', arcPeriods(true), 'id_periode', 'nama', input('periode', $class['id_periode'] ?? '')); ?>
                <?php arcField('Nama kelas', 'nama_kelas', input('nama_kelas', $class['nama_kelas'] ?? ''), 'text', true, 'maxlength="200"'); ?>
                <?php arcField('Kelompok', 'kelompok', input('kelompok', $class['kelompok'] ?? 'REGULER'), 'text', true, 'maxlength="80"'); ?>
            </div>
            <?php arcFormButtons('Simpan kelas', 'kelas'); ?>
        </form></section><?php
    });
}

function arcSaveClass(): void
{
    requireAdmin();
    $id = input('id') === '' ? 0 : uid();
    if ($id) { arcClass($id); }
    arcFormAction(function () use ($id) {
        $code = arcText('kode_mk', 'mata kuliah', 20);
        $period = arcId('periode', 'semester');
        $name = arcText('nama_kelas', 'nama kelas', 200);
        $group = arcText('kelompok', 'kelompok', 80);
        try {
            $saved = tx(function () use ($id, $code, $period, $name, $group) {
                if (!val("SELECT 1 FROM periode WHERE id_periode=? AND jenis_periode='SEMESTER' FOR UPDATE", [$period])) { fail('Pilih periode semester yang terdaftar.'); }
                $old = $id ? row('SELECT * FROM kelas_kuliah WHERE id_kelas=? FOR UPDATE', [$id]) : null;
                if (!$old || $old['kode_mk'] !== $code) {
                    if (!val('SELECT 1 FROM mata_kuliah WHERE kode_mk=? AND aktif=1', [$code])) { fail('Pilih mata kuliah yang aktif.'); }
                }
                if (!$old) {
                    run('INSERT INTO kelas_kuliah (kode_mk,id_periode,nama_kelas,kelompok) VALUES (?,?,?,?)', [$code, $period, $name, $group]);
                    return (int) db()->lastInsertId();
                }
                if (($old['kode_mk'] !== $code || (int) $old['id_periode'] !== $period) && val('SELECT 1 FROM jadwal_mengajar WHERE id_kelas=? LIMIT 1', [$id])) {
                    fail('Kelas yang sudah memiliki jadwal hanya dapat diubah nama dan kelompoknya.');
                }
                run('UPDATE kelas_kuliah SET kode_mk=?,id_periode=?,nama_kelas=?,kelompok=? WHERE id_kelas=?', [$code, $period, $name, $group, $id]);
                return $id;
            });
        } catch (PDOException $error) {
            if (arcUnique($error)) { fail('Kelas, mata kuliah, semester, dan kelompok tersebut sudah tercatat.'); }
            throw $error;
        }
        flash('Kelas tersimpan.');
        go('jadwal', ['id_kelas' => $saved]);
    }, fn () => arcClasses($id ? 'ubah' : 'baru'));
}

function arcSchedule(?string $forcedMode = null): void
{
    requireAdmin();
    $slot = input('id') === '' ? null : (arcSlots('j.id_jadwal=?', [uid()])[0] ?? notFound());
    $class = arcClass($slot ? (int) $slot['id_kelas'] : uid('id_kelas'));
    $mode = $forcedMode ?? input('mode');
    if ($mode === 'alokasi' && $slot) { arcAllocationForm($class, $slot); return; }
    if ($mode === 'slot') { arcSlotForm($class); return; }
    if ($mode !== '') { notFound(); }
    $slots = arcSlots('j.id_kelas=?', [$class['id_kelas']]);
    $lecturers = all('SELECT a.id_jadwal,d.nama FROM alokasi_mengajar a JOIN penugasan p ON p.id_penugasan=a.id_penugasan JOIN dosen d ON d.id_dosen=p.id_dosen JOIN jadwal_mengajar j ON j.id_jadwal=a.id_jadwal WHERE j.id_kelas=? ORDER BY d.nama,d.id_dosen', [$class['id_kelas']]);
    page('Jadwal kelas', function () use ($class, $slots, $lecturers) {
        $names = [];
        foreach ($lecturers as $lecturer) { $names[$lecturer['id_jadwal']][] = $lecturer['nama']; }
        ?><div class="stack"><p><?php arcLink('kelas', 'Kembali ke daftar kelas'); ?></p>
        <section class="panel">
            <div class="section-head"><div><h2><?= e($class['mata_kuliah']) ?> · Kelas <?= e($class['nama_kelas']) ?></h2><p class="muted"><?= e($class['periode']) ?> · <?= e($class['kelompok']) ?></p></div>
                <?php arcLink('jadwal', 'Tambah slot', ['id_kelas' => $class['id_kelas'], 'mode' => 'slot'], 'btn btn-primary'); ?></div>
            <?php if (!$slots) { ?><p class="empty">Belum ada slot pada kelas ini.</p><?php } else { ?>
                <div class="table-wrap" tabindex="0" role="region" aria-label="Slot jadwal kelas"><table><thead><tr><th scope="col">Hari dan waktu</th><th scope="col">Lokasi</th><th scope="col">Pengampu</th><th scope="col">Aksi</th></tr></thead><tbody>
                <?php foreach ($slots as $slot) { ?><tr><td><?= e(arcSlotTitle($slot)) ?></td><td><?php arcSlotLocation($slot); ?></td>
                    <td><?= e(implode(', ', array_unique($names[$slot['id_jadwal']] ?? [])) ?: 'Belum ditetapkan') ?></td>
                    <td><div class="actions"><?php arcLink('jadwal', 'Tambahkan pengampu', ['id' => $slot['id_jadwal'], 'mode' => 'alokasi']); arcLink('pertemuan', 'Pertemuan', ['id_jadwal' => $slot['id_jadwal']]); ?></div></td></tr><?php } ?>
                </tbody></table></div>
            <?php } ?>
        </section></div><?php
    });
}

function arcSlotLocation(array $slot): void
{
    if ($slot['moda'] === 'LURING') {
        echo e($slot['ruang'] . ' · ' . $slot['gedung']);
    } else {
        ?><a href="<?= e($slot['tautan']) ?>">Pertemuan daring</a><?php
    }
}

function arcSlotForm(array $class): void
{
    page('Tambah slot jadwal', function () use ($class) {
        $days = [];
        for ($day = 1; $day <= 7; $day++) { $days[$day] = arcDay($day); }
        ?><section class="panel stack">
        <p><strong><?= e($class['mata_kuliah']) ?> · Kelas <?= e($class['nama_kelas']) ?></strong> · <?= e($class['periode']) ?></p>
        <?php arcFormError(); arcPost('tambah-slot', ['id_kelas' => $class['id_kelas']]); ?>
            <div class="form-grid">
                <?php arcEnum('Hari', 'hari', $days, input('hari')); ?>
                <?php arcField('Jam mulai', 'jam_mulai', input('jam_mulai'), 'time'); ?>
                <?php arcField('Jam selesai', 'jam_selesai', input('jam_selesai'), 'time'); ?>
                <?php arcEnum('Moda', 'moda', ['LURING' => 'Luring', 'DARING' => 'Daring'], input('moda')); ?>
                <?php arcSelect('Ruang untuk luring', 'id_ruang', all('SELECT id_ruang,CONCAT(gedung," · ",nama) AS pilihan FROM ruang WHERE aktif=1 ORDER BY gedung,nama'), 'id_ruang', 'pilihan', input('id_ruang'), false, 'Pilih ruang'); ?>
                <?php arcField('Tautan HTTPS untuk daring', 'tautan', input('tautan'), 'url', false, 'maxlength="1024"'); ?>
            </div>
            <?php arcFormButtons('Simpan slot', 'jadwal', ['id_kelas' => $class['id_kelas']]); ?>
        </form></section><?php
    });
}

function arcAddSlot(): void
{
    requireAdmin();
    $class = arcClass(uid('id_kelas'));
    arcFormAction(function () use ($class) {
        $day = arcId('hari', 'hari');
        $mode = input('moda');
        $room = arcId('id_ruang', 'ruang', false);
        $link = arcText('tautan', 'tautan HTTPS', 1024, false);
        $start = input('jam_mulai');
        $end = input('jam_selesai');
        $timeFormat = '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D';
        if ($day > 7 || !preg_match($timeFormat, $start) || !preg_match($timeFormat, $end) || $end <= $start) { fail('Pilih hari dan pastikan jam selesai sesudah jam mulai.'); }
        if ($mode === 'LURING') {
            if (!$room || $link !== '') { fail('Slot luring memerlukan satu ruang. Kosongkan tautan pertemuan.'); }
        } elseif ($mode === 'DARING') {
            if ($room || !filter_var($link, FILTER_VALIDATE_URL) || strtolower((string) parse_url($link, PHP_URL_SCHEME)) !== 'https') { fail('Slot daring memerlukan tautan HTTPS yang sah. Kosongkan ruang.'); }
        } else { fail('Pilih moda luring atau daring.'); }
        tx(function () use ($class, $day, $mode, $room, $link, $start, $end) {
            $lockedClass = arcLockRows('kelas_kuliah', 'id_kelas', [$class['id_kelas']])[0];
            if ($room && !(arcLockRows('ruang', 'id_ruang', [$room])[0]['aktif'] ?? 0)) { fail('Pilih ruang yang aktif.'); }
            $conflict = row('SELECT j.id_jadwal FROM jadwal_mengajar j JOIN kelas_kuliah k ON k.id_kelas=j.id_kelas WHERE k.id_periode=? AND j.hari=? AND j.jam_mulai<? AND j.jam_selesai>? AND (j.id_kelas=? OR j.id_ruang=?) LIMIT 1',
                [$lockedClass['id_periode'], $day, $end, $start, $class['id_kelas'], $room]);
            if ($conflict) { fail('Jam bertabrakan dengan slot pada kelas atau ruang yang sama.'); }
            run('INSERT INTO jadwal_mengajar (id_kelas,id_ruang,hari,jam_mulai,jam_selesai,moda,tautan) VALUES (?,?,?,?,?,?,?)', [$class['id_kelas'], $room, $day, $start, $end, $mode, $link ?: null]);
        });
        flash('Slot jadwal tersimpan.');
        go('jadwal', ['id_kelas' => $class['id_kelas']]);
    }, fn () => arcSlotForm($class));
}

function arcLockSchedule(array $slots): void
{
    arcLockRows('kelas_kuliah', 'id_kelas', array_column($slots, 'id_kelas'));
    arcLockRows('ruang', 'id_ruang', array_filter(array_column($slots, 'id_ruang')));
}

function arcTeachingConflict(array $slots, array $people): void
{
    foreach ($slots as $index => $slot) {
        for ($i = 0; $i < $index; $i++) {
            $other = $slots[$i];
            if ($slot['hari'] === $other['hari'] && $slot['jam_mulai'] < $other['jam_selesai'] && $slot['jam_selesai'] > $other['jam_mulai']) {
                fail('Dua slot yang dipilih memiliki hari dan jam yang bertabrakan.');
            }
        }
        $conflict = row('SELECT d.nama FROM alokasi_mengajar a JOIN penugasan p ON p.id_penugasan=a.id_penugasan JOIN dosen d ON d.id_dosen=p.id_dosen
                JOIN jadwal_mengajar j ON j.id_jadwal=a.id_jadwal JOIN kelas_kuliah k ON k.id_kelas=j.id_kelas
                WHERE k.id_periode=? AND j.hari=? AND j.jam_mulai<? AND j.jam_selesai>? AND j.id_jadwal<>?
                    AND p.id_dosen IN (' . arcMarks($people) . ') LIMIT 1',
            [$slot['id_periode'], $slot['hari'], $slot['jam_selesai'], $slot['jam_mulai'], $slot['id_jadwal'], ...$people]);
        if ($conflict) { fail('Jadwal ' . $conflict['nama'] . ' bertabrakan dengan slot lain pada semester yang sama.'); }
    }
}

function arcAllocationForm(array $class, array $slot): void
{
    $available = all("SELECT p.id_penugasan,CONCAT(d.nama,' · ',k.nama,' · ',r.nama,' · ',p.mulai_berlaku) AS pilihan
        FROM penugasan p JOIN kegiatan k ON k.id_kegiatan=p.id_kegiatan JOIN dosen d ON d.id_dosen=p.id_dosen JOIN peran_tugas r ON r.id_peran=p.id_peran
        WHERE p.id_periode=? AND k.jenis_kegiatan='MENGAJAR' AND d.aktif=1
          AND NOT EXISTS(SELECT 1 FROM alokasi_mengajar a WHERE a.id_penugasan=p.id_penugasan AND a.id_jadwal=?)
        ORDER BY d.nama,p.id_penugasan", [$class['id_periode'], $slot['id_jadwal']]);
    page('Tambahkan pengampu', function () use ($class, $slot, $available) {
        ?><section class="panel stack">
        <p><strong><?= e($class['mata_kuliah']) ?> · Kelas <?= e($class['nama_kelas']) ?></strong> · <?= e(arcSlotTitle($slot)) ?></p>
        <?php arcFormError(); arcPost('atur-alokasi', ['id' => $slot['id_jadwal']], false, 'alokasi-' . $slot['id_jadwal']); ?>
            <?php arcCheckList('Penugasan mengajar pada semester ini', 'penugasan', $available, 'id_penugasan', 'pilihan', arcSelected('penugasan'), 'Tidak ada penugasan tambahan yang tersedia.'); ?>
            <?php arcFormButtons('Tambahkan pengampu', 'jadwal', ['id_kelas' => $class['id_kelas']], !$available); ?>
        </form></section><?php
    });
}

function arcSetAllocation(): void
{
    requireAdmin();
    $id = uid();
    $slot = arcSlots('j.id_jadwal=?', [$id])[0] ?? notFound();
    $class = arcClass((int) $slot['id_kelas']);
    arcFormAction(function () use ($id, $slot, $class) {
        once('alokasi-' . $id);
        $taskIds = ids('penugasan');
        if (!$taskIds) { fail('Pilih sedikitnya satu penugasan.'); }
        $initial = all('SELECT id_dosen FROM penugasan WHERE id_penugasan IN (' . arcMarks($taskIds) . ')', $taskIds);
        $personIds = array_values(array_unique(array_column($initial, 'id_dosen')));
        if (count($initial) !== count($taskIds)) { fail('Pilih penugasan yang terdaftar.'); }
        tx(function () use ($id, $slot, $class, $taskIds, $personIds) {
            arcLockSchedule([$slot]);
            $people = arcLockRows('dosen', 'id_dosen', $personIds);
            if (count(array_filter($people, fn ($d) => $d['aktif'])) !== count($personIds)) { fail('Pilih penugasan dosen aktif.'); }
            $tasks = arcLockRows('penugasan', 'id_penugasan', $taskIds);
            foreach ($tasks as $task) {
                if ((int) $task['id_periode'] !== (int) $class['id_periode'] || val('SELECT jenis_kegiatan FROM kegiatan WHERE id_kegiatan=?', [$task['id_kegiatan']]) !== 'MENGAJAR') {
                    fail('Slot hanya dapat ditautkan ke penugasan mengajar dari semester kelas.');
                }
            }
            arcTeachingConflict([$slot], $personIds);
            foreach ($tasks as $task) {
                run('INSERT INTO alokasi_mengajar (id_penugasan,id_jadwal) VALUES (?,?) ON DUPLICATE KEY UPDATE id_jadwal=alokasi_mengajar.id_jadwal', [$task['id_penugasan'], $id]);
            }
        });
        flash('Alokasi pengampu berhasil disimpan.');
        go('jadwal', ['id_kelas' => $class['id_kelas']]);
    }, fn () => arcAllocationForm($class, $slot));
}
