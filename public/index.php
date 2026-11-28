<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$isPost = $method === 'POST';

// Lokaler Testserver: vorhandene Dateien direkt ausliefern.
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}

$hasAdmin = Db::setting('admin_hash') !== null;

// ---------- Öffentliche Seiten ----------

if ($path === '/') {
    render('message', ['title' => SITE_NAME, 'message' => 'Kundenbereich. Bitte den Link aus der Einladung verwenden.']);
    exit;
}

if (preg_match('#^/g/([a-z0-9-]+)(/unlock|/zip)?$#', $path, $m)) {
    $g = Db::one('SELECT * FROM galleries WHERE slug = ?', [$m[1]]);
    if (!$g) {
        fail(404, 'Diese Galerie gibt es nicht oder nicht mehr.');
    }
    if (($m[2] ?? '') === '/unlock' && $isPost) {
        check_csrf();
        usleep(400000);
        if ($g['password_hash'] && password_verify((string) ($_POST['password'] ?? ''), $g['password_hash'])) {
            $_SESSION['unlocked'][$g['id']] = true;
            redirect('/g/' . $g['slug']);
        }
        render('unlock', ['g' => $g, 'error' => 'Das Passwort stimmt nicht.']);
        exit;
    }
    if (!gallery_unlocked($g)) {
        render('unlock', ['g' => $g, 'error' => null]);
        exit;
    }
    $files = Db::all('SELECT * FROM files WHERE gallery_id = ? AND status = "ready" ORDER BY name COLLATE NOCASE', [$g['id']]);
    if (($m[2] ?? '') === '/zip') {
        if (!$isPost) {
            redirect('/g/' . $g['slug']);
        }
        if (!is_admin() && !$g['allow_download']) {
            fail(403, 'Der Download ist für diese Galerie nicht freigegeben.');
        }
        $want = array_flip(array_filter(explode(',', (string) ($_POST['tokens'] ?? ''))));
        session_write_close();
        @set_time_limit(0);
        ignore_user_abort(false);
        $entries = [];
        foreach ($files as $f) {
            if ($want && !isset($want[$f['token']])) {
                continue;
            }
            $p = DATA_DIR . '/originals/' . $f['disk'];
            if (!is_file($p)) {
                continue;
            }
            if ($f['crc'] === null) {
                $f['crc'] = file_crc($p);
                Db::run('UPDATE files SET crc = ? WHERE id = ?', [$f['crc'], $f['id']]);
            }
            $entries[] = ['name' => $f['name'], 'path' => $p, 'size' => filesize($p), 'crc' => (int) $f['crc'], 'time' => (int) $f['created_at']];
        }
        if (!$entries) {
            fail(404, 'Keine Dateien für den Download gefunden.');
        }
        while (ob_get_level()) { ob_end_clean(); }
        $zipName = slugify($g['title']) . ($want ? '-auswahl' : '') . '.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $zipName . '"');
        header('Content-Length: ' . Zip::length($entries));
        header('Cache-Control: private, no-store');
        header('X-Accel-Buffering: no');
        Zip::stream($entries);
        exit;
    }
    render('gallery', ['g' => $g, 'files' => $files]);
    exit;
}

if (preg_match('#^/f/([a-z0-9]{16})/(t|l|orig|share)$#', $path, $m)) {
    $f = Db::one('SELECT f.*, g.password_hash, g.allow_download, g.id AS gid FROM files f JOIN galleries g ON g.id = f.gallery_id WHERE f.token = ? AND f.status = "ready"', [$m[1]]);
    if (!$f) {
        http_response_code(404);
        exit;
    }
    $g = ['id' => $f['gid'], 'password_hash' => $f['password_hash']];
    if (!gallery_unlocked($g)) {
        http_response_code(403);
        exit;
    }
    $variant = $m[2];
    $mayDownload = is_admin() || $f['allow_download'];
    $orig = DATA_DIR . '/originals/' . $f['disk'];
    $base = pathinfo($f['name'], PATHINFO_FILENAME);
    if ($variant === 't' || $variant === 'l') {
        send_file(Preview::path($f, $variant), 'image/jpeg', null, true);
    }
    if (!$mayDownload) {
        http_response_code(403);
        exit;
    }
    if ($variant === 'share') {
        // Fürs Sichern am Handy: ein JPG. Bei RAW die Großansicht, sonst das Original.
        if ($f['kind'] === 'image' && preg_match('/\.jpe?g$/i', $f['name'])) {
            send_file($orig, 'image/jpeg', null, true);
        }
        send_file(Preview::path($f, 'l'), 'image/jpeg', null, true);
    }
    send_file($orig, 'application/octet-stream', $f['name'], false);
}

// ---------- Verwaltung ----------

if ($path === '/admin/setup') {
    if ($hasAdmin) {
        redirect('/admin');
    }
    $error = null;
    if ($isPost) {
        check_csrf();
        $pw = (string) ($_POST['password'] ?? '');
        if (strlen($pw) < 12) {
            $error = 'Bitte mindestens 12 Zeichen.';
        } elseif ($pw !== ($_POST['password2'] ?? '')) {
            $error = 'Die beiden Eingaben stimmen nicht überein.';
        } else {
            Db::setSetting('admin_hash', password_hash($pw, PASSWORD_DEFAULT));
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect('/admin');
        }
    }
    render('login', ['setup' => true, 'error' => $error]);
    exit;
}

