<?php
/**
 * 対応ステータス更新 API
 *  POST /api/update_status.php  {sighting_id, next_status, note}
 *  sightings.status を更新し、sighting_updates に履歴を保存する（管理者のみ）。
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';
require_once __DIR__ . '/../includes/sighting_service.php';

allow_methods('POST');
$user = require_admin();
$input = json_body();

$sightingId = filter_var($input['sighting_id'] ?? null, FILTER_VALIDATE_INT);
$nextStatus = (string) ($input['next_status'] ?? '');
$note = trim((string) ($input['note'] ?? ''));

$errors = [];
if (!$sightingId) {
    $errors['sighting_id'] = '対象の目撃情報が指定されていません。';
}
if (!array_key_exists($nextStatus, STATUS_LABELS)) {
    $errors['next_status'] = 'ステータスを選択してください。';
}
if (mb_strlen($note) > 2000) {
    $errors['note'] = '対応メモは2000文字以内で入力してください。';
}
if ($errors) {
    throw new ApiException('入力内容を確認してください。', 422, $errors);
}

$pdo = db();
$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('SELECT status FROM sightings WHERE id = ? FOR UPDATE');
    $stmt->execute([$sightingId]);
    $prevStatus = $stmt->fetchColumn();
    if ($prevStatus === false) {
        throw new ApiException('目撃情報が見つかりません。', 404);
    }
    if ($prevStatus === $nextStatus && $note === '') {
        throw new ApiException('ステータスが変更されていません。メモのみ記録する場合は対応メモを入力してください。', 422, ['note' => '対応メモを入力してください。']);
    }

    $pdo->prepare('UPDATE sightings SET status = ? WHERE id = ?')->execute([$nextStatus, $sightingId]);
    $pdo->prepare(
        'INSERT INTO sighting_updates (sighting_id, user_id, prev_status, next_status, note, created_at) VALUES (?, ?, ?, ?, ?, NOW())'
    )->execute([$sightingId, $user['id'], $prevStatus, $nextStatus, $note !== '' ? $note : null]);

    if ($nextStatus === 'RESOLVED') {
        $pdo->prepare('UPDATE alerts SET is_read = 1 WHERE sighting_id = ?')->execute([$sightingId]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

json_response([
    'ok'           => true,
    'sighting'     => find_sighting($sightingId),
    'updates'      => sighting_updates($sightingId),
    'unread_count' => unread_alert_count(),
]);
