<?php

/**
 * Productos: lectura del catálogo de WooCommerce, mapeo local ↔ Homecenter,
 * generación del XML de Seller Center y estado de sincronización.
 *
 * El producto padre guarda la configuración (categoría, marca, impuesto, estado…)
 * y cada variación guarda su SellerSku y su estado remoto. `meta()` hereda la
 * configuración del padre cuando se trata de una variación.
 */
class HCS_PRODUCT
{
    /** Largo mínimo que Seller Center acepta en «Variation». */
    const MIN_VARIATION = 3;

    const TYPES = ['simple', 'variable'];
    const STATUSES = ['publish', 'private', 'draft', 'pending', 'future'];
    const PER_PAGE = [25, 50, 100];

    // El SellerSku es propio de cada producto/variación: no se hereda del padre.
    // El GTIN tampoco: cada variación puede tener su propio EAN.
    const CONFIG_KEYS = ['enabled', 'category', 'brand', 'condition', 'tax', 'attributes', 'variation_map', 'status'];
    const STATE_KEYS = ['remote_status', 'remote_published', 'feed_id', 'last_sync', 'last_error', 'remote_price', 'remote_stock', 'remote_qc'];

    const DEFAULTS = [
        'enabled' => 0,
        'seller_sku' => '',
        'category' => '',
        'brand' => '',
        'gtin' => '',
        'condition' => '',
        'tax' => '',
        'attributes' => '',
        'variation_map' => '',
        'status' => 'active',
        'remote_status' => '',
        'remote_published' => 0,
        'feed_id' => '',
        'last_sync' => '',
        'last_error' => '',
        'remote_price' => '',
        'remote_stock' => '',
        'remote_qc' => '',
        'images_hash' => '',
        'parent_sku' => '',
    ];

    const STATUS_LABELS = [
        '' => 'Sin publicar',
        'queued' => 'En cola',
        'feed_pending' => 'En revisión',
        'published' => 'Publicado',
        'inactive' => 'Inactivo',
        'error' => 'Error',
        'partial' => 'Parcial',
    ];

    public static function config()
    {
        return (new HCS_USE_DATA_CONFIG())->get();
    }

    private static function read($id)
    {
        $out = self::DEFAULTS;
        foreach (self::DEFAULTS as $key => $default) {
            $value = get_post_meta($id, HCS_META . $key, true);
            if ('' !== $value) {
                $out[$key] = $value;
            }
        }
        $out['enabled'] = 1 === (int) $out['enabled'] ? 1 : 0;
        $out['remote_published'] = 1 === (int) $out['remote_published'] ? 1 : 0;

        return $out;
    }

    /**
     * Configuración + estado del producto. En variaciones hereda del padre.
     */
    public static function meta($id)
    {
        $own = self::read($id);
        $parent = self::parentId($id);
        if (!$parent) {
            return $own;
        }
        $parent_meta = self::read($parent);
        foreach (self::CONFIG_KEYS as $key) {
            $own[$key] = $parent_meta[$key];
        }
        // El estado del padre decide si la variación se publica o se desactiva.
        $own['enabled'] = $parent_meta['enabled'];

        return $own;
    }

    public static function patch($id, $data)
    {
        foreach ((array) $data as $key => $value) {
            if (!array_key_exists($key, self::DEFAULTS)) {
                continue;
            }
            update_post_meta($id, HCS_META . $key, is_bool($value) ? (int) $value : $value);
        }
    }

    public static function parentId($id)
    {
        if ('product_variation' !== get_post_type($id)) {
            return 0;
        }

        return (int) wp_get_post_parent_id($id);
    }

    public static function isPublished($id)
    {
        $meta = self::read($id);

        // «feed_pending» no basta: un ProductCreate en curso aún no confirma que
        // el SKU exista (remote_published lo marca al enviar solo si es update).
        return !empty($meta['remote_published'])
            || in_array($meta['remote_status'], ['published', 'inactive'], true);
    }

    /**
     * SellerSku del producto o variación (SKU de WooCommerce o uno generado).
     *
     * Seller Center exige al menos MIN_VARIATION (3) caracteres. Un SKU más
     * corto (p. ej. una variación con SKU «28») nunca pudo crearse allá, así que
     * se reemplaza sin riesgo: SKU del padre + «-» + SKU («JEA-001-28») o, si el
     * padre no tiene SKU, prefijo + ID.
     */
    public static function sellerSku($product)
    {
        $product = is_numeric($product) ? wc_get_product($product) : $product;
        if (!$product) {
            return '';
        }
        $own = trim(sanitize_text_field((string) get_post_meta($product->get_id(), HCS_META . 'seller_sku', true)));
        if ('' !== $own) {
            return $own;
        }
        $sku = trim((string) $product->get_sku('edit'));
        if ('' !== $sku && self::length($sku) >= self::MIN_VARIATION) {
            return $sku;
        }
        if ('' !== $sku && $product->get_parent_id()) {
            $parent_sku = trim((string) get_post_meta($product->get_parent_id(), '_sku', true));
            if ('' !== $parent_sku) {
                return $parent_sku . '-' . $sku;
            }
        }
        $config = self::config();
        $prefix = '' !== (string) $config['sku_prefix'] ? (string) $config['sku_prefix'] : 'SKU-';

        return $prefix . $product->get_id();
    }

