<?php

class CameraLauncher
{
    private array $config;
    private string $apiBase;
    private string $lockFile;
    private string $batFile;

    public function __construct(array $config)
    {
        $this->config = $config['camera_auto_start'] ?? [];
        $this->apiBase = rtrim($config['camera_api_base'] ?? 'http://127.0.0.1:5000', '/');
        $dataDir = dirname(__DIR__) . '/data';
        $this->lockFile = $dataDir . '/camera_start.lock';
        $this->batFile = $dataDir . '/start_ia_camera.bat';
    }

    public function isEnabled(): bool
    {
        return !empty($this->config['enabled']);
    }

    public function isOnline(): bool
    {
        $ch = curl_init($this->apiBase . '/api/health');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 4,
            CURLOPT_CONNECTTIMEOUT => 3,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($body === false || $status >= 400) {
            return false;
        }

        $json = json_decode($body, true);
        return is_array($json) && !empty($json['ok']);
    }

    public function ensureRunning(): array
    {
        if ($this->isOnline()) {
            return ['ok' => true, 'started' => false, 'message' => 'Servidor de câmeras online.'];
        }

        if (!$this->isEnabled()) {
            return [
                'ok' => false,
                'started' => false,
                'code' => 'remote_unreachable',
                'message' => 'Servidor offline em ' . $this->apiBase,
            ];
        }

        $startedNow = $this->startProcess();
        if (!$startedNow && !$this->isRecentLock()) {
            return ['ok' => false, 'started' => false, 'message' => 'Não foi possível iniciar o IA CAMERA. Verifique os caminhos em config.php'];
        }

        $maxWait = (int) ($this->config['startup_wait_seconds'] ?? 90);
        $interval = (int) ($this->config['poll_interval_seconds'] ?? 2);
        $deadline = time() + $maxWait;

        while (time() < $deadline) {
            if ($this->isOnline()) {
                return ['ok' => true, 'started' => true, 'message' => 'Sistema de câmeras iniciado automaticamente.'];
            }
            sleep($interval);
        }

        return [
            'ok' => false,
            'started' => true,
            'code' => 'starting',
            'message' => 'IA CAMERA ainda carregando. Aguarde e tente novamente.',
        ];
    }

    private function startProcess(): bool
    {
        if ($this->isRecentLock()) {
            return false;
        }

        $exe = str_replace('/', '\\', $this->config['exe_path'] ?? '');
        $cwd = str_replace('/', '\\', $this->config['exe_work_dir'] ?? dirname($exe));

        if ($exe && is_file($exe)) {
            return $this->launchExe($exe, $cwd);
        }

        $script = str_replace('/', '\\', $this->config['python_script'] ?? '');
        $python = $this->config['python_bin'] ?? 'python';
        $pyCwd = str_replace('/', '\\', $this->config['python_work_dir'] ?? dirname($script));

        if ($script && is_file($script)) {
            return $this->launchBat([
                '@echo off',
                'cd /d "' . $pyCwd . '"',
                'start "" /MIN ' . $python . ' "' . $script . '"',
            ]);
        }

        return false;
    }

    private function launchExe(string $exe, string $cwd): bool
    {
        return $this->launchBat([
            '@echo off',
            'cd /d "' . $cwd . '"',
            'start "" /MIN "' . $exe . '"',
        ]);
    }

    private function launchBat(array $lines): bool
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            return false;
        }

        $dir = dirname($this->batFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents($this->batFile, implode("\r\n", $lines) . "\r\n");

        $descriptor = [
            0 => ['file', 'NUL', 'r'],
            1 => ['file', 'NUL', 'w'],
            2 => ['file', 'NUL', 'w'],
        ];

        $cmd = 'cmd /c start "" /B "' . $this->batFile . '"';
        $process = proc_open($cmd, $descriptor, $pipes, dirname($this->batFile));

        if (!is_resource($process)) {
            return false;
        }

        proc_close($process);
        $this->writeLock();
        return true;
    }

    private function isRecentLock(): bool
    {
        if (!is_file($this->lockFile)) {
            return false;
        }

        $age = time() - (int) filemtime($this->lockFile);

        if ($age > 120) {
            @unlink($this->lockFile);
            return false;
        }

        if ($age > 20 && !$this->isOnline()) {
            @unlink($this->lockFile);
            return false;
        }

        return $age < 20;
    }

    private function writeLock(): void
    {
        $dir = dirname($this->lockFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        touch($this->lockFile);
    }
}
