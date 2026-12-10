/* 出没傾向分析（Chart.js）・監視エリア管理 */
(function () {
  'use strict';
  const { api, escapeHtml, createBaseMap, zoneCircle, toast, ANIMAL_STYLE, ZONE_STYLE, isAdmin } = window.KG;
  const CFG = window.KG.config;
  const charts = {};
  let zoneMap, zoneLayer, previewCircle;
  let zones = [];

  Chart.defaults.font.family = '"Hiragino Sans", "Noto Sans JP", "Yu Gothic", sans-serif';

  function upsertChart(id, config) {
    if (charts[id]) charts[id].destroy();
    charts[id] = new Chart(document.getElementById(id), config);
  }

  async function loadStats() {
    const stats = await api('api/stats.php');
    const animals = Object.keys(stats.animal_labels);
    const animalNames = animals.map((a) => `${ANIMAL_STYLE[a].icon} ${stats.animal_labels[a]}`);
    const colors = animals.map((a) => ANIMAL_STYLE[a].color);
    const s = stats.summary;

    document.getElementById('analyticsSummary').innerHTML = [
      ['総目撃', s.total, 'text-emerald-800'],
      ['24時間', s.last24h, 'text-sky-700'],
      ['高危険度', s.high_risk, 'text-red-700'],
      ['対応中', s.open_cases, 'text-amber-600'],
    ].map(([label, value, cls]) => `<div class="bg-white rounded-xl shadow px-4 py-2 text-center"><p class="text-[11px] text-slate-500">${label}</p><p class="text-xl font-extrabold ${cls}">${value}</p></div>`).join('');

    upsertChart('animalBarChart', {
      type: 'bar',
      data: { labels: animalNames, datasets: [{ label: '目撃件数', data: animals.map((a) => stats.by_animal[a]), backgroundColor: colors, borderRadius: 8 }] },
      options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });

    upsertChart('animalPieChart', {
      type: 'doughnut',
      data: { labels: animalNames, datasets: [{ data: animals.map((a) => stats.by_animal[a]), backgroundColor: colors, borderColor: '#fff', borderWidth: 3 }] },
      options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
    });

    const statuses = Object.keys(stats.status_labels);
    upsertChart('statusChart', {
      type: 'pie',
      data: {
        labels: statuses.map((k) => stats.status_labels[k]),
        datasets: [{ data: statuses.map((k) => stats.by_status[k]), backgroundColor: ['#ef4444', '#f59e0b', '#16a34a'], borderColor: '#fff', borderWidth: 3 }],
      },
      options: { maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
    });

    const slots = Object.keys(stats.time_slots);
    upsertChart('timeChart', {
      type: 'bar',
      data: {
        labels: slots.map((k) => stats.time_slots[k]),
        datasets: animals.map((a, i) => ({ label: animalNames[i], data: slots.map((slot) => stats.by_time_slot[slot][a]), backgroundColor: colors[i], borderRadius: 4 })),
      },
      options: {
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom' } },
        scales: { x: { stacked: true }, y: { stacked: true, beginAtZero: true, ticks: { precision: 0 } } },
      },
    });

    const days = Object.keys(stats.daily);
    upsertChart('dailyChart', {
      type: 'line',
      data: {
        labels: days.map((d) => d.slice(5).replace('-', '/')),
        datasets: [{ label: '目撃件数', data: days.map((d) => stats.daily[d]), borderColor: '#047857', backgroundColor: 'rgba(4,120,87,.15)', fill: true, tension: 0.3, pointRadius: 3 }],
      },
      options: { maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } },
    });
  }

  function renderZones() {
    const tbody = document.getElementById('zoneTableBody');
    const admin = isAdmin();
    tbody.innerHTML = zones.length ? zones.map((z) => {
      const st = ZONE_STYLE[z.zone_type];
      return `<tr class="${z.alert_enabled ? '' : 'bg-slate-50 text-slate-500'}" data-zone-row="${z.id}">
        <td class="px-4 py-3">
          <button type="button" class="font-semibold text-left hover:underline" data-zone-focus="${z.id}">${st.icon} ${escapeHtml(z.name)}</button>
          <p class="text-[11px] text-slate-400 font-mono">${z.center_lat.toFixed(5)}, ${z.center_lng.toFixed(5)}</p>
        </td>
        <td class="px-3 py-3"><span class="badge" style="background:${st.color}1f;color:${st.color}">${escapeHtml(z.zone_type_label)}</span></td>
        <td class="px-3 py-3 text-right whitespace-nowrap">${Math.round(z.radius_meters)}m</td>
        <td class="px-3 py-3 text-right">${z.alert_sightings}件</td>
        <td class="px-3 py-3 text-center">
          <label class="toggle" title="アラートの有効/無効">
            <input type="checkbox" data-zone-toggle="${z.id}" ${z.alert_enabled ? 'checked' : ''} ${admin ? '' : 'disabled'}>
            <span class="slider"></span>
          </label>
          <p class="text-[10px] mt-0.5 font-bold ${z.alert_enabled ? 'text-emerald-700' : 'text-slate-400'}">${z.alert_enabled ? 'ON' : 'OFF'}</p>
        </td>
        <td class="px-3 py-3 text-right">${admin ? `<button type="button" class="text-xs text-red-600 hover:underline" data-zone-delete="${z.id}">削除</button>` : ''}</td>
      </tr>`;
    }).join('') : '<tr><td colspan="6" class="text-center text-slate-500 py-6">監視エリアが登録されていません</td></tr>';

    if (zoneLayer) zoneLayer.remove();
    zoneLayer = L.layerGroup(zones.map(zoneCircle)).addTo(zoneMap);
  }

  async function loadZones(fit) {
    zones = (await api('api/zones.php')).zones;
    renderZones();
    if (fit && zones.length) {
      zoneMap.fitBounds(zones.map((z) => L.latLng(z.center_lat, z.center_lng).toBounds(z.radius_meters * 2)).reduce((a, b) => a.extend(b)), { padding: [20, 20] });
    }
  }

  function updatePreview() {
    const lat = parseFloat(document.getElementById('zoneLat').value);
    const lng = parseFloat(document.getElementById('zoneLng').value);
    const radius = Number(document.getElementById('zoneRadius').value);
    document.getElementById('zoneRadiusLabel').textContent = radius;
    if (isNaN(lat) || isNaN(lng)) return;
    const color = ZONE_STYLE[document.getElementById('zoneType').value].color;
    if (!previewCircle) previewCircle = L.circle([lat, lng], { radius, color, dashArray: '4 4', fillOpacity: 0.25 }).addTo(zoneMap);
    previewCircle.setLatLng([lat, lng]).setRadius(radius).setStyle({ color, fillColor: color });
  }

  document.addEventListener('DOMContentLoaded', () => {
    zoneMap = createBaseMap('zoneMap', { zoom: 12, scrollWheelZoom: false });
    zoneMap.on('click', (e) => {
      if (!isAdmin()) return;
      document.getElementById('zoneLat').value = e.latlng.lat.toFixed(6);
      document.getElementById('zoneLng').value = e.latlng.lng.toFixed(6);
      updatePreview();
    });
    ['zoneLat', 'zoneLng', 'zoneRadius', 'zoneType'].forEach((id) => document.getElementById(id).addEventListener('input', updatePreview));

    const tbody = document.getElementById('zoneTableBody');
    tbody.addEventListener('change', async (e) => {
      const input = e.target.closest('[data-zone-toggle]');
      if (!input) return;
      try {
        const { zone } = await api('api/zones.php', { method: 'PATCH', body: { id: Number(input.dataset.zoneToggle), alert_enabled: input.checked } });
        zones = zones.map((z) => (z.id === zone.id ? zone : z));
        renderZones();
        toast(`「${zone.name}」のアラートを${zone.alert_enabled ? '有効' : '無効'}にしました`);
      } catch (err) {
        input.checked = !input.checked;
        toast(err.message, 'error');
      }
    });
    tbody.addEventListener('click', async (e) => {
      const focus = e.target.closest('[data-zone-focus]');
      if (focus) {
        const z = zones.find((x) => x.id === Number(focus.dataset.zoneFocus));
        if (z) zoneMap.flyToBounds(L.latLng(z.center_lat, z.center_lng).toBounds(z.radius_meters * 2.5));
        return;
      }
      const del = e.target.closest('[data-zone-delete]');
      if (del) {
        const z = zones.find((x) => x.id === Number(del.dataset.zoneDelete));
        if (!z || !confirm(`監視エリア「${z.name}」を削除しますか？`)) return;
        try {
          await api(`api/zones.php?id=${z.id}`, { method: 'DELETE' });
          toast(`「${z.name}」を削除しました`);
          await loadZones(false);
        } catch (err) { toast(err.message, 'error'); }
      }
    });

    const form = document.getElementById('zoneForm');
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      form.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
      document.getElementById('zoneFormError').textContent = '';
      const fd = new FormData(form);
      const body = {
        name: fd.get('name') || '',
        zone_type: fd.get('zone_type'),
        center_lat: fd.get('center_lat') === '' ? null : Number(fd.get('center_lat')),
        center_lng: fd.get('center_lng') === '' ? null : Number(fd.get('center_lng')),
        radius_meters: Number(fd.get('radius_meters')),
        alert_enabled: true,
      };
      try {
        const { zone } = await api('api/zones.php', { method: 'POST', body });
        toast(`監視エリア「${zone.name}」を追加しました`);
        form.reset();
        document.getElementById('zoneRadiusLabel').textContent = '500';
        if (previewCircle) { previewCircle.remove(); previewCircle = null; }
        await loadZones(false);
      } catch (err) {
        document.getElementById('zoneFormError').textContent = err.message;
        Object.entries(err.errors || {}).forEach(([field, msg]) => {
          const el = form.querySelector(`[data-error-for="${field}"]`);
          if (el) el.textContent = msg;
        });
      }
    });

    document.addEventListener('kg:sighting-created', () => { loadStats(); loadZones(false); });

    Promise.all([loadStats(), loadZones(true)]).catch((err) => toast(err.message, 'error', 8000));
  });
})();
