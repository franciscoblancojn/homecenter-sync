<?php

/**
 * Acciones AJAX sobre productos: encolar publicar/actualizar/desactivar,
 * consultar estado remoto y procesar selección.
 */
class HCS_API_PRODUCTS
{
    const NONCE = 'hcs_products_nonce';

    public static function init()
    {
        add_action('wp_ajax_hcs_queue', [self::class, 'queue']);
        add_action('wp_ajax_hcs_remote', [self::class, 'remote']);
        add_action('wp_ajax_hcs_sku_list', [self::class, 'skuList']);
    }

    private static function guard()
    {
        if (!current_user_can(HCS_CAPABILITY)) {
            wp_send_json_error('No tienes permisos para esta acción.', 403);
        }
        check_ajax_referer(self::NONCE, 'nonce');
    }

    /**
     * Resuelve IDs desde la selección o desde los filtros actuales.
     *
     * @return int[]
     */
    /**
     * Carga un CSV de SKU (texto del archivo) y deja la selección lista en la tabla.
     * clear=1 quita la lista.
     */
    public static function skuList()
    {
        self::guard();
        if (!empty($_POST['clear'])) {
            HCS_SKU_LIST::clear();
            wp_send_json_success(['message' => 'Lista de SKU quitada.']);
        }
        $text = (string) wp_unslash($_POST['text'] ?? ''); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- se separa y sanea en parse().
        if ('' === trim($text)) {
            wp_send_json_error('El archivo está vacío.');
        }
        if (strlen($text) > HCS_SKU_LIST::MAX_BYTES) {
            wp_send_json_error('El archivo pesa más de 2 MB.');
        }
        $skus = array_map('sanitize_text_field', HCS_SKU_LIST::parse($text));
        $skus = array_values(array_filter($skus, 'strlen'));
        if (!$skus) {
            wp_send_json_error('No se encontraron SKU en el archivo.');
        }
        $data = HCS_SKU_LIST::load($skus, (string) wp_unslash($_POST['file'] ?? ''));
        HCS_LOG_SERVICE::add('cargar_csv_sku', [
            'file' => $data['file'],
            'skus' => $data['skus'],
            'encontrados' => count($data['found']),
            'productos' => count($data['parents']),
            'no_encontrados' => array_slice($data['not_found'], 0, 50),
        ]);
        if (!$data['found']) {
            wp_send_json_error('Ninguno de los ' . $data['skus'] . ' SKU existe en WooCommerce.');
        }
        wp_send_json_success([
            'message' => count($data['found']) . ' de ' . $data['skus'] . ' SKU encontrados.',
            'found' => count($data['found']),
        ]);
    }

    private static function ids()
    {
        // Un checkbox puede llevar varias variaciones («id,id,id») cuando viene de la lista CSV.
        $raw = isset($_POST['ids']) ? (array) wp_unslash($_POST['ids']) : [];
        $ids = [];
        foreach ($raw as $value) {
            $ids = array_merge($ids, explode(',', (string) $value));
        }
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        if ($ids) {
            return $ids;
        }
        $scope = sanitize_key($_POST['scope'] ?? '');
        if ('filtered' !== $scope) {
            return [];
        }
        $filters = HCS_PRODUCT::filters($_POST);

        return HCS_PRODUCT::idsByFilters($filters);
    }

    public static function queue()
    {
        self::guard();
        $ids = self::ids();
        $action = sanitize_key($_POST['do'] ?? 'publish');
        if (!$ids) {
            wp_send_json_error('No hay productos seleccionados.');
        }
        if (!HCS_USE_DATA_CONFIG::configured()) {
            wp_send_json_error('Faltan credenciales: revisa la pestaña Conexión.');
        }

        $message = '';
        $count = 0;
        if ('deactivate' === $action) {
            foreach ($ids as $id) {
                $product = wc_get_product($id);
                if (!$product) {
                    continue;
                }
                HCS_PRODUCT::patch($id, ['status' => 'inactive', 'enabled' => 0]);
                $count++;
            }
            HCS_QUEUE::add($ids, 'deactivate');
            $message = $count . ' producto(s) marcados para despublicar y encolados.';
        } elseif ('publish' === $action) {
            foreach ($ids as $id) {
                $product = wc_get_product($id);
                if (!$product) {
                    continue;
                }
                $patch = ['enabled' => 1, 'status' => 'active'];
                HCS_PRODUCT::patch($id, $patch);
                if ($product->is_type('variation')) {
                    // Variaciones sueltas (lista CSV): el padre también queda habilitado.
                    HCS_PRODUCT::patch($product->get_parent_id(), $patch);
                }
                $count++;
            }
            HCS_QUEUE::add($ids, 'publish');
            $message = $count . ' producto(s) habilitados y encolados para publicar/actualizar.';
        } else {
            HCS_QUEUE::add($ids, 'update');
            $count = count(HCS_PRODUCT::expand($ids));
            $message = $count . ' producto(s) encolados para actualización.';
        }

        HCS_LOG_SERVICE::add('encolar_productos', [
            'action' => $action,
            'ids' => $ids,
            'count' => $count,
        ]);

        wp_send_json_success([
            'message' => $message . ' La cola se procesa cada 5 minutos (o con «Procesar cola ahora»).',
            'pending' => HCS_QUEUE::count(),
        ]);
    }

