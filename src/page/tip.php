<?php

/**
 * Ícono «?» con un tooltip (CSS puro, se abre al pasar el mouse o con el teclado).
 *
 * @param string $text Texto de ayuda: cómo conseguir o qué poner en el campo.
 * @return string HTML escapado.
 */
function HCS_tip($text)
{
    return '<span class="hcs-tip dashicons dashicons-editor-help" tabindex="0" role="img" aria-label="' . esc_attr($text) . '" data-tip="' . esc_attr($text) . '"></span>';
}
