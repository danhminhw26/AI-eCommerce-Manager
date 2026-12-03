(function () {
  const { $, esc, num, vnd, pct, api, rq, table, kpi, plat, errorBox, skeleton, emptyBox, dailyChart, onRange, profitCell, blockers, can, NA } = ECM;
  const view = $('#view');

  async function load() {
    skeleton(view);
    try {
      const q = rq();
      const [sum, daily, recon, top, low] = await Promise.all([
        api('reports/summary', { query: q }),
        api('reports/daily', { query: q }),
        can('finance.view') ? api('finance/reconciliation', { query: q }) : Promise.resolve(null),
        api('reports/products', { query: { ...q, sort: 'revenue', limit: 5 } }),
        can('inventory.view', 'inventory.manage') ? api('inventory', { query: { low_stock: 1, per_page: 5 } }) : Promise.resolve(null),
      ]);
      render(sum, daily.rows, recon, top.rows, low);
    } catch (e) { errorBox(view, e, load); }
  }

  const byPlatform = (recon, code) => (recon ? recon.shops.filter((s) => s.platform === code) : []);
  const sumOf = (shops, k) => shops.reduce((t, s) => t + s[k], 0);

  function render(s, rows, recon, top, low) {
    const empty = s.orders_total === 0;
    const profitKpi = s.profit == null
      ? kpi('Lợi nhuận tạm tính', `<span class="tag warn">${NA}</span>`, '', esc(blockers(s)))
      : kpi('Lợi nhuận tạm tính', vnd(s.profit), s.profit < 0 ? 'neg' : 'pos', 'Đơn đã hoàn tất');
    const sp = byPlatform(recon, 'shopee'); const tk = byPlatform(recon, 'tiktok_shop');
    const cmp = recon ? table(['', 'Shopee', 'TikTok Shop'], [
      ['Đơn hợp lệ', num(sumOf(sp, 'orders_valid')), num(sumOf(tk, 'orders_valid'))],
      ['Doanh thu bán hàng', vnd(sumOf(sp, 'gross_sales')), vnd(sumOf(tk, 'gross_sales'))],
      ['Doanh thu sau hoàn', vnd(sumOf(sp, 'net_revenue')), vnd(sumOf(tk, 'net_revenue'))],
      ['Lợi nhuận', sp.length ? sp.map(profitCell).join(' ') : '–', tk.length ? tk.map(profitCell).join(' ') : '–'],
      ['Tỷ lệ hoàn', sp.length ? pct(sp[0].return_rate) : '–', tk.length ? pct(tk[0].return_rate) : '–'],
    ], [1, 2]) : '';
    view.innerHTML = `
      ${empty ? '<div class="al w"><b>Chưa có đơn hàng nào trong khoảng này.</b><br>Dữ liệu chỉ xuất hiện sau khi kết nối sàn và đồng bộ đơn hàng. Hiện hệ thống không dùng dữ liệu mẫu.</div>' : ''}
      ${(s.warnings || []).map((w) => `<div class="al w">${esc(w)}</div>`).join('')}
      <div class="grid">
        ${kpi('Doanh thu bán hàng', vnd(s.gross_sales))}
        ${kpi('Doanh thu sau hoàn', vnd(s.net_revenue))}
        ${kpi('Đơn hàng hợp lệ', num(s.orders_valid))}
        ${kpi('Sản phẩm bán ra', num(s.qty_valid))}
        ${recon ? kpi('Doanh thu Shopee', vnd(sumOf(sp, 'gross_sales'))) + kpi('Doanh thu TikTok Shop', vnd(sumOf(tk, 'gross_sales'))) : ''}
        ${kpi('Phí sàn', vnd(s.platform_fees), '', 'Đơn đã hoàn tất')}
        ${kpi('Giá vốn', vnd(s.cogs), '', 'Đơn đã hoàn tất')}
        ${kpi('Chi phí khác (gồm quảng cáo)', vnd(s.expenses))}
        ${profitKpi}
        ${kpi('Tỷ lệ hoàn hàng', pct(s.return_rate), s.return_rate > 0.08 ? 'neg' : '')}
        ${kpi('Tỷ lệ hủy đơn', pct(s.cancel_rate), s.cancel_rate > 0.1 ? 'neg' : '')}
      </div>
      <div class="row">
        <div class="card"><h3>Doanh thu theo ngày và theo sàn</h3>${dailyChart(rows)}</div>
        <div class="card"><h3>So sánh hai sàn</h3>${cmp || emptyBox('Bạn không có quyền xem đối soát.')}
          <p class="note">Lợi nhuận = tiền thực nhận − giá vốn − chi phí khác, chỉ tính trên đơn đã hoàn tất. Thiếu giá vốn hoặc phí sàn thì không tính.</p></div>
      </div>
      <div class="row">
        <div class="card"><h3>Top 5 sản phẩm theo doanh thu</h3>${table(['SKU', 'Sản phẩm', 'SL', 'Doanh thu'], top.map((p) => [esc(p.sku || '–'), esc(p.name), num(p.quantity), vnd(p.revenue)]), [2, 3])}</div>
        <div class="card"><h3>Sắp hết hàng</h3>${low
          ? table(['SKU', 'Khả dụng', 'Ngưỡng'], low.data.map((i) => [esc(i.variant?.sku), num(i.quantity - i.reserved), num(i.reorder_level)]), [1, 2]) + (low.total > low.data.length ? `<p class="note">Và ${num(low.total - low.data.length)} SKU khác. <a href="/inventory">Xem kho</a></p>` : '')
          : emptyBox('Bạn không có quyền xem kho.')}</div>
      </div>`;
  }
  onRange(load);
})();
