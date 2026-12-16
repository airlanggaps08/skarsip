<?php
declare(strict_types=1);

require_once __DIR__ . '/../views/report/screens.php';

final class ReportConflict extends DomainException
{
}

function reportGet(int $id): array
{
    return row(
        'SELECT l.*, d.nama AS dosen, p.nama AS periode, p.tgl_awal, p.tgl_akhir
         FROM laporan_kinerja l JOIN dosen d USING (id_dosen) JOIN periode p USING (id_periode)
         WHERE l.id_laporan = ?',
        [$id]
    ) ?? [];
}

function reportOwned(int $id): array
{
    $report = reportGet($id);
    if (!$report || (int) $report['id_dosen'] !== (int) (user()['id_dosen'] ?? 0)) {
        notFound();
    }
    return $report;
}

function reportLock(int $id): void
{
    if (!row('SELECT id_laporan FROM laporan_kinerja WHERE id_laporan = ? FOR UPDATE', [$id])) {
        notFound();
    }
}

function reportConflict(string $message): never
{
    throw new ReportConflict($message);
}

function reportExpectedRound(array $report): void
{
    if (input('putaran') !== (string) $report['putaran_terkini']) {
        reportConflict('Laporan sudah memasuki putaran lain. Buka kembali detail untuk melihat data terbaru.');
    }
}

function reportRole(array $report): string
{
    if (!$report) {
        notFound();
    }
    if (admin()) {
        if (!(int) $report['putaran_terkini']) {
            notFound();
        }
        return 'admin';
    }
    return (int) $report['id_dosen'] === (int) user()['id_dosen'] ? 'owner' : 'reviewer';
}

function reportRounds(array $report, string $role): array
{
    $query = 'SELECT p.*, d.nama AS pemeriksa FROM pemeriksaan_laporan p JOIN dosen d ON d.id_dosen = p.id_pemeriksa
              WHERE p.id_laporan = ?';
    $params = [$report['id_laporan']];
    if ($role === 'reviewer') {
        $query .= ' AND p.id_pemeriksa = ?';
        $params[] = user()['id_dosen'];
    }
    $rounds = array_column(all($query . ' ORDER BY p.putaran DESC', $params), null, 'putaran');
    if ($role !== 'reviewer' && $report['putaran_terkini'] && !isset($rounds[$report['putaran_terkini']])) {
        $rounds = [
            $report['putaran_terkini'] => [
                'putaran' => $report['putaran_terkini'], 'id_pemeriksaan' => null,
                'id_pemeriksa' => null, 'pemeriksa' => null, 'hasil' => null, 'komentar' => null,
                'ditugaskan_pada' => null, 'selesai_pada' => null,
            ],
        ] + $rounds;
    }
    return $rounds;
}

function reportRound(array $rounds): int
{
    $round = input('putaran') !== '' ? uid('putaran') : (int) array_key_first($rounds);
    if (!array_key_exists($round, $rounds)) {
        notFound();
    }
    return $round;
}

function reportSnapshotKey(int $id, int $round): string
{
    return $id . '-' . $round . '.json';
}

function reportReleaseOrphan(string $key): void
{
    $path = filePath('rekap', $key);
    if (!is_file($path)) {
        return;
    }
    $lastWrite = filemtime($path);
    if ($lastWrite === false || $lastWrite >= time() - 30) {
        reportConflict('Sisa penyimpanan putaran masih baru. Buka kembali detail dan ulangi setelah 30 detik.');
    }
    // The caller holds the report lock and has verified that this round has not been submitted.
    $temporary = prepareStorage('tmp') . '/orphan-rekap-' . bin2hex(random_bytes(16)) . '.json';
    if (!rename($path, $temporary)) {
        throw new RuntimeException('Sisa penyimpanan putaran tidak dapat dipindahkan.');
    }
    error_log('Sisa salinan pengajuan dipindahkan dari ' . $key . ' ke ' . basename($temporary));
}

