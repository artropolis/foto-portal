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
