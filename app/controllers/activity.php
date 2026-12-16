<?php

declare(strict_types=1);

require ROOT_DIR . '/app/views/activity.php';

function activityText(string $name, string $label, int $maximum, bool $required = true): string
{
    $value = trim(input($name));
    if (($required && $value === '') || mb_strlen($value) > $maximum) {
        fail("Isi {$label} dengan paling banyak {$maximum} karakter.");
    }
    return $value;
}

function activityDate(string $name, string $label): string
{
    $value = input($name);
    if (!validDate($value)) {
        fail("Pilih {$label} yang valid.");
    }
    return $value;
}

function activityPaging(string $countSql, string $listSql, array $params): array
{
    $total = (int) val($countSql, $params);
    $last = max(1, (int) ceil($total / 20));
    $page = min($last, positiveId(input('halaman')) ?: 1);
    $offset = ($page - 1) * 20;
    return [all($listSql . " LIMIT 20 OFFSET $offset", $params), $page, $last];
}

function activitySubmit(callable $save, callable $render): void
{
    try {
        $save();
    } catch (DomainException $problem) {
        if ($problem->getCode() !== 422) {
            throw $problem;
        }
        http_response_code(422);
        $render($problem->getMessage());
    }
}

function activitySlot(int $id, bool $lock = false): array
{
    $slot = row(
        'SELECT j.*, k.nama_kelas, k.kelompok, m.nama AS mata_kuliah, pe.nama AS semester,
                pe.tgl_awal, pe.tgl_akhir
         FROM jadwal_mengajar j JOIN kelas_kuliah k ON k.id_kelas = j.id_kelas
         JOIN mata_kuliah m ON m.kode_mk = k.kode_mk JOIN periode pe ON pe.id_periode = k.id_periode
         WHERE j.id_jadwal = ?' . ($lock ? ' FOR UPDATE OF j' : ''), [$id]
    ) ?? notFound();
    if (!admin() && !val(
        'SELECT 1 FROM alokasi_mengajar a JOIN penugasan p ON p.id_penugasan = a.id_penugasan
         WHERE a.id_jadwal = ? AND p.id_dosen = ? LIMIT 1', [$id, user()['id_dosen']]
    )) {
        notFound();
    }
    return $slot;
}

function meetingActors(int $slotId, string $date, bool $lock = false): array
{
    return all(
        'SELECT p.id_penugasan, p.id_dosen, d.nama, r.nama AS peran
         FROM alokasi_mengajar a JOIN penugasan p ON p.id_penugasan = a.id_penugasan
         JOIN dosen d ON d.id_dosen = p.id_dosen JOIN peran_tugas r ON r.id_peran = p.id_peran
         WHERE a.id_jadwal = ? AND p.mulai_berlaku <= ? AND (p.akhir_berlaku IS NULL OR p.akhir_berlaku >= ?)
         ORDER BY d.nama, p.id_penugasan' . ($lock ? ' FOR UPDATE OF a, p' : ''), [$slotId, $date, $date]
    );
}

