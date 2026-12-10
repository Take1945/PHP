<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

const LOCATION_PRESETS = [
    ['label' => '津久井中央小学校 正門前（三ケ木）', 'lat' => 35.59620, 'lng' => 139.23880],
    ['label' => '根小屋 城山登山口',                 'lat' => 35.58750, 'lng' => 139.25500],
    ['label' => '根小屋 観光農園 入口',               'lat' => 35.58850, 'lng' => 139.25700],
    ['label' => '相模湖駅 北口ロータリー',            'lat' => 35.61500, 'lng' => 139.19050],
    ['label' => '津久井湖 花の苑地',                  'lat' => 35.59350, 'lng' => 139.26800],
    ['label' => '青山 道志川橋付近',                  'lat' => 35.60500, 'lng' => 139.24500],
    ['label' => '寸沢嵐 農道',                        'lat' => 35.60800, 'lng' => 139.21500],
];

const SAMPLE_IMAGES = [
    ['label' => 'クマ',     'url' => 'assets/img/samples/bear.svg'],
    ['label' => 'イノシシ', 'url' => 'assets/img/samples/boar.svg'],
    ['label' => 'シカ',     'url' => 'assets/img/samples/deer.svg'],
    ['label' => '足跡・痕跡', 'url' => 'assets/img/samples/other.svg'],
];

/**
 * 共通レイアウトの開始部分（<head>・ヘッダー・通知ドロワー）を出力する。
 */
