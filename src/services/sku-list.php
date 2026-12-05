<?php

/**
 * Lista de SKU cargada desde un CSV para preseleccionar productos en la tabla.
 *
 * El resultado se guarda por usuario (transient, 1 día) y la tabla lo usa con el
 * filtro «csv=1»: muestra solo esos productos y los deja marcados. Si el CSV trae
 * SKU de variaciones, se seleccionan solo esas variaciones (no el producto entero).
 */
class HCS_SKU_LIST
{
    const MAX_BYTES = 2097152; // 2 MB
    const HEADERS = ['sku', 'skus', 'sellersku', 'seller_sku', 'sku_seller', 'seller sku', 'codigo', 'código', 'referencia'];

    private static function key()
    {
        return 'hcs_sku_list_' . get_current_user_id();
    }

    /**
     * @return array{file:string,time:string,skus:int,found:array,not_found:string[],parents:array<int,int[]>}|null
     */
    public static function get()
    {
        $data = get_transient(self::key());

        return is_array($data) ? $data : null;
    }

    public static function clear()
    {
        delete_transient(self::key());
    }

    /**
     * SKU del texto de un CSV. Con cabecera que contenga «sku» usa esa columna;
     * si no, la primera. Separadores: coma, punto y coma o tabulador.
     *
     * @return string[]
     */
    public static function parse($text)
    {
        $text = (string) $text;
        if (0 === strpos($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3); // BOM de Excel
        }
        $lines = preg_split('/\r\n|\r|\n/', $text);
        $lines = array_values(array_filter(array_map('trim', (array) $lines), 'strlen'));
        if (!$lines) {
            return [];
        }
        $delimiter = ',';
        foreach ([';', "\t", ','] as $candidate) {
            if (false !== strpos($lines[0], $candidate)) {
                $delimiter = $candidate;
                break;
            }
        }
        $column = 0;
        $first = array_map(function ($cell) {
            return strtolower(trim($cell, " \t\"'"));
        }, str_getcsv($lines[0], $delimiter));
        foreach ($first as $i => $cell) {
            // Cabecera: un nombre conocido o una palabra con «sku» sin números (no «SKU-123»).
            if (in_array($cell, self::HEADERS, true) || preg_match('/^[a-z _.-]*sku[a-z _.-]*$/', $cell)) {
                $column = $i;
                array_shift($lines); // era la cabecera
                break;
            }
        }

        $skus = [];
        foreach ($lines as $line) {
            $cells = str_getcsv($line, $delimiter);
            $sku = isset($cells[$column]) ? trim((string) $cells[$column], " \t\"'") : '';
            if ('' !== $sku) {
                $skus[$sku] = true;
            }
        }

        return array_keys($skus);
    }

    /**
     * Producto de un SKU: SKU de WooCommerce, SellerSku propio o prefijo + ID.
     */
    public static function findId($sku)
    {
        $id = (int) wc_get_product_id_by_sku($sku);
        if ($id) {
            return $id;
        }
        $ids = get_posts([
            'post_type' => ['product', 'product_variation'],
            'post_status' => 'any',
            'fields' => 'ids',
            'posts_per_page' => 1,
            'no_found_rows' => true,
            'meta_query' => [['key' => HCS_META . 'seller_sku', 'value' => $sku]],
        ]);
        if ($ids) {
            return (int) $ids[0];
        }
        $config = HCS_PRODUCT::config();
        $prefix = '' !== (string) $config['sku_prefix'] ? (string) $config['sku_prefix'] : 'SKU-';
        if (0 === stripos($sku, $prefix) && ctype_digit(substr($sku, strlen($prefix)))) {
            $id = (int) substr($sku, strlen($prefix));
            $product = wc_get_product($id);
            if ($product && HCS_PRODUCT::sellerSku($product) === $sku) {
                return $id;
            }
        }

        return 0;
    }

    /**
     * Resuelve los SKU y guarda la selección del usuario.
     *
     * @return array Ver get().
     */
    public static function load($skus, $file = '')
    {
        $parents = []; // padre o simple => [] (completo) o [ids de variación]
        $found = [];
        $not_found = [];
        foreach ((array) $skus as $sku) {
            $id = self::findId($sku);
            $product = $id ? wc_get_product($id) : null;
            if (!$product || !in_array($product->get_type(), ['simple', 'variable', 'variation'], true)) {
                $not_found[] = $sku;
                continue;
            }
            $found[$sku] = $id;
            if ($product->is_type('variation')) {
                $parent = (int) $product->get_parent_id();
                if (!array_key_exists($parent, $parents)) {
                    $parents[$parent] = [];
                }
                // Si ya se pidió el producto completo, se queda completo.
                if (null !== $parents[$parent]) {
                    $parents[$parent][] = $id;
                }
            } else {
                $parents[$id] = null; // completo
            }
        }
        foreach ($parents as $parent => $vars) {
            $parents[$parent] = null === $vars ? [] : array_values(array_unique($vars));
        }
        $data = [
            'file' => sanitize_file_name((string) $file),
            'time' => current_time('mysql'),
            'skus' => count((array) $skus),
            'found' => $found,
            'not_found' => $not_found,
            'parents' => $parents,
        ];
        set_transient(self::key(), $data, DAY_IN_SECONDS);

        return $data;
    }

    /**
     * IDs para las acciones: variaciones elegidas o el producto completo.
     *
     * @param int[] $parent_ids
     * @return int[]
     */
    public static function selection($parent_ids)
    {
        $data = self::get();
        $out = [];
        foreach ((array) $parent_ids as $parent) {
            $vars = $data['parents'][(int) $parent] ?? [];
            $out = array_merge($out, $vars ? $vars : [(int) $parent]);
        }

        return array_values(array_unique(array_map('intval', $out)));
    }
}
