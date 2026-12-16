<?php
declare(strict_types=1);

require __DIR__ . '/archive/sk.php';
require __DIR__ . '/archive/references.php';
require __DIR__ . '/archive/teaching.php';
require __DIR__ . '/archive/tasks.php';

function arcPost(string $route, array $params = [], bool $multipart = false, string $scope = ''): void
{
    ?>
    <form class="stack" method="post" action="<?= e(url($route, $params)) ?>"<?= $multipart ? ' enctype="multipart/form-data"' : '' ?>>
        <?php csrf(); ?>
        <?php if ($scope !== '') { once($scope, false); } ?>
    <?php
}

function arcFormAction(callable $save, callable $render): void
{
    try {
        $save();
    } catch (DomainException $error) {
        if (!in_array($error->getCode(), [409, 422], true)) { throw $error; }
        http_response_code($error->getCode());
        $GLOBALS['archive_error'] = $error->getMessage();
        $render();
    }
}

function arcSelected(string $name): array
{
    $values = $_POST[$name] ?? [];
    return is_array($values) ? array_values(array_filter(array_map('positiveId', $values))) : [];
}

function arcFormError(): void
{
    if (isset($GLOBALS['archive_error']) && !isset($GLOBALS['archive_error_field'])) {
        ?><p class="notice notice-error" role="alert"><?= e($GLOBALS['archive_error']) ?></p><?php
    }
}

function arcFieldIssue(string $field, string $message): never
{
    $GLOBALS['archive_error_field'] = $field;
    fail($message);
}

function arcErrorAttrs(string $field): string
{
    return ($GLOBALS['archive_error_field'] ?? null) === $field ? ' aria-invalid="true" aria-describedby="archive-input-error"' : '';
}

function arcInlineError(string $field): void
{
    if (($GLOBALS['archive_error_field'] ?? null) === $field) {
        ?><span id="archive-input-error" class="field-error" role="alert"><?= e($GLOBALS['archive_error']) ?></span><?php
    }
}

function arcText(string $name, string $label, int $max, bool $required = true): string
{
    $value = trim(input($name));
    if (($required && $value === '') || mb_strlen($value) > $max) {
        arcFieldIssue($name, "Isi $label dengan " . ($required ? '1–' : 'maksimal ') . "$max karakter.");
    }
    return $value;
}

function arcDate(string $name, string $label, bool $required = true): ?string
{
    $date = input($name);
    if ($date === '' && !$required) {
        return null;
    }
    if (!validDate($date)) {
        arcFieldIssue($name, "Isi $label dengan tanggal yang sah.");
    }
    return $date;
}

function arcId(string $name, string $label, bool $required = true): ?int
{
    $id = input($name);
    if ($id === '' && !$required) {
        return null;
    }
    if (!positiveId($id)) {
        arcFieldIssue($name, "Pilih $label yang sah.");
    }
    return (int) $id;
}

function arcMarks(array $values): string
{
    return implode(',', array_fill(0, count($values), '?'));
}

function arcLockRows(string $table, string $key, array $values): array
{
    if (!$values) {
        return [];
    }
    $values = array_values(array_unique($values));
    sort($values, SORT_NUMERIC);
    return all("SELECT * FROM $table WHERE $key IN (" . arcMarks($values) . ") ORDER BY $key FOR UPDATE", $values);
}

function arcUnique(PDOException $error): bool
{
    return (int) ($error->errorInfo[1] ?? 0) === 1062;
}

function arcField(string $label, string $name, mixed $value = '', string $type = 'text', bool $required = true, string $attributes = ''): void
{
    ?>
    <label class="field"><span><?= e($label) ?></span>
        <input type="<?= e($type) ?>" name="<?= e($name) ?>"<?= $type !== 'file' && $type !== 'password' ? ' value="' . e($value) . '"' : '' ?><?= $required ? ' required' : '' ?><?= arcErrorAttrs($name) ?> <?= $attributes ?>>
        <?php arcInlineError($name); ?>
    </label>
    <?php
}

function arcSelect(string $label, string $name, array $rows, string $key, string $title, mixed $value = '', bool $required = true, string $empty = 'Pilih'): void
{
    ?>
    <label class="field"><span><?= e($label) ?></span>
        <select name="<?= e($name) ?>"<?= $required ? ' required' : '' ?><?= arcErrorAttrs($name) ?>>
            <?php if ($empty !== '') { ?><option value=""><?= e($empty) ?></option><?php } ?>
            <?php options($rows, $key, $title, $value); ?>
        </select>
        <?php arcInlineError($name); ?>
    </label>
    <?php
}

function arcEnum(string $label, string $key, array $values, string $selected): void
{
    $rows = [];
    foreach ($values as $value => $title) {
        $rows[] = ['value' => $value, 'title' => $title];
    }
    arcSelect($label, $key, $rows, 'value', 'title', $selected);
}

function arcTextarea(string $label, string $key, string $value, bool $required = true, int $max = 2000): void
{
    ?>
    <label class="field"><span><?= e($label) ?></span>
        <textarea name="<?= e($key) ?>" rows="3" maxlength="<?= $max ?>"<?= $required ? ' required' : '' ?><?= arcErrorAttrs($key) ?>><?= e($value) ?></textarea>
        <?php arcInlineError($key); ?>
    </label>
    <?php
}

