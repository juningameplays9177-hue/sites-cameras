<?php

class CameraProxy
{
    private string $baseUrl;
    private string $prefix;

    public function __construct(array $config)
    {
        $this->baseUrl = rtrim($config['camera_api_base'], '/');
        $this->prefix = $config['camera_proxy_prefix'];
    }

    private function usesDirectStream(): bool
    {
        return str_starts_with($this->baseUrl, 'https://');
    }

    private function streamUrl(string $path): string
    {
        if ($this->usesDirectStream()) {
            return $this->baseUrl . $path;
        }
        return $this->prefix . $path;
    }

    public function rewriteJson($data)
    {
        if (is_array($data)) {
            $isList = $data === [] || array_keys($data) === range(0, count($data) - 1);
            if ($isList) {
                return array_map(fn($item) => $this->rewriteJson($item), $data);
            }
            $result = [];
            foreach ($data as $key => $value) {
                if (in_array($key, ['snapshot_url', 'clip_url'], true) && is_string($value) && str_starts_with($value, '/')) {
                    $result[$key] = $this->streamUrl($value);
                } else {
                    $result[$key] = $this->rewriteJson($value);
                }
            }
            return $result;
        }
        return $data;
    }

    public function rewriteJs(string $content): string
    {
        $stream = $this->baseUrl;
        $prefix = $this->prefix;
        $replacements = [
            '"/video_feed' => '"' . $stream . '/video_feed',
            '`/video_feed' => '`' . $stream . '/video_feed',
            '"/media/' => '"' . $stream . '/media/',
            '`/media/' => '`' . $stream . '/media/',
        ];
        return str_replace(array_keys($replacements), array_values($replacements), $content);
    }

    public function injectHoryzonBar(string $html, array $user): string
    {
        $adminLink = !empty($user['is_admin'])
            ? '<a href="/admin" class="hz-link">Painel Admin</a>'
            : '';

        $displayName = htmlspecialchars($user['full_name'] ?: $user['username'], ENT_QUOTES, 'UTF-8');
        $prefix = $this->prefix;
        $streamBase = htmlspecialchars($this->baseUrl, ENT_QUOTES, 'UTF-8');
        $snapshotMode = 'false';
        $useMjpeg = $this->usesDirectStream() ? 'true' : 'false';

        $bar = <<<HTML
<div id="horyzon-bar">
  <div class="hz-left">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
      <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
    </svg>
    <strong>Horyzon Security</strong>
  </div>
  <div class="hz-right">
    <span class="hz-user">{$displayName}</span>
    {$adminLink}
    <button type="button" class="hz-logout" onclick="horyzonLogout()">Sair</button>
  </div>
</div>
<style>
  #horyzon-bar { display:flex; align-items:center; justify-content:space-between; padding:10px 20px; background:#0f172a; border-bottom:1px solid #1e293b; font-family:Inter,system-ui,sans-serif; font-size:0.88rem; color:#e2e8f0; position:sticky; top:0; z-index:9999; }
  #horyzon-bar .hz-left, #horyzon-bar .hz-right { display:flex; align-items:center; gap:14px; }
  #horyzon-bar .hz-left svg { color:#3b82f6; }
  #horyzon-bar .hz-user { color:#94a3b8; }
  #horyzon-bar .hz-link { color:#93c5fd; text-decoration:none; }
  #horyzon-bar .hz-logout { background:transparent; border:1px solid #334155; color:#cbd5e1; padding:6px 14px; border-radius:6px; cursor:pointer; font-size:0.82rem; }
</style>
<script>
  async function horyzonLogout() {
    await fetch("/api/auth/logout", { method: "POST", credentials: "include" });
    window.location.href = "/login";
  }
  (function() {
    const P = "{$prefix}";
    const STREAM = "{$streamBase}";
    window.HORYZON_STREAM_BASE = STREAM;
    window.HORYZON_SNAPSHOT_MODE = {$snapshotMode};
    window.HORYZON_USE_MJPEG = {$useMjpeg};
    const _fetch = window.fetch;
    window.fetch = function(url, opts) {
      if (typeof url === "string") {
        if (url.startsWith("/video_feed") || url.startsWith("/media/")) {
          url = STREAM + url;
        } else if (
          url.startsWith("/api/") &&
          !url.startsWith("/api/auth/") &&
          !url.startsWith("/api/admin/") &&
          url !== P &&
          !url.startsWith(P + "/")
        ) {
          url = P + url;
        }
      }
      return _fetch(url, opts);
    };
  })();
</script>
HTML;

        return preg_replace('/<body>/i', '<body>' . $bar, $html, 1);
    }

