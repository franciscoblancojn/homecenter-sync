<?php

/**
 * API de revisión por token: /wp-json/hcs/v1/review/*
 *
 * Cabecera: X-HCS-Token: <token generado en la pestaña Revisión por token>.
 * GET = lectura. POST = pruebas (solo con un token de alcance «test»).
 * La API Key de Seller Center nunca se devuelve.
 */
class HCS_API_REVIEW
{
    const NS = 'hcs/v1';

    public static function init()
    {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function routes()
    {
        $read = ['methods' => 'GET', 'permission_callback' => [self::class, 'canRead']];
        $test = ['methods' => 'POST', 'permission_callback' => [self::class, 'canTest']];

        register_rest_route(self::NS, '/review/status', $read + ['callback' => [self::class, 'status']]);
        register_rest_route(self::NS, '/review/feeds', $read + ['callback' => [self::class, 'feeds']]);
        register_rest_route(self::NS, '/review/log', $read + ['callback' => [self::class, 'log']]);
        register_rest_route(self::NS, '/review/product/(?P<id>\d+)', $read + ['callback' => [self::class, 'product']]);
        register_rest_route(self::NS, '/review/remote', $read + ['callback' => [self::class, 'remote']]);
        register_rest_route(self::NS, '/review/image-hits', $read + ['callback' => [self::class, 'imageHits']]);

        register_rest_route(self::NS, '/review/images', $test + ['callback' => [self::class, 'images']]);
        register_rest_route(self::NS, '/review/poll', $test + ['callback' => [self::class, 'poll']]);
        register_rest_route(self::NS, '/review/process', $test + ['callback' => [self::class, 'process']]);
    }

    private static function token($request)
    {
        // Respuestas privadas: que ni LiteSpeed ni el CDN las guarden.
        nocache_headers();
        do_action('litespeed_control_set_nocache', 'hcs review api');

        return (string) $request->get_header('x_hcs_token');
    }

    public static function canRead($request)
    {
        if (!(new HCS_USE_DATA_REVIEW())->check(self::token($request))) {
            return new WP_Error('hcs_token', 'Token de revisión inválido o vencido.', ['status' => 401]);
        }
        HCS_LOG_SERVICE::add('revision_token', ['route' => $request->get_route(), 'method' => 'GET']);

        return true;
    }

    public static function canTest($request)
    {
        if (!(new HCS_USE_DATA_REVIEW())->check(self::token($request), true)) {
            return new WP_Error('hcs_token', 'Token inválido, vencido o sin alcance de pruebas.', ['status' => 401]);
        }
        HCS_LOG_SERVICE::add('revision_token', ['route' => $request->get_route(), 'method' => 'POST', 'params' => $request->get_json_params()]);

        return true;
    }

    // ── Lectura ──────────────────────────────────────────────

    public static function status()
    {
        $config = (new HCS_USE_DATA_CONFIG())->get();
        $config['api_key'] = '' !== (string) $config['api_key'] ? '***' : '';

        return [
            'plugin' => HCS_get_version(),
            'site' => home_url('/'),
            'time' => current_time('mysql'),
            'config' => $config,
            'queue' => HCS_QUEUE::get(),
            'pending_feeds' => array_keys((new HCS_USE_DATA_FEEDS())->pending()),
            'can_send_feed' => HCS_API::canSendFeed(),
            'wait_seconds' => HCS_API::waitSeconds(),
            'cron' => [
                'queue' => wp_next_scheduled(HCS_CRON_QUEUE) ? gmdate('c', wp_next_scheduled(HCS_CRON_QUEUE)) : null,
                'feeds' => wp_next_scheduled(HCS_CRON_FEEDS) ? gmdate('c', wp_next_scheduled(HCS_CRON_FEEDS)) : null,
            ],
        ];
    }

    public static function feeds($request)
    {
        $limit = max(1, min(50, (int) ($request->get_param('limit') ?: 10)));
        $out = [];
        foreach (array_slice(array_reverse((new HCS_USE_DATA_FEEDS())->all(), true), 0, $limit, true) as $id => $feed) {
            $out[] = array_merge($feed, HCS_USE_DATA_FEEDS::payload($id));
        }

        return $out;
    }

    public static function log($request)
    {
        $type = sanitize_key((string) $request->get_param('type'));
        $limit = max(1, min(200, (int) ($request->get_param('limit') ?: 50)));
        $entries = array_values(array_filter(HCS_LOG_SERVICE::all(), function ($entry) use ($type) {
            return '' === $type || $type === ($entry['type'] ?? '');
        }));

        return array_slice($entries, 0, $limit);
    }

    public static function product($request)
    {
        $id = (int) $request['id'];
        $product = wc_get_product($id);
        if (!$product) {
            return new WP_Error('hcs_product', 'No existe el producto.', ['status' => 404]);
        }
        $ids = HCS_PRODUCT::expand([$id]);
        $items = [];
        foreach ($ids as $child) {
            $p = wc_get_product($child);
            if (!$p) {
                continue;
            }
            $payload = HCS_PRODUCT::payload($child, HCS_PRODUCT::isPublished($child) ? 'update' : 'create');
            $images = [];
            foreach (HCS_PRODUCT::imageIds($child) as $attachment_id) {
                $file = get_attached_file($attachment_id);
                $size = $file && file_exists($file) ? @getimagesize($file) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
                $images[] = [
                    'id' => $attachment_id,
                    'mime' => get_post_mime_type($attachment_id),
                    'width' => $size ? $size[0] : null,
                    'height' => $size ? $size[1] : null,
                    'bytes' => $file && file_exists($file) ? filesize($file) : null,
                    'url' => wp_get_attachment_image_url($attachment_id, 'full'),
                    'proxy_url' => HCS_HOOK_IMAGES::url($attachment_id),
                ];
            }
            $items[] = [
                'id' => (int) $child,
                'sku' => HCS_PRODUCT::sellerSku($p),
                'meta' => HCS_PRODUCT::meta($child),
                'stock' => HCS_PRODUCT::stockOf($p),
                'image_urls' => HCS_PRODUCT::imageUrls($child),
                'images' => $images,
                'needs_images' => HCS_PRODUCT::needsImages($child),
                'payload_ok' => $payload['ok'],
                'payload_error' => $payload['error'],
                'payload_xml' => $payload['xml'],
            ];
        }

        return ['id' => $id, 'type' => $product->get_type(), 'items' => $items];
    }

    /**
     * Todas las descargas de imágenes del plugin (también las simultáneas).
     */
    public static function imageHits($request)
    {
        return HCS_HOOK_IMAGES::hits(max(1, min(500, (int) ($request->get_param('limit') ?: 50))));
    }

    public static function remote($request)
    {
        $skus = array_filter(array_map('trim', explode(',', (string) $request->get_param('skus'))));
        if (!$skus) {
            return new WP_Error('hcs_skus', 'Indica skus=SKU1,SKU2.', ['status' => 400]);
        }
        $products = HCS_API::getProducts($skus);
        $qc = HCS_API::getQcStatus($skus);

        return ['products' => $products, 'qc' => $qc];
    }

    // ── Pruebas (envían a Homecenter) ────────────────────────

    /**
     * Envía un feed de imágenes. Body JSON:
     * {"ids":[123,124]}                         → las imágenes del plugin para esos productos
     * {"ids":[123],"urls":["https://…/a.jpg"]}  → esas URL (para probar otras formas de URL)
     */
    public static function images($request)
    {
        $params = (array) $request->get_json_params();
        $ids = array_values(array_filter(array_map('intval', (array) ($params['ids'] ?? []))));
        $urls = array_values(array_filter(array_map('esc_url_raw', (array) ($params['urls'] ?? []))));
        if (!$ids) {
            return new WP_Error('hcs_ids', 'Indica ids (variaciones o productos simples).', ['status' => 400]);
        }
        if ($urls) {
            $parts = [];
            $skus = [];
            foreach ($ids as $id) {
                $sku = HCS_PRODUCT::sellerSku($id);
                if ('' === $sku) {
                    continue;
                }
                $xml = HCS_PRODUCT::xmlTagPublic('SellerSku', $sku) . '<Images>';
                foreach (array_slice($urls, 0, 8) as $url) {
                    $xml .= HCS_PRODUCT::xmlTagPublic('Image', $url);
                }
                $parts[] = '<ProductImage>' . $xml . '</Images></ProductImage>';
                $skus[] = $sku;
            }
            $batch = [
                'ok' => !empty($parts),
                'xml' => '<?xml version="1.0" encoding="UTF-8" ?>' . "\n<Request>\n" . implode("\n", $parts) . "\n</Request>",
                'ids' => $ids,
                'skus' => $skus,
            ];
        } else {
            $batch = HCS_PRODUCT::imagesXml($ids);
        }
        if (!$batch['ok']) {
            return new WP_Error('hcs_images', 'No hay imágenes para esos productos.', ['status' => 400]);
        }
        $result = HCS_API::request('Image', $batch['xml']);
        if (!$result['ok']) {
            return ['ok' => false, 'error' => $result['error'], 'wait_seconds' => HCS_API::waitSeconds(), 'request' => $batch['xml'], 'response' => $result['raw'] ?? ''];
        }
        $feed_id = (string) $result['request_id'];
        (new HCS_USE_DATA_FEEDS())->add([
            'id' => $feed_id,
            'action' => 'Image',
            'mode' => 'image',
            'status' => 'Queued',
            'ids' => $batch['ids'],
            'skus' => $batch['skus'],
            'total' => count($batch['skus']),
            'request' => $batch['xml'],
            'response' => $result['raw'] ?? '',
        ]);

        return ['ok' => true, 'feed' => $feed_id, 'request' => $batch['xml'], 'response' => $result['raw'] ?? ''];
    }

    public static function poll()
    {
        return HCS_FEEDS::poll(20);
    }

    public static function process()
    {
        return HCS_QUEUE::processAll(3);
    }
}

HCS_API_REVIEW::init();