function reportReadSnapshot(int $id, int $round): ?array
{
    $path = storageDir('rekap') . DIRECTORY_SEPARATOR . reportSnapshotKey($id, $round);
    $json = is_readable($path) ? file_get_contents($path) : false;
    $data = is_string($json) ? json_decode($json, true) : null;
    if (!is_array($data) || (int) ($data['id_laporan'] ?? 0) !== $id
        || (int) ($data['putaran'] ?? 0) !== $round
        || !is_array($data['tugas'] ?? null) || !is_array($data['bukti'] ?? null)) {
        error_log("Salinan laporan $id putaran $round tidak tersedia.");
        return null;
    }
    return $data;
}

function reviewSnapshotAllows(int $lecturerId, string $category, int $id): bool
{
    foreach (reviewSnapshotFileIds($lecturerId, $category) as $fileId) {
        if ($fileId === $id) {
            return true;
        }
    }
    return false;
}

function reviewSnapshotFileIds(int $lecturerId, string $category): iterable
{
    if (!in_array($category, ['bukti', 'sk'], true)) {
        return;
    }
    $reviews = all('SELECT id_laporan, putaran FROM pemeriksaan_laporan WHERE id_pemeriksa = ?', [$lecturerId]);
    foreach ($reviews as $review) {
        $snapshot = reportReadSnapshot((int) $review['id_laporan'], (int) $review['putaran']);
        if (!$snapshot) {
            continue;
        }
        if ($category === 'bukti') {
            foreach ($snapshot['bukti'] as $item) {
                yield (int) $item['id_bukti'];
            }
        } else {
            foreach ($snapshot['tugas'] as $task) {
                foreach ($task['sk'] as $item) {
                    yield (int) $item['id_versi'];
                }
            }
        }
    }
}

function reportTasks(array $report): array
{
    return all(
        'SELECT t.*, k.nama AS kegiatan, r.nama AS peran, i.uraian_capaian
         FROM penugasan t JOIN kegiatan k USING (id_kegiatan) JOIN peran_tugas r USING (id_peran)
         LEFT JOIN isi_laporan i ON i.id_penugasan = t.id_penugasan AND i.id_laporan = ?
         WHERE t.id_dosen = ? AND t.mulai_berlaku <= ? AND (t.akhir_berlaku IS NULL OR t.akhir_berlaku >= ?)
         ORDER BY k.nama, t.id_penugasan',
        [$report['id_laporan'], $report['id_dosen'], $report['tgl_akhir'], $report['tgl_awal']]
    );
}

function reportEvidence(array $report): array
{
    $links = all(
        'SELECT b.id_bukti, b.judul, b.tgl_kegiatan, b.nama_asli, bp.id_penugasan, l.id_bukti AS terpilih
         FROM bukti_kegiatan b JOIN bukti_penugasan bp USING (id_bukti)
         JOIN penugasan t USING (id_penugasan)
         LEFT JOIN lampiran_laporan l ON l.id_bukti = b.id_bukti AND l.id_laporan = ?
         WHERE t.id_dosen = ? AND t.mulai_berlaku <= ? AND (t.akhir_berlaku IS NULL OR t.akhir_berlaku >= ?)
         ORDER BY b.tgl_kegiatan DESC, b.id_bukti DESC, bp.id_penugasan',
        [$report['id_laporan'], $report['id_dosen'], $report['tgl_akhir'], $report['tgl_awal']]
    );
    $evidence = [];
    foreach ($links as $link) {
        $key = $link['id_bukti'];
        $evidence[$key] ??= $link;
        $evidence[$key]['tugas'][] = (int) $link['id_penugasan'];
    }
    return $evidence;
}

function reportNotes(?array $review): array
{
    return empty($review['id_pemeriksaan']) ? [] : all(
        'SELECT * FROM catatan_perbaikan WHERE id_pemeriksaan = ? ORDER BY id_catatan',
        [$review['id_pemeriksaan']]
    );
}

function reportLatestNotes(array $report): array
{
    if ($report['status'] !== 'REVISI') {
        return [];
    }
    return reportNotes(row(
        'SELECT id_pemeriksaan FROM pemeriksaan_laporan WHERE id_laporan = ? AND putaran = ?',
        [$report['id_laporan'], $report['putaran_terkini']]
    ));
}