if ($path === '/admin/login') {
    if (!$hasAdmin) {
        redirect('/admin/setup');
    }
    $error = null;
    if ($isPost) {
        check_csrf();
        $fails = array_filter((array) json_decode(Db::setting('login_fails') ?? '[]', true), fn($t) => $t > time() - 900);
        if (count($fails) >= 10) {
            $error = 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.';
        } elseif (password_verify((string) ($_POST['password'] ?? ''), Db::setting('admin_hash'))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            Db::setSetting('login_fails', '[]');
            redirect('/admin');
        } else {
            sleep(1);
            $fails[] = time();
            Db::setSetting('login_fails', json_encode(array_values($fails)));
            $error = 'Das Passwort stimmt nicht.';
        }
    }
    render('login', ['setup' => false, 'error' => $error]);
    exit;
}

if (!str_starts_with($path, '/admin')) {
    fail(404, 'Seite nicht gefunden.');
}
if (!is_admin()) {
    if (str_starts_with($path, '/admin/api/')) {
        fail(401, 'Nicht angemeldet.');
    }
    redirect($hasAdmin ? '/admin/login' : '/admin/setup');
}
if ($isPost) {
    check_csrf();
}

if ($path === '/admin/logout' && $isPost) {
    $_SESSION = [];
    session_destroy();
    redirect('/admin/login');
}

