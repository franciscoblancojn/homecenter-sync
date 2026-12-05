<?php

use franciscoblancojn\wordpress_utils\FWUSystemLog;

/**
 * Registro tolerante en el log del plugin (HCS_LOG en la barra de administración).
 *
 * `FWUSystemLog` solo se declara si existen las funciones de wp-admin (`add_options_page`).
 * En el frontend, cron o REST no está: entonces se escribe la misma opción directamente,
 * para que también queden las descargas de imágenes de Homecenter y lo que hace el cron.
 */
class HCS_LOG_SERVICE
{
    /**
     * @param string $type
     * @param array  $data
     */
    public static function add($type, $data = [])
    {
        $entry = [
            'type' => (string) $type,
            'time' => current_time('mysql'),
            'data' => (array) $data,
        ];
        if (class_exists(FWUSystemLog::class)) {
            FWUSystemLog::add(HCS_KEY, $entry);
            return;
        }
        // Frontend/cron/REST: mismo formato que FWUSystemLog::add (opción HCS_LOG_KEY, JSON por tipo).
        $log = json_decode((string) get_option(HCS_LOG_KEY, '[]'), true);
        if (!is_array($log)) {
            $log = [];
        }
        $group = str_replace(' ', '_', strtoupper($entry['type'] ?: 'NO_TYPE'));
        $log[$group] = array_slice(array_merge((array) ($log[$group] ?? []), [$entry]), -HCS_LOG_COUNT);
        update_option(HCS_LOG_KEY, wp_json_encode($log));
    }

    /**
     * Todas las entradas, de la más reciente a la más antigua.
     *
     * @return array<int,array{type:string,time:string,data:array}>
     */
    public static function all()
    {
        $groups = json_decode((string) get_option(HCS_LOG_KEY, '[]'), true);
        $logs = [];
        foreach (is_array($groups) ? $groups : [] as $group) {
            foreach ((array) $group as $entry) {
                $logs[] = is_array($entry) ? $entry : ['type' => '', 'time' => '', 'data' => $entry];
            }
        }
        usort($logs, function ($a, $b) {
            return strcmp((string) ($b['time'] ?? ''), (string) ($a['time'] ?? ''));
        });

        return $logs;
    }
}
