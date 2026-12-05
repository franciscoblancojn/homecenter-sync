<?php

/**
 * Pestaña «Límites de Homecenter»: reglas que impone Seller Center (Falabella)
 * y que explican tiempos y rechazos. No son decisiones del plugin.
 */

?>
<div class="hcs-tutorial">
    <p class="description">Reglas que impone <strong>Seller Center (Falabella/Homecenter)</strong> a cualquier integración. Explican por qué un producto tarda en aparecer o es rechazado. Usa «Copiar» para compartirlas.</p>
    <p>
        <button type="button" class="button button-primary hcs-copy-btn" data-target="hcs-limites-text">Copiar límites</button>
        <span class="hcs-inline-message hcs-copy-message"></span>
    </p>

    <div class="hcs-tutorial-text" id="hcs-limites-text">
        <h2>Límites de Homecenter (Seller Center Falabella)</h2>

        <h3>1. Nada se publica al instante</h3>
        <ul>
            <li>Cada envío crea un <strong>feed</strong> que Falabella procesa en su propia cola: <em>Queued</em> (en cola) → <em>Processing</em> → <em>Finished</em> (terminado) o <em>Error</em>. Puede tardar desde minutos hasta varias horas, según la carga de Falabella.</li>
            <li>Mientras el feed esté en <em>Queued</em> o <em>Processing</em> no hay nada que corregir: solo esperar.</li>
            <li>El plugin consulta el estado de los feeds automáticamente cada hora. Para verlo antes, usa <strong>Feeds → «Consultar feeds pendientes»</strong>.</li>
        </ul>

        <h3>2. Un producto = varios envíos</h3>
        <ul>
            <li>Falabella exige enviar el producto (<code>ProductCreate</code> / <code>ProductUpdate</code>) y sus <strong>imágenes en un envío aparte</strong> (<code>Image</code>). Por eso un solo producto genera 2 feeds.</li>
            <li>Las imágenes solo se aceptan cuando el producto <strong>ya existe</strong> en Falabella: el plugin las envía después de que el feed del producto termina bien. Si el producto falla, sus imágenes esperan a que se corrija.</li>
            <li>Las variaciones (talla, color…) se envían como productos «hijos» del mismo grupo.</li>
        </ul>

        <h3>3. Espera obligatoria entre envíos</h3>
        <ul>
            <li>Seller Center limita la frecuencia: hay que esperar unos <strong>2 minutos entre un envío y otro</strong>. Si se envía antes, la API lo rechaza.</li>
            <li>Por eso los productos se envían por <strong>cola y por lotes</strong> (cada 5 minutos) y no uno a uno al instante. Enviar muchos productos juntos en un lote es más rápido que enviarlos por separado.</li>
        </ul>

        <h3>4. Revisión de calidad de Falabella</h3>
        <ul>
            <li>Aunque el feed termine bien (<em>Finished</em>), el producto pasa por el <strong>control de calidad</strong> de Falabella antes de verse en la tienda. Puede tardar horas o días hábiles.</li>
            <li>El control de calidad automático revisa el producto apenas se crea, antes de que lleguen sus imágenes (van en otro feed), y lo rechaza con «Images Missing». Al terminar el feed de imágenes, el plugin consulta el estado y reenvía como actualización solo los rechazados por imágenes (una vez por cada juego de imágenes); con eso Homecenter lo vuelve a revisar. Para los que ya estaban rechazados, usa «Consultar estado remoto» en la pestaña Productos: los rechazados por imágenes se encolan para arreglarse solos.</li>
            <li>El estado de esa revisión se ve en Seller Center → <strong>☰ → Productos</strong>. Si lo rechazan, allí aparece el motivo.</li>
        </ul>

        <h3>5. Categorías y marcas: solo las de Falabella</h3>
        <ul>
            <li>Las <strong>categorías las define Falabella</strong>: no se pueden crear desde la tienda ni por la API. Cada producto debe ir en una categoría <strong>hoja</strong> (la última del árbol) del catálogo que descarga el plugin. En la pestaña <strong>Categorías equivalentes</strong> se asocia cada categoría de la tienda a una de Homecenter.</li>
            <li>Solo se pueden usar las categorías <strong>habilitadas para tu cuenta</strong>. Si un tipo de producto no tiene categoría en la lista, hay que pedir a Falabella que la habilite; ponerlo en una categoría que no corresponde suele terminar en rechazo.</li>
            <li>La <strong>marca</strong> debe existir en el catálogo de Falabella y estar asociada a tu cuenta (Seller Center → Mi cuenta → Mi perfil → pestaña Marcas). Las marcas nuevas se solicitan allí. El plugin no envía productos cuya marca no esté en el catálogo descargado y lo indica en la tabla de productos.</li>
            <li>Cada categoría exige <strong>atributos obligatorios</strong> propios (material, color, garantía…). Si faltan, el feed termina en <em>Error</em> indicando cuál falta.</li>
        </ul>

        <h3>6. Datos que Falabella exige</h3>
        <ul>
            <li><strong>SellerSku</strong>: código único por producto. Una vez publicado <strong>no debe cambiarse</strong>: Falabella lo trataría como otro producto.</li>
            <li><strong>Precio</strong> final al público (con IVA) y <strong>stock</strong> disponible. Sin stock el producto no se muestra para la venta.</li>
            <li><strong>Descuento</strong>: Homecenter puede dejar como no vendible un producto con un descuento muy alto. El plugin recorta la oferta al <strong>descuento máximo</strong> de los ajustes (15% por defecto).</li>
            <li><strong>Imágenes</strong>: JPG o PNG, máximo 8 por producto, con URL pública. Falabella recomienda fondo blanco y buena resolución (1000 × 1000 px o más); las imágenes de baja calidad son motivo frecuente de rechazo. Falabella descarga cada imagen por su cuenta y, si recibe otro formato (por ejemplo WebP desde un CDN), la descarta <strong>sin reportar error</strong> en el feed: por eso el plugin las entrega desde su propio enlace, sin conversión (ajuste «Entregar las imágenes desde el plugin»).</li>
            <li><strong>Imágenes por feed</strong>: Falabella descarga cada imagen desde el sitio, así que el sitio debe responderle (un CDN o firewall que bloquee bots hace que el feed termine bien pero sin imágenes). Con 10 SKU por feed, en las pruebas llegó 9 de 10: al terminar cada feed de imágenes el plugin comprueba en Homecenter cuáles quedaron sin imagen y las reenvía (hasta 2 veces por juego de imágenes; después deja el aviso en el producto). Con 1 SKU por feed es más seguro pero cada variación ocupa un feed, con el intervalo entre feeds.</li>
            <li><strong>Medidas y peso del paquete</strong>: obligatorios para calcular el envío.</li>
            <li><strong>Código de barras (EAN/UPC)</strong>: algunas categorías lo exigen.</li>
            <li><strong>Variación</strong>: Falabella la exige en todos los productos y con <strong>al menos 3 caracteres</strong> (lo mismo para los atributos de variación como la talla: «28» no sirve; el plugin envía «Talla 28» en la variación y avisa si un atributo mapeado es más corto). Los productos sin variaciones envían el valor de «Variación (productos simples)» de la pestaña Conexión (por ejemplo «Única»).</li>
        </ul>

        <h3>7. Credenciales</h3>
        <ul>
            <li>La <strong>Clave API</strong> pertenece a un usuario de Seller Center. Si ese usuario se elimina, cambia de rol o se regenera su clave, la conexión deja de funcionar hasta actualizarla en la pestaña Conexión.</li>
        </ul>

        <h3>Resumen</h3>
        <p>Enviar a Homecenter es: <strong>cola del plugin → feed en Falabella → revisión de calidad → publicado</strong>. Los tiempos de las tres últimas etapas los controla Falabella.</p>
    </div>
</div>
