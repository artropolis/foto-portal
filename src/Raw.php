<?php
declare(strict_types=1);

/**
 * Holt die in RAW-Dateien eingebetteten Vorschau-JPGs heraus (CR2, CR3, DNG und
 * die meisten anderen Formate), ohne dass der Server RAW entwickeln muss.
 */
final class Raw
{
    public const EXT = ['cr2', 'cr3', 'dng', 'nef', 'arw', 'raf', 'orf', 'rw2', 'crw'];

    /**
     * @return array{candidates: list<array{off:int,len:int,w:int,h:int}>, orientation:int}
     *         Kandidaten nach Größe absteigend sortiert.
     */
    public static function inspect(string $path): array
    {
        $d = file_get_contents($path);
        if ($d === false) {
            return ['candidates' => [], 'orientation' => 1];
        }
        $found = [];
        if (preg_match_all('/\xFF\xD8\xFF[\xDB\xE0\xE1\xC4\xEE\xE2]/', $d, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$_, $off]) {
                $info = @getimagesizefromstring(substr($d, $off, 1 << 20));
                if (!$info || $info[2] !== IMAGETYPE_JPEG || $info[0] < 100) {
                    continue;
                }
                $len = self::jpegLength($d, $off);
                if ($len === null) {
                    continue;
                }
                $found[] = ['off' => $off, 'len' => $len, 'w' => $info[0], 'h' => $info[1]];
            }
        }
        usort($found, fn($a, $b) => $b['w'] * $b['h'] <=> $a['w'] * $a['h']);
        return ['candidates' => $found, 'orientation' => self::orientation($d)];
    }

    public static function extract(string $path, array $cand, string $target): bool
    {
        $in = fopen($path, 'rb');
        $out = fopen($target, 'wb');
        if (!$in || !$out) {
            return false;
        }
        fseek($in, $cand['off']);
        $ok = stream_copy_to_stream($in, $out, $cand['len']) === $cand['len'];
        fclose($in);
        fclose($out);
        return $ok;
    }

    /** Länge eines JPG-Datenstroms ab $off: Segmente bis zum Bilddatenbeginn ablaufen, dann das Endezeichen suchen. */
    private static function jpegLength(string $d, int $off): ?int
    {
        $n = strlen($d);
        $p = $off + 2;
        while ($p + 4 <= $n) {
            if ($d[$p] !== "\xFF") {
                return null;
            }
            $marker = ord($d[$p + 1]);
            if ($marker === 0xFF) { $p++; continue; }
            if ($marker === 0xD8 || $marker === 0x01 || ($marker >= 0xD0 && $marker <= 0xD7)) { $p += 2; continue; }
            if ($marker === 0xD9) {
                return $p + 2 - $off;
            }
            $len = (ord($d[$p + 2]) << 8) | ord($d[$p + 3]);
            if ($marker === 0xDA) {
                $end = strpos($d, "\xFF\xD9", $p + 2 + $len);
                return $end === false ? null : $end + 2 - $off;
            }
            $p += 2 + $len;
        }
        return null;
    }

    /** Aufnahmezeit aus den Kameradaten von JPG, CR2, CR3, DNG und verwandten Formaten. */
    public static function takenAt(string $path): ?int
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return null;
        }
        $head = (string) fread($fh, 4 << 20);
        $bases = [];
        if (substr($head, 4, 4) === 'ftyp') {
            foreach (['CMT2', 'CMT1'] as $box) {
                $p = strpos($head, $box);
                if ($p !== false) {
                    $bases[] = $p + 4;
                }
            }
        } elseif (substr($head, 0, 2) === "\xFF\xD8") {
            $p = strpos($head, "Exif\0\0");
            if ($p !== false) {
                $bases[] = $p + 6;
            }
        } else {
            $bases[] = 0;
        }
        $found = null;
        foreach ($bases as $base) {
            $found = self::tiffDate($fh, $base);
            if ($found) {
                break;
            }
        }
        fclose($fh);
        return $found;
    }

    /** Liest gezielt einzelne Stellen der Datei; das Verzeichnis kann auch ganz am Ende liegen. */
    private static function tiffDate($fh, int $base): ?int
    {
        $at = function (int $off, int $len) use ($fh): string {
            if ($off < 0 || fseek($fh, $off) !== 0) {
                return '';
            }
            return (string) fread($fh, $len);
        };
        $bo = $at($base, 2);
        if ($bo !== 'II' && $bo !== 'MM') {
            return null;
        }
        $le = $bo === 'II';
        $u16 = fn(string $s, int $o) => $o + 2 <= strlen($s) ? unpack($le ? 'v' : 'n', $s, $o)[1] : 0;
        $u32 = fn(string $s, int $o) => $o + 4 <= strlen($s) ? unpack($le ? 'V' : 'N', $s, $o)[1] : 0;
        $read = function (int $ifd) use ($at, $base, $u16, $u32): array {
            $out = [];
            $count = min($u16($at($ifd, 2), 0), 300);
            $table = $at($ifd + 2, $count * 12);
            for ($i = 0; $i < $count; $i++) {
                $tag = $u16($table, $i * 12);
                $val = $u32($table, $i * 12 + 8);
                if ($tag === 0x8769) {
                    $out['sub'] = $base + $val;
                } elseif (in_array($tag, [0x9003, 0x9004, 0x0132], true)) {
                    $out[$tag] = $at($base + $val, 19);
                }
            }
            return $out;
        };
        $ifd0 = $read($base + $u32($at($base + 4, 4), 0));
        $sub = isset($ifd0['sub']) ? $read($ifd0['sub']) : [];
        foreach ([$sub[0x9003] ?? null, $sub[0x9004] ?? null, $ifd0[0x9003] ?? null, $ifd0[0x9004] ?? null, $ifd0[0x0132] ?? null] as $s) {
            if ($s && preg_match('/^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})$/', $s, $m) && (int) $m[1] > 1990) {
                return mktime((int) $m[4], (int) $m[5], (int) $m[6], (int) $m[2], (int) $m[3], (int) $m[1]) ?: null;
            }
        }
        return null;
    }

    /** Ausrichtung aus den Aufnahmedaten (TIFF-Verzeichnis); bei CR3 liegt es im CMT1-Block. */
    private static function orientation(string $d): int
    {
        $base = 0;
        if (substr($d, 4, 4) === 'ftyp') {
            $pos = strpos($d, 'CMT1');
            if ($pos === false) {
                return 1;
            }
            $base = $pos + 4;
        }
        $bo = substr($d, $base, 2);
        if ($bo !== 'II' && $bo !== 'MM') {
            return 1;
        }
        $le = $bo === 'II';
        $u16 = fn(int $o) => $o + 2 <= strlen($d) ? unpack($le ? 'v' : 'n', $d, $o)[1] : 0;
        $u32 = fn(int $o) => $o + 4 <= strlen($d) ? unpack($le ? 'V' : 'N', $d, $o)[1] : 0;
        $ifd = $base + $u32($base + 4);
        $count = $u16($ifd);
        for ($i = 0; $i < min($count, 200); $i++) {
            $e = $ifd + 2 + $i * 12;
            if ($u16($e) === 0x0112) {
                $v = $u16($e + 8);
                return ($v >= 1 && $v <= 8) ? $v : 1;
            }
        }
        return 1;
    }
}
