# 📋 Registro de cambios

Todos los cambios importantes del plugin Homecenter Sync. Formato basado en [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/).

> ✍️ Antes de publicar, agrega arriba una sección `## [Sin publicar]` con los cambios. `npm run push-v -- patch|minor|major` la renombra a `## [X.Y.Z] - fecha`, y no publica si esa sección no existe.

## [1.8.3] - 2026-12-05

### Corregido

- Imágenes que Homecenter no guardó aunque el feed terminara bien (con varios SKU por feed, a veces Falabella no descarga alguna): al terminar cada feed de imágenes el plugin consulta `GetProducts` y vuelve a encolar las que siguen sin imagen, hasta 2 veces por juego de imágenes; después deja el aviso en el producto. A esas no se les envía la actualización para nueva revisión hasta que llegue su imagen.

### Cambiado

- «Imágenes por feed» viene en 10 en instalaciones nuevas (antes 1): sin bloqueos del sitio, en las pruebas llegaron 9 de cada 10 y la que falta ahora se reenvía sola. El valor guardado no cambia. Tooltip y pestaña Límites actualizados.

## [1.8.2] - 2026-12-05

### Corregido

- Productos nuevos rechazados con «Images Missing» aunque sus imágenes sí llegaran: el control de calidad automático de Homecenter los revisa al crearlos, antes del feed de imágenes, y no vuelve a revisarlos solo. Ahora, al terminar un feed de imágenes sin errores, el plugin consulta `GetQcStatus` y reenvía como `ProductUpdate` solo los rechazados por imágenes (una vez por cada juego de imágenes, sin bucles). «Consultar estado remoto» en Productos también los arregla: si el producto ya tiene imágenes en Homecenter lo encola para actualizar, y si no, reenvía sus imágenes (y después se actualiza solo). Probado a mano: un producto variable con 10 variaciones pasó de rechazado a aprobado tras el reenvío.

## [1.8.1] - 2026-12-05

### Agregado

- API de revisión: `GET /review/maps` lista las categorías y marcas de WooCommerce con su equivalente de Homecenter. `POST /review/maps` (alcance de pruebas) asigna equivalencias solo donde no hay ninguna: valida que la categoría sea hoja y que la marca exista en el catálogo, no reemplaza ni borra, y es un dry-run salvo que se envíe `"apply": true`.

## [1.8.0] - 2026-12-05

### Corregido

- Marca: las variaciones se enviaban con la marca por defecto (GENERICO) aunque el producto tuviera marca en WooCommerce (caja «Marcas»), porque la marca se buscaba en la variación y está asignada al producto padre. Ahora se toma del padre, y se envía también al actualizar.
- API de revisión, `GET /review/categories?live=1`: contaba 0 categorías hoja, porque una hoja trae `Children` vacío y se tomaba como un hijo. La búsqueda no estaba afectada.

### Agregado

- Pestaña **Marcas equivalentes**: a cada marca de WooCommerce se le asigna una marca del catálogo de Homecenter (select con buscador). Muestra qué marca se enviará en cada caso (equivalente, mismo nombre o por defecto) y avisa cuáles no existen en Homecenter. Orden al enviar: marca del producto → equivalente → marca de WooCommerce con el mismo nombre → marca por defecto.

### Cambiado

- La categoría por defecto pasa a la pestaña **Categorías equivalentes** y la marca por defecto a **Marcas equivalentes** (antes estaban en Conexión, que ahora enlaza a esas pestañas). Guardar una pestaña ya no borra los valores de la otra.
- La marca de la caja Homecenter del producto es un select con buscador del catálogo, como la categoría.
- Si la marca de WooCommerce no existe en el catálogo de Homecenter, en lugar de un error se envía la marca por defecto, y la caja Homecenter del producto avisa cuál marca hay que solicitar en Seller Center (no se pueden crear por API). La caja muestra siempre qué marca se envía y de dónde sale.
- API de revisión: `GET /review/brands?q=…` busca en las marcas descargadas. Con `live=1` consulta `GetBrands` en el momento, con el ID de cada marca. `GET /review/product/<id>` incluye la marca que se enviaría.

## [1.7.1] - 2026-12-05

### Añadido

- API de revisión: `GET /review/categories?q=…` busca en las categorías descargadas. Con `live=1` consulta `GetCategoryTree` en el momento (lectura, no es un feed) e incluye las categorías intermedias, para ver si una existe pero no es hoja.

