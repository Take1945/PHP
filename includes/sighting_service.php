<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

const SIGHTING_SELECT = 'SELECT s.*, u.name AS user_name, u.role AS user_role
    FROM sightings s
    LEFT JOIN users u ON u.id = s.user_id';

function find_sighting(int $id): ?array
{
    $stmt = db()->prepare(SIGHTING_SELECT . ' WHERE s.id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ? format_sighting($row) : null;
}

function sighting_updates(int $sightingId): array
{
    $stmt = db()->prepare(
        'SELECT su.*, u.name AS user_name, u.role AS user_role
         FROM sighting_updates su
         LEFT JOIN users u ON u.id = su.user_id
         WHERE su.sighting_id = ?
         ORDER BY su.created_at ASC, su.id ASC'
    );
    $stmt->execute([$sightingId]);
    return array_map(static fn(array $r) => [
        'id'                => (int) $r['id'],
        'user_name'         => $r['user_name'],
        'user_role_label'   => ROLE_LABELS[$r['user_role'] ?? ''] ?? null,
        'prev_status'       => $r['prev_status'],
        'prev_status_label' => STATUS_LABELS[$r['prev_status']] ?? $r['prev_status'],
        'next_status'       => $r['next_status'],
        'next_status_label' => STATUS_LABELS[$r['next_status']] ?? $r['next_status'],
        'note'              => $r['note'],
        'created_at'        => iso_datetime($r['created_at']),
    ], $stmt->fetchAll());
}

function sighting_alerts(int $sightingId): array
{
    $stmt = db()->prepare(
        'SELECT a.id, a.zone_id, a.message, a.is_read, a.created_at, z.name AS zone_name
         FROM alerts a LEFT JOIN zones z ON z.id = a.zone_id
         WHERE a.sighting_id = ? ORDER BY a.id'
    );
    $stmt->execute([$sightingId]);
    return array_map('format_alert', $stmt->fetchAll());
}

function format_alert(array $r): array
{
    return [
        'id'          => (int) $r['id'],
        'sighting_id' => isset($r['sighting_id']) ? (int) $r['sighting_id'] : null,
        'zone_id'     => $r['zone_id'] !== null ? (int) $r['zone_id'] : null,
        'zone_name'   => $r['zone_name'] ?? null,
        'message'     => $r['message'],
        'is_read'     => (bool) $r['is_read'],
        'created_at'  => iso_datetime($r['created_at']),
        'animal_type' => $r['animal_type'] ?? null,
        'risk_level'  => $r['risk_level'] ?? null,
    ];
}

/**
 * 目撃情報に対する自動アラート判定。
 *  - 危険度 HIGH の場合は警戒アラートを生成
 *  - アラート有効な監視エリアの半径内（ハバーサイン距離）であればエリア警報を生成
 *
 * @return array 生成したアラート
 */
function generate_alerts_for_sighting(int $sightingId, array $s): array
{
    $pdo = db();
    $insert = $pdo->prepare('INSERT INTO alerts (sighting_id, zone_id, message, is_read, created_at) VALUES (?, ?, ?, 0, NOW())');
    $animal = ANIMAL_LABELS[$s['animal_type']];
    $created = [];

    if ($s['risk_level'] === 'HIGH') {
        $message = sprintf('【警戒】%s %d頭の目撃（%s）', $animal, $s['head_count'], $s['location_label']);
        $insert->execute([$sightingId, null, mb_strimwidth($message, 0, 255)]);
        $created[] = ['id' => (int) $pdo->lastInsertId(), 'zone_id' => null, 'zone_name' => null, 'distance_m' => null, 'message' => $message];
    }

    $zones = $pdo->query('SELECT * FROM zones WHERE alert_enabled = 1')->fetchAll();
    foreach ($zones as $zone) {
        $distance = haversine_distance(
            (float) $s['latitude'],
            (float) $s['longitude'],
            (float) $zone['center_lat'],
            (float) $zone['center_lng']
        );
        if ($distance <= (float) $zone['radius_meters']) {
            $message = sprintf('【エリア警報】「%s」内（中心から約%dm）で%sを目撃', $zone['name'], (int) round($distance), $animal);
            $insert->execute([$sightingId, (int) $zone['id'], mb_strimwidth($message, 0, 255)]);
            $created[] = [
                'id'         => (int) $pdo->lastInsertId(),
                'zone_id'    => (int) $zone['id'],
                'zone_name'  => $zone['name'],
                'distance_m' => round($distance, 1),
                'message'    => $message,
            ];
        }
    }

    return $created;
}