function arcCheckList(string $legend, string $name, array $rows, string $key, string $label, array $selected = [], string $empty = 'Pilihan belum tersedia.'): void
{
    ?>
    <fieldset class="checks"><legend><?= e($legend) ?></legend>
        <?php if (!$rows) { ?><p class="muted"><?= e($empty) ?></p><?php } ?>
        <?php foreach ($rows as $item) { ?>
            <label><input type="checkbox" name="<?= e($name) ?>[]" value="<?= e($item[$key]) ?>"<?= in_array((int) $item[$key], $selected, true) ? ' checked' : '' ?>> <?= e($item[$label]) ?></label>
        <?php } ?>
    </fieldset>
    <?php
}

function arcLink(string $route, string $label, array $params = [], string $class = ''): void
{
    ?><a<?= $class !== '' ? ' class="' . e($class) . '"' : '' ?> href="<?= e(url($route, $params)) ?>"><?= e($label) ?></a><?php
}

function arcFormButtons(string $label, string $cancelRoute, array $cancelParams = [], bool $disabled = false): void
{
    ?><div class="actions"><button class="btn btn-primary" type="submit"<?= $disabled ? ' disabled' : '' ?>><?= e($label) ?></button>
        <?php arcLink($cancelRoute, 'Batal', $cancelParams, 'btn'); ?>
    </div><?php
}

function arcOpenPdf(int $version, string $label = 'Buka SK', string $class = 'btn'): void
{
    ?>
    <form method="post" class="inline-form aksi" action="<?= e(url('buka-sk')) ?>">
        <?php csrf(); ?>
        <input name="id_versi" type="hidden" value="<?= $version ?>">
        <button type="submit" class="<?= e($class) ?>"><?= e($label) ?></button>
    </form>
    <?php
}

function arcSearch(): string
{
    return arcText('q', 'kata pencarian', 100, false);
}

function arcBackFilters(array $keys, array $sorts): array
{
    $context = $_GET['daftar'] ?? [];
    if (!is_array($context)) {
        return [];
    }
    $result = [];
    foreach ($keys as $key) {
        $value = $context[$key] ?? null;
        if (!is_string($value) || $value === '') {
            continue;
        }
        $valid = match ($key) {
            'q' => mb_strlen($value) <= 100,
            'urut' => in_array($value, $sorts, true),
            'periode' => $value === '0' || positiveId($value) > 0,
            default => positiveId($value) > 0,
        };
        if ($valid) {
            $result[$key] = $value;
        }
    }
    return $result;
}

function arcFilterId(string $key): int
{
    return positiveId(input($key));
}

function arcPageNumber(): int
{
    $value = input('halaman', '1');
    if (!ctype_digit($value) || (int) $value < 1) {
        notFound();
    }
    return min((int) $value, 100000000);
}

function arcPagination(string $route, array $params, int $total, int $current): void
{
    $count = max(1, (int) ceil($total / 20));
    if ($count < 2) {
        return;
    }
    ?>
    <nav class="actions aksi mt-4" aria-label="Halaman hasil">
        <?php if ($current > 1) { arcLink($route, 'Sebelumnya', $params + ['halaman' => $current - 1], 'btn'); } ?>
        <span class="muted">Halaman <?= $current ?> dari <?= $count ?></span>
        <?php if ($current < $count) { arcLink($route, 'Berikutnya', $params + ['halaman' => $current + 1], 'btn'); } ?>
    </nav>
    <?php
}

function arcSortLink(string $route, array $params, string $column, string $label): void
{
    $current = $params['urut'] ?? '';
    $sort = $current === $column ? $column . '-turun' : $column;
    arcLink($route, $label, array_merge($params, ['urut' => $sort]));
}

function arcPeriods(bool $semesters = false): array
{
    $condition = $semesters ? " WHERE jenis_periode='SEMESTER'" : '';
    return all('SELECT * FROM periode' . $condition . ' ORDER BY tgl_awal DESC,id_periode DESC');
}

function arcActivePeople(): array
{
    return all('SELECT id_dosen,nama,email,CONCAT(nama," · ",email) AS pilihan FROM dosen WHERE aktif=1 ORDER BY nama,id_dosen');
}

function arcDisplayDate(?string $date): string
{
    return $date ? date('d/m/Y', strtotime($date)) : '—';
}

return [
    'arsip' => 'arcArchive',
    'arsip-sk' => 'arcArchive',
    'arsip-prodi' => static function (): void { requireAdmin(); arcTasks(); },
    'sk-detail' => 'arcSkDetail',
    'sk-baru' => 'arcNewSk',
    'buat-sk' => 'arcCreateSk',
    'hapus-sk' => 'arcDeleteSk',
    'tambah-versi' => 'arcAddVersion',
    'bagikan-sk' => 'arcShareSk',
    'buat-tugas' => 'arcCreateTasks',
    'tautkan-tugas' => 'arcLinkTasks',
    'akhiri-tugas' => 'arcEndTask',
    'tugas-saya' => 'arcTasks',
    'tugas-detail' => 'arcTaskDetail',
    'sk-diterima' => 'arcReceived',
    'akun' => 'arcAccounts',
    'simpan-akun' => 'arcSaveAccount',
    'reset-sandi' => 'arcResetPassword',
    'referensi' => 'arcReferences',
    'simpan-referensi' => 'arcSaveReference',
    'kelas' => 'arcClasses',
    'simpan-kelas' => 'arcSaveClass',
    'jadwal' => 'arcSchedule',
    'tambah-slot' => 'arcAddSlot',
    'atur-alokasi' => 'arcSetAllocation',
];
