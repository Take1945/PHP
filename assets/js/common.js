/* KemoGuard 共通スクリプト：API通信・ヘッダー通知ドロワー・新規投稿モーダル */
(function () {
  'use strict';

  const CFG = window.KG_CONFIG || {};

  const ANIMAL_STYLE = {
    BEAR: { color: '#dc2626', icon: '🐻' },
    BOAR: { color: '#f97316', icon: '🐗' },
    DEER: { color: '#eab308', icon: '🦌' },
    OTHER: { color: '#6b7280', icon: '🐾' },
  };
  const ZONE_STYLE = {
    SCHOOL_ROUTE: { color: '#2563eb', icon: '🏫' },
    FARMLAND: { color: '#16a34a', icon: '🌾' },
    RESIDENTIAL: { color: '#9333ea', icon: '🏠' },
  };

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  async function api(url, options = {}) {
    const init = { method: options.method || 'GET', headers: { Accept: 'application/json' }, credentials: 'same-origin' };
    if (options.body !== undefined) {
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(options.body);
    }
    let res;
    try {
      res = await fetch(url, init);
    } catch (e) {
      const err = new Error('サーバーに接続できません。');
      err.errors = {};
      throw err;
    }
    let data = null;
    try {
      data = await res.json();
    } catch (e) {
      data = null;
    }
    if (!res.ok || !data || data.ok === false) {
      const err = new Error((data && data.error) || `通信エラーが発生しました（${res.status}）`);
      err.status = res.status;
      err.errors = (data && data.errors) || {};
      throw err;
    }
    return data;
  }

  // 表示・入力はすべて日本時間（Asia/Tokyo）で統一する（閲覧端末のタイムゾーンに依存しない）
  const JST_OFFSET_MS = 9 * 3600 * 1000;

  function parseDate(value) {
    if (!value) return null;
    const str = String(value).replace(' ', 'T');
    return new Date(/([+-]\d{2}:\d{2}|Z)$/.test(str) ? str : `${str}+09:00`);
  }

  function jstParts(date) {
    const j = new Date(date.getTime() + JST_OFFSET_MS);
    const pad = (n) => String(n).padStart(2, '0');
    return { y: j.getUTCFullYear(), m: pad(j.getUTCMonth() + 1), d: pad(j.getUTCDate()), h: pad(j.getUTCHours()), i: pad(j.getUTCMinutes()) };
  }

  function formatDateTime(value) {
    const d = parseDate(value);
    if (!d || isNaN(d)) return '';
    const p = jstParts(d);
    return `${p.y}/${p.m}/${p.d} ${p.h}:${p.i}`;
  }

  function relativeTime(value) {
    const d = parseDate(value);
    if (!d || isNaN(d)) return '';
    const diff = Math.max(0, (Date.now() - d.getTime()) / 1000);
    if (diff < 60) return 'たった今';
    if (diff < 3600) return `${Math.floor(diff / 60)}分前`;
    if (diff < 86400) return `${Math.floor(diff / 3600)}時間前`;
    if (diff < 86400 * 30) return `${Math.floor(diff / 86400)}日前`;
    return formatDateTime(value);
  }

  function toLocalInputValue(date) {
    const p = jstParts(date);
    return `${p.y}-${p.m}-${p.d}T${p.h}:${p.i}`;
  }

  function riskBadge(level) {
    return `<span class="badge badge-risk-${escapeHtml(level)}">${level === 'HIGH' ? '⚠ ' : ''}${escapeHtml(CFG.riskLabels[level] || level)}</span>`;
  }
  function statusBadge(status) {
    return `<span class="badge badge-status-${escapeHtml(status)}">${escapeHtml(CFG.statusLabels[status] || status)}</span>`;
  }
  function animalBadge(type) {
    const s = ANIMAL_STYLE[type] || ANIMAL_STYLE.OTHER;
    return `<span class="badge badge-animal-${escapeHtml(type)}">${s.icon} ${escapeHtml(CFG.animalLabels[type] || type)}</span>`;
  }

  function pinIcon(type, opts = {}) {
    const s = ANIMAL_STYLE[type] || ANIMAL_STYLE.OTHER;
    const classes = ['kg-pin'];
    if (opts.isNew) classes.push('is-new');
    if (opts.resolved) classes.push('is-resolved');
    return L.divIcon({
      className: classes.join(' '),
      html: `${opts.pulse ? '<div class="pulse"></div>' : ''}<div class="pin" style="background:${s.color}"><span>${s.icon}</span></div>`,
      iconSize: [36, 36],
      iconAnchor: [18, 40],
      popupAnchor: [0, -38],
    });
  }

  function createBaseMap(elementId, options = {}) {
    const center = options.center || [CFG.center.lat, CFG.center.lng];
    const map = L.map(elementId, { zoomControl: true, scrollWheelZoom: options.scrollWheelZoom ?? true }).setView(center, options.zoom || 13);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
      maxZoom: 19,
      attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);
    return map;
  }

  function zoneCircle(zone) {
    const s = ZONE_STYLE[zone.zone_type] || ZONE_STYLE.RESIDENTIAL;
    const enabled = zone.alert_enabled;
    return L.circle([zone.center_lat, zone.center_lng], {
      radius: zone.radius_meters,
      color: enabled ? s.color : '#94a3b8',
      weight: 2,
      dashArray: enabled ? null : '6 6',
      fillColor: enabled ? s.color : '#94a3b8',
      fillOpacity: enabled ? 0.15 : 0.06,
    }).bindTooltip(`${s.icon} ${escapeHtml(zone.name)}（半径${Math.round(zone.radius_meters)}m）${enabled ? '' : '［アラート停止中］'}`, { sticky: true });
  }

  function haversine(lat1, lng1, lat2, lng2) {
    const R = 6371000;
    const toRad = (v) => (v * Math.PI) / 180;
    const dPhi = toRad(lat2 - lat1);
    const dLambda = toRad(lng2 - lng1);
    const a = Math.sin(dPhi / 2) ** 2 + Math.cos(toRad(lat1)) * Math.cos(toRad(lat2)) * Math.sin(dLambda / 2) ** 2;
    return 2 * R * Math.asin(Math.min(1, Math.sqrt(a)));
  }

  function toast(message, type = 'success', timeout = 4000) {
    const container = document.getElementById('toastContainer');
    if (!container) return;
    const colors = { success: 'bg-emerald-700', error: 'bg-red-600', warning: 'bg-amber-500', info: 'bg-slate-800' };
    const el = document.createElement('div');
    el.className = `${colors[type] || colors.info} text-white px-5 py-3 rounded-xl shadow-xl font-semibold text-sm max-w-xl transition-opacity duration-500`;
    el.textContent = message;
    container.appendChild(el);
    setTimeout(() => { el.style.opacity = '0'; setTimeout(() => el.remove(), 500); }, timeout);
  }

  // ------------------------------------------------------------------
  // 通知ドロワー・未読バッジ
  // ------------------------------------------------------------------
  const Alerts = {
    data: null,
    async refresh() {
      try {
        const data = await api('api/alerts.php');
        if (this.data && JSON.stringify(data) === JSON.stringify(this.data)) return this.data;
        this.data = data;
        this.render();
        document.dispatchEvent(new CustomEvent('kg:alerts-updated', { detail: this.data }));
      } catch (e) {
        console.warn(e);
      }
      return this.data;
    },
    lastCount: null,
    setBadge(count) {
      const badge = document.getElementById('alertBadge');
      if (!badge) return;
      badge.textContent = count > 99 ? '99+' : String(count);
      badge.classList.toggle('hidden', !count);
      if (this.lastCount !== null && count > this.lastCount) {
        badge.classList.add('animate-bounce');
        setTimeout(() => badge.classList.remove('animate-bounce'), 4000);
      }
      this.lastCount = count;
    },
    render() {
      if (!this.data) return;
      this.setBadge(this.data.unread_count);
      const list = document.getElementById('alertList');
      if (!list) return;
      if (!this.data.alerts.length) {
        list.innerHTML = '<li class="p-6 text-center text-slate-500">通知はありません</li>';
        return;
      }
      list.innerHTML = this.data.alerts.map((a) => {
        const s = ANIMAL_STYLE[a.animal_type] || ANIMAL_STYLE.OTHER;
        return `<li>
          <a href="sighting_detail.php?id=${a.sighting_id}" data-alert-id="${a.id}" data-unread="${a.is_read ? 0 : 1}"
             class="flex gap-3 px-5 py-4 hover:bg-slate-50 ${a.is_read ? 'opacity-70' : 'bg-red-50/60'}">
            <span class="w-10 h-10 shrink-0 rounded-full flex items-center justify-center text-xl" style="background:${s.color}22">${s.icon}</span>
            <span class="flex-1 min-w-0">
              <span class="flex items-center gap-2 mb-0.5">
                ${a.is_read ? '' : '<span class="w-2 h-2 rounded-full bg-red-600"></span>'}
                <span class="text-xs font-bold ${a.zone_id ? 'text-purple-700' : 'text-red-700'}">${a.zone_id ? 'エリア警報' : '高危険度警戒'}</span>
                <span class="text-xs text-slate-400 ml-auto">${escapeHtml(relativeTime(a.created_at))}</span>
              </span>
              <span class="block text-sm ${a.is_read ? '' : 'font-semibold'}">${escapeHtml(a.message)}</span>
            </span>
          </a>
        </li>`;
      }).join('');
    },
    async markRead(ids) {
      const data = await api('api/alerts.php', { method: 'POST', body: { ids } });
      this.data = data;
      this.render();
      document.dispatchEvent(new CustomEvent('kg:alerts-updated', { detail: data }));
    },
    async markAllRead() {
      const data = await api('api/alerts.php', { method: 'POST', body: { all: true } });
      this.data = data;
      this.render();
      document.dispatchEvent(new CustomEvent('kg:alerts-updated', { detail: data }));
    },
  };

  function setupDrawer() {
    const drawer = document.getElementById('alertDrawer');
    const overlay = document.getElementById('drawerOverlay');
    if (!drawer) return;
    const open = () => { drawer.classList.remove('translate-x-full'); overlay.classList.remove('hidden'); Alerts.refresh(); };
    const close = () => { drawer.classList.add('translate-x-full'); overlay.classList.add('hidden'); };
    document.getElementById('alertBell').addEventListener('click', open);
    document.getElementById('closeDrawer').addEventListener('click', close);
    overlay.addEventListener('click', close);
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') close(); });
    document.getElementById('markAllRead').addEventListener('click', async () => {
      try { await Alerts.markAllRead(); toast('すべての通知を既読にしました'); } catch (e) { toast(e.message, 'error'); }
    });
    document.getElementById('alertList').addEventListener('click', async (e) => {
      const link = e.target.closest('a[data-alert-id]');
      if (!link || link.dataset.unread !== '1') return;
      e.preventDefault();
      try { await Alerts.markRead([Number(link.dataset.alertId)]); } catch (err) { console.warn(err); }
      window.location.href = link.href;
    });
  }

  function setupUserSwitcher() {
    const select = document.getElementById('userSwitcher');
    if (!select) return;
    select.addEventListener('change', () => {
      document.cookie = `kg_user_id=${encodeURIComponent(select.value)}; path=/; max-age=${60 * 60 * 24 * 30}; SameSite=Lax`;
      window.location.reload();
    });
  }

  // ------------------------------------------------------------------
  // 新規投稿モーダル
  // ------------------------------------------------------------------
  const PostModal = {
    map: null,
    marker: null,
    zones: [],
    els: {},
    init() {
      const modal = document.getElementById('postModal');
      if (!modal) return;
      const $ = (id) => document.getElementById(id);
      this.els = {
        modal, form: $('postForm'), lat: $('postLat'), lng: $('postLng'), label: $('locationLabel'), preset: $('presetSelect'),
        sightedAt: $('sightedAt'), image: $('imageUrl'), preview: $('imagePreview'), bearNote: $('bearRiskNote'),
        zoneHint: $('zoneHint'), submit: $('postSubmit'), formError: $('postFormError'),
      };

      (CFG.presets || []).forEach((p, i) => {
        const opt = document.createElement('option');
        opt.value = String(i);
        opt.textContent = p.label;
        this.els.preset.appendChild(opt);
      });
      this.els.preset.addEventListener('change', () => {
        const p = CFG.presets[Number(this.els.preset.value)];
        if (!p || this.els.preset.value === '') return;
        this.setLocation(p.lat, p.lng, true);
        this.els.label.value = p.label;
      });

      const sampleWrap = document.getElementById('sampleImageButtons');
      (CFG.sampleImages || []).forEach((img) => {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'text-xs px-3 py-1.5 rounded-full border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-semibold';
        btn.textContent = `📷 サンプル：${img.label}`;
        btn.addEventListener('click', () => { this.els.image.value = img.url; this.updatePreview(); });
        sampleWrap.appendChild(btn);
      });
      this.els.image.addEventListener('input', () => this.updatePreview());

      this.els.form.querySelectorAll('input[name="animal_type"]').forEach((r) => r.addEventListener('change', () => this.onAnimalChange()));
      this.els.form.querySelectorAll('input[name="risk_level"]').forEach((r) => r.addEventListener('change', () => {
        const animal = this.els.form.querySelector('input[name="animal_type"]:checked');
        if (animal && animal.value === 'BEAR' && r.value !== 'HIGH') {
          this.els.form.querySelector('input[name="risk_level"][value="HIGH"]').checked = true;
          toast('クマの目撃は危険度「高：警戒」で登録されます', 'warning');
        }
      }));
      [this.els.lat, this.els.lng].forEach((el) => el.addEventListener('change', () => {
        const lat = parseFloat(this.els.lat.value);
        const lng = parseFloat(this.els.lng.value);
        if (!isNaN(lat) && !isNaN(lng)) this.setLocation(lat, lng, true);
      }));

      document.querySelectorAll('[data-open-post]').forEach((b) => b.addEventListener('click', () => this.open()));
      modal.querySelectorAll('[data-close-post]').forEach((b) => b.addEventListener('click', () => this.close()));
      document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) this.close(); });
      this.els.form.addEventListener('submit', (e) => { e.preventDefault(); this.submit(); });
    },
    onAnimalChange() {
      const animal = this.els.form.querySelector('input[name="animal_type"]:checked');
      const isBear = animal && animal.value === 'BEAR';
      if (isBear) this.els.form.querySelector('input[name="risk_level"][value="HIGH"]').checked = true;
      this.els.bearNote.classList.toggle('hidden', !isBear);
    },
    updatePreview() {
      const url = this.els.image.value.trim();
      if (url) { this.els.preview.src = url; this.els.preview.classList.remove('hidden'); } else { this.els.preview.classList.add('hidden'); }
    },
    async loadZones() {
      try { this.zones = (await api('api/zones.php')).zones; } catch (e) { this.zones = []; }
      if (this.map) {
        if (this.zoneLayer) this.zoneLayer.remove();
        this.zoneLayer = L.layerGroup(this.zones.map(zoneCircle)).addTo(this.map);
      }
    },
    ensureMap() {
      if (this.map) { this.map.invalidateSize(); return; }
      this.map = createBaseMap('postMap', { zoom: 13 });
      this.map.on('click', (e) => this.setLocation(e.latlng.lat, e.latlng.lng, false));
    },
    setLocation(lat, lng, pan) {
      this.els.lat.value = lat.toFixed(6);
      this.els.lng.value = lng.toFixed(6);
      if (this.map) {
        if (!this.marker) this.marker = L.marker([lat, lng], { draggable: true }).addTo(this.map).on('dragend', (e) => {
          const p = e.target.getLatLng();
          this.setLocation(p.lat, p.lng, false);
        });
        else this.marker.setLatLng([lat, lng]);
        if (pan) this.map.setView([lat, lng], Math.max(this.map.getZoom(), 15));
      }
      this.updateZoneHint(lat, lng);
    },
    updateZoneHint(lat, lng) {
      const hits = this.zones.filter((z) => z.alert_enabled && haversine(lat, lng, z.center_lat, z.center_lng) <= z.radius_meters);
      this.els.zoneHint.classList.toggle('hidden', !hits.length);
      this.els.zoneHint.innerHTML = hits.length
        ? `⚠ この地点は監視エリア <strong>${hits.map((z) => escapeHtml(z.name)).join('、')}</strong> 内です。投稿するとエリア警報が自動発信されます。`
        : '';
    },
    reset() {
      this.els.form.reset();
      this.els.sightedAt.value = toLocalInputValue(new Date());
      this.els.preview.classList.add('hidden');
      this.els.bearNote.classList.add('hidden');
      this.els.zoneHint.classList.add('hidden');
      this.clearErrors();
      if (this.marker) { this.marker.remove(); this.marker = null; }
    },
    clearErrors() {
      this.els.form.querySelectorAll('[data-error-for]').forEach((el) => { el.textContent = ''; });
      this.els.formError.textContent = '';
    },
    async open(lat, lng, label) {
      this.reset();
      this.els.modal.classList.remove('hidden');
      document.body.classList.add('overflow-hidden');
      this.ensureMap();
      await this.loadZones();
      setTimeout(() => {
        this.map.invalidateSize();
        if (typeof lat === 'number' && typeof lng === 'number') {
          this.setLocation(lat, lng, true);
          if (label) this.els.label.value = label;
          this.els.label.focus();
        } else {
          this.map.setView([CFG.center.lat, CFG.center.lng], 13);
        }
      }, 50);
    },
    close() {
      this.els.modal.classList.add('hidden');
      document.body.classList.remove('overflow-hidden');
    },
    async submit() {
      this.clearErrors();
      const fd = new FormData(this.els.form);
      const payload = {
        animal_type: fd.get('animal_type') || '',
        risk_level: fd.get('risk_level') || '',
        sighted_at: fd.get('sighted_at') || '',
        head_count: Number(fd.get('head_count') || 1),
        description: fd.get('description') || '',
        image_url: fd.get('image_url') || '',
        latitude: this.els.lat.value === '' ? null : Number(this.els.lat.value),
        longitude: this.els.lng.value === '' ? null : Number(this.els.lng.value),
        location_label: fd.get('location_label') || '',
      };
      this.els.submit.disabled = true;
      this.els.submit.textContent = '送信中…';
      try {
        const data = await api('api/sightings.php', { method: 'POST', body: payload });
        this.close();
        Alerts.setBadge(data.unread_count);
        if (data.alerts.length) {
          toast(`投稿しました。アラートを${data.alerts.length}件自動発信しました：${data.alerts.map((a) => a.message).join(' / ')}`, 'warning', 7000);
        } else {
          toast('目撃情報を投稿しました。ご協力ありがとうございます。');
        }
        await Alerts.refresh();
        document.dispatchEvent(new CustomEvent('kg:sighting-created', { detail: data }));
      } catch (e) {
        this.els.formError.textContent = e.message;
        Object.entries(e.errors || {}).forEach(([field, msg]) => {
          const el = this.els.form.querySelector(`[data-error-for="${field}"]`);
          if (el) el.textContent = msg;
        });
      } finally {
        this.els.submit.disabled = false;
        this.els.submit.textContent = '投稿する';
      }
    },
  };

  window.KG = {
    config: CFG, api, escapeHtml, parseDate, formatDateTime, relativeTime, riskBadge, statusBadge, animalBadge,
    pinIcon, createBaseMap, zoneCircle, haversine, toast, Alerts, PostModal, ANIMAL_STYLE, ZONE_STYLE,
    isAdmin: () => !!(CFG.currentUser && CFG.currentUser.role === 'ADMIN'),
  };

  document.addEventListener('DOMContentLoaded', () => {
    setupDrawer();
    setupUserSwitcher();
    PostModal.init();
    Alerts.refresh();
    setInterval(() => { if (!document.hidden) Alerts.refresh().catch(() => {}); }, 30000);
    const flash = sessionStorage.getItem('kg_flash');
    if (flash) { sessionStorage.removeItem('kg_flash'); toast(flash); }
  });
})();
