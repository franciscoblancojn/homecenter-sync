<?php

/**
 * Selects con buscador para el catálogo de Homecenter: categorías (hoja) y marcas.
 *
 * Dibujan un campo oculto con el valor que se guarda (ID de categoría o nombre de
 * marca) y un buscador. Cada catálogo se imprime una sola vez por página como JSON
 * (#hcs-combo-data-category / #hcs-combo-data-brand) y lo usan todos los selects de
 * ese tipo; la búsqueda la hace src/js/admin.js (bloque «Select con buscador»).
 */

/**
 * @param string $name  Nombre del campo del formulario (p. ej. hcs[category]).
 * @param string $value ID guardado ('' = sin categoría propia).
 * @param array  $args  id, placeholder (texto cuando está vacío), class.
 */
function HCS_category_select($name, $value, $args = [])
{
    $paths = HCS_category_paths();
    $value = trim((string) $value);
    $label = '' === $value ? '' : (isset($paths[$value]) ? $value . ' — ' . $paths[$value] : $value);
    HCS_combo_select('category', $name, $value, $label, array_merge(['placeholder' => 'Buscar categoría…'], $args));
}

/**
 * @param string $name  Nombre del campo del formulario (p. ej. hcs[brand]).
 * @param string $value Marca guardada ('' = la que corresponda por orden).
 * @param array  $args  id, placeholder, class.
 */
function HCS_brand_select($name, $value, $args = [])
{
    $value = trim((string) $value);
    HCS_combo_select('brand', $name, $value, $value, array_merge(['placeholder' => 'Buscar marca…'], $args));
}

/**
 * Select con buscador genérico. $source: category | brand.
 */
function HCS_combo_select($source, $name, $value, $label, $args = [])
{
    static $printed = [];

    $args = array_merge(['id' => '', 'placeholder' => 'Buscar…', 'class' => ''], $args);
    if (empty($printed[$source])) {
        $printed[$source] = true;
        $data = [];
        if ('brand' === $source) {
            foreach (HCS_CATALOG::brands() as $brand) {
                $data[] = [(string) $brand, (string) $brand];
            }
        } else {
            foreach (HCS_category_paths() as $id => $path) {
                $data[] = [(string) $id, (string) $path];
            }
        }
        echo '<script type="application/json" id="hcs-combo-data-' . esc_attr($source) . '">' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    }
    $noun = 'brand' === $source ? 'marca' : 'categoría';
    ?>
    <div class="hcs-combo <?= esc_attr($args['class']) ?>" data-hcs-combo data-source="<?= esc_attr($source) ?>">
        <input type="hidden" class="hcs-combo-value" name="<?= esc_attr($name) ?>" value="<?= esc_attr($value) ?>">
        <div class="hcs-combo-field">
            <input type="text" class="hcs-combo-input" <?= '' !== $args['id'] ? 'id="' . esc_attr($args['id']) . '"' : '' ?>
                value="<?= esc_attr($label) ?>" placeholder="<?= esc_attr($args['placeholder']) ?>"
                autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false">
            <button type="button" class="hcs-combo-clear" aria-label="Quitar <?= esc_attr($noun) ?>" title="Quitar <?= esc_attr($noun) ?>" <?= '' === $value ? 'hidden' : '' ?>>×</button>
        </div>
        <ul class="hcs-combo-list" role="listbox" hidden></ul>
    </div>
    <?php
}

/**
 * ID => ruta de las categorías hoja del catálogo descargado.
 *
 * @return array<string,string>
 */
function HCS_category_paths()
{
    static $paths = null;
    if (null === $paths) {
        $paths = [];
        foreach (HCS_CATALOG::categories() as $category) {
            $paths[(string) $category['id']] = (string) $category['path'];
        }
    }

    return $paths;
}
