<?php
/**
 * 統計 API
 *  GET /api/stats.php   サマリーカード・獣種別・時間帯別・ステータス別・日別の集計
 */
declare(strict_types=1);

require_once __DIR__ . '/../includes/api.php';

allow_methods('GET');
$pdo = db();

$summary = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        SUM(sighted_at >= NOW() - INTERVAL 24 HOUR) AS last24h,
        SUM(risk_level = 'HIGH') AS high_risk,
        SUM(status IN ('UNVERIFIED', 'VERIFYING')) AS open_cases,
        SUM(status = 'UNVERIFIED') AS unverified,
        SUM(status = 'VERIFYING') AS verifying
     FROM sightings"
)->fetch();
$summary = array_map('intval', $summary);

$byAnimal = array_fill_keys(array_keys(ANIMAL_LABELS), 0);
foreach ($pdo->query('SELECT animal_type, SUM(head_count) AS heads, COUNT(*) AS cnt FROM sightings GROUP BY animal_type') as $r) {
    $byAnimal[$r['animal_type']] = (int) $r['cnt'];
}

$byStatus = array_fill_keys(array_keys(STATUS_LABELS), 0);
foreach ($pdo->query('SELECT status, COUNT(*) AS cnt FROM sightings GROUP BY status') as $r) {
    $byStatus[$r['status']] = (int) $r['cnt'];
}

// 時間帯：早朝 5-8時 / 日中 9-15時 / 夕方 16-18時 / 夜間 19-4時
$slots = ['EARLY' => '早朝 (5-8時)', 'DAY' => '日中 (9-15時)', 'EVENING' => '夕方 (16-18時)', 'NIGHT' => '夜間 (19-4時)'];
$byTime = [];
foreach (array_keys($slots) as $slot) {
    $byTime[$slot] = array_fill_keys(array_keys(ANIMAL_LABELS), 0);
}
$sql = "SELECT
          CASE
            WHEN HOUR(sighted_at) BETWEEN 5 AND 8 THEN 'EARLY'
            WHEN HOUR(sighted_at) BETWEEN 9 AND 15 THEN 'DAY'
            WHEN HOUR(sighted_at) BETWEEN 16 AND 18 THEN 'EVENING'
            ELSE 'NIGHT'
          END AS slot,
          animal_type, COUNT(*) AS cnt
        FROM sightings GROUP BY slot, animal_type";
foreach ($pdo->query($sql) as $r) {
    $byTime[$r['slot']][$r['animal_type']] = (int) $r['cnt'];
}

// 直近14日間の日別件数
$daily = [];
for ($i = 13; $i >= 0; $i--) {
    $daily[date('Y-m-d', strtotime("-$i day"))] = 0;
}
foreach ($pdo->query('SELECT DATE(sighted_at) AS d, COUNT(*) AS cnt FROM sightings WHERE sighted_at >= CURDATE() - INTERVAL 13 DAY GROUP BY d') as $r) {
    if (isset($daily[$r['d']])) {
        $daily[$r['d']] = (int) $r['cnt'];
    }
}

json_response([
    'ok'             => true,
    'summary'        => $summary,
    'animal_labels'  => ANIMAL_LABELS,
    'status_labels'  => STATUS_LABELS,
    'time_slots'     => $slots,
    'by_animal'      => $byAnimal,
    'by_status'      => $byStatus,
    'by_time_slot'   => $byTime,
    'daily'          => $daily,
]);
