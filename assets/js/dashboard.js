/* ダッシュボード：目撃マップ・サマリー・フィルター・一覧・緊急バナー */
(function () {
  'use strict';
  const { api, escapeHtml, formatDateTime, relativeTime, riskBadge, statusBadge, animalBadge, pinIcon, createBaseMap, zoneCircle, PostModal, Alerts, ANIMAL_STYLE } = window.KG;

  const state = { sightings: [], zones: [], markers: new Map(), activeId: null, firstLoad: true, newId: null };
  let map, markerLayer, zoneLayer, clickMarker;

  function isRecentHigh(s) {
    return s.risk_level === 'HIGH' && s.status !== 'RESOLVED' && Date.now() - KG.parseDate(s.sighted_at).getTime() < 24 * 3600 * 1000;
  }

  function popupHtml(s) {
    const style = ANIMAL_STYLE[s.animal_type] || ANIMAL_STYLE.OTHER;
    return `<div class="space-y-2">
      <div class="flex items-center gap-2">
        <span class="text-2xl">${style.icon}</span>
        <span class="font-bold text-base" style="color:${style.color}">${escapeHtml(s.animal_label)}</span>
        ${riskBadge(s.risk_level)}
      </div>
      <table class="text-xs w-full">
        <tr><th class="text-left text-slate-500 pr-2 py-0.5 whitespace-nowrap">日時</th><td>${escapeHtml(formatDateTime(s.sighted_at))}（${escapeHtml(relativeTime(s.sighted_at))}）</td></tr>
        <tr><th class="text-left text-slate-500 pr-2 py-0.5">場所</th><td>${escapeHtml(s.location_label)}</td></tr>
        <tr><th class="text-left text-slate-500 pr-2 py-0.5">頭数</th><td>${s.head_count}頭</td></tr>
        <tr><th class="text-left text-slate-500 pr-2 py-0.5">対応</th><td>${statusBadge(s.status)}</td></tr>
      </table>
      <a href="sighting_detail.php?id=${s.id}" class="block text-center bg-emerald-700 hover:bg-emerald-600 !text-white font-bold rounded-lg py-1.5 text-sm">詳細を見る →</a>
    </div>`;
  }

  function renderSummary(stats) {
    const s = stats.summary;
    document.getElementById('statTotal').textContent = s.total;
    document.getElementById('statLast24h').textContent = s.last24h;
    document.getElementById('statHigh').textContent = s.high_risk;
    document.getElementById('statOpen').textContent = s.open_cases;
    document.getElementById('statOpenDetail').textContent = `未確認 ${s.unverified} ／ 確認中 ${s.verifying}`;
  }

  function renderZones() {
    if (zoneLayer) zoneLayer.remove();
    zoneLayer = L.layerGroup(state.zones.map(zoneCircle)).addTo(map);
  }

  function renderMarkers() {
    markerLayer.clearLayers();
    state.markers.clear();
    state.sightings.forEach((s) => {
      const marker = L.marker([s.latitude, s.longitude], {
        icon: pinIcon(s.animal_type, { pulse: isRecentHigh(s), resolved: s.status === 'RESOLVED', isNew: s.id === state.newId }),
        zIndexOffset: s.risk_level === 'HIGH' ? 1000 : 0,
        title: `${s.animal_label}：${s.location_label}`,
      }).bindPopup(popupHtml(s));
      marker.on('click', () => highlight(s.id, false));
      marker.addTo(markerLayer);
      state.markers.set(s.id, marker);
    });
  }

  function renderList() {
    const list = document.getElementById('sightingList');
    document.getElementById('listCount').textContent = state.sightings.length;
    if (!state.sightings.length) {
      list.innerHTML = '<li class="text-center text-slate-500 py-10 text-sm">条件に一致する目撃情報はありません</li>';
      return;
    }
    list.innerHTML = state.sightings.map((s) => {
      const style = ANIMAL_STYLE[s.animal_type] || ANIMAL_STYLE.OTHER;
      return `<li>
        <div role="button" tabindex="0" data-id="${s.id}" class="sighting-item cursor-pointer border-2 border-slate-100 rounded-xl p-3 hover:border-emerald-300 transition ${s.id === state.activeId ? 'is-active' : ''}">
          <div class="flex items-start gap-3">
            <span class="w-10 h-10 shrink-0 rounded-full flex items-center justify-center text-xl text-white shadow" style="background:${style.color}">${style.icon}</span>
            <div class="flex-1 min-w-0">
              <div class="flex flex-wrap items-center gap-1">
                <span class="font-bold text-sm">${escapeHtml(s.animal_label)} ${s.head_count}頭</span>
                ${riskBadge(s.risk_level)} ${statusBadge(s.status)}
              </div>
              <p class="text-sm text-slate-700 truncate mt-0.5">📍 ${escapeHtml(s.location_label)}</p>
              <div class="flex items-center justify-between mt-1">
                <span class="text-xs text-slate-500">${escapeHtml(formatDateTime(s.sighted_at))}・${escapeHtml(relativeTime(s.sighted_at))}</span>
                <a href="sighting_detail.php?id=${s.id}" class="text-xs font-bold text-emerald-700 hover:underline" data-detail-link>詳細 →</a>
              </div>
            </div>
          </div>
        </div>
      </li>`;
    }).join('');
  }

  function highlight(id, scroll) {
    state.activeId = id;
    document.querySelectorAll('.sighting-item').forEach((el) => el.classList.toggle('is-active', Number(el.dataset.id) === id));
    if (scroll) {
      const el = document.querySelector(`.sighting-item[data-id="${id}"]`);
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }

  function focusSighting(id) {
    const s = state.sightings.find((x) => x.id === id);
    const marker = state.markers.get(id);
    if (!s || !marker) return;
    highlight(id, true);
    map.flyTo([s.latitude, s.longitude], 16, { duration: 0.8 });
    map.once('moveend', () => marker.openPopup());
  }

  function renderBanner(alertData) {
    const el = document.getElementById('emergencyBanner');
    const items = (alertData && alertData.banner) || [];
    if (!items.length) { el.classList.add('hidden'); el.innerHTML = ''; return; }
    const latest = items[0];
    const zoneCount = items.filter((a) => a.zone_id).length;
    const highCount = items.length - zoneCount;
    el.classList.remove('hidden');
    el.innerHTML = `<div class="banner-blink rounded-2xl bg-gradient-to-r from-red-700 to-red-500 text-white shadow-lg p-4 md:p-5 flex flex-col md:flex-row md:items-center gap-3">
      <div class="text-4xl animate-pulse">🚨</div>
      <div class="flex-1">
        <p class="text-xs font-bold tracking-wider text-red-100">緊急アラート ｜ 直近24時間の未確認警報 ${items.length}件（高危険度 ${highCount}件・監視エリア内 ${zoneCount}件）</p>
        <p class="text-lg md:text-xl font-extrabold mt-0.5">${escapeHtml(latest.message)}</p>
        <p class="text-xs text-red-100 mt-0.5">${escapeHtml(formatDateTime(latest.created_at))} 発信 ／ 外出時は周囲に注意し、見かけても近づかないでください。</p>
      </div>
      <div class="flex gap-2 shrink-0">
        <button type="button" data-banner-focus="${latest.sighting_id}" class="bg-white text-red-700 font-bold px-4 py-2 rounded-lg hover:bg-red-50">地図で確認</button>
        <button type="button" data-banner-dismiss class="border border-white/70 font-bold px-4 py-2 rounded-lg hover:bg-white/10">確認済みにする</button>
      </div>
    </div>`;
    el.querySelector('[data-banner-focus]').addEventListener('click', () => {
      const id = latest.sighting_id;
      if (!state.markers.has(id)) {
        document.getElementById('filterForm').reset();
        load().then(() => focusSighting(id));
      } else {
        focusSighting(id);
      }
      document.getElementById('map').scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
    el.querySelector('[data-banner-dismiss]').addEventListener('click', async () => {
      try { await Alerts.markRead(items.map((a) => a.id)); KG.toast('緊急アラートを確認済みにしました'); } catch (e) { KG.toast(e.message, 'error'); }
    });
  }

  async function load() {
    const params = new URLSearchParams(new FormData(document.getElementById('filterForm')));
    const [sightingData, zoneData, stats] = await Promise.all([
      api(`api/sightings.php?${params}`),
      api('api/zones.php'),
      api('api/stats.php'),
    ]);
    state.sightings = sightingData.sightings;
    state.zones = zoneData.zones;
    renderSummary(stats);
    renderZones();
    renderMarkers();
    renderList();
    if (state.firstLoad) {
      state.firstLoad = false;
      const points = state.sightings.map((s) => [s.latitude, s.longitude]).concat(state.zones.map((z) => [z.center_lat, z.center_lng]));
      if (points.length) map.fitBounds(points, { padding: [40, 40], maxZoom: 14 });
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    map = createBaseMap('map', { zoom: 13 });
    markerLayer = L.layerGroup().addTo(map);

    map.on('click', (e) => {
      const { lat, lng } = e.latlng;
      if (clickMarker) clickMarker.remove();
      const wrap = document.createElement('div');
      wrap.className = 'space-y-2 text-center';
      wrap.innerHTML = `<p class="font-bold text-emerald-900">📍 選択した地点</p>
        <p class="text-xs text-slate-600 font-mono">緯度 ${lat.toFixed(6)} / 経度 ${lng.toFixed(6)}</p>
        <button type="button" class="w-full bg-amber-400 hover:bg-amber-300 text-emerald-950 font-bold rounded-lg py-2 text-sm">この地点の目撃情報を投稿する</button>`;
      wrap.querySelector('button').addEventListener('click', () => {
        map.closePopup();
        PostModal.open(lat, lng);
      });
      clickMarker = L.circleMarker([lat, lng], { radius: 8, color: '#065f46', weight: 3, fillColor: '#fbbf24', fillOpacity: 1 })
        .addTo(map).bindPopup(wrap).openPopup();
      clickMarker.on('popupclose', () => { if (clickMarker) { clickMarker.remove(); clickMarker = null; } });
    });

    document.getElementById('filterForm').addEventListener('change', () => load().catch((e) => KG.toast(e.message, 'error')));

    document.getElementById('sightingList').addEventListener('click', (e) => {
      if (e.target.closest('[data-detail-link]')) return;
      const item = e.target.closest('.sighting-item');
      if (item) focusSighting(Number(item.dataset.id));
    });
    document.getElementById('sightingList').addEventListener('keydown', (e) => {
      if (e.target.closest('[data-detail-link]')) return;
      const item = e.target.closest('.sighting-item');
      if (item && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); focusSighting(Number(item.dataset.id)); }
    });

    document.addEventListener('kg:alerts-updated', (e) => renderBanner(e.detail));
    document.addEventListener('kg:sighting-created', async (e) => {
      const created = e.detail.sighting;
      state.newId = created.id;
      document.getElementById('filterForm').reset();
      await load();
      focusSighting(created.id);
    });

    load().catch((e) => KG.toast(e.message, 'error', 8000));
  });
})();
