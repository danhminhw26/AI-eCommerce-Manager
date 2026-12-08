(function () {
  const { $, esc, num, vnd, api, rq, table, plat, errorBox, skeleton, profitCell, can, onRange } = ECM;
  const view = $('#view'); const bar = $('#filters'); let platform = '';
  bar.innerHTML = `<select id="pl"><option value="">Tổng hợp hai sàn</option><option value="shopee">Chỉ Shopee</option><option value="tiktok_shop">Chỉ TikTok Shop</option></select>${can('reports.view') ? '<a class="btn-link" id="exp" href="#">Xuất CSV</a> <a class="btn-link" id="expx" href="#">Xuất Excel</a>' : ''}`;
  $('#pl').addEventListener('change', (e) => { platform = e.target.value; load(); });

  async function load() {
    skeleton(view);
    const q = { ...rq(), platform };
    $('#exp').href = '/api/v1/reports/export/daily.csv?' + new URLSearchParams(q);
    $('#expx').href = '/api/v1/reports/export/daily.xlsx?' + new URLSearchParams(q);
    try {
      const r = await api('reports/daily', { query: q });
      const rows = [...r.rows].reverse();
      view.innerHTML = table(['Ngày', 'Sàn', 'Đơn', 'SP bán', 'Doanh thu', 'Hoàn tiền', 'Phí sàn', 'Chi phí khác', 'Giá vốn', 'Lợi nhuận'],
        rows.map((x) => [esc(x.date), x.platform ? plat(x.platform) : esc(x.shop_name), num(x.orders_valid), num(x.qty_valid), vnd(x.gross_sales), vnd(x.refunds), vnd(x.platform_fees), vnd(x.expenses), vnd(x.cogs), profitCell(x)]), [2, 3, 4, 5, 6, 7, 8])
        + '<p class="note">Phí sàn, giá vốn và lợi nhuận chỉ tính trên đơn đã hoàn tất. "Chưa đủ dữ liệu" nghĩa là thiếu giá vốn hoặc phí sàn, hệ thống không ước lượng.</p>';
    } catch (e) { errorBox(view, e, load); }
  }
  onRange(load);
})();
