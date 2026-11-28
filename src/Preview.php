<?php
declare(strict_types=1);

/** Erzeugt Kachel- und Großansicht einmalig nach dem Hochladen. */
final class Preview
{
    public const IMG_EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    public const VIDEO_EXT = ['mp4', 'mov', 'm4v', 'avi', 'mxf', 'webm'];

    public static function kind(string $name): string
    {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, self::IMG_EXT, true)) return 'image';
        if (in_array($ext, Raw::EXT, true)) return 'raw';
        if (in_array($ext, ['tif', 'tiff'], true)) return 'tiff';
        if (in_array($ext, self::VIDEO_EXT, true)) return 'video';
        return 'other';
    }

    public static function path(array $file, string $variant): string
    {
        return DATA_DIR . '/previews/' . $file['gallery_id'] . '/' . $file['id'] . '_' . $variant . '.jpg';
    }

    /** @return array{ok:bool, w?:int, h?:int, note?:string} */
    public static function build(array $file): array
    {
        $orig = DATA_DIR . '/originals/' . $file['disk'];
        $dir = dirname(self::path($file, 't'));
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        @ini_set('memory_limit', '1024M');
        @set_time_limit(120);
        $note = null;

        try {
            if ($file['kind'] === 'image') {
                $orientation = 1;
                if (function_exists('exif_read_data') && preg_match('/\.jpe?g$/i', $file['name'])) {
                    $exif = @exif_read_data($orig);
                    $orientation = (int) ($exif['Orientation'] ?? 1);
                }
                $res = self::render($orig, $orientation, $file);
            } elseif ($file['kind'] === 'raw') {
                $info = Raw::inspect($orig);
                $res = null;
                foreach ($info['candidates'] as $cand) {
                    if (!self::fits($cand['w'], $cand['h'])) {
                        continue;
                    }
                    $tmp = DATA_DIR . '/tmp/raw_' . $file['id'] . '.jpg';
                    if (!Raw::extract($orig, $cand, $tmp)) {
                        continue;
                    }
                    $res = self::render($tmp, $info['orientation'], $file);
                    @unlink($tmp);
                    if ($res) {
                        if (max($cand['w'], $cand['h']) < 1600) {
                            $note = 'Nur kleine Vorschau in der Datei enthalten';
                        }
                        break;
                    }
                }
            } elseif ($file['kind'] === 'tiff' && class_exists('Imagick')) {
                $res = self::render($orig, 1, $file);
            } else {
                $res = null;
            }
        } catch (Throwable $e) {
            error_log('Vorschau fehlgeschlagen für Datei ' . $file['id'] . ': ' . $e->getMessage());
            $res = null;
        }

        if (!$res) {
            return ['ok' => false, 'note' => 'Keine Vorschau möglich'];
        }
        return ['ok' => true, 'w' => $res[0], 'h' => $res[1], 'note' => $note];
    }

    /** Vorschau mit Wasserzeichen-Raster (Großansicht oder Kachel); wird beim ersten Abruf erzeugt und dann wiederverwendet. */
    public static function watermarked(array $file, string $variant = 'l'): string
    {
        $target = self::path($file, $variant === 't' ? 'tw' : 'w');
        $source = self::path($file, $variant);
        if (!is_file($source)) {
            return $source;
        }
        if (is_file($target) && filemtime($target) >= filemtime($source)) {
            return $target;
        }
        $img = @imagecreatefromjpeg($source);
        $logo = @imagecreatefrompng(dirname(__DIR__) . '/public/assets/logo.png');
        if (!$img || !$logo) {
            return $source;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        imagealphablending($img, true);
        $size = max(44, (int) (min($w, $h) * 0.13));
        $tile = imagecreatetruecolor($size, $size);
        imagealphablending($tile, false);
        imagesavealpha($tile, true);
        imagefill($tile, 0, 0, imagecolorallocatealpha($tile, 0, 0, 0, 127));
        imagecopyresampled($tile, $logo, 0, 0, 0, 0, $size, $size, imagesx($logo), imagesy($logo));
        // Durchsichtiger machen: Alpha je Bildpunkt anheben.
        imagefilter($tile, IMG_FILTER_COLORIZE, 0, 0, 0, 92);
        $step = (int) ($size * 2.1);
        for ($y = (int) ($step * 0.2), $row = 0; $y < $h; $y += $step, $row++) {
            for ($x = (int) ($step * ($row % 2 ? 0.7 : 0.1)); $x < $w; $x += $step) {
                imagecopy($img, $tile, $x, $y, 0, 0, $size, $size);
            }
        }
        imageinterlace($img, true);
        ob_start();
        imagejpeg($img, null, $variant === 't' ? 78 : 82);
        self::atomicWrite($target, ob_get_clean());
        return $target;
    }

    /** Vorschau aus einem fertigen Bild erzeugen, z. B. dem Standbild eines Videos. */
    public static function fromImage(array $file, string $src): ?array
    {
        $dir = dirname(self::path($file, 't'));
        if (!is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        @ini_set('memory_limit', '1024M');
        return self::render($src, 1, $file);
    }

    /** Reicht der Arbeitsspeicher, um das Bild zu öffnen? Verhindert einen harten Abbruch. */
    private static function fits(int $w, int $h): bool
    {
        if (class_exists('Imagick')) {
            return true;
        }
        $limit = ini_get('memory_limit');
        if ($limit === '-1' || $limit === false) {
            return true;
        }
        $bytes = (int) $limit * match (strtoupper(substr($limit, -1))) {
            'G' => 1 << 30, 'M' => 1 << 20, 'K' => 1 << 10, default => 1,
        };
        return $w * $h * 5 + (48 << 20) < $bytes - memory_get_usage();
    }

    /** @return array{0:int,1:int}|null Maße der Großansicht */
    private static function render(string $src, int $orientation, array $file): ?array
    {
        return class_exists('Imagick')
            ? self::renderImagick($src, $orientation, $file)
            : self::renderGd($src, $orientation, $file);
    }

    private static function renderImagick(string $src, int $orientation, array $file): ?array
    {
        $im = new Imagick();
        $im->setOption('jpeg:size', (LARGE_SIZE * 2) . 'x' . (LARGE_SIZE * 2));
        $im->readImage($src . '[0]');
        $im->setImageOrientation($orientation);
        $im->autoOrient();
        if ($im->getImageColorspace() === Imagick::COLORSPACE_CMYK) {
            $im->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        }
        $profiles = $im->getImageProfiles('icc', true);
        $im->stripImage();
        if (!empty($profiles['icc'])) {
            $im->profileImage('icc', $profiles['icc']);
        }
        $im->setImageFormat('jpeg');
        $im->setInterlaceScheme(Imagick::INTERLACE_PLANE);
        $dims = null;
        foreach ([['l', LARGE_SIZE, 85], ['t', THUMB_SIZE, 78]] as [$variant, $size, $q]) {
            if (max($im->getImageWidth(), $im->getImageHeight()) > $size) {
                $im->thumbnailImage($size, $size, true);
            }
            $im->setImageCompressionQuality($q);
            self::atomicWrite(self::path($file, $variant), $im->getImageBlob());
            $dims ??= [$im->getImageWidth(), $im->getImageHeight()];
        }
        $im->clear();
        return $dims;
    }

    private static function renderGd(string $src, int $orientation, array $file): ?array
    {
        $info = @getimagesize($src);
        if (!$info || !self::fits($info[0], $info[1])) {
            return null;
        }
        $img = @imagecreatefromstring(file_get_contents($src));
        if (!$img) {
            return null;
        }
        $angle = [3 => 180, 6 => 270, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $rot = imagerotate($img, $angle, 0);
            imagedestroy($img);
            $img = $rot;
        }
        $dims = null;
        foreach ([['l', LARGE_SIZE, 85], ['t', THUMB_SIZE, 78]] as [$variant, $size, $q]) {
            $w = imagesx($img);
            $h = imagesy($img);
            $scale = min(1, $size / max($w, $h));
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            if ($scale < 1) {
                $dst = imagecreatetruecolor($nw, $nh);
                imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
                imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
                imagedestroy($img);
                $img = $dst;
            }
            imageinterlace($img, true);
            ob_start();
            imagejpeg($img, null, $q);
            self::atomicWrite(self::path($file, $variant), ob_get_clean());
            $dims ??= [$nw, $nh];
        }
        imagedestroy($img);
        return $dims;
    }

    private static function atomicWrite(string $path, string $data): void
    {
        $tmp = $path . '.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $data) !== strlen($data) || !rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Vorschau konnte nicht gespeichert werden');
        }
    }
}