function reportDraftValues(array $report): array
{
    $tasks = all(
        'SELECT id_penugasan, uraian_capaian FROM isi_laporan WHERE id_laporan = ? ORDER BY id_penugasan',
        [$report['id_laporan']]
    );
    $evidence = all('SELECT id_bukti FROM lampiran_laporan WHERE id_laporan = ? ORDER BY id_bukti', [$report['id_laporan']]);
    return [
        'tugas' => array_map('intval', array_column($tasks, 'id_penugasan')),
        'capaian' => array_column($tasks, 'uraian_capaian', 'id_penugasan'),
        'bukti' => array_map('intval', array_column($evidence, 'id_bukti')),
        'jawaban' => array_column(reportLatestNotes($report), 'jawaban', 'id_catatan'),
    ];
}

function reportDraftToken(array $values): string
{
    return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
}

function reportPostText(string $field, int $key, int $maximumBytes = 16000): string
{
    $fields = $_POST[$field] ?? [];
    $value = is_array($fields) ? ($fields[$key] ?? '') : null;
    if (!is_string($value) || strlen($value) > $maximumBytes || preg_match('//u', $value) !== 1) {
        fail('Isian teks melebihi batas atau mengandung karakter yang tidak dapat disimpan.');
    }
    return trim($value);
}

function reportDraftInput(array $notes): array
{
    $values = ['tugas' => ids('id_penugasan'), 'capaian' => [], 'bukti' => ids('id_bukti'), 'jawaban' => []];
    foreach ($values['tugas'] as $key) {
        $values['capaian'][$key] = reportPostText('capaian', $key);
    }
    foreach ($notes as $note) {
        $values['jawaban'][(int) $note['id_catatan']] = reportPostText('jawaban', (int) $note['id_catatan']);
    }
    return $values;
}

function reportDraftValidate(array $report, array &$values, array $previous): void
{
    $eligibleTasks = array_column(reportTasks($report), null, 'id_penugasan');
    foreach ($values['tugas'] as $taskId) {
        if (!isset($eligibleTasks[$taskId])) {
            fail('Pilih penugasan milik Anda yang berlaku dalam rentang periode laporan.');
        }
    }

    $eligibleEvidence = reportEvidence($report);
    $keptEvidence = [];
    foreach ($values['bukti'] as $evidenceId) {
        $links = $eligibleEvidence[$evidenceId]['tugas'] ?? [];
        if (array_intersect($links, $values['tugas'])) {
            $keptEvidence[] = $evidenceId;
        } elseif (!in_array($evidenceId, $previous['bukti'], true) || !array_intersect($links, $previous['tugas'])) {
            fail('Pilih bukti yang mendukung sedikitnya satu penugasan terpilih.');
        }
    }
    $values['bukti'] = $keptEvidence;
}

function reportDraftWrite(int $id, array $values): void
{
    run('DELETE FROM lampiran_laporan WHERE id_laporan = ?', [$id]);
    run('DELETE FROM isi_laporan WHERE id_laporan = ?', [$id]);
    foreach ($values['tugas'] as $taskId) {
        run('INSERT INTO isi_laporan (id_laporan, id_penugasan, uraian_capaian) VALUES (?, ?, ?)',
            [$id, $taskId, $values['capaian'][$taskId]]);
    }
    foreach ($values['bukti'] as $evidenceId) {
        run('INSERT INTO lampiran_laporan (id_laporan, id_bukti) VALUES (?, ?)', [$id, $evidenceId]);
    }
    foreach ($values['jawaban'] as $noteId => $answer) {
        run('UPDATE catatan_perbaikan SET jawaban = ?, status_tindak_lanjut = ? WHERE id_catatan = ?',
            [$answer !== '' ? $answer : null, $answer !== '' ? 'DITANGGAPI' : 'TERBUKA', $noteId]);
    }
}