    /**
     * ParentSku de un grupo de variaciones: el SellerSku de la primera variación.
     *
     * Se guarda en el padre la primera vez para que el grupo no cambie si luego
     * se reordenan o se borran variaciones.
     */
    public static function groupParentSku($parent_id)
    {
        $parent = wc_get_product($parent_id);
        if (!$parent || !$parent->is_type('variable')) {
            return $parent ? self::sellerSku($parent) : '';
        }
        $saved = (string) get_post_meta($parent_id, HCS_META . 'parent_sku', true);
        if ('' !== $saved) {
            foreach ($parent->get_children() as $child_id) {
                $child = wc_get_product($child_id);
                if ($child && self::sellerSku($child) === $saved) {
                    return $saved;
                }
            }
        }
        foreach ($parent->get_children() as $child_id) {
            $child = wc_get_product($child_id);
            if (!$child) {
                continue;
            }
            $sku = self::sellerSku($child);
            if ('' !== $sku) {
                update_post_meta($parent_id, HCS_META . 'parent_sku', $sku);

                return $sku;
            }
        }

        return self::sellerSku($parent);
    }

    /**
     * Variación que hace de padre del grupo (la del ParentSku guardado).
     */
    public static function parentVariationId($parent_id)
    {
        $parent = wc_get_product($parent_id);
        if (!$parent || !$parent->is_type('variable')) {
            return 0;
        }
        $sku = self::groupParentSku($parent_id);
        if ('' === $sku) {
            return 0;
        }
        foreach ($parent->get_children() as $child_id) {
            $child = wc_get_product($child_id);
            if ($child && self::sellerSku($child) === $sku) {
                return (int) $child_id;
            }
        }

        return 0;
    }

