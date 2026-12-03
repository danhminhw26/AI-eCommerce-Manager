(function () {
  const { $, esc, num, pct, api, can, errorBox, skeleton, todayVN, addDays } = ECM;
  const view = $('#view');
  const DEF = { drop: 30, ret: 8, cancel: 10 };
  const th = (() => { try { return { ...DEF, ...JSON.parse(localStorage.getItem('ecm.thresholds')) }; } catch (e) { return { ...DEF }; } })();
  const safe = async (p) => { try { return await p; } catch (e) { return null; } };

  async function load() {
    skeleton(view);
    try {
      const t = todayVN(); const from30 = addDays(t, -29); const from6 = addDays(t, -5);
      const [s30, d6, low, short, ints] = await Promise.all([
        api('reports/summary', { query: { from: from30, to: t } }),
        api('reports/daily', { query: { from: from6, to: t } }),
        can('inventory.view', 'inventory.manage') ? safe(api('inventory', { query: { low_stock: 1, per_page: 1 } })) : null,
        can('inventory.view', 'inventory.manage') ? safe(api('inventory/shortages')) : null,
        can('integrations.manage') ? safe(api('integrations')) : null,
      ]);
      const sumDays = (a, b) => d6.rows.filter((r) => r.date >= a && r.date <= b).reduce((x, r) => x + r.gross_sales, 0);
      const last3 = sumDays(addDays(t, -2), t); const prev3 = sumDays(addDays(t, -5), addDays(t, -3));
      const A = []; // [mức độ, tiêu đề, nội dung]
      if (prev3 > 0 && (prev3 - last3) / prev3 * 100 > th.drop) A.push(['bad', 'Doanh thu giảm mạnh', `3 ngày gần nhất giảm ${((prev3 - last3) / prev3 * 100).toFixed(0)}% so với 3 ngày trước đó (ngưỡng ${th.drop}%). Đơn mới có thể chưa chốt trạng thái.`]);
      if (s30.return_rate != null && s30.return_rate * 100 > th.ret) A.push(['bad', 'Tỷ lệ hoàn tăng cao', `30 ngày gần nhất: ${pct(s30.return_rate)} (ngưỡng ${th.ret}%).`]);
      if (s30.cancel_rate != null && s30.cancel_rate * 100 > th.cancel) A.push(['warn', 'Tỷ lệ hủy đơn cao', `30 ngày gần nhất: ${pct(s30.cancel_rate)} (ngưỡng ${th.cancel}%).`]);
      if (s30.profit == null && s30.orders_completed > 0) A.push(['warn', 'Chưa tính được lợi nhuận', `Thiếu dữ liệu: ${ECM.blockers(s30)}.`]);
      if (low && low.total > 0) A.push(['warn', 'Sản phẩm sắp hết hàng', `${num(low.total)} SKU có tồn khả dụng dưới ngưỡng cảnh báo.`]);
      if (short && short.total > 0) A.push(['bad', 'Đơn không đủ tồn kho', `${num(short.total)} dòng hàng của đơn không giữ/xuất được vì thiếu tồn.`]);
      (ints || []).forEach((s) => {
        if (s.status === 'expired') A.push(['bad', `Token ${s.name} đã hết hạn`, 'Cần ủy quyền lại ở trang Kết nối sàn.']);
        else if (s.status === 'error') A.push(['bad', `Lỗi kết nối ${s.name}`, s.last_error || 'Kiểm tra lại kết nối.']);
        else if (s.status === 'connected' && s.refresh_expires_soon) A.push(['warn', `Refresh token của ${s.name} sắp hết hạn`, 'Hãy ủy quyền lại trước khi hết hạn.']);
        else if (s.last_error && s.status === 'connected') A.push(['warn', `Lỗi gần nhất của ${s.name}`, s.last_error]);
      });
      const inp = (k, l) => `<label>${l} <input type="number" min="0" data-k="${k}" value="${th[k]}" style="width:80px"></label>`;
      view.innerHTML = `<div class="card"><h3>Ngưỡng cảnh báo</h3><div class="bar">${inp('drop', 'Doanh thu giảm (%)')}${inp('ret', 'Tỷ lệ hoàn (%)')}${inp('cancel', 'Tỷ lệ hủy (%)')}</div><p class="note">Ngưỡng được lưu trên trình duyệt này.</p></div>
        <div class="card"><h3>Cảnh báo hiện tại</h3>${A.length ? A.map((a) => `<div class="al ${a[0] === 'warn' ? 'w' : ''}"><b>${esc(a[1])}</b><br>${esc(a[2])}</div>`).join('') : '<div class="al ok"><b>Không có cảnh báo.</b> Mọi chỉ số đang trong ngưỡng đã đặt.</div>'}
        ${s30.orders_total === 0 ? '<p class="note">Chưa có đơn hàng trong 30 ngày qua nên các cảnh báo về doanh thu, hoàn, hủy chưa có dữ liệu để đánh giá.</p>' : ''}</div>`;
      view.querySelectorAll('input[data-k]').forEach((i) => i.addEventListener('change', () => {
        th[i.dataset.k] = Math.max(0, Number(i.value) || 0);
        try { localStorage.setItem('ecm.thresholds', JSON.stringify(th)); } catch (e) { /* bỏ qua */ }
        load();
      }));
    } catch (e) { errorBox(view, e, load); }
  }
  load();
})();