## [1.7.0] - 2026-12-05

### Añadido

- Botón **Cargar por CSV de SKU** en la tabla de productos (pestaña Productos y página Carga Homecenter). Sube un CSV con una lista de SKU: una por línea, o una columna cuyo nombre contenga «sku». Acepta coma, punto y coma o tabulador, y archivos de Excel con BOM. La tabla muestra solo esos productos, todos seleccionados y listos para **Publicar / actualizar**. Un aviso indica cuántos se encontraron y lista los SKU que no existen, con un botón para quitar la lista.
  - Cada SKU se busca por el SKU de WooCommerce, por el SellerSku propio y por la forma prefijo+ID.
  - Si el CSV trae SKU de variaciones, se seleccionan solo esas variaciones (la fila indica «Del CSV: N de M variaciones»), y al publicarlas su producto padre queda habilitado. Si trae el SKU del producto padre, se toma completo.
  - La lista se guarda por usuario durante un día.

## [1.6.7] - 2026-12-05

### Cambiado

- Selector de categorías de Homecenter (Conexión, caja Homecenter del producto y Categorías equivalentes): ahora es un select con buscador en lugar de un campo con `datalist`. Busca por ID, nombre o ruta, sin importar tildes ni mayúsculas, con varias palabras en cualquier orden. Ordena por relevancia (ID exacto, luego el nombre de la categoría), resalta lo buscado, muestra la ruta, se maneja con el teclado (↑ ↓ Enter Esc) y tiene botón para quitar. Solo guarda IDs del catálogo: si se escribe otra cosa, vuelve a la categoría que había. El catálogo se imprime una sola vez por página.

## [1.6.6] - 2026-12-05

### Añadido

- Registro completo de descargas de imágenes: cada descarga (hora, SKU, IP, user-agent, URL) se agrega con bloqueo a un archivo propio en `uploads/hcs-images/`, con nombre no adivinable, y se consulta con `GET /review/image-hits` de la API de revisión. El registro general pierde entradas cuando llegan varias descargas a la vez.

## [1.6.5] - 2026-12-04

### Añadido

- Ajuste **Imágenes por feed** (pestaña Conexión, 1 por defecto): cuántos productos van en cada feed de imágenes. En las pruebas, Seller Center solo guardó las imágenes de los feeds con un solo SKU: con varios SKU el feed termina sin errores pero descarga una imagen o ninguna, y no guarda nada. Documentado en Límites de Homecenter.

## [1.6.4] - 2026-12-04

### Corregido

- Imágenes de variaciones que comparten foto: Seller Center no le asigna a un SKU una imagen idéntica a la que ya tiene otro SKU. Ahora el JPG entregado es distinto para cada SKU en bytes y en pixeles, sin diferencia visible: lleva un comentario con el SKU y un bloque de 8×8 px de la esquina superior izquierda 2 niveles más oscuro. Las URL cambian de huella (`v2`) para que Seller Center y el CDN no reutilicen la versión anterior.
- El registro de descargas de imágenes anota el SKU de cada URL.

## [1.6.3] - 2026-12-04

### Corregido

- Imágenes de variaciones: Seller Center no descargaba la foto en las variaciones que la comparten, porque trata igual las URL que solo cambian en la query (`?hcs_image=…`). Ahora cada imagen tiene una ruta propia y única por adjunto, versión del archivo y SKU (`/hcs-image/<ID>-<huella>-<SKU>.jpg`). Si se reemplaza la imagen, la URL cambia. La forma antigua `?hcs_image=` sigue respondiendo.

## [1.6.2] - 2026-12-04

### Corregido

- La 1.6.1 mostraba el código de `src/hooks/images.php` como texto en todas las páginas del sitio (faltaba `<?php` al inicio del archivo) y el endpoint de imágenes no funcionaba.
- El harness (`npm run check`) ahora falla si un archivo PHP no empieza por `<?php`.

## [1.6.1] - 2026-12-04

### Corregido

- Imágenes: el endpoint del plugin ahora entrega un JPG «limpio» generado con GD (cabecera JFIF, sin metadatos EXIF/XMP, fondo blanco en transparencias, orientación aplicada y tamaño entre 500 y 2000 px), guardado en `uploads/hcs-images/`. Seller Center descartaba sin error las imágenes del sitio (sin JFIF, con EXIF/XMP), mientras que una imagen externa estándar sí la guarda: esta versión prueba si la causa es el formato del archivo.
- El registro de descargas de imágenes anota el tamaño entregado y si fue la versión limpia, una vez por minuto y cliente.