if ($path === '/admin') {
    $galleries = Db::all('SELECT g.*, (SELECT COUNT(*) FROM files f WHERE f.gallery_id = g.id AND f.status = "ready") AS n,
        (SELECT COALESCE(SUM(size), 0) FROM files f WHERE f.gallery_id = g.id) AS bytes,
        (SELECT token FROM files f WHERE f.gallery_id = g.id AND f.status = "ready" AND f.w > 0 ORDER BY name LIMIT 1) AS cover
        FROM galleries g ORDER BY created_at DESC');
    $free = @disk_free_space(DATA_DIR);
    render('admin_home', ['galleries' => $galleries, 'free' => $free === false ? null : (int) $free]);
    exit;
}

if ($path === '/admin/gallery/create' && $isPost) {
    $title = trim((string) ($_POST['title'] ?? ''));
    if ($title === '') {
        redirect('/admin');
    }
    do {
        $slug = slugify($title) . '-' . random_code(6);
    } while (Db::one('SELECT 1 FROM galleries WHERE slug = ?', [$slug]));
    Db::run('INSERT INTO galleries (slug, title, created_at) VALUES (?, ?, ?)', [$slug, mb_substr($title, 0, 120), time()]);
    redirect('/admin/gallery/' . Db::pdo()->lastInsertId());
}

if (preg_match('#^/admin/gallery/(\d+)(/save|/delete)?$#', $path, $m)) {
    $g = Db::one('SELECT * FROM galleries WHERE id = ?', [$m[1]]);
    if (!$g) {
        fail(404, 'Galerie nicht gefunden.');
    }
    $action = $m[2] ?? '';
    if ($action === '/save' && $isPost) {
        $title = trim((string) ($_POST['title'] ?? '')) ?: $g['title'];
        $hash = $g['password_hash'];
        $pw = (string) ($_POST['password'] ?? '');
        if (!empty($_POST['remove_password'])) {
            $hash = null;
        } elseif ($pw !== '') {
            $hash = password_hash($pw, PASSWORD_DEFAULT);
        }
        Db::run('UPDATE galleries SET title = ?, password_hash = ?, allow_download = ? WHERE id = ?',
            [mb_substr($title, 0, 120), $hash, empty($_POST['allow_download']) ? 0 : 1, $g['id']]);
        redirect('/admin/gallery/' . $g['id'] . '?saved=1');
    }
    if ($action === '/delete' && $isPost) {
        if (($_POST['confirm'] ?? '') !== $g['title']) {
            fail(400, 'Zum Löschen bitte den Galerietitel exakt eingeben.');
        }
        foreach (Db::all('SELECT * FROM files WHERE gallery_id = ?', [$g['id']]) as $f) {
            delete_file_row($f);
        }
        @rmdir(DATA_DIR . '/originals/' . $g['id']);
        @rmdir(DATA_DIR . '/previews/' . $g['id']);
        Db::run('DELETE FROM galleries WHERE id = ?', [$g['id']]);
        redirect('/admin');
    }
    $files = Db::all('SELECT * FROM files WHERE gallery_id = ? AND status != "uploading" ORDER BY name COLLATE NOCASE', [$g['id']]);
    render('admin_gallery', ['g' => $g, 'files' => $files]);
    exit;
}

// ---------- Schnittstelle fürs Hochladen ----------

if (!$isPost || !str_starts_with($path, '/admin/api/')) {
    fail(404, 'Seite nicht gefunden.');
}

$file = null;
if (isset($_GET['id'])) {
    $file = Db::one('SELECT * FROM files WHERE id = ?', [(int) $_GET['id']]);
    if (!$file) {
        fail(404, 'Datei nicht gefunden.');
    }
}
$partPath = fn(array $f) => DATA_DIR . '/originals/' . $f['disk'] . '.part';

switch ($path) {
    case '/admin/api/upload/start':
        $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $g = Db::one('SELECT * FROM galleries WHERE id = ?', [(int) ($in['gallery'] ?? 0)]);
        $name = safe_name((string) ($in['name'] ?? ''));
        $size = (int) ($in['size'] ?? 0);
        if (!$g || $size <= 0) {
            fail(400, 'Ungültige Angaben.');
        }
        $free = @disk_free_space(DATA_DIR);
        if ($free !== false && $free < $size + (200 << 20)) {
            fail(507, 'Nicht genug Speicherplatz auf dem Server.');
        }
        // Angefangenen Upload derselben Datei fortsetzen.
        $f = Db::one('SELECT * FROM files WHERE gallery_id = ? AND name = ? AND size = ? AND status = "uploading"', [$g['id'], $name, $size]);
        if (!$f) {
            $token = random_code(16);
            Db::run('INSERT INTO files (gallery_id, token, name, disk, size, kind, created_at) VALUES (?, ?, ?, "", ?, ?, ?)',
                [$g['id'], $token, $name, $size, Preview::kind($name), time()]);
            $id = (int) Db::pdo()->lastInsertId();
            $disk = $g['id'] . '/' . $id . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
            Db::run('UPDATE files SET disk = ? WHERE id = ?', [$disk, $id]);
            if (!is_dir(DATA_DIR . '/originals/' . $g['id'])) {
                mkdir(DATA_DIR . '/originals/' . $g['id'], 0750, true);
            }
            $f = Db::one('SELECT * FROM files WHERE id = ?', [$id]);
        }
        clearstatcache();
        $received = is_file($partPath($f)) ? filesize($partPath($f)) : 0;
        json_out(['id' => (int) $f['id'], 'received' => $received]);

    case '/admin/api/upload/chunk':
        if (!$file || $file['status'] !== 'uploading') {
            fail(409, 'Upload ist nicht mehr offen.');
        }
        $part = $partPath($file);
        $fh = fopen($part, 'c+b');
        if (!$fh || !flock($fh, LOCK_EX)) {
            fail(500, 'Datei kann nicht geschrieben werden.');
        }
        $have = fstat($fh)['size'];
        $offset = (int) ($_GET['offset'] ?? -1);
        if ($offset !== $have) {
            // Stand stimmt nicht überein: tatsächlichen Stand melden, der Browser setzt dort fort.
            flock($fh, LOCK_UN);
            fclose($fh);
            json_out(['received' => $have, 'resync' => true]);
        }
        fseek($fh, $have);
        $in = fopen('php://input', 'rb');
        $written = stream_copy_to_stream($in, $fh);
        $expected = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($written === false || $written !== $expected || $have + $written > $file['size']) {
            // Unvollständig angekommenes Teilstück verwerfen.
            ftruncate($fh, $have);
            flock($fh, LOCK_UN);
            fclose($fh);
            fail(400, 'Teilstück unvollständig angekommen.');
        }
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        json_out(['received' => $have + $written]);

    case '/admin/api/upload/finish':
        if (!$file) {
            fail(404, 'Datei nicht gefunden.');
        }
        if ($file['status'] === 'uploading') {
            clearstatcache();
            $part = $partPath($file);
            if (!is_file($part) || filesize($part) !== (int) $file['size']) {
                fail(409, 'Datei ist noch nicht vollständig.');
            }
            if (!rename($part, DATA_DIR . '/originals/' . $file['disk'])) {
                fail(500, 'Datei konnte nicht abgelegt werden.');
            }
            Db::run('UPDATE files SET status = "processing", received = size WHERE id = ?', [$file['id']]);
        }
        json_out(['ok' => true]);

    case '/admin/api/process':
        if (!$file || $file['status'] === 'uploading') {
            fail(409, 'Datei ist noch nicht vollständig.');
        }
        session_write_close();
        $res = Preview::build($file);
        Db::run('UPDATE files SET status = "ready", w = ?, h = ?, note = ?, crc = ? WHERE id = ?',
            [$res['w'] ?? null, $res['h'] ?? null, $res['note'] ?? null,
             file_crc(DATA_DIR . '/originals/' . $file['disk']), $file['id']]);
        // Gleichnamige ältere Datei wird ersetzt.
        foreach (Db::all('SELECT * FROM files WHERE gallery_id = ? AND name = ? AND id != ? AND status != "uploading"',
            [$file['gallery_id'], $file['name'], $file['id']]) as $old) {
            delete_file_row($old);
        }
        json_out(['file' => file_json(Db::one('SELECT * FROM files WHERE id = ?', [$file['id']]))]);

    case '/admin/api/file/delete':
        if ($file) {
            @unlink($partPath($file));
            delete_file_row($file);
        }
        json_out(['ok' => true]);
}

fail(404, 'Seite nicht gefunden.');
