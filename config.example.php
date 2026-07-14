<?php

// Copie para config.php e preencha com seus dados.

$siteUrl = 'https://seu-site.hostingersite.com';
$modoPublico = true;
$cameraMode = 'pc_server';
$cameraIpRemoto = '';

$dbHost = 'localhost';
$dbPort = 3306;
$dbName = 'seu_banco';
$dbUser = 'seu_usuario';
$dbPass = 'SUA_SENHA_AQUI';

$adminUser = 'admin';
$adminPass = 'ALTERE_A_SENHA';

$iaCameraExe = 'C:/caminho/IA CAMERA/dist/main/main.exe';
$iaCameraDir = 'C:/caminho/IA CAMERA/dist/main';
$iaCameraPython = 'C:/caminho/IA CAMERA/dashboard.py';
$iaCameraPythonDir = 'C:/caminho/IA CAMERA';

$rodandoLocal = PHP_OS_FAMILY === 'Windows' && is_file($iaCameraExe);
$isLocalDev = $rodandoLocal || (php_sapi_name() === 'cli-server');

if ($isLocalDev) {
    $siteUrl = 'http://127.0.0.1:8080';
    $modoPublico = false;
    $dbDriver = 'sqlite';
    $dbPath = __DIR__ . '/data/horyzon_local.db';
} else {
    $dbDriver = 'mysql';
    $dbPath = null;
}

$pcServerAutoStart = PHP_OS_FAMILY === 'Windows' && is_file(__DIR__ . '/iniciar_acesso_publico.bat');
$pcSyncSecret = 'hzs_sync_' . substr(hash('sha256', 'altere-esta-chave-secreta'), 0, 24);

return [
    'secret_key' => 'hzs_' . hash('sha256', 'altere-esta-chave-secreta'),
    'site_url' => rtrim($siteUrl, '/'),
    'modo_publico' => $modoPublico,
    'camera_mode' => $cameraMode,
    'camera_api_base' => $cameraIpRemoto ?: 'http://127.0.0.1:5000',
    'camera_proxy_prefix' => '/api/camera',
    'camera_auto_start' => [
        'enabled' => $rodandoLocal,
        'exe_path' => $iaCameraExe,
        'exe_work_dir' => $iaCameraDir,
        'python_script' => $iaCameraPython,
        'python_work_dir' => $iaCameraPythonDir,
        'python_bin' => 'python',
        'startup_wait_seconds' => 90,
        'poll_interval_seconds' => 2,
    ],
    'pc_server' => [
        'local_pc_server' => $isLocalDev,
        'auto_start_bat' => $pcServerAutoStart,
        'public_bat' => __DIR__ . '/iniciar_acesso_publico.bat',
        'cloudflared_path' => __DIR__ . '/bin/cloudflared.exe',
        'tunnel_url_file' => __DIR__ . '/data/tunnel_url.txt',
        'tunnel_log_file' => __DIR__ . '/data/tunnel_err.log',
        'startup_wait_seconds' => 90,
        'poll_interval_seconds' => 2,
        'local_agent_url' => 'http://127.0.0.1:8765',
        'sync_secret' => $pcSyncSecret,
    ],
    'database' => [
        'driver' => $dbDriver,
        'path' => $dbPath,
        'host' => $dbHost,
        'port' => $dbPort,
        'name' => $dbName,
        'user' => $dbUser,
        'password' => $dbPass,
        'charset' => 'utf8mb4',
    ],
    'admin' => [
        'username' => $adminUser,
        'password' => $adminPass,
    ],
];
