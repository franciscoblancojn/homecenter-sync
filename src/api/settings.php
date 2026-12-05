<?php

/**
 * Guardar ajustes (admin-post) y acciones AJAX de conexión/catálogo/feeds.
 */
class HCS_API_SETTINGS
{
    const ACTION = 'hcs_save_settings';
    const NONCE = 'hcs_settings_nonce';
    const ACTION_MAP = 'hcs_save_category_map';
    const ACTION_REVIEW = 'hcs_review_token';
    const ACTION_BRAND_MAP = 'hcs_save_brand_map';

    public static function init()
    {
        add_action('admin_post_' . self::ACTION, [self::class, 'save']);
        add_action('admin_post_' . self::ACTION_MAP, [self::class, 'saveCategoryMap']);
        add_action('admin_post_' . self::ACTION_REVIEW, [self::class, 'reviewToken']);
        add_action('admin_post_' . self::ACTION_BRAND_MAP, [self::class, 'saveBrandMap']);
        add_action('wp_ajax_hcs_test', [self::class, 'test']);
        add_action('wp_ajax_hcs_catalog', [self::class, 'catalog']);
        add_action('wp_ajax_hcs_poll', [self::class, 'poll']);
        add_action('wp_ajax_hcs_process', [self::class, 'process']);
        add_action('wp_ajax_hcs_feed_detail', [self::class, 'feedDetail']);
        add_action('wp_ajax_hcs_feeds_export', [self::class, 'feedsExport']);
        add_action('wp_ajax_hcs_feeds_clear', [self::class, 'feedsClear']);
    }

    private static function guard()
    {
        if (!current_user_can(HCS_CAPABILITY)) {
            wp_send_json_error('No tienes permisos para esta acción.', 403);
        }
        check_ajax_referer(self::NONCE, 'nonce');
    }