    public static function remote()
    {
        self::guard();
        $ids = self::ids();
        if (!$ids) {
            wp_send_json_error('No hay productos seleccionados.');
        }
        $items = [];
        foreach (HCS_PRODUCT::expand($ids) as $id) {
            $product = wc_get_product($id);
            if (!$product) {
                continue;
            }
            $items[$id] = HCS_PRODUCT::sellerSku($product);
        }
        if (!$items) {
            wp_send_json_error('No hay productos sincronizables en la selección.');
        }

        $result = HCS_API::getProducts(array_values($items));
        if (!$result['ok']) {
            wp_send_json_error($result['error']);
        }

        // Motivo del rechazo de calidad (si la API lo da; no bloquea la consulta).
        $qc = HCS_API::getQcStatus(array_values($items));

        $found = 0;
        $lines = [];
        $fix_update = []; // rechazados por imágenes que ya las tienen: reenviar para nueva revisión
        $fix_images = []; // rechazados por imágenes que no las tienen: reenviar imágenes
        foreach ($items as $id => $sku) {
            $line = self::remoteLine($sku, $result['products'][$sku] ?? null);
            if (!empty($qc['items'][$sku]['reason'])) {
                $line .= "\n    motivo QC: " . $qc['items'][$sku]['reason'];
            }
            $lines[] = $line;
            if (!isset($result['products'][$sku])) {
                // Ya no existe en Homecenter (p. ej. se eliminó en Seller Center): el
                // próximo envío es ProductCreate y las imágenes se vuelven a enviar.
                HCS_PRODUCT::patchHcs($id, [
                    'remote_status' => '',
                    'remote_published' => 0,
                    'remote_qc' => '',
                    'images_hash' => '',
                    'feed_id' => '',
                    'last_error' => '',
                    'last_sync' => current_time('mysql'),
                ]);
                continue;
            }
            HCS_PRODUCT::applyRemote($id, $result['products'][$sku]);
            $found++;
            $qc_item = $qc['items'][$sku] ?? null;
            if ($qc_item && 'rejected' === strtolower((string) $qc_item['status']) && false !== stripos((string) $qc_item['reason'], 'image')) {
                if ('' !== trim((string) ($result['products'][$sku]['MainImage'] ?? ''))) {
                    $fix_update[] = (int) $id;
                } else {
                    $fix_images[] = (int) $id;
                }
            }
        }

        // Rechazados con «Images Missing»: el control de calidad corrió antes de que
        // llegaran las imágenes. Con imágenes en Homecenter basta un ProductUpdate; sin
        // ellas se reenvían las imágenes y, al terminar ese feed, el reenvío es automático.
        $fixed = '';
        if ($fix_update) {
            HCS_QUEUE::add($fix_update, 'qc_images');
            $fixed .= ' ' . count($fix_update) . ' rechazado(s) por imágenes que ya las tienen: encolados para actualizar y que Homecenter los revise de nuevo.';
        }
        if ($fix_images) {
            foreach ($fix_images as $id) {
                HCS_PRODUCT::patchHcs($id, ['images_hash' => '']);
                delete_post_meta($id, HCS_FEEDS::QC_RETRY_META); // que el reenvío automático vuelva a aplicar
            }
            HCS_QUEUE::addImages($fix_images);
            $fixed .= ' ' . count($fix_images) . ' rechazado(s) sin imágenes en Homecenter: imágenes encoladas; al llegar se actualizan solos.';
        }
        if ($fixed) {
            HCS_LOG_SERVICE::add('qc_reenvio_imagenes', ['update' => $fix_update, 'images' => $fix_images, 'origen' => 'consultar_remoto']);
        }

        HCS_LOG_SERVICE::add('consultar_remoto', ['ids' => array_keys($items), 'found' => $found]);
        wp_send_json_success([
            'message' => 'Estado remoto actualizado: ' . $found . ' de ' . count($items) . ' encontrado(s) en Homecenter.' . $fixed,
            'detail' => "=== Homecenter (GetProducts) · plugin " . HCS_get_version() . " ===\n" . implode("\n", $lines)
                . ($qc['ok'] ? '' : "\n\nGetQcStatus: " . $qc['error'])
                . "\n\n=== Respuesta completa ===\n" . implode("\n\n", $result['raw'] ?? [])
                . "\n\n=== GetQcStatus ===\n" . implode("\n\n", $qc['raw'] ?? []),
        ]);
    }

    /**
     * Resumen de un producto remoto: estado, QC, stock, precio e imágenes.
     */
    private static function remoteLine($sku, $node)
    {
        if (!is_array($node)) {
            return $sku . ': NO EXISTE en Homecenter';
        }
        $unit = $node['BusinessUnits']['BusinessUnit'] ?? [];
        if (isset($unit[0])) {
            $unit = $unit[0];
        }
        $unit = is_array($unit) ? $unit : [];
        $images = [];
        if (!empty($node['MainImage']) && is_string($node['MainImage'])) {
            $images[] = $node['MainImage'];
        }
        foreach (HCS_API::listOf($node['Images']['Image'] ?? []) as $image) {
            if (is_string($image) && '' !== trim($image) && !in_array($image, $images, true)) {
                $images[] = $image;
            }
        }

        return $sku
            . ' | estado: ' . (string) ($unit['Status'] ?? '?')
            . ' | QC: ' . (is_string($node['QCStatus'] ?? null) ? $node['QCStatus'] : '?')
            . ' | stock: ' . (string) ($unit['Stock'] ?? '?')
            . ' | precio: ' . (string) ($unit['Price'] ?? '?') . ' / oferta ' . (is_string($unit['SpecialPrice'] ?? null) ? $unit['SpecialPrice'] : '-')
            . ' | imágenes: ' . count($images) . ($images ? ' (' . implode(', ', $images) . ')' : '');
    }
}

HCS_API_PRODUCTS::init();
