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
