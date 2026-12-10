<?php
/** 新規目撃情報 投稿モーダル（全画面共通） */
?>
<div id="postModal" class="fixed inset-0 z-[2000] hidden" role="dialog" aria-modal="true" aria-labelledby="postModalTitle">
  <div class="absolute inset-0 bg-black/50" data-close-post></div>
  <div class="relative mx-auto my-4 md:my-8 w-[95%] max-w-5xl bg-white rounded-2xl shadow-2xl max-h-[95vh] overflow-y-auto">
    <div class="sticky top-0 z-10 flex items-center justify-between px-6 py-4 border-b bg-amber-50 rounded-t-2xl">
      <h2 id="postModalTitle" class="text-lg font-bold text-emerald-900">📍 目撃情報を投稿する</h2>
      <button type="button" class="text-2xl leading-none text-slate-500 hover:text-slate-800" data-close-post aria-label="閉じる">×</button>
    </div>
    <form id="postForm" class="p-6 grid md:grid-cols-2 gap-6" novalidate>
      <div class="space-y-5">
        <div>
          <p class="form-label">獣種 <span class="req">必須</span></p>
          <div class="grid grid-cols-4 gap-2" id="animalChoices">
            <?php foreach ([['BEAR', '🐻', 'クマ'], ['BOAR', '🐗', 'イノシシ'], ['DEER', '🦌', 'シカ'], ['OTHER', '🐾', 'その他']] as [$val, $icon, $label]): ?>
              <label class="choice-card">
                <input type="radio" name="animal_type" value="<?= $val ?>" class="peer sr-only">
                <span class="choice-body animal-<?= strtolower($val) ?>"><span class="text-2xl"><?= $icon ?></span><span class="text-sm font-bold"><?= $label ?></span></span>
              </label>
            <?php endforeach; ?>
          </div>
          <p class="field-error" data-error-for="animal_type"></p>
        </div>

        <div>
          <p class="form-label">危険度 <span class="req">必須</span></p>
          <div class="grid grid-cols-3 gap-2" id="riskChoices">
            <?php foreach ([['HIGH', '高：警戒', 'risk-high'], ['MEDIUM', '中：要注意', 'risk-medium'], ['LOW', '低：目撃のみ', 'risk-low']] as [$val, $label, $cls]): ?>
              <label class="choice-card">
                <input type="radio" name="risk_level" value="<?= $val ?>" class="peer sr-only">
                <span class="choice-body <?= $cls ?>"><span class="text-sm font-bold"><?= $label ?></span></span>
              </label>
            <?php endforeach; ?>
          </div>
          <p id="bearRiskNote" class="hidden mt-1 text-xs text-red-700 font-semibold">⚠ クマが選択されたため、危険度は自動的に「高：警戒」に設定されます。</p>
          <p class="field-error" data-error-for="risk_level"></p>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="form-label" for="sightedAt">目撃日時 <span class="req">必須</span></label>
            <input id="sightedAt" name="sighted_at" type="datetime-local" class="form-input">
            <p class="field-error" data-error-for="sighted_at"></p>
          </div>
          <div>
            <label class="form-label" for="headCount">頭数</label>
            <select id="headCount" name="head_count" class="form-input">
              <?php for ($i = 1; $i <= 10; $i++): ?>
                <option value="<?= $i ?>"><?= $i ?>頭<?= $i === 10 ? '以上' : '' ?></option>
              <?php endfor; ?>
            </select>
            <p class="field-error" data-error-for="head_count"></p>
          </div>
        </div>

        <div>
          <label class="form-label" for="description">目撃状況メモ</label>
          <textarea id="description" name="description" rows="3" class="form-input" placeholder="例）通学路脇の竹林で親子連れのイノシシを目撃。地面を掘り返した跡あり。"></textarea>
          <p class="field-error" data-error-for="description"></p>
        </div>

        <div>
          <label class="form-label" for="imageUrl">画像URL（任意）</label>
          <input id="imageUrl" name="image_url" type="url" class="form-input" placeholder="https://example.com/photo.jpg">
          <div class="flex flex-wrap gap-2 mt-2" id="sampleImageButtons"></div>
          <img id="imagePreview" alt="" class="hidden mt-2 h-24 rounded-lg border object-cover">
          <p class="field-error" data-error-for="image_url"></p>
        </div>
      </div>

      <div class="space-y-4">
        <div>
          <p class="form-label">位置指定 <span class="req">必須</span></p>
          <p class="text-xs text-slate-500 mb-2">地図をクリックするとピンが立ち、緯度・経度が自動入力されます。</p>
          <div id="postMap" class="h-64 md:h-72 rounded-xl border-2 border-emerald-200"></div>
          <div class="grid grid-cols-2 gap-3 mt-2">
            <div>
              <label class="text-xs text-slate-500" for="postLat">緯度</label>
              <input id="postLat" name="latitude" type="number" step="0.000001" class="form-input" placeholder="35.605000">
            </div>
            <div>
              <label class="text-xs text-slate-500" for="postLng">経度</label>
              <input id="postLng" name="longitude" type="number" step="0.000001" class="form-input" placeholder="139.245000">
            </div>
          </div>
          <p class="field-error" data-error-for="location"></p>
        </div>
        <div>
          <label class="form-label" for="presetSelect">プリセット地点から選ぶ</label>
          <select id="presetSelect" class="form-input"><option value="">― 地点を選択 ―</option></select>
        </div>
        <div>
          <label class="form-label" for="locationLabel">場所の目安 <span class="req">必須</span></label>
          <input id="locationLabel" name="location_label" type="text" maxlength="200" class="form-input" placeholder="例）根小屋 城山登山口付近">
          <p class="field-error" data-error-for="location_label"></p>
        </div>
        <div id="zoneHint" class="hidden text-sm rounded-lg p-3 bg-red-50 border border-red-200 text-red-800"></div>
      </div>

      <div class="md:col-span-2 flex items-center justify-end gap-3 border-t pt-4">
        <p id="postFormError" class="mr-auto text-sm text-red-600 font-semibold"></p>
        <button type="button" class="px-5 py-2.5 rounded-lg border font-semibold hover:bg-slate-50" data-close-post>キャンセル</button>
        <button type="submit" id="postSubmit" class="px-6 py-2.5 rounded-lg bg-emerald-700 hover:bg-emerald-600 text-white font-bold shadow">投稿する</button>
      </div>
    </form>
  </div>
</div>
