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

if ($path === '/datenschutz') {
    render('privacy', ['text' => privacy_text()]);
    exit;
}

// ---------- Überwachung und Sicherung ----------

if ($path === '/health') {
    $checks = ['db' => false, 'storage' => false];
    try {
        $checks['db'] = Db::pdo()->query('PRAGMA quick_check')->fetchColumn() === 'ok';
    } catch (Throwable $e) {
    }
    $probe = DATA_DIR . '/tmp/health_' . bin2hex(random_bytes(4));
    $checks['storage'] = @file_put_contents($probe, 'x') === 1 && @unlink($probe)
        && is_dir(DATA_DIR . '/originals') && is_dir(DATA_DIR . '/previews');
    $ok = !in_array(false, $checks, true);
    if ($ok) {
        try { purge_expired_trash(); purge_old_log(); } catch (Throwable $e) { error_log($e->getMessage()); }
        try { flush_notifications(true); } catch (Throwable $e) { error_log($e->getMessage()); }
    }
    http_response_code($ok ? 200 : 503);
    header('Cache-Control: no-store');
    json_out(['ok' => $ok] + $checks);
}

if ($path === '/backup') {
    $token = (string) @file_get_contents(DATA_DIR . '/backup_token');
    $given = (string) ($_SERVER['HTTP_X_BACKUP_TOKEN'] ?? '');
    if (!$isPost || strlen($token) < 32 || !hash_equals($token, $given)) {
        http_response_code(404);
        exit;
    }
    json_out(['file' => Db::backup(), 'counts' => [
        'galleries' => (int) Db::one('SELECT COUNT(*) AS n FROM galleries')['n'],
        'files' => (int) Db::one('SELECT COUNT(*) AS n FROM files')['n'],
        'votes' => (int) Db::one('SELECT COUNT(*) AS n FROM votes')['n'],
    ]]);
}

$hasAdmin = Db::setting('admin_hash') !== null;

// ---------- Öffentliche Seiten ----------

if ($path === '/') {
    render('message', ['title' => SITE_NAME, 'message' => 'Kundenbereich. Bitte den Link aus der Einladung verwenden.', 'home' => true]);
    exit;
}

if (preg_match('#^/c/([a-z0-9-]+)$#', $path, $m)) {
    $c = Db::one('SELECT * FROM clients WHERE slug = ?', [$m[1]]);
    if (!$c) {
        fail(404, 'Diese Seite gibt es nicht oder nicht mehr.');
    }
    log_view('client_view', null, $c);
    render('client', ['c' => $c, 'galleries' => galleries_with_stats('g.client_id = ?', [$c['id']])]);
    exit;
}