function reportList(bool $reviews = false): void
{
    if ($reviews) {
        requireDosen();
    }
    $options = all('SELECT id_periode, nama FROM periode ORDER BY tgl_awal DESC, id_periode DESC');
    $periodId = input('periode') !== '' ? uid('periode') : 0;
    if ($periodId && !in_array($periodId, array_map('intval', array_column($options, 'id_periode')), true)) {
        notFound();
    }
    $statuses = $reviews ? ['TERBUKA', 'REVISI', 'DISETUJUI'] : ['DRAF', 'DIAJUKAN', 'DIPERIKSA', 'REVISI', 'DISETUJUI'];
    $status = input('status');
    $status = in_array($status, $statuses, true) ? $status : '';
    $route = $reviews ? 'pemeriksaan' : 'laporan';
    $pageNumber = input('page') !== '' ? uid('page') : 1;
    $params = [];
    $conditions = [];
    $source = 'laporan_kinerja l JOIN dosen d USING (id_dosen) JOIN periode p USING (id_periode)';

    if ($reviews) {
        $source .= ' JOIN pemeriksaan_laporan r ON r.id_laporan = l.id_laporan';
        $conditions[] = 'r.id_pemeriksa = ?';
        $params[] = user()['id_dosen'];
        if ($status === 'TERBUKA') {
            $conditions[] = 'r.hasil IS NULL';
        } elseif ($status !== '') {
            $conditions[] = 'r.hasil = ?';
            $params[] = $status;
        }
    } else {
        if (admin()) {
            $conditions[] = 'l.putaran_terkini > 0';
        } else {
            $conditions[] = 'l.id_dosen = ?';
            $params[] = user()['id_dosen'];
        }
        if ($status !== '') {
            $conditions[] = 'l.status = ?';
            $params[] = $status;
        }
    }
    if ($periodId) {
        $conditions[] = 'l.id_periode = ?';
        $params[] = $periodId;
    }
    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $sort = input('urut') === 'penyusun' ? 'penyusun' : 'periode';
    $order = $sort === 'penyusun' ? 'd.nama, l.id_laporan DESC' : 'p.tgl_awal DESC, l.id_laporan DESC';
    if ($reviews) {
        $order .= ', r.putaran DESC';
    }
    $total = (int) val('SELECT COUNT(*) FROM ' . $source . $where, $params);
    $pages = max(1, (int) ceil($total / 20));
    if ($pageNumber > $pages) {
        notFound();
    }
    $offset = ($pageNumber - 1) * 20;
    $fields = $reviews ? ', r.putaran, COALESCE(r.hasil, \'TERBUKA\') AS status_pemeriksaan' : '';
    $rows = all(
        'SELECT l.*, d.nama AS dosen, p.nama AS periode' . $fields .
        ' FROM ' . $source . $where . ' ORDER BY ' . $order . ' LIMIT 20 OFFSET ' . $offset,
        $params
    );
    $filter = ['periode' => $periodId ?: '', 'status' => $status, 'urut' => $sort];
    $title = $reviews ? 'Pemeriksaan Saya' : (admin() ? 'Laporan Prodi' : 'Laporan Saya');
    page($title, static fn () => reportListView($route, $options, $statuses, $filter, $rows, $pageNumber, $pages));
}

function reportDetail(string $error = '', int $noteSlots = 1): void
{
    $id = uid();
    $report = reportGet($id);
    $role = reportRole($report);
    $rounds = reportRounds($report, $role);
    if ($role === 'reviewer' && !$rounds) {
        notFound();
    }
    $editable = $role === 'owner' && in_array($report['status'], ['DRAF', 'REVISI'], true) && input('putaran') === '';
    if ($editable) {
        reportDraftScreen($report);
        return;
    }

    $round = reportRound($rounds);
    if ($role === 'reviewer') {
        $GLOBALS['activeMenu'] = 'pemeriksaan';
    }
    $snapshot = reportReadSnapshot($id, $round);
    $review = $rounds[$round];
    $notes = reportNotes($review);
    $reviewers = [];
    if ($snapshot && $role === 'admin' && $round === (int) $report['putaran_terkini'] && $report['status'] === 'DIAJUKAN') {
        $reviewers = all(
            'SELECT d.id_dosen, d.nama FROM dosen d JOIN akun a USING (id_dosen)
             WHERE d.aktif = 1 AND a.aktif = 1 AND d.id_dosen <> ? ORDER BY d.nama, d.id_dosen',
            [$report['id_dosen']]
        );
    }
    page($role === 'reviewer' ? 'Pemeriksaan Laporan' : 'Detail Laporan', static fn () => reportSnapshotView(
        $report, $role, $rounds, $round, $review, $notes, $snapshot, $reviewers, $error, $noteSlots
    ));
}

