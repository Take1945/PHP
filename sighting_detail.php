<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/sighting_service.php';

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$sighting = null;
$updates = [];
$alerts = [];
try {
    if ($id) {
        $sighting = find_sighting($id);
        if ($sighting) {
            $updates = sighting_updates($id);
            $alerts = sighting_alerts($id);
        }
    }
} catch (PDOException $e) {
    error_log('[KemoGuard] ' . $e->getMessage());
}

if (!$sighting) {
    http_response_code(404);
}

$animalIcons = ['BEAR' => '🐻', 'BOAR' => '🐗', 'DEER' => '🦌', 'OTHER' => '🐾'];
$animalColors = ['BEAR' => '#dc2626', 'BOAR' => '#f97316', 'DEER' => '#eab308', 'OTHER' => '#6b7280'];
$statusSteps = array_keys(STATUS_LABELS);

render_header($sighting ? '目撃詳細 #' . $sighting['id'] : '目撃情報が見つかりません', 'dashboard');
?>
<?php if (!$sighting): ?>
  <div class="bg-white rounded-2xl shadow p-10 text-center">
    <p class="text-5xl mb-4">🔍</p>
    <p class="font-bold text-lg">目撃情報が見つかりませんでした。</p>
    <a href="index.php" class="inline-block mt-6 px-5 py-2 rounded-lg bg-emerald-700 text-white font-bold">ダッシュボードへ戻る</a>
  </div>
