<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_admin(): bool
{
    return !empty($_SESSION['admin']);
}

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}

function check_csrf(): void
{
    $t = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($t) || !hash_equals(csrf(), $t)) {
        fail(403, 'Sitzung abgelaufen. Bitte Seite neu laden.');
    }
}

function fail(int $code, string $msg): never
{
    http_response_code($code);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') || isset($_SERVER['HTTP_X_CSRF'])) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $msg]);
    } else {
        // Nach einem abgeschickten Formular: zurück auf die Seite, der Hinweis erscheint dort als Fenster zum Wegklicken.
        $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $refHost = parse_url($ref, PHP_URL_HOST) . (parse_url($ref, PHP_URL_PORT) ? ':' . parse_url($ref, PHP_URL_PORT) : '');
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && $ref !== '' && $refHost === ($_SERVER['HTTP_HOST'] ?? '')
            && session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['flash'] = $msg;
            $back = (parse_url($ref, PHP_URL_PATH) ?: '/') . (parse_url($ref, PHP_URL_QUERY) ? '?' . parse_url($ref, PHP_URL_QUERY) : '');
            http_response_code(303);
            header('Location: ' . $back);
            exit;
        }
        render('message', ['title' => 'Hinweis', 'message' => $msg, 'back' => true]);
    }
    exit;
}

function json_out(array $data): never
{
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($data);
    exit;
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function render(string $view, array $vars = []): void
{
    extract($vars);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Robots-Tag: noindex, nofollow');
    ob_start();
    require dirname(__DIR__) . '/views/' . $view . '.php';
    $html = (string) ob_get_clean();
    if (!empty($_SESSION['flash'])) {
        $msg = (string) $_SESSION['flash'];
        unset($_SESSION['flash']);
        $box = '<dialog class="flash" id="flash"><p>' . e($msg) . '</p><form method="dialog"><button class="btn primary" autofocus>OK</button></form>'
            . '<form method="dialog" class="flash-x"><button aria-label="Schließen">✕</button></form></dialog>'
            . '<script>(function(){var d=document.getElementById("flash");if(d.showModal){d.showModal();d.addEventListener("click",function(e){if(e.target===d)d.close();});}else{d.setAttribute("open","");}})();</script>';
        $html = str_replace('</body>', $box . '</body>', $html);
    }
    echo $html;
}

function slugify(string $title): string
{
    $s = strtr(mb_strtolower($title), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    $s = trim(preg_replace('/[^a-z0-9]+/', '-', $s) ?? '', '-');
    return substr($s, 0, 40) ?: 'galerie';
}

function random_code(int $len): string
{
    $abc = 'abcdefghjkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $abc[random_int(0, strlen($abc) - 1)];
    }
    return $out;
}

function safe_name(string $name): string
{
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[\x00-\x1F\x7F"<>|:*?\/]+/u', '_', $name) ?? 'datei';
    $name = ltrim($name, '.');
    return mb_substr($name, 0, 180) ?: 'datei';
}

function human_size(int $b): string
{
    $u = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    $v = (float) $b;
    while ($v >= 1024 && $i < 4) { $v /= 1024; $i++; }
    return str_replace('.', ',', (string) round($v, $i > 1 ? 1 : 0)) . ' ' . $u[$i];
}

function gallery_unlocked(array $g): bool
{
    return is_admin() || $g['password_hash'] === null || !empty($_SESSION['unlocked'][$g['id']]);
}

/** Datei ausliefern, mit Unterstützung für fortgesetzte Downloads. */
function send_file(string $path, string $mime, ?string $downloadName, bool $cacheable, ?string $inlineName = null): never
{
    if (!is_file($path)) {
        http_response_code(404);
        exit;
    }
    session_write_close();
    while (ob_get_level()) { ob_end_clean(); }
    @set_time_limit(0);
    $size = filesize($path);
    $start = 0;
    $end = $size - 1;
    header('Content-Type: ' . $mime);
    header('X-Content-Type-Options: nosniff');
    header('Accept-Ranges: bytes');
    header('Cache-Control: ' . ($cacheable ? 'private, max-age=31536000, immutable' : 'private, no-cache'));
    if ($inlineName !== null) {
        // Name für „Bild sichern“ nach langem Druck aufs Foto.
        header("Content-Disposition: inline; filename=\"" . str_replace(['"', '\\'], '_', $inlineName)
            . "\"; filename*=UTF-8''" . rawurlencode($inlineName));
    }
    if ($downloadName !== null) {
        header("Content-Disposition: attachment; filename=\"" . str_replace(['"', '\\'], '_', $downloadName)
            . "\"; filename*=UTF-8''" . rawurlencode($downloadName));
    }
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] === '' && $m[2] !== '') {
            $start = max(0, $size - (int) $m[2]);
        } else {
            $start = (int) $m[1];
            if ($m[2] !== '') { $end = min($end, (int) $m[2]); }
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
        exit;
    }
    $fh = fopen($path, 'rb');
    fseek($fh, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fh) && !connection_aborted()) {
        $chunk = fread($fh, (int) min(1 << 20, $left));
        if ($chunk === false) { break; }
        echo $chunk;
        flush();
        $left -= strlen($chunk);
    }
    fclose($fh);
    exit;
}

