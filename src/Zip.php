<?php
declare(strict_types=1);

/**
 * Schreibt ein ZIP direkt in die Antwort, ohne es vorher auf dem Server zusammenzubauen.
 * Unkomprimiert (JPG und RAW sind bereits komprimiert), Prüfsummen stammen aus der Datenbank.
 * Dadurch steht die Gesamtgröße vorab fest und der Browser zeigt den Fortschritt an.
 * Die 64-Bit-Erweiterung wird nur benutzt, wenn das Archiv sie wirklich braucht.
 */
final class Zip
{
    private const MAX32 = 0xFFFFFFFF;

    /** @param list<array{name:string,path:string,size:int,crc:int,time:int}> $entries */
    public static function length(array $entries): int
    {
        $total = 0;
        $cd = 0;
        $offset = 0;
        foreach ($entries as $e) {
            $local = strlen(self::localHeader($e));
            $cd += strlen(self::centralHeader($e, $offset));
            $offset += $local + $e['size'];
        }
        return $offset + $cd + strlen(self::end(count($entries), $cd, $offset));
    }

    /** @param list<array{name:string,path:string,size:int,crc:int,time:int}> $entries */
    public static function stream(array $entries): void
    {
        $offset = 0;
        $central = '';
        foreach ($entries as $e) {
            $head = self::localHeader($e);
            echo $head;
            $fh = fopen($e['path'], 'rb');
            $left = $e['size'];
            while ($left > 0 && $fh && !feof($fh)) {
                $chunk = fread($fh, (int) min(1 << 20, $left));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                echo $chunk;
                $left -= strlen($chunk);
                flush();
                if (connection_aborted()) {
                    fclose($fh);
                    return;
                }
            }
            if ($fh) {
                fclose($fh);
            }
            if ($left > 0) {
                // Datei kürzer als erwartet: abbrechen, damit kein scheinbar gültiges Archiv entsteht.
                error_log('ZIP abgebrochen, Datei unvollständig: ' . $e['path']);
                return;
            }
            $central .= self::centralHeader($e, $offset);
            $offset += strlen($head) + $e['size'];
        }
        echo $central, self::end(count($entries), strlen($central), $offset);
        flush();
    }

    private static function dos(int $ts): array
    {
        $d = getdate(max($ts, 315532800));
        return [
            ($d['hours'] << 11) | ($d['minutes'] << 5) | ($d['seconds'] >> 1),
            (($d['year'] - 1980) << 9) | ($d['mon'] << 5) | $d['mday'],
        ];
    }

    private static function localHeader(array $e): string
    {
        [$time, $date] = self::dos($e['time']);
        $big = $e['size'] >= self::MAX32;
        $extra = $big ? pack('vvPP', 1, 16, $e['size'], $e['size']) : '';
        $size = $big ? self::MAX32 : $e['size'];
        return pack('VvvvvvVVVvv', 0x04034b50, $big ? 45 : 20, 0x0800, 0, $time, $date,
            $e['crc'], $size, $size, strlen($e['name']), strlen($extra)) . $e['name'] . $extra;
    }

    private static function centralHeader(array $e, int $offset): string
    {
        [$time, $date] = self::dos($e['time']);
        $bigSize = $e['size'] >= self::MAX32;
        $bigOff = $offset >= self::MAX32;
        $fields = '';
        if ($bigSize) {
            $fields .= pack('PP', $e['size'], $e['size']);
        }
        if ($bigOff) {
            $fields .= pack('P', $offset);
        }
        $extra = $fields === '' ? '' : pack('vv', 1, strlen($fields)) . $fields;
        $size = $bigSize ? self::MAX32 : $e['size'];
        $need = $fields === '' ? 20 : 45;
        return pack('VvvvvvvVVVvvvvvVV', 0x02014b50, (3 << 8) | 45, $need, 0x0800, 0, $time, $date,
            $e['crc'], $size, $size, strlen($e['name']), strlen($extra), 0, 0, 0,
            (0100644 << 16), $bigOff ? self::MAX32 : $offset) . $e['name'] . $extra;
    }

    private static function end(int $count, int $cdSize, int $cdOffset): string
    {
        $out = '';
        if ($count >= 0xFFFF || $cdSize >= self::MAX32 || $cdOffset >= self::MAX32) {
            $out .= pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $count, $count, $cdSize, $cdOffset);
            $out .= pack('VVPV', 0x07064b50, 0, $cdOffset + $cdSize, 1);
        }
        return $out . pack('VvvvvVVv', 0x06054b50, 0, 0, min($count, 0xFFFF), min($count, 0xFFFF),
            min($cdSize, self::MAX32), min($cdOffset, self::MAX32), 0);
    }
}
