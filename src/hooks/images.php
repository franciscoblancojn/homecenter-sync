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

        return substr(md5($seed . '|v1'), 0, 6);
    }

    /**
     * ID del adjunto pedido: /hcs-image/<ID>-… o ?hcs_image=<ID>.jpg. 0 si la petición no es nuestra.
     */
    private static function requestedId()
    {
        if (!empty($_GET[self::PARAM])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return absint($_GET[self::PARAM]); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        }
        $path = (string) wp_parse_url(wp_unslash($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
        $home = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        if ('' !== $home && 0 === strpos($path, $home)) {
            $path = substr($path, strlen($home));
        }
        if (preg_match('#^/' . self::PATH . '/(\d+)(?:-[A-Za-z0-9_-]*)?\.jpg$#', $path, $m)) {
            return absint($m[1]);
        }

        return 0;
    }

    /**
     * Deja en la pestaña Registro quién descargó la imagen (para saber si Seller
     * Center la pidió). Una entrada por imagen y cliente cada minuto.
     */
    private static function logHit($id, $mime, $bytes, $clean)
    {
        $ua = substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 200);
        $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
        $key = 'hcs_img_' . md5($id . '|' . $ua . '|' . $ip);
        if (get_transient($key)) {
            return;
        }
        set_transient($key, 1, MINUTE_IN_SECONDS);
        HCS_LOG_SERVICE::add('imagen_descargada', [
            'id' => (int) $id,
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
     * @return string Ruta del JPG o '' si GD no está disponible o falla.
     */
    public static function clean($id, $source)
    {
        if (!function_exists('imagecreatefromstring') || !function_exists('imagejpeg')) {
            return '';
        }
        $uploads = wp_get_upload_dir();
        $dir = trailingslashit($uploads['basedir']) . 'hcs-images';
        $target = $dir . '/' . (int) $id . '-' . substr(md5(filemtime($source) . '|' . filesize($source) . '|v1'), 0, 10) . '.jpg';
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
        // Archivos viejos de este adjunto.
        foreach ((array) glob($dir . '/' . (int) $id . '-*.jpg') as $old) {
            @unlink($old); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        }
        $ok = imagejpeg($dst, $target, 90);
        imagedestroy($dst);

        return $ok && is_readable($target) ? $target : '';
    }

    public static function serve()
    {
        $id = self::requestedId();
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

        $clean = self::clean($id, $real);
        if ($clean) {
            $real = $clean;
            $mime = 'image/jpeg';
        } elseif (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            status_header(415);
            exit;
        }

        self::logHit($id, $mime, filesize($real), (bool) $clean);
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
