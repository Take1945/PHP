<?php
/**
 * 監視エリア API
 *  GET    /api/zones.php                              一覧
 *  POST   /api/zones.php   {name, zone_type, center_lat, center_lng, radius_meters}  追加（管理者）
 *  PATCH  /api/zones.php   {id, alert_enabled}        アラート有効/無効の切り替え（管理者）
 *  DELETE /api/zones.php?id=1                         削除（管理者）
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';

allow_methods('GET', 'POST', 'PATCH', 'DELETE');

function zone_with_stats(int $id): ?array
{
    $rows = list_zones($id);
    return $rows[0] ?? null;
}

function list_zones(?int $id = null): array
{
    $sql = 'SELECT z.*,
              (SELECT COUNT(DISTINCT a.sighting_id) FROM alerts a WHERE a.zone_id = z.id) AS alert_sightings
            FROM zones z' . ($id ? ' WHERE z.id = ?' : '') . ' ORDER BY z.id';
    $stmt = db()->prepare($sql);
    $stmt->execute($id ? [$id] : []);
    return array_map(static function (array $r): array {
        $zone = format_zone($r);
        $zone['alert_sightings'] = (int) $r['alert_sightings'];
        return $zone;
    }, $stmt->fetchAll());
}

switch (request_method()) {
    case 'GET':
        json_response(['ok' => true, 'zones' => list_zones()]);

    case 'POST':
        require_admin();
        $input = json_body();
        $errors = [];
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            $errors['name'] = 'エリア名を120文字以内で入力してください。';
        }
        $type = (string) ($input['zone_type'] ?? '');
        if (!array_key_exists($type, ZONE_TYPE_LABELS)) {
            $errors['zone_type'] = 'エリア種別を選択してください。';
        }
        $lat = filter_var($input['center_lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($input['center_lng'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lat < -90 || $lat > 90 || $lng === false || $lng < -180 || $lng > 180) {
            $errors['center'] = '地図をクリックして中心座標を指定してください。';
        }
        $radius = filter_var($input['radius_meters'] ?? 500, FILTER_VALIDATE_FLOAT);
        if ($radius === false || $radius < 50 || $radius > 5000) {
            $errors['radius_meters'] = '半径は50〜5000mで指定してください。';
        }
        if ($errors) {
            throw new ApiException('入力内容を確認してください。', 422, $errors);
        }
        $stmt = db()->prepare('INSERT INTO zones (name, zone_type, center_lat, center_lng, radius_meters, alert_enabled) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->execute([$name, $type, $lat, $lng, $radius, !empty($input['alert_enabled']) || !isset($input['alert_enabled']) ? 1 : 0]);
        json_response(['ok' => true, 'zone' => zone_with_stats((int) db()->lastInsertId())], 201);

    case 'PATCH':
        require_admin();
        $input = json_body();
        $id = filter_var($input['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id || !array_key_exists('alert_enabled', $input)) {
            throw new ApiException('id と alert_enabled を指定してください。', 422);
        }
        $stmt = db()->prepare('UPDATE zones SET alert_enabled = ? WHERE id = ?');
        $stmt->execute([$input['alert_enabled'] ? 1 : 0, $id]);
        $zone = zone_with_stats($id);
        if (!$zone) {
            throw new ApiException('監視エリアが見つかりません。', 404);
        }
        json_response(['ok' => true, 'zone' => $zone]);

    case 'DELETE':
        require_admin();
        $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if (!$id) {
            throw new ApiException('id を指定してください。', 422);
        }
        $stmt = db()->prepare('DELETE FROM zones WHERE id = ?');
        $stmt->execute([$id]);
        if ($stmt->rowCount() === 0) {
            throw new ApiException('監視エリアが見つかりません。', 404);
        }
        json_response(['ok' => true]);
}