    public function fetchDashboard(array $user): array
    {
        $ch = curl_init($this->baseUrl . '/');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $html = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($html === false || $status >= 400) {
            return ['ok' => false, 'error' => $error ?: "HTTP $status"];
        }

        if ($this->usesDirectStream()) {
            $assetBase = $this->baseUrl;
        } else {
            $assetBase = $this->prefix;
        }
        $html = str_replace('href="/static/', 'href="' . $assetBase . '/static/', $html);
        $html = str_replace('src="/static/', 'src="' . $assetBase . '/static/', $html);
        $html = $this->injectHoryzonBar($html, $user);

        return ['ok' => true, 'html' => $html];
    }

    public function health(): array
    {
        $ch = curl_init($this->baseUrl . '/api/health');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($body === false || $status >= 400) {
            $code = 'tunnel_unreachable';
            if ($status === 0 && $curlError !== '') {
                $code = 'tunnel_expired';
            }
            return [
                'ok' => false,
                'error' => 'Servidor de câmeras offline',
                'code' => $code,
                'base_url' => $this->baseUrl,
                'detail' => $curlError !== '' ? $curlError : "HTTP $status",
            ];
        }

        $json = json_decode($body, true);
        return is_array($json) ? $json : ['ok' => false];
    }

    public function proxy(string $method, string $subpath, ?string $query = null, ?string $body = null, ?string $contentType = null): void
    {
        $url = $this->baseUrl . '/' . $subpath;
        if ($query) {
            $url .= '?' . $query;
        }

        $isStream = str_starts_with($subpath, 'video_feed') || str_starts_with($subpath, 'media/');

        $ch = curl_init($url);
        $headers = [];
        if ($contentType) {
            $headers[] = 'Content-Type: ' . $contentType;
        }

        $opts = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true,
        ];

        if ($body !== null && $body !== '') {
            $opts[CURLOPT_POSTFIELDS] = $body;
        }

        if ($isStream) {
            if ($this->usesDirectStream()) {
                header('Location: ' . $url, true, 307);
                return;
            }
            header_remove('Content-Type');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
            curl_setopt($ch, CURLOPT_TIMEOUT, 0);
            curl_setopt($ch, CURLOPT_TCP_NODELAY, true);
            curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($curl, $header) use ($subpath) {
                if (preg_match('/^Content-Type:\s*(.+)$/i', trim($header), $m)) {
                    header('Content-Type: ' . trim($m[1]));
                }
                return strlen($header);
            });
            curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($curl, $data) {
                echo $data;
                if (function_exists('ob_get_level') && ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
                return strlen($data);
            });
        } else {
            $opts[CURLOPT_RETURNTRANSFER] = true;
        }

        curl_setopt_array($ch, $opts);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $respType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '';
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($isStream) {
            if ($response === false) {
                http_response_code(503);
            }
            return;
        }

        if ($response === false) {
            json_response(['ok' => false, 'error' => 'Servidor de câmeras offline. Verifique se iniciar_acesso_publico.bat está aberto no PC.'], 503);
        }

        http_response_code($status);

        if (str_contains($respType, 'javascript') || str_ends_with($subpath, '.js')) {
            header('Content-Type: ' . ($respType ?: 'application/javascript'));
            echo $this->rewriteJs($response);
            return;
        }

        $json = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            header('Content-Type: application/json');
            echo json_encode($this->rewriteJson($json), JSON_UNESCAPED_UNICODE);
            return;
        }

        if ($respType) {
            header('Content-Type: ' . $respType);
        }
        echo $response;
    }
}
