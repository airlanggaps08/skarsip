<?php
declare(strict_types=1);

function arcAccounts(?string $forcedMode = null): void
{
    requireAdmin();
    $mode = $forcedMode ?? input('mode');
    if ($mode !== '') {
        arcAccountForm($mode);
        return;
    }
    $q = arcSearch();
    $where = $q === '' ? '' : " WHERE a.username LIKE ? ESCAPE '=' OR d.nama LIKE ? ESCAPE '=' OR u.nama LIKE ? ESCAPE '='";
    $params = $q === '' ? [] : array_fill(0, 3, arcLike($q));
    $from = ' FROM akun a LEFT JOIN dosen d ON d.id_dosen=a.id_dosen LEFT JOIN unit u ON u.id_unit=a.id_unit_pengelola';
    $total = (int) val('SELECT COUNT(*)' . $from . $where, $params);
    $current = min(arcPageNumber(), max(1, (int) ceil($total / 20)));
    $offset = ($current - 1) * 20;
    $rows = all("SELECT a.*,d.nama AS dosen,u.nama AS unit $from $where ORDER BY a.username,a.id_akun LIMIT 20 OFFSET $offset", $params);
    page('Akun', function () use ($q, $rows, $current, $total) {
        ?><div class="stack">
        <div class="actions"><?php arcLink('akun', 'Tambah akun', ['mode' => 'baru'], 'btn btn-primary'); ?></div>
        <form method="get" class="panel filter"><input type="hidden" name="hal" value="akun">
            <?php arcField('Username, dosen, atau unit', 'q', $q, 'search', false, 'maxlength="100"'); ?>
            <div class="actions"><button class="btn btn-primary">Cari</button><?php arcLink('akun', 'Reset', [], 'btn'); ?></div>
        </form>
        <section class="panel">
        <?php if (!$rows) { ?><p class="empty">Tidak ada akun yang cocok.</p><?php } else { ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Daftar akun"><table><thead><tr><th scope="col">Username</th><th scope="col">Peran akses</th><th scope="col">Dosen atau unit</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead><tbody>
            <?php foreach ($rows as $account) { ?>
                <tr><td><?= e($account['username']) ?></td><td><?= e($account['peran_akses']) ?></td><td><?= e($account['dosen'] ?? $account['unit']) ?></td>
                    <td><span class="badge"><?= $account['aktif'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <td><div class="actions"><?php arcLink('akun', 'Ubah', ['mode' => 'ubah', 'id' => $account['id_akun']]); arcLink('akun', 'Reset sandi', ['mode' => 'sandi', 'id' => $account['id_akun']]); ?></div></td></tr>
            <?php } ?></tbody></table></div>
            <?php arcPagination('akun', ['q' => $q], $total, $current); ?>
        <?php } ?>
        </section></div><?php
    });
}

function arcAccountForm(string $mode): void
{
    if (!in_array($mode, ['baru', 'ubah', 'sandi'], true)) { notFound(); }
    $account = $mode === 'baru' ? null : row('SELECT * FROM akun WHERE id_akun=?', [uid()]);
    if ($mode !== 'baru' && !$account) { notFound(); }
    $role = $account['peran_akses'] ?? input('peran_akses');
    $title = match ($mode) { 'baru' => 'Tambah akun', 'ubah' => 'Ubah akun', 'sandi' => 'Reset kata sandi' };
    page($title, function () use ($mode, $account, $role) {
        $params = $account ? ['id' => $account['id_akun']] : [];
        ?><section class="panel stack">
        <?php arcFormError(); ?>
        <?php if (!in_array($role, ['DOSEN', 'PENGELOLA'], true) && $mode === 'baru') { ?>
            <form class="stack" method="get">
                <input type="hidden" name="hal" value="akun"><input type="hidden" name="mode" value="baru">
                <?php arcEnum('Peran akses', 'peran_akses', ['DOSEN' => 'Dosen', 'PENGELOLA' => 'Pengelola prodi'], ''); ?>
                <?php arcFormButtons('Lanjut', 'akun'); ?>
            </form>
        <?php } elseif ($mode === 'sandi') { ?>
            <p>Buat kata sandi baru untuk <strong><?= e($account['username']) ?></strong>.</p>
            <?php arcPost('reset-sandi', $params); ?>
                <?php arcField('Kata sandi baru, minimal 8 karakter', 'password', '', 'password', true, 'minlength="8" maxlength="72" autocomplete="new-password"'); ?>
                <?php arcFormButtons('Reset kata sandi', 'akun'); ?>
            </form>
        <?php } else { ?>
            <?php arcPost('simpan-akun', $params); ?>
                <input type="hidden" name="peran_akses" value="<?= e($role) ?>">
                <p class="muted"><?= $role === 'DOSEN' ? 'Akun dosen' : 'Akun pengelola prodi' ?></p>
                <?php arcField('Username', 'username', input('username', $account['username'] ?? ''), 'text', true, 'maxlength="80" autocomplete="off"'); ?>
                <?php if ($role === 'PENGELOLA') {
                    $units = all('SELECT id_unit,nama FROM unit WHERE aktif=1 OR id_unit=? ORDER BY nama,id_unit', [$account['id_unit_pengelola'] ?? 0]);
                    arcSelect('Unit pengelola', 'id_unit_pengelola', $units, 'id_unit', 'nama', input('id_unit_pengelola', $account['id_unit_pengelola'] ?? ''));
                } elseif (!$account) {
                    $dosen = all('SELECT d.id_dosen,CONCAT(d.nama," · ",d.email) AS pilihan FROM dosen d WHERE d.aktif=1 AND NOT EXISTS (SELECT 1 FROM akun a WHERE a.id_dosen=d.id_dosen) ORDER BY d.nama,d.id_dosen');
                    arcSelect('Dosen', 'id_dosen', $dosen, 'id_dosen', 'pilihan', input('id_dosen'));
                } else {
                    ?><p>Dosen · <?= e(val('SELECT nama FROM dosen WHERE id_dosen=?', [$account['id_dosen']])) ?></p><?php
                } ?>
                <?php if (!$account) { arcField('Kata sandi, minimal 8 karakter', 'password', '', 'password', true, 'minlength="8" maxlength="72" autocomplete="new-password"'); } ?>
                <?php arcEnum('Status akun', 'aktif', [1 => 'Aktif', 0 => 'Nonaktif'], input('aktif', $account['aktif'] ?? 1)); ?>
                <?php arcFormButtons('Simpan akun', 'akun'); ?>
            </form>
        <?php } ?>
        </section><?php
    });
}

function arcPassword(): string
{
    $password = input('password');
    if (mb_strlen($password) < 8 || strlen($password) > 72 || str_contains($password, "\0")) {
        fail('Gunakan kata sandi minimal 8 karakter dengan panjang paling banyak 72 byte.');
    }
    return password_hash($password, PASSWORD_DEFAULT);
}

function arcSaveAccount(): void
{
    requireAdmin();
    $id = input('id') === '' ? 0 : uid();
    $account = $id ? row('SELECT * FROM akun WHERE id_akun=?', [$id]) : null;
    if ($id && !$account) { notFound(); }
    arcFormAction(function () use ($id, $account) {
        $username = strtolower(arcText('username', 'username', 80));
        if (!preg_match('/^[a-z0-9][a-z0-9._-]*$/D', $username)) {
            fail('Gunakan huruf, angka, titik, garis bawah, atau tanda hubung pada username.');
        }
        $role = $account['peran_akses'] ?? input('peran_akses');
        if (!in_array($role, ['DOSEN', 'PENGELOLA'], true)) { fail('Pilih peran akses yang sah.'); }
        $active = arcActiveValue();
        if (!$active && $id === (int) user()['id_akun']) { fail('Gunakan akun pengelola lain untuk menonaktifkan akun yang sedang dipakai.'); }
        $dosen = $role === 'DOSEN' ? ($account['id_dosen'] ?? arcId('id_dosen', 'dosen')) : null;
        $unit = $role === 'PENGELOLA' ? arcId('id_unit_pengelola', 'unit pengelola') : null;
        if ($unit && $unit !== (int) ($account['id_unit_pengelola'] ?? 0) && !val('SELECT 1 FROM unit WHERE id_unit=? AND aktif=1', [$unit])) { fail('Pilih unit pengelola yang aktif.'); }
        if (!$account && $dosen && !val('SELECT 1 FROM dosen WHERE id_dosen=? AND aktif=1', [$dosen])) { fail('Pilih dosen yang aktif.'); }
        try {
            if ($id) {
                run('UPDATE akun SET username=?,aktif=?,id_unit_pengelola=? WHERE id_akun=?', [$username, $active, $unit, $id]);
            } else {
                run('INSERT INTO akun (username,password_hash,peran_akses,aktif,id_dosen,id_unit_pengelola) VALUES (?,?,?,?,?,?)', [$username, arcPassword(), $role, $active, $dosen, $unit]);
            }
        } catch (PDOException $error) {
            if (arcUnique($error)) { fail('Username atau dosen sudah memiliki akun.'); }
            throw $error;
        }
        flash('Akun tersimpan.');
        go('akun');
    }, fn () => arcAccountForm($id ? 'ubah' : 'baru'));
}

function arcResetPassword(): void
{
    requireAdmin();
    $id = uid();
    if (!val('SELECT 1 FROM akun WHERE id_akun=?', [$id])) { notFound(); }
    arcFormAction(function () use ($id) {
        run('UPDATE akun SET password_hash=? WHERE id_akun=?', [arcPassword(), $id]);
        flash('Kata sandi akun diperbarui.');
        go('akun');
    }, fn () => arcAccountForm('sandi'));
}

function arcActiveValue(): int
{
    $value = input('aktif');
    if (!in_array($value, ['0', '1'], true)) { fail('Pilih status aktif atau nonaktif.'); }
    return (int) $value;
}

function arcReferenceTypes(): array
{
    return [
        'unit' => ['id_unit', 'Unit', ['nama' => 'Nama unit', 'jenis_unit' => 'Jenis unit'], ['nama', 'jenis_unit']],
        'dosen' => ['id_dosen', 'Dosen', ['nama' => 'Nama dosen', 'email' => 'Surel'], ['nama', 'email']],
        'periode' => ['id_periode', 'Periode', ['nama' => 'Nama periode', 'jenis_periode' => 'Jenis periode', 'tgl_awal' => 'Tanggal mulai', 'tgl_akhir' => 'Tanggal akhir'], ['nama', 'jenis_periode']],
        'jenis_sk' => ['id_jenis_sk', 'Jenis SK', ['nama' => 'Nama jenis SK', 'uraian' => 'Uraian'], ['nama']],
        'peran_tugas' => ['id_peran', 'Peran tugas', ['nama' => 'Nama peran', 'uraian' => 'Uraian'], ['nama']],
        'mata_kuliah' => ['kode_mk', 'Mata kuliah', ['kode_mk' => 'Kode mata kuliah', 'nama' => 'Nama mata kuliah', 'sks' => 'SKS'], ['nama', 'kode_mk']],
        'ruang' => ['id_ruang', 'Ruang', ['nama' => 'Nama ruang', 'gedung' => 'Gedung'], ['nama', 'gedung']],
        'kegiatan' => ['id_kegiatan', 'Kegiatan', ['nama' => 'Nama kegiatan', 'jenis_kegiatan' => 'Jenis kegiatan', 'tgl_mulai' => 'Tanggal mulai', 'tgl_selesai' => 'Tanggal selesai'], ['nama', 'jenis_kegiatan']],
    ];
}

function arcReferences(?string $forcedMode = null): void
{
    requireAdmin();
    $types = arcReferenceTypes();
    $kind = input('jenis', 'unit');
    if (!isset($types[$kind])) { notFound(); }
    [$pk, $label, $fields, $search] = $types[$kind];
    $mode = $forcedMode ?? input('mode');
    if ($mode !== '') {
        arcReferenceForm($kind, $pk, $label, $fields, $mode);
        return;
    }
    $q = arcSearch();
    $where = $q === '' ? '' : ' WHERE ' . implode(' OR ', array_map(fn ($col) => "$col LIKE ? ESCAPE '='", $search));
    $params = $q === '' ? [] : array_fill(0, count($search), arcLike($q));
    $total = (int) val("SELECT COUNT(*) FROM $kind $where", $params);
    $current = min(arcPageNumber(), max(1, (int) ceil($total / 20)));
    $offset = ($current - 1) * 20;
    $rows = all("SELECT * FROM $kind $where ORDER BY nama,$pk LIMIT 20 OFFSET $offset", $params);
    page('Referensi', function () use ($types, $kind, $pk, $label, $fields, $q, $rows, $total, $current) {
        ?><div class="stack">
        <nav aria-label="Kelompok referensi" class="actions">
            <?php foreach ($types as $key => $type) { arcLink('referensi', $type[1], ['jenis' => $key], $key === $kind ? 'btn btn-primary' : 'btn'); } ?>
        </nav>
        <form class="panel filter" method="get">
            <input type="hidden" name="hal" value="referensi"><input type="hidden" name="jenis" value="<?= e($kind) ?>">
            <?php arcField('Cari ' . strtolower($label), 'q', $q, 'search', false, 'maxlength="100"'); ?>
            <div class="actions"><button class="btn btn-primary">Cari</button><?php arcLink('referensi', 'Reset', ['jenis' => $kind], 'btn'); ?></div>
        </form>
        <section class="panel">
            <div class="section-head"><h2><?= e($label) ?></h2><?php arcLink('referensi', 'Tambah ' . strtolower($label), ['jenis' => $kind, 'mode' => 'baru'], 'btn btn-primary'); ?></div>
            <?php if (!$rows) { ?><p class="empty">Tidak ada data yang cocok.</p><?php } else { ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Daftar referensi"><table><thead><tr><?php foreach ($fields as $field) { ?><th scope="col"><?= e($field) ?></th><?php } ?>
                <?php if (array_key_exists('aktif', $rows[0])) { ?><th scope="col">Status</th><?php } ?><th scope="col">Aksi</th></tr></thead><tbody>
            <?php foreach ($rows as $item) { ?>
                <tr><?php foreach ($fields as $key => $field) { ?><td><?= str_starts_with($key, 'tgl_') ? arcDisplayDate($item[$key]) : e($item[$key] ?? '—') ?></td><?php } ?>
                    <?php if (array_key_exists('aktif', $item)) { ?><td><span class="badge"><?= $item['aktif'] ? 'Aktif' : 'Nonaktif' ?></span></td><?php } ?>
                    <td><div class="actions"><?php arcLink('referensi', 'Ubah', ['jenis' => $kind, 'mode' => 'ubah', 'id' => $item[$pk]]);
                        if ($kind === 'dosen') { arcLink('referensi', 'Afiliasi', ['jenis' => $kind, 'mode' => 'afiliasi', 'id' => $item[$pk]]); } ?></div></td></tr>
            <?php } ?></tbody></table></div>
            <?php arcPagination('referensi', ['jenis' => $kind, 'q' => $q], $total, $current); ?>
            <?php } ?>
        </section></div><?php
    });
}

function arcReferenceId(string $pk): int|string
{
    return $pk === 'kode_mk' ? (input('id') !== '' ? input('id') : notFound()) : uid();
}

function arcReferenceForm(string $table, string $pk, string $label, array $fields, string $mode): void
{
    if ($mode === 'afiliasi' && $table === 'dosen') { arcAffiliations(uid()); return; }
    if (!in_array($mode, ['baru', 'ubah'], true)) { notFound(); }
    $old = $mode === 'ubah' ? row("SELECT * FROM $table WHERE $pk=?", [arcReferenceId($pk)]) : null;
    if ($mode === 'ubah' && !$old) { notFound(); }
    $params = ['jenis' => $table] + ($old ? ['id' => $old[$pk]] : []);
    $title = ($old ? 'Ubah ' : 'Tambah ') . strtolower($label);
    page($title, function () use ($table, $old, $fields, $params) {
        ?><section class="panel stack">
        <?php arcFormError(); arcPost('simpan-referensi', $params); ?>
            <div class="form-grid">
            <?php foreach ($fields as $col => $caption) {
                $value = input($col, $old[$col] ?? '');
                if ($col === 'jenis_periode') {
                    arcEnum($caption, $col, ['SEMESTER' => 'Semester', 'TAHUNAN' => 'Tahunan'], $value);
                } elseif ($col === 'jenis_kegiatan') {
                    arcEnum($caption, $col, ['MENGAJAR' => 'Mengajar', 'NONMENGAJAR' => 'Nonmengajar'], $value);
                } elseif ($col === 'uraian') {
                    arcTextarea($caption, $col, $value, false);
                } elseif (str_starts_with($col, 'tgl_')) {
                    arcField($caption, $col, $value, 'date', $col !== 'tgl_selesai');
                } elseif ($col === 'kode_mk' && $old) {
                    ?><div class="field"><span><?= e($caption) ?></span><strong><?= e($old[$col]) ?></strong></div><?php
                } elseif ($col === 'sks') {
                    arcField($caption, $col, $value, 'number', true, 'min="1" max="255"');
                } else {
                    $limit = arcReferenceLimit($col);
                    arcField($caption, $col, $value, $col === 'email' ? 'email' : 'text', true, 'maxlength="' . $limit . '"');
                }
            } ?>
            <?php if (!in_array($table, ['kegiatan', 'periode'], true)) {
                arcEnum('Status', 'aktif', [1 => 'Aktif', 0 => 'Nonaktif'], input('aktif', $old['aktif'] ?? 1));
            } ?>
            </div>
            <?php if ($table === 'kegiatan') { arcOrganizers((int) ($old['id_kegiatan'] ?? 0)); } ?>
            <?php arcFormButtons('Simpan', 'referensi', ['jenis' => $table]); ?>
        </form></section><?php
    });
}

function arcReferenceLimit(string $col): int
{
    return match ($col) { 'email' => 254, 'kode_mk' => 20, 'jenis_unit' => 80, default => 200 };
}

function arcSaveReference(): void
{
    requireAdmin();
    $types = arcReferenceTypes();
    $table = input('jenis');
    if (!isset($types[$table])) { notFound(); }
    if ($table === 'dosen' && input('mode') === 'afiliasi') { arcSaveAffiliation(); return; }
    [$pk, , $fields] = $types[$table];
    $edit = input('id') !== '';
    $id = $edit ? arcReferenceId($pk) : null;
    $old = $edit ? row("SELECT * FROM $table WHERE $pk=?", [$id]) : null;
    if ($edit && !$old) { notFound(); }
    arcFormAction(function () use ($table, $pk, $id, $fields, $old) {
        $values = [];
        foreach ($fields as $col => $label) {
            if ($col === $pk && $old) { continue; }
            $values[$col] = match ($col) {
                'tgl_awal', 'tgl_akhir', 'tgl_mulai' => arcDate($col, strtolower($label)),
                'tgl_selesai' => arcDate($col, 'tanggal selesai', false),
                'uraian' => arcText($col, 'uraian', 2000, false) ?: null,
                default => arcText($col, strtolower($label), arcReferenceLimit($col)),
            };
        }
        if (!in_array($table, ['kegiatan', 'periode'], true)) { $values['aktif'] = arcActiveValue(); }
        arcValidateReference($table, $values);
        try {
            tx(function () use ($table, $pk, $id, $values) {
                if ($table === 'periode') { arcPeriodConstraints($id, $values); }
                if ($table === 'kegiatan' && $id) {
                    $activity = arcLockRows('kegiatan', 'id_kegiatan', [$id])[0];
                    if ($activity['jenis_kegiatan'] !== $values['jenis_kegiatan'] && val('SELECT 1 FROM penugasan WHERE id_kegiatan=? LIMIT 1', [$id])) {
                        fail('Kegiatan yang sudah memiliki penugasan tetap memakai jenis kegiatan semula.');
                    }
                }
                $columns = array_keys($values);
                if ($id !== null) {
                    $assign = implode(',', array_map(fn ($col) => "$col=?", $columns));
                    run("UPDATE $table SET $assign WHERE $pk=?", [...array_values($values), $id]);
                    $saved = $id;
                } else {
                    run("INSERT INTO $table (" . implode(',', $columns) . ') VALUES (' . arcMarks($columns) . ')', array_values($values));
                    $saved = (int) db()->lastInsertId();
                }
                if ($table === 'kegiatan') { arcSaveOrganizers((int) $saved); }
            });
        } catch (PDOException $error) {
            if (arcUnique($error)) { fail('Kode, nama, atau surel ini sudah digunakan. Periksa data referensi yang ada.'); }
            throw $error;
        }
        flash('Data referensi tersimpan.');
        go('referensi', ['jenis' => $table]);
    }, fn () => arcReferences($edit ? 'ubah' : 'baru'));
}

function arcValidateReference(string $table, array $values): void
{
    if ($table === 'dosen' && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) { fail('Isi surel dosen yang sah.'); }
    if ($table === 'mata_kuliah' && (!ctype_digit($values['sks']) || (int) $values['sks'] < 1 || (int) $values['sks'] > 255)) { fail('SKS harus berupa angka 1–255.'); }
    if ($table === 'periode' && (!in_array($values['jenis_periode'], ['TAHUNAN', 'SEMESTER'], true) || $values['tgl_akhir'] < $values['tgl_awal'])) {
        fail('Periksa jenis periode dan pastikan tanggal akhir tidak mendahului tanggal mulai.');
    }
    if ($table === 'kegiatan' && (!in_array($values['jenis_kegiatan'], ['MENGAJAR', 'NONMENGAJAR'], true) || ($values['tgl_selesai'] && $values['tgl_selesai'] < $values['tgl_mulai']))) {
        fail('Periksa jenis kegiatan dan pastikan tanggal selesai tidak mendahului tanggal mulai.');
    }
}

function arcPeriodConstraints(?int $id, array $values): void
{
    $periods = all('SELECT * FROM periode ORDER BY id_periode FOR UPDATE');
    foreach ($periods as $period) {
        if ((int) $period['id_periode'] === $id) {
            $changedType = $values['jenis_periode'] !== $period['jenis_periode'];
            $changedRange = $values['tgl_awal'] !== $period['tgl_awal'] || $values['tgl_akhir'] !== $period['tgl_akhir'];
            if ($changedType && val('SELECT 1 FROM kelas_kuliah WHERE id_periode=? LIMIT 1', [$id])) {
                fail('Periode kelas harus tetap bertipe semester.');
            }
            if ($changedRange) {
                all('SELECT j.id_jadwal FROM jadwal_mengajar j JOIN kelas_kuliah k ON k.id_kelas=j.id_kelas WHERE k.id_periode=? ORDER BY j.id_jadwal FOR UPDATE OF j', [$id]);
                if (val('SELECT 1 FROM pertemuan_kuliah t JOIN jadwal_mengajar j ON j.id_jadwal=t.id_jadwal JOIN kelas_kuliah k ON k.id_kelas=j.id_kelas WHERE k.id_periode=? AND (t.tgl_aktual<? OR t.tgl_aktual>?) LIMIT 1 FOR UPDATE OF t',
                    [$id, $values['tgl_awal'], $values['tgl_akhir']])) {
                    fail('Rentang periode harus mencakup semua pertemuan yang sudah tercatat.');
                }
            }
            continue;
        }
        if ($values['jenis_periode'] === 'SEMESTER' && $period['jenis_periode'] === 'SEMESTER' && $period['tgl_awal'] <= $values['tgl_akhir'] && $period['tgl_akhir'] >= $values['tgl_awal']) {
            fail('Rentang semester bertabrakan dengan ' . $period['nama'] . '.');
        }
    }
}

function arcOrganizers(int $id): void
{
    $used = array_column(all('SELECT id_unit,peran_unit FROM penyelenggara_kegiatan WHERE id_kegiatan=?', [$id]), 'peran_unit', 'id_unit');
    $selection = post() ? arcSelected('unit') : [];
    $roles = is_array($_POST['peran_unit'] ?? null) ? $_POST['peran_unit'] : [];
    $units = all('SELECT u.id_unit,u.nama FROM unit u WHERE aktif=1 OR EXISTS (SELECT 1 FROM penyelenggara_kegiatan p WHERE p.id_kegiatan=? AND p.id_unit=u.id_unit) ORDER BY u.nama,u.id_unit', [$id]);
    ?>
    <fieldset class="checks"><legend>Unit penyelenggara</legend>
        <?php if (!$units) { ?><p class="muted">Tambahkan unit aktif sebelum menyimpan kegiatan.</p><?php } ?>
        <?php foreach ($units as $unit) {
            $key = (int) $unit['id_unit'];
            $recorded = isset($used[$key]);
            $role = $roles[$key] ?? $used[$key] ?? '';
            ?>
            <div>
                <label><input type="checkbox" name="unit[]" value="<?= $key ?>"<?= ($recorded || in_array($key, $selection, true)) ? ' checked' : '' ?><?= $recorded ? ' disabled' : '' ?>> <?= e($unit['nama']) ?></label>
                <?php arcField('Peran unit ' . $unit['nama'], "peran_unit[$key]", is_scalar($role) ? (string) $role : '', 'text', false, 'maxlength="200" placeholder="Penyelenggara"'); ?>
            </div>
        <?php } ?>
    </fieldset>
    <?php
}

function arcSaveOrganizers(int $id): void
{
    $old = array_column(all('SELECT id_unit,peran_unit FROM penyelenggara_kegiatan WHERE id_kegiatan=?', [$id]), 'peran_unit', 'id_unit');
    $keys = array_values(array_unique([...array_keys($old), ...ids('unit')]));
    if (!$keys) { fail('Pilih sedikitnya satu unit penyelenggara.'); }
    $units = arcLockRows('unit', 'id_unit', $keys);
    if (count($units) !== count($keys)) { fail('Pilih unit penyelenggara yang terdaftar.'); }
    $roles = is_array($_POST['peran_unit'] ?? null) ? $_POST['peran_unit'] : [];
    foreach ($units as $unit) {
        $key = $unit['id_unit'];
        if (!$unit['aktif'] && !isset($old[$key])) { fail('Pilih unit penyelenggara yang aktif.'); }
        $role = $roles[$key] ?? $old[$key] ?? '';
        if (!is_scalar($role) || mb_strlen((string) $role) > 200) { fail('Isi peran unit dengan maksimal 200 karakter.'); }
        $role = trim((string) $role) ?: 'Penyelenggara';
        run('INSERT INTO penyelenggara_kegiatan (id_kegiatan,id_unit,peran_unit) VALUES (?,?,?) ON DUPLICATE KEY UPDATE peran_unit=?', [$id, $key, $role, $role]);
    }
}

function arcAffiliations(int $dosen): void
{
    $person = row('SELECT id_dosen,nama FROM dosen WHERE id_dosen=?', [$dosen]);
    if (!$person) { notFound(); }
    $data = all('SELECT a.*,u.nama FROM afiliasi_dosen a JOIN unit u ON u.id_unit=a.id_unit WHERE a.id_dosen=? ORDER BY u.nama,u.id_unit', [$dosen]);
    $edit = arcFilterId('unit');
    $saved = $edit ? row('SELECT * FROM afiliasi_dosen WHERE id_dosen=? AND id_unit=?', [$dosen, $edit]) : null;
    $units = all('SELECT id_unit,nama FROM unit WHERE aktif=1 OR id_unit=? ORDER BY nama', [$edit]);
    page('Afiliasi dosen', function () use ($person, $data, $saved, $units, $dosen) {
        ?><div class="stack"><section class="panel">
        <h2><?= e($person['nama']) ?></h2>
        <?php if (!$data) { ?><p class="empty">Belum ada afiliasi.</p><?php } else { ?>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Afiliasi dosen"><table><thead><tr><th scope="col">Unit</th><th scope="col">Mulai</th><th scope="col">Selesai</th><th scope="col">Aksi</th></tr></thead><tbody>
        <?php foreach ($data as $item) { ?><tr><td><?= e($item['nama']) ?></td><td><?= arcDisplayDate($item['mulai']) ?></td><td><?= arcDisplayDate($item['selesai']) ?></td>
            <td><?php arcLink('referensi', 'Ubah', ['jenis' => 'dosen', 'mode' => 'afiliasi', 'id' => $dosen, 'unit' => $item['id_unit']]); ?></td></tr><?php } ?>
        </tbody></table></div><?php } ?>
        </section><section class="panel">
        <h2><?= $saved ? 'Ubah afiliasi' : 'Tambah afiliasi' ?></h2>
        <?php arcFormError(); arcPost('simpan-referensi', ['jenis' => 'dosen', 'mode' => 'afiliasi', 'id' => $dosen]); ?>
            <?php arcSelect('Unit', 'unit', $units, 'id_unit', 'nama', input('unit', $saved['id_unit'] ?? '')); ?>
            <div class="form-grid"><?php arcField('Tanggal mulai', 'mulai', input('mulai', $saved['mulai'] ?? ''), 'date'); arcField('Tanggal selesai', 'selesai', input('selesai', $saved['selesai'] ?? ''), 'date', false); ?></div>
            <?php arcFormButtons('Simpan afiliasi', 'referensi', ['jenis' => 'dosen']); ?>
        </form></section></div><?php
    });
}

function arcSaveAffiliation(): void
{
    $id = uid();
    if (!val('SELECT 1 FROM dosen WHERE id_dosen=?', [$id])) { notFound(); }
    arcFormAction(function () use ($id) {
        $unit = arcId('unit', 'unit');
        $start = arcDate('mulai', 'tanggal mulai');
        $end = arcDate('selesai', 'tanggal selesai', false);
        if ($end && $end < $start) { fail('Tanggal selesai tidak dapat mendahului tanggal mulai.'); }
        if (!val('SELECT 1 FROM unit u WHERE u.id_unit=? AND (u.aktif=1 OR EXISTS(SELECT 1 FROM afiliasi_dosen a WHERE a.id_unit=u.id_unit AND a.id_dosen=?))', [$unit, $id])) {
            fail('Pilih unit yang terdaftar.');
        }
        run('INSERT INTO afiliasi_dosen (id_dosen,id_unit,mulai,selesai) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE mulai=?,selesai=?', [$id, $unit, $start, $end, $start, $end]);
        flash('Afiliasi dosen tersimpan.');
        go('referensi', ['jenis' => 'dosen', 'mode' => 'afiliasi', 'id' => $id]);
    }, fn () => arcAffiliations($id));
}
