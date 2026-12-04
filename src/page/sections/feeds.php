<?php

$feeds_store = new HCS_USE_DATA_FEEDS();
$feeds = array_reverse($feeds_store->all(), true);
$pending = count($feeds_store->pending());

/*
 * Estado que se muestra: Seller Center da «Finished» aunque algún registro haya
 * fallado; en ese caso se muestra «Error» para que no parezca un envío correcto.
 */
$hcs_feed_state = function ($feed) {
    $status = (string) ($feed['status'] ?? '');
    $failed = (int) ($feed['failed'] ?? 0) > 0 || !empty($feed['errors']);
    if ('Error' === $status || 'Canceled' === $status || ('Finished' === $status && $failed)) {
        return ['error', 'Canceled' === $status ? 'Cancelado' : 'Error'];
    }
    if ('Finished' === $status) {
        return ['finished', 'Finalizado'];
    }

    return ['pending', 'Processing' === $status ? 'Procesando' : 'En cola'];
};
$hcs_feed_counts = ['all' => count($feeds), 'pending' => 0, 'finished' => 0, 'error' => 0];
foreach ($feeds as $feed) {
    $hcs_feed_counts[$hcs_feed_state($feed)[0]]++;
}
$hcs_feed_filters = [
    'all' => 'Todos',
    'pending' => 'En proceso',
    'finished' => 'Finalizados',
    'error' => 'Con error',
];

?>
<p class="description">Cada envío a Homecenter crea un feed asíncrono. Aquí puedes consultar su estado (FeedStatus) y ver errores devueltos por Seller Center.</p>
<p>
    <button type="button" class="button" id="hcs-poll-feeds">Consultar feeds pendientes</button>
    <button type="button" class="button" id="hcs-process-feeds">Procesar cola ahora</button>
    <button type="button" class="button" id="hcs-clear-feeds">Borrar historial</button>
    <a class="button" href="<?= esc_url(add_query_arg(['action' => 'hcs_feeds_export', 'nonce' => wp_create_nonce(HCS_API_SETTINGS::NONCE)], admin_url('admin-ajax.php'))) ?>">Exportar JSON</a>
    <span class="hcs-muted">Feeds pendientes: <strong id="hcs-pending-feeds"><?= (int) $pending ?></strong>. Cola de productos: <strong class="hcs-queue-count"><?= (int) HCS_QUEUE::count() ?></strong>.</span>
</p>
<p id="hcs-feeds-message" class="hcs-inline-message"></p>

<ul class="subsubsub hcs-feed-filter">
    <?php $hcs_i = 0; foreach ($hcs_feed_filters as $key => $label) : ?>
        <li><?= $hcs_i++ ? ' | ' : '' ?><a href="#" data-state="<?= esc_attr($key) ?>" class="<?= 'all' === $key ? 'current' : '' ?>"><?= esc_html($label) ?> <span class="count">(<?= (int) $hcs_feed_counts[$key] ?>)</span></a></li>
    <?php endforeach; ?>
</ul>

<table class="wp-list-table widefat fixed striped hcs-feeds-table" style="clear:both">
    <thead>
        <tr>
            <th>Feed</th>
            <th>Acción</th>
            <th>Estado</th>
            <th>Registros</th>
            <th>Actualizado</th>
            <th>Errores</th>
        </tr>
    </thead>
    <tbody>
        <?php if (!$feeds) : ?>
            <tr><td colspan="6">Aún no se han enviado feeds.</td></tr>
        <?php endif; ?>
        <?php if ($feeds) : ?>
            <tr class="hcs-feed-empty" hidden><td colspan="6">No hay feeds con este estado.</td></tr>
        <?php endif; ?>
        <?php foreach ($feeds as $feed) : $state = $hcs_feed_state($feed); ?>
            <tr data-state="<?= esc_attr($state[0]) ?>">
                <td>
                    <code><?= esc_html($feed['id'] ?? '') ?></code>
                    <div><button type="button" class="button-link hcs-feed-detail" data-id="<?= esc_attr($feed['id'] ?? '') ?>">Ver enviado / recibido</button></div>
                </td>
                <td>
                    <?= esc_html($feed['action'] ?? '') ?>
                    <?php if (!empty($feed['mode'])) : ?><div class="hcs-muted"><?= esc_html($feed['mode']) ?></div><?php endif; ?>
                </td>
                <td>
                    <span class="hcs-badge hcs-badge--feed-<?= esc_attr($state[0]) ?>"><?= esc_html($state[1]) ?></span>
                    <?php if ('error' === $state[0] && 'Finished' === ($feed['status'] ?? '')) : ?><div class="hcs-muted">Seller Center: Finished</div><?php endif; ?>
                </td>
                <td>
                    <?= (int) ($feed['total'] ?? 0) ?>
                    <?php if (!empty($feed['failed'])) : ?><span class="hcs-error">(<?= (int) $feed['failed'] ?> con error)</span><?php endif; ?>
                    <?php if (!empty($feed['skipped'])) : ?><div class="hcs-muted" title="<?= esc_attr(implode("\n", (array) $feed['skipped'])) ?>"><?= count((array) $feed['skipped']) ?> no enviado(s) por validación</div><?php endif; ?>
                </td>
                <td class="hcs-muted"><?= esc_html($feed['updated'] ?? ($feed['created'] ?? '')) ?></td>
                <td>
                    <?php if (!empty($feed['errors']) && is_array($feed['errors'])) : ?>
                        <?php foreach ($feed['errors'] as $error) : ?>
                            <div class="hcs-error"><?= esc_html(html_entity_decode((string) $error, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?></div>
                        <?php endforeach; ?>
                    <?php else : ?>
                        <span class="hcs-muted">—</span>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>