function meetingIndex(string $error = ''): void
{
    $slotId = positiveId(input('id_jadwal'));
    if (!$slotId) {
        if (input('id_jadwal') !== '') {
            notFound();
        }
        $params = [];
        $where = '';
        if (!admin()) {
            $where = 'WHERE EXISTS (SELECT 1 FROM alokasi_mengajar a JOIN penugasan p ON p.id_penugasan = a.id_penugasan WHERE a.id_jadwal = j.id_jadwal AND p.id_dosen = ?)';
            $params[] = user()['id_dosen'];
        }
        $from = 'FROM jadwal_mengajar j JOIN kelas_kuliah k ON k.id_kelas = j.id_kelas JOIN mata_kuliah m ON m.kode_mk = k.kode_mk JOIN periode pe ON pe.id_periode = k.id_periode ';
        [$slots, $number, $last] = activityPaging(
            'SELECT COUNT(*) ' . $from . $where,
            'SELECT j.*, k.nama_kelas, k.kelompok, m.nama AS mata_kuliah, pe.nama AS semester ' . $from . $where . ' ORDER BY pe.tgl_awal DESC, m.nama, j.hari, j.jam_mulai, j.id_jadwal',
            $params
        );
        page('Pertemuan', static fn () => meetingSlotsView($slots, $number, $last));
        return;
    }
    $slot = activitySlot($slotId);
    $date = input('tgl_aktual');
    $eligible = !admin() && validDate($date) && $date >= $slot['tgl_awal'] && $date <= $slot['tgl_akhir'];
    $actors = $eligible ? meetingActors($slotId, $date) : [];
    $record = $eligible ? row('SELECT id_pertemuan FROM pertemuan_kuliah WHERE id_jadwal = ? AND tgl_aktual = ?', [$slotId, $date]) : null;
    if ($date !== '' && !$eligible && !admin() && $error === '') {
        $error = 'Pilih tanggal aktual di dalam semester kelas.';
    }
    [$meetings, $number, $last] = activityPaging(
        'SELECT COUNT(*) FROM pertemuan_kuliah WHERE id_jadwal = ?',
        'SELECT t.*, (SELECT COUNT(*) FROM pelaksana_pertemuan pp WHERE pp.id_pertemuan = t.id_pertemuan) AS jumlah_pelaksana
         FROM pertemuan_kuliah t WHERE t.id_jadwal = ? ORDER BY t.tgl_aktual DESC, t.id_pertemuan DESC', [$slotId]
    );
    page('Pertemuan ' . $slot['mata_kuliah'], static fn () => meetingHistoryView($slot, $date, $actors, $record, $meetings, $number, $last, $error));
}

function meetingDetail(): void
{
    $id = uid();
    $meeting = row('SELECT * FROM pertemuan_kuliah WHERE id_pertemuan = ?', [$id]) ?? notFound();
    $slot = activitySlot((int) $meeting['id_jadwal']);
    $people = all(
        'SELECT d.nama, p.id_dosen, r.nama AS peran FROM pelaksana_pertemuan x
         JOIN penugasan p ON p.id_penugasan = x.id_penugasan JOIN dosen d ON d.id_dosen = p.id_dosen
         JOIN peran_tugas r ON r.id_peran = p.id_peran WHERE x.id_pertemuan = ? ORDER BY d.nama, p.id_penugasan', [$id]
    );
    $mayClose = !admin() && in_array((int) user()['id_dosen'], array_map('intval', array_column($people, 'id_dosen')), true);
    page('Detail pertemuan', static fn () => meetingDetailView($meeting, $slot, $people, $mayClose));
}

function meetingCreate(): void
{
    requireDosen();
    activitySubmit(static function (): void {
        $slotId = uid('id_jadwal');
        activitySlot($slotId);
        $date = activityDate('tgl_aktual', 'tanggal aktual');
        $topic = activityText('topik', 'topik', 200);
        $selected = ids('pelaksana');
        [$id, $created] = tx(static function () use ($slotId, $date, $topic, $selected): array {
            $slot = activitySlot($slotId, true);
            $existing = val('SELECT id_pertemuan FROM pertemuan_kuliah WHERE id_jadwal = ? AND tgl_aktual = ? FOR UPDATE', [$slotId, $date]);
            if ($existing) {
                return [(int) $existing, false];
            }
            if ($date < $slot['tgl_awal'] || $date > $slot['tgl_akhir']) {
                fail('Tanggal aktual harus berada di dalam semester kelas.');
            }
            $actors = array_column(meetingActors($slotId, $date, true), null, 'id_penugasan');
            if (!$selected || array_diff($selected, array_keys($actors))) {
                fail('Pilih pelaksana yang teralokasi dan bertugas pada tanggal aktual.');
            }
            $present = array_intersect_key($actors, array_fill_keys($selected, true));
            if (!in_array((int) user()['id_dosen'], array_map('intval', array_column($present, 'id_dosen')), true)) {
                fail('Sertakan diri Anda sebagai pelaksana yang hadir.');
            }
            run("INSERT INTO pertemuan_kuliah (id_jadwal, tgl_aktual, topik, status_pelaksanaan) VALUES (?, ?, ?, 'BERLANGSUNG')", [$slotId, $date, $topic]);
            $id = (int) db()->lastInsertId();
            foreach ($selected as $task) {
                run('INSERT INTO pelaksana_pertemuan (id_pertemuan, id_penugasan) VALUES (?, ?)', [$id, $task]);
            }
            return [$id, true];
        });
        flash($created ? 'Pertemuan dicatat.' : 'Pertemuan untuk tanggal ini sudah tercatat.', $created ? 'success' : 'info');
        go('pertemuan-detail', ['id' => $id]);
    }, 'meetingIndex');
}

