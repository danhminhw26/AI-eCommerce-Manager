(function () {
  const { $, esc, vnd, api, rq, table, kpi, errorBox, skeleton, onRange } = ECM;
  const view = $('#view');
  async function load() {
    skeleton(view);
    try {
      const ex = await api('expenses', { query: { ...rq(), category: 'advertising', per_page: 100 }, });
      const total = ex.data.reduce((t, e) => t + e.amount, 0);
      view.innerHTML = `<div class="al w"><b>CHƯA KẾT NỐI dữ liệu quảng cáo.</b><br>Hệ thống chưa lấy được lượt hiển thị, lượt nhấp, CTR, CPC, CPM, ROAS từ Shopee Ads hoặc TikTok Ads, và không ước lượng các chỉ số này. TikTok Marketing API là quyền riêng, tách khỏi TikTok Shop Open API. Trong lúc chờ, bạn ghi chi phí quảng cáo thực tế ở trang Tài chính (nhóm "advertising") để tính vào lợi nhuận.</div>
        <div class="grid">${kpi('Chi phí quảng cáo đã ghi nhận', vnd(total), '', 'Nhập tay, trong khoảng đã chọn')}</div>
        <div class="card"><h3>Chi phí quảng cáo đã ghi nhận</h3>${table(['Ngày', 'Gian hàng', 'Số tiền', 'Ghi chú'], ex.data.map((e) => [esc(String(e.incurred_on).slice(0, 10)), esc(e.shop?.name || 'Chung'), vnd(e.amount), esc(e.note || '')]), [2])}<p class="note"><a href="/finance">Đi tới Tài chính để thêm chi phí</a></p></div>`;
    } catch (e) { errorBox(view, e, load); }
  }
  onRange(load);
})();
