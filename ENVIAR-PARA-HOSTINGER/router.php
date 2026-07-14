<?php

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');

$directPhp = ['versao.php', 'check.php', 'instalar.php'];
$base = ltrim($uri, '/');
if (in_array($base, $directPhp, true) && is_file(__DIR__ . '/' . $base)) {
    return false;
}

// Apenas arquivos estáticos (CSS/JS) são servidos diretamente
if (str_starts_with($uri, '/static/') && file_exists(__DIR__ . $uri)) {
    return false;
}

require __DIR__ . '/index.php';
