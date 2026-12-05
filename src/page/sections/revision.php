<?php

$review = new HCS_USE_DATA_REVIEW();
$review_info = $review->info();
$review_token = get_transient('hcs_review_token_' . get_current_user_id());
if ($review_token) {
    delete_transient('hcs_review_token_' . get_current_user_id());
}
$review_base = rest_url(HCS_API_REVIEW::NS . '/review');
$review_date = function ($ts) {
    return $ts ? wp_date('Y-m-d H:i', $ts) : '—';
};

?>
<p class="description">
    Un token de revisión da acceso temporal a la API <code><?= esc_html($review_base) ?>/…</code> para que soporte técnico
    diagnostique la integración sin entrar al admin. Solo hay un token a la vez: generar uno nuevo invalida el anterior.
    La API Key de Seller Center nunca se expone. Revócalo cuando termine la revisión.
</p>

<?php if ($review_token) : ?>
    <div class="notice notice-warning inline">
        <p><strong>Copia el token ahora</strong>: no se vuelve a mostrar.</p>
        <p><input type="text" class="large-text code" readonly value="<?= esc_attr($review_token) ?>" onclick="this.select()"></p>
    </div>
<?php endif; ?>

<table class="form-table">
    <tr>
        <th>Estado</th>
        <td>
            <?php if ($review_info['active']) : ?>
                <strong>Activo</strong> — <?= esc_html(HCS_USE_DATA_REVIEW::SCOPES[$review_info['scope']] ?? $review_info['scope']) ?><br>
                Creado: <?= esc_html($review_date($review_info['created'])) ?> · Vence: <?= esc_html($review_date($review_info['expires'])) ?><br>
                Último uso: <?= esc_html($review_date($review_info['last_used'])) ?> · Usos: <?= (int) $review_info['uses'] ?>
            <?php elseif ($review_info['expires']) : ?>
                Vencido el <?= esc_html($review_date($review_info['expires'])) ?>.
            <?php else : ?>
                Sin token.
            <?php endif; ?>
        </td>
    </tr>
</table>

<form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>">
    <input type="hidden" name="action" value="<?= esc_attr(HCS_API_SETTINGS::ACTION_REVIEW) ?>">
    <?php wp_nonce_field(HCS_API_SETTINGS::ACTION_REVIEW); ?>
    <table class="form-table">
        <tr>
            <th><label for="hcs-review-scope">Alcance</label></th>
            <td>
                <select id="hcs-review-scope" name="hcs_scope">
                    <?php foreach (HCS_USE_DATA_REVIEW::SCOPES as $value => $label) : ?>
                        <option value="<?= esc_attr($value) ?>"><?= esc_html($label) ?></option>
                    <?php endforeach; ?>
                </select>
                <p class="description">«Lectura y pruebas» permite además enviar feeds de imágenes de prueba, consultar feeds y procesar la cola (respetando el intervalo entre feeds).</p>
            </td>
        </tr>
        <tr>
            <th><label for="hcs-review-hours">Duración</label></th>
            <td>
                <select id="hcs-review-hours" name="hcs_hours">
                    <?php foreach (HCS_USE_DATA_REVIEW::HOURS as $value => $label) : ?>
                        <option value="<?= (int) $value ?>"><?= esc_html($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
    </table>
    <p>
        <button type="submit" name="hcs_do" value="generate" class="button button-primary">Generar token</button>
        <?php if ($review_info['active']) : ?>
            <button type="submit" name="hcs_do" value="revoke" class="button">Revocar token</button>
        <?php endif; ?>
    </p>
</form>

<h3>Uso</h3>
<pre class="hcs-feed-pre">curl -H "X-HCS-Token: &lt;token&gt;" <?= esc_html($review_base) ?>/status</pre>
<table class="wp-list-table widefat fixed striped">
    <thead><tr><th style="width:30%">Ruta</th><th>Qué hace</th></tr></thead>
    <tbody>
        <tr><td><code>GET /status</code></td><td>Versión, ajustes (sin API Key), cola, feeds pendientes y próximo cron.</td></tr>
        <tr><td><code>GET /feeds?limit=10</code></td><td>Últimos feeds con lo enviado y lo recibido.</td></tr>
        <tr><td><code>GET /log?type=&amp;limit=50</code></td><td>Registro del plugin (filtrable por tipo).</td></tr>
        <tr><td><code>GET /product/&lt;id&gt;</code></td><td>Metadatos, SKU, stock, imágenes (tipo y tamaño) y XML que se enviaría.</td></tr>
        <tr><td><code>GET /image-hits?limit=50</code></td><td>Cada descarga de imágenes del plugin (quién, cuándo, qué URL), incluso las simultáneas.</td></tr>
        <tr><td><code>GET /categories?q=&amp;live=1</code></td><td>Busca categorías: las descargadas (hoja) o, con <code>live=1</code>, el árbol completo de Seller Center en el momento (lectura).</td></tr>
        <tr><td><code>GET /brands?q=&amp;live=1</code></td><td>Busca marcas: las descargadas o, con <code>live=1</code>, GetBrands en el momento con su ID (lectura).</td></tr>
        <tr><td><code>GET /maps</code></td><td>Categorías y marcas de WooCommerce con su equivalente de Homecenter.</td></tr>
        <tr><td><code>POST /maps</code></td><td>Pruebas: asigna equivalencias solo donde no hay ninguna <code>{"categories":{"term_id":"ID"},"brands":{"term_id":"Marca"}}</code>. Es un dry-run salvo que se envíe <code>"apply":true</code>; nunca reemplaza ni borra.</td></tr>
        <tr><td><code>GET /remote?skus=A,B</code></td><td>GetProducts + GetQcStatus en Homecenter.</td></tr>
        <tr><td><code>POST /images</code></td><td>Pruebas: feed de imágenes <code>{"ids":[…]}</code> u opcional <code>"urls":[…]</code>.</td></tr>
        <tr><td><code>POST /poll</code> · <code>POST /process</code></td><td>Pruebas: consultar feeds pendientes · procesar la cola.</td></tr>
    </tbody>
</table>