if (preg_match('#^/g/([a-z0-9-]+)(/unlock|/zip|/vote|/votes|/join|/comment|/who|/guest)?$#', $path, $m)) {
    $g = Db::one('SELECT * FROM galleries WHERE slug = ? AND deleted_at IS NULL', [$m[1]]);
    if (!$g) {
        fail(404, 'Diese Galerie gibt es nicht oder nicht mehr.');
    }
    if (($m[2] ?? '') === '/unlock' && $isPost) {
        check_csrf();
        usleep(400000);
        if ($g['password_hash'] && password_verify((string) ($_POST['password'] ?? ''), $g['password_hash'])) {
            $_SESSION['unlocked'][$g['id']] = true;
            log_event('unlock', $g);
            redirect('/g/' . $g['slug']);
        }
        log_event('unlock_fail', $g);
        render('unlock', ['g' => $g, 'error' => 'Das Passwort stimmt nicht.']);
        exit;
    }
    if (!gallery_unlocked($g)) {
        render('unlock', ['g' => $g, 'error' => null]);
        exit;
    }
    $files = Db::all('SELECT * FROM files WHERE gallery_id = ? AND status = "ready" ORDER BY name COLLATE NOCASE', [$g['id']]);
    $votingOn = (bool) $g['voting'];
    $people = $votingOn ? people_of($g['client_id'] === null ? null : (int) $g['client_id']) : [];
    if (!$votingOn && in_array($m[2] ?? '', ['/vote', '/comment', '/join'], true)) {
        fail(403, 'In dieser Galerie wird nicht abgestimmt.');
    }
    $client = $g['client_id'] ? Db::one('SELECT * FROM clients WHERE id = ?', [$g['client_id']]) : null;
    if (($m[2] ?? '') === '/who') {
        // Gewählten Namen auf diesem Gerät merken, damit auch Downloads der Person zugeordnet werden.
        if (!$isPost || !$client) {
            fail(400, 'Nicht möglich.');
        }
        check_csrf();
        $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $pid = (int) ($in['person'] ?? 0);
        $p = $pid ? Db::one('SELECT id, name FROM people WHERE id = ? AND client_id = ?', [$pid, $client['id']]) : null;
        $cookie = 'fpw' . (int) $client['id'];
        $before = (int) ($_COOKIE[$cookie] ?? 0);
        set_cookie($cookie, $p ? (string) $p['id'] : '');
        set_cookie('fpg', '');
        unset($_COOKIE['fpg']);
        if ($p && $before !== (int) $p['id']) {
            backfill_name($p['name'], (int) $p['id']);
            if (empty($in['silent'])) {
                log_event('name', $g, $client, null, '', $p);
            }
        }
        json_out(['ok' => true]);
    }
    if (($m[2] ?? '') === '/guest') {
        // Name ohne Abstimmungsrecht: für „Jemand anderes“ und für Galerien ohne Abstimmung.
        if (!$isPost) {
            fail(405, 'Nicht erlaubt.');
        }
        check_csrf();
        $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')) ?? ''), 0, 40);
        if (mb_strlen($name) < 2) {
            fail(400, 'Bitte deinen Namen eingeben.');
        }
        set_cookie('fpg', rawurlencode($name));
        $_COOKIE['fpg'] = rawurlencode($name);
        if ($client) {
            set_cookie('fpw' . (int) $client['id'], '');
            unset($_COOKIE['fpw' . (int) $client['id']]);
        }
        backfill_name($name, null);
        log_event('name', $g, $client, null, 'ohne Abstimmung');
        json_out(['ok' => true, 'name' => $name]);
    }
    if (($m[2] ?? '') === '/votes') {
        session_write_close();
        json_out(['votes' => votes_of((int) $g['id']), 'people' => $people, 'comments' => comments_of((int) $g['id'])]);
    }
    if (($m[2] ?? '') === '/comment') {
        if (!$isPost) {
            fail(405, 'Nicht erlaubt.');
        }
        check_csrf();
        $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $person = (int) ($in['person'] ?? 0);
        $body = mb_substr(trim((string) ($in['body'] ?? '')), 0, 1000);
        $f = Db::one('SELECT id FROM files WHERE token = ? AND gallery_id = ? AND status = "ready"', [(string) ($in['token'] ?? ''), $g['id']]);
        if (!$f || !in_array($person, array_column($people, 'id')) || $body === '') {
            fail(400, 'Ungültige Angaben.');
        }
        // Eigene Kommentare (angemeldet) lösen keine Benachrichtigung aus.
        Db::run('INSERT INTO comments (file_id, person_id, body, created_at, notified) VALUES (?, ?, ?, ?, ?)', [$f['id'], $person, $body, time(), is_admin() ? 1 : 0]);
        flush_notifications();
        log_event('comment', $g, $client, Db::one('SELECT * FROM files WHERE id = ?', [$f['id']]), $body,
            Db::one('SELECT id, name FROM people WHERE id = ?', [$person]));
        json_out(['comments' => comments_of((int) $g['id'], (int) $f['id'])]);
    }
    if (($m[2] ?? '') === '/join') {
        // Namen selbst eintragen: bei offener Abfrage oder unter „Jemand anderes“. Vorhandene Namen werden wiederverwendet.
        if (!$isPost || !$client) {
            fail(403, 'Nicht erlaubt.');
        }
        check_csrf();
        $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')) ?? ''), 0, 40);
        if (mb_strlen($name) < 2) {
            fail(400, 'Bitte einen Namen eingeben.');
        }
        $p = Db::one('SELECT id, name FROM people WHERE client_id = ? AND name = ? COLLATE NOCASE', [$client['id'], $name]);
        if (!$p) {
            if (count($people) >= 300) {
                fail(400, 'Es sind bereits zu viele Namen eingetragen.');
            }
            Db::run('INSERT INTO people (client_id, name, extra) VALUES (?, ?, ?)', [$client['id'], $name, $client['open_names'] ? 0 : 1]);
            $p = ['id' => (int) Db::pdo()->lastInsertId(), 'name' => $name, 'created' => true];
        }
        set_cookie('fpw' . (int) $client['id'], (string) $p['id']);
        set_cookie('fpg', '');
        unset($_COOKIE['fpg']);
        backfill_name($p['name'], (int) $p['id']);
        log_event(isset($p['created']) ? 'name_new' : 'name', $g, $client, null, '', $p);
        json_out(['person' => ['id' => (int) $p['id'], 'name' => $p['name']]]);
    }
    if (($m[2] ?? '') === '/vote') {
        if (!$isPost) {
            fail(405, 'Nicht erlaubt.');
        }
        check_csrf();
        $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $person = (int) ($in['person'] ?? 0);
        $mark = $in['mark'] ?? null;
        $f = Db::one('SELECT id FROM files WHERE token = ? AND gallery_id = ? AND status = "ready"', [(string) ($in['token'] ?? ''), $g['id']]);
        if (!$f || !in_array($person, array_column($people, 'id')) || !in_array($mark, ['fav', 'block', null], true)) {
            fail(400, 'Ungültige Angaben.');
        }
        $_vprev = Db::one('SELECT mark FROM votes WHERE file_id = ? AND person_id = ?', [$f['id'], $person])['mark'] ?? null;
        if ($mark === null) {
            Db::run('DELETE FROM votes WHERE file_id = ? AND person_id = ?', [$f['id'], $person]);
        } else {
            Db::run('INSERT INTO votes (file_id, person_id, mark, updated_at) VALUES (?, ?, ?, ?)
                ON CONFLICT(file_id, person_id) DO UPDATE SET mark = excluded.mark, updated_at = excluded.updated_at',
                [$f['id'], $person, $mark, time()]);
        }
        $prev = $_vprev ?? null;
        log_event($mark === null ? ($prev === 'block' ? 'unblock' : 'unfav') : $mark, $g, $client,
            Db::one('SELECT * FROM files WHERE id = ?', [$f['id']]), '', Db::one('SELECT id, name FROM people WHERE id = ?', [$person]));
        json_out(['votes' => votes_of((int) $g['id'], (int) $f['id'])]);
    }
    if (($m[2] ?? '') === '/zip') {
        if (!$isPost) {
            redirect('/g/' . $g['slug']);
        }
        if (!has_identity($client)) {
            fail(403, 'Bitte gib zuerst deinen Namen an, dann klappt der Download.');
        }
        if (!is_admin() && !$g['allow_download']) {
            fail(403, 'Der Download ist für diese Galerie nicht freigegeben.');
        }
        $want = array_flip(array_filter(explode(',', (string) ($_POST['tokens'] ?? ''))));
        session_write_close();
        @set_time_limit(0);
        ignore_user_abort(false);
        $entries = [];
        $primaries = pairs($files)[1];
        // Gesperrte Fotos bekommt nur der Fotograf selbst.
        $blocked = is_admin() ? [] : blocked_ids($g);
        $withRaw = !empty($_POST['raw']);
        foreach ($files as $f) {
            if (isset($primaries[$f['id']])) {
                // RAW zu einem JPG: nur auf Wunsch, und nur wenn das JPG dabei ist.
                if (!$withRaw || ($want && !isset($want[$primaries[$f['id']]['token']]))) {
                    continue;
                }
            } elseif ($want && !isset($want[$f['token']])) {
                continue;
            }
            if (isset($blocked[(int) $f['id']])) {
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
            $entries[] = ['id' => (int) $f['id'], 'name' => $f['name'], 'path' => $p, 'size' => filesize($p), 'crc' => (int) $f['crc'], 'time' => (int) $f['created_at']];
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
        $zipBytes = array_sum(array_column($entries, 'size'));
        log_event('zip', $g, $client, null, ($want ? 'Auswahl: ' : 'Alle: ') . count($entries) . ' Dateien, ' . human_size((int) $zipBytes)
            . ($withRaw ? ', mit RAW' : ''), null, array_column($entries, 'id'));
        Zip::stream($entries);
        exit;
    }
    log_view('view', $g, $client);
    $sort = ($_GET['sort'] ?? '') === 'name' ? 'name' : 'time';
    render('gallery', ['g' => $g, 'files' => sort_files($files, $sort), 'people' => $people, 'client' => $client, 'sort' => $sort,
        'mePerson' => current_person($client), 'guest' => current_guest()]);
    exit;
}

if (preg_match('#^/f/([a-z0-9]{16})/(t|tw|l|w|v|orig|share)$#', $path, $m)) {
    $f = Db::one('SELECT f.*, g.password_hash, g.allow_download, g.watermark, g.voting, g.client_id AS client_id_g, g.id AS gid FROM files f JOIN galleries g ON g.id = f.gallery_id WHERE f.token = ? AND f.status = "ready" AND g.deleted_at IS NULL', [$m[1]]);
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
    $marked = $f['watermark'] && !is_admin();
    $logG = ['id' => $f['gid'], 'client_id' => $f['client_id_g'] ?? null];
    $logFile = ['id' => $f['id'], 'name' => $f['name']];
    $firstByte = !isset($_SERVER['HTTP_RANGE']) || preg_match('/^bytes=0-/', (string) $_SERVER['HTTP_RANGE']);
    if ($variant === 'v') {
        // Video in der Galerie abspielen: Original mit Unterstützung für Vor- und Zurückspulen.
        if ($f['kind'] !== 'video') {
            http_response_code(404);
            exit;
        }
        if ($firstByte && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
            log_view_file('play', $logG, $logFile);
        }
        send_file($orig, video_mime($f['name']), null, false);
    }
    if ($variant === 'tw' || ($variant === 't' && $marked)) {
        session_write_close();
        send_file(Preview::watermarked($f, 't'), 'image/jpeg', null, $variant === 'tw');
    }
    if ($variant === 't') {
        send_file(Preview::path($f, 't'), 'image/jpeg', null, true);
    }
    if ($variant === 'w' || ($variant === 'l' && $marked)) {
        session_write_close();
        send_file(Preview::watermarked($f), 'image/jpeg', null, $variant === 'w', $base . '.jpg');
    }
    if ($variant === 'l') {
        send_file(Preview::path($f, 'l'), 'image/jpeg', null, true, $base . '.jpg');
    }
    if (!$mayDownload) {
        http_response_code(403);
        exit;
    }
    if (!is_admin() && isset(blocked_ids(['id' => $f['gid'], 'voting' => $f['voting']])[(int) $f['id']])) {
        log_event('blocked_try', $logG, null, $logFile);
        fail(403, 'Dieses Foto ist gesperrt und lässt sich nicht herunterladen.');
    }
    if (!has_identity($logG['client_id'] ? ['id' => $logG['client_id']] : null)) {
        fail(403, 'Bitte gib zuerst deinen Namen an, dann klappt der Download.');
    }
    if ($firstByte && ($_SERVER['REQUEST_METHOD'] ?? '') !== 'HEAD') {
        log_event($variant === 'share' ? 'save' : 'download', $logG, null, $logFile);
    }
    if ($variant === 'share') {
        // Fürs Sichern am Handy: ein JPG. Bei RAW die Großansicht, sonst das Original.
        if ($f['kind'] === 'image' && preg_match('/\.jpe?g$/i', $f['name'])) {
            send_file($orig, 'image/jpeg', null, true);
        }
        send_file($marked ? Preview::watermarked($f) : Preview::path($f, 'l'), 'image/jpeg', null, !$marked);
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
            // Nach der Anmeldung dorthin, wo man hinwollte, etwa zur Verwaltung der gerade angesehenen Galerie.
            $next = (string) ($_GET['next'] ?? '');
            redirect(preg_match('#^/admin(/[a-z0-9/_-]*)?$#i', $next) ? $next : '/admin');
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

if ($path === '/admin/reset') {
    $sent = false;
    if ($isPost) {
        check_csrf();
        $to = Db::setting('admin_email');
        if ($to && (int) Db::setting('reset_sent') < time() - 300) {
            $token = bin2hex(random_bytes(24));
            Db::setSetting('reset_hash', hash('sha256', $token));
            Db::setSetting('reset_until', (string) (time() + 3600));
            Db::setSetting('reset_sent', (string) time());
            send_mail($to, 'Passwort für das Foto-Portal zurücksetzen',
                "Über diesen Link kannst du ein neues Passwort festlegen. Er gilt eine Stunde.\n\n"
                . base_url() . '/admin/reset/' . $token . "\n\nWenn du das nicht angefordert hast, kannst du diese E-Mail ignorieren.\n");
        }
        $sent = true;
    }
    render('reset', ['mode' => 'request', 'sent' => $sent, 'error' => null]);
    exit;
}

if (preg_match('#^/admin/reset/([a-f0-9]{48})$#', $path, $m)) {
    $valid = Db::setting('reset_hash') && hash_equals((string) Db::setting('reset_hash'), hash('sha256', $m[1]))
        && (int) Db::setting('reset_until') > time();
    if (!$valid) {
        fail(400, 'Dieser Link ist abgelaufen oder wurde schon benutzt. Bitte fordere einen neuen an.');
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
            Db::setSetting('reset_hash', '');
            Db::setSetting('login_fails', '[]');
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            redirect('/admin');
        }
    }
    render('reset', ['mode' => 'set', 'sent' => false, 'error' => $error]);
    exit;
}

if (!str_starts_with($path, '/admin')) {
    fail(404, 'Seite nicht gefunden.');
}
if (!is_admin()) {
    if (str_starts_with($path, '/admin/api/')) {
        fail(401, 'Nicht angemeldet.');
    }
    redirect($hasAdmin ? '/admin/login' . ($path !== '/admin' ? '?next=' . rawurlencode($path) : '') : '/admin/setup');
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
    $clients = Db::all('SELECT c.*, (SELECT COUNT(*) FROM galleries g WHERE g.client_id = c.id AND g.deleted_at IS NULL) AS n,
        (SELECT GROUP_CONCAT(name, ", ") FROM people p WHERE p.client_id = c.id) AS people
        FROM clients c ORDER BY name COLLATE NOCASE');
    $free = @disk_free_space(DATA_DIR);
    purge_expired_trash();
    render('admin_home', ['clients' => $clients, 'galleries' => galleries_with_stats('g.client_id IS NULL'),
        'trash' => (int) Db::one('SELECT COUNT(*) AS n FROM galleries WHERE deleted_at IS NOT NULL')['n'],
        'free' => $free === false ? null : (int) $free]);
    exit;
}

if ($path === '/admin/settings') {
    $msg = null;
    $error = null;
    if ($isPost && isset($_POST['notice_default'])) {
        Db::setSetting('notice_default', mb_substr(trim((string) $_POST['notice_default']), 0, 4000));
        Db::setSetting('contact', mb_substr(trim((string) ($_POST['contact'] ?? '')), 0, 1000));
        $msg = 'Gespeichert.';
    } elseif ($isPost && isset($_POST['privacy_text'])) {
        $t = trim(str_replace("\r", '', (string) $_POST['privacy_text']));
        Db::setSetting('privacy_text', !empty($_POST['privacy_reset']) ? '' : mb_substr($t, 0, 20000));
        $msg = !empty($_POST['privacy_reset']) ? 'Die Datenschutzseite zeigt wieder die Vorlage.' : 'Gespeichert.';
    } elseif ($isPost && isset($_POST['email'])) {
        $email = trim((string) $_POST['email']);
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Das ist keine gültige E-Mail-Adresse.';
        } else {
            Db::setSetting('admin_email', $email);
            Db::setSetting('notify_comments', empty($_POST['notify_comments']) ? '0' : '1');
            $msg = 'Gespeichert.';
            if ($email !== '' && !empty($_POST['testmail'])) {
                $ok = send_mail($email, 'Test aus dem Foto-Portal', "Diese E-Mail bestätigt, dass das Foto-Portal dir schreiben kann.\n\n" . base_url() . "/admin\n");
                $msg = $ok ? 'Gespeichert. Die Test-E-Mail ist unterwegs.' : 'Gespeichert, aber der Server konnte die Test-E-Mail nicht verschicken.';
            }
        }
    } elseif ($isPost && isset($_POST['new'])) {
        if (!password_verify((string) ($_POST['current'] ?? ''), (string) Db::setting('admin_hash'))) {
            $error = 'Das aktuelle Passwort stimmt nicht.';
        } elseif (strlen((string) $_POST['new']) < 12) {
            $error = 'Das neue Passwort braucht mindestens 12 Zeichen.';
        } elseif ($_POST['new'] !== ($_POST['new2'] ?? '')) {
            $error = 'Die beiden Eingaben stimmen nicht überein.';
        } else {
            Db::setSetting('admin_hash', password_hash((string) $_POST['new'], PASSWORD_DEFAULT));
            $msg = 'Das Passwort ist geändert.';
        }
    }
    render('admin_settings', ['msg' => $msg, 'error' => $error, 'email' => (string) Db::setting('admin_email'),
        'notify' => Db::setting('notify_comments') === '1',
        'noticeDefault' => (string) Db::setting('notice_default'), 'contact' => (string) Db::setting('contact'),
        'privacy' => privacy_text(), 'privacyOwn' => trim((string) Db::setting('privacy_text')) !== '']);
    exit;
}

if ($path === '/admin/log' || $path === '/admin/log.csv') {
    purge_old_log();
    $where = ['1 = 1'];
    $params = [];
    $gid = (int) ($_GET['g'] ?? 0);
    $cid = (int) ($_GET['c'] ?? 0);
    $who = trim((string) ($_GET['p'] ?? ''));
    $kind = (string) ($_GET['k'] ?? '');
    $fid = (int) ($_GET['f'] ?? 0);
    $where[] = 'a.person_name IS NOT NULL';
    if ($fid) { $where[] = "(a.file_id = ? OR (',' || COALESCE(a.files, '') || ',') LIKE ?)"; $params[] = $fid; $params[] = '%,' . $fid . ',%'; }
    if ($gid) { $where[] = 'a.gallery_id = ?'; $params[] = $gid; }
    if ($cid) { $where[] = 'a.client_id = ?'; $params[] = $cid; }
    if ($who !== '') { $where[] = 'a.person_name = ?'; $params[] = $who; }
    if ($kind === 'dl') { $where[] = 'a.kind IN ("download", "save", "zip")'; }
    elseif ($kind === 'vote') { $where[] = 'a.kind IN ("fav", "unfav", "block", "unblock", "comment")'; }
    elseif ($kind === 'view') { $where[] = 'a.kind IN ("view", "client_view", "unlock", "unlock_fail", "name", "name_new", "play")'; }
    $w = implode(' AND ', $where);
    $sql = 'SELECT a.*, g.title AS gallery, c.name AS client, f.token AS file_token, f.w AS file_w FROM activity a
        LEFT JOIN galleries g ON g.id = a.gallery_id LEFT JOIN clients c ON c.id = a.client_id
        LEFT JOIN files f ON f.id = a.file_id WHERE ' . $w . ' ORDER BY a.at DESC, a.id DESC';
    if ($path === '/admin/log.csv') {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="protokoll-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Zeit', 'Kunde', 'Galerie', 'Name', 'Aktion', 'Datei', 'Details', 'Gerät', 'Gerätekennung'], ';');
        foreach (Db::all($sql, $params) as $r) {
            fputcsv($out, [date('d.m.Y H:i:s', (int) $r['at']), $r['client'], $r['gallery'], $r['person_name'],
                LOG_KINDS[$r['kind']] ?? $r['kind'], $r['file_name'], $r['detail'], $r['device_label'], $r['device']], ';');
        }
        exit;
    }
    $page = max(1, (int) ($_GET['s'] ?? 1));
    $rows = Db::all($sql . ' LIMIT 201 OFFSET ' . (($page - 1) * 200), $params);
    // Vorschaubilder für die Dateien in ZIP-Downloads auf einen Schlag holen.
    $zipIds = [];
    foreach ($rows as $r) {
        foreach (array_filter(explode(',', (string) $r['files'])) as $id) { $zipIds[(int) $id] = true; }
    }
    $thumbs = [];
    if ($zipIds) {
        foreach (array_chunk(array_keys($zipIds), 500) as $chunk) {
            foreach (Db::all('SELECT id, token, name, w FROM files WHERE id IN (' . implode(',', $chunk) . ')') as $t) { $thumbs[(int) $t['id']] = $t; }
        }
    }
    $fileRow = $fid ? Db::one('SELECT f.*, g.title AS gallery FROM files f JOIN galleries g ON g.id = f.gallery_id WHERE f.id = ?', [$fid]) : null;
    $summary = Db::all('SELECT COALESCE(a.person_name, "ohne Namen") AS name, MAX(a.person_id IS NOT NULL) AS voter,
        SUM(a.kind IN ("view", "client_view")) AS views, SUM(a.kind IN ("download", "save")) AS files,
        SUM(a.kind = "zip") AS zips, SUM(a.kind = "fav") - SUM(a.kind = "unfav") AS favs,
        SUM(a.kind = "block") - SUM(a.kind = "unblock") AS blocks, SUM(a.kind = "comment") AS comments,
        COUNT(DISTINCT a.device) AS devices, MAX(a.at) AS last
        FROM activity a WHERE ' . $w . ' GROUP BY COALESCE(a.person_name, "ohne Namen") ORDER BY last DESC', $params);
    render('admin_log', ['rows' => $rows, 'summary' => $summary, 'page' => $page, 'gid' => $gid, 'cid' => $cid, 'who' => $who, 'kind' => $kind,
        'galleryRow' => $gid ? Db::one('SELECT * FROM galleries WHERE id = ?', [$gid]) : null,
        'clientRow' => $cid ? Db::one('SELECT * FROM clients WHERE id = ?', [$cid]) : null,
        'clients' => Db::all('SELECT id, name FROM clients ORDER BY name COLLATE NOCASE'),
        'thumbs' => $thumbs, 'fid' => $fid, 'fileRow' => $fileRow]);
    exit;
}

if ($path === '/admin/trash') {
    purge_expired_trash();
    render('admin_trash', ['galleries' => galleries_with_stats('1 = 1', [], true)]);
    exit;
}

if ($path === '/admin/client/create' && $isPost) {
    $name = trim((string) ($_POST['name'] ?? ''));
    if ($name === '') {
        redirect('/admin');
    }
    do {
        $slug = slugify($name) . '-' . random_code(6);
    } while (Db::one('SELECT 1 FROM clients WHERE slug = ?', [$slug]));
    Db::run('INSERT INTO clients (slug, name, created_at) VALUES (?, ?, ?)', [$slug, mb_substr($name, 0, 120), time()]);
    redirect('/admin/client/' . Db::pdo()->lastInsertId());
}

if (preg_match('#^/admin/client/(\d+)(/people/add|/people/delete|/delete|/save)?$#', $path, $m)) {
    $c = Db::one('SELECT * FROM clients WHERE id = ?', [$m[1]]);
    if (!$c) {
        fail(404, 'Kunde nicht gefunden.');
    }
    $action = $m[2] ?? '';
    if ($isPost && $action === '/people/add') {
        foreach (preg_split('/[,;\n]+/', (string) ($_POST['names'] ?? '')) as $n) {
            $n = mb_substr(trim($n), 0, 40);
            if ($n !== '' && !Db::one('SELECT 1 FROM people WHERE client_id = ? AND name = ? COLLATE NOCASE', [$c['id'], $n])) {
                Db::run('INSERT INTO people (client_id, name) VALUES (?, ?)', [$c['id'], $n]);
            }
        }
        redirect('/admin/client/' . $c['id']);
    }
    if ($isPost && $action === '/save') {
        if (isset($_POST['notice'])) {
            Db::run('UPDATE clients SET notice = ? WHERE id = ?', [mb_substr(trim((string) $_POST['notice']), 0, 4000), $c['id']]);
        } else {
            $name = trim((string) ($_POST['name'] ?? '')) ?: $c['name'];
            Db::run('UPDATE clients SET name = ?, open_names = ? WHERE id = ?',
                [mb_substr($name, 0, 120), empty($_POST['open_names']) ? 0 : 1, $c['id']]);
        }
        redirect('/admin/client/' . $c['id']);
    }
    if ($isPost && $action === '/people/delete') {
        Db::run('DELETE FROM people WHERE id = ? AND client_id = ?', [(int) ($_POST['person'] ?? 0), $c['id']]);
        redirect('/admin/client/' . $c['id']);
    }
    if ($isPost && $action === '/delete') {
        if (Db::one('SELECT 1 FROM galleries WHERE client_id = ?', [$c['id']])) {
            fail(400, 'Der Kunde hat noch Galerien, eventuell im Papierkorb. Bitte zuerst die Galerien endgültig löschen oder verschieben.');
        }
        Db::run('DELETE FROM clients WHERE id = ?', [$c['id']]);
        redirect('/admin');
    }
    render('admin_client', ['c' => $c, 'people' => people_of((int) $c['id']),
        'galleries' => galleries_with_stats('g.client_id = ?', [$c['id']])]);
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
    $cid = Db::one('SELECT id FROM clients WHERE id = ?', [(int) ($_POST['client_id'] ?? 0)])['id'] ?? null;
    Db::run('INSERT INTO galleries (slug, title, client_id, created_at) VALUES (?, ?, ?, ?)', [$slug, mb_substr($title, 0, 120), $cid, time()]);
    redirect('/admin/gallery/' . Db::pdo()->lastInsertId());
}

if (preg_match('#^/admin/gallery/(\d+)(/save|/delete|/uncomment|/restore|/purge)?$#', $path, $m)) {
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
        $cid = Db::one('SELECT id FROM clients WHERE id = ?', [(int) ($_POST['client_id'] ?? 0)])['id'] ?? null;
        if ($cid !== ($g['client_id'] === null ? null : (int) $g['client_id'])) {
            // Beim Wechsel des Kunden passen die bisherigen Stimmen nicht mehr zu den Personen.
            Db::run('DELETE FROM votes WHERE file_id IN (SELECT id FROM files WHERE gallery_id = ?)', [$g['id']]);
            Db::run('DELETE FROM comments WHERE file_id IN (SELECT id FROM files WHERE gallery_id = ?)', [$g['id']]);
        }
        Db::run('UPDATE galleries SET title = ?, password_hash = ?, allow_download = ?, watermark = ?, voting = ?, notice = ?, client_id = ? WHERE id = ?',
            [mb_substr($title, 0, 120), $hash, empty($_POST['allow_download']) ? 0 : 1, empty($_POST['watermark']) ? 0 : 1,
             empty($_POST['voting']) ? 0 : 1, mb_substr(trim((string) ($_POST['notice'] ?? '')), 0, 4000), $cid, $g['id']]);
        redirect('/admin/gallery/' . $g['id'] . '?saved=1');
    }
    if ($action === '/delete' && $isPost) {
        Db::run('UPDATE galleries SET deleted_at = ? WHERE id = ?', [time(), $g['id']]);
        $_SESSION['flash'] = '„' . $g['title'] . '“ liegt jetzt im Papierkorb und lässt sich ' . TRASH_DAYS . ' Tage lang wiederherstellen.';
        redirect($g['client_id'] ? '/admin/client/' . $g['client_id'] : '/admin');
    }
    if ($action === '/restore' && $isPost) {
        Db::run('UPDATE galleries SET deleted_at = NULL WHERE id = ?', [$g['id']]);
        redirect('/admin/gallery/' . $g['id']);
    }
    if ($action === '/purge' && $isPost) {
        if ($g['deleted_at'] === null) {
            fail(400, 'Endgültig löschen geht nur aus dem Papierkorb.');
        }
        purge_gallery($g);
        redirect('/admin/trash');
    }
    if ($g['deleted_at'] !== null) {
        redirect('/admin/trash');
    }
    if ($action === '/uncomment' && $isPost) {
        Db::run('DELETE FROM comments WHERE id = ? AND file_id IN (SELECT id FROM files WHERE gallery_id = ?)', [(int) ($_POST['comment'] ?? 0), $g['id']]);
        redirect('/admin/gallery/' . $g['id']);
    }
    $files = Db::all('SELECT * FROM files WHERE gallery_id = ? AND status != "uploading" ORDER BY name COLLATE NOCASE', [$g['id']]);
    render('admin_gallery', ['g' => $g, 'files' => $files,
        'clients' => Db::all('SELECT id, name FROM clients ORDER BY name COLLATE NOCASE'),
        'people' => people_of($g['client_id'] === null ? null : (int) $g['client_id']),
        'votes' => votes_of((int) $g['id']), 'comments' => comments_of((int) $g['id'])]);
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
    case '/admin/api/upload/check':
        // Vor dem Hochladen: Welche der gewählten Dateien liegen schon vollständig in der Galerie?
        $in = json_decode(file_get_contents('php://input') ?: '', true) ?: [];
        $have = [];
        foreach (Db::all('SELECT name, size FROM files WHERE gallery_id = ? AND status = "ready"', [(int) ($in['gallery'] ?? 0)]) as $row) {
            $have[$row['name'] . '|' . $row['size']] = true;
        }
        $done = [];
        foreach (array_slice((array) ($in['files'] ?? []), 0, 5000) as $i => $f) {
            if (isset($have[safe_name((string) ($f['n'] ?? '')) . '|' . (int) ($f['s'] ?? 0)])) {
                $done[] = $i;
            }
        }
        json_out(['done' => $done]);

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
        // Dieselbe Datei (Name und Größe) schon da? Fertige überspringen, angefangene fortsetzen.
        $f = Db::one('SELECT * FROM files WHERE gallery_id = ? AND name = ? AND size = ?
            ORDER BY CASE status WHEN "ready" THEN 0 WHEN "processing" THEN 1 ELSE 2 END LIMIT 1', [$g['id'], $name, $size]);
        if ($f && $f['status'] === 'ready') {
            json_out(['id' => (int) $f['id'], 'received' => $size, 'done' => true, 'file' => file_json($f)]);
        }
        if ($f && $f['status'] === 'processing') {
            json_out(['id' => (int) $f['id'], 'received' => $size]);
        }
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
        Db::run('UPDATE files SET status = "ready", w = ?, h = ?, note = ?, crc = ?, taken_at = ? WHERE id = ?',
            [$res['w'] ?? null, $res['h'] ?? null, $res['note'] ?? null,
             file_crc(DATA_DIR . '/originals/' . $file['disk']),
             Raw::takenAt(DATA_DIR . '/originals/' . $file['disk']) ?? 0, $file['id']]);
        // Gleichnamige ältere Datei wird ersetzt.
        foreach (Db::all('SELECT * FROM files WHERE gallery_id = ? AND name = ? AND id != ? AND status != "uploading"',
            [$file['gallery_id'], $file['name'], $file['id']]) as $old) {
            delete_file_row($old);
        }
        @unlink(Preview::path($file, 'w'));
        @unlink(Preview::path($file, 'tw'));
        merge_pairs((int) $file['gallery_id']);
        json_out(['file' => file_json(Db::one('SELECT * FROM files WHERE id = ?', [$file['id']]))]);

    case '/admin/api/poster':
        // Standbild eines Videos, im Browser beim Hochladen erzeugt.
        if (!$file || $file['kind'] !== 'video' || $file['status'] !== 'ready') {
            fail(400, 'Kein Video.');
        }
        $tmp = DATA_DIR . '/tmp/poster_' . $file['id'] . '.jpg';
        $in = fopen('php://input', 'rb');
        $out = fopen($tmp, 'wb');
        $bytes = stream_copy_to_stream($in, $out, 8 << 20);
        fclose($out);
        $info = @getimagesize($tmp);
        $res = ($bytes && $info && $info[2] === IMAGETYPE_JPEG) ? Preview::fromImage($file, $tmp) : null;
        @unlink($tmp);
        if (!$res) {
            fail(400, 'Standbild konnte nicht verarbeitet werden.');
        }
        Db::run('UPDATE files SET w = ?, h = ? WHERE id = ?', [$res[0], $res[1], $file['id']]);
        json_out(['file' => file_json(Db::one('SELECT * FROM files WHERE id = ?', [$file['id']]))]);

    case '/admin/api/file/delete':
        if ($file) {
            @unlink($partPath($file));
            delete_file_row($file);
        }
        json_out(['ok' => true]);
}

fail(404, 'Seite nicht gefunden.');
