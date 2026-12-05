<?php

$map_store = new HCS_USE_DATA_CATEGORY_MAP();
$map = $map_store->all();
$hc_paths = [];
foreach (HCS_CATALOG::categories() as $category) {
    $hc_paths[(string) $category['id']] = (string) $category['path'];
}
$terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'orderby' => 'name']);
$terms = is_wp_error($terms) ? [] : $terms;

// Árbol en orden: cada categoría seguida de sus hijas.
$children = [];
foreach ($terms as $term) {
    $children[(int) $term->parent][] = $term;
}
$rows = [];
$walk = function ($parent, $depth) use (&$walk, &$rows, $children) {
    foreach ($children[$parent] ?? [] as $term) {
        $rows[] = [$term, $depth];
        $walk((int) $term->term_id, $depth + 1);
    }
};
$walk(0, 0);

$hc_label = function ($id) use ($hc_paths) {
    return isset($hc_paths[$id]) ? $id . ' — ' . $hc_paths[$id] : $id;
};

?>
<p class="description">
    Asigna a cada categoría de WooCommerce su categoría equivalente en Homecenter. Al crear o actualizar un producto, la categoría de Homecenter se elige en este orden:
</p>
<ol class="hcs-muted">
    <li>la del <strong>producto</strong> (caja Homecenter del producto; las variaciones usan la del producto padre);</li>
    <li>la <strong>equivalente</strong> de su categoría de WooCommerce (esta pestaña). Si el producto tiene varias, gana la más específica; si su categoría no tiene equivalente, se usa la de la categoría madre más cercana;</li>
    <li>la <strong>categoría por defecto</strong> (abajo).</li>
</ol>

<?php if (!$hc_paths) : ?>
    <p class="hcs-error">Primero descarga el catálogo en Conexión → «Actualizar marcas y categorías» para poder elegir de la lista.</p>
<?php endif; ?>

<form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>" class="hcs-form">
    <input type="hidden" name="action" value="<?= esc_attr(HCS_API_SETTINGS::ACTION_MAP) ?>">
    <?php wp_nonce_field(HCS_API_SETTINGS::ACTION_MAP); ?>

    <table class="form-table">
        <tr>
            <th scope="row"><label for="hcs-default-category">Categoría por defecto</label><?= HCS_tip("Se usa en los productos que no tienen categoría propia ni equivalente.\nBusca por nombre, ruta o ID (sin importar tildes; varias palabras en cualquier orden) y elige de la lista: se guarda el ID de una categoría hoja (la última del árbol).") ?></th>
            <td>
                <?php HCS_category_select('hcs_default_category', $config['default_category'], ['id' => 'hcs-default-category', 'class' => 'hcs-combo-regular']); ?>
                <?php if ('' === (string) $config['default_category']) : ?>
                    <p class="hcs-error">Sin categoría por defecto: los productos sin categoría propia ni equivalente no se podrán enviar.</p>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <h3>Categorías de WooCommerce</h3>

    <p>
        <input type="search" id="hcs-map-filter" class="regular-text" placeholder="Filtrar categorías de WooCommerce…">
        <span class="hcs-muted">Con equivalente: <strong><?= count($map) ?></strong> de <?= count($rows) ?>.</span>
    </p>

    <table class="wp-list-table widefat fixed striped hcs-map-table">
        <thead>
            <tr>
                <th>Categoría de WooCommerce</th>
                <th style="width:90px">Productos</th>
                <th>Categoría de Homecenter<?= HCS_tip("Busca por nombre, ruta o ID (sin importar tildes; varias palabras en cualquier orden) y elige de la lista (solo categorías hoja del catálogo descargado).\nVacío = usa la de la categoría madre o, si ninguna tiene, la categoría por defecto.") ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows) : ?>
                <tr><td colspan="3">No hay categorías de producto en WooCommerce.</td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $row) :
                list($term, $depth) = $row;
                $term_id = (int) $term->term_id;
                $own = $map[$term_id] ?? '';
                $inherited = $term->parent ? $map_store->forTerm((int) $term->parent) : null;
                $placeholder = $inherited
                    ? 'Hereda: ' . $hc_label($inherited['id'])
                    : ('' !== (string) $config['default_category'] ? 'Por defecto: ' . $hc_label((string) $config['default_category']) : 'Sin categoría');
                ?>
                <tr data-name="<?= esc_attr(strtolower(remove_accents($term->name))) ?>">
                    <td style="padding-left:<?= 10 + 20 * (int) $depth ?>px">
                        <?= $depth ? '<span class="hcs-muted">— </span>' : '' ?><strong><?= esc_html($term->name) ?></strong>
                        <div class="hcs-muted"><?= esc_html($term->slug) ?></div>
                    </td>
                    <td><?= (int) $term->count ?></td>
                    <td>
                        <?php HCS_category_select('hcs_map[' . $term_id . ']', $own, ['placeholder' => $placeholder]); ?>
                        <?php if ('' !== $own && $hc_paths && !isset($hc_paths[$own])) : ?>
                            <div class="hcs-error">El ID <?= esc_html($own) ?> no está en el catálogo descargado (no es una categoría hoja o no está habilitada).</div>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php submit_button('Guardar categorías equivalentes'); ?>
</form>
