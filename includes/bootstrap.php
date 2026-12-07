<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Tokyo');
mb_internal_encoding('UTF-8');

const ANIMAL_LABELS = [
    'BEAR'  => 'クマ',
    'BOAR'  => 'イノシシ',
    'DEER'  => 'シカ',
    'OTHER' => 'その他',
];

const RISK_LABELS = [
    'HIGH'   => '高：警戒',
    'MEDIUM' => '中：要注意',
    'LOW'    => '低：目撃のみ',
];

const STATUS_LABELS = [
    'UNVERIFIED' => '未確認',
    'VERIFYING'  => '確認中',
    'RESOLVED'   => '対応済',
];

const ZONE_TYPE_LABELS = [
    'SCHOOL_ROUTE' => '通学路',
    'FARMLAND'     => '農地',
    'RESIDENTIAL'  => '住宅地',
];

const ROLE_LABELS = [
    'RESIDENT' => '地域住民',
    'FARMER'   => '農家',
    'ADMIN'    => '自治体・鳥獣対策担当',
];

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $cfg = require __DIR__ . '/../config/database.php';
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['database'],
        $cfg['charset']
    );
    $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = " . $pdo->quote($cfg['timezone']));
    return $pdo;
}

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * ハバーサイン公式で2点間の距離（メートル）を算出する。
 */
function haversine_distance(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $earthRadius = 6371000.0;
    $phi1 = deg2rad($lat1);
    $phi2 = deg2rad($lat2);
    $dPhi = deg2rad($lat2 - $lat1);
    $dLambda = deg2rad($lng2 - $lng1);

    $a = sin($dPhi / 2) ** 2 + cos($phi1) * cos($phi2) * sin($dLambda / 2) ** 2;
    return 2 * $earthRadius * asin(min(1.0, sqrt($a)));
}

function all_users(): array
{
    return db()->query('SELECT id, name, email, role FROM users ORDER BY id')->fetchAll();
}

/**
 * デモ用の簡易ログイン：Cookie `kg_user_id` で操作ユーザーを切り替える。
 * 未設定時は管理者（role = ADMIN）の先頭ユーザーを使用する。
 */
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = filter_input(INPUT_COOKIE, 'kg_user_id', FILTER_VALIDATE_INT);
    if ($id) {
        $stmt = db()->prepare('SELECT id, name, email, role FROM users WHERE id = ?');
        $stmt->execute([$id]);
        $user = $stmt->fetch() ?: null;
    }
    if (empty($user)) {
        $user = db()->query("SELECT id, name, email, role FROM users ORDER BY role = 'ADMIN' DESC, id LIMIT 1")->fetch() ?: null;
    }
    return $user;
}

function unread_alert_count(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM alerts WHERE is_read = 0')->fetchColumn();
}

/**
 * DB の DATETIME（Asia/Tokyo）をタイムゾーン付き ISO 8601 文字列に変換する。
 */
function iso_datetime(?string $value): ?string
{
    if ($value === null || $value === '') {
        return null;
    }
    return (new DateTimeImmutable($value, new DateTimeZone('Asia/Tokyo')))->format(DATE_ATOM);
}

function format_sighting(array $row): array
{
    return [
        'id'             => (int) $row['id'],
        'user_id'        => $row['user_id'] !== null ? (int) $row['user_id'] : null,
        'user_name'      => $row['user_name'] ?? null,
        'user_role'      => $row['user_role'] ?? null,
        'animal_type'    => $row['animal_type'],
        'animal_label'   => ANIMAL_LABELS[$row['animal_type']] ?? $row['animal_type'],
        'risk_level'     => $row['risk_level'],
        'risk_label'     => RISK_LABELS[$row['risk_level']] ?? $row['risk_level'],
        'status'         => $row['status'],
        'status_label'   => STATUS_LABELS[$row['status']] ?? $row['status'],
        'latitude'       => (float) $row['latitude'],
        'longitude'      => (float) $row['longitude'],
        'location_label' => $row['location_label'],
        'head_count'     => (int) $row['head_count'],
        'description'    => $row['description'],
        'image_url'      => $row['image_url'],
        'sighted_at'     => iso_datetime($row['sighted_at']),
        'created_at'     => iso_datetime($row['created_at']),
    ];
}

function format_zone(array $row): array
{
    return [
        'id'              => (int) $row['id'],
        'name'            => $row['name'],
        'zone_type'       => $row['zone_type'],
        'zone_type_label' => ZONE_TYPE_LABELS[$row['zone_type']] ?? $row['zone_type'],
        'center_lat'      => (float) $row['center_lat'],
        'center_lng'      => (float) $row['center_lng'],
        'radius_meters'   => (float) $row['radius_meters'],
        'alert_enabled'   => (bool) $row['alert_enabled'],
    ];
}
