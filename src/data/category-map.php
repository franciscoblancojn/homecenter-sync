<?php

/**
 * Categorías equivalentes (opción HCS_CATEGORY_MAP): categoría de producto de
 * WooCommerce (term_id) → categoría hoja de Homecenter (ID del catálogo).
 */
class HCS_USE_DATA_CATEGORY_MAP extends HCS_USE_DATA_BASE
{
    protected $KEY = HCS_CATEGORY_MAP;

    /**
     * @return array<int,string> term_id => ID de categoría Homecenter
     */
    public function all()
    {
        $out = [];
        foreach ((array) $this->DATA as $term_id => $category) {
            $term_id = (int) $term_id;
            $category = trim((string) $category);
            if ($term_id > 0 && '' !== $category) {
                $out[$term_id] = $category;
            }
        }

        return $out;
    }

    /**
     * Reemplaza el mapa completo (lo que llega del formulario).
     */
    public function set($input)
    {
        $map = [];
        foreach ((array) $input as $term_id => $category) {
            $term_id = absint($term_id);
            $category = preg_replace('/[^0-9]/', '', (string) $category);
            if ($term_id && '' !== $category) {
                $map[$term_id] = $category;
            }
        }
        $this->DATA = $map;
        $this->save();

        return $map;
    }

    /**
     * Categoría equivalente de una categoría de WooCommerce: la suya o la del
     * ancestro más cercano que tenga una.
     *
     * @return array{id:string,term_id:int}|null
     */
    public function forTerm($term_id)
    {
        $map = $this->all();
        $chain = array_merge([(int) $term_id], array_map('intval', get_ancestors((int) $term_id, 'product_cat', 'taxonomy')));
        foreach ($chain as $id) {
            if (isset($map[$id])) {
                return ['id' => $map[$id], 'term_id' => $id];
            }
        }

        return null;
    }

    /**
     * Categoría equivalente de un producto (las variaciones usan las categorías
     * del padre). Si tiene varias categorías gana la más específica (la más
     * profunda del árbol) que tenga equivalente, propio o heredado.
     *
     * @return array{id:string,term_id:int}|null
     */
    public function forProduct($product_id)
    {
        $product_id = (int) $product_id;
        if ('product_variation' === get_post_type($product_id)) {
            $product_id = (int) wp_get_post_parent_id($product_id);
        }
        if (!$product_id || !$this->all()) {
            return null;
        }
        $terms = wp_get_post_terms($product_id, 'product_cat', ['fields' => 'ids']);
        if (is_wp_error($terms) || !$terms) {
            return null;
        }
        $depth = [];
        foreach ($terms as $term_id) {
            $depth[(int) $term_id] = count(get_ancestors((int) $term_id, 'product_cat', 'taxonomy'));
        }
        arsort($depth);
        foreach (array_keys($depth) as $term_id) {
            $found = $this->forTerm($term_id);
            if ($found) {
                return $found;
            }
        }

        return null;
    }
}
