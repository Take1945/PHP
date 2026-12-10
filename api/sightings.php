<?php
/**
 * 目撃情報 API
 *  GET  /api/sightings.php                       一覧（animal_type / risk_level / status で絞り込み）
 *  GET  /api/sightings.php?id=1                  詳細（対応履歴・関連アラート付き）
 *  POST /api/sightings.php   (application/json)  新規投稿 + 自動アラート判定
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/sighting_service.php';

allow_methods('GET', 'POST');

if (request_method() === 'GET') {
    $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
    if ($id) {
        $sighting = find_sighting($id);
        if (!$sighting) {
            throw new ApiException('目撃情報が見つかりません。', 404);
        }
        json_response([
            'ok'       => true,
            'sighting' => $sighting,
            'updates'  => sighting_updates($id),
            'alerts'   => sighting_alerts($id),
        ]);
    }

    $filters = [
        'animal_type' => array_keys(ANIMAL_LABELS),
        'risk_level'  => array_keys(RISK_LABELS),
        'status'      => array_keys(STATUS_LABELS),
    ];
    $where = [];
    $params = [];
    foreach ($filters as $column => $allowed) {
        $value = $_GET[$column] ?? '';
        if ($value !== '' && in_array($value, $allowed, true)) {
            $where[] = "s.$column = ?";
            $params[] = $value;
        }
    }
    $sql = SIGHTING_SELECT . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY s.sighted_at DESC, s.id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $rows = array_map('format_sighting', $stmt->fetchAll());

    json_response(['ok' => true, 'count' => count($rows), 'sightings' => $rows]);
}

// ---- POST: 新規投稿 ----
$input = json_body();
$errors = [];

$animal = (string) ($input['animal_type'] ?? '');
if (!array_key_exists($animal, ANIMAL_LABELS)) {
    $errors['animal_type'] = '獣種を選択してください。';
}
$risk = (string) ($input['risk_level'] ?? '');
if (!array_key_exists($risk, RISK_LABELS)) {
    $errors['risk_level'] = '危険度を選択してください。';
}
if ($animal === 'BEAR') {
    $risk = 'HIGH';
}

$lat = filter_var($input['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
$lng = filter_var($input['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
if ($lat === false || $lat < -90 || $lat > 90 || $lng === false || $lng < -180 || $lng > 180) {
    $errors['location'] = '地図をクリックするかプリセット地点を選択して、位置（緯度・経度）を指定してください。';
}

$label = trim((string) ($input['location_label'] ?? ''));
if ($label === '') {
    $errors['location_label'] = '場所の目安を入力してください。';
} elseif (mb_strlen($label) > 200) {
    $errors['location_label'] = '場所の目安は200文字以内で入力してください。';
}

$headCount = filter_var($input['head_count'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
if ($headCount === false) {
    $errors['head_count'] = '頭数は1〜10頭で指定してください。';
}

$sightedAt = null;
$rawSightedAt = trim((string) ($input['sighted_at'] ?? ''));
if ($rawSightedAt === '') {
    $sightedAt = new DateTimeImmutable('now');
} else {
    foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
        $parsed = DateTimeImmutable::createFromFormat('!' . $format, $rawSightedAt);
        if ($parsed !== false) {
            $sightedAt = $parsed;
            break;
        }
    }
    if ($sightedAt === null) {
        $errors['sighted_at'] = '目撃日時の形式が正しくありません。';
    } elseif ($sightedAt > new DateTimeImmutable('+10 minutes')) {
        $errors['sighted_at'] = '未来の日時は指定できません。';
    }
}

$description = trim((string) ($input['description'] ?? ''));
if (mb_strlen($description) > 2000) {
    $errors['description'] = '目撃状況メモは2000文字以内で入力してください。';
}

$imageUrl = trim((string) ($input['image_url'] ?? ''));
if ($imageUrl !== '' && !preg_match('#^(https?://|assets/img/)[^\s"<>]+$#i', $imageUrl)) {
    $errors['image_url'] = '画像URLは http(s):// から始まるURLを入力してください。';
}

if ($errors) {
    throw new ApiException('入力内容を確認してください。', 422, $errors);
}

$user = current_user();
$record = [
    'animal_type'    => $animal,
    'risk_level'     => $risk,
    'latitude'       => (float) $lat,
    'longitude'      => (float) $lng,
    'location_label' => $label,
    'head_count'     => (int) $headCount,
];

$pdo = db();
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare(
        'INSERT INTO sightings
           (user_id, animal_type, risk_level, status, latitude, longitude, location_label, head_count, description, image_url, sighted_at, created_at)
         VALUES (?, ?, ?, \'UNVERIFIED\', ?, ?, ?, ?, ?, ?, ?, NOW())'
    );
    $stmt->execute([
        $user['id'] ?? null,
        $animal,
        $risk,
        $record['latitude'],
        $record['longitude'],
        $label,
        $record['head_count'],
        $description !== '' ? $description : null,
        $imageUrl !== '' ? $imageUrl : null,
        $sightedAt->format('Y-m-d H:i:s'),
    ]);
    $sightingId = (int) $pdo->lastInsertId();
    $alerts = generate_alerts_for_sighting($sightingId, $record);
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

json_response([
    'ok'           => true,
    'sighting'     => find_sighting($sightingId),
    'alerts'       => $alerts,
    'unread_count' => unread_alert_count(),
], 201);
