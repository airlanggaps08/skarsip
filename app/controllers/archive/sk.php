<?php
declare(strict_types=1);

function arcLike(string $query): string
{
    return '%' . strtr($query, ['=' => '==', '%' => '=%', '_' => '=_']) . '%';
}

function arcArchive(): void
{
    requireAdmin();
    $q = arcSearch();
    $unit = arcFilterId('unit');
    $jenis = arcFilterId('jenis');
    $periode = arcFilterId('periode');
    $dosen = arcFilterId('dosen');
    $urut = input('urut');
    $current = arcPageNumber();
    $conditions = [];
    $params = [];
    $base = ' FROM surat_keputusan s JOIN unit u ON u.id_unit=s.id_unit_penerbit JOIN jenis_sk k ON k.id_jenis_sk=s.id_jenis_sk ';
    $taskMatch = 'SELECT 1 FROM versi_sk v JOIN dasar_penugasan b ON b.id_versi=v.id_versi JOIN penugasan p ON p.id_penugasan=b.id_penugasan JOIN dosen d ON d.id_dosen=p.id_dosen WHERE v.id_sk=s.id_sk';
    if ($q !== '') {
        $like = arcLike($q);
        $conditions[] = "(s.nomor_sk LIKE ? ESCAPE '=' OR s.perihal LIKE ? ESCAPE '=' OR EXISTS ($taskMatch AND d.nama LIKE ? ESCAPE '='))";
        array_push($params, $like, $like, $like);
    }
    foreach (['s.id_unit_penerbit' => $unit, 's.id_jenis_sk' => $jenis] as $column => $filter) {
        if ($filter) {
            $conditions[] = "$column=?";
            $params[] = $filter;
        }
    }
    if ($periode) {
        $conditions[] = 'EXISTS (SELECT 1 FROM periode i WHERE i.id_periode=? AND s.tgl_penetapan BETWEEN i.tgl_awal AND i.tgl_akhir)';
        $params[] = $periode;
    }
    if ($dosen) {
        $conditions[] = "EXISTS ($taskMatch AND d.id_dosen=?)";
        $params[] = $dosen;
    }
    $base .= $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    $order = match ($urut) {
        'nomor' => 's.nomor_sk ASC, s.id_sk ASC',
        'nomor-turun' => 's.nomor_sk DESC, s.id_sk DESC',
        'tanggal' => 's.tgl_penetapan ASC, s.id_sk ASC',
        default => 's.tgl_penetapan DESC, s.id_sk DESC',
    };
    $total = (int) val('SELECT COUNT(*)' . $base, $params);
    $current = min($current, max(1, (int) ceil($total / 20)));
    $offset = ($current - 1) * 20;
    $records = all("SELECT s.*,u.nama AS penerbit,k.nama AS jenis,
        (SELECT no_versi FROM versi_sk WHERE id_sk=s.id_sk AND status_versi='AKTIF') AS no_versi
        $base ORDER BY $order LIMIT 20 OFFSET $offset", $params);
    $filters = ['q' => $q, 'unit' => $unit ?: '', 'jenis' => $jenis ?: '', 'periode' => $periode ?: '', 'dosen' => $dosen ?: '', 'urut' => $urut];
    $filterCount = count(array_filter([$unit, $jenis, $periode, $dosen]));
    page('Arsip SK', function () use ($q, $unit, $jenis, $periode, $dosen, $records, $filters, $filterCount, $total, $current) {
        $context = array_filter($filters + ['halaman' => $current > 1 ? $current : ''], fn ($value) => $value !== '');
        ?>
        <div class="heading-actions actions aksi">
            <?php arcLink('sk-baru', 'Tambah SK', [], 'btn btn-primary'); arcLink('arsip-prodi', 'Telusuri penugasan', [], 'btn btn-quiet'); ?>
        </div>
        <form class="panel filter-panel" method="get" aria-label="Pencarian arsip">
            <input name="hal" type="hidden" value="arsip">
            <?php if ($filters['urut'] !== '') { ?><input name="urut" type="hidden" value="<?= e($filters['urut']) ?>"><?php } ?>
            <div class="filter-main">
                <?php arcField('Cari SK', 'q', $q, 'search', false, 'maxlength="100" placeholder="Nomor SK, perihal, atau nama dosen"'); ?>
                <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><?php arcLink('arsip', 'Reset', [], 'btn btn-quiet'); ?></div>
            </div>
            <details<?= $filterCount ? ' open' : '' ?>>
                <summary class="summary-toggle">Filter tambahan<?= $filterCount ? ' (' . $filterCount . ' aktif)' : '' ?></summary>
                <div class="filter-options">
                    <?php arcSelect('Unit penerbit', 'unit', all('SELECT id_unit,nama FROM unit ORDER BY nama'), 'id_unit', 'nama', $unit, false, 'Semua unit'); ?>
                    <?php arcSelect('Jenis SK', 'jenis', all('SELECT id_jenis_sk,nama FROM jenis_sk ORDER BY nama'), 'id_jenis_sk', 'nama', $jenis, false, 'Semua jenis'); ?>
                    <?php arcSelect('Periode penetapan', 'periode', arcPeriods(), 'id_periode', 'nama', $periode, false, 'Semua periode'); ?>
                    <?php arcSelect('Dosen yang ditugaskan', 'dosen', all('SELECT id_dosen,nama FROM dosen ORDER BY nama'), 'id_dosen', 'nama', $dosen, false, 'Semua dosen'); ?>
                </div>
                <div class="extra-filter-actions"><button class="btn btn-primary" type="submit">Terapkan filter</button></div>
            </details>
        </form>
        <section class="panel" aria-label="Daftar surat keputusan">
            <?php if ($records) { ?>
                <div class="section-head"><h2>Daftar surat</h2><span class="muted"><?= $total ?> surat</span></div>
                <p class="table-hint">Geser tabel untuk melihat kolom lain.</p>
                <div class="table-wrap" tabindex="0" role="region" aria-label="Arsip surat keputusan"><table class="worklist-table"><thead><tr><th scope="col"><?php arcSortLink('arsip', $filters, 'nomor', 'Nomor SK'); ?></th><th scope="col">Perihal dan penerbit</th><th scope="col"><?php arcSortLink('arsip', $filters, 'tanggal', 'Penetapan'); ?></th><th scope="col">Versi aktif</th><th scope="col">Aksi</th></tr></thead>
                    <tbody><?php foreach ($records as $record) { ?>
                        <tr><td class="font-semibold"><?= e($record['nomor_sk']) ?></td><td><?= e($record['perihal']) ?><div class="muted"><?= e($record['penerbit']) ?> · <?= e($record['jenis']) ?></div></td>
                            <td><?= arcDisplayDate($record['tgl_penetapan']) ?></td><td><?= e($record['no_versi']) ?></td><td><?php arcLink('sk-detail', 'Detail', ['id' => $record['id_sk'], 'daftar' => $context], 'btn btn-quiet'); ?></td></tr>
                    <?php } ?></tbody>
                </table></div>
                <?php arcPagination('arsip', $filters, $total, $current); ?>
            <?php } elseif ($q !== '' || $unit || $jenis || $periode || $dosen) { ?>
                <div class="empty"><p>Tidak ada SK yang cocok dengan filter.</p><?php arcLink('arsip', 'Reset filter'); ?></div>
            <?php } else { ?>
                <div class="empty"><p>Belum ada SK.</p><?php arcLink('sk-baru', 'Tambah SK', [], 'btn btn-primary'); ?></div>
            <?php } ?>
        </section>
        <?php
    });
}

function arcGetSk(int $id): array
{
    $sk = row('SELECT s.*,u.nama AS penerbit,k.nama AS jenis FROM surat_keputusan s JOIN unit u ON u.id_unit=s.id_unit_penerbit JOIN jenis_sk k ON k.id_jenis_sk=s.id_jenis_sk WHERE s.id_sk=?', [$id]);
    if (!$sk) {
        notFound();
    }
    return $sk;
}

function arcVersions(int $id): array
{
    return all("SELECT *,CONCAT('Versi ',no_versi,' · ',nama_asli,' (',status_versi,')') AS pilihan FROM versi_sk WHERE id_sk=? ORDER BY no_versi DESC", [$id]);
}

function arcNewSk(): void
{
    requireAdmin();
    page('Tambah SK', function () {
        ?><div class="panel">
            <?php arcFormError(); ?>
            <?php if (isset($GLOBALS['archive_existing_sk'])) { ?><p class="mb-4"><?php arcLink('sk-detail', 'Buka SK yang sudah ada', ['id' => $GLOBALS['archive_existing_sk']]); ?></p><?php } ?>
            <?php arcPost('buat-sk', [], true, 'buat-sk'); ?>
                <div class="form-grid">
                    <?php arcSelect('Unit penerbit', 'id_unit_penerbit', all('SELECT id_unit,nama FROM unit WHERE aktif=1 ORDER BY nama'), 'id_unit', 'nama', input('id_unit_penerbit')); ?>
                    <?php arcSelect('Jenis SK', 'id_jenis_sk', all('SELECT id_jenis_sk,nama FROM jenis_sk WHERE aktif=1 ORDER BY nama'), 'id_jenis_sk', 'nama', input('id_jenis_sk')); ?>
                    <?php arcField('Nomor surat lengkap', 'nomor_sk', input('nomor_sk'), 'text', true, 'maxlength="120"'); ?>
                    <?php arcField('Tanggal penetapan', 'tgl_penetapan', input('tgl_penetapan'), 'date'); ?>
                </div>
                <?php arcField('Perihal', 'perihal', input('perihal'), 'text', true, 'maxlength="200"'); ?>
                <?php arcField('Berkas PDF versi pertama, maksimal 5 MiB', 'file', '', 'file', true, 'accept="application/pdf,.pdf"'); ?>
                <?php arcFormButtons('Simpan SK', 'arsip'); ?>
            </form>
        </div><?php
    });
}

function arcDuplicateSk(int $unit, string $number): void
{
    $existing = val('SELECT id_sk FROM surat_keputusan WHERE id_unit_penerbit=? AND nomor_sk=?', [$unit, $number]);
    if ($existing) {
        $GLOBALS['archive_existing_sk'] = (int) $existing;
        fail('Nomor surat ini sudah tercatat pada unit penerbit yang dipilih. Buka SK yang sudah ada untuk menambah versi.');
    }
}

function arcCreateSk(): void
{
    requireAdmin();
    arcFormAction(function () {
        once('buat-sk');
        $unit = arcId('id_unit_penerbit', 'unit penerbit');
        $kind = arcId('id_jenis_sk', 'jenis SK');
        $number = arcText('nomor_sk', 'nomor surat', 120);
        $date = arcDate('tgl_penetapan', 'tanggal penetapan');
        $subject = arcText('perihal', 'perihal', 200);
        arcDuplicateSk($unit, $number);
        try {
            $id = tx(function () use ($unit, $kind, $number, $date, $subject) {
                if (!val('SELECT 1 FROM unit WHERE id_unit=? AND aktif=1', [$unit]) || !val('SELECT 1 FROM jenis_sk WHERE id_jenis_sk=? AND aktif=1', [$kind])) {
                    fail('Pilih unit penerbit dan jenis SK yang aktif.');
                }
                run('INSERT INTO surat_keputusan(id_unit_penerbit,id_jenis_sk,nomor_sk,tgl_penetapan,perihal) VALUES (?,?,?,?,?)', [$unit, $kind, $number, $date, $subject]);
                $id = (int) db()->lastInsertId();
                arcInsertVersion($id, 1, null, upload('file', 'sk'));
                return $id;
            });
        } catch (PDOException $error) {
            if (arcUnique($error)) {
                arcDuplicateSk($unit, $number);
            }
            throw $error;
        }
        flash('SK dan versi pertamanya tersimpan.');
        go('sk-detail', ['id' => $id]);
    }, 'arcNewSk');
}

function arcSkDeleteReferences(int $id): array
{
    return row('SELECT
        (SELECT COUNT(DISTINCT dp.id_penugasan) FROM dasar_penugasan dp JOIN versi_sk v ON v.id_versi=dp.id_versi WHERE v.id_sk=?) AS tugas,
        (SELECT COUNT(*) FROM distribusi_sk d JOIN versi_sk v ON v.id_versi=d.id_versi WHERE v.id_sk=?) AS salinan,
        (SELECT COUNT(*) FROM pengajuan_koreksi k JOIN versi_sk v ON v.id_versi=k.id_versi WHERE v.id_sk=?) AS koreksi', [$id, $id, $id]) ?? ['tugas' => 0, 'salinan' => 0, 'koreksi' => 0];
}

function arcSkDeleteBlockMessage(array $references): string
{
    $reasons = [];
    if ((int) $references['tugas'] > 0) { $reasons[] = 'terhubung dengan ' . $references['tugas'] . ' penugasan'; }
    if ((int) $references['salinan'] > 0) { $reasons[] = 'sudah dibagikan kepada ' . $references['salinan'] . ' penerima'; }
    if ((int) $references['koreksi'] > 0) { $reasons[] = 'memiliki ' . $references['koreksi'] . ' pengajuan koreksi'; }
    return $reasons ? 'SK tidak dapat dihapus karena ' . implode(', ', $reasons) . '. Riwayat terkait harus tetap tersimpan.' : '';
}

function arcDeleteSk(): void
{
    requireAdmin();
    $id = uid();
    arcGetSk($id);
    arcFormAction(function () use ($id): void {
        once("hapus-sk-$id");
        if (input('konfirmasi') !== 'HAPUS') {
            fail('Ketik HAPUS pada kolom konfirmasi untuk melanjutkan.');
        }
        $versions = tx(function () use ($id): array {
            if (!arcLockRows('surat_keputusan', 'id_sk', [$id])) {
                notFound();
            }
            $versions = arcLockRows('versi_sk', 'id_sk', [$id]);
            if (!$versions) {
                fail('Versi berkas SK tidak ditemukan. Muat ulang halaman sebelum mencoba kembali.', 409);
            }
            $blocked = arcSkDeleteBlockMessage(arcSkDeleteReferences($id));
            if ($blocked !== '') {
                fail($blocked, 409);
            }
            run('DELETE FROM versi_sk WHERE id_sk=?', [$id]);
            run('DELETE FROM surat_keputusan WHERE id_sk=?', [$id]);
            return $versions;
        });
        foreach ($versions as $version) {
            $path = filePath('sk', $version['kunci_file']);
            if (is_file($path) && !unlink($path)) {
                error_log('Unable to remove deleted SK file: ' . $path);
            }
        }
        flash('SK dan seluruh versi berkasnya berhasil dihapus.');
        go('arsip');
    }, fn () => arcSkDetail('hapus'));
}

function arcInsertVersion(int $sk, int $number, ?string $note, array $file): int
{
    run("INSERT INTO versi_sk(id_sk,no_versi,status_versi,diunggah_pada,catatan,kunci_file,nama_asli,mime,ukuran_byte) VALUES (?,?,'AKTIF',?,?,?,?,?,?)", [
        $sk, $number, utc(), $note, $file['kunci_file'], $file['nama_asli'], $file['mime'], $file['ukuran_byte'],
    ]);
    return (int) db()->lastInsertId();
}

function arcAddVersion(): void
{
    requireAdmin();
    $id = uid();
    arcGetSk($id);
    arcFormAction(function () use ($id) {
        once("versi-$id");
        $note = arcText('catatan', 'keterangan pindai', 2000);
        $number = tx(function () use ($id, $note) {
            arcLockRows('surat_keputusan', 'id_sk', [$id]);
            $old = row("SELECT id_versi,no_versi FROM versi_sk WHERE id_sk=? AND status_versi='AKTIF' FOR UPDATE", [$id]);
            if (!$old || (int) $old['no_versi'] >= 65535) {
                throw new DomainException('Versi aktif tidak dapat diganti. Muat ulang detail SK.', 409);
            }
            $file = upload('file', 'sk');
            run("UPDATE versi_sk SET status_versi='ARSIP' WHERE id_versi=?", [$old['id_versi']]);
            $number = (int) $old['no_versi'] + 1;
            $new = arcInsertVersion($id, $number, $note, $file);
            run('INSERT INTO dasar_penugasan (id_versi,id_penugasan,jenis_rujukan) SELECT ?,id_penugasan,jenis_rujukan FROM dasar_penugasan WHERE id_versi=?', [$new, $old['id_versi']]);
            return $number;
        });
        flash("Versi $number tersimpan dan menjadi versi aktif.");
        go('sk-detail', ['id' => $id]);
    }, fn () => arcSkDetail('versi'));
}

function arcLockVersion(int $sk, int $version): array
{
    arcLockRows('surat_keputusan', 'id_sk', [$sk]);
    $record = row('SELECT * FROM versi_sk WHERE id_versi=? AND id_sk=? FOR UPDATE', [$version, $sk]);
    if (!$record) {
        fail('Pilih versi yang tercatat pada SK ini.');
    }
    return $record;
}

function arcShareSk(): void
{
    requireAdmin();
    $id = uid();
    arcGetSk($id);
    arcFormAction(function () use ($id) {
        once("bagikan-$id");
        $version = arcId('id_versi', 'versi SK');
        $people = ids('dosen');
        if (!$people) {
            fail('Pilih sedikitnya satu penerima.');
        }
        [$added, $existing] = tx(function () use ($id, $version, $people) {
            arcLockVersion($id, $version);
            $valid = array_filter(arcLockRows('dosen', 'id_dosen', $people), fn ($d) => (bool) $d['aktif']);
            if (count($valid) !== count($people)) {
                fail('Daftar penerima memuat dosen yang tidak aktif atau sudah tidak tersedia.');
            }
            $added = 0;
            foreach ($valid as $person) {
                $statement = run('INSERT INTO distribusi_sk (id_versi,id_dosen,dibagikan_pada) VALUES (?,?,?) ON DUPLICATE KEY UPDATE id_dosen=distribusi_sk.id_dosen', [$version, $person['id_dosen'], utc()]);
                $added += $statement->rowCount();
            }
            return [$added, count($valid) - $added];
        });
        $messages = [];
        if ($added) { $messages[] = "SK dibagikan kepada $added dosen."; }
        if ($existing) { $messages[] = "$existing penerima sudah tercatat."; }
        flash(implode(' ', $messages));
        go('sk-detail', ['id' => $id]);
    }, fn () => arcSkDetail('bagikan'));
}

function arcSkDetail(?string $forcedMode = null): void
{
    requireAdmin();
    $id = uid();
    $sk = arcGetSk($id);
    $versions = arcVersions($id);
    $mode = $forcedMode ?? input('mode');
    $title = match ($mode) {
        'versi' => 'Tambah versi SK',
        'bagikan' => 'Bagikan SK',
        'tugas' => 'Tambah penugasan',
        'tautkan' => 'Tautkan penugasan',
        'akhiri' => 'Akhiri penugasan',
        'hapus' => 'Hapus SK',
        '' => 'Detail SK',
        default => '',
    };
    if ($title === '') { notFound(); }
    $deleteReferences = $mode === 'hapus' ? arcSkDeleteReferences($id) : [];
    page($title, function () use ($id, $sk, $versions, $mode, $deleteReferences) {
        $back = $mode === ''
            ? arcBackFilters(['q', 'unit', 'jenis', 'periode', 'dosen', 'urut', 'halaman'], ['nomor', 'nomor-turun', 'tanggal', 'tanggal-turun'])
            : ['id' => $id];
        ?>
        <p class="mb-4"><?php arcLink($mode === '' ? 'arsip' : 'sk-detail', $mode === '' ? 'Kembali ke arsip' : 'Kembali ke detail SK', $back); ?></p>
        <?php if ($mode !== '') { ?>
            <section class="panel stack">
                <p><strong><?= e($sk['nomor_sk']) ?></strong> · <?= e($sk['perihal']) ?></p>
                <?php arcFormError(); ?>
                <?php if ($mode === 'versi') { ?>
                    <p class="muted">Unggah pindai baru untuk nomor surat yang sama. Dasar penugasan tetap tertaut. Bagikan versi baru setelah disimpan.</p>
                    <?php arcPost('tambah-versi', ['id' => $id], true, "versi-$id"); ?>
                        <?php arcTextarea('Keterangan pindai', 'catatan', input('catatan')); ?>
                        <?php arcField('Berkas PDF, maksimal 5 MiB', 'file', '', 'file', true, 'accept="application/pdf,.pdf"'); ?>
                        <?php arcFormButtons('Simpan versi', 'sk-detail', ['id' => $id]); ?>
                    </form>
                <?php } elseif ($mode === 'bagikan') { ?>
                    <?php $people = arcActivePeople(); arcPost('bagikan-sk', ['id' => $id], false, "bagikan-$id"); ?>
                        <?php arcSelect('Versi SK', 'id_versi', $versions, 'id_versi', 'pilihan', input('id_versi', (string) ($versions[0]['id_versi'] ?? ''))); ?>
                        <?php arcCheckList('Penerima', 'dosen', $people, 'id_dosen', 'pilihan', arcSelected('dosen'), 'Belum ada dosen aktif.'); ?>
                        <?php arcFormButtons('Bagikan versi', 'sk-detail', ['id' => $id], !$people); ?>
                    </form>
                <?php } elseif ($mode === 'tugas') {
                    arcTaskForm($id, $versions);
                } elseif ($mode === 'tautkan') {
                    arcTaskLinkForm($id, $versions);
                } elseif ($mode === 'akhiri') {
                    arcTaskEndForm($id);
                } else {
                    $blocked = arcSkDeleteBlockMessage($deleteReferences);
                    if ($blocked !== '') { ?><p class="notice notice-error" role="status"><?= e($blocked) ?></p>
                    <?php } else { ?>
                        <p class="notice notice-warning" role="status">Penghapusan permanen ini juga menghapus seluruh versi PDF surat. Lanjutkan hanya jika nomor atau perihal salah dan surat belum dibagikan atau dipakai pada penugasan.</p>
                        <?php arcPost('hapus-sk', ['id' => $id], false, "hapus-sk-$id"); ?>
                            <?php arcField('Ketik HAPUS untuk konfirmasi', 'konfirmasi', input('konfirmasi'), 'text', true, 'autocomplete="off" maxlength="10"'); ?>
                            <div class="actions"><button class="btn btn-danger" type="submit">Hapus SK dan seluruh versinya</button></div>
                        </form>
                    <?php }
                } ?>
            </section>
        <?php } else { arcSkSummary($id, $sk, $versions); } ?>
        <?php
    });
}

function arcSkSummary(int $id, array $sk, array $versions): void
{
    $recipients = all('SELECT d.nama,d.email,v.no_versi,x.dibagikan_pada,x.dibuka_pada FROM distribusi_sk x JOIN versi_sk v ON v.id_versi=x.id_versi JOIN dosen d ON d.id_dosen=x.id_dosen WHERE v.id_sk=? ORDER BY v.no_versi DESC,d.nama,d.id_dosen', [$id]);
    $tasks = all('SELECT p.id_penugasan,p.mulai_berlaku,p.akhir_berlaku,p.status,d.nama AS dosen,k.nama AS kegiatan,r.nama AS peran FROM penugasan p JOIN dosen d ON d.id_dosen=p.id_dosen JOIN kegiatan k ON k.id_kegiatan=p.id_kegiatan JOIN peran_tugas r ON r.id_peran=p.id_peran WHERE EXISTS(SELECT 1 FROM dasar_penugasan dp JOIN versi_sk v ON v.id_versi=dp.id_versi WHERE v.id_sk=? AND dp.id_penugasan=p.id_penugasan) ORDER BY d.nama,p.id_penugasan', [$id]);
    $activeVersion = null;
    foreach ($versions as $version) {
        if ($version['status_versi'] === 'AKTIF') { $activeVersion = (int) $version['id_versi']; break; }
    }
    ?>
    <div class="stack">
        <section class="panel stack">
            <header class="record-heading">
                <div><h2><?= e($sk['nomor_sk']) ?></h2><p><?= e($sk['perihal']) ?></p></div>
                <div class="heading-actions actions aksi">
                    <?php if ($activeVersion) { arcOpenPdf($activeVersion, 'Buka SK aktif', 'btn btn-primary'); } ?>
                    <?php arcLink('sk-detail', 'Bagikan SK', ['id' => $id, 'mode' => 'bagikan'], 'btn'); ?>
                    <?php arcLink('sk-detail', 'Hapus SK', ['id' => $id, 'mode' => 'hapus'], 'btn btn-danger'); ?>
                </div>
            </header>
            <dl class="record-meta">
                <div><dt>Penerbit</dt><dd><?= e($sk['penerbit']) ?></dd></div>
                <div><dt>Jenis SK</dt><dd><?= e($sk['jenis']) ?></dd></div>
                <div><dt>Tanggal penetapan</dt><dd><?= arcDisplayDate($sk['tgl_penetapan']) ?></dd></div>
            </dl>
        </section>
        <section class="panel">
            <div class="section-head">
                <h2>Versi berkas</h2>
                <?php arcLink('sk-detail', 'Tambah versi', ['id' => $id, 'mode' => 'versi'], 'btn btn-quiet'); ?>
            </div>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Versi surat"><table><thead><tr><th scope="col">Versi</th><th scope="col">Nama berkas</th><th scope="col">Diunggah</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead><tbody>
            <?php foreach ($versions as $version) { ?>
                <tr><td><?= e($version['no_versi']) ?></td><td><?= e($version['nama_asli']) ?><?php if ($version['catatan']) { ?><div class="muted"><?= e($version['catatan']) ?></div><?php } ?></td>
                    <td><?= e(formatLocalTime($version['diunggah_pada'])) ?></td><td><span class="badge <?= e(statusTone($version['status_versi'])) ?>"><?= e($version['status_versi']) ?></span></td><td><?php arcOpenPdf((int) $version['id_versi']); ?></td>
                </tr>
            <?php } ?>
            </tbody></table></div>
        </section>
        <section class="panel">
            <div class="section-head">
                <h2>Penugasan terkait</h2>
                <div class="actions aksi">
                    <?php arcLink('sk-detail', 'Tambah penugasan', ['id' => $id, 'mode' => 'tugas'], 'btn'); ?>
                    <?php arcLink('sk-detail', 'Tautkan penugasan', ['id' => $id, 'mode' => 'tautkan'], 'btn btn-quiet'); ?>
                </div>
            </div>
            <?php if (!$tasks) { ?><p class="empty">Belum ada penugasan untuk SK ini.</p><?php } else { ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Penugasan terkait"><table><thead><tr><th scope="col">Dosen</th><th scope="col">Kegiatan dan peran</th><th scope="col">Masa berlaku</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead><tbody>
            <?php foreach ($tasks as $task) { ?>
                <tr><td><?= e($task['dosen']) ?></td><td><?= e($task['kegiatan']) ?><div class="muted"><?= e($task['peran']) ?></div></td>
                    <td><?= arcDisplayDate($task['mulai_berlaku']) ?> – <?= $task['akhir_berlaku'] ? arcDisplayDate($task['akhir_berlaku']) : 'Seterusnya' ?></td>
                    <td><span class="badge <?= e(statusTone($task['status'])) ?>"><?= e($task['status']) ?></span></td>
                    <td><div class="actions"><?php arcLink('tugas-detail', 'Detail tugas', ['id' => $task['id_penugasan']]); ?>
                        <?php if ($task['status'] === 'BERLAKU') { arcLink('sk-detail', 'Akhiri', ['id' => $id, 'mode' => 'akhiri', 'penugasan' => $task['id_penugasan']]); } ?>
                    </div></td>
                </tr>
            <?php } ?>
            </tbody></table></div><?php } ?>
        </section>
        <section class="panel">
            <h2>Penerima salinan</h2>
            <?php if (!$recipients) { ?><p class="empty">SK ini belum dibagikan.</p><?php } else { ?>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Riwayat distribusi"><table><thead><tr><th scope="col">Penerima</th><th scope="col">Versi</th><th scope="col">Dibagikan</th><th scope="col">Pertama dibuka</th></tr></thead><tbody>
            <?php foreach ($recipients as $recipient) { ?>
                <tr><td><?= e($recipient['nama']) ?><div class="muted"><?= e($recipient['email']) ?></div></td><td><?= e($recipient['no_versi']) ?></td>
                    <td><?= e(formatLocalTime($recipient['dibagikan_pada'])) ?></td><td><?= $recipient['dibuka_pada'] ? e(formatLocalTime($recipient['dibuka_pada'])) : 'Belum dibuka' ?></td></tr>
            <?php } ?>
            </tbody></table></div><?php } ?>
        </section>
    </div>
    <?php
}

function arcReceived(): void
{
    requireDosen();
    $q = arcSearch();
    $jenis = arcFilterId('jenis');
    $urut = input('urut');
    $current = arcPageNumber();
    $params = [user()['id_dosen']];
    $base = ' FROM distribusi_sk d JOIN versi_sk v ON v.id_versi=d.id_versi JOIN surat_keputusan s ON s.id_sk=v.id_sk JOIN unit u ON u.id_unit=s.id_unit_penerbit JOIN jenis_sk j ON j.id_jenis_sk=s.id_jenis_sk WHERE d.id_dosen=?';
    if ($q !== '') {
        $base .= " AND (s.nomor_sk LIKE ? ESCAPE '=' OR s.perihal LIKE ? ESCAPE '=' OR u.nama LIKE ? ESCAPE '=')";
        $like = arcLike($q);
        array_push($params, $like, $like, $like);
    }
    if ($jenis) {
        $base .= ' AND s.id_jenis_sk=?';
        $params[] = $jenis;
    }
    $order = match ($urut) {
        'nomor' => 's.nomor_sk ASC,v.id_versi ASC',
        'nomor-turun' => 's.nomor_sk DESC,v.id_versi DESC',
        'dibagikan' => 'd.dibagikan_pada ASC,v.id_versi ASC',
        default => 'd.dibagikan_pada DESC,v.id_versi DESC',
    };
    $total = (int) val('SELECT COUNT(*)' . $base, $params);
    $current = min($current, max(1, (int) ceil($total / 20)));
    $offset = ($current - 1) * 20;
    $items = all("SELECT d.*,v.no_versi,s.nomor_sk,s.perihal,u.nama AS penerbit,j.nama AS jenis $base ORDER BY $order LIMIT 20 OFFSET $offset", $params);
    $filters = ['q' => $q, 'jenis' => $jenis ?: '', 'urut' => $urut];
    page('SK Diterima', function () use ($q, $jenis, $items, $current, $total, $filters) {
        ?>
        <form class="panel filter-panel" method="get" aria-label="Pencarian SK diterima">
            <input name="hal" type="hidden" value="sk-diterima">
            <?php if ($filters['urut'] !== '') { ?><input name="urut" type="hidden" value="<?= e($filters['urut']) ?>"><?php } ?>
            <div class="filter-main">
                <?php arcField('Cari SK', 'q', $q, 'search', false, 'maxlength="100" placeholder="Nomor SK, perihal, atau penerbit"'); ?>
                <?php arcSelect('Jenis SK', 'jenis', all('SELECT id_jenis_sk,nama FROM jenis_sk ORDER BY nama'), 'id_jenis_sk', 'nama', $jenis, false, 'Semua jenis'); ?>
                <div class="actions"><button class="btn btn-primary" type="submit">Terapkan</button><?php arcLink('sk-diterima', 'Reset', [], 'btn btn-quiet'); ?></div>
            </div>
        </form>
        <section class="panel">
        <?php if (!$items) { ?>
            <div class="empty"><p><?= ($q !== '' || $jenis) ? 'Tidak ada salinan yang cocok.' : 'Belum ada salinan SK yang dibagikan kepada Anda.' ?></p>
                <?php if ($q !== '' || $jenis) { arcLink('sk-diterima', 'Reset filter'); } ?></div>
        <?php } else { ?>
            <div class="section-head"><h2>Salinan SK</h2><span class="muted"><?= $total ?> salinan</span></div>
            <p class="table-hint">Geser tabel untuk melihat kolom lain.</p>
            <div class="table-wrap" tabindex="0" role="region" aria-label="Surat yang diterima"><table class="worklist-table"><thead><tr><th scope="col"><?php arcSortLink('sk-diterima', $filters, 'nomor', 'Nomor SK'); ?></th><th scope="col">Perihal</th><th scope="col"><?php arcSortLink('sk-diterima', $filters, 'dibagikan', 'Dibagikan'); ?></th><th scope="col">Pertama dibuka</th><th scope="col">Aksi</th></tr></thead><tbody>
            <?php foreach ($items as $item) { ?>
                <tr><td><strong><?= e($item['nomor_sk']) ?></strong><div class="muted">Versi <?= e($item['no_versi']) ?></div></td><td><?= e($item['perihal']) ?><div class="muted"><?= e($item['penerbit']) ?> · <?= e($item['jenis']) ?></div></td>
                    <td><?= e(formatLocalTime($item['dibagikan_pada'])) ?></td><td><?= $item['dibuka_pada'] ? e(formatLocalTime($item['dibuka_pada'])) : 'Belum dibuka' ?></td>
                    <td><div class="actions"><?php arcOpenPdf((int) $item['id_versi'], 'Buka SK', 'btn btn-quiet'); arcLink('koreksi-baru', 'Ajukan koreksi', ['id_versi' => $item['id_versi']]); ?></div></td></tr>
            <?php } ?>
            </tbody></table></div>
            <?php arcPagination('sk-diterima', $filters, $total, $current); ?>
        <?php } ?>
        </section>
        <?php
    });
}
