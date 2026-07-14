<?php

require_once __DIR__ . '/CameraLauncher.php';

class PcServerLauncher extends CameraLauncher
{
    private array $pcConfig;

    public function __construct(array $config)
    {
        parent::__construct($config);
        $this->pcConfig = $config['pc_server'] ?? [];
    }

    public function ensurePcServerRunning(bool $withTunnel = false): array
    {
        return $this->ensurePcServerRunningInternal($withTunnel, false);
    }

    public function triggerOnLogin(): array
    {
        return $this->ensurePcServerRunningInternal(!is_local_pc_server(), true);
    }

    private function ensurePcServerRunningInternal(bool $withTunnel, bool $forceBat): array
    {
        if ($this->isOnline()) {
            $result = ['ok' => true, 'started' => false, 'message' => 'Servidor de câmeras online.'];
            if ($withTunnel) {
                $url = $this->detectTunnelUrl();
                if ($url) {
                    $result['tunnel_url'] = $url;
                }
            }
            return $result;
        }

        // Na Hostinger não há PC local — evita sleep(90s) que causa 504 Gateway Timeout
        if (PHP_OS_FAMILY !== 'Windows') {
            return [
                'ok' => false,
                'started' => false,
                'code' => 'use_local_agent',
                'message' => 'Aguardando o servidor no PC do usuário (agente local).',
            ];
        }

        if ($this->canLaunchPublicBat()) {
            $launchedBat = $this->launchPublicBat($forceBat);
        } else {
            $launchedBat = false;
            $this->ensureRunning();
        }

        if ($withTunnel && !$launchedBat) {
            $this->ensureTunnelProcess($forceBat);
        }

        $maxWait = (int) ($this->pcConfig['startup_wait_seconds'] ?? 90);
        $interval = (int) ($this->pcConfig['poll_interval_seconds'] ?? 2);
        $deadline = time() + min($maxWait, $forceBat ? 25 : $maxWait);

        while (time() < $deadline) {
            if ($this->isOnline()) {
                $result = [
                    'ok' => true,
                    'started' => true,
                    'message' => 'Servidor de câmeras iniciado automaticamente.',
                ];
                if ($withTunnel) {
                    $url = $this->waitForTunnelUrl(min(30, $maxWait));
                    if ($url) {
                        $result['tunnel_url'] = $url;
                    }
                }
                return $result;
            }
            sleep($interval);
        }

        return [
            'ok' => false,
            'started' => true,
            'code' => 'starting',
            'message' => 'IA CAMERA ainda carregando. Aguarde...',
        ];
    }

    public function detectTunnelUrl(): ?string
    {
        $urlFile = $this->pcConfig['tunnel_url_file'] ?? '';
        if ($urlFile && is_file($urlFile)) {
            $url = trim((string) file_get_contents($urlFile));
            if ($this->isValidTunnelUrl($url)) {
                return rtrim($url, '/');
            }
        }

        $logFile = $this->pcConfig['tunnel_log_file'] ?? '';
        if ($logFile && is_file($logFile)) {
            $content = (string) file_get_contents($logFile);
            if (preg_match('#https://[a-z0-9-]+\.trycloudflare\.com#i', $content, $match)) {
                $url = rtrim($match[0], '/');
                $this->writeTunnelUrl($url);
                return $url;
            }
        }

        return null;
    }

    private function waitForTunnelUrl(int $timeoutSeconds): ?string
    {
        $deadline = time() + $timeoutSeconds;
        while (time() < $deadline) {
            $url = $this->detectTunnelUrl();
            if ($url) {
                return $url;
            }
            sleep(2);
        }
        return null;
    }

    private function isValidTunnelUrl(string $url): bool
    {
        return $url !== '' && preg_match('#^https?://#i', $url) === 1;
    }

    private function writeTunnelUrl(string $url): void
    {
        $urlFile = $this->pcConfig['tunnel_url_file'] ?? '';
        if ($urlFile === '') {
            return;
        }
        $dir = dirname($urlFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($urlFile, rtrim($url, '/'));
    }

    private function canLaunchPublicBat(): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return false;
        }
        if (empty($this->pcConfig['auto_start_bat'])) {
            return false;
        }
        $bat = $this->pcConfig['public_bat'] ?? '';
        return $bat !== '' && is_file($bat);
    }

    private function launchPublicBat(bool $force = false): bool
    {
        $bat = str_replace('/', '\\', $this->pcConfig['public_bat'] ?? '');
        if ($bat === '' || !is_file($bat)) {
            return false;
        }

        $lockFile = dirname(__DIR__) . '/data/pc_server_bat.lock';
        if ($force && is_file($lockFile)) {
            @unlink($lockFile);
        }
        if (is_file($lockFile) && (time() - (int) filemtime($lockFile)) < 30) {
            return true;
        }

        $dir = dirname($lockFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        touch($lockFile);

        $cmd = 'cmd /c start "" /MIN "' . $bat . '"';
        $descriptor = [
            0 => ['file', 'NUL', 'r'],
            1 => ['file', 'NUL', 'w'],
            2 => ['file', 'NUL', 'w'],
        ];
        $process = proc_open($cmd, $descriptor, $pipes, dirname($bat));
        if (!is_resource($process)) {
            return false;
        }
        proc_close($process);
        return true;
    }

    private function ensureTunnelProcess(bool $force = false): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return;
        }

        $url = $this->detectTunnelUrl();
        if ($url) {
            return;
        }

        $cloudflared = str_replace('/', '\\', $this->pcConfig['cloudflared_path'] ?? '');
        if ($cloudflared === '' || !is_file($cloudflared)) {
            return;
        }

        $lockFile = dirname(__DIR__) . '/data/tunnel_start.lock';
        if ($force && is_file($lockFile)) {
            @unlink($lockFile);
        }
        if (is_file($lockFile) && (time() - (int) filemtime($lockFile)) < 120) {
            return;
        }

        $logFile = str_replace('/', '\\', $this->pcConfig['tunnel_log_file'] ?? '');
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        $watchScript = str_replace('/', '\\', dirname(__DIR__) . '/tools/watch-tunnel-url.ps1');
        if (is_file($watchScript)) {
            $watchCmd = 'powershell -NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "' . $watchScript . '"';
            proc_open('cmd /c start "" /MIN ' . $watchCmd, [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
        }

        $apiBase = rtrim(app_config()['camera_api_base'] ?? 'http://127.0.0.1:5000', '/');
        $tunnelCmd = '"' . $cloudflared . '" tunnel --url ' . $apiBase . ' 2> "' . $logFile . '"';
        $cmd = 'cmd /c start "" /MIN ' . $tunnelCmd;

        $process = proc_open($cmd, [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes, dirname($cloudflared));
        if (is_resource($process)) {
            proc_close($process);
            touch($lockFile);
        }
    }
}