    public static function save()
    {
        if (!current_user_can(HCS_CAPABILITY)) {
            wp_die('No tienes permisos para cambiar esta configuración.', '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION);

        $config = HCS_USE_DATA_CONFIG::sanitize(wp_unslash($_POST['hcs'] ?? []));
        (new HCS_USE_DATA_CONFIG())->set($config);

        // Nunca guardar la API Key en el log (la pestaña Registro es visible en el admin).
        $logged = $config;
        $logged['api_key'] = '' !== (string) $logged['api_key'] ? '***' : '';
        HCS_LOG_SERVICE::add('guardar_ajustes', $logged);
        set_transient('hcs_respond', [
            'status' => 'ok',
            'message' => 'Configuración guardada.',
        ], 60);

        $tab = sanitize_key($_POST['hcs_tab'] ?? '');
        wp_safe_redirect(add_query_arg(['page' => HCS_KEY, 'tab' => $tab], admin_url('admin.php')));
        exit;
    }

    /**
     * Guarda las categorías equivalentes (formulario aparte: no toca los ajustes).
     */
    public static function saveCategoryMap()
    {
        if (!current_user_can(HCS_CAPABILITY)) {
            wp_die('No tienes permisos para cambiar esta configuración.', '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION_MAP);

        $map = (new HCS_USE_DATA_CATEGORY_MAP())->set(wp_unslash($_POST['hcs_map'] ?? []));
        $default = preg_replace('/[^0-9]/', '', (string) wp_unslash($_POST['hcs_default_category'] ?? ''));
        (new HCS_USE_DATA_CONFIG())->patch(['default_category' => $default]);
        HCS_LOG_SERVICE::add('guardar_categorias_equivalentes', ['total' => count($map), 'por_defecto' => $default]);
        set_transient('hcs_respond', [
            'status' => 'ok',
            'message' => 'Categorías guardadas: ' . count($map) . ' equivalente(s) y la categoría por defecto. Se usan en el próximo envío de cada producto.',
        ], 60);

        wp_safe_redirect(add_query_arg(['page' => HCS_KEY, 'tab' => 'categorias'], admin_url('admin.php')));
        exit;
    }

    /**
     * Guarda las marcas equivalentes y la marca por defecto (formulario aparte).
     */
    public static function saveBrandMap()
    {
        if (!current_user_can(HCS_CAPABILITY)) {
            wp_die('No tienes permisos para cambiar esta configuración.', '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION_BRAND_MAP);

        $map = (new HCS_USE_DATA_BRAND_MAP())->set(wp_unslash($_POST['hcs_brand_map'] ?? []));
        $default = sanitize_text_field((string) wp_unslash($_POST['hcs_default_brand'] ?? ''));
        if ('' !== $default) {
            (new HCS_USE_DATA_CONFIG())->patch(['default_brand' => $default]);
        }
        HCS_LOG_SERVICE::add('guardar_marcas_equivalentes', ['total' => count($map), 'por_defecto' => $default]);
        set_transient('hcs_respond', [
            'status' => 'ok',
            'message' => 'Marcas guardadas: ' . count($map) . ' equivalente(s)' . ('' !== $default ? ' y la marca por defecto' : '') . '. Se usan en el próximo envío de cada producto.',
        ], 60);

        wp_safe_redirect(add_query_arg(['page' => HCS_KEY, 'tab' => 'marcas'], admin_url('admin.php')));
        exit;
    }

    /**
     * Genera o revoca el token de revisión. El token en claro se muestra una sola vez
     * (transient por usuario, 10 min) y no se guarda en el log.
     */
    public static function reviewToken()
    {
        if (!current_user_can(HCS_CAPABILITY)) {
            wp_die('No tienes permisos para esta acción.', '', ['response' => 403]);
        }
        check_admin_referer(self::ACTION_REVIEW);

        $store = new HCS_USE_DATA_REVIEW();
        if ('revoke' === sanitize_key($_POST['hcs_do'] ?? '')) {
            $store->revoke();
            HCS_LOG_SERVICE::add('revision_token_revocado', ['user' => get_current_user_id()]);
            $message = 'Token de revisión revocado: ya no da acceso.';
        } else {
            $scope = sanitize_key($_POST['hcs_scope'] ?? 'read');
            $hours = (int) ($_POST['hcs_hours'] ?? 24);
            $token = $store->generate($scope, $hours);
            $info = $store->info();
            set_transient('hcs_review_token_' . get_current_user_id(), $token, 10 * MINUTE_IN_SECONDS);
            HCS_LOG_SERVICE::add('revision_token_generado', [
                'user' => get_current_user_id(),
                'scope' => $info['scope'],
                'expires' => gmdate('c', $info['expires']),
            ]);
            $message = 'Token de revisión generado. Cópialo ahora: no se vuelve a mostrar.';
        }
        set_transient('hcs_respond', ['status' => 'ok', 'message' => $message], 60);

        wp_safe_redirect(add_query_arg(['page' => HCS_KEY, 'tab' => 'revision'], admin_url('admin.php')));
        exit;
    }

    public static function test()
    {
        self::guard();
        $result = HCS_API::test();
        if (!$result['ok']) {
            wp_send_json_error($result['error']);
        }
        HCS_LOG_SERVICE::add('test_conexion', ['ok' => 1, 'brands' => $result['count']]);
        wp_send_json_success([
            'message' => 'Conexión correcta. Marcas visibles: ' . (int) $result['count'] . '.',
        ]);
    }

    public static function catalog()
    {
        self::guard();
        $result = HCS_CATALOG::refresh();
        if (empty($result['ok'])) {
            wp_send_json_error(isset($result['error']) ? $result['error'] : 'No se pudo actualizar el catálogo.');
        }
        HCS_LOG_SERVICE::add('actualizar_catalogo', $result);
        wp_send_json_success([
            'message' => 'Catálogo actualizado: ' . (int) $result['brands'] . ' marcas y ' . (int) $result['categories'] . ' categorías hoja.',
        ]);
    }

    public static function poll()
    {
        self::guard();
        $result = HCS_FEEDS::poll(20);
        wp_send_json_success($result);
    }

    public static function process()
    {
        self::guard();
        $result = HCS_QUEUE::processAll(3);
        $message = $result['messages'] ? implode(' ', $result['messages']) : 'No hay nada pendiente en la cola.';
        if (!empty($result['sent'])) {
            $message = 'Feeds enviados: ' . (int) $result['sent'] . '. ' . $message;
        }
        wp_send_json_success([
            'message' => $message,
            'pending' => HCS_QUEUE::count(),
            'wait' => HCS_API::waitSeconds(),
        ]);
    }

    /**
     * Lo enviado y lo recibido de un feed, formateado para copiar.
     */
    public static function feedDetail()
    {
        self::guard();
        $feed_id = sanitize_text_field(wp_unslash($_POST['id'] ?? ''));
        $feed = (new HCS_USE_DATA_FEEDS())->find($feed_id);
        if (!$feed) {
            wp_send_json_error('No se encontró el feed.');
        }
        $payload = self::feedPayload($feed_id);
        $request = self::pretty($payload['request'] ?? '');
        $response = self::pretty($payload['response'] ?? '');
        $status = self::pretty($payload['status_response'] ?? '');
        $none = '(no guardado: el feed se envió con una versión anterior del plugin)';

        $info = $feed;
        unset($info['errors']);
        $all = "=== Feed " . $feed_id . " · plugin " . self::version() . " ===\n"
            . wp_json_encode($info, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n\n"
            . "=== Errores ===\n" . ($feed['errors'] ? html_entity_decode(implode("\n", (array) $feed['errors']), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '—') . "\n\n"
            . "=== Enviado (" . ($feed['action'] ?? '') . ") ===\n" . ('' !== $request ? $request : $none) . "\n\n"
            . "=== Respuesta al envío ===\n" . ('' !== $response ? $response : $none) . "\n\n"
            . "=== Respuesta de FeedStatus ===\n" . ('' !== $status ? $status : '—');

        wp_send_json_success([
            'request' => '' !== $request ? $request : $none,
            'response' => '' !== $response ? $response : $none,
            'status_response' => '' !== $status ? $status : '—',
            'all' => $all,
        ]);
    }

    /**
     * Borra el historial de feeds terminados (los productos siguen vinculados).
     */
    public static function feedsClear()
    {
        self::guard();
        $removed = (new HCS_USE_DATA_FEEDS())->clearFinished();
        HCS_LOG_SERVICE::add('borrar_historial_feeds', ['removed' => $removed]);
        wp_send_json_success(['message' => 'Historial borrado: ' . $removed . ' feed(s). Los que siguen en curso se conservan.']);
    }

    /**
     * Descarga de todos los feeds con lo enviado y lo recibido (.json).
     */
    public static function feedsExport()
    {
        self::guard();
        $feeds = [];
        foreach (array_reverse((new HCS_USE_DATA_FEEDS())->all(), true) as $id => $feed) {
            $feeds[] = array_merge($feed, HCS_USE_DATA_FEEDS::payload($id));
        }
        $config = (new HCS_USE_DATA_CONFIG())->get();
        $config['api_key'] = '' !== (string) $config['api_key'] ? '***' : '';
        $data = [
            'plugin' => 'homecenter-sync',
            'version' => self::version(),
            'exported' => current_time('mysql'),
            'config' => $config,
            'queue' => HCS_QUEUE::get(),
            'feeds' => $feeds,
        ];
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="homecenter-feeds-' . current_time('Ymd-His') . '.json"');
        echo wp_json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * Payload guardado; si falta la respuesta de FeedStatus se consulta ahora (lectura).
     */
    private static function feedPayload($feed_id)
    {
        $payload = HCS_USE_DATA_FEEDS::payload($feed_id);
        if (empty($payload['status_response'])) {
            $result = HCS_API::request('FeedStatus', '', ['FeedID' => $feed_id]);
            if (!empty($result['raw'])) {
                HCS_USE_DATA_FEEDS::savePayload($feed_id, ['status_response' => $result['raw']]);
                $payload['status_response'] = $result['raw'];
            }
        }

        return $payload;
    }

    /**
     * XML o JSON con sangría para leerlo; si no se puede, tal cual.
     */
    private static function pretty($raw)
    {
        $raw = trim((string) $raw);
        if ('' === $raw) {
            return '';
        }
        if ('{' === $raw[0] || '[' === $raw[0]) {
            $json = json_decode($raw, true);
            if (null !== $json) {
                return wp_json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
        if ('<' === $raw[0] && class_exists('DOMDocument')) {
            $dom = new DOMDocument();
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            $previous = libxml_use_internal_errors(true);
            $ok = $dom->loadXML($raw, LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            if ($ok) {
                return trim((string) $dom->saveXML());
            }
        }

        return $raw;
    }

    private static function version()
    {
        $data = get_file_data(HCS_FILE, ['Version' => 'Version']);

        return (string) ($data['Version'] ?? '');
    }
}

HCS_API_SETTINGS::init();
