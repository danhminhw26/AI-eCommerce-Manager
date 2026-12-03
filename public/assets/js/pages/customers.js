(function () {
  const { $, $$, esc, num, vnd, api, rq, table, kpi, errorBox, skeleton, pager, onPager, modal, toast, STATUS, onRange } = ECM;
  const view = $('#view'); const f = { q: '', segment: '', page: 1 };
  const SEG = { new: 'Mới', returning: 'Quay lại', loyal: 'Thân thiết' };

  async function load() {
    skeleton(view);
    try {
      const [st, p] = await Promise.all([api('customers/stats', { query: rq() }), api('customers', { query: { q: f.q, segment: f.segment, page: f.page, per_page: 20 } })]);
      view.innerHTML = `<div class="grid">${kpi('Khách mới trong kỳ', num(st.new_customers))}${kpi('Khách quay lại trong kỳ', num(st.returning_customers))}${kpi('Tổng khách hàng', num(st.total_customers))}</div>
        <div class="card"><div class="bar"><input id="q" placeholder="Tìm tên, SĐT, email" value="${esc(f.q)}" style="min-width:220px">
          <select id="sg"><option value="">Mọi phân loại</option>${Object.entries(SEG).map(([k, v]) => `<option value="${k}" ${f.segment === k ? 'selected' : ''}>${v}</option>`).join('')}</select></div>
        ${table(['Khách hàng', 'SĐT', 'Phân loại', 'Số đơn', 'Tổng chi tiêu', 'Đơn gần nhất'], p.data.map((c) => [`<a href="#" data-id="${c.id}">${esc(c.name || 'Không tên')}</a>`, esc(c.phone || '–'), `<span class="tag">${esc(SEG[c.segment] || c.segment)}</span>`, num(c.total_orders), vnd(c.total_spent), esc(c.last_order_at ? String(c.last_order_at).slice(0, 10) : '–')]), [3, 4])}${pager(p)}
        <p class="note">Số đơn và chi tiêu không tính đơn hủy hoặc hoàn hàng. Sàn có thể che thông tin liên hệ; hệ thống chỉ lưu những gì sàn trả về.</p></div>`;
      let t; $('#q').addEventListener('input', (e) => { clearTimeout(t); t = setTimeout(() => { f.q = e.target.value; f.page = 1; load(); }, 350); });
      $('#sg').addEventListener('change', (e) => { f.segment = e.target.value; f.page = 1; load(); });
      $$('[data-id]', view).forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); detail(a.dataset.id); }));
      onPager(view, (n) => { f.page = n; load(); });
    } catch (e) { errorBox(view, e, load); }
  }
  async function detail(id) {
    try {
      const c = await api('customers/' + id);
      modal({ title: c.name || 'Khách hàng', body: `<dl class="kv"><dt>SĐT</dt><dd>${esc(c.phone || '–')}</dd><dt>Email</dt><dd>${esc(c.email || '–')}</dd><dt>Số đơn / chi tiêu</dt><dd>${num(c.total_orders)} / ${vnd(c.total_spent)}</dd></dl>
        <h4>Đơn gần đây</h4>${table(['Mã đơn', 'Ngày', 'Trạng thái', 'Tổng'], c.orders.map((o) => [esc(o.platform_order_id), esc(String(o.ordered_at).slice(0, 10)), esc(STATUS[o.status] || o.status), vnd(o.total_amount)]), [3])}` });
    } catch (e) { toast(e.message, 'err'); }
  }
  onRange(() => { f.page = 1; load(); });
})();
