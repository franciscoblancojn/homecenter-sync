<?php

/**
 * Consulta de feeds (FeedStatus) y actualización del estado de los productos.
 *
 * La creación/actualización de productos es asíncrona: que la API acepte el feed
 * no significa que el producto se haya publicado. Cuando el feed termina se
 * marca cada producto como publicado o con el error que devolvió Homecenter.
 */
class HCS_FEEDS
{
    const RETRY_UPDATE = 'Ya existía en Homecenter; se reenvía como actualización.';
    const RETRY_CREATE = 'No existía en Homecenter; se reenvía como creación.';
    // Marca del reintento automático pendiente (no se borra al enviar el feed).
    const RETRY_META = HCS_META . 'auto_retry';
    // Huella de imágenes con la que ya se reenvió el producto por un rechazo «Images Missing».
    const QC_RETRY_META = HCS_META . 'qc_image_retry';
    // Reintentos de imágenes que Homecenter no guardó («<huella>:<n>»), máximo IMAGE_RETRIES por huella.
    const IMAGE_RETRY_META = HCS_META . 'image_retry';
    const IMAGE_RETRIES = 2;

    /**
     * @return array{ok:bool,checked:int,finished:int,message:string}
     */
    public static function poll($limit = 20)
    {
        $feeds = new HCS_USE_DATA_FEEDS();
        $pending = array_slice($feeds->pending(), 0, absint($limit), true);
        $out = ['ok' => true, 'checked' => 0, 'finished' => 0, 'message' => ''];

        foreach ($pending as $feed_id => $feed) {
            $result = HCS_API::request('FeedStatus', '', ['FeedID' => $feed_id]);
            $out['checked']++;
            HCS_USE_DATA_FEEDS::savePayload($feed_id, ['status_response' => $result['raw'] ?? '']);
            if (!$result['ok']) {
                $out['message'] = $result['error'];
                continue;
            }
            $detail = $result['body']['FeedDetail'] ?? [];
            if (!is_array($detail) || empty($detail['Status'])) {
                continue;
            }
            $status = (string) $detail['Status'];
            $failed = (int) ($detail['FailedRecords'] ?? 0);
            $parsed = self::errors($detail);
            $errors = $parsed['list'];
            $by_sku = $parsed['by_sku'];

            $feeds->update($feed_id, [
                'status' => $status,
                'total' => (int) ($detail['TotalRecords'] ?? $feed['total']),
                'failed' => $failed,
                'errors' => $errors,
            ]);

            if (!in_array($status, ['Finished', 'Error', 'Canceled'], true)) {
                continue;
            }
            $out['finished']++;

            $ids = isset($feed['ids']) ? (array) $feed['ids'] : [];
            $mode = (string) ($feed['mode'] ?? '');
            // FailedRecords > 0 también es un fallo, aunque FeedErrors venga vacío.
            $has_failure = $failed > 0 || 'Error' === $status || 'Canceled' === $status;
            $message = $errors ? implode(' · ', array_slice($errors, 0, 3)) : '';
            if ('' === $message && $failed > 0) {
                $message = 'Homecenter no pudo procesar ' . $failed . ' registro(s).';
            }

            if ('image' === $mode) {
                if ($has_failure) {
                    // Sin huella: las imágenes se vuelven a enviar en la próxima sincronización.
                    foreach ($ids as $id) {
                        HCS_PRODUCT::patchHcs($id, [
                            'images_hash' => '',
                            'last_error' => 'Imágenes: ' . ($message ? $message : 'el feed terminó con error.'),
                        ]);
                    }
                } else {
                    self::requeueImageRejected($ids);
                }
                continue;
            }

            // Si Seller Center dice qué SKU falló, solo esos productos quedan con
            // error: el resto del feed sí se procesó (antes se marcaba todo el
            // feed y los creados se volvían a enviar como ProductCreate).
            $skus = isset($feed['skus']) ? array_values((array) $feed['skus']) : [];
            // Solo si todos los errores traen su SKU y lo encontramos en el feed.
            $per_record = 'Finished' === $status && $by_sku && !$parsed['unattributed']
                && count($skus) === count($ids) && !array_diff(array_keys($by_sku), $skus);
            $published = [];
            $requeue = [];
            foreach (array_values($ids) as $i => $id) {
                if ('remove' === $mode) {
                    continue;
                }
                // La marca de reintento vale para un solo resultado: se lee y se borra;
                // solo se vuelve a poner si este resultado reencola el producto.
                $bounced = '' !== (string) get_post_meta($id, self::RETRY_META, true);
                delete_post_meta($id, self::RETRY_META);
                $sku = $per_record ? (string) $skus[$i] : '';
                $failed_here = $per_record ? isset($by_sku[$sku]) : $has_failure;
                if ($failed_here) {
                    $own = $per_record ? implode(' · ', $by_sku[$sku]) : $message;
                    $patch = [
                        'remote_status' => 'error',
                        'last_error' => $own ? $own : 'El feed terminó con error.',
                        'last_sync' => current_time('mysql'),
                    ];
                    // Un solo reintento automático por dirección: si ya se intentó lo
                    // contrario (create ↔ update) el SKU está bloqueado en Seller Center
                    // (p. ej. reservado tras eliminarlo) y reenviar haría un bucle.
                    if ($per_record && $bounced && (self::alreadyExists($own) || false !== stripos($own, 'not found'))) {
                        $patch['last_error'] = 'Homecenter dice que el SKU ya existe pero no lo encuentra al actualizarlo (puede estar reservado tras eliminarlo). Cambia el SellerSku en la caja Homecenter del producto o consulta a soporte. Detalle: ' . $own;
                    } elseif ($per_record && self::alreadyExists($own)) {
                        // El SKU ya está en Seller Center (de un envío anterior):
                        // se reenvía como ProductUpdate.
                        $patch['remote_published'] = 1;
                        $patch['remote_status'] = 'queued';
                        $patch['last_error'] = self::RETRY_UPDATE;
                        update_post_meta($id, self::RETRY_META, 'update');
                        $requeue[] = (int) $id;
                    } elseif ($per_record && 'update' === $mode && false !== stripos($own, 'not found')) {
                        // Se actualizó un SKU que no existe en Seller Center: se
                        // reenvía como ProductCreate.
                        $patch['remote_published'] = 0;
                        $patch['remote_status'] = 'queued';
                        $patch['last_error'] = self::RETRY_CREATE;
                        update_post_meta($id, self::RETRY_META, 'create');
                        $requeue[] = (int) $id;
                    } elseif ('create' === $mode || false !== stripos($own, 'not found')) {
                        // Si el SKU no llegó a crearse en Seller Center, el próximo
                        // envío debe ser ProductCreate y no ProductUpdate.
                        $patch['remote_published'] = 0;
                    }
                    HCS_PRODUCT::patchHcs($id, $patch);
                    continue;
                }
                if ('deactivate' === $mode) {
                    HCS_PRODUCT::patchHcs($id, [
                        'remote_status' => 'inactive',
                        'remote_published' => 1,
                        'last_error' => '',
                        'last_sync' => current_time('mysql'),
                    ]);
                    continue;
                }
                HCS_PRODUCT::patchHcs($id, [
                    'remote_status' => 'published',
                    'remote_published' => 1,
                    'last_error' => '',
                    'last_sync' => current_time('mysql'),
                ]);
                $published[] = (int) $id;
            }
            if ($requeue) {
                HCS_QUEUE::add($requeue, 'retry');
            }
            // El producto ya existe en Seller Center: ahora sí se pueden enviar sus imágenes.
            if ($published && in_array($mode, ['create', 'update'], true) && !empty(HCS_PRODUCT::config()['sync_images'])) {
                HCS_QUEUE::addImages($published);
            }
        }

        if ('' === $out['message']) {
            $out['message'] = $out['finished']
                ? $out['finished'] . ' feed(s) terminaron.'
                : ($out['checked'] ? 'Los feeds siguen en proceso.' : 'No hay feeds pendientes.');
        }

        return $out;
    }

