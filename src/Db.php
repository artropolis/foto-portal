<?php
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $pdo = new PDO('sqlite:' . DATA_DIR . '/portal.sqlite');
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            $pdo->exec('PRAGMA journal_mode = WAL');
            $pdo->exec('PRAGMA busy_timeout = 10000');
            $pdo->exec('PRAGMA foreign_keys = ON');
            self::$pdo = $pdo;
            self::migrate();
        }
        return self::$pdo;
    }

    private static function migrate(): void
    {
        $pdo = self::$pdo;
        $version = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
        if ($version < 1) {
            $pdo->exec('
                CREATE TABLE settings (k TEXT PRIMARY KEY, v TEXT NOT NULL);
                CREATE TABLE galleries (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    slug TEXT NOT NULL UNIQUE,
                    title TEXT NOT NULL,
                    password_hash TEXT,
                    allow_download INTEGER NOT NULL DEFAULT 1,
                    created_at INTEGER NOT NULL
                );
                CREATE TABLE files (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    gallery_id INTEGER NOT NULL REFERENCES galleries(id) ON DELETE CASCADE,
                    token TEXT NOT NULL UNIQUE,
                    name TEXT NOT NULL,
                    disk TEXT NOT NULL,
                    size INTEGER NOT NULL,
                    received INTEGER NOT NULL DEFAULT 0,
                    kind TEXT NOT NULL,
                    status TEXT NOT NULL DEFAULT "uploading",
                    w INTEGER, h INTEGER,
                    note TEXT,
                    created_at INTEGER NOT NULL
                );
                CREATE INDEX files_gallery ON files(gallery_id, name);
                PRAGMA user_version = 1;
            ');
        }
        if ($version < 2) {
            // Prüfsumme je Datei, damit der ZIP-Download ohne Vorablesen starten kann.
            $pdo->exec('ALTER TABLE files ADD COLUMN crc INTEGER; PRAGMA user_version = 2;');
        }
        if ($version < 3) {
            // Kundenordner mit Personen; Galerien hängen darunter. Stimmen je Person und Foto.
            $pdo->exec('
                CREATE TABLE clients (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    slug TEXT NOT NULL UNIQUE,
                    name TEXT NOT NULL,
                    created_at INTEGER NOT NULL
                );
                CREATE TABLE people (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE,
                    name TEXT NOT NULL
                );
                ALTER TABLE galleries ADD COLUMN client_id INTEGER REFERENCES clients(id) ON DELETE SET NULL;
                CREATE TABLE votes (
                    file_id INTEGER NOT NULL REFERENCES files(id) ON DELETE CASCADE,
                    person_id INTEGER NOT NULL REFERENCES people(id) ON DELETE CASCADE,
                    mark TEXT NOT NULL,
                    updated_at INTEGER NOT NULL,
                    PRIMARY KEY (file_id, person_id)
                );
                PRAGMA user_version = 3;
            ');
        }
        if ($version < 4) {
            // Offene Namensabfrage je Kunde; dazu die ersten Kunden mit ihren Personen.
            $pdo->exec('ALTER TABLE clients ADD COLUMN open_names INTEGER NOT NULL DEFAULT 0');
            $seed = [
                'SDP' => [0, ['Vincent', 'Dag', 'Arne']],
                'Please Madame' => [0, ['Dominik', 'Niklas', 'Laurenz', 'Martin', 'Arne']],
                'SPÖ' => [1, []],
            ];
            $abc = 'abcdefghjkmnpqrstuvwxyz23456789';
            foreach ($seed as $name => [$open, $names]) {
                $st = $pdo->prepare('SELECT 1 FROM clients WHERE name = ? COLLATE NOCASE');
                $st->execute([$name]);
                if ($st->fetchColumn()) {
                    continue;
                }
                $slug = strtolower(str_replace([' ', 'Ö'], ['-', 'oe'], $name)) . '-';
                for ($i = 0; $i < 6; $i++) {
                    $slug .= $abc[random_int(0, strlen($abc) - 1)];
                }
                $pdo->prepare('INSERT INTO clients (slug, name, open_names, created_at) VALUES (?, ?, ?, ?)')
                    ->execute([$slug, $name, $open, time()]);
                $cid = $pdo->lastInsertId();
                foreach ($names as $n) {
                    $pdo->prepare('INSERT INTO people (client_id, name) VALUES (?, ?)')->execute([$cid, $n]);
                }
            }
            $pdo->exec('PRAGMA user_version = 4');
        }
        if ($version < 5) {
            $pdo->exec('
                CREATE TABLE comments (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    file_id INTEGER NOT NULL REFERENCES files(id) ON DELETE CASCADE,
                    person_id INTEGER NOT NULL REFERENCES people(id) ON DELETE CASCADE,
                    body TEXT NOT NULL,
                    created_at INTEGER NOT NULL
                );
                CREATE INDEX comments_file ON comments(file_id);
                ALTER TABLE galleries ADD COLUMN watermark INTEGER NOT NULL DEFAULT 0;
                PRAGMA user_version = 5;
            ');
        }
        if ($version < 6) {
            $pdo->exec('ALTER TABLE comments ADD COLUMN notified INTEGER NOT NULL DEFAULT 0; PRAGMA user_version = 6;');
        }
        if ($version < 7) {
            // Nutzungshinweis (allgemein, je Kunde, je Galerie) und Abstimmung je Galerie abschaltbar.
            $pdo->exec('
                ALTER TABLE galleries ADD COLUMN voting INTEGER NOT NULL DEFAULT 1;
                ALTER TABLE galleries ADD COLUMN notice TEXT;
                ALTER TABLE clients ADD COLUMN notice TEXT;
            ');
            $set = $pdo->prepare('INSERT OR IGNORE INTO settings (k, v) VALUES (?, ?)');
            $set->execute(['notice_default', 'Die Fotos dürfen, wenn nicht anders vereinbart, erst nach Freigabe genutzt werden.']);
            $set->execute(['contact', "Arne Müseler\nHöglstraße 10\n5020 Salzburg\nÖsterreich\n\nhallo@arne-mueseler.com\narne-mueseler.com\n004366488540700"]);
            $pdo->prepare('UPDATE clients SET notice = ? WHERE name = ? COLLATE NOCASE')->execute([
                'Es dürfen nur Fotos genutzt werden, auf denen man selbst oder niemand aus Crew und Band zu sehen ist. '
                . 'Sollten andere Mitglieder der Band oder Crew erkennbar sein, muss bei diesen angefragt werden.', 'SDP']);
            $pdo->exec('PRAGMA user_version = 7');
        }
        if ($version < 8) {
            // Aufnahmezeit je Datei (NULL = noch nicht gelesen, 0 = keine vorhanden); E-Mail-Adresse vorbelegen.
            $pdo->exec('ALTER TABLE files ADD COLUMN taken_at INTEGER');
            $mail = $pdo->query("SELECT v FROM settings WHERE k = 'admin_email'")->fetchColumn();
            if ($mail === false || trim((string) $mail) === '') {
                $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')
                    ->execute(['admin_email', 'hallo@arne-mueseler.com']);
                $pdo->prepare('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v')
                    ->execute(['notify_comments', '1']);
            }
            $pdo->exec('PRAGMA user_version = 8');
        }
        if ($version < 9) {
            // Papierkorb: gelöschte Galerien bleiben 30 Tage wiederherstellbar.
            $pdo->exec('ALTER TABLE galleries ADD COLUMN deleted_at INTEGER; PRAGMA user_version = 9;');
        }
        if ($version < 10) {
            // Protokoll: wer hat wann was angesehen, markiert, kommentiert oder heruntergeladen.
            // Namen und Dateinamen werden mitgeschrieben, damit Einträge auch nach dem Löschen lesbar bleiben.
            $pdo->exec('
                CREATE TABLE activity (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    at INTEGER NOT NULL,
                    client_id INTEGER REFERENCES clients(id) ON DELETE CASCADE,
                    gallery_id INTEGER REFERENCES galleries(id) ON DELETE CASCADE,
                    file_id INTEGER REFERENCES files(id) ON DELETE SET NULL,
                    person_id INTEGER REFERENCES people(id) ON DELETE SET NULL,
                    person_name TEXT,
                    file_name TEXT,
                    device TEXT,
                    device_label TEXT,
                    kind TEXT NOT NULL,
                    detail TEXT
                );
                CREATE INDEX activity_gallery ON activity(gallery_id, at);
                CREATE INDEX activity_at ON activity(at);
                PRAGMA user_version = 10;
            ');
        }
        if ($version < 11) {
            // Unter „Jemand anderes“ selbst eingetragene Personen: stimmen mit ab, stehen aber nicht in der Namensliste.
            $pdo->exec('ALTER TABLE people ADD COLUMN extra INTEGER NOT NULL DEFAULT 0; PRAGMA user_version = 11;');
        }
        if ($version < 12) {
            // Dateien eines ZIP-Downloads mitschreiben; Einträge ohne Namen entfernen.
            $pdo->exec('ALTER TABLE activity ADD COLUMN files TEXT; DELETE FROM activity WHERE person_name IS NULL; PRAGMA user_version = 12;');
        }
    }

    /** Schreibt eine in sich stimmige Kopie der Datenbank, auch während jemand gerade abstimmt. */
    public static function backup(int $keep = 14): string
    {
        $dir = DATA_DIR . '/backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = 'portal-' . date('Ymd-His') . '.sqlite';
        $target = $dir . '/' . $name;
        $pdo = self::pdo();
        try {
            $pdo->exec('VACUUM INTO ' . $pdo->quote($target));
        } catch (Throwable $e) {
            // Ältere SQLite-Version: Schreibsperre setzen und Datei kopieren.
            @unlink($target);
            $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            $pdo->exec('BEGIN IMMEDIATE');
            $ok = copy(DATA_DIR . '/portal.sqlite', $target);
            $pdo->exec('COMMIT');
            if (!$ok) {
                throw new RuntimeException('Sicherung fehlgeschlagen');
            }
        }
        $old = glob($dir . '/portal-*.sqlite') ?: [];
        sort($old);
        foreach (array_slice($old, 0, max(0, count($old) - $keep)) as $f) {
            @unlink($f);
        }
        return $name;
    }

    public static function all(string $sql, array $p = []): array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st->fetchAll();
    }

    public static function one(string $sql, array $p = []): ?array
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        $row = $st->fetch();
        return $row === false ? null : $row;
    }

    public static function run(string $sql, array $p = []): int
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($p);
        return $st->rowCount();
    }

    public static function setting(string $k): ?string
    {
        $r = self::one('SELECT v FROM settings WHERE k = ?', [$k]);
        return $r['v'] ?? null;
    }

    public static function setSetting(string $k, string $v): void
    {
        self::run('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', [$k, $v]);
    }
}
