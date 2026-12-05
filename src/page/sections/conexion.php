<?php

$catalog_time = HCS_CATALOG::updatedAt();
$brands_count = count(HCS_CATALOG::brands());
$categories_count = count(HCS_CATALOG::categories());
$queue_count = HCS_QUEUE::count();

?>
<form method="post" action="<?= esc_url(admin_url('admin-post.php')) ?>" class="hcs-form">
    <input type="hidden" name="action" value="<?= esc_attr(HCS_API_SETTINGS::ACTION) ?>">
    <input type="hidden" name="hcs_tab" value="conexion" id="hcs-tab">
    <?php wp_nonce_field(HCS_API_SETTINGS::ACTION); ?>

<p class="description">Credenciales de <strong>Seller Center (Falabella/Sodimac)</strong> usadas por Homecenter. La API Key se guarda pero no se vuelve a mostrar.</p>

<table class="form-table" role="presentation">
    <tr>
        <th scope="row">Activar<?= HCS_tip("Actívalo cuando ya tengas las credenciales guardadas y la prueba de conexión salga bien. Si lo desactivas, no se envía nada a Homecenter (la cola queda en pausa).") ?></th>
        <td>
            <label>
                <input type="checkbox" name="hcs[enabled]" value="1" <?= checked($config['enabled'], 1, false) ?>>
                Activar sincronización con Homecenter
            </label>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-endpoint">URL de la API</label><?= HCS_tip("Normalmente no se cambia: https://sellercenter-api.falabella.com/\nSolo cámbiala si Falabella/Homecenter te indica otra URL (por ejemplo una de pruebas). Va sin parámetros (nada después de «?»).") ?></th>
        <td>
            <input type="url" id="hcs-endpoint" name="hcs[endpoint]" value="<?= esc_attr($config['endpoint']) ?>" class="regular-text" placeholder="https://sellercenter-api.falabella.com/">
            <p class="description">Configurable por si Seller Center cambia el endpoint. Debe ser la URL base (sin parámetros).</p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-user-id">User ID</label><?= HCS_tip("Es el correo del usuario de Seller Center.