<?php else: ?>
  <?php $currentIndex = array_search($sighting['status'], $statusSteps, true); ?>
  <nav class="text-sm text-slate-500 mb-4"><a href="index.php" class="hover:underline text-emerald-700">ダッシュボード</a> ／ 目撃詳細 #<?= $sighting['id'] ?></nav>

  <div class="grid lg:grid-cols-3 gap-6">
    <section class="lg:col-span-2 space-y-6">
      <div class="bg-white rounded-2xl shadow overflow-hidden">
        <div class="p-6 flex flex-wrap items-start gap-4 border-b" style="border-top: 8px solid <?= $animalColors[$sighting['animal_type']] ?>">
          <span class="w-16 h-16 rounded-2xl flex items-center justify-center text-4xl text-white shadow" style="background: <?= $animalColors[$sighting['animal_type']] ?>"><?= $animalIcons[$sighting['animal_type']] ?></span>
          <div class="flex-1 min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <h1 class="text-2xl font-extrabold"><?= h($sighting['animal_label']) ?>の目撃</h1>
              <span class="badge badge-risk-<?= $sighting['risk_level'] ?>"><?= $sighting['risk_level'] === 'HIGH' ? '⚠ ' : '' ?><?= h($sighting['risk_label']) ?></span>
              <span class="badge badge-status-<?= $sighting['status'] ?>"><?= h($sighting['status_label']) ?></span>
            </div>
            <p class="mt-1 text-slate-600">📍 <?= h($sighting['location_label']) ?></p>
          </div>
        </div>
        <dl class="grid sm:grid-cols-2 gap-x-6 gap-y-3 p-6 text-sm">
          <div><dt class="text-slate-500 text-xs font-semibold">目撃日時</dt><dd class="font-semibold"><?= h(date('Y/m/d H:i', strtotime($sighting['sighted_at']))) ?></dd></div>
          <div><dt class="text-slate-500 text-xs font-semibold">頭数</dt><dd class="font-semibold"><?= (int) $sighting['head_count'] ?>頭</dd></div>
          <div><dt class="text-slate-500 text-xs font-semibold">緯度・経度</dt><dd class="font-mono"><?= number_format($sighting['latitude'], 6) ?>, <?= number_format($sighting['longitude'], 6) ?></dd></div>
          <div><dt class="text-slate-500 text-xs font-semibold">投稿者</dt><dd><?= h($sighting['user_name'] ?? '匿名') ?><?php if ($sighting['user_role']): ?><span class="text-xs text-slate-500">（<?= h(ROLE_LABELS[$sighting['user_role']]) ?>）</span><?php endif; ?></dd></div>
          <div class="sm:col-span-2"><dt class="text-slate-500 text-xs font-semibold">目撃状況メモ</dt><dd class="whitespace-pre-wrap leading-relaxed mt-1"><?= h($sighting['description'] ?: '（メモなし）') ?></dd></div>
          <?php if ($sighting['image_url']): ?>
            <div class="sm:col-span-2">
              <dt class="text-slate-500 text-xs font-semibold mb-1">画像</dt>
              <dd><img src="<?= h($sighting['image_url']) ?>" alt="目撃画像" class="max-h-72 rounded-xl border object-contain bg-slate-50" referrerpolicy="no-referrer"></dd>
            </div>
          <?php endif; ?>
        </dl>
      </div>

      <!-- 対応履歴タイムライン -->
      <div class="bg-white rounded-2xl shadow p-6">
        <h2 class="font-bold text-emerald-900 mb-4">🕒 対応履歴タイムライン</h2>
        <ol class="relative border-l-4 border-emerald-100 ml-3 space-y-6" id="timeline">
          <li class="ml-6">
            <span class="absolute -left-[14px] w-6 h-6 rounded-full bg-slate-500 ring-4 ring-white flex items-center justify-center text-xs text-white">📝</span>
            <p class="text-xs text-slate-500"><?= h(date('Y/m/d H:i', strtotime($sighting['created_at']))) ?></p>
            <p class="font-semibold">目撃情報が投稿されました <span class="badge badge-status-UNVERIFIED ml-1">未確認</span></p>
            <p class="text-sm text-slate-600">投稿者：<?= h($sighting['user_name'] ?? '匿名') ?></p>
          </li>
          <?php foreach ($alerts as $alert): ?>
            <li class="ml-6">
              <span class="absolute -left-[14px] w-6 h-6 rounded-full bg-red-600 ring-4 ring-white flex items-center justify-center text-xs text-white">!</span>
              <p class="text-xs text-slate-500"><?= h(date('Y/m/d H:i', strtotime($alert['created_at']))) ?></p>
              <p class="font-semibold text-red-700">自動アラート発信</p>
              <p class="text-sm text-slate-600"><?= h($alert['message']) ?></p>
            </li>
          <?php endforeach; ?>
          <?php foreach ($updates as $u): ?>
            <?php $dot = ['UNVERIFIED' => 'bg-red-500', 'VERIFYING' => 'bg-amber-500', 'RESOLVED' => 'bg-emerald-600'][$u['next_status']] ?? 'bg-slate-500'; ?>
            <li class="ml-6">
              <span class="absolute -left-[14px] w-6 h-6 rounded-full <?= $dot ?> ring-4 ring-white flex items-center justify-center text-xs text-white">✓</span>
              <p class="text-xs text-slate-500"><?= h(date('Y/m/d H:i', strtotime($u['created_at']))) ?></p>
              <p class="font-semibold">
                <?php if ($u['prev_status'] === $u['next_status']): ?>
                  対応メモを追加 <span class="badge badge-status-<?= h($u['next_status']) ?>"><?= h($u['next_status_label']) ?></span>
                <?php else: ?>
                  <span class="badge badge-status-<?= h($u['prev_status']) ?>"><?= h($u['prev_status_label']) ?></span>
                  <span class="mx-1 text-slate-400">→</span>
                  <span class="badge badge-status-<?= h($u['next_status']) ?>"><?= h($u['next_status_label']) ?></span>
                <?php endif; ?>
              </p>
              <?php if ($u['note']): ?><p class="text-sm mt-1 bg-slate-50 border rounded-lg px-3 py-2 whitespace-pre-wrap"><?= h($u['note']) ?></p><?php endif; ?>
              <p class="text-xs text-slate-500 mt-1">担当：<?= h($u['user_name'] ?? '不明') ?><?= $u['user_role_label'] ? '（' . h($u['user_role_label']) . '）' : '' ?></p>
            </li>
          <?php endforeach; ?>
        </ol>
      </div>
    </section>

    <aside class="space-y-6">
      <div class="bg-white rounded-2xl shadow overflow-hidden">
        <div id="miniMap" class="h-64"
             data-lat="<?= h((string) $sighting['latitude']) ?>" data-lng="<?= h((string) $sighting['longitude']) ?>"
             data-animal="<?= h($sighting['animal_type']) ?>"></div>
        <div class="px-4 py-2 text-xs text-slate-500">青・緑・紫の円は監視エリアです</div>
      </div>

      <!-- 対応ステータス更新フォーム -->
      <div class="bg-white rounded-2xl shadow p-6">
        <h2 class="font-bold text-emerald-900">🛠 対応ステータス更新</h2>
        <p class="text-xs text-slate-500 mb-4">自治体・猟友会・地域管理者向け</p>
        <ol class="flex items-center mb-5">
          <?php foreach ($statusSteps as $i => $step): ?>
            <li class="flex-1 flex flex-col items-center text-xs font-bold <?= $i <= $currentIndex ? 'text-emerald-700' : 'text-slate-400' ?>">
              <span class="w-8 h-8 rounded-full flex items-center justify-center mb-1 <?= $i <= $currentIndex ? 'bg-emerald-600 text-white' : 'bg-slate-200' ?>"><?= $i + 1 ?></span>
              <?= h(STATUS_LABELS[$step]) ?>
            </li>
            <?php if ($i < count($statusSteps) - 1): ?><li class="w-6 h-1 rounded <?= $i < $currentIndex ? 'bg-emerald-600' : 'bg-slate-200' ?> -mt-5"></li><?php endif; ?>
          <?php endforeach; ?>
        </ol>
        <?php $isAdmin = (current_user()['role'] ?? '') === 'ADMIN'; ?>
        <?php if (!$isAdmin): ?>
          <div class="mb-3 text-xs bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-3">
            ステータス更新は自治体・鳥獣対策担当（管理者）のみ実行できます。画面右上の「利用者」で <strong>高橋 誠</strong> を選択してください。
          </div>
        <?php endif; ?>
        <form id="statusForm" class="space-y-4" data-sighting-id="<?= $sighting['id'] ?>">
          <fieldset <?= $isAdmin ? '' : 'disabled' ?> class="space-y-4 disabled:opacity-60">
            <div class="grid grid-cols-3 gap-2">
              <?php foreach (STATUS_LABELS as $k => $v): ?>
                <label class="choice-card">
                  <input type="radio" name="next_status" value="<?= $k ?>" class="peer sr-only" <?= $k === $sighting['status'] ? 'checked' : '' ?>>
                  <span class="choice-body status-choice-<?= $k ?> text-sm font-bold"><?= h($v) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
            <div>
              <label for="statusNote" class="form-label">対応メモ</label>
              <textarea id="statusNote" name="note" rows="3" class="form-input" placeholder="例）パトロール実施・電気柵点検完了"></textarea>
              <div class="flex flex-wrap gap-1 mt-2">
                <?php foreach (['現地確認に出動しました', 'パトロール実施・電気柵点検完了', '猟友会へ箱わな設置を依頼', '防災無線・学校へ注意喚起済み'] as $tpl): ?>
                  <button type="button" class="note-template text-[11px] px-2 py-1 rounded-full bg-slate-100 hover:bg-slate-200"><?= h($tpl) ?></button>
                <?php endforeach; ?>
              </div>
            </div>
            <p id="statusError" class="text-sm text-red-600 font-semibold"></p>
            <button type="submit" class="w-full py-2.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white font-bold shadow disabled:bg-slate-400">ステータスを更新する</button>
          </fieldset>
        </form>
      </div>
    </aside>
  </div>
<?php endif; ?>
<?php
render_footer($sighting ? ['assets/js/detail.js'] : []);
