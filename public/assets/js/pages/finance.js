(function () {
  const { $, $$, esc, num, vnd, api, rq, table, errorBox, skeleton, pager, onPager, modal, confirmBox, toast, can, profitCell, blockers, onRange, todayVN } = ECM;
  const view = $('#view'); const manage = can('finance.manage'); let shops = []; let page = 1;

  async function load() {
    skeleton(view);
    try {
      const q = rq();
      const [rec, ex] = await Promise.all([api('finance/reconciliation', { query: q }), api('expenses', { query: { ...q, page, per_page: 15 } })]);
      shops = rec.shops;
      const cols = [...rec.shops, { ...rec.total, shop_name: 'Tổng' }];
      const row = (label, fn, cls) => [label, ...cols.map((c) => fn(c))];
      const rows = [
        row('Doanh thu bán hàng', (c) => vnd(c.gross_sales)),
        row('Giảm giá do người bán chịu', (c) => vnd(c.seller_discount)),
        row('Hoàn tiền', (c) => vnd(c.refunds)),
        row('Doanh thu sau hoàn', (c) => `<b>${vnd(c.net_revenue)}</b>`),
        row('Giảm giá do sàn tài trợ (tham khảo)', (c) => vnd(c.platform_discount)),
        row('Phí sàn (đơn hoàn tất)', (c) => vnd(c.platform_fees)),
        row('Phí vận chuyển người bán chịu (đơn hoàn tất)', (c) => vnd(c.shipping_fee_seller)),
        row('Tiền thực nhận (đơn hoàn tất)', (c) => `<b>${vnd(c.realized_payout)}</b>`),
        row('Giá vốn (đơn hoàn tất)', (c) => vnd(c.cogs)),
        row('Chi phí khác (gồm quảng cáo)', (c) => vnd(c.expenses)),
        row('Lợi nhuận tạm tính', (c) => profitCell(c)),
      ];
      const warn = cols.filter((c) => c.profit == null && blockers(c)).map((c) => `<li><b>${esc(c.shop_name)}</b>: ${esc(blockers(c))}</li>`).join('');
      view.innerHTML = `<div class="card"><h3>Đối soát theo gian hàng</h3><div class="bar"><a class="btn-link" href="/api/v1/finance/reconciliation.xlsx?${new URLSearchParams(q)}">Xuất Excel</a></div>${table(['Khoản mục', ...cols.map((c) => c.shop_name)], rows, cols.map((_, i) => i + 1))}
        ${warn ? `<div class="al w"><b>Chưa tính được lợi nhuận vì thiếu dữ liệu:</b><ul>${warn}</ul>Khai báo giá vốn ở trang Sản phẩm; phí sàn sẽ có sau khi đồng bộ dữ liệu tài chính từ sàn.</div>` : ''}
        <p class="note">Mỗi khoản chỉ tính một lần. Doanh thu theo ngày đặt hàng; các khoản phí, giá vốn, tiền thực nhận và lợi nhuận chỉ tính trên đơn đã hoàn tất.</p></div>
        <div class="card"><h3>Chi phí khác</h3>${manage ? '<div class="bar"><button class="pri" id="add">+ Thêm chi phí</button></div>' : ''}
        ${table(['Ngày', 'Nhóm', 'Gian hàng', 'Số tiền', 'Ghi chú', ''], ex.data.map((e) => [esc(String(e.incurred_on).slice(0, 10)), esc(e.category), esc(e.shop?.name || 'Chung'), vnd(e.amount), esc(e.note || ''), manage ? `<button class="danger" data-d="${e.id}">Xóa</button>` : '']), [3])}${pager(ex)}
        <p class="note">Chi phí quảng cáo tạm nhập ở nhóm "advertising" cho đến khi có kết nối quảng cáo.</p></div>`;
      $('#add')?.addEventListener('click', addForm);
      $$('[data-d]', view).forEach((b) => b.addEventListener('click', () => confirmBox('Xóa khoản chi phí này?', 'Xóa', async () => { await api('expenses/' + b.dataset.d, { method: 'DELETE' }); toast('Đã xóa.'); load(); })));
      onPager(view, (n) => { page = n; load(); });
    } catch (e) { errorBox(view, e, load); }
  }
  function addForm() {
    modal({
      title: 'Thêm chi phí', submit: 'Lưu',
      body: `<div class="f"><label>Ngày<input id="d" type="date" value="${todayVN()}" required></label>
        <label>Nhóm<input id="c" list="cats" value="advertising" required maxlength="60"><datalist id="cats"><option>advertising</option><option>packaging</option><option>salary</option><option>rent</option><option>other</option></datalist></label>
        <label>Số tiền (₫)<input id="a" type="number" min="1" step="1" required></label>
        <label>Gian hàng<select id="s"><option value="">Chung (không phân bổ)</option>${shops.map((s) => `<option value="${s.shop_id}">${esc(s.shop_name)}</option>`).join('')}</select></label>
        <label style="grid-column:1/-1">Ghi chú<input id="n" maxlength="255"></label></div>`,
      onSubmit: async (root, close) => {
        await api('expenses', { method: 'POST', body: { incurred_on: $('#d', root).value, category: $('#c', root).value.trim(), amount: Number($('#a', root).value), shop_id: $('#s', root).value || null, note: $('#n', root).value || null } });
        toast('Đã thêm chi phí.'); close(); load();
      },
    });
  }
  onRange(() => { page = 1; load(); });
})();
