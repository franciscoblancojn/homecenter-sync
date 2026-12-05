<?php

/**
 * Pestaña Tutorial: paso a paso para conseguir cada dato de configuración.
 * Pensado para copiarlo y enviarlo a quien tiene acceso a Seller Center.
 */

$settings_url = admin_url('admin.php?page=' . HCS_KEY . '&tab=conexion');

?>
<div class="hcs-tutorial">
    <p class="description">Guía para conseguir los datos de la pestaña <strong>Conexión</strong>. Usa «Copiar tutorial» y envíala a la persona que administra la cuenta de Seller Center.</p>
    <p>
        <button type="button" class="button button-primary hcs-copy-btn" data-target="hcs-tutorial-text">Copiar tutorial</button>
        <span class="hcs-inline-message hcs-copy-message"></span>
    </p>

    <div class="hcs-tutorial-text" id="hcs-tutorial-text">
        <h2>Cómo configurar la conexión con Homecenter (Seller Center Falabella/Sodimac)</h2>
        <p>Homecenter usa el Seller Center de Falabella. Para conectar la tienda WooCommerce se necesitan 4 datos de Seller Center: <strong>User ID</strong>, <strong>API Key</strong>, <strong>Seller ID</strong> y el <strong>país</strong>. Requisito: ser vendedor aprobado y tener un usuario administrador en Seller Center.</p>

        <h3>Paso 1. Entrar a Seller Center</h3>
        <ol>
            <li>Abre <code>https://sellercenter.falabella.com</code> e inicia sesión con un usuario administrador.</li>
            <li>Verifica arriba que estás en el país correcto (Colombia, Chile o Perú).</li>
        </ol>

        <h3>Paso 2. User ID (correo del usuario)</h3>
        <ol>
            <li>Abre el menú de la izquierda (ícono <strong>☰</strong>, arriba a la izquierda) → <strong>Mi cuenta</strong> (despliega la flecha) → <strong>Usuarios</strong>. Se abre la pantalla <strong>Gestión de usuarios</strong>.</li>
            <li>Elige el usuario que usará la integración. Sirve uno con rol <strong>Seller Full Access</strong> (o <strong>Seller API Access</strong>). Opcional: crear uno exclusivo con <strong>+ Agregar usuario</strong>.</li>
            <li>Copia el valor de la columna <strong>Correo electrónico</strong> de ese usuario: ese es el User ID.</li>
        </ol>
        <p class="hcs-where">Dónde va: Homecenter → Sincronización → pestaña <strong>Conexión</strong> → campo <strong>User ID</strong>.</p>

        <h3>Paso 3. API Key (Clave API)</h3>
        <ol>
            <li>En la misma pantalla <strong>Gestión de usuarios</strong>, en la <strong>misma fila</strong> del usuario del paso 2, haz clic en el ícono de copiar de la columna <strong>Clave API</strong>.</li>
            <li>Pégala completa, sin espacios al inicio ni al final.</li>
            <li>Importante: la Clave API debe ser del mismo usuario cuyo correo pusiste en User ID; si no, la prueba de conexión falla con «firma no coincide» (E007).</li>
            <li>Si el error es «acceso denegado» (E009), el rol del usuario no tiene permiso para la API: usa uno con rol Seller Full Access o Seller API Access.</li>
        </ol>
        <p class="hcs-where">Dónde va: pestaña <strong>Conexión</strong> → campo <strong>API Key</strong>. Por seguridad, después de guardar no se vuelve a mostrar (el campo queda vacío, pero la clave sigue guardada).</p>

        <h3>Paso 4. Seller ID (ID del Vendedor)</h3>
        <ol>
            <li>Menú <strong>☰</strong> → <strong>Mi cuenta</strong> → <strong>Mi perfil</strong>.</li>
            <li>En la pestaña <strong>General</strong>, sección <strong>Información de cuenta del Seller</strong>, copia el valor de <strong>ID del Vendedor</strong> (un código de letras y números).</li>
        </ol>
        <p class="hcs-where">Dónde va: pestaña <strong>Conexión</strong> → campo <strong>Seller ID</strong>.</p>

        <h3>Paso 5. País (operador)</h3>
        <p>Elige el país de la cuenta: <strong>Colombia = faco</strong>, <strong>Chile = facl</strong>, <strong>Perú = fape</strong>.</p>
        <p class="hcs-where">Dónde va: pestaña <strong>Conexión</strong> → <strong>Operador / país</strong>.</p>

        <h3>Paso 6. Campos que normalmente no se cambian</h3>
        <ul>
            <li><strong>URL de la API</strong>: <code>https://sellercenter-api.falabella.com/</code>. Solo cambiarla si Falabella indica otra.</li>
            <li><strong>Tipo de integración</strong>: <code>PROPIA</code>. Solo cambiarlo si Falabella asignó un nombre de integrador.</li>
        </ul>

        <h3>Paso 7. Guardar y probar</h3>
        <ol>
            <li>Pulsa <strong>Guardar cambios</strong>.</li>
            <li>Pulsa <strong>Probar conexión</strong>: debe salir un mensaje de éxito.</li>
            <li>Pulsa <strong>Actualizar marcas y categorías</strong> para descargar el catálogo de Homecenter.</li>
            <li>Marca <strong>Activar sincronización con Homecenter</strong> y guarda.</li>
        </ol>

        <h3>Paso 8. Valores por defecto de los productos</h3>
        <ul>
            <li><strong>Precios</strong>: revisa en WooCommerce → Ajustes → Impuestos si los precios se ingresan con o sin IVA. Homecenter espera el precio final al público.</li>
            <li><strong>Descuento máximo %</strong>: tope del descuento de la oferta que se envía (15% por defecto). Si la oferta de la tienda es más baja, se envía precio normal − ese %.</li>
            <li><strong>Categoría Homecenter</strong>: escribe y elige de la lista (después del paso 7). Debe ser una categoría hoja (la última del árbol). Es la de último recurso: antes se usa la del producto y la de la pestaña <strong>Categorías equivalentes</strong>, donde cada categoría de WooCommerce se asocia a una de Homecenter.</li>
            <li><strong>Marca</strong>: debe existir en el catálogo de Homecenter. Las marcas de la cuenta se ven en Seller Center → ☰ → Mi cuenta → Mi perfil → pestaña <strong>Marcas</strong>; si falta una, solicítala allí o a soporte. Se elige en la pestaña <strong>Marcas equivalentes</strong> (marca por defecto y equivalencias con las marcas de WooCommerce).</li>
            <li><strong>Condición</strong>: normalmente «Nuevo».</li>
            <li><strong>Variación (productos simples)</strong>: valor que Falabella exige en el campo «Variation» para productos sin tallas ni colores. Por defecto «Única».</li>
            <li><strong>IVA %</strong>: tarifa del producto (en Colombia la general es 19; confirmar con el contador si hay productos con 5 o 0).</li>
            <li><strong>Paquete (cm / kg)</strong>: medidas y peso del producto empacado, solo para productos sin dimensiones en WooCommerce.</li>
            <li><strong>Stock por defecto</strong>: solo para productos que no gestionan inventario en WooCommerce.</li>
            <li><strong>Prefijo SellerSku</strong>: para generar el código de productos sin SKU. No cambiar el SellerSku de un producto ya publicado.</li>
        </ul>
        <p class="hcs-where">Dónde va: pestaña <strong>Conexión</strong> → sección <strong>Valores por defecto</strong>; la categoría por defecto en <strong>Categorías equivalentes</strong> y la marca por defecto en <strong>Marcas equivalentes</strong>.</p>

        <h3>Paso 9. Datos de cada producto (opcional)</h3>
        <p>En la edición de cada producto de WooCommerce, la caja <strong>Homecenter</strong> (columna derecha) permite marcar «Publicar en Homecenter» y definir SellerSku, categoría, marca, EAN/UPC (código de barras del empaque), IVA, condición y los <strong>atributos obligatorios</strong> de la categoría (una línea por atributo: <code>Nombre=Valor</code>). Si un envío falla, el error de Homecenter aparece en esa misma caja y en la pestaña Feeds.</p>

        <h3>Resumen: qué pedir a quien administra Seller Center</h3>
        <ul>
            <li>User ID (correo del usuario de API): ____________________</li>
            <li>API Key de ese mismo usuario: ____________________</li>
            <li>Seller ID: ____________________</li>
            <li>País de la cuenta (Colombia / Chile / Perú): ____________________</li>
            <li>Marca(s) con las que se venderá en Homecenter: ____________________</li>
        </ul>
        <p class="description">Recomendación: envía la API Key por un canal privado (no en grupos ni correos con copia a terceros).</p>
    </div>

    <p><a href="<?= esc_url($settings_url) ?>" class="button">Ir a la pestaña Conexión</a></p>
</div>