    /**
     * El control de calidad automático de Homecenter revisa el producto apenas se crea,
     * antes de que lleguen sus imágenes (van en otro feed), y lo rechaza con
     * «Images Missing». No lo vuelve a revisar solo: hace falta un ProductUpdate.
     * Tras un feed de imágenes correcto se consulta GetQcStatus (lectura) y se
     * reencolan solo los rechazados por imágenes, una vez por cada huella de imágenes.
     *
     * @param int[] $ids
     * @return int[] Productos reencolados.
     */
    public static function requeueImageRejected($ids)
    {
        $by_sku = [];
        foreach ((array) $ids as $id) {
            $sku = HCS_PRODUCT::sellerSku((int) $id);
            if ('' !== $sku) {
                $by_sku[$sku] = (int) $id;
            }
        }
        if (!$by_sku) {
            return [];
        }
        // Con varios SKU por feed, a veces Falabella no descarga alguna imagen aunque el
        // feed termine bien: los que siguen sin MainImage vuelven a la cola de imágenes.
        $remote = HCS_API::getProducts(array_keys($by_sku));
        $no_image = [];
        if ($remote['ok']) {
            foreach ($by_sku as $sku => $id) {
                if (isset($remote['products'][$sku]) && '' === trim((string) ($remote['products'][$sku]['MainImage'] ?? ''))) {
                    $hash = (string) HCS_PRODUCT::meta($id)['images_hash'];
                    $mark = explode(':', (string) get_post_meta($id, self::IMAGE_RETRY_META, true));
                    $tries = ($mark[0] ?? '') === $hash ? (int) ($mark[1] ?? 0) : 0;
                    if ($tries >= self::IMAGE_RETRIES) {
                        HCS_PRODUCT::patchHcs($id, ['last_error' => 'Homecenter no guardó las imágenes tras ' . $tries . ' reintentos. Revisa que la imagen abra en el navegador y vuelve a publicarlo.']);
                        continue;
                    }
                    update_post_meta($id, self::IMAGE_RETRY_META, $hash . ':' . ($tries + 1));
                    HCS_PRODUCT::patchHcs($id, ['images_hash' => '']);
                    $no_image[] = $id;
                }
            }
            if ($no_image) {
                HCS_QUEUE::addImages($no_image);
                HCS_LOG_SERVICE::add('reenvio_imagenes_faltantes', ['ids' => $no_image]);
            }
        }

        $qc = HCS_API::getQcStatus(array_keys($by_sku));
        if (!$qc['ok']) {
            return [];
        }
        $requeue = [];
        foreach ($qc['items'] as $sku => $item) {
            $id = $by_sku[$sku] ?? 0;
            if (!$id || in_array($id, $no_image, true) || 'rejected' !== strtolower((string) $item['status']) || false === stripos((string) $item['reason'], 'image')) {
                continue; // sin imagen todavía: se actualiza cuando termine su reenvío
            }
            $hash = (string) HCS_PRODUCT::meta($id)['images_hash'];
            if ('' === $hash || $hash === (string) get_post_meta($id, self::QC_RETRY_META, true)) {
                continue; // ya se reenvió con estas mismas imágenes
            }
            update_post_meta($id, self::QC_RETRY_META, $hash);
            $requeue[] = $id;
        }
        if ($requeue) {
            HCS_QUEUE::add($requeue, 'qc_images');
            HCS_LOG_SERVICE::add('qc_reenvio_imagenes', ['ids' => $requeue]);
        }

        return $requeue;
    }

