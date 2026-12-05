/* Homecenter Sync — admin (ES5 + jQuery). Datos de PHP en window.HCS_ADMIN. */
jQuery(function ($) {
    var $page = $('.hcs-page');
    var $metabox = $('.hcs-metabox');

    function postSettings(action, data, onDone, selector) {
        var $msg = $(selector || '#hcs-connection-message');
        if (!$msg.length || !$msg.is(':visible')) {
            $msg = $('#hcs-feeds-message');
        }
        $msg.removeClass('is-error is-ok').text(HCS_ADMIN.processing || 'Procesando…');
        $.post(HCS_ADMIN.ajax, $.extend({
            action: action,
            nonce: HCS_ADMIN.nonce_settings
        }, data || {})).done(function (res) {
            var ok = res && res.success;
            var msg = ok ? (res.data && res.data.message ? res.data.message : 'Listo.') : (res && res.data ? res.data : HCS_ADMIN.error);
            $msg.toggleClass('is-ok', !!ok).toggleClass('is-error', !ok).text(msg);
            if (ok && res.data && typeof res.data.pending !== 'undefined') {
                $('.hcs-queue-count, #hcs-queue-count').text(res.data.pending);
            }
            if (onDone) {
                onDone(res);
            }
        }).fail(function () {
            $msg.addClass('is-error').text(HCS_ADMIN.error || 'Error de conexión.');
        });
    }

    if ($page.length) {
        $page.on('click', '.nav-tab', function () {
            $('#hcs-tab').val($(this).data('tab'));
        });

        $('#hcs-test').on('click', function (e) {
            e.preventDefault();
            postSettings('hcs_test');
        });
        $('#hcs-catalog').on('click', function (e) {
            e.preventDefault();
            postSettings('hcs_catalog', {}, function (res) {
                if (res && res.success) {
                    window.location.reload();
                }
            });
        });
        $('#hcs-process').on('click', function (e) {
            e.preventDefault();
            postSettings('hcs_process', {}, function (res) {
                if (res && res.success) {
                    window.setTimeout(function () { window.location.reload(); }, 800);
                }
            }, '#hcs-connection-message');
        });
        $('#hcs-process-carga').on('click', function (e) {
            e.preventDefault();
            postSettings('hcs_process', {}, function (res) {
                if (res && res.success) {
                    window.setTimeout(function () { window.location.reload(); }, 800);
                }
            }, '#hcs-carga-message');
        });
        $('#hcs-process-feeds, #hcs-poll-feeds').on('click', function (e) {
            e.preventDefault();
            var action = $(this).attr('id') === 'hcs-poll-feeds' ? 'hcs_poll' : 'hcs_process';
            postSettings(action, {}, function (res) {
                if (res && res.success) {
                    window.setTimeout(function () { window.location.reload(); }, 800);
                }
            }, '#hcs-feeds-message');
        });

        $('#hcs-check-all').on('change', function () {
            $('.hcs-check').prop('checked', $(this).is(':checked'));
        });

        $('.hcs-bulk').on('click', function (e) {
            e.preventDefault();
            var $button = $(this);
            var action = $button.data('action');
            var ids = [];
            $('.hcs-check:checked').each(function () {
                ids.push($(this).val());
            });
            var scope = $('#hcs-scope-filtered').is(':checked') ? 'filtered' : 'selected';
            var $msg = $('#' + ($button.data('message') || 'hcs-products-message'));
            if (!ids.length && scope !== 'filtered') {
                $msg.addClass('is-error').removeClass('is-ok').text('Selecciona al menos un producto o marca "Aplicar a todos los resultados del filtro".');
                return;
            }
            if (action === 'deactivate' && !window.confirm(HCS_ADMIN.confirm_deactivate || '¿Despublicar en Homecenter?')) {
                return;
            }
            $msg.removeClass('is-error is-ok').text(HCS_ADMIN.processing || 'Procesando…');

            var params = window.location.search ? window.location.search.substring(1) : '';
            var data = {
                action: 'hcs_queue',
                nonce: HCS_ADMIN.nonce_products,
                do: action === 'remote' ? '' : action,
                scope: scope
            };
            if (action === 'remote') {
                data.action = 'hcs_remote';
            }
            $.each(ids, function (i, id) { data['ids[' + i + ']'] = id; });
            if (scope === 'filtered' && params) {
                params.split('&').forEach(function (pair) {
                    var parts = pair.split('=');
                    if (parts.length >= 1 && parts[0]) {
                        var key = decodeURIComponent(parts[0]);
                        var val = parts.length > 1 ? decodeURIComponent(parts.slice(1).join('=').replace(/\+/g, ' ')) : '';
                        if (key !== 'page' && key !== 'tab' && typeof data[key] === 'undefined') {
                            data[key] = val;
                        }
                    }
                });
            }
            $.post(HCS_ADMIN.ajax, data).done(function (res) {
                var ok = res && res.success;
                var msg = ok ? (res.data && res.data.message ? res.data.message : 'Listo.') : (res && res.data ? res.data : HCS_ADMIN.error);
                $msg.toggleClass('is-ok', !!ok).toggleClass('is-error', !ok).text(msg);
                if (ok && res.data && typeof res.data.pending !== 'undefined') {
                    $('.hcs-queue-count, #hcs-queue-count').text(res.data.pending);
                }
                if (ok && res.data && res.data.detail) {
                    // Consultar en Homecenter: se muestra lo que hay allá (sin recargar) para copiarlo.
                    $('#hcs-remote-detail').remove();
                    var $box = $('<div id="hcs-remote-detail" class="hcs-remote-detail"></div>');
                    $box.append($('<p></p>')
                        .append($('<button type="button" class="button button-primary hcs-copy-btn" data-target="hcs-remote-pre">Copiar resultado</button>'))
                        .append(' <span class="hcs-copy-message hcs-inline-message"></span>'));
                    $box.append($('<pre id="hcs-remote-pre" class="hcs-feed-pre"></pre>').text(res.data.detail));
                    $msg.after($box);
                } else if (ok) {
                    window.setTimeout(function () { window.location.reload(); }, 900);
                }
            }).fail(function () {
                $msg.addClass('is-error').text(HCS_ADMIN.error || 'Error de conexión.');
            });
        });
    }

    if ($metabox.length) {
        $metabox.on('click', '.hcs-product-action', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var action = $btn.data('action');
            var id = $btn.data('id');
            if (action === 'deactivate' && !window.confirm(HCS_ADMIN.confirm_deactivate || '¿Despublicar en Homecenter?')) {
                return;
            }
            var $msg = $metabox.find('.hcs-message[data-for="' + id + '"]');
            $msg.removeClass('is-error is-ok').text(HCS_ADMIN.processing || 'Procesando…');
            $.post(HCS_ADMIN.ajax, {
                action: 'hcs_queue',
                nonce: HCS_ADMIN.nonce,
                do: action === 'publish' ? 'publish' : action,
                'ids[0]': id
            }).done(function (res) {
                var ok = res && res.success;
                var msg = ok ? (res.data && res.data.message ? res.data.message : 'Listo.') : (res && res.data ? res.data : HCS_ADMIN.error);
                $msg.toggleClass('is-ok', !!ok).toggleClass('is-error', !ok).text(msg);
                if (ok) {
                    window.setTimeout(function () { window.location.reload(); }, 900);
                }
            }).fail(function () {
                $msg.addClass('is-error').text(HCS_ADMIN.error || 'Error de conexión.');
            });
        });
    }
    // Tutorial / Límites: copia el texto de data-target como texto plano.
    // Filtro de feeds por estado (pestaña Feeds).
    $(document).on('click', '.hcs-feed-filter a', function (e) {
        e.preventDefault();
        var state = $(this).data('state');
        var $rows = $('.hcs-feeds-table tbody tr[data-state]');
        $('.hcs-feed-detail-row').remove();
        $('.hcs-feed-filter a').removeClass('current');
        $(this).addClass('current');
        $rows.each(function () {
            $(this).toggle(state === 'all' || $(this).data('state') === state);
        });
        $('.hcs-feed-empty').prop('hidden', $rows.filter(':visible').length > 0 || !$rows.length);
    });

    // Feeds: borrar el historial de feeds terminados (no toca los productos).
    $(document).on('click', '#hcs-clear-feeds', function (e) {
        e.preventDefault();
        if (!window.confirm('¿Borrar el historial de feeds terminados (con lo enviado y recibido)? Los productos siguen vinculados a Homecenter y los feeds en curso se conservan. Si lo necesitas, exporta antes el JSON.')) {
            return;
        }
        postSettings('hcs_feeds_clear', {}, function (res) {
            if (res && res.success) {
                window.setTimeout(function () { window.location.reload(); }, 800);
            }
        }, '#hcs-feeds-message');
    });

    // Categorías / marcas equivalentes: filtro por nombre del término de WooCommerce.
    $(document).on('input', '#hcs-map-filter, #hcs-brand-filter', function () {
        var q = $.trim($(this).val()).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        $(this).closest('form').find('.hcs-map-table tbody tr[data-name]').each(function () {
            $(this).toggle(!q || String($(this).data('name')).indexOf(q) !== -1);
        });
    });

    // Detalle de un feed: lo enviado y lo recibido, con botones para copiar.
    var hcs_detail_n = 0;
    $(document).on('click', '.hcs-feed-detail', function (e) {
        e.preventDefault();
        var $tr = $(this).closest('tr');
        var $next = $tr.next('.hcs-feed-detail-row');
        if ($next.length) {
            $next.remove();
            return;
        }
        hcs_detail_n++;
        var base = 'hcs-fd-' + hcs_detail_n;
        var $cell = $('<td colspan="6"></td>').text(HCS_ADMIN.processing || 'Procesando…');
        var $row = $('<tr class="hcs-feed-detail-row"></tr>').append($cell);
        $tr.after($row);
        $.post(HCS_ADMIN.ajax, {
            action: 'hcs_feed_detail',
            nonce: HCS_ADMIN.nonce_settings,
            id: $(this).data('id')
        }).done(function (res) {
            if (!res || !res.success) {
                $cell.addClass('hcs-error').text(res && res.data ? res.data : HCS_ADMIN.error);
                return;
            }
            var parts = [
                ['request', 'Enviado'],
                ['response', 'Respuesta al envío'],
                ['status_response', 'Respuesta de FeedStatus']
            ];
            $cell.empty();
            var $bar = $('<p class="hcs-feed-detail-bar"></p>');
            $bar.append($('<button type="button" class="button button-primary hcs-copy-btn"></button>').attr('data-target', base + '-all').text('Copiar todo'));
            $.each(parts, function (i, part) {
                $bar.append(' ').append($('<button type="button" class="button hcs-copy-btn"></button>').attr('data-target', base + '-' + part[0]).text('Copiar ' + part[1].toLowerCase()));
            });
            $bar.append(' ').append('<span class="hcs-copy-message hcs-inline-message"></span>');
            $cell.append($bar);
            $cell.append($('<pre hidden></pre>').attr('id', base + '-all').text(res.data.all));
            var $grid = $('<div class="hcs-feed-detail-grid"></div>');
            $.each(parts, function (i, part) {
                $grid.append($('<div></div>')
                    .append($('<strong></strong>').text(part[1]))
                    .append($('<pre class="hcs-feed-pre"></pre>').attr('id', base + '-' + part[0]).text(res.data[part[0]])));
            });
            $cell.append($grid);
        }).fail(function () {
            $cell.addClass('hcs-error').text(HCS_ADMIN.error || 'Error de conexión.');
        });
    });

    $(document).on('click', '.hcs-copy-btn', function (e) {
        e.preventDefault();
        var el = document.getElementById($(this).data('target'));
        var $msg = $(this).siblings('.hcs-copy-message');
        if (!el) {
            return;
        }
        var text = el.tagName === 'PRE' ? (el.textContent || '') : (el.innerText || el.textContent || '').replace(/\n{3,}/g, '\n\n');
        function done(ok) {
            $msg.toggleClass('is-ok', ok).toggleClass('is-error', !ok)
                .text(ok ? 'Copiado. Pégalo en un correo o mensaje.' : 'No se pudo copiar; selecciona el texto y cópialo a mano.');
        }
        function fallback() {
            var $area = $('<textarea readonly style="position:absolute;left:-9999px;top:0"></textarea>').val(text).appendTo('body');
            $area[0].select();
            var ok = false;
            try {
                ok = document.execCommand('copy');
            } catch (err) {
                ok = false;
            }
            $area.remove();
            done(ok);
        }
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(function () { done(true); }, fallback);
        } else {
            fallback();
        }
    });
    // ── Select con buscador (src/page/category-select.php): categorías y marcas ──
    // Busca por ID, nombre o ruta; sin tildes ni mayúsculas; varias palabras en
    // cualquier orden. Solo guarda valores del catálogo (campo oculto .hcs-combo-value).
    var hcs_cat = {};
    var HCS_COMBO_MAX = 60;

    function hcsNorm(text) {
        return String(text || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/\s+/g, ' ');
    }

    function hcsEsc(text) {
        return String(text).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function hcsSource($combo) {
        return String($combo.data('source') || 'category');
    }

    function hcsCategories(source) {
        source = source || 'category';
        if (hcs_cat[source]) {
            return hcs_cat[source];
        }
        var data = { list: [], byId: {}, byNorm: {} };
        var raw = [];
        try {
            raw = JSON.parse($('#hcs-combo-data-' + source).text() || '[]');
        } catch (err) {
            raw = [];
        }
        $.each(raw, function (i, row) {
            var path = String(row[1] || '');
            var parts = path.split(' > ');
            var item = {
                id: String(row[0]),
                nId: hcsNorm(row[0]),
                path: path,
                leaf: parts[parts.length - 1],
                nPath: hcsNorm(path),
                nLeaf: hcsNorm(parts[parts.length - 1])
            };
            data.list.push(item);
            data.byId[item.id] = item;
            data.byNorm[item.nId] = item;
        });
        hcs_cat[source] = data;
        return data;
    }

    // Puntaje: ID exacto > ID que empieza > nombre de la hoja (exacto, empieza,
    // contiene) > ruta. Todas las palabras deben aparecer en el ID o la ruta.
    function hcsSearch(query, source) {
        var data = hcsCategories(source);
        var q = hcsNorm($.trim(query));
        if (!q) {
            return { items: data.list.slice(0, HCS_COMBO_MAX), total: data.list.length, words: [] };
        }
        var words = q.split(' ');
        var found = [];
        $.each(data.list, function (i, item) {
            var score = 0;
            var ok = true;
            $.each(words, function (j, w) {
                var inId = item.nId.indexOf(w) === 0;
                var inPath = item.nPath.indexOf(w) !== -1;
                if (!inId && !inPath) {
                    ok = false;
                    return false;
                }
                if (item.nId === w) {
                    score += 1000;
                } else if (inId) {
                    score += 300;
                }
                if (item.nLeaf === w) {
                    score += 200;
                } else if (item.nLeaf.indexOf(w) === 0) {
                    score += 120;
                } else if (item.nLeaf.indexOf(w) !== -1) {
                    score += 80;
                } else if ((' ' + item.nPath).indexOf(' ' + w) !== -1) {
                    score += 30;
                } else if (inPath) {
                    score += 10;
                }
            });
            if (ok) {
                if (item.nLeaf === q) {
                    score += 500;
                }
                found.push({ item: item, score: score - item.path.length / 1000 });
            }
        });
        found.sort(function (a, b) { return b.score - a.score; });
        return {
            items: $.map(found.slice(0, HCS_COMBO_MAX), function (f) { return f.item; }),
            total: found.length,
            words: words
        };
    }

    // Resalta las palabras buscadas (comparando sin tildes, conservando el texto original).
    function hcsMark(text, words) {
        if (!words.length) {
            return hcsEsc(text);
        }
        var norm = String(text).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        if (norm.length !== String(text).length) {
            return hcsEsc(text); // letras que cambian de largo al normalizar: sin resaltado
        }
        var marks = [];
        var k;
        for (k = 0; k < norm.length; k++) {
            marks.push(false);
        }
        $.each(words, function (i, w) {
            var from = 0;
            var at = norm.indexOf(w, from);
            while (w && at !== -1) {
                for (k = at; k < at + w.length; k++) {
                    marks[k] = true;
                }
                from = at + w.length;
                at = norm.indexOf(w, from);
            }
        });
        // normalize('NFD') + quitar tildes conserva la longitud de cada letra (á → a).
        var out = '';
        var open = false;
        for (k = 0; k < text.length; k++) {
            if (marks[k] && !open) {
                out += '<mark>';
                open = true;
            } else if (!marks[k] && open) {
                out += '</mark>';
                open = false;
            }
            out += hcsEsc(text.charAt(k));
        }
        return out + (open ? '</mark>' : '');
    }

    function hcsComboRender($combo, query) {
        var source = hcsSource($combo);
        var $list = $combo.find('.hcs-combo-list');
        var res = hcsSearch(query, source);
        var current = $combo.find('.hcs-combo-value').val();
        var html = '';
        if (!hcsCategories(source).list.length) {
            html = '<li class="hcs-combo-empty">No hay catálogo: descárgalo en Conexión → «Actualizar marcas y categorías».</li>';
        } else if (!res.items.length) {
            html = '<li class="hcs-combo-empty">Sin resultados para «' + hcsEsc(query) + '».</li>';
        } else {
            $.each(res.items, function (i, item) {
                var parts = item.path.split(' > ');
                var parent = parts.slice(0, -1).join(' › ');
                html += '<li role="option" class="hcs-combo-option' + (item.id === current ? ' is-selected' : '') + '" data-id="' + hcsEsc(item.id) + '">' +
                    '<span class="hcs-combo-leaf">' + hcsMark(item.leaf, res.words) + '</span>' +
                    (source === 'category' ? '<span class="hcs-combo-id">' + hcsMark(item.id, res.words) + '</span>' : '') +
                    (parent ? '<span class="hcs-combo-path">' + hcsMark(parent, res.words) + '</span>' : '') +
                    '</li>';
            });
            if (res.total > res.items.length) {
                html += '<li class="hcs-combo-more">' + res.items.length + ' de ' + res.total + ' resultados: escribe más para acotar.</li>';
            }
        }
        $list.html(html).prop('hidden', false);
        $combo.find('.hcs-combo-input').attr('aria-expanded', 'true');
        $list.find('.hcs-combo-option').first().addClass('is-active');
    }

    function hcsComboClose($combo) {
        $combo.find('.hcs-combo-list').prop('hidden', true).empty();
        $combo.find('.hcs-combo-input').attr('aria-expanded', 'false');
    }

    function hcsComboLabel(id, source) {
        if (source === 'brand') {
            return id;
        }
        var item = hcsCategories(source).byId[id];
        return item ? item.id + ' — ' + item.path : id;
    }

    function hcsComboSet($combo, id) {
        $combo.find('.hcs-combo-value').val(id).trigger('change');
        $combo.find('.hcs-combo-input').val(id ? hcsComboLabel(id, hcsSource($combo)) : '');
        $combo.find('.hcs-combo-clear').prop('hidden', !id);
        hcsComboClose($combo);
    }

    // Al salir sin elegir: vacío = sin categoría; un ID exacto del catálogo se acepta;
    // cualquier otro texto vuelve a la categoría que había.
    function hcsComboCommit($combo) {
        var source = hcsSource($combo);
        var text = $.trim($combo.find('.hcs-combo-input').val());
        var current = $combo.find('.hcs-combo-value').val();
        var exact = hcsCategories(source).byNorm[hcsNorm(text)];
        if (!text) {
            hcsComboSet($combo, '');
        } else if (exact) {
            hcsComboSet($combo, exact.id);
        } else {
            $combo.find('.hcs-combo-input').val(current ? hcsComboLabel(current, source) : '');
            hcsComboClose($combo);
        }
    }

    var hcs_combo_timer = null;
    $(document).on('focus', '.hcs-combo-input', function () {
        var $combo = $(this).closest('[data-hcs-combo]');
        this.select();
        hcsComboRender($combo, '');
    });
    $(document).on('input', '.hcs-combo-input', function () {
        var $combo = $(this).closest('[data-hcs-combo]');
        var q = $(this).val();
        window.clearTimeout(hcs_combo_timer);
        hcs_combo_timer = window.setTimeout(function () { hcsComboRender($combo, q); }, 60);
    });
    $(document).on('keydown', '.hcs-combo-input', function (e) {
        var $combo = $(this).closest('[data-hcs-combo]');
        var $list = $combo.find('.hcs-combo-list');
        var $opts = $list.find('.hcs-combo-option');
        var $active = $opts.filter('.is-active');
        var idx = $opts.index($active);
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if ($list.prop('hidden')) {
                hcsComboRender($combo, $(this).val());
                return;
            }
            idx = e.key === 'ArrowDown' ? Math.min($opts.length - 1, idx + 1) : Math.max(0, idx - 1);
            $opts.removeClass('is-active');
            var el = $opts.eq(idx).addClass('is-active').get(0);
            if (el) {
                el.scrollIntoView({ block: 'nearest' });
            }
        } else if (e.key === 'Enter') {
            if (!$list.prop('hidden')) {
                e.preventDefault(); // que Enter no envíe el formulario
                if ($active.length) {
                    hcsComboSet($combo, String($active.data('id')));
                } else {
                    hcsComboCommit($combo);
                }
            }
        } else if (e.key === 'Escape') {
            if (!$list.prop('hidden')) {
                e.preventDefault();
                hcsComboCommit($combo);
            }
        } else if (e.key === 'Tab') {
            hcsComboCommit($combo);
        }
    });
    $(document).on('mousedown', '.hcs-combo-option', function (e) {
        e.preventDefault(); // evita el blur antes del clic
        hcsComboSet($(this).closest('[data-hcs-combo]'), String($(this).data('id')));
    });
    $(document).on('mousemove', '.hcs-combo-option', function () {
        $(this).addClass('is-active').siblings().removeClass('is-active');
    });
    $(document).on('blur', '.hcs-combo-input', function () {
        var $combo = $(this).closest('[data-hcs-combo]');
        window.setTimeout(function () {
            if (!$combo.find('.hcs-combo-list').prop('hidden')) {
                hcsComboCommit($combo);
            }
        }, 150);
    });
    $(document).on('click', '.hcs-combo-clear', function (e) {
        e.preventDefault();
        var $combo = $(this).closest('[data-hcs-combo]');
        hcsComboSet($combo, '');
        $combo.find('.hcs-combo-input').trigger('focus');
    });
    // ── Cargar por CSV de SKU (tabla de productos) ──
    // Lee el archivo en el navegador, el servidor resuelve los SKU (HCS_SKU_LIST)
    // y la página se recarga con «csv=1»: solo esos productos, ya seleccionados.
    function hcsUrlWith(params) {
        var url = new window.URL(window.location.href);
        $.each(params, function (key, value) {
            if (value === null) {
                url.searchParams['delete'](key);
            } else {
                url.searchParams.set(key, value);
            }
        });
        return url.toString();
    }

    $(document).on('click', '.hcs-sku-csv-open', function (e) {
        e.preventDefault();
        $(this).siblings('.hcs-sku-csv-file').val('').trigger('click');
    });

    $(document).on('change', '.hcs-sku-csv-file', function () {
        var file = this.files && this.files[0];
        var $msg = $('#' + ($(this).siblings('.hcs-sku-csv-open').data('message') || 'hcs-products-message'));
        if (!file) {
            return;
        }
        if (file.size > 2097152) {
            $msg.addClass('is-error').removeClass('is-ok').text('El archivo pesa más de 2 MB.');
            return;
        }
        $msg.removeClass('is-error is-ok').text('Leyendo ' + file.name + '…');
        var reader = new window.FileReader();
        reader.onload = function () {
            $.post(HCS_ADMIN.ajax, {
                action: 'hcs_sku_list',
                nonce: HCS_ADMIN.nonce_products,
                file: file.name,
                text: String(reader.result || '')
            }).done(function (res) {
                if (res && res.success) {
                    $msg.addClass('is-ok').removeClass('is-error').text(res.data.message + ' Cargando la tabla…');
                    window.location.href = hcsUrlWith({ csv: '1', paged: null, s: null, hc: null, type: null });
                } else {
                    $msg.addClass('is-error').removeClass('is-ok').text(res && res.data ? res.data : HCS_ADMIN.error);
                }
            }).fail(function () {
                $msg.addClass('is-error').removeClass('is-ok').text(HCS_ADMIN.error);
            });
        };
        reader.onerror = function () {
            $msg.addClass('is-error').removeClass('is-ok').text('No se pudo leer el archivo.');
        };
        reader.readAsText(file);
    });

    $(document).on('click', '.hcs-sku-csv-clear', function (e) {
        e.preventDefault();
        var href = $(this).attr('href');
        $.post(HCS_ADMIN.ajax, { action: 'hcs_sku_list', nonce: HCS_ADMIN.nonce_products, clear: 1 }).always(function () {
            window.location.href = href;
        });
    });

    // Con lista CSV todas las filas vienen marcadas: refleja el «marcar todo».
    if ($('.hcs-sku-csv-notice').length && $('.hcs-check').length && !$('.hcs-check:not(:checked)').length) {
        $('#hcs-check-all').prop('checked', true);
    }
});
