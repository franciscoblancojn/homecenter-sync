<?php

$brand_store = new HCS_USE_DATA_BRAND_MAP();
$brand_map = $brand_store->all();
$brand_taxonomy = HCS_USE_DATA_BRAND_MAP::taxonomy();
$hc_brands = HCS_CATALOG::brands();
$brand_terms = [];
if ('' !== $brand_taxonomy) {
    $brand_terms = get_terms(['taxonomy' => $brand_taxonomy, 'hide_empty' => false, 'orderby' => 'name']);
    $brand_terms = is_wp_error($brand_terms) ? [] : $brand_terms;
}
$default_brand = HCS_CATALOG::brandMatch((string) $config['default_brand']);

?>
<p class="description">
    Homecenter solo acepta marcas de su catálogo y <strong>no permite crearlas por API</strong> (una marca nueva se solicita en Seller Center → Mi cuenta → Mi perfil → Marcas y, cuando la aprueben, se actualiza el catálogo en Conexión). Al crear o actualizar un producto, la marca se elige en este orden:
</p>
<ol class="hcs-muted">
    <li>la del <strong>producto</strong> (caja Homecenter del producto; las variaciones usan la del producto padre);</li>
    <li>la <strong>equivalente</strong> de su marca de WooCommerce (esta pestaña);</li>
    <li>su <strong>marca de WooCommerce</strong>, si existe con el mismo nombre en Homecenter (sin importar mayúsculas ni tildes);</li>
    <li>la <strong>marca por defecto</strong> (abajo).</li>
</ol>

<?php if (!$hc_brands) : ?>
    <p class="hcs-error">Primero descarga el catálogo en Conexión → «Actualizar marcas y categorías» para poder elegir de la lista.</p>
<?php endif; ?>

<form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>" class="hcs-form">
    <input type="hidden" name="action" value="<?= esc_attr(HCS_API_SETTINGS::ACTION_BRAND_MAP) ?>">
    <?php wp_nonce_field(HCS_API_SETTINGS::ACTION_BRAND_MAP); ?>

    <table class="form-table">
        <tr>
            <th scope="row"><label for="hcs-default-brand">Marca por defecto</label><?= HCS_tip("Se usa en los productos sin marca propia, sin equivalente y cuya marca de WooCommerce no existe en Homecenter.\nDebe existir en el catálogo de marcas de Homecenter. Las marcas de tu cuenta están en Seller Center → Mi cuenta → Mi perfil → pestaña Marcas.") ?></th>
            <td>
                <?php HCS_brand_select('hcs_default_brand', $config['default_brand'], ['id' => 'hcs-default-brand', 'class' => 'hcs-combo-regular']); ?>
                <?php if (null === $default_brand) : ?>
                    <p class="hcs-error">La marca «<?= esc_html($config['default_brand']) ?>» no está en el catálogo de Homecenter: los productos que la usen no se enviarán. Elige una de la lista.</p>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <h3>Marcas de WooCommerce</h3>
    <?php if ('' === $brand_taxonomy) : ?>
        <p>No hay una taxonomía de marcas en WooCommerce (WooCommerce → Productos → Marcas). Los productos usan su marca propia o la marca por defecto.</p>
    <?php else : ?>
        <p>
            <input type="search" id="hcs-brand-filter" class="regular-text" placeholder="Filtrar marcas de WooCommerce…">
            <span class="hcs-muted">Con equivalente: <strong><?= count($brand_map) ?></strong> de <?= count($brand_terms) ?>.</span>
        </p>
        <table class="wp-list-table widefat fixed striped hcs-map-table hcs-brand-table">
            <thead>
                <tr>
                    <th>Marca de WooCommerce</th>
                    <th style="width:90px">Productos</th>
                    <th>Marca de Homecenter<?= HCS_tip("Busca y elige una marca del catálogo de Homecenter.\nVacío = la misma marca si existe con ese nombre en Homecenter; si no, la marca por defecto.") ?></th>
                    <th style="width:28%">Se envía</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$brand_terms) : ?>
                    <tr><td colspan="4">No hay marcas en WooCommerce.</td></tr>
                <?php endif; ?>
                <?php foreach ($brand_terms as $term) :
                    $term_id = (int) $term->term_id;
                    $own = $brand_map[$term_id] ?? '';
                    $own_match = '' !== $own ? HCS_CATALOG::brandMatch($own) : null;
                    $same = HCS_CATALOG::brandMatch($term->name);
                    if ('' !== $own && null !== $own_match) {
                        $sent = $own_match;
                        $how = 'equivalente';
                    } elseif (null !== $same && '' !== $same) {
                        $sent = $same;
                        $how = 'mismo nombre';
                    } else {
                        $sent = (string) $default_brand;
                        $how = 'por defecto: «' . $term->name . '» no existe en Homecenter';
                    }
                    $placeholder = null !== $same && '' !== $same ? 'Automática: ' . $same : 'Por defecto: ' . (string) $config['default_brand'];
                    ?>
                    <tr data-name="<?= esc_attr(strtolower(remove_accents($term->name))) ?>">
                        <td><strong><?= esc_html($term->name) ?></strong><div class="hcs-muted"><?= esc_html($term->slug) ?></div></td>
                        <td><?= (int) $term->count ?></td>
                        <td>
                            <?php HCS_brand_select('hcs_brand_map[' . $term_id . ']', $own, ['placeholder' => $placeholder]); ?>
                            <?php if ('' !== $own && null === $own_match && $hc_brands) : ?>
                                <div class="hcs-error">«<?= esc_html($own) ?>» no está en el catálogo de Homecenter.</div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <strong><?= esc_html('' !== $sent ? $sent : '—') ?></strong>
                            <div class="<?= 0 === strpos($how, 'por defecto') ? 'hcs-error' : 'hcs-muted' ?>"><?= esc_html($how) ?></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php submit_button('Guardar marcas'); ?>
</form>