function delete_file_row(array $f): void
{
    @unlink(DATA_DIR . '/originals/' . $f['disk']);
    @unlink(Preview::path($f, 't'));
    @unlink(Preview::path($f, 'l'));
    @unlink(Preview::path($f, 'w'));
    @unlink(Preview::path($f, 'tw'));
    Db::run('DELETE FROM files WHERE id = ?', [$f['id']]);
}

function file_json(array $f): array
{
    return [
        'id' => (int) $f['id'], 'token' => $f['token'], 'name' => $f['name'],
        'size' => human_size((int) $f['size']), 'kind' => $f['kind'], 'status' => $f['status'],
        'w' => (int) $f['w'], 'h' => (int) $f['h'], 'note' => $f['note'],
        'preview' => $f['w'] ? true : false,
    ];
}

function file_crc(string $path): int
{
    return (int) hexdec(hash_file('crc32b', $path));
}

function galleries_with_stats(string $where, array $params = [], bool $trashed = false): array
{
    return Db::all('SELECT g.*, (SELECT COUNT(*) FROM files f WHERE f.gallery_id = g.id AND f.status = "ready") AS n,
        (SELECT COALESCE(SUM(size), 0) FROM files f WHERE f.gallery_id = g.id) AS bytes,
        (SELECT token FROM files f WHERE f.gallery_id = g.id AND f.status = "ready" AND f.w > 0 ORDER BY name LIMIT 1) AS cover
        FROM galleries g WHERE g.deleted_at IS ' . ($trashed ? 'NOT NULL' : 'NULL') . ' AND (' . $where . ') ORDER BY ' . ($trashed ? 'deleted_at' : 'created_at') . ' DESC', $params);
}

function people_of(?int $clientId): array
{
    return $clientId ? Db::all('SELECT id, name, extra FROM people WHERE client_id = ? ORDER BY extra, name COLLATE NOCASE', [$clientId]) : [];
}

/** @return array<string, list<array{0:int,1:string}>> Stimmen je Datei-Kennung */
function votes_of(int $galleryId, ?int $fileId = null): array
{
    $rows = Db::all('SELECT f.token, v.person_id, v.mark FROM votes v JOIN files f ON f.id = v.file_id
        WHERE f.gallery_id = ?' . ($fileId ? ' AND f.id = ' . (int) $fileId : ''), [$galleryId]);
    $out = [];
    foreach ($rows as $r) {
        $out[$r['token']][] = [(int) $r['person_id'], $r['mark']];
    }
    return $out;
}

function base_url(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '');
}

/** Logo als Link: angemeldet zur Verwaltung, sonst zur Übersicht des jeweiligen Kunden. */
function logo(bool $big = false, ?array $client = null): string
{
    $href = is_admin() ? '/admin' : ($client ? '/c/' . $client['slug'] : '/');
    $size = $big ? 96 : 36;
    return '<a class="logolink' . ($big ? ' big' : '') . '" href="' . e($href) . '" title="' . (is_admin() ? 'Zur Übersicht aller Galerien' : 'Zur Übersicht') . '">'
        . '<img class="logo" src="/assets/logo.png" width="' . $size . '" height="' . $size . '" alt="' . e(SITE_NAME) . '"></a>';
}

function homepage_label(): string
{
    return preg_replace('#^https?://(www\.)?#', '', rtrim(HOMEPAGE, '/')) ?? HOMEPAGE;
}

/**
 * RAW und JPG mit gleichem Dateinamen gehören zusammen: Das JPG wird gezeigt, das RAW hängt als Download daran.
 * @return array{0: array<int, array>, 1: array<int, array>} [JPG-Id => RAW-Datei], [RAW-Id => JPG-Datei]
 */
function pairs(array $files): array
{
    $jpg = [];
    foreach ($files as $f) {
        if ($f['kind'] === 'image') {
            $jpg[mb_strtolower(pathinfo($f['name'], PATHINFO_FILENAME))] = $f;
        }
    }
    $raws = [];
    $primaries = [];
    foreach ($files as $f) {
        $base = mb_strtolower(pathinfo($f['name'], PATHINFO_FILENAME));
        if ($f['kind'] === 'raw' && isset($jpg[$base]) && !isset($raws[$jpg[$base]['id']])) {
            $raws[$jpg[$base]['id']] = $f;
            $primaries[$f['id']] = $jpg[$base];
        }
    }
    return [$raws, $primaries];
}

/** Markierungen und Kommentare vom RAW auf das zugehörige JPG umhängen. */
function merge_pairs(int $galleryId): void
{
    $files = Db::all('SELECT * FROM files WHERE gallery_id = ? AND status = "ready"', [$galleryId]);
    foreach (pairs($files)[1] as $rawId => $jpg) {
        Db::run('UPDATE OR IGNORE votes SET file_id = ? WHERE file_id = ?', [$jpg['id'], $rawId]);
        Db::run('DELETE FROM votes WHERE file_id = ?', [$rawId]);
        Db::run('UPDATE comments SET file_id = ? WHERE file_id = ?', [$jpg['id'], $rawId]);
    }
}

/** @return array<string, list<array{0:int,1:int,2:string,3:int}>> Kommentare je Datei-Kennung */
function comments_of(int $galleryId, ?int $fileId = null): array
{
    $rows = Db::all('SELECT f.token, c.id, c.person_id, c.body, c.created_at FROM comments c JOIN files f ON f.id = c.file_id
        WHERE f.gallery_id = ?' . ($fileId ? ' AND f.id = ' . (int) $fileId : '') . ' ORDER BY c.id', [$galleryId]);
    $out = [];
    foreach ($rows as $r) {
        $out[$r['token']][] = [(int) $r['id'], (int) $r['person_id'], $r['body'], (int) $r['created_at']];
    }
    return $out;
}

function send_mail(string $to, string $subject, string $body): bool
{
    $log = getenv('FP_MAIL_LOG');
    if ($log) { // nur für Tests
        return (bool) file_put_contents($log, "An: $to\nBetreff: $subject\n\n$body\n-----\n", FILE_APPEND);
    }
    $host = preg_replace('/[^a-z0-9.-]/i', '', $_SERVER['HTTP_HOST'] ?? 'localhost');
    $from = 'noreply@' . $host;
    $headers = 'From: ' . mb_encode_mimeheader(SITE_NAME . ' Foto-Portal', 'UTF-8') . " <$from>\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit";
    return @mail($to, mb_encode_mimeheader($subject, 'UTF-8'), $body, $headers, '-f' . $from);
}

/**
 * Sammelt neue Kommentare und schickt höchstens alle zehn Minuten eine E-Mail,
 * damit ein lebhafter Abend nicht fünfzig Einzelmails erzeugt.
 */
function flush_notifications(bool $force = false): void
{
    $to = Db::setting('admin_email');
    if (!$to || Db::setting('notify_comments') !== '1') {
        return;
    }
    if (!$force && (int) Db::setting('notify_last') > time() - 600) {
        return;
    }
    $rows = Db::all('SELECT c.id, c.body, f.name AS file, p.name AS person, g.id AS gid, g.title, cl.name AS client
        FROM comments c JOIN files f ON f.id = c.file_id JOIN galleries g ON g.id = f.gallery_id
        JOIN people p ON p.id = c.person_id LEFT JOIN clients cl ON cl.id = g.client_id
        WHERE c.notified = 0 ORDER BY g.id, c.id LIMIT 200');
    if (!$rows) {
        return;
    }
    $text = '';
    $gid = null;
    foreach ($rows as $r) {
        if ($gid !== $r['gid']) {
            $gid = $r['gid'];
            $text .= "\n" . ($r['client'] ? $r['client'] . ' · ' : '') . $r['title'] . "\n" . base_url() . '/admin/gallery/' . $gid . "\n\n";
        }
        $text .= '  ' . $r['person'] . ' zu ' . $r['file'] . ":\n  " . str_replace("\n", "\n  ", $r['body']) . "\n\n";
    }
    $n = count($rows);
    if (send_mail($to, $n === 1 ? 'Neuer Kommentar im Foto-Portal' : $n . ' neue Kommentare im Foto-Portal', ltrim($text))) {
        Db::run('UPDATE comments SET notified = 1 WHERE id IN (' . implode(',', array_map('intval', array_column($rows, 'id'))) . ')');
        Db::setSetting('notify_last', (string) time());
    }
}

function video_mime(string $name): string
{
    return ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'mov' => 'video/quicktime', 'webm' => 'video/webm']
        [strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
}

/** Nutzungshinweis: Text der Galerie, sonst des Kunden, sonst der allgemeine. */
function notice_for(?array $g, ?array $client): string
{
    foreach ([$g['notice'] ?? null, $client['notice'] ?? null, Db::setting('notice_default')] as $t) {
        if (trim((string) $t) !== '') {
            return trim((string) $t);
        }
    }
    return '';
}

/** Text mit Zeilenumbrüchen; E-Mail-Adressen und Telefonnummern werden antippbar. */
function rich(string $text): string
{
    $html = e($text);
    $html = preg_replace('/[\w.+-]+@[\w-]+(\.[\w-]+)+/u', '<a href="mailto:$0">$0</a>', $html) ?? $html;
    $html = preg_replace('/(?<![\w@.>-])(00|\+)\d[\d \/-]{6,}\d/', '<a href="tel:$0">$0</a>', $html) ?? $html;
    return nl2br($html);
}

/** Aufnahmezeit für ältere Dateien nachtragen und die Liste danach sortieren (ohne Zeit: ans Ende, nach Name). */
function sort_files(array $files, string $sort): array
{
    $budget = 80;
    foreach ($files as &$f) {
        if ($f['taken_at'] === null && $budget-- > 0) {
            $f['taken_at'] = Raw::takenAt(DATA_DIR . '/originals/' . $f['disk']) ?? 0;
            Db::run('UPDATE files SET taken_at = ? WHERE id = ?', [$f['taken_at'], $f['id']]);
        }
    }
    unset($f);
    if ($sort === 'time') {
        usort($files, fn($a, $b) => [(int) $a['taken_at'] ?: PHP_INT_MAX, mb_strtolower($a['name'])] <=> [(int) $b['taken_at'] ?: PHP_INT_MAX, mb_strtolower($b['name'])]);
    }
    return $files;
}

const TRASH_DAYS = 30;

/** Galerie samt Dateien, Vorschaubildern, Markierungen und Kommentaren endgültig entfernen. */
function purge_gallery(array $g): void
{
    foreach (Db::all('SELECT * FROM files WHERE gallery_id = ?', [$g['id']]) as $f) {
        @unlink(DATA_DIR . '/originals/' . $f['disk'] . '.part');
        delete_file_row($f);
    }
    @rmdir(DATA_DIR . '/originals/' . $g['id']);
    @rmdir(DATA_DIR . '/previews/' . $g['id']);
    Db::run('DELETE FROM galleries WHERE id = ?', [$g['id']]);
}

/** Papierkorb leeren: alles, was länger als 30 Tage darin liegt. */
function purge_expired_trash(): void
{
    foreach (Db::all('SELECT * FROM galleries WHERE deleted_at IS NOT NULL AND deleted_at < ?', [time() - TRASH_DAYS * 86400]) as $g) {
        purge_gallery($g);
    }
}

/**
 * Dateien einer Galerie, die jemand gesperrt hat, samt dem RAW, das zu einem gesperrten JPG gehört.
 * Gilt nur, solange in der Galerie abgestimmt wird.
 * @return array<int, true> nach Datei-Id
 */
function blocked_ids(array $g): array
{
    if (empty($g['voting'])) {
        return [];
    }
    $ids = [];
    foreach (Db::all('SELECT DISTINCT v.file_id FROM votes v JOIN files f ON f.id = v.file_id WHERE f.gallery_id = ? AND v.mark = "block"', [$g['id']]) as $r) {
        $ids[(int) $r['file_id']] = true;
    }
    if ($ids) {
        $files = Db::all('SELECT * FROM files WHERE gallery_id = ? AND status = "ready"', [$g['id']]);
        foreach (pairs($files)[1] as $rawId => $jpg) {
            if (isset($ids[(int) $jpg['id']])) {
                $ids[(int) $rawId] = true;
            }
        }
    }
    return $ids;
}

const LOG_DAYS = 365;

/** Anonyme Gerätekennung (Cookie), damit sich Einträge ohne Namen einem Gerät zuordnen lassen. */
function device_id(): string
{
    static $id = null;
    if ($id !== null) {
        return $id;
    }
    $id = (string) ($_COOKIE['fpd'] ?? '');
    if (!preg_match('/^[a-z0-9]{12}$/', $id)) {
        $id = random_code(12);
        if (!headers_sent()) {
            setcookie('fpd', $id, ['expires' => time() + 400 * 86400, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
                'httponly' => true, 'samesite' => 'Lax']);
        }
    }
    return $id;
}

function device_label(): string
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    $os = match (true) {
        str_contains($ua, 'iPhone') => 'iPhone',
        str_contains($ua, 'iPad') => 'iPad',
        str_contains($ua, 'Android') => (str_contains($ua, 'Mobile') ? 'Android-Handy' : 'Android-Tablet'),
        str_contains($ua, 'Macintosh') => 'Mac',
        str_contains($ua, 'Windows') => 'Windows',
        str_contains($ua, 'Linux') => 'Linux',
        default => 'Unbekannt',
    };
    $br = match (true) {
        str_contains($ua, 'Edg/') => 'Edge',
        str_contains($ua, 'Firefox') || str_contains($ua, 'FxiOS') => 'Firefox',
        str_contains($ua, 'Chrome') || str_contains($ua, 'CriOS') => 'Chrome',
        str_contains($ua, 'Safari') => 'Safari',
        default => '',
    };
    return trim($os . ' ' . $br);
}

/** Person, die auf diesem Gerät für den Kunden gewählt wurde (Cookie, gegen die Datenbank geprüft). */
function current_person(?array $client): ?array
{
    if (!$client) {
        return null;
    }
    $pid = (int) ($_COOKIE['fpw' . (int) $client['id']] ?? 0);
    return $pid ? Db::one('SELECT id, name FROM people WHERE id = ? AND client_id = ?', [$pid, $client['id']]) : null;
}

/**
 * Eintrag ins Protokoll. Was du selbst angemeldet tust, wird nicht protokolliert.
 * Fehler beim Protokollieren dürfen nie den eigentlichen Vorgang stören.
 */
function log_event(string $kind, ?array $g, ?array $client = null, ?array $file = null, string $detail = '', ?array $person = null, array $fileIds = []): void
{
    if (is_admin()) {
        return;
    }
    try {
        $client ??= ($g && $g['client_id']) ? Db::one('SELECT * FROM clients WHERE id = ?', [$g['client_id']]) : null;
        $person ??= current_person($client);
        $name = $person['name'] ?? (current_guest() ?: null);
        Db::run('INSERT INTO activity (at, client_id, gallery_id, file_id, person_id, person_name, file_name, device, device_label, kind, detail, files)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
            time(), $client['id'] ?? null, $g['id'] ?? null, $file['id'] ?? null, $person['id'] ?? null, $name,
            $file['name'] ?? null, device_id(), device_label(), $kind, mb_substr($detail, 0, 500),
            $fileIds ? implode(',', array_map('intval', $fileIds)) : null,
        ]);
    } catch (Throwable $e) {
        error_log('Protokoll: ' . $e->getMessage());
    }
}

/** Seitenaufrufe nur einmal pro halbe Stunde und Gerät zählen. */
function log_view(string $kind, ?array $g, ?array $client): void
{
    if (is_admin()) {
        return;
    }
    $recent = Db::one('SELECT 1 FROM activity WHERE kind = ? AND device = ? AND COALESCE(gallery_id, 0) = ? AND COALESCE(client_id, 0) = ? AND at > ?',
        [$kind, device_id(), (int) ($g['id'] ?? 0), (int) ($client['id'] ?? 0), time() - 1800]);
    if (!$recent) {
        log_event($kind, $g, $client);
    }
}

function purge_old_log(): void
{
    Db::run('DELETE FROM activity WHERE at < ?', [time() - LOG_DAYS * 86400]);
    // Wer nach einem Tag noch keinen Namen angegeben hat, bleibt nicht im Protokoll.
    Db::run('DELETE FROM activity WHERE person_name IS NULL AND at < ?', [time() - 86400]);
}

const LOG_KINDS = [
    'client_view' => 'Kundenübersicht geöffnet',
    'view' => 'Galerie geöffnet',
    'unlock' => 'Passwort eingegeben',
    'unlock_fail' => 'Falsches Passwort',
    'name' => 'Namen gewählt',
    'name_new' => 'Namen neu eingetragen',
    'fav' => 'Favorit gesetzt',
    'unfav' => 'Favorit entfernt',
    'block' => 'Gesperrt',
    'unblock' => 'Sperre aufgehoben',
    'comment' => 'Kommentiert',
    'download' => 'Datei heruntergeladen',
    'save' => 'Aufs Handy gesichert',
    'play' => 'Video abgespielt',
    'zip' => 'ZIP-Download gestartet',
    'blocked_try' => 'Gesperrtes Foto angefragt',
];

/** Video-Wiedergabe: einmal pro Stunde, Gerät und Datei. */
function log_view_file(string $kind, array $g, array $file): void
{
    if (is_admin()) {
        return;
    }
    if (!Db::one('SELECT 1 FROM activity WHERE kind = ? AND device = ? AND file_id = ? AND at > ?', [$kind, device_id(), $file['id'], time() - 3600])) {
        log_event($kind, $g, null, $file);
    }
}

/** Name einer Person ohne Abstimmungsrecht („Jemand anderes“ oder Galerie ohne Abstimmung), aus dem Cookie. */
function current_guest(): string
{
    $n = trim(rawurldecode((string) ($_COOKIE['fpg'] ?? '')));
    return mb_strlen($n) >= 2 ? mb_substr($n, 0, 40) : '';
}

function set_cookie(string $name, string $value): void
{
    setcookie($name, $value, ['expires' => $value === '' ? time() - 3600 : time() + 400 * 86400, 'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'httponly' => true, 'samesite' => 'Lax']);
}

/** Hat sich dieses Gerät mit Namen gemeldet? Pflicht für jeden Download. */
function has_identity(?array $client): bool
{
    return is_admin() || current_person($client) !== null || current_guest() !== '';
}

/** Frühere Einträge ohne Namen von diesem Gerät dem jetzt gewählten Namen zuordnen. */
function backfill_name(string $name, ?int $personId): void
{
    Db::run('UPDATE activity SET person_name = ?, person_id = ? WHERE device = ? AND person_name IS NULL AND at > ?',
        [$name, $personId, device_id(), time() - 86400]);
}

/** Datenschutzerklärung: eigener Text aus den Einstellungen, sonst eine Vorlage, die beschreibt, was das Portal tatsächlich speichert. */
function privacy_text(): string
{
    $own = trim((string) Db::setting('privacy_text'));
    if ($own !== '') {
        return $own;
    }
    $contact = trim((string) Db::setting('contact')) ?: SITE_NAME;
    return <<<TXT
## Wer verantwortlich ist

{$contact}

## Wofür dieses Portal da ist

Über dieses Portal bekommen Kundinnen und Kunden Fotos zur Ansicht, Abstimmung und zum Download. Die Galerien sind nicht öffentlich auffindbar und nur über einen persönlichen Link erreichbar.

## Welche Daten gespeichert werden

Name: Vor dem Ansehen fragt das Portal nach deinem Namen. Er wird zusammen mit deinen Favoriten, Sperren und Kommentaren gespeichert und ist für alle sichtbar, die Zugang zur selben Galerie haben.

Protokoll: Gespeichert wird, wann du eine Galerie geöffnet, ein Foto markiert, kommentiert oder heruntergeladen hast, zusammen mit deinem Namen, einer zufälligen Gerätekennung und einer groben Angabe zum Gerät (etwa „iPhone Safari“). IP-Adressen werden dabei nicht gespeichert. Der Zweck ist, nachvollziehen zu können, wer welche Fotos ausgewählt, gesperrt oder genutzt hat.

Cookies: Das Portal setzt nur technisch notwendige Cookies, die nicht für Werbung oder Statistik verwendet werden: eines für die Sitzung, eines mit der zufälligen Gerätekennung und eines mit deinem gewählten Namen, damit du nicht jedes Mal neu gefragt wirst. Dein Browser merkt sich den Namen zusätzlich im lokalen Speicher.

Server-Protokolle: Der Webhoster speichert beim Aufruf technische Zugriffsdaten wie IP-Adresse und Zeitpunkt in eigenen Protokolldateien, um den Betrieb und die Sicherheit des Servers zu gewährleisten.

## Rechtsgrundlage

Die Verarbeitung dient der Erfüllung des Auftrags und dem berechtigten Interesse, die Nutzung der Fotos nachvollziehen zu können (Art. 6 Abs. 1 lit. b und f DSGVO).

## Wie lange gespeichert wird

Protokolleinträge werden nach einem Jahr automatisch gelöscht. Namen, Markierungen und Kommentare bleiben gespeichert, solange die Galerie besteht. Wird eine Galerie gelöscht, werden sie nach 30 Tagen im Papierkorb endgültig entfernt.

## Wer Zugriff hat

Die Daten liegen auf einem Server der ALL-INKL.COM – Neue Medien Münnich in Deutschland, der im Auftrag betrieben wird. Es werden keine Daten an andere Dienste weitergegeben, es gibt keine eingebundenen Inhalte von Drittanbietern, auch die Schrift liegt auf dem eigenen Server.

## Deine Rechte

Du kannst jederzeit Auskunft über deine gespeicherten Daten verlangen, ihre Berichtigung oder Löschung fordern, der Verarbeitung widersprechen oder sie einschränken lassen. Schreib dazu einfach an die oben genannte Adresse. Außerdem kannst du dich bei der österreichischen Datenschutzbehörde beschweren (www.dsb.gv.at).
TXT;
}

/** Einfache Formatierung: Zeilen mit „## “ werden Überschriften, Leerzeilen trennen Absätze. */
function render_rich_text(string $text): string
{
    $out = '';
    foreach (preg_split('/\n\s*\n/', str_replace("\r", '', trim($text))) as $block) {
        $block = trim($block);
        if ($block === '') {
            continue;
        }
        if (str_starts_with($block, '## ')) {
            $lines = explode("\n", $block, 2);
            $out .= '<h2>' . e(substr($lines[0], 3)) . '</h2>';
            if (isset($lines[1]) && trim($lines[1]) !== '') {
                $out .= '<p>' . rich(trim($lines[1])) . '</p>';
            }
        } else {
            $out .= '<p>' . rich($block) . '</p>';
        }
    }
    return $out;
}