Seller Center → menú ☰ (izquierda) → Mi cuenta → Usuarios (Gestión de usuarios): copia la columna «Correo electrónico» del usuario cuya Clave API vas a usar (misma fila).") ?></th>
        <td>
            <input type="text" id="hcs-user-id" name="hcs[user_id]" value="<?= esc_attr($config['user_id']) ?>" class="regular-text" autocomplete="off">
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-api-key">API Key</label><?= HCS_tip("Seller Center → menú ☰ → Mi cuenta → Usuarios → en la misma fila del User ID, clic en el ícono de copiar de la columna «Clave API». Pégala completa, sin espacios.
El usuario debe tener rol Seller Full Access o Seller API Access.") ?></th>
        <td>
            <input type="password" id="hcs-api-key" name="hcs[api_key]" value="" class="regular-text" autocomplete="new-password" placeholder="<?= $config['api_key'] ? 'Guardada (deja en blanco para conservarla)' : 'API Key de Seller Center' ?>">
            <?php if ('' !== (string) $config['api_key']) : ?>
                <span class="hcs-badge hcs-badge--published hcs-saved-badge"><span class="dashicons dashicons-yes-alt"></span> Clave guardada</span>
            <?php else : ?>
                <span class="hcs-badge hcs-badge--error hcs-saved-badge"><span class="dashicons dashicons-warning"></span> Falta la clave</span>
            <?php endif; ?>
            <p class="description">Solo se usa para firmar las peticiones. Deja el campo vacío para conservar la clave guardada.</p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-seller-id">Seller ID</label><?= HCS_tip("Seller Center → menú ☰ → Mi cuenta → Mi perfil → pestaña General → sección «Información de cuenta del Seller» → copia «ID del Vendedor».") ?></th>
        <td>
            <input type="text" id="hcs-seller-id" name="hcs[seller_id]" value="<?= esc_attr($config['seller_id']) ?>" class="regular-text">
            <p class="description">Se usa en la cabecera User-Agent requerida por la API.</p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-operator">Operador / país</label><?= HCS_tip("País donde vendes en el marketplace: Colombia = faco, Chile = facl, Perú = fape. Debe coincidir con la cuenta de Seller Center.") ?></th>
        <td>
            <select id="hcs-operator" name="hcs[operator_code]">
                <?php foreach (HCS_USE_DATA_CONFIG::OPERATORS as $code => $label) : ?>
                    <option value="<?= esc_attr($code) ?>" <?= selected($config['operator_code'], $code, false) ?>><?= esc_html($label) ?></option>
                <?php endforeach; ?>
            </select>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-integration">Tipo de integración</label><?= HCS_tip("Déjalo en PROPIA si la integración es tuya (este plugin). Si Falabella te asignó un nombre de integrador, escríbelo aquí. Se envía en la cabecera User-Agent.") ?></th>
        <td>
            <input type="text" id="hcs-integration" name="hcs[integration_type]" value="<?= esc_attr($config['integration_type']) ?>" class="regular-text">
        </td>
    </tr>
    <tr>
        <th scope="row">Prueba y catálogo<?= HCS_tip("Guarda primero los cambios. «Probar conexión» valida User ID, API Key y Seller ID. «Actualizar marcas y categorías» descarga el catálogo de Homecenter para elegir categoría y marca en los productos.") ?></th>
        <td>
            <p>
                <button type="button" class="button" id="hcs-test">Probar conexión</button>
                <button type="button" class="button" id="hcs-catalog">Actualizar marcas y categorías</button>
            </p>
            <p class="description">
                Catálogo local: <strong><?= (int) $brands_count ?></strong> marcas, <strong><?= (int) $categories_count ?></strong> categorías hoja.
                <?php if ($catalog_time) : ?>
                    Actualizado: <?= esc_html(date_i18n('Y-m-d H:i', $catalog_time)) ?>.
                <?php else : ?>
                    Aún no se ha descargado.
                <?php endif; ?>
            </p>
            <p class="description">Cola pendiente: <strong id="hcs-queue-count"><?= (int) $queue_count ?></strong> ítem(s). <button type="button" class="button button-small" id="hcs-process">Procesar cola ahora</button></p>
            <p id="hcs-connection-message" class="hcs-inline-message"></p>
        </td>
    </tr>
</table>

