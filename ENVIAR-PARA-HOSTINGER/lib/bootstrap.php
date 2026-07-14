<?php

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/CameraProxy.php';
require_once __DIR__ . '/CameraLauncher.php';
require_once __DIR__ . '/PcServerLauncher.php';
require_once __DIR__ . '/CameraSystem.php';

$config = require dirname(__DIR__) . '/config.php';

session_name('horyzon_session');
if (!empty($config['modo_publico'])) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
session_start();

function restart_session(): void
{
    $config = app_config();
    destroy_session();
    session_name('horyzon_session');
    if (!empty($config['modo_publico'])) {
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    session_start();
}

try {
    Database::init($config);
} catch (PDOException $e) {
    http_response_code(500);
    $isApi = str_starts_with(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/api/');
    if ($isApi) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Erro de conexão com MySQL. Verifique config.php'], JSON_UNESCAPED_UNICODE);
    } else {
        echo '<h1>Erro de banco de dados</h1><p>Não foi possível conectar ao MySQL. Edite <code>config.php</code> com host, usuário, senha e nome do banco.</p>';
        echo '<p><small>' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</small></p>';
    }
    exit;
}

function app_config(): array
{
    global $config;
    return $config;
}

function json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function redirect(string $path): void
{
    header('Location: ' . $path);
    exit;
}

function destroy_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}

function is_api_request(): bool
{
    return str_starts_with(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/api/');
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    return Database::getUserById((int) $_SESSION['user_id']);
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Não autenticado.'], 401);
        }
        redirect('/login');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if (!$user['is_admin']) {
        if (is_api_request()) {
            json_response(['ok' => false, 'error' => 'Acesso restrito ao administrador.'], 403);
        }
        redirect('/dashboard');
    }
    return $user;
}

function require_approved(): array
{
    $user = require_login();
    if ($user['is_admin']) {
        return $user;
    }
    if ($user['is_blocked']) {
        redirect('/blocked');
    }
    if (!$user['is_approved']) {
        redirect('/pending');
    }
    return $user;
}

function check_camera_access(): array
{
    $user = current_user();
    if (!$user) {
        json_response(['ok' => false, 'error' => 'Não autenticado.'], 401);
    }
    if (!$user['is_admin']) {
        if ($user['is_blocked']) {
            json_response(['ok' => false, 'error' => 'Acesso bloqueado pelo administrador.'], 403);
        }
        if (!$user['is_approved']) {
            json_response(['ok' => false, 'error' => 'Aguardando liberação do administrador.'], 403);
        }
    }
    return $user;
}

function serialize_user(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'username' => $user['username'],
        'email' => $user['email'],
        'full_name' => $user['full_name'],
        'phone_ip' => $user['phone_ip'] ?? '',
        'phone_port' => (int) ($user['phone_port'] ?? 8080),
        'pc_server_terms_accepted' => !empty($user['pc_server_terms_accepted_at']),
        'pc_server_url' => $user['pc_server_url'] ?? '',
        'is_admin' => (bool) $user['is_admin'],
        'is_approved' => (bool) $user['is_approved'],
        'is_blocked' => (bool) $user['is_blocked'],
        'created_at' => $user['created_at'],
        'updated_at' => $user['updated_at'],
    ];
}

function render(string $view, array $data = []): void
{
    extract($data);
    require dirname(__DIR__) . '/views/' . $view . '.php';
}

function init_admin(): void
{
    $config = app_config();
    $admin = Database::getUserByUsername($config['admin']['username']);
    $phpHash = password_hash($config['admin']['password'], PASSWORD_DEFAULT);

    if (!$admin) {
        Database::createUser(
            $config['admin']['username'],
            'admin@horyzon.security',
            $phpHash,
            'Administrador',
            true,
            true
        );
        return;
    }

    if (str_starts_with($admin['password_hash'], 'pbkdf2:') || str_starts_with($admin['password_hash'], 'scrypt:')) {
        Database::updatePassword((int) $admin['id'], $phpHash);
    }
}

function ensure_test_user(): void
{
    $user = Database::getUserByUsername('teste');
    $hash = password_hash('teste123', PASSWORD_DEFAULT);

    if (!$user) {
        Database::createUser('teste', 'teste@horyzon.security', $hash, 'Usuario Teste', false, true);
        return;
    }

    if (str_starts_with($user['password_hash'], 'pbkdf2:') || str_starts_with($user['password_hash'], 'scrypt:')) {
        Database::updatePassword((int) $user['id'], $hash);
    }
    Database::updateUserStatus((int) $user['id'], true, false);
}

function get_json_body(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);
    return is_array($data) ? $data : [];
}

function is_native_camera_mode(): bool
{
    return (app_config()['camera_mode'] ?? 'native') === 'native';
}

function is_pc_server_mode(): bool
{
    return (app_config()['camera_mode'] ?? '') === 'pc_server';
}

function config_for_user(?array $user): array
{
    $config = app_config();
    if ($user && is_pc_server_mode()) {
        if (is_local_pc_server()) {
            $config['camera_api_base'] = rtrim($config['camera_api_base'] ?? 'http://127.0.0.1:5000', '/');
        } else {
            $url = trim($user['pc_server_url'] ?? '');
            if ($url === '') {
                $detected = detect_tunnel_url_from_disk();
                if ($detected) {
                    $url = $detected;
                }
            }
            if ($url !== '') {
                $config['camera_api_base'] = rtrim($url, '/');
            }
        }
    }
    return $config;
}

