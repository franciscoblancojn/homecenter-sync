<?php

/**
 * Marcas equivalentes (opción HCS_BRAND_MAP): marca de WooCommerce (term_id de la
 * taxonomía de marcas) → nombre de una marca del catálogo de Homecenter.
 *
 * Seller Center no permite crear marcas por API: sirve para enviar una marca que
 * sí existe allá cuando la de WooCommerce se llama distinto o no está.
 */
class HCS_USE_DATA_BRAND_MAP extends HCS_USE_DATA_BASE
{
    protected $KEY = HCS_BRAND_MAP;

    const TAXONOMIES = ['product_brand', 'pwb-brand', 'yith_product_brand'];

    /**
     * Taxonomía de marcas activa (WooCommerce Brands o plugins conocidos).
     */
    public static function taxonomy()
    {
        foreach (self::TAXONOMIES as $taxonomy) {
            if (taxonomy_exists($taxonomy)) {
                return $taxonomy;
            }
        }

        return '';
    }

    /**
     * @return array<int,string> term_id => marca de Homecenter
     */
    public function all()
    {
        $out = [];
        foreach ((array) $this->DATA as $term_id => $brand) {
            $term_id = (int) $term_id;
            $brand = trim((string) $brand);
            if ($term_id > 0 && '' !== $brand) {
                $out[$term_id] = $brand;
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
        foreach ((array) $input as $term_id => $brand) {
            $term_id = absint($term_id);
            $brand = sanitize_text_field((string) $brand);
            if ($term_id && '' !== $brand) {
                $map[$term_id] = $brand;
            }
        }
        $this->DATA = $map;
        $this->save();

        return $map;
    }

    /**
     * Marca de WooCommerce de un producto (las variaciones usan la del padre).
     *
     * @return WP_Term|null
     */
    public static function termOf($product_id)
    {
        $taxonomy = self::taxonomy();
        if ('' === $taxonomy) {
            return null;
        }
        $product_id = (int) $product_id;
        $owners = [$product_id];
        if ('product_variation' === get_post_type($product_id)) {
            $owners[] = (int) wp_get_post_parent_id($product_id);
        }
        foreach (array_filter($owners) as $owner) {
            $terms = get_the_terms($owner, $taxonomy);
            if ($terms && !is_wp_error($terms)) {
                return $terms[0];
            }
        }

        return null;
    }
}