## [1.6.0] - 2026-12-04

### Añadido

- Pestaña **Revisión por token**: genera un token temporal (24 h, 3 o 7 días; solo lectura o lectura y pruebas) para diagnosticar la integración por la API `/wp-json/hcs/v1/review/*` (estado, feeds con lo enviado y recibido, registro, producto con sus imágenes y XML, consulta en Homecenter y, con alcance de pruebas, feeds de imágenes de prueba, consulta de feeds y proceso de la cola). Solo se guarda el hash del token, se muestra una vez y se puede revocar.

### Corregido

- El registro no guardaba nada fuera del admin (frontend, cron, REST): ahora sí, así quedan las descargas de imágenes de Homecenter (`imagen_descargada`) y lo que hace el cron.

## [1.5.5] - 2026-12-04

### ✨ Añadido
- 🕵️ Registro: cada descarga del enlace de imágenes del plugin (`?hcs_image=`) queda en la pestaña Registro como `imagen_descargada` (ID, User-Agent, IP, Accept), una vez por imagen y cliente cada 10 minutos. Sirve para saber si Seller Center llega a pedir las imágenes.

## [1.5.4] - 2026-12-04

### ✨ Añadido
- 🖼️ Ajuste **Entregar las imágenes desde el plugin** (activo por defecto): Homecenter descarga cada imagen desde `?hcs_image=<ID>.jpg`, que entrega el archivo original con `Cache-Control: no-transform` (las WebP/GIF de WooCommerce se convierten a JPG). Algunos CDN (el de Hostinger) responden los .jpg en WebP a quien acepta WebP y Seller Center las descartaba sin error: el producto quedaba con 0 imágenes aunque el feed terminara bien. Al cambiar la URL, las imágenes se reenvían en la siguiente sincronización.
- 🧹 Feeds: botón **Borrar historial** que elimina los feeds terminados con lo enviado y recibido. Conserva los feeds en curso y no toca la relación de los productos con Homecenter.

### 🐛 Corregido
- 📦 **Stock** de variaciones con el inventario gestionado en el producto padre: se enviaba 0 (el `_stock` propio de la variación); ahora se envía el stock del padre.

## [1.5.3] - 2026-12-04

### ✨ Añadido
- 🧪 «Consultar estado remoto» incluye el **motivo del rechazo de calidad** (GetQcStatus) de cada SKU, si Seller Center lo devuelve.

### 🔧 Cambiado
- 🏷️ Las variaciones se envían con el **nombre y la descripción del producto padre** (antes «… - 28», «… - 34»): Homecenter usa un nombre por familia y la talla ya va en `Variation`.

### 🐛 Corregido
- 👪 Si la variación principal de una familia (la del ParentSku) no pasa la validación, sus hermanas nuevas no se crean en ese envío: Homecenter no permite cambiar el ParentSku después y las dejaba como otra familia.
- 🖼️ «Consultar estado remoto» olvida la huella de imágenes si el producto ya no existe en Homecenter (p. ej. eliminado en Seller Center) o si allá no tiene imágenes: al recrearlo o actualizarlo se vuelven a enviar. Si no existe, también limpia el feed, el QC y el último error para que el siguiente envío sea ProductCreate.
- 🔂 Freno al reintento automático: si un SKU rebota de «already used» a «not found» (o al revés), no se reenvía otra vez y queda con un error que explica que el SKU puede estar reservado en Homecenter.

## [1.5.2] - 2026-12-04

### 🐛 Corregido
- 🧾 «Consultar estado remoto» fallaba con «E070: You have corrupt data in your sku seller list»: `SkuSellerList` se envía como arreglo JSON, como pide Seller Center.

## [1.5.1] - 2026-12-04

### ✨ Añadido
- 🔍 «Consultar estado remoto» (pestaña Productos) muestra, sin recargar, lo que tiene Homecenter de cada SKU: estado, QC, stock, precio, oferta e **imágenes** (cantidad y URL), más la respuesta completa de GetProducts, con botón para copiar.

## [1.5.0] - 2026-12-04

### ✨ Añadido
- 🗂️ Pestaña **Categorías equivalentes**: cada categoría de producto de WooCommerce se asocia a una categoría hoja de Homecenter (con buscador, árbol de categorías y aviso si el ID no está en el catálogo). La categoría que se envía se elige así: la del producto → la equivalente de su categoría de WooCommerce (la más específica; si no tiene, la de la categoría madre más cercana) → la categoría por defecto.
- 🏷️ El campo Categoría de la caja Homecenter del producto muestra en gris la categoría que se usará si se deja vacío.

