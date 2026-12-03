(function () {
  const { $, $$, esc, api, errorBox, skeleton, modal, confirmBox, toast, table, can, PLATFORM, onRange } = ECM;
  const view = $('#view');
  const ST = { pending: ['CHƯA KẾT NỐI', 'warn'], connected: ['ĐÃ KẾT NỐI', 'ok'], error: ['LỖI KẾT NỐI', 'bad'], expired: ['HẾT HẠN ỦY QUYỀN', 'bad'], revoked: ['ĐÃ THU HỒI', 'warn'] };
  const dt = (v) => (v ? esc(String(v).replace('T', ' ').slice(0, 16)) : '–');

  async function load() {
    skeleton(view);
    try {
      const list = await api('integrations');
      const o = location.origin;
      view.innerHTML = `<div class="cards">${list.map(card).join('')}</div>
        <div class="card"><h3>Địa chỉ cần đăng ký ở sàn</h3><p class="note">Sàn yêu cầu HTTPS. Khóa ứng dụng (Partner ID/Key, App Key/Secret) chỉ khai báo trong file .env của máy chủ, không nhập ở giao diện.</p>
        ${table(['Sàn', 'Redirect (callback)', 'Webhook'], Object.keys(PLATFORM).map((c) => [esc(PLATFORM[c]), `<code>${esc(o)}/integrations/callback/${c}</code>`, `<code>${esc(o)}/webhooks/${c}</code>`]))}</div>`;
      $$('[data-act]', view).forEach((b) => b.addEventListener('click', () => act(b.dataset.act, +b.dataset.id, list.find((s) => s.id === +b.dataset.id))));
    } catch (e) { errorBox(view, e, load); }
  }

  function card(s) {
    const [label, cls] = ST[s.status] || [s.status, 'warn'];
    const live = ['connected', 'expired', 'error'].includes(s.status);
    const synced = Object.entries(s.last_synced || {}).map(([k, v]) => `${esc(k)}: ${dt(v)}`).join('; ') || 'Chưa đồng bộ lần nào';
    return `<div class="card"><h3>${esc(s.platform_name)} <span class="tag ${cls}">${label}</span></h3>
      <dl class="kv"><dt>Gian hàng</dt><dd>${esc(s.name)}${s.platform_shop_id ? ` (ID ${esc(s.platform_shop_id)})` : ''}</dd>
      <dt>Khóa ứng dụng (.env)</dt><dd>${s.app_configured ? '<span class="pos">Đã cấu hình</span>' : '<span class="neg">Chưa cấu hình</span>'}</dd>
      <dt>Kết nối lúc</dt><dd>${dt(s.connected_at)}</dd>
      <dt>Access token hết hạn</dt><dd>${dt(s.access_expires_at)}</dd>
      <dt>Refresh token hết hạn</dt><dd>${dt(s.refresh_expires_at)} ${s.refresh_expires_soon ? '<span class="tag bad">Sắp hết</span>' : ''}</dd>
      <dt>Đồng bộ gần nhất</dt><dd>${synced}</dd>
      <dt>Đồng bộ đơn hàng</dt><dd>${s.orders_sync_supported ? 'Đã hỗ trợ' : '<span class="tag warn">Chưa hỗ trợ</span>'}</dd>
      <dt>Theo dõi tồn theo đơn</dt><dd>${s.inventory_tracking_from ? 'Bật từ ' + dt(s.inventory_tracking_from) : 'Tắt'}</dd></dl>
      ${s.last_error ? `<div class="al"><b>Lỗi gần nhất:</b> ${esc(s.last_error)}</div>` : ''}
      <div class="bar">
        <button class="pri" data-act="connect" data-id="${s.id}" ${s.app_configured ? '' : 'disabled title="Chưa có khóa ứng dụng trong .env"'}>${live ? 'Kết nối lại' : 'Kết nối'}</button>
        ${live ? `<button data-act="test" data-id="${s.id}">Kiểm tra kết nối</button><button data-act="logs" data-id="${s.id}">Nhật ký đồng bộ</button>` : ''}
        ${s.status === 'connected' && s.orders_sync_supported ? `<button data-act="sync" data-id="${s.id}">Đồng bộ ngay</button>` : ''}
        ${can('inventory.manage') ? `<button data-act="track" data-id="${s.id}">${s.inventory_tracking_from ? 'Tắt theo dõi tồn' : 'Bật theo dõi tồn'}</button>` : ''}
        ${live ? `<button class="danger" data-act="revoke" data-id="${s.id}">Thu hồi kết nối</button>` : ''}
      </div></div>`;
  }

  async function act(a, id, s) {
    try {
      if (a === 'connect') { const r = await api(`integrations/${id}/connect`, { method: 'POST' }); location.href = r.authorization_url; }
      else if (a === 'test') { const r = await api(`integrations/${id}/test`, { method: 'POST' }); toast('Kết nối hoạt động' + (r.shop_name ? ': ' + r.shop_name : '') + '.'); load(); }
      else if (a === 'sync') { await api(`integrations/${id}/sync`, { method: 'POST', body: { resource: 'orders' } }); toast('Đã xếp hàng đồng bộ.'); }
      else if (a === 'logs') logs(id);
      else if (a === 'revoke') confirmBox('Thu hồi kết nối sẽ xóa token trong hệ thống. Bạn cũng nên gỡ ủy quyền trong Seller Center/Partner Center. Tiếp tục?', 'Thu hồi', async () => { await api(`integrations/${id}/disconnect`, { method: 'POST' }); toast('Đã thu hồi kết nối.'); load(); });
      else if (a === 'track') {
        if (s.inventory_tracking_from) { await api(`shops/${id}/inventory-tracking`, { method: 'POST', body: { enabled: false } }); toast('Đã tắt theo dõi tồn.'); load(); }
        else confirmBox('Chỉ đơn đặt từ lúc này trở đi mới giữ/xuất/nhả hàng. Hãy kiểm kê tồn kho trước khi bật. Bật ngay?', 'Bật', async () => { await api(`shops/${id}/inventory-tracking`, { method: 'POST', body: { enabled: true } }); toast('Đã bật theo dõi tồn.'); load(); });
      }
    } catch (e) { toast(e.message, 'err'); load(); }
  }
  async function logs(id) {
    const p = await api(`integrations/${id}/sync-logs`);
    modal({ title: 'Nhật ký đồng bộ', body: table(['Bắt đầu', 'Dữ liệu', 'Chế độ', 'Kết quả', 'Lấy về', 'Ghi', 'Lỗi'], p.data.map((l) => [dt(l.started_at), esc(l.resource), esc(l.mode), `<span class="tag ${l.status === 'success' ? 'ok' : l.status === 'running' ? 'warn' : 'bad'}">${esc(l.status)}</span>`, l.records_fetched, l.records_upserted, esc(l.error || '')])) });
  }
  load();
})();