<hr>
<h2>Valores por defecto</h2>
<table class="form-table" role="presentation">
    <tr>
        <th scope="row"><label for="hcs-price-mode">Precios</label><?= HCS_tip("Revisa en WooCommerce → Ajustes → Impuestos si tus precios se ingresan con o sin impuesto. Homecenter espera el precio final al público (con IVA).") ?></th>
        <td>
            <select id="hcs-price-mode" name="hcs[price_mode]">
                <?php foreach (HCS_USE_DATA_CONFIG::PRICE_MODES as $mode => $label) : ?>
                    <option value="<?= esc_attr($mode) ?>" <?= selected($config['price_mode'], $mode, false) ?>><?= esc_html($label) ?></option>
                <?php endforeach; ?>
            </select>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-max-discount">Descuento máximo %</label><?= HCS_tip("Tope de descuento del precio de oferta que se envía a Homecenter.\nSe calcula precio normal − este %: si la oferta de WooCommerce es más barata (descuento mayor), se envía el precio con el descuento máximo; si no, se envía la oferta tal cual.\nEjemplo con 15%: normal $100.000 y oferta $70.000 → se envía $85.000. Oferta $90.000 → se envía $90.000.\n0 = sin tope.") ?></th>
        <td>
            <input type="number" id="hcs-max-discount" name="hcs[max_discount]" value="<?= esc_attr($config['max_discount']) ?>" class="small-text" min="0" max="99" step="0.01"> %
            <p class="description">El precio de oferta enviado nunca baja de precio normal − este porcentaje. Por defecto 15. Los productos sin oferta se envían sin precio de oferta.</p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-default-category">Categoría Homecenter</label><?= HCS_tip("Primero pulsa «Actualizar marcas y categorías». Luego escribe aquí y elige de la lista: se guarda el ID de una categoría hoja (la última del árbol). Se usa en los productos que no tengan una propia.") ?></th>
        <td>
            <input type="text" id="hcs-default-category" name="hcs[default_category]" value="<?= esc_attr($config['default_category']) ?>" class="regular-text" list="hcs-default-categories">
            <datalist id="hcs-default-categories">
                <?php foreach (HCS_CATALOG::categories() as $category) : ?>
                    <option value="<?= esc_attr($category['id']) ?>"><?= esc_html($category['path']) ?></option>
                <?php endforeach; ?>
            </datalist>
            <p class="description">ID de categoría hoja por defecto (los productos pueden definir la suya).</p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-default-brand">Marca</label><?= HCS_tip("Debe existir en el catálogo de marcas de Homecenter (escribe y elige de la lista tras actualizar el catálogo). Las marcas de tu cuenta están en Seller Center → Mi cuenta → Mi perfil → pestaña Marcas.") ?></th>
        <td>
            <input type="text" id="hcs-default-brand" name="hcs[default_brand]" value="<?= esc_attr($config['default_brand']) ?>" class="regular-text" list="hcs-default-brands">
            <datalist id="hcs-default-brands">
                <?php foreach (HCS_CATALOG::brands() as $brand) : ?>
                    <option value="<?= esc_attr($brand) ?>"></option>
                <?php endforeach; ?>
            </datalist>
            <?php if (null === HCS_CATALOG::brandMatch($config['default_brand'])) : ?>
                <p class="hcs-error">La marca «<?= esc_html($config['default_brand']) ?>» no está en el catálogo de Homecenter: los productos que la usen no se enviarán. Elige una de la lista.</p>
            <?php endif; ?>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-default-condition">Condición</label><?= HCS_tip("Estado del producto que pide el marketplace. Normalmente «Nuevo».") ?></th>
        <td>
            <input type="text" id="hcs-default-condition" name="hcs[default_condition]" value="<?= esc_attr($config['default_condition']) ?>" class="regular-text">
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-default-variation">Variación (productos simples)</label><?= HCS_tip("Seller Center exige el campo «Variation» en todos los productos. A los productos sin variaciones (simples) se les envía este valor, por ejemplo «Única». Los productos variables envían su propia variación (talla, color…).") ?></th>
        <td>
            <input type="text" id="hcs-default-variation" name="hcs[default_variation]" value="<?= esc_attr($config['default_variation']) ?>" class="regular-text">
            <p class="description">Valor que se envía como «Variation» en los productos sin variaciones.</p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-default-tax">IVA %</label><?= HCS_tip("Porcentaje de impuesto por defecto. En Colombia la tarifa general es 19; usa 5 o 0 si tus productos tienen tarifa diferencial (lo confirma tu contador).") ?></th>
        <td>
            <input type="text" id="hcs-default-tax" name="hcs[default_tax]" value="<?= esc_attr($config['default_tax']) ?>" class="small-text">
        </td>
    </tr>
    <tr>
        <th scope="row">Paquete (cm / kg)<?= HCS_tip("Medidas y peso del producto empacado. Solo se usan si el producto no tiene dimensiones/peso en WooCommerce (pestaña Envío del producto). Mide la caja real para no tener cobros de envío errados.") ?></th>
        <td>
            <label>Alto <input type="text" name="hcs[package_height]" value="<?= esc_attr($config['package_height']) ?>" class="small-text"></label>
            <label>Ancho <input type="text" name="hcs[package_width]" value="<?= esc_attr($config['package_width']) ?>" class="small-text"></label>
            <label>Largo <input type="text" name="hcs[package_length]" value="<?= esc_attr($config['package_length']) ?>" class="small-text"></label>
            <label>Peso <input type="text" name="hcs[package_weight]" value="<?= esc_attr($config['package_weight']) ?>" class="small-text"></label>
            <p class="description">Se usan cuando el producto no tiene dimensiones/peso en WooCommerce.</p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-fallback-stock">Stock por defecto</label><?= HCS_tip("Cantidad que se envía cuando el producto no gestiona inventario en WooCommerce. Lo ideal es activar «Gestionar inventario» en cada producto para enviar el stock real.") ?></th>
        <td>
            <input type="number" min="0" step="1" id="hcs-fallback-stock" name="hcs[fallback_stock]" value="<?= esc_attr($config['fallback_stock']) ?>" class="small-text">
            <p class="description">Se usa si el producto no gestiona stock en WooCommerce.</p>
        </td>
    </tr>
    <tr>
        <th scope="row"><label for="hcs-sku-prefix">Prefijo SellerSku</label><?= HCS_tip("Texto corto que se antepone para generar el SellerSku de productos sin SKU en WooCommerce. El SellerSku es el código único del producto en Homecenter: no lo cambies después de publicar.") ?></th>
        <td>
            <input type="text" id="hcs-sku-prefix" name="hcs[sku_prefix]" value="<?= esc_attr($config['sku_prefix']) ?>" class="regular-text">
            <p class="description">Se usa para generar SellerSku cuando el producto no tiene SKU en WooCommerce.</p>
        </td>
    </tr>
