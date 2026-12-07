<?php
/**
 * アラート API
 *  GET  /api/alerts.php                     最新アラート一覧 + 未読件数 + 緊急バナー用データ
 *  POST /api/alerts.php  {ids: [1,2]}       指定アラートを既読化
 *  POST /api/alerts.php  {all: true}        すべて既読化
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/sighting_service.php';

allow_methods('GET', 'POST');

if (request_method() === 'POST') {
    $input = json_body();
    if (!empty($input['all'])) {
        db()->exec('UPDATE alerts SET is_read = 1 WHERE is_read = 0');
    } else {
        $ids = array_values(array_filter(array_map('intval', (array) ($input['ids'] ?? [])), static fn(int $v) => $v > 0));
        if (!$ids) {
            throw new ApiException('既読にするアラートを指定してください。', 422);
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        db()->prepare("UPDATE alerts SET is_read = 1 WHERE id IN ($placeholders)")->execute($ids);
    }
}

$limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]) ?: 30;
$stmt = db()->prepare(
    "SELECT a.*, z.name AS zone_name, s.animal_type, s.risk_level
     FROM alerts a
     JOIN sightings s ON s.id = a.sighting_id
     LEFT JOIN zones z ON z.id = a.zone_id
     ORDER BY a.created_at DESC, a.id DESC
     LIMIT $limit"
);
$stmt->execute();
$alerts = array_map('format_alert', $stmt->fetchAll());

// 緊急バナー：直近24時間の未読アラート
$banner = db()->query(
    "SELECT a.*, z.name AS zone_name, s.animal_type, s.risk_level
     FROM alerts a
     JOIN sightings s ON s.id = a.sighting_id
     LEFT JOIN zones z ON z.id = a.zone_id
     WHERE a.is_read = 0 AND a.created_at >= NOW() - INTERVAL 24 HOUR
     ORDER BY a.created_at DESC, a.id DESC"
)->fetchAll();

json_response([
    'ok'           => true,
    'unread_count' => unread_alert_count(),
    'alerts'       => $alerts,
    'banner'       => array_map('format_alert', $banner),
]);