## [1.4.2] - 2026-12-03

### 🐛 Corregido
- ⏳ Un producto con un ProductCreate en curso («En revisión») se tomaba como ya publicado y el siguiente envío salía como ProductUpdate («Invalid SellerSku … not found»). Ahora solo cuenta como publicado cuando Seller Center lo confirma.
- 🚦 La cola no envía un producto mientras su feed anterior sigue en curso, y antes de enviar consulta el estado de los feeds pendientes.
- 🔁 Un ProductUpdate que falla porque el SKU no existe en Seller Center se reencola como ProductCreate.

## [1.4.1] - 2026-12-03

### 🐛 Corregido
- 🏷️ **SellerSku** de menos de 3 caracteres (p. ej. variaciones con SKU «28» en WooCommerce): Seller Center los rechaza con «'28' tiene menos de 3 caracteres». Ahora se envían como SKU del padre + «-» + SKU («JEA-001-28») o, si el padre no tiene SKU, prefijo + ID. El ParentSku del grupo se recalcula solo. Validación antes de enviar si el SKU sigue siendo corto.
- 🔤 Los errores de Seller Center se muestran sin entidades HTML («'28'» en lugar de «&#039;28&#039;»).

## [1.4.0] - 2026-12-03

### ✨ Añadido
- 📋 Feeds: botón «Ver enviado / recibido» en cada feed con el XML enviado, la respuesta al envío y la de FeedStatus (con sangría), y botones para copiar cada parte o todo junto. Se guarda en una opción aparte por feed (sin autoload) y se borra con el feed.
- 📦 Feeds: «Exportar JSON» descarga todos los feeds con lo enviado y lo recibido, la versión del plugin, los ajustes (sin la API Key) y la cola.
- 🧮 Feeds: conteo de productos que no se enviaron por no pasar la validación.

### 🐛 Corregido
- 🎯 Un feed con algunos registros fallidos marcaba **todos** sus productos con error; ahora solo los SKU que Seller Center reporta (si todos los errores traen su SKU). Antes los productos sí creados se reenviaban como ProductCreate y fallaban con «SKU … is already used by another product».
- 🔁 Un ProductCreate que falla porque el SKU ya existe en Seller Center marca el producto como publicado y lo reencola como ProductUpdate.

## [1.3.0] - 2026-12-03

### ✨ Añadido
- 🔎 Filtro por estado en la pestaña Feeds: Todos, En proceso, Finalizados y Con error (con el conteo de cada uno).

### 🔧 Cambiado
- 🚦 Un feed que Seller Center da como «Finished» pero con registros fallidos se muestra como **Error** (con la nota «Seller Center: Finished»). Los estados se muestran en español: En cola, Procesando, Finalizado, Error, Cancelado.

## [1.2.0] - 2026-12-03

### ✨ Añadido
- ✅ Validación antes de enviar: la **marca** debe existir en el catálogo de Homecenter (sin distinguir mayúsculas ni tildes; se envía con la grafía del catálogo) y **Variation** / atributos de variación deben tener al menos 3 caracteres. Los productos que no cumplan se marcan con el error y no gastan un feed.
- ⚠️ Aviso en Conexión si la marca por defecto no está en el catálogo.
- 💸 Ajuste **Descuento máximo %** (por defecto 15): el precio de oferta enviado nunca baja de precio normal − ese porcentaje. Si la oferta de WooCommerce es más profunda se envía el tope; si no, la oferta tal cual. 0 = sin tope.

### 🔧 Cambiado
- 🏷️ `Variation` se envía como el valor de la variación («Negro», «XL»…) y, si tiene menos de 3 caracteres, con el nombre del atributo delante («Talla 28»).

## [1.1.3] - 2026-12-02

### ✨ Añadido
- 🏷️ Ajuste **Variación (productos simples)** (por defecto «Única»): se envía como `Variation` en productos sin variaciones.

### 🔧 Cambiado
- 🖼️ Las imágenes se envían cuando el feed del producto termina bien (antes se enviaban de inmediato y Seller Center respondía «SellerSku not found»).

### 🐛 Corregido
- ❗ Los productos simples fallaban con «Field 'Variation' cannot be empty».
- 🔁 Un `ProductCreate` fallido ya no deja el producto como publicado: el reenvío vuelve a ser `ProductCreate` (antes era `ProductUpdate` y fallaba con «not found»).
- 🖼️ Un feed de imágenes con error borra la huella de imágenes para que se reenvíen (antes no se reintentaban nunca).

## [1.1.2] - 2026-12-02

### ✨ Añadido
- ⚠️ Pestaña **Límites de Homecenter**: reglas que impone Seller Center (feeds asíncronos, imágenes en envío aparte, espera entre envíos, revisión de calidad, categorías y marcas solo de Falabella, datos obligatorios) con botón «Copiar límites».

### 🔧 Cambiado
- 📋 El botón de copiar es común para Tutorial y Límites (`.hcs-copy-btn` con `data-target`).

## [1.1.1] - 2026-12-02

### ✨ Añadido
- ✅ Etiqueta junto a la **API Key** que indica si ya hay una clave guardada («Clave guardada» / «Falta la clave»), sin mostrarla.

### 🔧 Cambiado
- 📘 Tutorial y tooltips con las rutas reales del Seller Center actual: ☰ → Mi cuenta → Usuarios (**Gestión de usuarios**, columnas «Correo electrónico» y «Clave API»), ☰ → Mi cuenta → Mi perfil → **ID del Vendedor**, y la pestaña **Marcas** de Mi perfil.

## [1.1.0] - 2026-12-02

### ✨ Añadido
- ❓ Tooltip de ayuda («?») en cada campo de la pestaña **Conexión** y de la caja **Homecenter** del producto: explica cómo conseguir el valor y qué poner.
- 📘 Pestaña **Tutorial**: paso a paso para conseguir User ID, API Key, Seller ID y país en Seller Center, dónde va cada dato y un resumen para pedirlos; botón «Copiar tutorial» para enviarlo como texto.

## [1.0.1] - 2026-11-12

### ✨ Añadido
- 🚚 Página **Carga Homecenter** en el menú del plugin: sube productos de WooCommerce a Homecenter con filtros, selección, «Cargar en Homecenter», consulta de estado remoto y «Procesar cola ahora». La tabla de productos se comparte con la pestaña **Productos**.

## [1.0.0] - 2026-11-12

### ✨ Añadido
- 🎉 Primera versión: integración WooCommerce ↔ Homecenter (Seller Center Falabella/Sodimac) con URL y credenciales configurables.
- ⚙️ Pestaña **Conexión**: endpoint, User ID/API Key/Seller ID, operador, prueba de conexión, descarga de catálogo (marcas y categorías hoja), valores por defecto y parámetros de sincronización.
- 📦 Pestaña **Productos**: listado/filtrado de productos simples y variables, selección masiva para publicar/actualizar, despublicar y consultar estado remoto en Homecenter.
- 📝 Metabox **Homecenter** en la edición de producto: habilitar publicación, SellerSku, categoría/marca/GTIN/condición/IVA, atributos, mapeo de variaciones y estado por variación.
- 🔁 Cola asíncrona con WP-Cron (cada 5 min) respetando el límite de feeds de Seller Center, consulta de **FeedStatus**, registro de feeds y log técnico.
- 🖼️ Sincronización de imágenes (JPG/PNG, máx. 8) y soporte para productos simples y variables; despublicar envía `Status inactive` y al borrar se encola `ProductRemove`.

### 🛠️ Corregido
- 🔄 Al habilitar por primera vez un producto desde su ficha, o al deshabilitar uno ya publicado, se encola el envío (antes solo quedaba guardado).
- 🧩 Las variaciones de un mismo padre variable viajan juntas en el mismo feed, con el `ParentSku` persistente aunque se reordenen o borren variaciones.
- 🖼️ El feed de imágenes solo se envía si las imágenes cambiaron desde el último envío (huella `images_hash`).
- 🔁 Los errores temporales de Seller Center (red, HTTP 429/5xx, `E003`/`E006`/`E429`) dejan el producto en cola para reintentar en vez de descartarlo.
- 📋 `GetProducts` consulta en bloques de 100 SKU y un lote de productos nunca supera los 1000.
- ✅ Un feed con `FailedRecords > 0` se marca como error aunque `FeedErrors` venga vacío, y los productos sin acción pendiente se descartan de la cola.
- 🏷️ Las variaciones ya no heredan el GTIN del padre (cada una puede tener su propio EAN).

