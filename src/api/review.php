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
        register_rest_route(self::NS, '/review/categories', $read + ['callback' => [self::class, 'categories']]);
        register_rest_route(self::NS, '/review/brands', $read + ['callback' => [self::class, 'brands']]);
        register_rest_route(self::NS, '/review/maps', $read + ['callback' => [self::class, 'maps']]);
        register_rest_route(self::NS, '/review/maps', $test + ['callback' => [self::class, 'fillMaps']]);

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
                'brand' => HCS_PRODUCT::brandFor($p),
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

    /**
     * Busca categorías. Sin live: las hoja descargadas (lo que ofrece el selector).
     * Con live=1: GetCategoryTree en el momento (lectura, no es un feed), incluidas
     * las categorías intermedias, para ver si una existe pero no es hoja.
     * q = palabras (sin tildes, en cualquier orden); limit = máx. resultados.
     */
    public static function categories($request)
    {
        $q = (string) $request->get_param('q');
        $limit = max(1, min(2000, (int) ($request->get_param('limit') ?: 100)));
        $norm = function ($text) {
            return strtolower(remove_accents((string) $text));
        };
        $words = array_filter(explode(' ', preg_replace('/\s+/', ' ', trim($norm($q)))), 'strlen');
        $match = function ($text) use ($words, $norm) {
            $text = $norm($text);
            foreach ($words as $word) {
                if (false === strpos($text, $word)) {
                    return false;
                }
            }

            return true;
        };

        if (!$request->get_param('live')) {
            $all = HCS_CATALOG::categories();
            $items = array_values(array_filter($all, function ($c) use ($match) {
                return $match($c['id'] . ' ' . $c['path']);
            }));

            return [
                'source' => 'descargadas (solo hoja)',
                'updated' => HCS_CATALOG::updatedAt(),
                'total_catalog' => count($all),
                'total' => count($items),
                'items' => array_slice($items, 0, $limit),
            ];
        }

        $result = HCS_API::request('GetCategoryTree');
        if (!$result['ok']) {
            return new WP_Error('hcs_api', $result['error'], ['status' => 502]);
        }
        $nodes = [];
        $walk = function ($node, $parents, $depth) use (&$walk, &$nodes) {
            if (!is_array($node)) {
                return;
            }
            $name = (string) ($node['Name'] ?? '');
            $path = array_merge($parents, '' !== $name ? [$name] : []);
            // Una hoja trae Children vacío (""), que listOf convierte en [""]: solo cuentan los nodos.
            $children = array_values(array_filter(HCS_API::listOf($node['Children']['Category'] ?? null), 'is_array'));
            $nodes[] = [
                'id' => (string) ($node['CategoryId'] ?? ''),
                'path' => implode(' > ', $path),
                'leaf' => empty($children),
                'depth' => $depth,
                'extra' => array_diff_key($node, array_flip(['Name', 'CategoryId', 'Children'])),
            ];
            foreach ($children as $child) {
                $walk($child, $path, $depth + 1);
            }
        };
        foreach (HCS_API::listOf($result['body']['Categories']['Category'] ?? []) as $root) {
            $walk($root, [], 0);
        }
        $items = array_values(array_filter($nodes, function ($n) use ($match) {
            return $match($n['id'] . ' ' . $n['path']);
        }));
        $roots = array_values(array_map(function ($n) {
            return $n['path'];
        }, array_filter($nodes, function ($n) {
            return 0 === $n['depth'];
        })));

        return [
            'source' => 'GetCategoryTree en vivo (todas)',
            'total_nodes' => count($nodes),
            'total_leaf' => count(array_filter($nodes, function ($n) {
                return $n['leaf'];
            })),
            'roots' => $roots,
            'total' => count($items),
            'items' => array_slice($items, 0, $limit),
        ];
    }

    /**
     * Busca marcas. Sin live: las descargadas (nombres). Con live=1: GetBrands en el
     * momento (lectura) con su ID. q = texto (sin tildes) o un ID exacto.
     */
    public static function brands($request)
    {
        $q = strtolower(remove_accents(trim((string) $request->get_param('q'))));
        $limit = max(1, min(2000, (int) ($request->get_param('limit') ?: 100)));
        $match = function ($name, $id = '') use ($q) {
            return '' === $q || (string) $id === $q || false !== strpos(strtolower(remove_accents((string) $name)), $q);
        };
        if (!$request->get_param('live')) {
            $items = array_values(array_filter(HCS_CATALOG::brands(), function ($name) use ($match) {
                return $match($name);
            }));

            return ['source' => 'descargadas', 'total_catalog' => count(HCS_CATALOG::brands()), 'total' => count($items), 'items' => array_slice($items, 0, $limit)];
        }
        $result = HCS_API::request('GetBrands');
        if (!$result['ok']) {
            return new WP_Error('hcs_api', $result['error'], ['status' => 502]);
        }
        $items = [];
        $all = HCS_API::listOf($result['body']['Brands']['Brand'] ?? []);
        foreach ($all as $brand) {
            if (is_array($brand) && $match($brand['Name'] ?? '', $brand['BrandId'] ?? '')) {
                $items[] = $brand;
            }
        }

        return ['source' => 'GetBrands en vivo', 'total_catalog' => count($all), 'total' => count($items), 'items' => array_slice($items, 0, $limit)];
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

    /**
     * Equivalencias actuales: cada categoría y marca de WooCommerce con la suya de Homecenter ('' = sin asignar).
     */
    public static function maps()
    {
        $category_map = (new HCS_USE_DATA_CATEGORY_MAP())->all();
        $paths = HCS_category_paths();
        $categories = [];
        $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
        foreach (is_wp_error($terms) ? [] : $terms as $term) {
            $id = $category_map[(int) $term->term_id] ?? '';
            $categories[] = [
                'term_id' => (int) $term->term_id,
                'name' => $term->name,
                'parent' => (int) $term->parent,
                'count' => (int) $term->count,
                'homecenter' => $id,
                'homecenter_path' => '' !== $id ? ($paths[$id] ?? null) : '',
            ];
        }
        $brand_map = (new HCS_USE_DATA_BRAND_MAP())->all();
        $brands = [];
        $taxonomy = HCS_USE_DATA_BRAND_MAP::taxonomy();
        $terms = '' !== $taxonomy ? get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]) : [];
        foreach (is_wp_error($terms) ? [] : $terms as $term) {
            $brands[] = [
                'term_id' => (int) $term->term_id,
                'name' => $term->name,
                'count' => (int) $term->count,
                'homecenter' => $brand_map[(int) $term->term_id] ?? '',
                'same_name' => HCS_CATALOG::brandMatch($term->name),
            ];
        }
        $config = HCS_PRODUCT::config();

        return [
            'default_category' => (string) $config['default_category'],
            'default_brand' => (string) $config['default_brand'],
            'brand_taxonomy' => $taxonomy,
            'categories' => $categories,
            'brands' => $brands,
        ];
    }

    /**
     * Asigna equivalencias SOLO donde no hay ninguna (no reemplaza ni borra). Por defecto es
     * un dry-run: guarda solo con "apply": true. Body JSON:
     * {"categories":{"<term_id>":"<ID hoja>"},"brands":{"<term_id>":"<marca>"},"apply":false}
     * Valida que la categoría sea hoja del catálogo y la marca exista (se guarda con el nombre del catálogo).
     */
    public static function fillMaps($request)
    {
        $params = (array) $request->get_json_params();
        $apply = !empty($params['apply']);
        $paths = HCS_category_paths();
        $out = ['apply' => $apply, 'categories' => ['set' => [], 'kept' => [], 'invalid' => []], 'brands' => ['set' => [], 'kept' => [], 'invalid' => []]];

        $store = new HCS_USE_DATA_CATEGORY_MAP();
        $map = $store->all();
        foreach ((array) ($params['categories'] ?? []) as $term_id => $id) {
            $term_id = absint($term_id);
            $id = preg_replace('/[^0-9]/', '', (string) $id);
            $term = $term_id ? get_term($term_id, 'product_cat') : null;
            if (!$term || is_wp_error($term) || '' === $id || !isset($paths[$id])) {
                $out['categories']['invalid'][] = ['term_id' => $term_id, 'homecenter' => $id, 'error' => !$term || is_wp_error($term) ? 'categoría de WooCommerce inexistente' : 'no es una categoría hoja del catálogo'];
                continue;
            }
            if (isset($map[$term_id])) {
                $out['categories']['kept'][] = ['term_id' => $term_id, 'name' => $term->name, 'homecenter' => $map[$term_id]];
                continue;
            }
            $map[$term_id] = $id;
            $out['categories']['set'][] = ['term_id' => $term_id, 'name' => $term->name, 'homecenter' => $id, 'path' => $paths[$id]];
        }
        if ($apply && $out['categories']['set']) {
            $store->set($map);
        }

        $store = new HCS_USE_DATA_BRAND_MAP();
        $map = $store->all();
        $taxonomy = HCS_USE_DATA_BRAND_MAP::taxonomy();
        $catalog = (bool) HCS_CATALOG::brands();
        foreach ((array) ($params['brands'] ?? []) as $term_id => $brand) {
            $term_id = absint($term_id);
            $term = $term_id && '' !== $taxonomy ? get_term($term_id, $taxonomy) : null;
            $match = HCS_CATALOG::brandMatch(sanitize_text_field((string) $brand));
            if (!$catalog || !$term || is_wp_error($term) || null === $match || '' === $match) {
                $out['brands']['invalid'][] = ['term_id' => $term_id, 'homecenter' => (string) $brand, 'error' => !$term || is_wp_error($term) ? 'marca de WooCommerce inexistente' : 'no está en el catálogo de Homecenter'];
                continue;
            }
            if (isset($map[$term_id])) {
                $out['brands']['kept'][] = ['term_id' => $term_id, 'name' => $term->name, 'homecenter' => $map[$term_id]];
                continue;
            }
            $map[$term_id] = $match;
            $out['brands']['set'][] = ['term_id' => $term_id, 'name' => $term->name, 'homecenter' => $match];
        }
        if ($apply && $out['brands']['set']) {
            $store->set($map);
        }
        if ($apply) {
            HCS_LOG_SERVICE::add('revision_maps', ['categories' => count($out['categories']['set']), 'brands' => count($out['brands']['set'])]);
        }

        return $out;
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
