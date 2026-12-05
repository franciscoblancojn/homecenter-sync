<?php

/**
 * Entrega de imágenes para Seller Center.
 *
 * Algunos CDN (p. ej. el de Hostinger) responden un .jpg en formato WebP cuando
 * el cliente acepta WebP. Seller Center solo admite JPG/PNG y descarta la
 * imagen sin reportar error en el feed. Este endpoint entrega el archivo
 * original (o lo convierte a JPG si no es JPG/PNG) con «no-transform».
 *
 * URL: https://sitio/?hcs_image=<ID de adjunto>.jpg
 */
class HCS_HOOK_IMAGES
{
    const PARAM = 'hcs_image';

    public static function init()
    {
        add_action('init', [self::class, 'serve'], 0);
    }

    public static function url($attachment_id)
    {
        $mime = (string) get_post_mime_type($attachment_id);
        $ext = 'image/png' === $mime ? '.png' : '.jpg';

        return add_query_arg(self::PARAM, (int) $attachment_id . $ext, home_url('/'));
    }

    /**
     * Deja en la pestaña Registro quién descargó la imagen (para saber si Seller
     * Center la pidió). Una entrada por imagen y cliente cada 10 minutos.
     */
    private static function logHit($id, $mime)
    {
        $ua = substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 200);
        $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '')));
        $key = 'hcs_img_' . md5($id . '|' . $ua . '|' . $ip);
        if (get_transient($key)) {
            return;
        }
        set_transient($key, 1, 10 * MINUTE_IN_SECONDS);
        HCS_LOG_SERVICE::add('imagen_descargada', [
            'id' => (int) $id,
            'mime' => $mime,
            'user_agent' => $ua,
            'ip' => $ip,
            'accept' => substr(sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT'] ?? '')), 0, 120),
            'method' => sanitize_key($_SERVER['REQUEST_METHOD'] ?? ''),
        ]);
    }

    public static function serve()
    {
        if (empty($_GET[self::PARAM])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        $id = absint($_GET[self::PARAM]); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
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

        $temp = '';
        if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
            // WebP, GIF…: se convierte a JPG para Seller Center.
            $editor = wp_get_image_editor($real);
            if (is_wp_error($editor)) {
                status_header(415);
                exit;
            }
            $temp = wp_tempnam('hcs-image') . '.jpg';
            $saved = $editor->save($temp, 'image/jpeg');
            if (is_wp_error($saved) || empty($saved['path'])) {
                status_header(415);
                exit;
            }
            $real = $saved['path'];
            $mime = 'image/jpeg';
        }

        self::logHit($id, $mime);
        nocache_headers();
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($real));
        // no-transform: que el CDN no la convierta (a WebP) ni la recomprima.
        header('Cache-Control: public, max-age=86400, no-transform');
        header('X-LiteSpeed-Cache-Control: no-cache');
        header('X-Content-Type-Options: nosniff');
        readfile($real);
        if ($temp) {
            @unlink($real); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        }
        exit;
    }
}

HCS_HOOK_IMAGES::init();
