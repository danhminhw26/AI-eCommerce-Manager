(function () {
  const { $, $$, esc, num, vnd, api, rq, table, plat, STATUS, errorBox, skeleton, pager, onPager, modal, can, onRange, Range } = ECM;
  const view = $('#view'); const bar = $('#filters');
  const f = { q: '', platform: '', status: '', page: 1 };

  bar.innerHTML = `<input id="q" placeholder="Tìm mã đơn, tên hoặc SĐT khách" style="min-width:220px">
    <select id="pl"><option value="">Mọi sàn</option><option value="shopee">Shopee</option><option value="tiktok_shop">TikTok Shop</option></select>
    <select id="st"><option value="">Mọi trạng thái</option>${Object.entries(STATUS).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}</select>
    ${can('reports.view') ? '<a class="btn-link" id="exp" href="#">Xuất CSV</a> <a class="btn-link" id="expx" href="#">Xuất Excel</a>' : ''}`;
  let t; $('#q').addEventListener('input', (e) => { clearTimeout(t); t = setTimeout(() => { f.q = e.target.value; f.page = 1; load(); }, 350); });
  $('#pl').addEventListener('change', (e) => { f.platform = e.target.value; f.page = 1; load(); });
  $('#st').addEventListener('change', (e) => { f.status = e.target.value; f.page = 1; load(); });

  async function load() {
    skeleton(view);
    const q = { ...rq(), q: f.q, platform: f.platform, status: f.status, page: f.page, per_page: 20 };
    const qs = new URLSearchParams({ from: q.from, to: q.to, platform: f.platform, status: f.status });
    if ($('#exp')) { $('#exp').href = '/api/v1/reports/export/orders.csv?' + qs; $('#expx').href = '/api/v1/reports/export/orders.xlsx?' + qs; }
    try {
      const p = await api('orders', { query: q });
      view.innerHTML = table(['Mã đơn', 'Sàn', 'Ngày đặt', 'Trạng thái', 'Khách hàng', 'Tiền hàng', 'Giảm giá', 'Tổng khách trả', 'Hoàn'],
        p.data.map((o) => [`<a href="#" data-id="${o.id}">${esc(o.platform_order_id)}</a>`, plat(o.shop?.platform?.code), esc(String(o.ordered_at).slice(0, 16).replace('T', ' ')),
          `<span class="tag">${esc(STATUS[o.status] || o.status)}</span>`, esc(o.customer?.name || '–'), vnd(o.subtotal), vnd(o.discount_seller), vnd(o.total_amount), o.refunded_amount ? `<span class="neg">${vnd(o.refunded_amount)}</span>` : '–']),
        [5, 6, 7, 8]) + pager(p);
      onPager(view, (n) => { f.page = n; load(); });
      $$('[data-id]', view).forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); detail(a.dataset.id); }));
    } catch (e) { errorBox(view, e, load); }
  }

  async function detail(id) {
    try {
      const o = await api('orders/' + id);
      modal({
        title: 'Đơn ' + o.platform_order_id,
        body: `<dl class="kv"><dt>Sàn / gian hàng</dt><dd>${plat(o.shop?.platform?.code)} · ${esc(o.shop?.name)}</dd>
          <dt>Trạng thái</dt><dd>${esc(STATUS[o.status] || o.status)} <span class="mut">(sàn: ${esc(o.platform_status || '–')})</span></dd>
          <dt>Thanh toán / vận chuyển</dt><dd>${esc(o.payment_status)} · ${esc(o.shipping_status)}</dd>
          <dt>Khách hàng</dt><dd>${esc(o.customer?.name || '–')} ${esc(o.customer?.phone || '')}</dd>
          <dt>Đặt lúc</dt><dd>${esc(String(o.ordered_at).replace('T', ' ').slice(0, 19))}</dd></dl>
          ${table(['SKU', 'Sản phẩm', 'SL', 'Đơn giá', 'Giá vốn chốt'], o.items.map((i) => [esc(i.sku || '–'), esc(i.name), num(i.quantity), vnd(i.unit_price), i.cost_price_snapshot == null ? '<span class="tag warn">Chưa có</span>' : vnd(i.cost_price_snapshot)]), [2, 3, 4])}
          <dl class="kv"><dt>Tiền hàng</dt><dd>${vnd(o.subtotal)}</dd><dt>Giảm giá người bán</dt><dd>${vnd(o.discount_seller)}</dd><dt>Giảm giá sàn</dt><dd>${vnd(o.discount_platform)}</dd>
          <dt>Phí ship (khách / người bán)</dt><dd>${vnd(o.shipping_fee_buyer)} / ${vnd(o.shipping_fee_seller)}</dd><dt>Tổng khách trả</dt><dd><b>${vnd(o.total_amount)}</b></dd><dt>Hoàn tiền</dt><dd>${vnd(o.refunded_amount)}</dd></dl>
          <h4>Lịch sử trạng thái</h4>${table(['Thời điểm', 'Từ', 'Đến', 'Nguồn'], o.status_histories.map((h) => [esc(String(h.changed_at).replace('T', ' ').slice(0, 19)), esc(STATUS[h.from_status] || h.from_status || '–'), esc(STATUS[h.to_status] || h.to_status), esc(h.source)]))}`,
      });
    } catch (e) { ECM.toast(e.message, 'err'); }
  }
  onRange(() => { f.page = 1; load(); });
})();
