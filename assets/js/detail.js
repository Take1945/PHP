/* 目撃詳細：ミニ地図・対応ステータス更新 */
(function () {
  'use strict';
  const { api, createBaseMap, pinIcon, zoneCircle, toast } = window.KG;

  document.addEventListener('DOMContentLoaded', async () => {
    const mapEl = document.getElementById('miniMap');
    const lat = parseFloat(mapEl.dataset.lat);
    const lng = parseFloat(mapEl.dataset.lng);
    const map = createBaseMap('miniMap', { center: [lat, lng], zoom: 15, scrollWheelZoom: false });
    L.marker([lat, lng], { icon: pinIcon(mapEl.dataset.animal) }).addTo(map);
    try {
      const { zones } = await api('api/zones.php');
      zones.forEach((z) => zoneCircle(z).addTo(map));
    } catch (e) { console.warn(e); }

    const form = document.getElementById('statusForm');
    const note = document.getElementById('statusNote');
    document.querySelectorAll('.note-template').forEach((btn) => btn.addEventListener('click', () => {
      note.value = note.value ? `${note.value}\n${btn.textContent}` : btn.textContent;
      note.focus();
    }));

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const errorEl = document.getElementById('statusError');
      errorEl.textContent = '';
      const button = form.querySelector('button[type="submit"]');
      const checked = form.querySelector('input[name="next_status"]:checked');
      button.disabled = true;
      try {
        const data = await api('api/update_status.php', {
          method: 'POST',
          body: { sighting_id: Number(form.dataset.sightingId), next_status: checked ? checked.value : '', note: note.value },
        });
        sessionStorage.setItem('kg_flash', `対応ステータスを「${data.sighting.status_label}」に更新しました`);
        window.location.reload();
      } catch (err) {
        errorEl.textContent = err.message;
        toast(err.message, 'error');
        button.disabled = false;
      }
    });
  });
})();

document.addEventListener('kg:sighting-created', (e) => {
  sessionStorage.setItem('kg_flash', '目撃情報を投稿しました');
  window.location.href = `sighting_detail.php?id=${e.detail.sighting.id}`;
});