function is_local_pc_server(): bool
{
    return !empty(app_config()['pc_server']['local_pc_server']);
}

function detect_tunnel_url_from_disk(): ?string
{
    $cfg = app_config()['pc_server'] ?? [];
    $urlFile = $cfg['tunnel_url_file'] ?? '';
    if ($urlFile && is_file($urlFile)) {
        $url = trim((string) file_get_contents($urlFile));
        if ($url !== '' && preg_match('#^https?://#i', $url)) {
            return rtrim($url, '/');
        }
    }

    $logFile = $cfg['tunnel_log_file'] ?? '';
    if ($logFile && is_file($logFile)) {
        if (preg_match('#https://[a-z0-9-]+\.trycloudflare\.com#i', (string) file_get_contents($logFile), $match)) {
            return rtrim($match[0], '/');
        }
    }

    return null;
}

function user_has_pc_server_url(array $user): bool
{
    if (is_local_pc_server()) {
        return true;
    }
    if (trim($user['pc_server_url'] ?? '') !== '') {
        return true;
    }
    return detect_tunnel_url_from_disk() !== null;
}

function sync_pc_server_url_for_user(array $user): array
{
    if (is_local_pc_server()) {
        return $user;
    }

    if (trim($user['pc_server_url'] ?? '') !== '') {
        return $user;
    }

    $url = detect_tunnel_url_from_disk();
    if ($url) {
        $updated = Database::updatePcServerUrl((int) $user['id'], $url);
        return $updated ?? $user;
    }

    return $user;
}

function sync_pc_server_tunnel_for_user(array $user, ?string $url = null): array
{
    if (is_local_pc_server()) {
        return $user;
    }

    $url = $url ?: detect_tunnel_url_from_disk();
    if ($url) {
        $updated = Database::updatePcServerUrl((int) $user['id'], $url);
        return $updated ?? $user;
    }

    return $user;
}

function trigger_pc_server_on_login(array $user): array
{
    if (!is_pc_server_mode() || $user['is_admin'] || !$user['is_approved'] || $user['is_blocked']) {
        return ['ok' => false, 'skipped' => true];
    }

    if (PHP_OS_FAMILY !== 'Windows') {
        return ['ok' => true, 'use_agent' => true];
    }

    if (empty(app_config()['pc_server']['auto_start_bat'])) {
        return ['ok' => false, 'skipped' => true, 'reason' => 'auto_start_disabled'];
    }

    $launcher = pc_server_launcher_for_user($user);
    $result = $launcher->triggerOnLogin();

    if (!empty($result['tunnel_url'])) {
        sync_pc_server_tunnel_for_user($user, $result['tunnel_url']);
        $result['url_saved'] = true;
    } else {
        $user = sync_pc_server_url_for_user($user);
        if (user_has_pc_server_url($user)) {
            $result['url_saved'] = true;
        }
    }

    return $result;
}

function pc_server_launcher_for_user(?array $user): PcServerLauncher
{
    return new PcServerLauncher(config_for_user($user));
}

function user_accepted_pc_terms(?array $user): bool
{
    return !empty($user['pc_server_terms_accepted_at']);
}

function require_pc_server_terms(array $user): void
{
    if (is_pc_server_mode() && !user_accepted_pc_terms($user)) {
        redirect('/camera/terms');
    }
}

function camera_proxy_for_user(?array $user): CameraProxy
{
    return new CameraProxy(config_for_user($user));
}

function camera_launcher_for_user(?array $user): CameraLauncher
{
    if (is_pc_server_mode()) {
        return pc_server_launcher_for_user($user);
    }
    return new CameraLauncher(config_for_user($user));
}

function deploy_status_json(): array
{
    $root = dirname(__DIR__);
    $config = app_config();

    return [
        'ok' => true,
        'deploy' => [
            'camera_mode' => $config['camera_mode'] ?? 'NAO_DEFINIDO',
            'site_url' => $config['site_url'] ?? '',
            'camera_api_base' => $config['camera_api_base'] ?? '',
        ],
        'arquivos' => [
            'config.php' => is_file($root . '/config.php'),
            'index.php' => is_file($root . '/index.php'),
            'lib/CameraSystem.php' => is_file($root . '/lib/CameraSystem.php'),
            'views/dashboard.php' => is_file($root . '/views/dashboard.php'),
            'static/js/dashboard.js' => is_file($root . '/static/js/dashboard.js'),
        ],
        'index_modo_nativo' => str_contains((string) file_get_contents($root . '/index.php'), 'is_native_camera_mode'),
        'mensagem' => (!is_file($root . '/lib/CameraSystem.php') || !is_file($root . '/views/dashboard.php'))
            ? 'FALTAM ARQUIVOS — envie deploy-hostinger.zip para public_html'
            : (($config['camera_mode'] ?? '') === 'native' ? 'Sistema nativo OK' : 'Modo external — mude config para native'),
    ];
}

init_admin();
ensure_test_user();
