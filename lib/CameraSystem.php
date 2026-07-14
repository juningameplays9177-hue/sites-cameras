<?php

class CameraSystem
{
    public static function health(): array
    {
        $cameras = Database::listCameras(true);
        $online = 0;
        foreach ($cameras as $cam) {
            if (self::probeCamera($cam)) {
                $online++;
            }
        }

        return [
            'ok' => true,
            'mode' => 'native',
            'cameras_total' => count($cameras),
            'cameras_online' => $online,
        ];
    }

    public static function stats(): array
    {
        return Database::countEvents();
    }

    public static function listCamerasForApi(bool $checkStatus = true): array
    {
        $cameras = Database::listCameras(true);
        $result = [];

        foreach ($cameras as $cam) {
            $connected = false;
            $status = 'Desativada';

            if ((int) $cam['enabled'] === 1) {
                if ($checkStatus) {
                    $connected = self::probeCamera($cam);
                    $status = $connected ? 'Online' : 'Offline';
                } else {
                    $status = 'Ativa';
                }
            }

            $result[] = [
                'id' => $cam['camera_id'],
                'name' => $cam['name'],
                'enabled' => (bool) $cam['enabled'],
                'connected' => $connected,
                'status' => $status,
                'location' => $cam['location'] ?? '',
                'stream_type' => $cam['stream_type'] ?? 'snapshot',
                'snapshot_url' => '/api/system/cameras/' . rawurlencode($cam['camera_id']) . '/snapshot',
            ];
        }

        return $result;
    }

    public static function listEvents(?string $status = null): array
    {
        $events = Database::listEvents($status);
        $result = [];

        foreach ($events as $ev) {
            $result[] = self::serializeEvent($ev);
        }

        return $result;
    }

    public static function eventFeedback(int $eventId, bool $isTheft): ?array
    {
        $event = Database::getEventById($eventId);
        if (!$event) {
            return null;
        }

        $newStatus = $isTheft ? 'furto' : 'falso_alarme';
        $updated = Database::updateEventStatus($eventId, $newStatus);
        return $updated ? self::serializeEvent($updated) : null;
    }

    public static function createEvent(array $data): int
    {
        return Database::createEvent(
            $data['camera_id'] ?? '',
            $data['title'] ?? 'Evento registrado',
            $data['description'] ?? '',
            $data['status'] ?? 'pendente',
            isset($data['score']) ? (float) $data['score'] : 0.0,
            $data['snapshot_path'] ?? null
        );
    }

    public static function outputSnapshot(string $cameraId): void
    {
        $camera = Database::getCameraBySlug($cameraId);
        if (!$camera || !(int) $camera['enabled']) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Câmera não encontrada.'], JSON_UNESCAPED_UNICODE);
            return;
        }

        $url = trim($camera['stream_url'] ?? '');
        if ($url === '') {
            self::outputPlaceholder('URL não configurada');
            return;
        }

        $image = self::fetchRemoteImage($url);
        if ($image === null) {
            Database::updateCameraStatus($cameraId, false);
            self::outputPlaceholder('Sem sinal');
            return;
        }

        Database::updateCameraStatus($cameraId, true);
        header('Content-Type: image/jpeg');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $image;
    }

    private static function probeCamera(array $camera): bool
    {
        $url = trim($camera['stream_url'] ?? '');
        if ($url === '') {
            return false;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'HoryzonSecurity/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $ok = $body !== false && $status >= 200 && $status < 400 && strlen($body) > 100;
        Database::updateCameraStatus($camera['camera_id'], $ok);
        return $ok;
    }

    private static function fetchRemoteImage(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'HoryzonSecurity/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $type = curl_getinfo($ch, CURLINFO_CONTENT_TYPE) ?: '';
        curl_close($ch);

        if ($body === false || $status >= 400 || strlen($body) < 100) {
            return null;
        }

        if (str_contains($type, 'image/')) {
            return $body;
        }

        if (self::looksLikeJpeg($body)) {
            return $body;
        }

        return null;
    }

    private static function looksLikeJpeg(string $data): bool
    {
        return strlen($data) > 2 && ord($data[0]) === 0xFF && ord($data[1]) === 0xD8;
    }

    private static function outputPlaceholder(string $text): void
    {
        if (!function_exists('imagecreatetruecolor')) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            echo $text;
            return;
        }

        $img = imagecreatetruecolor(640, 360);
        $bg = imagecolorallocate($img, 15, 23, 42);
        $fg = imagecolorallocate($img, 148, 163, 184);
        imagefilledrectangle($img, 0, 0, 640, 360, $bg);
        $x = max(10, (640 - strlen($text) * 9) / 2);
        imagestring($img, 5, (int) $x, 170, $text, $fg);
        ob_start();
        imagejpeg($img, null, 85);
        $jpeg = ob_get_clean();
        imagedestroy($img);

        header('Content-Type: image/jpeg');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        echo $jpeg;
    }

    private static function serializeEvent(array $ev): array
    {
        $reasons = [];
        if (!empty($ev['description'])) {
            $reasons[] = $ev['description'];
        }
        if (!empty($ev['title'])) {
            array_unshift($reasons, $ev['title']);
        }

        $snapshot = null;
        if (!empty($ev['snapshot_path'])) {
            $snapshot = '/api/system/events/' . (int) $ev['id'] . '/snapshot';
        }

        return [
            'id' => (int) $ev['id'],
            'camera_id' => $ev['camera_id'],
            'camera_name' => $ev['camera_name'] ?? $ev['camera_id'],
            'status' => $ev['status'],
            'title' => $ev['title'],
            'description' => $ev['description'],
            'reasons' => array_values(array_unique($reasons)),
            'final_score' => (float) ($ev['score'] ?? 0),
            'snapshot_url' => $snapshot,
            'clip_url' => null,
            'created_at' => strtotime($ev['created_at'] ?? 'now'),
        ];
    }
}
