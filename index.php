<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

render_header('ダッシュボード・目撃マップ', 'dashboard');
?>
<!-- 緊急アラートバナー -->
<section id="emergencyBanner" class="hidden mb-5"></section>

<!-- サマリーカード -->
<section class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
  <div class="bg-white rounded-2xl shadow p-5 border-l-8 border-emerald-600">
    <p class="text-sm text-slate-500 font-semibold">総目撃件数</p>
    <p class="mt-1 text-3xl font-extrabold text-emerald-800"><span id="statTotal">-</span><span class="text-base ml-1">件</span></p>
    <p class="text-xs text-slate-400 mt-1">登録済みのすべての目撃情報</p>
  </div>
  <div class="bg-white rounded-2xl shadow p-5 border-l-8 border-sky-500">
    <p class="text-sm text-slate-500 font-semibold">直近24時間の出没</p>
    <p class="mt-1 text-3xl font-extrabold text-sky-700"><span id="statLast24h">-</span><span class="text-base ml-1">件</span></p>
    <p class="text-xs text-slate-400 mt-1">目撃日時が24時間以内</p>
  </div>
  <div class="bg-white rounded-2xl shadow p-5 border-l-8 border-red-600">
    <p class="text-sm text-slate-500 font-semibold">高危険度（警戒）</p>
    <p class="mt-1 text-3xl font-extrabold text-red-700"><span id="statHigh">-</span><span class="text-base ml-1">件</span></p>
    <p class="text-xs text-slate-400 mt-1">クマ等、危険度「高：警戒」</p>
  </div>
  <div class="bg-white rounded-2xl shadow p-5 border-l-8 border-amber-500">
    <p class="text-sm text-slate-500 font-semibold">未確認・対応中</p>
    <p class="mt-1 text-3xl font-extrabold text-amber-600"><span id="statOpen">-</span><span class="text-base ml-1">件</span></p>
    <p class="text-xs text-slate-400 mt-1" id="statOpenDetail">未確認 - ／ 確認中 -</p>
  </div>
</section>

<section class="grid lg:grid-cols-3 gap-6">
  <!-- 地図 -->
  <div class="lg:col-span-2 bg-white rounded-2xl shadow overflow-hidden flex flex-col">
    <div class="px-5 py-3 border-b flex flex-wrap items-center gap-x-4 gap-y-2">
      <h2 class="font-bold text-emerald-900">🗺️ 目撃マップ</h2>
      <div class="flex flex-wrap items-center gap-3 text-xs text-slate-600">
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-red-600"></span>クマ</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-orange-500"></span>イノシシ</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-yellow-500"></span>シカ</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full bg-gray-500"></span>その他</span>
        <span class="text-slate-300">|</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full border-2 border-blue-600 bg-blue-600/20"></span>通学路</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full border-2 border-green-600 bg-green-600/20"></span>農地</span>
        <span class="flex items-center gap-1"><span class="w-3 h-3 rounded-full border-2 border-purple-600 bg-purple-600/20"></span>住宅地</span>
      </div>
    </div>
    <div class="relative">
      <div id="map" class="h-[460px] lg:h-[600px]"></div>
      <div class="absolute bottom-3 left-3 z-[500] bg-white/90 backdrop-blur rounded-lg shadow px-3 py-2 text-xs text-slate-700 pointer-events-none">
        💡 地図をクリックすると、その地点の目撃情報を投稿できます
      </div>
    </div>
  </div>

  <!-- 絞り込み＆一覧 -->
  <div class="bg-white rounded-2xl shadow flex flex-col lg:h-[655px]">
    <div class="px-5 py-3 border-b">
      <div class="flex items-center justify-between">
        <h2 class="font-bold text-emerald-900">📋 目撃一覧</h2>
        <span class="text-xs text-slate-500"><span id="listCount">0</span>件表示</span>
      </div>
      <form id="filterForm" class="grid grid-cols-3 gap-2 mt-3">
        <select name="animal_type" class="form-input !py-1.5 !text-xs" aria-label="獣種">
          <option value="">獣種：すべて</option>
          <?php foreach (ANIMAL_LABELS as $k => $v): ?><option value="<?= $k ?>"><?= h($v) ?></option><?php endforeach; ?>
        </select>
        <select name="risk_level" class="form-input !py-1.5 !text-xs" aria-label="危険度">
          <option value="">危険度：すべて</option>
          <?php foreach (RISK_LABELS as $k => $v): ?><option value="<?= $k ?>"><?= h($v) ?></option><?php endforeach; ?>
        </select>
        <select name="status" class="form-input !py-1.5 !text-xs" aria-label="対応ステータス">
          <option value="">状況：すべて</option>
          <?php foreach (STATUS_LABELS as $k => $v): ?><option value="<?= $k ?>"><?= h($v) ?></option><?php endforeach; ?>
        </select>
      </form>
    </div>
    <ul id="sightingList" class="flex-1 overflow-y-auto p-3 space-y-2 max-h-[600px] lg:max-h-none"></ul>
  </div>
</section>
<?php
render_footer(['assets/js/dashboard.js']);
