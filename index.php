<?php

require_once __DIR__ . '/lib/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';
$query = $_SERVER['QUERY_STRING'] ?? '';

// ── Páginas ──────────────────────────────────────────────────────────────────

if ($path === '/check' && $method === 'GET') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(deploy_status_json(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

if ($path === '/' && $method === 'GET') {
    redirect('/login');
}

if ($path === '/login' && $method === 'GET') {
    if (current_user()) {
        restart_session();
    }
    render('login');
    exit;
}

if ($path === '/register' && $method === 'GET') {
    render('register');
    exit;
}

if ($path === '/pending' && $method === 'GET') {
    $user = require_login();
    if ($user['is_admin']) redirect('/admin');
    if ($user['is_approved']) redirect('/dashboard');
    if ($user['is_blocked']) redirect('/blocked');
    render('pending', ['user' => $user]);
    exit;
}

if ($path === '/blocked' && $method === 'GET') {
    $user = require_login();
    if ($user['is_admin']) redirect('/admin');
    if (!$user['is_blocked']) {
        redirect($user['is_approved'] ? '/dashboard' : '/pending');
    }
    render('blocked', ['user' => $user]);
    exit;
}

if ($path === '/camera/terms' && $method === 'GET') {
    $user = require_approved();
    if (!is_pc_server_mode()) {
        redirect('/dashboard');
    }
    if (user_accepted_pc_terms($user)) {
        redirect(is_local_pc_server() ? '/dashboard' : '/camera/setup');
    }
    render('terms_pc_server', ['user' => $user]);
    exit;
}

if ($path === '/camera/setup' && $method === 'GET') {
    $user = require_approved();
    if (!is_pc_server_mode()) {
        redirect('/dashboard');
    }
    require_pc_server_terms($user);
    if (is_local_pc_server()) {
        redirect('/dashboard');
    }
    $user = sync_pc_server_url_for_user($user);
    if (user_has_pc_server_url($user)) {
        redirect('/dashboard');
    }
    render('pc_server_setup', ['user' => $user]);
    exit;
}

if ($path === '/dashboard' && $method === 'GET') {
    $user = require_approved();

    if (is_native_camera_mode()) {
        render('dashboard', ['user' => $user]);
        exit;
    }

    if (is_pc_server_mode()) {
        require_pc_server_terms($user);
        $user = sync_pc_server_url_for_user($user);
        if (!is_local_pc_server() && !user_has_pc_server_url($user)) {
            trigger_pc_server_on_login($user);
            $user = sync_pc_server_url_for_user($user);
        }
        if (!user_has_pc_server_url($user) && !is_local_pc_server()) {
            redirect('/camera/setup');
        }
        $launcher = camera_launcher_for_user($user);
        $userCamera = camera_proxy_for_user($user);
        $userConfig = config_for_user($user);

        if (!$launcher->isOnline()) {
            render('camera_starting', [
                'user' => $user,
                'camera_api' => $userConfig['camera_api_base'],
                'auto_start' => true,
            ]);
            exit;
        }

        $result = $userCamera->fetchDashboard($user);
        if (!$result['ok']) {
            render('camera_offline', [
                'user' => $user,
                'error' => $result['error'],
                'camera_api' => $userConfig['camera_api_base'],
            ]);
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        echo $result['html'];
        exit;
    }

    $launcher = new CameraLauncher(app_config());

    if (!$launcher->isOnline()) {
        render('camera_starting', [
            'user' => $user,
            'camera_api' => app_config()['camera_api_base'],
        ]);
        exit;
    }

    $result = $camera->fetchDashboard($user);
    if (!$result['ok']) {
        render('camera_offline', [
            'user' => $user,
            'error' => $result['error'],
            'camera_api' => app_config()['camera_api_base'],
        ]);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    echo $result['html'];
    exit;
}

if ($path === '/admin' && $method === 'GET') {
    $user = require_admin();
    render('admin', ['user' => $user]);
    exit;
}

// ── API Auth ─────────────────────────────────────────────────────────────────

if ($path === '/api/auth/register' && $method === 'POST') {
    $data = get_json_body();
    $username = strtolower(trim($data['username'] ?? ''));
    $email = strtolower(trim($data['email'] ?? ''));
    $password = $data['password'] ?? '';
    $fullName = trim($data['full_name'] ?? '');

    if (!$username || !$email || !$password) {
        json_response(['ok' => false, 'error' => 'Preencha todos os campos obrigatórios.'], 400);
    }
    if (strlen($password) < 6) {
        json_response(['ok' => false, 'error' => 'A senha deve ter pelo menos 6 caracteres.'], 400);
    }
    if (Database::getUserByUsername($username)) {
        json_response(['ok' => false, 'error' => 'Nome de usuário já existe.'], 400);
    }
    if (Database::getUserByEmail($email)) {
        json_response(['ok' => false, 'error' => 'E-mail já cadastrado.'], 400);
    }

    $userId = Database::createUser(
        $username,
        $email,
        password_hash($password, PASSWORD_DEFAULT),
        $fullName
    );

    json_response([
        'ok' => true,
        'message' => 'Cadastro realizado! Aguarde a liberação do administrador.',
        'user_id' => $userId,
    ]);
}

if ($path === '/api/auth/login' && $method === 'POST') {
    $data = get_json_body();
    $username = strtolower(trim($data['username'] ?? ''));
    $password = $data['password'] ?? '';

    $user = Database::getUserByUsername($username);
    if (!$user || !password_verify($password, $user['password_hash'])) {
        json_response(['ok' => false, 'error' => 'Usuário ou senha incorretos.'], 401);
    }

    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['is_admin'] = (bool) $user['is_admin'];

    if ($user['is_admin']) {
        $status = 'admin';
        $redirectTo = '/admin';
    } elseif ($user['is_blocked']) {
        $status = 'blocked';
        $redirectTo = '/blocked';
    } elseif (!$user['is_approved']) {
        $status = 'pending';
        $redirectTo = '/pending';
    } else {
        $status = 'approved';
        if (is_pc_server_mode() && !user_accepted_pc_terms($user)) {
            $redirectTo = '/camera/terms';
        } else {
            $redirectTo = '/dashboard';
        }
    }

    $pcServerBoot = is_pc_server_mode() && $status === 'approved';
    if ($pcServerBoot) {
        trigger_pc_server_on_login($user);
    }

    json_response([
        'ok' => true,
        'status' => $status,
        'redirect' => $redirectTo,
        'pc_server' => $pcServerBoot,
        'user' => [
            'id' => (int) $user['id'],
            'username' => $user['username'],
            'full_name' => $user['full_name'],
            'is_admin' => (bool) $user['is_admin'],
            'is_approved' => (bool) $user['is_approved'],
            'is_blocked' => (bool) $user['is_blocked'],
        ],
    ]);
}

if ($path === '/api/auth/logout' && $method === 'POST') {
    destroy_session();
    json_response(['ok' => true]);
}

if ($path === '/api/auth/accept-pc-server-terms' && $method === 'POST') {
    $user = require_approved();
    if (!is_pc_server_mode()) {
        json_response(['ok' => false, 'error' => 'Modo PC servidor desativado.'], 400);
    }
    $data = get_json_body();
    if (empty($data['accept'])) {
        json_response(['ok' => false, 'error' => 'É necessário aceitar os termos.'], 400);
    }
    Database::acceptPcServerTerms((int) $user['id']);
    $redirect = is_local_pc_server() ? '/dashboard' : '/camera/setup';
    json_response(['ok' => true, 'redirect' => $redirect]);
}

if ($path === '/api/user/pc-server-url' && $method === 'POST') {
    $user = require_approved();
    if (!is_pc_server_mode()) {
        json_response(['ok' => false, 'error' => 'Modo PC servidor desativado.'], 400);
    }
    require_pc_server_terms($user);
    $data = get_json_body();
    $url = trim($data['url'] ?? '');
    if ($url === '') {
        $url = detect_tunnel_url_from_disk() ?? '';
    }
    if ($url === '' || !preg_match('#^https?://#i', $url)) {
        json_response(['ok' => false, 'error' => 'URL do túnel ainda não detectada. Aguarde o servidor iniciar.'], 400);
    }
    Database::updatePcServerUrl((int) $user['id'], $url);
    json_response(['ok' => true, 'url' => rtrim($url, '/')]);
}

if ($path === '/api/pc-server/on-login' && $method === 'POST') {
    $user = require_approved();
    if (!is_pc_server_mode()) {
        json_response(['ok' => false, 'error' => 'Modo PC servidor desativado.'], 400);
    }

    $result = trigger_pc_server_on_login($user);
    json_response(array_merge(['ok' => true], $result));
}

if ($path === '/api/pc-server/auto-start' && $method === 'POST') {
    $user = require_approved();
    if (!is_pc_server_mode()) {
        json_response(['ok' => false, 'error' => 'Modo PC servidor desativado.'], 400);
    }
    require_pc_server_terms($user);

    $needTunnel = !is_local_pc_server();
    $launcher = pc_server_launcher_for_user($user);
    $result = $launcher->ensurePcServerRunning($needTunnel);

    if (!empty($result['tunnel_url'])) {
        Database::updatePcServerUrl((int) $user['id'], $result['tunnel_url']);
        $result['url_saved'] = true;
    } else {
        $user = sync_pc_server_url_for_user($user);
        if (user_has_pc_server_url($user)) {
            $result['url_saved'] = true;
            $result['tunnel_url'] = trim($user['pc_server_url'] ?? '') ?: detect_tunnel_url_from_disk();
        }
    }

    json_response($result, !empty($result['ok']) ? 200 : 202);
}

if ($path === '/api/pc-server/push-url' && $method === 'POST') {
    if (!is_pc_server_mode()) {
        json_response(['ok' => false, 'error' => 'Modo PC servidor desativado.'], 400);
    }
    $data = get_json_body();
    $secret = (string) ($data['secret'] ?? '');
    $expected = (string) (app_config()['pc_server']['sync_secret'] ?? '');
    if ($secret === '' || $secret !== $expected) {
        json_response(['ok' => false, 'error' => 'Chave de sincronização inválida.'], 403);
    }
    $username = strtolower(trim((string) ($data['username'] ?? '')));
    $url = rtrim(trim((string) ($data['url'] ?? '')), '/');
    if ($username === '' || $url === '' || !preg_match('#^https?://#i', $url)) {
        json_response(['ok' => false, 'error' => 'Informe username e url válidos.'], 400);
    }
    $user = Database::getUserByUsername($username);
    if (!$user) {
        json_response(['ok' => false, 'error' => 'Usuário não encontrado.'], 404);
    }
    Database::updatePcServerUrl((int) $user['id'], $url);
    json_response(['ok' => true, 'url' => $url, 'username' => $username]);
}

if ($path === '/api/pc-server/detect-tunnel' && $method === 'GET') {
    $user = require_approved();
    if (!is_pc_server_mode()) {
        json_response(['ok' => false, 'error' => 'Modo PC servidor desativado.'], 400);
    }
    require_pc_server_terms($user);

    if (is_local_pc_server()) {
        json_response(['ok' => true, 'local' => true, 'url' => 'http://127.0.0.1:5000']);
    }

    $url = detect_tunnel_url_from_disk();
    if ($url) {
        Database::updatePcServerUrl((int) $user['id'], $url);
        json_response(['ok' => true, 'url' => $url, 'saved' => true]);
    }

    json_response(['ok' => false, 'code' => 'not_found', 'message' => 'Túnel ainda não detectado.'], 404);
}

if ($path === '/api/auth/me' && $method === 'GET') {
    $user = current_user();
    if (!$user) {
        json_response(['ok' => false, 'authenticated' => false], 401);
    }
    json_response([
        'ok' => true,
        'authenticated' => true,
        'user' => serialize_user($user),
    ]);
}

// ── API Admin ────────────────────────────────────────────────────────────────

if ($path === '/api/admin/users' && $method === 'GET') {
    require_admin();
    $users = Database::listUsers();
    foreach ($users as &$u) {
        $u['is_admin'] = (bool) $u['is_admin'];
        $u['is_approved'] = (bool) $u['is_approved'];
        $u['is_blocked'] = (bool) $u['is_blocked'];
    }
    unset($u);
    json_response(['ok' => true, 'users' => $users, 'stats' => Database::countUsers()]);
}

if (preg_match('#^/api/admin/users/(\d+)/approve$#', $path, $m) && $method === 'POST') {
    require_admin();
    $updated = Database::updateUserStatus((int) $m[1], true, false);
    if (!$updated) json_response(['ok' => false, 'error' => 'Usuário não encontrado.'], 404);
    json_response(['ok' => true, 'user' => serialize_user($updated)]);
}

if (preg_match('#^/api/admin/users/(\d+)/block$#', $path, $m) && $method === 'POST') {
    require_admin();
    $updated = Database::updateUserStatus((int) $m[1], false, true);
    if (!$updated) json_response(['ok' => false, 'error' => 'Usuário não encontrado.'], 404);
    json_response(['ok' => true, 'user' => serialize_user($updated)]);
}

if (preg_match('#^/api/admin/users/(\d+)/unblock$#', $path, $m) && $method === 'POST') {
    require_admin();
    $updated = Database::updateUserStatus((int) $m[1], null, false);
    if (!$updated) json_response(['ok' => false, 'error' => 'Usuário não encontrado.'], 404);
    json_response(['ok' => true, 'user' => serialize_user($updated)]);
}

if (preg_match('#^/api/admin/users/(\d+)$#', $path, $m) && $method === 'DELETE') {
    $admin = require_admin();
    $userId = (int) $m[1];
    if ($userId === (int) $admin['id']) {
        json_response(['ok' => false, 'error' => 'Não é possível excluir sua própria conta.'], 400);
    }
    if (!Database::deleteUser($userId)) {
        json_response(['ok' => false, 'error' => 'Usuário não encontrado ou protegido.'], 404);
    }
    json_response(['ok' => true]);
}

// ── Sistema nativo de câmeras (Hostinger) ────────────────────────────────────

if ($path === '/api/system/health' && $method === 'GET') {
    check_camera_access();
    json_response(CameraSystem::health());
}

if ($path === '/api/system/stats' && $method === 'GET') {
    check_camera_access();
    json_response(CameraSystem::stats());
}

if ($path === '/api/system/cameras' && $method === 'GET') {
    check_camera_access();
    json_response(['ok' => true, 'cameras' => CameraSystem::listCamerasForApi()]);
}

if (preg_match('#^/api/system/cameras/([a-zA-Z0-9_-]+)/snapshot$#', $path, $m) && $method === 'GET') {
    check_camera_access();
    CameraSystem::outputSnapshot($m[1]);
    exit;
}

if ($path === '/api/system/events' && $method === 'GET') {
    check_camera_access();
    $status = $_GET['status'] ?? 'pendente';
    json_response(['ok' => true, 'events' => CameraSystem::listEvents($status)]);
}

if (preg_match('#^/api/system/events/(\d+)/feedback$#', $path, $m) && $method === 'POST') {
    check_camera_access();
    $data = get_json_body();
    $updated = CameraSystem::eventFeedback((int) $m[1], !empty($data['is_theft']));
    if (!$updated) {
        json_response(['ok' => false, 'error' => 'Evento não encontrado.'], 404);
    }
    json_response(['ok' => true, 'event' => $updated]);
}

if (preg_match('#^/api/system/events/(\d+)/snapshot$#', $path, $m) && $method === 'GET') {
    check_camera_access();
    $event = Database::getEventById((int) $m[1]);
    if (!$event || empty($event['snapshot_path'])) {
        json_response(['ok' => false, 'error' => 'Snapshot não disponível.'], 404);
    }
    $full = __DIR__ . '/' . ltrim($event['snapshot_path'], '/');
    if (!is_file($full)) {
        json_response(['ok' => false, 'error' => 'Arquivo não encontrado.'], 404);
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: no-store');
    readfile($full);
    exit;
}

// ── Admin câmeras ────────────────────────────────────────────────────────────

if ($path === '/api/admin/cameras' && $method === 'GET') {
    require_admin();
    json_response(['ok' => true, 'cameras' => Database::listCameras(false)]);
}

if ($path === '/api/admin/cameras' && $method === 'POST') {
    require_admin();
    $data = get_json_body();
    $cameraId = strtolower(trim($data['camera_id'] ?? ''));
    $name = trim($data['name'] ?? '');
    $streamUrl = trim($data['stream_url'] ?? '');
    $location = trim($data['location'] ?? '');
    $streamType = trim($data['stream_type'] ?? 'snapshot');
    $enabled = !isset($data['enabled']) || !empty($data['enabled']);

    if (!$cameraId || !preg_match('/^[a-z0-9_-]{2,50}$/', $cameraId)) {
        json_response(['ok' => false, 'error' => 'ID inválido (use letras, números, _ ou -).'], 400);
    }
    if (!$name || !$streamUrl) {
        json_response(['ok' => false, 'error' => 'Nome e URL da câmera são obrigatórios.'], 400);
    }
    if (Database::getCameraBySlug($cameraId)) {
        json_response(['ok' => false, 'error' => 'Já existe uma câmera com este ID.'], 400);
    }

    Database::createCamera($cameraId, $name, $streamUrl, $location, $streamType, $enabled);
    json_response(['ok' => true, 'camera' => Database::getCameraBySlug($cameraId)]);
}

if (preg_match('#^/api/admin/cameras/([a-zA-Z0-9_-]+)$#', $path, $m) && $method === 'PUT') {
    require_admin();
    $data = get_json_body();
    $updated = Database::updateCamera(
        $m[1],
        trim($data['name'] ?? ''),
        trim($data['stream_url'] ?? ''),
        trim($data['location'] ?? ''),
        trim($data['stream_type'] ?? 'snapshot'),
        isset($data['enabled']) ? (bool) $data['enabled'] : null
    );
    if (!$updated) {
        json_response(['ok' => false, 'error' => 'Câmera não encontrada.'], 404);
    }
    json_response(['ok' => true, 'camera' => $updated]);
}

if (preg_match('#^/api/admin/cameras/([a-zA-Z0-9_-]+)$#', $path, $m) && $method === 'DELETE') {
    require_admin();
    if (!Database::deleteCamera($m[1])) {
        json_response(['ok' => false, 'error' => 'Câmera não encontrada.'], 404);
    }
    json_response(['ok' => true]);
}

if ($path === '/api/admin/events' && $method === 'POST') {
    require_admin();
    $data = get_json_body();
    $cameraId = trim($data['camera_id'] ?? '');
    if (!$cameraId || !Database::getCameraBySlug($cameraId)) {
        json_response(['ok' => false, 'error' => 'Câmera inválida.'], 400);
    }
    $eventId = CameraSystem::createEvent([
        'camera_id' => $cameraId,
        'title' => trim($data['title'] ?? 'Evento manual'),
        'description' => trim($data['description'] ?? ''),
        'status' => trim($data['status'] ?? 'pendente'),
        'score' => (float) ($data['score'] ?? 0),
    ]);
    json_response(['ok' => true, 'event_id' => $eventId]);
}

// ── Proxy Câmeras (modo external / legado) ───────────────────────────────────

if ($path === '/api/camera/start' && $method === 'POST') {
    $user = check_camera_access();
    if (is_pc_server_mode() && !user_accepted_pc_terms($user)) {
        json_response(['ok' => false, 'code' => 'terms_required', 'error' => 'Aceite os termos do servidor PC.'], 403);
    }
    $launcher = is_pc_server_mode() ? camera_launcher_for_user($user) : new CameraLauncher(app_config());

    if ($launcher->isOnline()) {
        json_response(['ok' => true, 'message' => 'Servidor de câmeras online.']);
    }

    if ($launcher instanceof PcServerLauncher) {
        $result = $launcher->ensurePcServerRunning(!is_local_pc_server());
        if (!empty($result['tunnel_url'])) {
            Database::updatePcServerUrl((int) $user['id'], $result['tunnel_url']);
        } else {
            sync_pc_server_url_for_user($user);
        }
        json_response($result, !empty($result['ok']) ? 200 : 202);
    }

    $result = $launcher->ensureRunning();
    json_response($result, !empty($result['ok']) ? 200 : 202);
}

if ($path === '/api/camera/health' && $method === 'GET') {
    if (is_native_camera_mode()) {
        $health = CameraSystem::health();
        json_response($health, !empty($health['ok']) ? 200 : 503);
    }
    $user = check_camera_access();
    if (is_pc_server_mode() && !user_accepted_pc_terms($user)) {
        json_response(['ok' => false, 'code' => 'terms_required'], 403);
    }
    $health = camera_proxy_for_user($user)->health();
    $status = !empty($health['ok']) ? 200 : 503;
    json_response($health, $status);
}

if (str_starts_with($path, '/api/camera/') && in_array($method, ['GET', 'POST', 'PUT', 'DELETE'], true)) {
    if (is_native_camera_mode()) {
        json_response(['ok' => false, 'error' => 'Use /api/system/* no modo nativo.'], 404);
    }
    $user = check_camera_access();
    if (is_pc_server_mode() && !user_accepted_pc_terms($user)) {
        json_response(['ok' => false, 'code' => 'terms_required', 'error' => 'Aceite os termos.'], 403);
    }
    $userCamera = is_pc_server_mode() ? camera_proxy_for_user($user) : new CameraProxy(app_config());
    $subpath = substr($path, strlen('/api/camera/'));
    $contentType = $_SERVER['CONTENT_TYPE'] ?? null;
    $body = file_get_contents('php://input') ?: null;
    $userCamera->proxy($method, $subpath, $query ?: null, $body, $contentType);
    exit;
}

http_response_code(404);
if (is_api_request()) {
    json_response(['ok' => false, 'error' => 'Rota não encontrada.'], 404);
}
echo '404 - Página não encontrada';
