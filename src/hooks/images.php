<?php

/**
 * Entrega de imágenes para Seller Center.
 *
 * Algunos CDN (p. ej. el de Hostinger) responden un .jpg en formato WebP cuando
 * el cliente acepta WebP, o lo recomprimen. Seller Center solo admite JPG/PNG y
 * descarta la imagen sin reportar error en el feed. Este endpoint entrega un JPG
 * «limpio» (JFIF, sin EXIF/XMP, sRGB, 500–2000 px) generado con GD y guardado en
 * uploads/hcs-images/, con «no-transform» para que el CDN no lo toque.
 *
 * URL: https://sitio/hcs-image/<ID>-<huella>-<SKU>.jpg (ruta propia, sin «?»).
 * Seller Center trata igual las URL que solo cambian en la query (?…): si varias
 * variaciones comparten la foto, no la vuelve a descargar. Por eso cada imagen,
 * versión del archivo y SKU tiene su propia ruta. La forma antigua
 * ?hcs_image=<ID>.jpg sigue respondiendo.
 */
class HCS_HOOK_IMAGES
{
    const PARAM = 'hcs_image';

    public static function init()
    {
        add_action('init', [self::class, 'serve'], 0);
    }

    const PATH = 'hcs-image';

    /**
     * URL única por adjunto + versión del archivo + SKU.
     */
    public static function url($attachment_id, $sku = '')
    {
        $id = (int) $attachment_id;
        $slug = $id . '-' . self::fingerprint($id);
        $sku = trim(preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $sku), '-');
        if ('' !== $sku) {
            $slug .= '-' . $sku;
        }