</table>

<hr>
<h2>Sincronización</h2>
<table class="form-table" role="presentation">
    <tr>
        <th scope="row">Automática<?= HCS_tip("Encolar al guardar: cada vez que edites un producto habilitado se reenvía solo.\nEnviar imágenes: sube la imagen principal y la galería (JPG/PNG, máximo 8, idealmente 1000×1000 px o más).") ?></th>
        <td>
            <label><input type="checkbox" name="hcs[sync_on_save]" value="1" <?= checked($config['sync_on_save'], 1, false) ?>> Encolar al guardar productos habilitados</label><br>
            <label><input type="checkbox" name="hcs[sync_images]" value="1" <?= checked($config['sync_images'], 1, false) ?>> Enviar imágenes (JPG/PNG, máx. 8)</label>
            <br><label><input type="checkbox" name="hcs[image_proxy]" value="1" <?= checked($config['image_proxy'], 1, false) ?>> Entregar las imágenes desde el plugin</label><?= HCS_tip("Recomendado. Algunos CDN (como el de Hostinger) entregan los .jpg en formato WebP a quien lo acepta, y Homecenter los descarta sin avisar (el producto queda sin imágenes aunque el feed termine bien).\nCon esta opción Homecenter descarga desde el sitio un JPG limpio (sin metadatos, 500–2000 px) con una URL propia por imagen y SKU (/hcs-image/…), sin conversión del CDN; las WebP de WooCommerce se convierten a JPG.") ?>
        </td>
    </tr>
    <tr>
        <th scope="row">Lotes y límite<?= HCS_tip("Tamaño de lote: productos por envío (200 va bien).\nImágenes por feed: productos por feed de imágenes. Déjalo en 1: con varios, Seller Center termina el feed sin errores pero no guarda las imágenes.\nIntervalo: segundos de espera entre envíos (feeds); Seller Center recomienda 120. No lo bajes o la API rechazará envíos.") ?></th>
        <td>
            <label>Tamaño de lote <input type="number" min="1" max="1000" name="hcs[batch_size]" value="<?= esc_attr($config['batch_size']) ?>" class="small-text"></label>
            <label>Imágenes por feed <input type="number" min="1" max="1000" name="hcs[image_batch]" value="<?= esc_attr($config['image_batch']) ?>" class="small-text"></label>
            <label>Intervalo mínimo entre feeds (s) <input type="number" min="0" max="3600" name="hcs[min_feed_interval]" value="<?= esc_attr($config['min_feed_interval']) ?>" class="small-text"></label>
            <p class="description">Seller Center exige esperar entre feeds; el valor recomendado es 120 segundos.</p>
        </td>
    </tr>
</table>

<p class="submit">
    <?php submit_button('Guardar cambios', 'primary', 'submit', false); ?>
</p>
</form>
