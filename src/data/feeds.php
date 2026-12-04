<?php

/**
 * Feeds enviados a Seller Center (opción HCS_FEEDS).
 *
 * La API de productos es asíncrona: cada envío devuelve un RequestId (UUID) que
 * luego se consulta con FeedStatus. Se guardan los últimos feeds para la pestaña
 * «Feeds» y para actualizar el estado de los productos.
 */
class HCS_USE_DATA_FEEDS extends HCS_USE_DATA_BASE
{
    protected $KEY = HCS_FEEDS;

    const LIMIT = 100;

    /**
     * @return array<string, array>
     */
    public function all()
    {
        $data = is_array($this->DATA) ? $this->DATA : [];

        return $data;
    }

    public function find($feed_id)
    {
        $all = $this->all();
        $feed_id = sanitize_text_field((string) $feed_id);

        return isset($all[$feed_id]) ? $all[$feed_id] : null;
    }

    /** Tope por campo guardado (XML enviado / respuestas) para no llenar wp_options. */
    const PAYLOAD_MAX = 2000000;

    private static function payloadKey($feed_id)
    {
        return HCS_FEEDS . '_DATA_' . md5((string) $feed_id);
    }

    /**
     * Lo enviado y lo recibido de un feed (en una opción aparte, sin autoload):
     * request (XML enviado), response (respuesta al envío) y status_response
     * (última respuesta de FeedStatus).
     *
     * @return array<string,string>
     */
    public static function payload($feed_id)
    {
        $data = get_option(self::payloadKey($feed_id), []);

        return is_array($data) ? $data : [];
    }

    public static function savePayload($feed_id, $patch)
    {
        if ('' === (string) $feed_id) {
            return;
        }
        $data = self::payload($feed_id);
        foreach ((array) $patch as $key => $value) {
            $value = (string) $value;
            if (strlen($value) > self::PAYLOAD_MAX) {
                $value = substr($value, 0, self::PAYLOAD_MAX) . "\n… (recortado)";
            }
            $data[$key] = $value;
        }
        update_option(self::payloadKey($feed_id), $data, false);
    }

    /**
     * Agrega un feed recién aceptado por la API. Las claves «request» y
     * «response» se guardan aparte (ver payload()).
     */
    public function add($feed)
    {
        $feed = (array) $feed;
        $payload = [];
        foreach (['request', 'response'] as $key) {
            if (isset($feed[$key])) {
                $payload[$key] = $feed[$key];
                unset($feed[$key]);
            }
        }
        $feed = array_merge([
            'id' => '',
            'action' => '',
            'status' => 'Queued',
            'created' => current_time('mysql'),
            'updated' => current_time('mysql'),
            'ids' => [],
            'skus' => [],
            'total' => 0,
            'failed' => 0,
            'errors' => [],
        ], $feed);

        if ('' === (string) $feed['id']) {
            return false;
        }
        if ($payload) {
            self::savePayload($feed['id'], $payload);
        }
        $all = $this->all();
        $all[$feed['id']] = $feed;
        // Los más nuevos al final; se recortan los más antiguos (y su payload).
        if (count($all) > self::LIMIT) {
            foreach (array_slice(array_keys($all), 0, count($all) - self::LIMIT) as $old) {
                delete_option(self::payloadKey($old));
            }
            $all = array_slice($all, -self::LIMIT, null, true);
        }
        $this->DATA = $all;
        $this->save();

        return $feed;
    }

    public function update($feed_id, $patch)
    {
        $all = $this->all();
        if (!isset($all[$feed_id])) {
            return null;
        }
        $all[$feed_id] = array_merge($all[$feed_id], (array) $patch, ['updated' => current_time('mysql')]);
        $this->DATA = $all;
        $this->save();

        return $all[$feed_id];
    }

    /**
     * Borra el historial de feeds terminados (y lo enviado/recibido de cada uno).
     * Los que siguen en curso se conservan para poder consultar su estado. No
     * toca la relación de los productos con Homecenter (está en cada producto).
     *
     * @return int Feeds borrados.
     */
    public function clearFinished()
    {
        $all = $this->all();
        $pending = $this->pending();
        $removed = 0;
        foreach (array_keys($all) as $feed_id) {
            if (isset($pending[$feed_id])) {
                continue;
            }
            delete_option(self::payloadKey($feed_id));
            unset($all[$feed_id]);
            $removed++;
        }
        $this->DATA = $all;
        $this->save();

        return $removed;
    }

    /**
     * Feeds que aún pueden cambiar de estado (para consultar FeedStatus).
     *
     * @return array<string, array>
     */
    public function pending()
    {
        return array_filter($this->all(), function ($feed) {
            return in_array($feed['status'] ?? '', ['Queued', 'Processing'], true);
        });
    }
}