        return home_url('/' . self::PATH . '/' . $slug . '.jpg');
    }

    /**
     * Huella corta del archivo: cambia si se reemplaza la imagen (URL nueva para Seller Center).
     */
    public static function fingerprint($id)
    {
        $file = (string) get_attached_file($id);
        $seed = $file && file_exists($file) ? filemtime($file) . '|' . filesize($file) : (string) $id;

        return substr(md5($seed . '|v2'), 0, 6);
    }

    /**
     * Adjunto y SKU pedidos: /hcs-image/<ID>-<huella>-<SKU>.jpg o ?hcs_image=<ID>.jpg.
     *
     * @return array{0:int,1:string} [0, ''] si la petición no es nuestra.
     */
    private static function requested()
    {
        if (!empty($_GET[self::PARAM])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return [absint($_GET[self::PARAM]), '']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        $path = (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $home = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        if ('' !== $home && 0 === strpos($path, $home)) {
            $path = substr($path, strlen($home));
        }
        if (preg_match('#^/' . self::PATH . '/(\d+)(?:-([0-9a-f]{6})(?:-([A-Za-z0-9_-]+))?)?\.jpg$#', $path, $m)) {
            return [absint($m[1]), (string) ($m[3] ?? '')];
        }

        return [0, ''];
    }

    /**
     * Archivo con todas las descargas (nombre no adivinable dentro de uploads/hcs-images).
     */
    private static function hitsFile()
    {
        $uploads = wp_get_upload_dir();
        $dir = trailingslashit($uploads['basedir']) . 'hcs-images';
        if (!wp_mkdir_p($dir)) {
            return '';
        }

        return $dir . '/hits-' . substr(wp_hash('hcs-image-hits'), 0, 16) . '.log';
    }

    /**
     * Últimas descargas, de la más reciente a la más antigua.
     *
     * @return array<int,array>
     */
    public static function hits($limit = 50)
    {
        $file = self::hitsFile();
        if (!$file || !is_readable($file)) {
            return [];
        }
        $out = [];
        foreach (array_reverse(array_slice((array) file($file, FILE_IGNORE_NEW_LINES), -max(1, (int) $limit))) as $line) {
            $row = json_decode((string) $line, true);
            if (is_array($row)) {
                $out[] = $row;
            }
        }

        return $out;
    }

    /**
     * Deja en la pestaña Registro quién descargó la imagen (para saber si Seller
     * Center la pidió). Una entrada por imagen y cliente cada minuto.
     */
    private static function logHit($id, $mime, $bytes, $clean, $sku = '')
    {
        $ua = substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 200);
        $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
        $hit = [
            'time' => current_time('mysql'),
            'id' => (int) $id,
            'sku' => (string) $sku,
            'bytes' => (int) $bytes,
            'user_agent' => $ua,
            'ip' => $ip,
            'uri' => substr(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'] ?? '')), 0, 200),
        ];
        // Cada descarga, con bloqueo: si Seller Center pide varias a la vez, la opción
        // del registro (leer-modificar-guardar) pierde entradas; este archivo no.
        $file = self::hitsFile();
        if ($file) {
            if (file_exists($file) && filesize($file) > 512 * 1024) {
                $lines = (array) file($file);
                file_put_contents($file, implode('', array_slice($lines, -1000)), LOCK_EX);
            }
            file_put_contents($file, wp_json_encode($hit) . "\n", FILE_APPEND | LOCK_EX);
        }
        $key = 'hcs_img_' . md5($id . '|' . $sku . '|' . $ua . '|' . $ip);
        if (get_transient($key)) {
            return;
        }
        set_transient($key, 1, MINUTE_IN_SECONDS);
        HCS_LOG_SERVICE::add('imagen_descargada', [
            'id' => (int) $id,
            'sku' => (string) $sku,
            'mime' => $mime,
            'bytes' => (int) $bytes,
            'limpia' => $clean ? 1 : 0,
            'user_agent' => $ua,
            'ip' => $ip,
            'accept' => substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT'] ?? '')), 0, 120),
            'method' => sanitize_key($_SERVER['REQUEST_METHOD'] ?? ''),
        ]);
    }

    /**
     * JPG limpio en uploads/hcs-images/<id>-<huella>.jpg (se regenera si cambia el archivo).
     * GD escribe JFIF y no copia EXIF/XMP. Fondo blanco para transparencias; aplica
     * la orientación EXIF; reduce a 2000 px y amplía a 500 px (límites de Seller Center).
     *
     * Con $sku, el archivo es distinto en bytes para cada SKU (comentario con el SKU y un
     * bloque de 8×8 px de la esquina 2 niveles más oscuro, invisible): Seller Center no asigna a otro SKU una
     * imagen idéntica a la que ya tiene otro, y las variaciones suelen compartir foto.
     *
     * @return string Ruta del JPG o '' si GD no está disponible o falla.
     */
    public static function clean($id, $source, $sku = '')
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return '';
        }
        $uploads = wp_get_upload_dir();
        $dir = trailingslashit($uploads['basedir']) . 'hcs-images';
        $sku = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $sku);
        $hash = substr(md5(filemtime($source) . '|' . filesize($source) . '|v1'), 0, 10);
        $target = $dir . '/' . (int) $id . '-' . $hash . ('' !== $sku ? '-' . $sku : '') . '.jpg';
        if (is_readable($target)) {
            return $target;
        }
        if (!wp_mkdir_p($dir)) {
            return '';
        }
        $src = @imagecreatefromstring((string) file_get_contents($source)); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        if (!$src) {
            return '';
        }
        if (function_exists('exif_read_data') && 'image/jpeg' === wp_get_image_mime($source)) {
            $exif = @exif_read_data($source); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            $angle = [3 => 180, 6 => -90, 8 => 90][(int) ($exif['Orientation'] ?? 1)] ?? 0;
            if ($angle) {
                $rotated = imagerotate($src, $angle, 0);
                if ($rotated) {
                    imagedestroy($src);
                    $src = $rotated;
                }
            }
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $scale = 1;
        if (max($w, $h) > 2000) {
            $scale = 2000 / max($w, $h);
        } elseif (min($w, $h) < 500) {
            $scale = min(500 / min($w, $h), 2000 / max($w, $h));
        }
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);
        imageinterlace($dst, false);
        if ('' !== $sku) {
            // Un bloque JPEG (8×8) de la zona superior izquierda, 2 niveles más oscuro
            // (o más claro si es negro), elegido según el SKU: invisible y sobrevive a la compresión.
            $crc = crc32($sku);
            $bx = 8 * ($crc % max(1, min(6, intdiv($nw, 8))));
            $by = 8 * (($crc >> 8) % max(1, min(6, intdiv($nh, 8))));
            for ($x = $bx; $x < min($nw, $bx + 8); $x++) {
                for ($y = $by; $y < min($nh, $by + 8); $y++) {
                    $rgb = imagecolorat($dst, $x, $y);
                    $c = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
                    foreach ($c as $i => $v) {
                        $c[$i] = $v >= 2 ? $v - 2 : $v + 2;
                    }
                    imagesetpixel($dst, $x, $y, imagecolorallocate($dst, $c[0], $c[1], $c[2]));
                }
            }
        }
        // Archivos viejos de este adjunto (otra versión del original).
        foreach ((array) glob($dir . '/' . (int) $id . '-*.jpg') as $old) {
            if (false === strpos(basename($old), '-' . $hash)) {
                @unlink($old); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            }
        }
        $ok = imagejpeg($dst, $target, 90);
        imagedestroy($dst);
        if ($ok && '' !== $sku) {
            self::comment($target, 'hcs:' . $sku);
        }

        return $ok && is_readable($target) ? $target : '';
    }

    /**
     * Inserta un segmento COM tras la cabecera JFIF (bytes distintos por SKU).
     */
    private static function comment($file, $text)
    {
        $data = (string) file_get_contents($file);
        if ("\xFF\xD8\xFF\xE0" !== substr($data, 0, 4)) {
            return;
        }
        $pos = 4 + unpack('n', substr($data, 4, 2))[1];
        $text = substr($text, 0, 200);
        $segment = "\xFF\xFE" . pack('n', strlen($text) + 2) . $text;
        file_put_contents($file, substr($data, 0, $pos) . $segment . substr($data, $pos));
    }

    public static function serve()
    {
        list($id, $sku) = self::requested();
        if (!$id) {
            return;
        }
        $mime = $id ? (string) get_post_mime_type($id) : '';
        if (!$id || 'attachment' !== get_post_type($id) || 0 !== strpos($mime, 'image/')) {
            status_header(404);
            exit;
        }
        $file = (string) get_attached_file($id);
        $uploads = wp_get_upload_dir();
        $real = $file ? realpath($file) : false;
        $base = realpath($uploads['basedir']);
        if (!$real || !$base || 0 !== strpos($real, $base) || !is_readable($real)) {
            status_header(404);
            exit;
        }

        $clean = self::clean($id, $real, $sku);
        if ($clean) {
            $real = $clean;
            $mime = 'image/jpeg';
        } elseif (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            status_header(415);
            exit;
        }

        self::logHit($id, $mime, filesize($real), (bool) $clean, $sku);
        nocache_headers();
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($real));
        // no-transform: que el CDN no la convierta (a WebP) ni la recomprima.
        header('Cache-Control: public, max-age=86400, no-transform');
        header('X-LiteSpeed-Cache-Control: no-cache');
        header('X-Content-Type-Options: nosniff');
        readfile($real);
        exit;
    }
}

HCS_HOOK_IMAGES::init();