function meetingClose(): void
{
    requireDosen();
    $id = uid();
    tx(static function () use ($id): void {
        $meeting = row('SELECT status_pelaksanaan FROM pertemuan_kuliah WHERE id_pertemuan = ? FOR UPDATE', [$id]) ?? notFound();
        if (!val(
            'SELECT 1 FROM pelaksana_pertemuan x JOIN penugasan p ON p.id_penugasan = x.id_penugasan WHERE x.id_pertemuan = ? AND p.id_dosen = ? LIMIT 1',
            [$id, user()['id_dosen']]
        )) {
            notFound();
        }
        if ($meeting['status_pelaksanaan'] !== 'BERLANGSUNG') {
            fail('Pertemuan sudah ditutup.', 409);
        }
        run("UPDATE pertemuan_kuliah SET status_pelaksanaan = 'SELESAI' WHERE id_pertemuan = ?", [$id]);
    });
    flash('Pertemuan ditandai selesai.');
    go('pertemuan-detail', ['id' => $id]);
}

function evidenceSelectTasks(): array
{
    return all(
        "SELECT p.id_penugasan, CONCAT(k.nama, ' · ', r.nama, ' · ', pe.nama) AS label
         FROM penugasan p JOIN kegiatan k ON k.id_kegiatan = p.id_kegiatan JOIN peran_tugas r ON r.id_peran = p.id_peran
         JOIN periode pe ON pe.id_periode = p.id_periode WHERE p.id_dosen = ? ORDER BY pe.tgl_awal DESC, k.nama, p.id_penugasan",
        [user()['id_dosen']]
    );
}

function evidenceList(): void
{
    $search = mb_substr(trim(input('q')), 0, 100);
    $task = input('id_penugasan') === '' ? 0 : uid('id_penugasan');
    $params = [];
    $where = [];
    if ($task && !val('SELECT 1 FROM penugasan WHERE id_penugasan = ? AND (? = 1 OR id_dosen = ?)', [$task, (int) admin(), user()['id_dosen']])) {
        notFound();
    }
    if ($task) {
        $where[] = 'EXISTS (SELECT 1 FROM bukti_penugasan x WHERE x.id_bukti = b.id_bukti AND x.id_penugasan = ?)';
        $params[] = $task;
    }
    if (!admin()) {
        $where[] = '(b.id_pengunggah = ? OR EXISTS (SELECT 1 FROM bukti_penugasan x JOIN penugasan p ON p.id_penugasan = x.id_penugasan WHERE x.id_bukti = b.id_bukti AND p.id_dosen = ?))';
        array_push($params, user()['id_dosen'], user()['id_dosen']);
    }
    if ($search !== '') {
        $where[] = 'LOCATE(?, b.judul) > 0';
        $params[] = $search;
    }
    $from = ' FROM bukti_kegiatan b JOIN dosen d ON d.id_dosen = b.id_pengunggah' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
    [$items, $number, $last] = activityPaging('SELECT COUNT(*)' . $from, 'SELECT b.*, d.nama AS pengunggah' . $from . ' ORDER BY b.tgl_kegiatan DESC, b.id_bukti DESC', $params);
    page('Bukti kegiatan', static fn () => evidenceListView($items, $search, $task, $number, $last));
}

