<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';

render_header('出没傾向分析・監視エリア管理', 'analytics', ['chart' => true]);
$isAdmin = (current_user()['role'] ?? '') === 'ADMIN';
?>
<div class="flex flex-wrap items-end justify-between gap-3 mb-5">
  <div>
    <h1 class="text-2xl font-extrabold text-emerald-900">📊 出没傾向分析</h1>
    <p class="text-sm text-slate-500">獣種別・時間帯別の出没傾向から、パトロールや注意喚起の重点時間・エリアを検討できます。</p>
  </div>
  <div class="flex gap-3 text-sm" id="analyticsSummary"></div>
</div>

<section class="grid md:grid-cols-2 xl:grid-cols-3 gap-6 mb-8">
  <div class="bg-white rounded-2xl shadow p-5">
    <h2 class="font-bold text-emerald-900 mb-3">獣種別 目撃件数</h2>
    <div class="h-64"><canvas id="animalBarChart"></canvas></div>
  </div>
  <div class="bg-white rounded-2xl shadow p-5">
    <h2 class="font-bold text-emerald-900 mb-3">獣種別 構成比</h2>
    <div class="h-64"><canvas id="animalPieChart"></canvas></div>
  </div>
  <div class="bg-white rounded-2xl shadow p-5 md:col-span-2 xl:col-span-1">
    <h2 class="font-bold text-emerald-900 mb-3">対応ステータス</h2>
    <div class="h-64"><canvas id="statusChart"></canvas></div>
  </div>
  <div class="bg-white rounded-2xl shadow p-5 md:col-span-2 xl:col-span-2">
    <h2 class="font-bold text-emerald-900 mb-1">時間帯別 出没傾向</h2>
    <p class="text-xs text-slate-500 mb-3">早朝 5-8時 ／ 日中 9-15時 ／ 夕方 16-18時 ／ 夜間 19-4時（獣種別の積み上げ）</p>
    <div class="h-72"><canvas id="timeChart"></canvas></div>
  </div>
  <div class="bg-white rounded-2xl shadow p-5 md:col-span-2 xl:col-span-1">
    <h2 class="font-bold text-emerald-900 mb-3">直近14日間の推移</h2>
    <div class="h-72"><canvas id="dailyChart"></canvas></div>
  </div>
</section>

<div class="flex flex-wrap items-end justify-between gap-3 mb-4">
  <div>
    <h2 class="text-2xl font-extrabold text-emerald-900">🛡️ 監視エリア管理</h2>
    <p class="text-sm text-slate-500">エリア内で目撃が投稿されると（ハバーサイン距離で半径内を判定）、自動でエリア警報が発信されます。</p>
  </div>
</div>
<?php if (!$isAdmin): ?>
  <div class="mb-4 text-sm bg-amber-50 border border-amber-200 text-amber-800 rounded-lg p-3">
    監視エリアの追加・ON/OFF切り替えは自治体・鳥獣対策担当（管理者）のみ実行できます。画面右上の「利用者」で <strong>高橋 誠</strong> を選択してください。
  </div>
<?php endif; ?>

<section class="grid lg:grid-cols-5 gap-6">
  <div class="lg:col-span-3 bg-white rounded-2xl shadow overflow-hidden">
    <table class="w-full text-sm">
      <thead class="bg-emerald-50 text-emerald-900 text-left">
        <tr>
          <th class="px-4 py-3">エリア名</th>
          <th class="px-3 py-3 whitespace-nowrap">種別</th>
          <th class="px-3 py-3 whitespace-nowrap text-right">半径</th>
          <th class="px-3 py-3 whitespace-nowrap text-right">警報件数</th>
          <th class="px-3 py-3 whitespace-nowrap text-center">アラート</th>
          <th class="px-3 py-3"></th>
        </tr>
      </thead>
      <tbody id="zoneTableBody" class="divide-y"></tbody>
    </table>
    <div id="zoneMap" class="h-80 border-t"></div>
  </div>

  <div class="lg:col-span-2 bg-white rounded-2xl shadow p-6">
    <h3 class="font-bold text-emerald-900 mb-4">＋ 監視エリアを追加</h3>
    <form id="zoneForm" class="space-y-4" novalidate>
      <fieldset <?= $isAdmin ? '' : 'disabled' ?> class="space-y-4 disabled:opacity-60">
        <div>
          <label class="form-label" for="zoneName">エリア名 <span class="req">必須</span></label>
          <input id="zoneName" name="name" class="form-input" maxlength="120" placeholder="例）串川地区 通学路エリア">
          <p class="field-error" data-error-for="name"></p>
        </div>
        <div>
          <label class="form-label" for="zoneType">種別 <span class="req">必須</span></label>
          <select id="zoneType" name="zone_type" class="form-input">
            <?php foreach (ZONE_TYPE_LABELS as $k => $v): ?><option value="<?= $k ?>"><?= h($v) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <p class="form-label">中心座標 <span class="req">必須</span></p>
          <p class="text-xs text-slate-500 mb-1">下の地図（エリア一覧の地図）をクリックすると中心座標が入力されます。</p>
          <div class="grid grid-cols-2 gap-2">
            <input id="zoneLat" name="center_lat" type="number" step="0.000001" class="form-input" placeholder="緯度">
            <input id="zoneLng" name="center_lng" type="number" step="0.000001" class="form-input" placeholder="経度">
          </div>
          <p class="field-error" data-error-for="center"></p>
        </div>
        <div>
          <label class="form-label" for="zoneRadius">半径：<span id="zoneRadiusLabel">500</span>m</label>
          <input id="zoneRadius" name="radius_meters" type="range" min="100" max="2000" step="50" value="500" class="w-full accent-emerald-700">
          <p class="field-error" data-error-for="radius_meters"></p>
        </div>
        <p id="zoneFormError" class="text-sm text-red-600 font-semibold"></p>
        <button type="submit" class="w-full py-2.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white font-bold shadow">監視エリアを追加する</button>
      </fieldset>
    </form>
  </div>
</section>
<?php
render_footer(['assets/js/analytics.js']);
