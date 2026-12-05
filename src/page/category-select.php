<?php

/**
 * Select con buscador para categorías de Homecenter (categorías hoja del catálogo).
 *
 * Dibuja un campo oculto con el ID (lo que se guarda) y un buscador. El catálogo se
 * imprime una sola vez por página como JSON (#hcs-category-data) y lo usan todos
 * los selectores; la búsqueda la hace src/js/admin.js (bloque «Select de categorías»).
 *
 * @param string $name        Nombre del campo del formulario (p. ej. hcs[category]).
 * @param string $value       ID guardado ('' = sin categoría propia).
 * @param array  $args        id, placeholder (texto cuando está vacío), class.
 */
function HCS_category_select($name, $value, $args = [])
{
    static $printed = false;

    $args = array_merge(['id' => '', 'placeholder' => 'Buscar categoría…', 'class' => ''], $args);
    $value = trim((string) $value);
    $label = '';
    $paths = HCS_category_paths();
    if ('' !== $value) {
        $label = isset($paths[$value]) ? $value . ' — ' . $paths[$value] : $value;
    }

    if (!$printed) {
        $printed = true;
        $data = [];
        foreach ($paths as $id => $path) {
            $data[] = [(string) $id, (string) $path];
        }
        echo '<script type="application/json" id="hcs-category-data">' . wp_json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
    }
    ?>
    <div class="hcs-combo <?= esc_attr($args['class']) ?>" data-hcs-combo>
        <input type="hidden" class="hcs-combo-value" name="<?= esc_attr($name) ?>" value="<?= esc_attr($value) ?>">
        <div class="hcs-combo-field">
            <input type="text" class="hcs-combo-input" <?= '' !== $args['id'] ? 'id="' . esc_attr($args['id']) . '"' : '' ?>
                value="<?= esc_attr($label) ?>" placeholder="<?= esc_attr($args['placeholder']) ?>"
                autocomplete="off" spellcheck="false" role="combobox" aria-autocomplete="list" aria-expanded="false">
            <button type="button" class="hcs-combo-clear" aria-label="Quitar categoría" title="Quitar categoría" <?= '' === $value ? 'hidden' : '' ?>>×</button>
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