function evidenceNew(string $error = ''): void
{
    requireDosen();
    $tasks = evidenceSelectTasks();
    page('Tambah bukti', static fn () => evidenceNewView($tasks, $error));
}

function evidenceCreate(): void
{
    requireDosen();
    activitySubmit(static function (): void {
        once('bukti-baru');
        $title = activityText('judul', 'judul bukti', 200);
        $date = activityDate('tgl_kegiatan', 'tanggal kegiatan');
        $tasks = ids('penugasan');
        if (!$tasks || array_diff($tasks, array_column(evidenceSelectTasks(), 'id_penugasan'))) {
            fail('Pilih sedikitnya satu penugasan milik Anda.');
        }
        $id = tx(static function () use ($title, $date, $tasks): int {
            $file = upload('berkas', 'bukti');
            run('INSERT INTO bukti_kegiatan (id_pengunggah, judul, tgl_kegiatan, kunci_file, nama_asli, mime, ukuran_byte) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [user()['id_dosen'], $title, $date, ...array_values($file)]);
            $id = (int) db()->lastInsertId();
            foreach ($tasks as $task) {
                run('INSERT INTO bukti_penugasan (id_bukti, id_penugasan) VALUES (?, ?)', [$id, $task]);
            }
            return $id;
        });
        flash('Bukti kegiatan tersimpan.');
        go('bukti-detail', ['id' => $id]);
    }, 'evidenceNew');
}

function evidenceCandidates(int $id): array
{
    return all(
        "SELECT p.id_penugasan, CONCAT(d.nama, ' · ', k.nama, ' · ', r.nama, ' · ', pe.nama) AS label
         FROM penugasan p JOIN dosen d ON d.id_dosen = p.id_dosen JOIN kegiatan k ON k.id_kegiatan = p.id_kegiatan
         JOIN peran_tugas r ON r.id_peran = p.id_peran JOIN periode pe ON pe.id_periode = p.id_periode
         WHERE EXISTS (SELECT 1 FROM bukti_penugasan x JOIN penugasan awal ON awal.id_penugasan = x.id_penugasan
                       WHERE x.id_bukti = ? AND awal.id_kegiatan = p.id_kegiatan)
         AND NOT EXISTS (SELECT 1 FROM bukti_penugasan x WHERE x.id_bukti = ? AND x.id_penugasan = p.id_penugasan)
         ORDER BY d.nama, k.nama, p.id_penugasan", [$id, $id]
    );
}

function evidenceDetail(string $error = ''): void
{
    $id = uid();
    if (!evidenceAccess($id)) {
        notFound();
    }
    $item = row('SELECT b.*, d.nama AS pengunggah FROM bukti_kegiatan b JOIN dosen d ON d.id_dosen = b.id_pengunggah WHERE b.id_bukti = ?', [$id]) ?? notFound();
    $links = all(
        'SELECT p.id_penugasan, k.nama AS kegiatan, d.nama AS dosen FROM bukti_penugasan x
         JOIN penugasan p ON p.id_penugasan = x.id_penugasan JOIN kegiatan k ON k.id_kegiatan = p.id_kegiatan
         JOIN dosen d ON d.id_dosen = p.id_dosen WHERE x.id_bukti = ? AND (? = 1 OR p.id_dosen = ?) ORDER BY d.nama, k.nama, p.id_penugasan',
        [$id, (int) admin(), user()['id_dosen']]
    );
    $candidates = admin() ? evidenceCandidates($id) : [];
    page('Detail bukti', static fn () => evidenceDetailView($item, $links, $candidates, $error));
}

function evidenceLink(): void
{
    requireAdmin();
    $id = uid();
    activitySubmit(static function () use ($id): void {
        $tasks = ids('penugasan');
        tx(static function () use ($id, $tasks): void {
            row('SELECT id_bukti FROM bukti_kegiatan WHERE id_bukti = ? FOR UPDATE', [$id]) ?? notFound();
            if (!$tasks || array_diff($tasks, array_column(evidenceCandidates($id), 'id_penugasan'))) {
                fail('Pilih penugasan baru dari kegiatan yang sama.');
            }
            foreach ($tasks as $task) {
                run('INSERT INTO bukti_penugasan (id_bukti, id_penugasan) VALUES (?, ?)', [$id, $task]);
            }
        });
        flash('Bukti ditautkan ke penugasan terpilih.');
        go('bukti-detail', ['id' => $id]);
    }, 'evidenceDetail');
}

function correctionIndex(): void
{
    $status = input('status');
    $params = [];
    $where = [];
    if (!admin()) {
        $where[] = 'c.id_dosen = ?';
        $params[] = user()['id_dosen'];
    }
    if (in_array($status, ['DIAJUKAN', 'DIPROSES', 'SELESAI', 'DITOLAK'], true)) {
        $where[] = 'c.status = ?';
        $params[] = $status;
    }
    $from = ' FROM pengajuan_koreksi c JOIN dosen d ON d.id_dosen = c.id_dosen JOIN versi_sk v ON v.id_versi = c.id_versi
              JOIN surat_keputusan s ON s.id_sk = v.id_sk' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
    [$items, $number, $last] = activityPaging('SELECT COUNT(*)' . $from,
        'SELECT c.*, d.nama, s.nomor_sk, v.no_versi' . $from . ' ORDER BY c.diajukan_pada DESC, c.id_koreksi DESC', $params);
    page('Koreksi arsip', static fn () => correctionListView($items, $status, $number, $last));
}

function correctionVersion(int $id): array
{
    if (!skAccess($id)) {
        notFound();
    }
    return row('SELECT v.id_versi, v.no_versi, s.nomor_sk, s.perihal FROM versi_sk v JOIN surat_keputusan s ON s.id_sk = v.id_sk WHERE v.id_versi = ?', [$id]) ?? notFound();
}

function correctionTasks(int $versionId): array
{
    return all(
        "SELECT p.id_penugasan, CONCAT(k.nama, ' · ', r.nama) AS label FROM dasar_penugasan b
         JOIN penugasan p ON p.id_penugasan = b.id_penugasan JOIN kegiatan k ON k.id_kegiatan = p.id_kegiatan
         JOIN peran_tugas r ON r.id_peran = p.id_peran WHERE b.id_versi = ? AND p.id_dosen = ? ORDER BY k.nama, p.id_penugasan", [$versionId, user()['id_dosen']]
    );
}

function correctionNew(string $error = ''): void
{
    requireDosen();
    $id = input('id_versi') === '' ? 0 : uid('id_versi');
    $version = $id ? correctionVersion($id) : null;
    $tasks = $id ? correctionTasks($id) : [];
    $versions = $id ? [] : correctionVersionChoices((int) user()['id_dosen']);
    page('Ajukan koreksi', static fn () => correctionNewView($version, $tasks, $versions, $error));
}

function correctionVersionChoices(int $lecturer): array
{
    $reviewVersions = array_unique(iterator_to_array(reviewSnapshotFileIds($lecturer, 'sk'), false));
    $sourceOptions = $reviewVersions ? ' OR v.id_versi IN (' . implode(', ', array_fill(0, count($reviewVersions), '?')) . ')' : '';
    return all(
        "SELECT v.id_versi, CONCAT(s.nomor_sk, ' · v', v.no_versi, ' · ', s.perihal) AS label
         FROM versi_sk v JOIN surat_keputusan s ON s.id_sk = v.id_sk
         WHERE EXISTS (SELECT 1 FROM distribusi_sk x WHERE x.id_versi = v.id_versi AND x.id_dosen = ?)
         OR EXISTS (SELECT 1 FROM dasar_penugasan x JOIN penugasan p ON p.id_penugasan = x.id_penugasan WHERE x.id_versi = v.id_versi AND p.id_dosen = ?)"
         . $sourceOptions . ' ORDER BY s.tgl_penetapan DESC, s.nomor_sk, v.no_versi DESC',
        [$lecturer, $lecturer, ...$reviewVersions]
    );
}

function correctionCreate(): void
{
    requireDosen();
    activitySubmit(static function (): void {
        $version = uid('id_versi');
        correctionVersion($version);
        once('koreksi-' . $version);
        $body = activityText('uraian', 'uraian koreksi', 4000);
        $selected = ids('penugasan');
        $tasks = array_column(correctionTasks($version), 'id_penugasan');
        if (array_diff($selected, $tasks)) {
            fail('Pilih penugasan yang tercantum pada versi ini dan menjadi tugas Anda.');
        }
        $id = tx(static function () use ($version, $body, $selected): int {
            run("INSERT INTO pengajuan_koreksi (id_dosen, id_versi, uraian, diajukan_pada, status) VALUES (?, ?, ?, UTC_TIMESTAMP(), 'DIAJUKAN')", [user()['id_dosen'], $version, $body]);
            $id = (int) db()->lastInsertId();
            foreach ($selected as $task) {
                $submitted = $_POST['perubahan'][$task] ?? '';
                if (!is_string($submitted)) {
                    fail('Rincian per penugasan tidak valid.');
                }
                $detail = trim($submitted);
                if (mb_strlen($detail) > 4000) {
                    fail('Rincian per penugasan maksimal 4.000 karakter.');
                }
                run('INSERT INTO rincian_koreksi (id_koreksi, id_penugasan, perubahan_diminta) VALUES (?, ?, ?)', [$id, $task, $detail === '' ? $body : $detail]);
            }
            return $id;
        });
        flash('Koreksi diajukan ke pengelola.');
        go('koreksi-detail', ['id' => $id]);
    }, 'correctionNew');
}

function correctionGet(int $id, bool $lock = false): array
{
    return row(
        'SELECT c.*, d.nama, s.id_sk, s.nomor_sk, s.perihal, v.no_versi
         FROM pengajuan_koreksi c JOIN dosen d ON d.id_dosen = c.id_dosen JOIN versi_sk v ON v.id_versi = c.id_versi
         JOIN surat_keputusan s ON s.id_sk = v.id_sk WHERE c.id_koreksi = ? AND (? = 1 OR c.id_dosen = ?)' . ($lock ? ' FOR UPDATE OF c' : ''),
        [$id, (int) admin(), user()['id_dosen']]
    ) ?? notFound();
}

function correctionDetail(string $error = ''): void
{
    $id = uid();
    $item = correctionGet($id);
    $tasks = all('SELECT x.*, p.uraian, k.nama AS kegiatan FROM rincian_koreksi x JOIN penugasan p ON p.id_penugasan = x.id_penugasan
                  JOIN kegiatan k ON k.id_kegiatan = p.id_kegiatan WHERE x.id_koreksi = ? ORDER BY p.id_penugasan', [$id]);
    $answers = all('SELECT t.*, u.nama AS unit FROM tanggapan_koreksi t JOIN unit u ON u.id_unit = t.id_unit
                    WHERE t.id_koreksi = ? ORDER BY t.ditanggapi_pada, t.id_tanggapan', [$id]);
    page('Detail koreksi', static fn () => correctionDetailView($item, $tasks, $answers, $error));
}

function correctionStart(): void
{
    requireAdmin();
    $id = uid();
    tx(static function () use ($id): void {
        if (correctionGet($id, true)['status'] !== 'DIAJUKAN') {
            fail('Permintaan ini sudah mulai diproses atau telah ditutup.', 409);
        }
        run("UPDATE pengajuan_koreksi SET status = 'DIPROSES' WHERE id_koreksi = ?", [$id]);
    });
    flash('Koreksi mulai diproses.');
    go('koreksi-detail', ['id' => $id]);
}

function correctionRespond(): void
{
    requireAdmin();
    $id = uid();
    activitySubmit(static function () use ($id): void {
        $next = input('status');
        if (!in_array($next, ['DIPROSES', 'SELESAI', 'DITOLAK'], true)) {
            fail('Pilih hasil penanganan.');
        }
        $answer = activityText('isi', 'tanggapan unit', 4000);
        $reason = $next === 'DIPROSES' ? null : activityText('alasan_akhir', 'alasan keputusan', 2000);
        if ($next !== 'DIPROSES' && input('konfirmasi') !== '1') {
            fail('Centang konfirmasi untuk menutup koreksi.');
        }
        $subject = activityText('perihal_baru', 'perihal baru', 200, false);
        $updates = $_POST['uraian_baru'] ?? [];
        if (!is_array($updates)) {
            fail('Isian perubahan penugasan tidak valid.');
        }
        $updates = array_filter($updates, static fn ($value) => is_string($value) && trim($value) !== '');
        if (($subject !== '' || $updates) && $next !== 'SELESAI') {
            fail('Pilih Selesai untuk menyimpan perbaikan data.');
        }
        tx(static function () use ($id, $next, $answer, $reason, $subject, $updates): void {
            $item = correctionGet($id, true);
            if ($item['status'] !== 'DIPROSES') {
                fail('Status koreksi sudah berubah. Buka kembali detail koreksi.', 409);
            }
            if ($subject !== '') {
                run('UPDATE surat_keputusan SET perihal = ? WHERE id_sk = ?', [$subject, $item['id_sk']]);
            }
            if ($updates) {
                $allowed = array_column(all('SELECT id_penugasan FROM rincian_koreksi WHERE id_koreksi = ? ORDER BY id_penugasan', [$id]), 'id_penugasan');
                if (array_diff(array_keys($updates), $allowed)) {
                    fail('Penugasan yang diperbaiki harus tercantum pada pengajuan ini.');
                }
                ksort($updates, SORT_NUMERIC);
                foreach ($updates as $task => $description) {
                    if (mb_strlen(trim($description)) > 4000) {
                        fail('Uraian penugasan maksimal 4.000 karakter.');
                    }
                    run('UPDATE penugasan SET uraian = ? WHERE id_penugasan = ?', [trim($description), $task]);
                }
            }
            run('INSERT INTO tanggapan_koreksi (id_koreksi, id_unit, ditanggapi_pada, isi) VALUES (?, ?, UTC_TIMESTAMP(), ?)', [$id, user()['id_unit_pengelola'], $answer]);
            run('UPDATE pengajuan_koreksi SET status = ?, alasan_akhir = ? WHERE id_koreksi = ?', [$next, $reason, $id]);
        });
        flash($next === 'DIPROSES' ? 'Tanggapan dicatat.' : 'Keputusan akhir koreksi disimpan.');
        go('koreksi-detail', ['id' => $id]);
    }, 'correctionDetail');
}

return [
    'pertemuan' => 'meetingIndex', 'pertemuan-detail' => 'meetingDetail',
    'catat-pertemuan' => 'meetingCreate', 'tutup-pertemuan' => 'meetingClose',
    'bukti' => 'evidenceList', 'bukti-baru' => 'evidenceNew', 'bukti-detail' => 'evidenceDetail',
    'unggah-bukti' => 'evidenceCreate', 'tautkan-bukti' => 'evidenceLink',
    'koreksi' => 'correctionIndex', 'koreksi-baru' => 'correctionNew', 'koreksi-detail' => 'correctionDetail',
    'ajukan-koreksi' => 'correctionCreate', 'proses-koreksi' => 'correctionStart', 'tanggapi-koreksi' => 'correctionRespond',
];
