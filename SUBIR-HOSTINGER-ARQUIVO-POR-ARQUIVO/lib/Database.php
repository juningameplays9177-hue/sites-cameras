<?php

class Database
{
    private static ?PDO $pdo = null;
    private static array $config = [];
    private static bool $isSqlite = false;

    public static function init(array $config): void
    {
        self::$config = $config['database'] ?? [];
        self::$isSqlite = (self::$config['driver'] ?? 'mysql') === 'sqlite';

        if (self::$isSqlite) {
            $path = self::$config['path'] ?? (dirname(__DIR__) . '/data/horyzon_local.db');
            $dir = dirname($path);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $dsn = 'sqlite:' . $path;
            self::$pdo = new PDO($dsn, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        } else {
            $host = self::$config['host'] ?? 'localhost';
            $port = (int) (self::$config['port'] ?? 3306);
            $name = self::$config['name'] ?? 'horyzon_security';
            $user = self::$config['user'] ?? 'root';
            $pass = self::$config['password'] ?? '';
            $charset = self::$config['charset'] ?? 'utf8mb4';

            $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";

            self::$pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        }

        self::createUsersTable();
        self::ensureUserPhoneColumns();
        self::ensureCameraTables();
    }

    private static function createUsersTable(): void
    {
        if (self::$isSqlite) {
            self::$pdo->exec("
                CREATE TABLE IF NOT EXISTS users (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    username TEXT NOT NULL UNIQUE,
                    email TEXT NOT NULL UNIQUE,
                    password_hash TEXT NOT NULL,
                    full_name TEXT NOT NULL DEFAULT '',
                    phone_ip TEXT NOT NULL DEFAULT '',
                    phone_port INTEGER NOT NULL DEFAULT 8080,
                    pc_server_terms_accepted_at TEXT NULL,
                    pc_server_url TEXT NOT NULL DEFAULT '',
                    is_admin INTEGER NOT NULL DEFAULT 0,
                    is_approved INTEGER NOT NULL DEFAULT 0,
                    is_blocked INTEGER NOT NULL DEFAULT 0,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )
            ");
            return;
        }

        self::$pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                username VARCHAR(100) NOT NULL UNIQUE,
                email VARCHAR(255) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                full_name VARCHAR(255) NOT NULL DEFAULT '',
                phone_ip VARCHAR(45) NOT NULL DEFAULT '',
                phone_port INT UNSIGNED NOT NULL DEFAULT 8080,
                is_admin TINYINT(1) NOT NULL DEFAULT 0,
                is_approved TINYINT(1) NOT NULL DEFAULT 0,
                is_blocked TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private static function ensureCameraTables(): void
    {
        if (self::$isSqlite) {
            self::$pdo->exec("
                CREATE TABLE IF NOT EXISTS cameras (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    camera_id TEXT NOT NULL UNIQUE,
                    name TEXT NOT NULL,
                    location TEXT NOT NULL DEFAULT '',
                    stream_url TEXT NOT NULL DEFAULT '',
                    stream_type TEXT NOT NULL DEFAULT 'snapshot',
                    enabled INTEGER NOT NULL DEFAULT 1,
                    is_online INTEGER NOT NULL DEFAULT 0,
                    last_online_at TEXT NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )
            ");

            self::$pdo->exec("
                CREATE TABLE IF NOT EXISTS camera_events (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    camera_id TEXT NOT NULL,
                    title TEXT NOT NULL DEFAULT '',
                    description TEXT NOT NULL,
                    status TEXT NOT NULL DEFAULT 'pendente',
                    score REAL NOT NULL DEFAULT 0,
                    snapshot_path TEXT NULL,
                    created_at TEXT NOT NULL,
                    updated_at TEXT NOT NULL
                )
            ");
            self::$pdo->exec('CREATE INDEX IF NOT EXISTS idx_camera_events_status ON camera_events (status)');
            self::$pdo->exec('CREATE INDEX IF NOT EXISTS idx_camera_events_camera ON camera_events (camera_id)');
            return;
        }

        self::$pdo->exec("
            CREATE TABLE IF NOT EXISTS cameras (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                camera_id VARCHAR(50) NOT NULL UNIQUE,
                name VARCHAR(120) NOT NULL,
                location VARCHAR(255) NOT NULL DEFAULT '',
                stream_url VARCHAR(500) NOT NULL DEFAULT '',
                stream_type ENUM('snapshot', 'mjpeg') NOT NULL DEFAULT 'snapshot',
                enabled TINYINT(1) NOT NULL DEFAULT 1,
                is_online TINYINT(1) NOT NULL DEFAULT 0,
                last_online_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");

        self::$pdo->exec("
            CREATE TABLE IF NOT EXISTS camera_events (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                camera_id VARCHAR(50) NOT NULL,
                title VARCHAR(255) NOT NULL DEFAULT '',
                description TEXT NOT NULL,
                status ENUM('pendente', 'furto', 'falso_alarme', 'info') NOT NULL DEFAULT 'pendente',
                score DECIMAL(6,2) NOT NULL DEFAULT 0,
                snapshot_path VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                INDEX idx_camera_events_status (status),
                INDEX idx_camera_events_camera (camera_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ");
    }

    private static function ensureUserPhoneColumns(): void
    {
        if (self::$isSqlite) {
            return;
        }

        $columns = [];
        $stmt = self::pdo()->query('SHOW COLUMNS FROM users');
        foreach ($stmt->fetchAll() as $row) {
            $columns[$row['Field']] = true;
        }
        if (empty($columns['phone_ip'])) {
            self::$pdo->exec("ALTER TABLE users ADD COLUMN phone_ip VARCHAR(45) NOT NULL DEFAULT '' AFTER full_name");
        }
        if (empty($columns['phone_port'])) {
            self::$pdo->exec("ALTER TABLE users ADD COLUMN phone_port INT UNSIGNED NOT NULL DEFAULT 8080 AFTER phone_ip");
        }
        if (empty($columns['pc_server_terms_accepted_at'])) {
            self::$pdo->exec("ALTER TABLE users ADD COLUMN pc_server_terms_accepted_at DATETIME NULL AFTER phone_port");
        }
        if (empty($columns['pc_server_url'])) {
            self::$pdo->exec("ALTER TABLE users ADD COLUMN pc_server_url VARCHAR(500) NOT NULL DEFAULT '' AFTER pc_server_terms_accepted_at");
        }
    }

    public static function acceptPcServerTerms(int $userId): ?array
    {
        $stmt = self::pdo()->prepare('UPDATE users SET pc_server_terms_accepted_at = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([self::now(), self::now(), $userId]);
        return self::getUserById($userId);
    }

    public static function updatePcServerUrl(int $userId, string $url): ?array
    {
        $url = rtrim(trim($url), '/');
        $stmt = self::pdo()->prepare('UPDATE users SET pc_server_url = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$url, self::now(), $userId]);
        return self::getUserById($userId);
    }
    public static function updateUserPhone(int $userId, string $phoneIp, int $phonePort = 8080): ?array
    {
        $stmt = self::pdo()->prepare('UPDATE users SET phone_ip = ?, phone_port = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$phoneIp, $phonePort, self::now(), $userId]);
        return self::getUserById($userId);
    }

    private static function pdo(): PDO
    {
        if (!self::$pdo) {
            throw new RuntimeException('Banco de dados não inicializado.');
        }
        return self::$pdo;
    }

    private static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    public static function createUser(
        string $username,
        string $email,
        string $passwordHash,
        string $fullName = '',
        bool $isAdmin = false,
        bool $isApproved = false
    ): int {
        $ts = self::now();
        $stmt = self::pdo()->prepare("
            INSERT INTO users (username, email, password_hash, full_name, is_admin, is_approved, is_blocked, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)
        ");
        $stmt->execute([$username, $email, $passwordHash, $fullName, (int) $isAdmin, (int) $isApproved, $ts, $ts]);
        return (int) self::pdo()->lastInsertId();
    }

    public static function getUserByUsername(string $username): ?array
    {
        $stmt = self::pdo()->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getUserById(int $id): ?array
    {
        $stmt = self::pdo()->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function getUserByEmail(string $email): ?array
    {
        $stmt = self::pdo()->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function updatePassword(int $id, string $passwordHash): void
    {
        $stmt = self::pdo()->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$passwordHash, self::now(), $id]);
    }

    public static function listUsers(): array
    {
        $stmt = self::pdo()->query('
            SELECT id, username, email, full_name, is_admin, is_approved, is_blocked, created_at, updated_at
            FROM users ORDER BY created_at DESC
        ');
        return $stmt->fetchAll();
    }

    public static function updateUserStatus(int $userId, ?bool $isApproved = null, ?bool $isBlocked = null): ?array
    {
        $user = self::getUserById($userId);
        if (!$user) {
            return null;
        }
        if ($user['is_admin']) {
            return $user;
        }

        $approved = $isApproved === null ? (int) $user['is_approved'] : (int) $isApproved;
        $blocked = $isBlocked === null ? (int) $user['is_blocked'] : (int) $isBlocked;
        if ($blocked) {
            $approved = 0;
        }

        $stmt = self::pdo()->prepare('UPDATE users SET is_approved = ?, is_blocked = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$approved, $blocked, self::now(), $userId]);
        return self::getUserById($userId);
    }

    public static function deleteUser(int $userId): bool
    {
        $user = self::getUserById($userId);
        if (!$user || $user['is_admin']) {
            return false;
        }
        $stmt = self::pdo()->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        return true;
    }

    public static function countUsers(): array
    {
        $pdo = self::pdo();
        return [
            'total' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'approved' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_approved = 1 AND is_admin = 0')->fetchColumn(),
            'pending' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_approved = 0 AND is_blocked = 0 AND is_admin = 0')->fetchColumn(),
            'blocked' => (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_blocked = 1')->fetchColumn(),
        ];
    }

    // ── Câmeras (sistema nativo) ─────────────────────────────────────────────

    public static function listCameras(bool $enabledOnly = false): array
    {
        $sql = 'SELECT * FROM cameras';
        if ($enabledOnly) {
            $sql .= ' WHERE enabled = 1';
        }
        $sql .= ' ORDER BY name ASC';
        return self::pdo()->query($sql)->fetchAll();
    }

    public static function getCameraBySlug(string $cameraId): ?array
    {
        $stmt = self::pdo()->prepare('SELECT * FROM cameras WHERE camera_id = ?');
        $stmt->execute([$cameraId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function createCamera(
        string $cameraId,
        string $name,
        string $streamUrl,
        string $location = '',
        string $streamType = 'snapshot',
        bool $enabled = true
    ): int {
        $ts = self::now();
        $stmt = self::pdo()->prepare("
            INSERT INTO cameras (camera_id, name, location, stream_url, stream_type, enabled, is_online, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?)
        ");
        $stmt->execute([
            $cameraId,
            $name,
            $location,
            $streamUrl,
            $streamType === 'mjpeg' ? 'mjpeg' : 'snapshot',
            (int) $enabled,
            $ts,
            $ts,
        ]);
        return (int) self::pdo()->lastInsertId();
    }

    public static function updateCamera(
        string $cameraId,
        string $name,
        string $streamUrl,
        string $location = '',
        string $streamType = 'snapshot',
        ?bool $enabled = null
    ): ?array {
        $cam = self::getCameraBySlug($cameraId);
        if (!$cam) {
            return null;
        }

        $enabledVal = $enabled === null ? (int) $cam['enabled'] : (int) $enabled;
        $stmt = self::pdo()->prepare("
            UPDATE cameras
            SET name = ?, location = ?, stream_url = ?, stream_type = ?, enabled = ?, updated_at = ?
            WHERE camera_id = ?
        ");
        $stmt->execute([
            $name,
            $location,
            $streamUrl,
            $streamType === 'mjpeg' ? 'mjpeg' : 'snapshot',
            $enabledVal,
            self::now(),
            $cameraId,
        ]);
        return self::getCameraBySlug($cameraId);
    }

    public static function deleteCamera(string $cameraId): bool
    {
        $stmt = self::pdo()->prepare('DELETE FROM cameras WHERE camera_id = ?');
        $stmt->execute([$cameraId]);
        return $stmt->rowCount() > 0;
    }

    public static function updateCameraStatus(string $cameraId, bool $online): void
    {
        $ts = self::now();
        if ($online) {
            $stmt = self::pdo()->prepare('UPDATE cameras SET is_online = 1, last_online_at = ?, updated_at = ? WHERE camera_id = ?');
            $stmt->execute([$ts, $ts, $cameraId]);
        } else {
            $stmt = self::pdo()->prepare('UPDATE cameras SET is_online = 0, updated_at = ? WHERE camera_id = ?');
            $stmt->execute([$ts, $cameraId]);
        }
    }

    public static function countEvents(): array
    {
        $pdo = self::pdo();
        $pendente = (int) $pdo->query("SELECT COUNT(*) FROM camera_events WHERE status = 'pendente'")->fetchColumn();
        $furto = (int) $pdo->query("SELECT COUNT(*) FROM camera_events WHERE status = 'furto'")->fetchColumn();
        $falso = (int) $pdo->query("SELECT COUNT(*) FROM camera_events WHERE status = 'falso_alarme'")->fetchColumn();
        $total = $pendente + $furto + $falso;
        $taxa = $total > 0 ? round(($furto + $falso) / $total, 2) : null;

        return [
            'pendente' => $pendente,
            'furto' => $furto,
            'falso_alarme' => $falso,
            'taxa_acerto' => $taxa,
        ];
    }

    public static function listEvents(?string $status = null): array
    {
        $sql = '
            SELECT e.*, c.name AS camera_name
            FROM camera_events e
            LEFT JOIN cameras c ON c.camera_id = e.camera_id
        ';
        $params = [];

        if ($status && $status !== 'all') {
            $sql .= ' WHERE e.status = ?';
            $params[] = $status;
        }

        $sql .= ' ORDER BY e.created_at DESC LIMIT 200';
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public static function getEventById(int $id): ?array
    {
        $stmt = self::pdo()->prepare('
            SELECT e.*, c.name AS camera_name
            FROM camera_events e
            LEFT JOIN cameras c ON c.camera_id = e.camera_id
            WHERE e.id = ?
        ');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public static function createEvent(
        string $cameraId,
        string $title,
        string $description,
        string $status = 'pendente',
        float $score = 0.0,
        ?string $snapshotPath = null
    ): int {
        $allowed = ['pendente', 'furto', 'falso_alarme', 'info'];
        if (!in_array($status, $allowed, true)) {
            $status = 'pendente';
        }

        $ts = self::now();
        $stmt = self::pdo()->prepare("
            INSERT INTO camera_events (camera_id, title, description, status, score, snapshot_path, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([$cameraId, $title, $description, $status, $score, $snapshotPath, $ts, $ts]);
        return (int) self::pdo()->lastInsertId();
    }

    public static function updateEventStatus(int $id, string $status): ?array
    {
        $allowed = ['pendente', 'furto', 'falso_alarme', 'info'];
        if (!in_array($status, $allowed, true)) {
            return null;
        }

        $stmt = self::pdo()->prepare('UPDATE camera_events SET status = ?, updated_at = ? WHERE id = ?');
        $stmt->execute([$status, self::now(), $id]);
        return self::getEventById($id);
    }
}