function reportDraftScreen(array $report, ?array $values = null, string $error = ''): void
{
    $previous = reportDraftValues($report);
    $values ??= $previous;
    $token = reportDraftToken($previous);
    $tasks = reportTasks($report);
    $evidence = reportEvidence($report);
    $notes = reportLatestNotes($report);
    $rounds = reportRounds($report, 'owner');
    $title = $report['status'] === 'REVISI' ? 'Revisi Laporan' : 'Draf Laporan';
    page($title, static fn () => reportDraftView($report, $rounds, $tasks, $evidence, $notes, $values, $token, $error));
}

function reportCreate(): void
{
    requireDosen();
    $periodId = uid('periode');
    if (!row('SELECT id_periode FROM periode WHERE id_periode = ?', [$periodId])) {
        notFound();
    }
    $lecturerId = user()['id_dosen'];
    run(
        "INSERT INTO laporan_kinerja (id_dosen, id_periode, dibuat_pada, status, putaran_terkini)
         VALUES (?, ?, ?, 'DRAF', 0) ON DUPLICATE KEY UPDATE id_laporan = id_laporan",
        [$lecturerId, $periodId, utc()]
    );
    $id = val('SELECT id_laporan FROM laporan_kinerja WHERE id_dosen = ? AND id_periode = ?', [$lecturerId, $periodId]);
    go('laporan-detail', ['id' => $id]);
}

function reportUpdate(bool $submit): void
{
    requireDosen();
    $id = uid();
    reportOwned($id);
    $values = null;
    try {
        $confirmation = tx(static function () use ($id, $submit, &$values): ?array {
            reportLock($id);
            $report = reportOwned($id);
            reportExpectedRound($report);
            if (!in_array($report['status'], ['DRAF', 'REVISI'], true)) {
                reportConflict('Status laporan berubah. Buka ulang detail untuk melihat salinan pengajuan.');
            }
            $previous = reportDraftValues($report);
            $token = reportDraftToken($previous);
            if (!hash_equals($token, input('versi_draf'))) {
                reportConflict('Isi draf sudah diperbarui. Buka kembali detail sebelum menyimpan.');
            }
            $values = reportDraftInput(reportLatestNotes($report));
            reportDraftValidate($report, $values, $previous);
            if ($submit) {
                if (!$values['tugas'] || in_array('', $values['capaian'], true)) {
                    fail('Centang minimal satu tugas dan isi uraian capaian untuk tiap tugas yang dipilih.');
                }
                if (in_array('', $values['jawaban'], true)) {
                    fail('Isi jawaban untuk setiap catatan pemeriksa putaran terakhir.');
                }
            }
            $removedTasks = array_diff($previous['tugas'], $values['tugas']);
            if (($submit || $removedTasks) && input('konfirmasi') !== '1') {
                return [$report, $values, $token, count($removedTasks), count(array_diff($previous['bukti'], $values['bukti']))];
            }
            reportDraftWrite($id, $values);
            if ($submit) {
                reportSubmitSnapshot($report, $values);
            }
            return null;
        });
    } catch (ReportConflict $error) {
        throw $error;
    } catch (DomainException $error) {
        if ($error->getCode() !== 422) {
            throw $error;
        }
        http_response_code(422);
        reportDraftScreen(reportOwned($id), $values, $error->getMessage());
        return;
    }
    if ($confirmation) {
        page('Konfirmasi Perubahan Laporan', static fn () => reportConfirmView($confirmation, $submit));
        return;
    }
    flash($submit ? 'Laporan diajukan. Salinan putaran tersimpan.' : 'Perubahan draf tersimpan.');
    go('laporan-detail', ['id' => $id]);
}

