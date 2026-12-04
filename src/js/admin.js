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

    // Categorías equivalentes: filtro por nombre de la categoría de WooCommerce.
    $(document).on('input', '#hcs-map-filter', function () {
        var q = $.trim($(this).val()).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        $('.hcs-map-table tbody tr[data-name]').each(function () {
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
});