function render_header(string $title, string $active, array $options = []): void
{
    try {
        $user = current_user();
        $users = all_users();
        $unread = unread_alert_count();
        $dbError = null;
    } catch (PDOException $e) {
        error_log('[KemoGuard] ' . $e->getMessage());
        $user = null;
        $users = [];
        $unread = 0;
        $dbError = 'データベースに接続できません。config/database.php の設定と MySQL の起動状態、database/init.sql の投入を確認してください。';
    }

    $config = [
        'center'        => ['lat' => 35.605, 'lng' => 139.245],
        'currentUser'   => $user,
        'animalLabels'  => ANIMAL_LABELS,
        'riskLabels'    => RISK_LABELS,
        'statusLabels'  => STATUS_LABELS,
        'zoneTypeLabels'=> ZONE_TYPE_LABELS,
        'roleLabels'    => ROLE_LABELS,
        'presets'       => LOCATION_PRESETS,
        'sampleImages'  => SAMPLE_IMAGES,
    ];
    $nav = [
        'dashboard' => ['href' => 'index.php',     'label' => 'ダッシュボード・目撃マップ'],
        'analytics' => ['href' => 'analytics.php', 'label' => '出没分析・監視エリア'],
    ];
    ?>
<!DOCTYPE html>
<html lang="ja">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= h($title) ?> | KemoGuard（ケモガード）</title>
  <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>🛡️</text></svg>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Noto+Sans+JP:wght@400;500;700;800&display=swap">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
  <?php if (!empty($options['chart'])): ?>
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
  <?php endif; ?>
  <link rel="stylesheet" href="assets/css/app.css">
  <script>window.KG_CONFIG = <?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
</head>
<body class="bg-slate-100 text-slate-800 min-h-screen">
  <header class="sticky top-0 z-[1100] bg-emerald-900 text-white shadow-lg">
    <div class="max-w-7xl mx-auto px-4 py-3 flex flex-wrap items-center gap-3">
      <a href="index.php" class="flex items-center gap-2 mr-4">
        <span class="text-2xl">🛡️</span>
        <span class="leading-tight">
          <span class="block text-xl font-extrabold tracking-wide">KemoGuard</span>
          <span class="block text-[11px] text-emerald-200">ケモガード｜地域連携 害獣出没共有サービス</span>
        </span>
      </a>
      <nav class="flex gap-1 text-sm">
        <?php foreach ($nav as $key => $item): ?>
          <a href="<?= h($item['href']) ?>"
             class="px-3 py-2 rounded-lg font-semibold <?= $active === $key ? 'bg-white text-emerald-900' : 'text-emerald-50 hover:bg-emerald-800' ?>">
            <?= h($item['label']) ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="ml-auto flex items-center gap-2">
        <label class="flex items-center gap-1 text-xs text-emerald-100">
          <span class="hidden md:inline">利用者</span>
          <select id="userSwitcher" aria-label="利用者" class="text-slate-800 text-sm rounded-md px-2 py-1 max-w-[9rem] md:max-w-none">
            <?php foreach ($users as $u): ?>
              <option value="<?= (int) $u['id'] ?>" <?= $user && (int) $user['id'] === (int) $u['id'] ? 'selected' : '' ?>>
                <?= h($u['name']) ?>（<?= h(ROLE_LABELS[$u['role']]) ?>）
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <button id="alertBell" type="button" class="relative p-2 rounded-full hover:bg-emerald-800" aria-label="通知を開く">
          <svg xmlns="http://www.w3.org/2000/svg" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.4-1.4A2 2 0 0118 14.2V11a6 6 0 00-4-5.7V5a2 2 0 10-4 0v.3C7.7 6.2 6 8.4 6 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
          <span id="alertBadge" class="absolute -top-0.5 -right-0.5 min-w-[1.25rem] h-5 px-1 rounded-full bg-red-600 text-white text-xs font-bold flex items-center justify-center ring-2 ring-emerald-900 <?= $unread > 0 ? '' : 'hidden' ?>"><?= $unread ?></span>
        </button>
        <button type="button" data-open-post class="flex items-center gap-1 bg-amber-400 hover:bg-amber-300 text-emerald-950 font-bold px-4 py-2 rounded-lg shadow">
          <span class="text-lg leading-none">＋</span> 目撃情報を投稿
        </button>
      </div>
    </div>
  </header>

  <!-- 通知ドロワー -->
  <div id="drawerOverlay" class="fixed inset-0 bg-black/40 z-[1200] hidden"></div>
  <aside id="alertDrawer" class="fixed top-0 right-0 h-full w-full max-w-md bg-white z-[1300] shadow-2xl translate-x-full transition-transform duration-300 flex flex-col">
    <div class="flex items-center justify-between px-5 py-4 border-b bg-emerald-900 text-white">
      <h2 class="font-bold text-lg">🔔 通知・アラート</h2>
      <div class="flex items-center gap-2">
        <button id="markAllRead" type="button" class="text-xs bg-emerald-700 hover:bg-emerald-600 px-3 py-1.5 rounded">すべて既読にする</button>
        <button id="closeDrawer" type="button" class="text-2xl leading-none px-2" aria-label="閉じる">×</button>
      </div>
    </div>
    <ul id="alertList" class="flex-1 overflow-y-auto divide-y"></ul>
  </aside>

  <?php if ($dbError): ?>
    <div class="max-w-7xl mx-auto px-4 mt-4">
      <div class="bg-red-100 border border-red-300 text-red-800 rounded-lg p-4 font-semibold"><?= h($dbError) ?></div>
    </div>
  <?php endif; ?>

  <main class="max-w-7xl mx-auto px-4 py-6">
<?php
}

/**
 * 共通レイアウトの終了部分（新規投稿モーダル・共通スクリプト）を出力する。
 */
function render_footer(array $scripts = []): void
{
    ?>
  </main>

  <footer class="text-center text-xs text-slate-500 py-6">
    KemoGuard（ケモガード） — 地域で守る、クマ・イノシシ・シカ出没情報の共有プラットフォーム ／ 地図データ © OpenStreetMap contributors
  </footer>

  <?php require __DIR__ . '/post_modal.php'; ?>

  <div id="toastContainer" class="fixed bottom-6 left-1/2 -translate-x-1/2 z-[3000] flex flex-col gap-2 items-center"></div>

  <script src="assets/js/common.js"></script>
  <?php foreach ($scripts as $src): ?>
  <script src="<?= h($src) ?>"></script>
  <?php endforeach; ?>
</body>
</html>
<?php
}