    /**
     * Errores de FeedDetail: lista para mostrar («SKU: mensaje») y mensajes por SellerSku.
     *
     * @return array{list:string[],by_sku:array<string,string[]>,unattributed:int}
     */
    public static function errors($detail)
    {
        $list = [];
        $by_sku = [];
        $unattributed = 0;
        foreach (HCS_API::listOf($detail['FeedErrors']['Error'] ?? []) as $error) {
            if (!is_array($error)) {
                $error = trim((string) $error);
                if ('' !== $error) {
                    $list[] = $error;
                    $unattributed++;
                }
                continue;
            }
            $code = trim((string) ($error['Code'] ?? ''));
            // Seller Center escapa las comillas dos veces («&amp;#039;28&amp;#039;»).
            $text = trim(html_entity_decode((string) ($error['Message'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $text = ('' !== $code && '0' !== $code ? $code . ' ' : '') . $text;
            $sku = trim((string) ($error['SellerSku'] ?? ''));
            if ('' === $sku && preg_match("/SKU '([^']+)'/i", $text, $m)) {
                $sku = $m[1];
            }
            if ('' === $text) {
                continue;
            }
            $list[] = '' !== $sku && false === strpos($text, $sku) ? $sku . ': ' . $text : $text;
            if ('' !== $sku) {
                $by_sku[$sku][] = $text;
            } else {
                $unattributed++;
            }
        }

        return ['list' => $list, 'by_sku' => $by_sku, 'unattributed' => $unattributed];
    }

    /**
     * ¿El error dice que el SKU ya existe en Seller Center?
     */
    public static function alreadyExists($message)
    {
        $message = strtolower((string) $message);

        return false !== strpos($message, 'already used') || false !== strpos($message, 'already exists');
    }
}