    /**
     * Convierte IDs (padres variables, simples o variaciones) en IDs sincronizables.
     *
     * @return int[]
     */
    public static function expand($ids)
    {
        $out = [];
        foreach (array_unique(array_map('absint', (array) $ids)) as $id) {
            $product = $id ? wc_get_product($id) : null;
            if (!$product) {
                continue;
            }
            if ($product->is_type('variable')) {
                foreach ($product->get_children() as $child_id) {
                    $out[] = (int) $child_id;
                }
            } elseif (in_array($product->get_type(), ['simple', 'variation'], true)) {
                $out[] = $product->get_id();
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Productos que hay que enviar para un ID de la cola, con su acción.
     *
     * @return array<int, string> [product_id => create|update|deactivate]
     */
    public static function actions($ids)
    {
        $config = self::config();
        $out = [];
        foreach (self::expand($ids) as $id) {
            $product = wc_get_product($id);
            if (!$product) {
                continue;
            }
            $meta = self::meta($id);
            $published = self::isPublished($id);
            if ($meta['enabled'] && 'active' === $meta['status']) {
                $out[$id] = $published ? 'update' : 'create';
            } elseif ($published) {
                // Deshabilitado o marcado inactivo: ProductUpdate con Status inactive.
                $out[$id] = 'deactivate';
            }
        }

        return $out;
    }

    public static function xmlTagPublic($name, $value, $cdata = false)
    {
        return self::xmlTag($name, $value, $cdata);
    }

    private static function xmlTag($name, $value, $cdata = false)
    {
        $name = preg_replace('/[^A-Za-z0-9_]/', '', (string) $name);
        if ('' === $name) {
            return '';
        }
        $value = (string) $value;
        if ($cdata) {
            return '<' . $name . '><![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $value) . ']]></' . $name . '>';
        }

        return '<' . $name . '>' . htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</' . $name . '>';
    }

    /**
     * Convierte líneas "Clave=Valor" en un array ordenado.
     */
    public static function pairs($text)
    {
        $out = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $text) as $line) {
            $line = trim($line);
            if ('' === $line) {
                continue;
            }
            $pos = strpos($line, '=');
            if (false === $pos) {
                $pos = strpos($line, ':');
            }
            if (false === $pos) {
                continue;
            }
            $key = trim(substr($line, 0, $pos));
            $value = trim(substr($line, $pos + 1));
            if ('' !== $key && '' !== $value) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * Nombre de la variación para «Variation». Seller Center pide al menos
     * MIN_VARIATION caracteres: si el valor es corto (p. ej. la talla «28») se
     * antepone el nombre del atributo («Talla 28»).
     */
    public static function variationName($product)
    {
        $name = trim(wp_strip_all_tags(wc_get_formatted_variation($product, true, false, false)));
        if (self::length($name) >= self::MIN_VARIATION) {
            return $name;
        }
        $labelled = trim(wp_strip_all_tags(wc_get_formatted_variation($product, true, true, false)));

        return trim(str_replace(': ', ' ', $labelled));
    }

    private static function length($text)
    {
        $text = (string) $text;

        return function_exists('mb_strlen') ? mb_strlen($text) : strlen($text);
    }

    /**
     * Marca a enviar. Orden:
     * 1. la de la caja Homecenter del producto (o de su padre);
     * 2. la equivalente de su marca de WooCommerce (pestaña Marcas equivalentes);
     * 3. su marca de WooCommerce, si existe con ese nombre en Homecenter;
     * 4. la marca por defecto (pestaña Marcas equivalentes).
     * Seller Center no permite crear marcas por API: si la marca de WooCommerce no
     * está en su catálogo ni tiene equivalente, «missing» dice cuál falta.
     *
     * @return array{brand:?string,source:string,candidate:string,missing:string}
     */
    public static function brandFor($product, $meta = null)
    {
        $product = is_numeric($product) ? wc_get_product($product) : $product;
        $id = $product ? $product->get_id() : 0;
        $meta = null === $meta ? self::meta($id) : $meta;
        $parent_id = $product ? (int) $product->get_parent_id() : 0;
        $config = self::config();
        $result = function ($brand, $source, $candidate, $missing = '') {
            return ['brand' => $brand, 'source' => $source, 'candidate' => $candidate, 'missing' => $missing];
        };

        // 1. Marca propia del producto o de su padre.
        $own = trim((string) $meta['brand']);
        if ('' === $own && $parent_id) {
            $own = trim((string) get_post_meta($parent_id, HCS_META . 'brand', true));
        }
        if ('' !== $own) {
            return $result(HCS_CATALOG::brandMatch($own), 'product', $own, null === HCS_CATALOG::brandMatch($own) ? $own : '');
        }

        // 2 y 3. Marca de WooCommerce: equivalente o el mismo nombre.
        $missing = '';
        $term = $id ? HCS_USE_DATA_BRAND_MAP::termOf($id) : null;
        if ($term) {
            $map = (new HCS_USE_DATA_BRAND_MAP())->all();
            if (isset($map[(int) $term->term_id])) {
                $mapped = HCS_CATALOG::brandMatch($map[(int) $term->term_id]);
                if (null !== $mapped) {
                    return $result($mapped, 'map', $map[(int) $term->term_id]);
                }
            }
            $same = HCS_CATALOG::brandMatch($term->name);
            if (null !== $same && '' !== $same) {
                return $result($same, 'woo', $term->name);
            }
            $missing = $term->name;
        }

        // 4. Marca por defecto.
        $default = trim((string) $config['default_brand']);
        if ('' === $default) {
            return $result(null, 'none', '', $missing);
        }

        return $result(HCS_CATALOG::brandMatch($default), 'default', $default, $missing);
    }

    /**
     * Precio de oferta con el descuento recortado al máximo configurado:
     * si la oferta es más barata que precio × (1 − máximo), se usa ese tope.
     * Con máximo 0 (o ≥ 100) la oferta se respeta tal cual.
     */
    public static function capDiscount($regular, $sale, $max_percent)
    {
        if ($max_percent <= 0 || $max_percent >= 100) {
            return $sale;
        }
        $floor = round($regular * (1 - $max_percent / 100), 2);

        return max($sale, $floor);
    }

    private static function price($value, $tax_percent, $mode)
    {
        $value = (float) $value;
        $tax = (float) $tax_percent;
        if ('add-tax' === $mode) {
            $value = $value * (1 + $tax / 100);
        } elseif ('remove-tax' === $mode && $tax > -100) {
            $value = $value / (1 + $tax / 100);
        }

        return number_format(max(0, $value), 2, '.', '');
    }

    /**
     * Stock a enviar. Las variaciones con el inventario gestionado en el padre
     * («Gestionar inventario» en el producto variable) tienen su propio _stock en
     * 0: hay que leer el del padre. Null si no se gestiona inventario.
     *
     * @return int|null
     */
    public static function stockOf($product)
    {
        if (!$product->managing_stock()) {
            return null;
        }
        if ($product->is_type('variation') && 'parent' === $product->get_manage_stock()) {
            $parent = wc_get_product($product->get_parent_id());

            return $parent ? (int) $parent->get_stock_quantity('edit') : 0;
        }

        return (int) $product->get_stock_quantity('edit');
    }

    /**
     * Categoría de Homecenter de un producto, en este orden:
     * 1. la del producto (caja Homecenter; las variaciones heredan la del padre),
     * 2. la equivalente de su categoría de WooCommerce (pestaña Categorías equivalentes),
     * 3. la categoría por defecto (pestaña Categorías equivalentes).
     *
     * @return array{id:string,source:string,term_id:int}
     */
    public static function categoryFor($id, $meta = null, $config = null)
    {
        $meta = null === $meta ? self::meta($id) : $meta;
        $config = null === $config ? self::config() : $config;
        if ('' !== trim((string) $meta['category'])) {
            return ['id' => trim((string) $meta['category']), 'source' => 'product', 'term_id' => 0];
        }
        $found = (new HCS_USE_DATA_CATEGORY_MAP())->forProduct($id);
        if ($found) {
            return ['id' => $found['id'], 'source' => 'map', 'term_id' => (int) $found['term_id']];
        }

        return ['id' => trim((string) $config['default_category']), 'source' => 'default', 'term_id' => 0];
    }

    /**
     * XML de un producto para ProductCreate/ProductUpdate o desactivación.
     *
     * @return array{ok:bool,xml:string,sku:string,error:string}
     */
    public static function payload($id, $action = 'create')
    {
        $product = wc_get_product($id);
        if (!$product) {
            return ['ok' => false, 'xml' => '', 'sku' => '', 'error' => 'El producto no existe.'];
        }
        $config = self::config();
        $meta = self::meta($id);
        $sku = self::sellerSku($product);
        if ('' === $sku) {
            return ['ok' => false, 'xml' => '', 'sku' => '', 'error' => 'Sin SKU.'];
        }
        if (self::length($sku) < self::MIN_VARIATION) {
            return ['ok' => false, 'xml' => '', 'sku' => $sku, 'error' => 'El SKU de Homecenter «' . $sku . '» es muy corto: Seller Center pide al menos ' . self::MIN_VARIATION . ' caracteres.'];
        }

        if ('deactivate' === $action) {
            $xml = self::xmlTag('SellerSku', $sku);
            $xml .= '<BusinessUnits><BusinessUnit>';
            $xml .= self::xmlTag('OperatorCode', $config['operator_code']);
            $xml .= self::xmlTag('Status', 'inactive');
            $xml .= '</BusinessUnit></BusinessUnits>';

            return ['ok' => true, 'xml' => '<Product>' . $xml . '</Product>', 'sku' => $sku, 'error' => ''];
        }

        $parent_id = self::parentId($id);
        $parent = $parent_id ? wc_get_product($parent_id) : null;
        $parent_meta = $parent_id ? self::meta($parent_id) : $meta;

        $category = self::categoryFor($id, $meta, $config)['id'];
        if ('' === (string) $category) {
            return ['ok' => false, 'xml' => '', 'sku' => $sku, 'error' => 'Falta la categoría de Homecenter (PrimaryCategory): ponla en el producto, en Categorías equivalentes o como categoría por defecto.'];
        }
        $brand_info = self::brandFor($product, $meta);
        if ('none' === $brand_info['source']) {
            return ['ok' => false, 'xml' => '', 'sku' => $sku, 'error' => 'Falta la marca (Brand).'];
        }
        // Seller Center rechaza marcas que no estén en su base de datos (y no se pueden crear por API).
        if (null === $brand_info['brand']) {
            return ['ok' => false, 'xml' => '', 'sku' => $sku, 'error' => 'La marca «' . $brand_info['candidate'] . '» no existe en Homecenter. Elige una marca del catálogo (caja Homecenter del producto o marca por defecto) o solicítala en Seller Center → Mi cuenta → Mi perfil → Marcas.'];
        }
        $brand = $brand_info['brand'];

        $tax = '' !== (string) $meta['tax'] ? $meta['tax'] : $config['default_tax'];
        $condition = '' !== (string) $meta['condition'] ? $meta['condition'] : $config['default_condition'];
        // Las variaciones van con el nombre del producto padre: WooCommerce les
        // agrega la talla («… - 28») y Homecenter usa un nombre por familia; la
        // talla ya va en «Variation».
        $name = trim((string) ($parent ? $parent->get_name() : $product->get_name()));
        $description = trim((string) $product->get_description());
        if ('' === $description && $parent) {
            $description = trim((string) $parent->get_description());
        }
        if ('' === $description) {
            $description = trim((string) ($parent ? $parent->get_short_description() : $product->get_short_description()));
        }
        if ('' === $description) {
            $description = $name;
        }
        $description = wp_kses_post($description);
        if (function_exists('mb_substr')) {
            $description = mb_substr($description, 0, 25000);
        }

        $regular = (float) $product->get_regular_price('edit');
        if ($regular <= 0) {
            $regular = (float) $product->get_price('edit');
        }
        if ($regular <= 0) {
            return ['ok' => false, 'xml' => '', 'sku' => $sku, 'error' => 'El producto no tiene precio.'];
        }
        $sale = (float) $product->get_sale_price('edit');
        $price = self::price($regular, $tax, $config['price_mode']);
        $special = '';
        if ($sale > 0 && $sale < $regular) {
            $special = self::price(self::capDiscount($regular, $sale, (float) $config['max_discount']), $tax, $config['price_mode']);
        }
        $from = '';
        $to = '';
        if ('' !== $special) {
            $from_date = $product->get_date_on_sale_from('edit');
            $to_date = $product->get_date_on_sale_to('edit');
            $from = $from_date ? $from_date->date_i18n('Y-m-d H:i:s') : current_time('Y-m-d H:i:s');
            $to = $to_date ? $to_date->date_i18n('Y-m-d H:i:s') : gmdate('Y-m-d H:i:s', time() + YEAR_IN_SECONDS);
        }

        $stock = self::stockOf($product);
        if (null === $stock) {
            $stock = $product->is_in_stock() ? (int) $config['fallback_stock'] : 0;
        }
        // En una variación manda el estado del producto padre.
        $woo_status = $parent ? get_post_status($parent_id) : get_post_status($id);
        $status = 'publish' === $woo_status && 'active' === $meta['status'] ? 'active' : 'inactive';

        $xml = self::xmlTag('SellerSku', $sku);
        if ($parent) {
            $xml .= self::xmlTag('ParentSku', self::groupParentSku($parent_id));
        }
        $xml .= self::xmlTag('Name', $name);
        $xml .= self::xmlTag('PrimaryCategory', $category);
        $xml .= self::xmlTag('Description', $description, true);
        $xml .= self::xmlTag('Brand', $brand);

        $gtin = trim((string) $meta['gtin']);
        if ('' === $gtin) {
            $gtin = (string) $product->get_sku('edit');
        }
        if (preg_match('/^\d{8,14}$/', $gtin)) {
            $xml .= self::xmlTag('ProductId', $gtin);
        }

        // Variación: atributos que generan la variante, con el nombre que espera Homecenter.
        if ($parent) {
            $map = self::pairs($parent_meta['variation_map']);
            foreach ($product->get_attributes() as $slug => $value) {
                $slug = (string) $slug;
                if (!isset($map[$slug])) {
                    continue;
                }
                $label = $value;
                $term = get_term_by('slug', $value, $slug);
                if ($term && !is_wp_error($term)) {
                    $label = $term->name;
                }
                if (self::length(trim((string) $label)) < self::MIN_VARIATION) {
                    return ['ok' => false, 'xml' => '', 'sku' => $sku, 'error' => 'El atributo «' . $map[$slug] . '» = «' . $label . '» es muy corto: Homecenter pide al menos ' . self::MIN_VARIATION . ' caracteres. Quita «' . $slug . '» del mapeo de variaciones o usa un valor más largo.'];
                }
                $xml .= self::xmlTag($map[$slug], $label);
            }
            $variation_name = self::variationName($product);
            if (self::length($variation_name) < self::MIN_VARIATION) {
                return ['ok' => false, 'xml' => '', 'sku' => $sku, 'error' => 'La variación «' . $variation_name . '» es muy corta: Homecenter pide al menos ' . self::MIN_VARIATION . ' caracteres.'];
            }
            $xml .= self::xmlTag('Variation', $variation_name);
        } else {
            // Seller Center exige «Variation» también en productos simples.
            $variation_name = trim((string) $config['default_variation']);
            if (self::length($variation_name) < self::MIN_VARIATION) {
                return ['ok' => false, 'xml' => '', 'sku' => $sku, 'error' => 'El valor de «Variación (productos simples)» de la pestaña Conexión debe tener al menos ' . self::MIN_VARIATION . ' caracteres.'];
            }
            $xml .= self::xmlTag('Variation', $variation_name);
        }

        $xml .= '<BusinessUnits><BusinessUnit>';
        $xml .= self::xmlTag('OperatorCode', $config['operator_code']);
        $xml .= self::xmlTag('Price', $price);
        if ('' !== $special) {
            $xml .= self::xmlTag('SpecialPrice', $special);
            $xml .= self::xmlTag('SpecialFromDate', $from);
            $xml .= self::xmlTag('SpecialToDate', $to);
        }
        $xml .= self::xmlTag('Stock', (int) max(0, $stock));
        $xml .= self::xmlTag('Status', $status);
        $xml .= '</BusinessUnit></BusinessUnits>';

        $xml .= '<ProductData>';
        $xml .= self::xmlTag('ConditionType', $condition);
        $xml .= self::xmlTag('PackageHeight', $product->get_height('edit') ? $product->get_height('edit') : $config['package_height']);
        $xml .= self::xmlTag('PackageWidth', $product->get_width('edit') ? $product->get_width('edit') : $config['package_width']);
        $xml .= self::xmlTag('PackageLength', $product->get_length('edit') ? $product->get_length('edit') : $config['package_length']);
        $xml .= self::xmlTag('PackageWeight', $product->get_weight('edit') ? $product->get_weight('edit') : $config['package_weight']);
        $xml .= self::xmlTag('TaxPercentage', $tax);

        $attributes = self::pairs($parent_meta['attributes']);
        foreach (self::pairs($meta['attributes']) as $key => $value) {
            $attributes[$key] = $value;
        }
        foreach ($attributes as $key => $value) {
            $xml .= self::xmlTag($key, $value);
        }
        $xml .= '</ProductData>';

        return ['ok' => true, 'xml' => '<Product>' . $xml . '</Product>', 'sku' => $sku, 'error' => ''];
    }

    /**
     * XML de lote para ProductCreate/ProductUpdate/ProductRemove.
     *
     * @return array{ok:bool,xml:string,ids:int[],skus:string[],errors:array}
     */
    public static function batchXml($actions)
    {
        $parts = [];
        $ids = [];
        $skus = [];
        $errors = [];
        foreach ((array) $actions as $id => $action) {
            $payload = self::payload($id, $action);
            if (!$payload['ok']) {
                $errors[$id] = $payload['error'];
                continue;
            }
            $parts[] = $payload['xml'];
            $ids[] = (int) $id;
            $skus[] = $payload['sku'];
        }

        // ParentSku no se puede cambiar después de crear: si la variación principal
        // de una familia no pasó la validación, sus hermanas nuevas esperan; si no,
        // Homecenter las crearía como otra familia (una por cada envío).
        foreach ($ids as $i => $id) {
            if (!isset($actions[$id]) || 'create' !== $actions[$id]) {
                continue;
            }
            $parent_id = self::parentId($id);
            $main = $parent_id ? self::parentVariationId($parent_id) : 0;
            if ($main && $main !== (int) $id && isset($errors[$main]) && !self::isPublished($main)) {
                $errors[$id] = 'Espera a la variación principal (ID ' . $main . '), que no pasó la validación: ' . $errors[$main];
                unset($parts[$i], $ids[$i], $skus[$i]);
            }
        }
        $parts = array_values($parts);
        $ids = array_values($ids);
        $skus = array_values($skus);

        return [
            'ok' => !empty($parts),
            'xml' => '<?xml version="1.0" encoding="UTF-8" ?>' . "\n<Request>\n" . implode("\n", $parts) . "\n</Request>",
            'ids' => $ids,
            'skus' => $skus,
            'errors' => $errors,
        ];
    }

    /**
     * Adjuntos de imagen del producto (destacada + galería). Para variaciones usa
     * los del padre si la variación no tiene imagen propia, más la galería del padre.
     *
     * @return int[]
     */
    public static function imageIds($id)
    {
        $product = wc_get_product($id);
        if (!$product) {
            return [];
        }
        $ids = [];
        if ($product->get_image_id()) {
            $ids[] = (int) $product->get_image_id();
        }
        foreach ($product->get_gallery_image_ids() as $gallery_id) {
            $ids[] = (int) $gallery_id;
        }
        if ($product->is_type('variation')) {
            $parent = wc_get_product($product->get_parent_id());
            if ($parent) {
                if (!$ids && $parent->get_image_id()) {
                    $ids[] = (int) $parent->get_image_id();
                }
                foreach ($parent->get_gallery_image_ids() as $gallery_id) {
                    $ids[] = (int) $gallery_id;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Imágenes del producto (máx. 8, JPG/PNG). Para variaciones usa las del padre.
     *
     * @return string[]
     */
    public static function imageUrls($id)
    {
        $ids = self::imageIds($id);

        $proxy = !empty(self::config()['image_proxy']);
        $urls = [];
        foreach (array_unique($ids) as $attachment_id) {
            $mime = (string) get_post_mime_type($attachment_id);
            // Con el endpoint del plugin, WebP/GIF se convierten a JPG; sin él, solo JPG/PNG.
            $allowed = $proxy ? 0 === strpos($mime, 'image/') : in_array($mime, ['image/jpeg', 'image/png'], true);
            if (!$allowed) {
                continue;
            }
            $url = $proxy ? HCS_HOOK_IMAGES::url($attachment_id, self::sellerSku($id)) : wp_get_attachment_image_url($attachment_id, 'full');
            if ($url) {
                $urls[] = $url;
            }
            if (count($urls) >= 8) {
                break;
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * Huella de las imágenes actuales: evita reenviar un feed de imágenes si no
     * cambiaron. Seller Center limita los feeds y cada reenvío cuenta.
     */
    public static function imagesHash($id)
    {
        $urls = self::imageUrls($id);

        return $urls ? md5(implode('|', $urls)) : '';
    }

    /**
     * ¿Hay imágenes nuevas o modificadas desde el último envío aceptado?
     */
    public static function needsImages($id)
    {
        $hash = self::imagesHash($id);
        if ('' === $hash) {
            return false;
        }
        $own = self::read($id);

        return $hash !== (string) $own['images_hash'];
    }

    /**
     * XML de lote para la acción Image.
     *
     * @return array{ok:bool,xml:string,ids:int[],skus:string[],errors:array}
     */
    public static function imagesXml($ids)
    {
        $parts = [];
        $out_ids = [];
        $skus = [];
        foreach ((array) $ids as $id) {
            $product = wc_get_product($id);
            if (!$product) {
                continue;
            }
            $urls = self::imageUrls($id);
            if (!$urls) {
                continue;
            }
            $sku = self::sellerSku($product);
            $xml = self::xmlTag('SellerSku', $sku) . '<Images>';
            foreach ($urls as $url) {
                $xml .= self::xmlTag('Image', $url);
            }
            $xml .= '</Images>';
            $parts[] = '<ProductImage>' . $xml . '</ProductImage>';
            $out_ids[] = (int) $id;
            $skus[] = $sku;
        }

        return [
            'ok' => !empty($parts),
            'xml' => '<?xml version="1.0" encoding="UTF-8" ?>' . "\n<Request>\n" . implode("\n", $parts) . "\n</Request>",
            'ids' => $out_ids,
            'skus' => $skus,
            'errors' => [],
        ];
    }

    /**
     * Guarda en el producto el estado que devuelve GetProducts.
     */
    public static function applyRemote($id, $node)
    {
        if (!is_array($node)) {
            return;
        }
        $unit = $node['BusinessUnits']['BusinessUnit'] ?? [];
        if (isset($unit[0])) {
            $unit = $unit[0];
        }
        if (!is_array($unit)) {
            $unit = [];
        }
        $status = (string) ($unit['Status'] ?? '');
        // La API documenta el campo como isPublished, pero el XML de ejemplo usa IsPublished.
        $is_published = $unit['IsPublished'] ?? ($unit['isPublished'] ?? '');
        $published = !empty($is_published) || 'active' === $status;
        $patch = [
            'remote_price' => (string) ($unit['Price'] ?? ''),
            'remote_stock' => (string) ($unit['Stock'] ?? ''),
            'remote_qc' => is_string($node['QCStatus'] ?? null) ? $node['QCStatus'] : '',
            'remote_published' => $published ? 1 : 0,
            'remote_status' => 'active' === $status ? 'published' : 'inactive',
            'last_sync' => current_time('mysql'),
            'last_error' => '',
        ];
        // Homecenter no tiene imágenes del producto: se olvida la huella para que la
        // próxima sincronización las vuelva a enviar.
        if (empty($node['MainImage']) && empty($node['Images'])) {
            $patch['images_hash'] = '';
        }
        self::patchHcs($id, $patch);
    }

    /**
     * Escribe solo claves de estado (o cualquier clave válida) sin tocar el resto.
     */
    public static function patchHcs($id, $data)
    {
        foreach ((array) $data as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                update_post_meta($id, HCS_META . $key, is_bool($value) ? (int) $value : $value);
            }
        }
        self::refreshParent($id);
    }

    /**
     * Recalcula en el padre variable el estado agregado de sus variaciones.
     *
     * La tabla y los filtros leen el meta del producto padre; sin esto un
     * producto variable nunca aparecería como publicado, en cola o con error.
     */
    public static function refreshParent($id)
    {
        $parent_id = self::parentId($id);
        if (!$parent_id) {
            return;
        }
        $parent = wc_get_product($parent_id);
        if (!$parent || !$parent->is_type('variable')) {
            return;
        }
        $summary = self::summary($parent_id);
        $last_sync = '';
        $last_error = '';
        foreach ($parent->get_children() as $child_id) {
            $child = self::read($child_id);
            if ('' !== $child['last_sync'] && $child['last_sync'] > $last_sync) {
                $last_sync = $child['last_sync'];
            }
            if ('' !== $child['last_error']) {
                $last_error = $child['last_error'];
            }
        }
        update_post_meta($parent_id, HCS_META . 'remote_status', $summary['status']);
        update_post_meta($parent_id, HCS_META . 'remote_published', $summary['published'] ? 1 : 0);
        update_post_meta($parent_id, HCS_META . 'last_sync', $last_sync);
        update_post_meta($parent_id, HCS_META . 'last_error', $last_error);
    }

    /**
     * Resumen de estado de un producto (para el padre variable, de sus variaciones).
     *
     * @return array{status:string,label:string,total:int,published:int}
     */
    public static function summary($id)
    {
        $product = wc_get_product($id);
        $ids = $product && $product->is_type('variable') ? $product->get_children() : [$id];
        $statuses = [];
        $published = 0;
        foreach ($ids as $child_id) {
            $meta = self::read($child_id);
            $statuses[] = $meta['remote_status'];
            if (!empty($meta['remote_published'])) {
                $published++;
            }
        }
        if (!$ids) {
            $status = '';
        } elseif (in_array('error', $statuses, true)) {
            $status = 'error';
        } elseif (in_array('feed_pending', $statuses, true)) {
            $status = 'feed_pending';
        } elseif (in_array('queued', $statuses, true)) {
            $status = 'queued';
        } elseif (count(array_unique($statuses)) > 1) {
            $status = 'partial';
        } elseif ('published' === $statuses[0]) {
            $status = 'published';
        } elseif ('inactive' === $statuses[0]) {
            $status = 'inactive';
        } else {
            $status = '';
        }

        return [
            'status' => $status,
            'label' => self::STATUS_LABELS[$status] ?? $status,
            'total' => count($ids),
            'published' => $published,
        ];
    }

    /**
     * Filtros normalizados de la tabla de productos.
     */
    public static function filters($source)
    {
        $source = (array) $source;
        $hc = sanitize_key($source['hc'] ?? '');
        if (!in_array($hc, ['enabled', 'disabled', 'queued', 'published', 'not_published', 'error'], true)) {
            $hc = '';
        }
        $type = sanitize_key($source['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {
            $type = '';
        }
        $per_page = absint($source['per_page'] ?? 50);

        return [
            's' => sanitize_text_field(wp_unslash($source['s'] ?? '')),
            'type' => $type,
            'hc' => $hc,
            'per_page' => in_array($per_page, self::PER_PAGE, true) ? $per_page : 50,
            'paged' => max(1, absint($source['paged'] ?? 1)),
            // Lista de SKU cargada por CSV (HCS_SKU_LIST): solo esos productos.
            'csv' => !empty($source['csv']) && HCS_SKU_LIST::get() ? '1' : '',
        ];
    }

    private static function metaQuery($hc)
    {
        $key = HCS_META;
        switch ($hc) {
            case 'enabled':
                return [['key' => $key . 'enabled', 'value' => '1']];
            case 'disabled':
                return [
                    'relation' => 'OR',
                    ['key' => $key . 'enabled', 'value' => '0'],
                    ['key' => $key . 'enabled', 'compare' => 'NOT EXISTS'],
                ];
            case 'published':
                return [['key' => $key . 'remote_status', 'value' => ['published', 'inactive'], 'compare' => 'IN']];
            case 'queued':
                return [['key' => $key . 'remote_status', 'value' => ['queued', 'feed_pending'], 'compare' => 'IN']];
            case 'error':
                return [['key' => $key . 'remote_status', 'value' => 'error']];
            case 'not_published':
                return [
                    'relation' => 'OR',
                    ['key' => $key . 'remote_status', 'compare' => 'NOT EXISTS'],
                    ['key' => $key . 'remote_status', 'value' => ''],
                ];
        }

        return [];
    }

    private static function queryArgs($f)
    {
        $args = [
            'post_type' => 'product',
            'post_status' => self::STATUSES,
            'orderby' => 'title',
            'order' => 'ASC',
            'tax_query' => [
                'relation' => 'AND',
                [
                    'taxonomy' => 'product_type',
                    'field' => 'slug',
                    'terms' => $f['type'] ? [$f['type']] : self::TYPES,
                ],
            ],
        ];
        $meta_query = self::metaQuery($f['hc']);
        if ($meta_query) {
            $args['meta_query'] = $meta_query;
        }
        if (!empty($f['csv'])) {
            $list = HCS_SKU_LIST::get();
            $in = $list ? array_map('intval', array_keys($list['parents'])) : [];
            $args['post__in'] = $in ? $in : [0];
        }
        if ('' !== $f['s']) {
            $data_store = WC_Data_Store::load('product');
            $ids = $data_store->search_products($f['s'], '', true, true);
            $parents = [];
            foreach ($ids as $id) {
                $parent = wp_get_post_parent_id($id);
                $parents[] = $parent ? $parent : $id;
            }
            $parents = $parents ? array_values(array_unique(array_map('absint', $parents))) : [0];
            $args['post__in'] = isset($args['post__in']) ? (array_intersect($args['post__in'], $parents) ?: [0]) : $parents;
        }

        return $args;
    }

    /**
     * @return array{total:int,pages:int,items:array}
     */
    public static function page($f)
    {
        // Con lista CSV se muestran todos en una página (quedan todos marcados).
        $query = new WP_Query(array_merge(self::queryArgs($f), [
            'posts_per_page' => !empty($f['csv']) ? 1000 : $f['per_page'],
            'paged' => !empty($f['csv']) ? 1 : $f['paged'],
        ]));
        $items = [];
        foreach ($query->posts as $post) {
            $product = wc_get_product($post);
            if ($product) {
                $items[] = self::row($product);
            }
        }

        return [
            'total' => (int) $query->found_posts,
            'pages' => (int) $query->max_num_pages,
            'items' => $items,
        ];
    }

    public static function row($product)
    {
        $id = $product->get_id();
        $meta = self::meta($id);
        $summary = self::summary($id);

        return [
            'id' => $id,
            'type' => $product->get_type(),
            'name' => $product->get_name(),
            'sku' => $product->get_sku('edit'),
            'seller_sku' => self::sellerSku($product),
            'image' => wp_get_attachment_image_url($product->get_image_id(), 'thumbnail'),
            'price' => wp_strip_all_tags($product->get_price_html()),
            'stock' => $product->get_stock_quantity(),
            'stock_status' => $product->get_stock_status(),
            'woo_status' => get_post_status($id),
            'enabled' => $meta['enabled'],
            'status' => $summary['status'],
            'status_label' => $summary['label'],
            'variations' => $summary['total'],
            'published' => $summary['published'],
            'last_sync' => $meta['last_sync'],
            'last_error' => $meta['last_error'],
            'edit' => get_edit_post_link($id, 'raw'),
        ];
    }

    /**
     * Todos los IDs que cumplen los filtros (para acciones masivas).
     *
     * @return int[]
     */
    public static function idsByFilters($f)
    {
        $ids = array_map('intval', get_posts(array_merge(self::queryArgs($f), [
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
        ])));

        // Con lista CSV: solo las variaciones del CSV (o el producto completo).
        return !empty($f['csv']) ? HCS_SKU_LIST::selection($ids) : $ids;
    }
}