function reportSubmitSnapshot(array $report, array $values): void
{
    $id = (int) $report['id_laporan'];
    $round = (int) $report['putaran_terkini'] + 1;
    $timestamp = utc();
    $tasks = [];
    foreach (reportTasks($report) as $task) {
        $taskId = (int) $task['id_penugasan'];
        if (!in_array($taskId, $values['tugas'], true)) {
            continue;
        }
        $sources = all(
            'SELECT id_versi, no_versi, nomor_sk, perihal, nama_asli
             FROM (
               SELECT v.id_versi, v.no_versi, s.nomor_sk, s.perihal, v.nama_asli, s.tgl_penetapan,
                      ROW_NUMBER() OVER (PARTITION BY s.id_sk ORDER BY v.no_versi DESC) AS prioritas
               FROM dasar_penugasan d JOIN versi_sk v USING (id_versi) JOIN surat_keputusan s USING (id_sk)
               WHERE d.id_penugasan = ?
             ) x WHERE prioritas = 1 ORDER BY tgl_penetapan, id_versi',
            [$taskId]
        );
        $tasks[] = [
            'id_penugasan' => $taskId, 'kegiatan' => $task['kegiatan'], 'peran' => $task['peran'],
            'mulai_berlaku' => $task['mulai_berlaku'], 'akhir_berlaku' => $task['akhir_berlaku'],
            'uraian_capaian' => $values['capaian'][$taskId], 'sk' => $sources,
        ];
    }
    $evidence = all(
        'SELECT b.id_bukti, b.judul, b.tgl_kegiatan, b.nama_asli FROM bukti_kegiatan b
         JOIN lampiran_laporan l USING (id_bukti) WHERE l.id_laporan = ? ORDER BY b.tgl_kegiatan, b.id_bukti',
        [$id]
    );
    $snapshot = [
        'id_laporan' => $id, 'putaran' => $round, 'dosen' => $report['dosen'], 'periode' => $report['periode'],
        'tgl_awal' => $report['tgl_awal'], 'tgl_akhir' => $report['tgl_akhir'], 'diajukan_pada' => $timestamp,
        'tugas' => $tasks, 'bukti' => $evidence,
    ];
    $key = reportSnapshotKey($id, $round);
    reportReleaseOrphan($key);
    savePrivate('rekap', $key, json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    run(
        "UPDATE laporan_kinerja SET status = 'DIAJUKAN', putaran_terkini = ?, diajukan_pada = ? WHERE id_laporan = ?",
        [$round, $timestamp, $id]
    );
}

function reportAssign(): void
{
    requireAdmin();
    $id = uid();
    $reviewer = uid('id_pemeriksa');
    reportRole(reportGet($id));
    tx(static function () use ($id, $reviewer): void {
        reportLock($id);
        $report = reportGet($id);
        reportExpectedRound($report);
        if ($report['status'] !== 'DIAJUKAN') {
            reportConflict('Putaran ini sudah ditugaskan atau status laporan telah berubah.');
        }
        if ($reviewer === (int) $report['id_dosen'] || !row(
            'SELECT d.id_dosen FROM dosen d JOIN akun a USING (id_dosen)
             WHERE d.id_dosen = ? AND d.aktif = 1 AND a.aktif = 1 FOR UPDATE',
            [$reviewer]
        )) {
            fail('Pilih dosen aktif dengan akun aktif selain penyusun laporan.');
        }
        $round = (int) $report['putaran_terkini'];
        if (!reportReadSnapshot($id, $round)) {
            reportConflict('Salinan putaran belum tersedia. Pulihkan berkas sebelum menunjuk pemeriksa.');
        }
        run('INSERT INTO pemeriksaan_laporan (id_laporan, id_pemeriksa, putaran, ditugaskan_pada) VALUES (?, ?, ?, ?)',
            [$id, $reviewer, $round, utc()]);
        run("UPDATE laporan_kinerja SET status = 'DIPERIKSA' WHERE id_laporan = ?", [$id]);
    });
    flash('Pemeriksa ditugaskan.');
    go('laporan-detail', ['id' => $id]);
}

function reportDecide(): void
{
    requireDosen();
    $id = uid();
    $round = uid('putaran');
    $lecturerId = user()['id_dosen'];
    $review = row(
        'SELECT * FROM pemeriksaan_laporan WHERE id_laporan = ? AND putaran = ? AND id_pemeriksa = ?',
        [$id, $round, $lecturerId]
    );
    if (!$review) {
        notFound();
    }
    if (input('tambah_catatan') === '1') {
        $report = reportGet($id);
        reportExpectedRound($report);
        if ($report['status'] !== 'DIPERIKSA' || $review['hasil']) {
            reportConflict('Keputusan putaran ini sudah disimpan atau status laporan telah berubah.');
        }
        reportDetail('', min(100, reportNoteSlots() + 1));
        return;
    }
    $decision = input('hasil');
    if (!in_array($decision, ['REVISI', 'DISETUJUI'], true)) {
        fail('Pilih keputusan pemeriksaan.');
    }
    $comment = trim(input('komentar'));
    if (strlen($comment) > 16000 || preg_match('//u', $comment) !== 1) {
        fail('Komentar melebihi batas atau mengandung karakter yang tidak dapat disimpan.');
    }
    $notes = [];
    if ($decision === 'REVISI') {
        for ($i = 1; $i <= reportNoteSlots(); $i++) {
            $section = reportPostText('bagian', $i, 800);
            $description = reportPostText('uraian', $i);
            if ($section === '' && $description === '') {
                continue;
            }
            if ($section === '' || $description === '' || preg_match('/^.{1,200}$/us', $section) !== 1) {
                fail('Isi bagian dan uraian pada setiap catatan perbaikan.');
            }
            $notes[] = [$section, $description];
        }
        if (!$notes) {
            fail('Tambahkan sedikitnya satu catatan perbaikan.');
        }
    }
    if (input('konfirmasi') !== '1') {
        $report = reportGet($id);
        reportExpectedRound($report);
        if ($report['status'] !== 'DIPERIKSA' || $review['hasil']) {
            reportConflict('Keputusan putaran ini sudah disimpan atau status laporan telah berubah.');
        }
        page('Konfirmasi Keputusan', static fn () => reportDecisionConfirmView($report, $round, $decision, $comment, $notes));
        return;
    }
    tx(static function () use ($id, $round, $review, $decision, $comment, $notes): void {
        reportLock($id);
        $report = reportGet($id);
        reportExpectedRound($report);
        if ($report['status'] !== 'DIPERIKSA') {
            reportConflict('Keputusan putaran ini sudah disimpan atau status laporan telah berubah.');
        }
        if (!reportReadSnapshot($id, $round)) {
            reportConflict('Salinan putaran belum tersedia. Pulihkan berkas sebelum menyimpan keputusan.');
        }
        $changed = run(
            'UPDATE pemeriksaan_laporan SET hasil = ?, komentar = ?, selesai_pada = ?
             WHERE id_pemeriksaan = ? AND hasil IS NULL',
            [$decision, $comment !== '' ? $comment : null, utc(), $review['id_pemeriksaan']]
        )->rowCount();
        if (!$changed) {
            reportConflict('Keputusan untuk putaran ini sudah tersimpan.');
        }
        foreach ($notes as [$section, $description]) {
            run("INSERT INTO catatan_perbaikan (id_pemeriksaan, bagian, uraian, status_tindak_lanjut)
                 VALUES (?, ?, ?, 'TERBUKA')", [$review['id_pemeriksaan'], $section, $description]);
        }
        run('UPDATE laporan_kinerja SET status = ? WHERE id_laporan = ?', [$decision, $id]);
    });
    flash($decision === 'REVISI' ? 'Permintaan revisi dikirim ke penyusun.' : 'Laporan disetujui.');
    go('laporan-detail', ['id' => $id, 'putaran' => $round]);
}

function reportNoteSlots(): int
{
    return min(100, positiveId(input('jumlah_catatan')) ?: 3);
}

function reportArchiveOverview(array $period, array $rows): array
{
    $start = $period['tgl_awal'];
    $end = $period['tgl_akhir'];
    $counts = row(
        "SELECT (SELECT COUNT(*) FROM penugasan
                 WHERE mulai_berlaku <= ? AND (akhir_berlaku IS NULL OR akhir_berlaku >= ?)) AS jumlah_tugas,
                (SELECT COUNT(*) FROM pertemuan_kuliah
                 WHERE status_pelaksanaan = 'SELESAI' AND tgl_aktual BETWEEN ? AND ?) AS pertemuan_selesai",
        [$end, $start, $start, $end]
    );

    $types = [];
    $total = 0;
    foreach ($rows as $item) {
        $type = (int) $item['id_jenis_sk'];
        $quantity = (int) $item['jumlah_sk'];
        $types[$type] ??= ['jenis' => $item['jenis'], 'jumlah_sk' => 0];
        $types[$type]['jumlah_sk'] += $quantity;
        $total += $quantity;
    }
    usort($types, static fn (array $left, array $right): int =>
        ($right['jumlah_sk'] <=> $left['jumlah_sk']) ?: strnatcasecmp($left['jenis'], $right['jenis']));

    return [
        'total_sk' => $total,
        'jumlah_tugas' => (int) $counts['jumlah_tugas'],
        'pertemuan_selesai' => (int) $counts['pertemuan_selesai'],
        'jenis_sk' => $types,
    ];
}

function reportAnalytics(bool $print = false): void
{
    $kind = strtoupper(input('jenis', admin() ? 'R2' : 'R1'));
    if (!in_array($kind, ['R1', 'R2', 'R3'], true) || (!admin() && $kind !== 'R1')) {
        notFound();
    }
    $periods = all('SELECT * FROM periode' . ($kind === 'R3' ? " WHERE jenis_periode = 'SEMESTER'" : '') .
        ' ORDER BY tgl_awal DESC, id_periode DESC');
    $periodId = input('periode') !== '' ? uid('periode') : (int) ($periods[0]['id_periode'] ?? 0);
    $period = array_column($periods, null, 'id_periode')[$periodId] ?? null;
    if (!$period && $periodId) {
        notFound();
    }
    $queries = file_get_contents(__DIR__ . '/../../database/laporan.sql');
    if ($queries === false || !preg_match('/^-- ' . $kind . '\\b[^\\n]*\\n(.*?);/ms', $queries, $matches)) {
        throw new RuntimeException('Kueri rekap tidak tersedia.');
    }
    $query = $matches[1];
    $params = $kind === 'R3'
        ? ['id_semester' => $periodId]
        : ['awal' => $period['tgl_awal'] ?? '', 'akhir' => $period['tgl_akhir'] ?? ''];
    if (!admin()) {
        $query = str_replace('GROUP BY', 'WHERE d.id_dosen = :dosen_sesi GROUP BY', $query);
        $params['dosen_sesi'] = user()['id_dosen'];
    }
    $rows = $period ? all($query, $params) : [];
    $overview = $period && $kind === 'R2' ? reportArchiveOverview($period, $rows) : null;
    page($print ? reportAnalyticsTitle($kind) : (admin() ? 'Rekap Prodi' : 'Rekap Tugas Saya'),
        static fn () => reportAnalyticsView($kind, $periods, $period, $rows, $print, $overview), $print);
}

function reportPrint(): void
{
    if (input('id') === '') {
        reportAnalytics(true);
        return;
    }
    $id = uid();
    $report = reportGet($id);
    $role = reportRole($report);
    $rounds = reportRounds($report, $role);
    $round = reportRound($rounds);
    $snapshot = reportReadSnapshot($id, $round);
    $review = $rounds[$round];
    page('Laporan Kinerja', static fn () => reportPrintView($round, $review, $snapshot), true);
}

function reportWrite(callable $action, bool $detailErrors = false): void
{
    try {
        $action();
    } catch (ReportConflict $error) {
        http_response_code(409);
        $id = uid();
        page('Perubahan bertabrakan', static function () use ($error, $id): void { ?>
            <p class="notice" role="alert"><?= e($error->getMessage()) ?></p>
            <a class="btn" href="<?= e(url('laporan-detail', ['id' => $id])) ?>">Buka detail laporan</a>
        <?php });
    } catch (DomainException $error) {
        if (!$detailErrors || $error->getCode() !== 422) {
            throw $error;
        }
        http_response_code(422);
        reportDetail($error->getMessage(), reportNoteSlots());
    }
}

return [
    'laporan' => 'reportList',
    'laporan-detail' => 'reportDetail',
    'pemeriksaan' => static fn () => reportList(true),
    'rekap' => 'reportAnalytics',
    'cetak' => 'reportPrint',
    'buat-draf' => 'reportCreate',
    'simpan-isi' => static fn () => reportWrite(static fn () => reportUpdate(false)),
    'kirim-laporan' => static fn () => reportWrite(static fn () => reportUpdate(true)),
    'tunjuk-pemeriksa' => static fn () => reportWrite('reportAssign', true),
    'putuskan' => static fn () => reportWrite('reportDecide', true),
];
