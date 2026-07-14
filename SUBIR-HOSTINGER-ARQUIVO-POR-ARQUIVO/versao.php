<?php
/**
 * TESTE DE UPLOAD — envie SÓ este arquivo para public_html primeiro.
 * Acesse: https://whitesmoke-koala-591025.hostingersite.com/versao.php
 */
header('Content-Type: application/json; charset=utf-8');

$root = __DIR__;
$config = is_file($root . '/config.php') ? (require $root . '/config.php') : [];

$arquivos = [
    'index.php' => is_file($root . '/index.php'),
    'config.php' => is_file($root . '/config.php'),
    'lib/bootstrap.php' => is_file($root . '/lib/bootstrap.php'),
    'lib/PcServerLauncher.php' => is_file($root . '/lib/PcServerLauncher.php'),
    'views/camera_starting.php' => is_file($root . '/views/camera_starting.php'),
    'views/terms_pc_server.php' => is_file($root . '/views/terms_pc_server.php'),
    'static/js/auth.js' => is_file($root . '/static/js/auth.js'),
];

$indexNovo = is_file($root . '/index.php')
    && str_contains((string) file_get_contents($root . '/index.php'), 'is_pc_server_mode');

$telaNova = is_file($root . '/views/camera_starting.php')
    && str_contains((string) file_get_contents($root . '/views/camera_starting.php'), 'Conectando ao seu PC');

$modo = $config['camera_mode'] ?? 'NAO_DEFINIDO';

if ($indexNovo && $telaNova && $modo === 'pc_server') {
    $mensagem = 'Sistema NOVO (pc_server) — faça login e teste o fluxo automático';
} elseif ($indexNovo || $telaNova) {
    $mensagem = 'Atualização PARCIAL — continue enviando os arquivos do LEIA-ME.txt';
} else {
    $mensagem = 'Sistema ANTIGO ainda — continue o patch arquivo por arquivo';
}

$faltando = array_keys(array_filter($arquivos, fn($ok) => !$ok));

echo json_encode([
    'ok' => true,
    'versao' => 'pc_server',
    'mensagem' => $mensagem,
    'camera_mode' => $modo,
    'index_novo' => $indexNovo,
    'tela_nova' => $telaNova,
    'arquivos' => $arquivos,
    'faltando' => $faltando,
    'pasta_servidor' => $root,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
