(function () {
  const { $, $$, esc, num, api, table, errorBox, skeleton, pager, onPager, modal, toast, can, STATUS, onRange } = ECM;
  const view = $('#view'); const manage = can('inventory.manage');
  const f = { q: '', low: false, page: 1 };

  async function load() {
    skeleton(view);
    try {
      const [p, sh] = await Promise.all([
        api('inventory', { query: { q: f.q, low_stock: f.low, page: f.page, per_page: 20 } }),
        api('inventory/shortages'),
      ]);
      view.innerHTML = `
        ${sh.total ? `<div class="al w"><b>${num(sh.total)} dòng hàng của đơn không đủ tồn để giữ/xuất.</b> Hãy nhập kho hoặc kiểm kê, hệ thống sẽ thử lại ở lần đồng bộ sau.
          <details><summary>Xem chi tiết</summary>${table(['Đơn', 'Trạng thái', 'SKU', 'SL'], sh.data.map((i) => [esc(i.order?.platform_order_id), esc(STATUS[i.order?.status] || ''), esc(i.sku || i.variant?.sku || '–'), num(i.quantity)]), [3])}</details></div>` : ''}
        <div class="card"><div class="bar"><input id="q" placeholder="Tìm SKU" value="${esc(f.q)}"><label><input type="checkbox" id="low" ${f.low ? 'checked' : ''}> Chỉ hàng sắp hết</label>
          ${manage ? '<button class="pri" id="new">+ Nhập kho cho SKU</button>' : ''}</div>
        ${table(['SKU', 'Sản phẩm', 'Kho', 'Tồn', 'Đang giữ', 'Khả dụng', 'Ngưỡng cảnh báo', ''], p.data.map((i) => {
          const av = i.quantity - i.reserved; const low = i.reorder_level > 0 && av <= i.reorder_level;
          return [esc(i.variant?.sku), esc(i.variant?.product?.name), esc(i.warehouse?.name), num(i.quantity), num(i.reserved),
            `<span class="${low ? 'neg' : ''}">${num(av)}</span>${low ? ' <span class="tag bad">Sắp hết</span>' : ''}`, num(i.reorder_level),
            `<button data-h="${i.id}">Lịch sử</button>${manage ? ` <button data-a="receipt" data-v="${i.variant_id}">Nhập</button> <button data-a="issue" data-v="${i.variant_id}">Xuất</button> <button data-a="set" data-v="${i.variant_id}">Kiểm kê</button> <button data-a="reorder_level" data-v="${i.variant_id}">Ngưỡng</button>` : ''}`];
        }), [3, 4, 5, 6])}${pager(p)}</div>`;
      let t; $('#q').addEventListener('input', (e) => { clearTimeout(t); t = setTimeout(() => { f.q = e.target.value; f.page = 1; load(); }, 350); });
      $('#low').addEventListener('change', (e) => { f.low = e.target.checked; f.page = 1; load(); });
      $('#new')?.addEventListener('click', newSku);
      $$('[data-a]', view).forEach((b) => b.addEventListener('click', () => adjust(b.dataset.a, +b.dataset.v)));
      $$('[data-h]', view).forEach((b) => b.addEventListener('click', () => history(b.dataset.h)));
      onPager(view, (n) => { f.page = n; load(); });
    } catch (e) { errorBox(view, e, load); }
  }

  const LABEL = { receipt: ['Nhập kho', 'Số lượng nhập'], issue: ['Xuất kho', 'Số lượng xuất'], set: ['Kiểm kê', 'Tồn thực tế sau kiểm kê'], reorder_level: ['Ngưỡng cảnh báo', 'Cảnh báo khi khả dụng ≤ (0 = tắt)'] };
  function adjust(action, variantId) {
    const [title, lbl] = LABEL[action];
    modal({
      title, submit: 'Xác nhận',
      body: `<div class="f"><label>${esc(lbl)}<input id="n" type="number" min="${action === 'set' || action === 'reorder_level' ? 0 : 1}" step="1" required></label>${action === 'reorder_level' ? '' : '<label>Ghi chú<input id="nt" maxlength="255"></label>'}</div>`,
      onSubmit: async (root, close) => {
        await api('inventory/adjust', { method: 'POST', body: { variant_id: variantId, action, quantity: Number($('#n', root).value), note: $('#nt', root)?.value || null } });
        toast('Đã cập nhật kho.'); close(); load();
      },
    });
  }
  function newSku() {
    modal({
      title: 'Nhập kho cho SKU', submit: 'Nhập kho',
      body: '<div class="f"><label>SKU (đã tạo ở trang Sản phẩm)<input id="sku" required></label><label>Số lượng nhập<input id="n" type="number" min="1" required></label></div>',
      onSubmit: async (root, close) => {
        const sku = $('#sku', root).value.trim();
        const r = await api('products', { query: { q: sku } });
        const v = r.data.flatMap((p) => p.variants).find((x) => x.sku.toLowerCase() === sku.toLowerCase());
        if (!v) throw new Error('Không tìm thấy SKU "' + sku + '". Hãy tạo sản phẩm trước.');
        await api('inventory/adjust', { method: 'POST', body: { variant_id: v.id, action: 'receipt', quantity: Number($('#n', root).value) } });
        toast('Đã nhập kho.'); close(); load();
      },
    });
  }
  async function history(id) {
    try {
      const p = await api(`inventory/${id}/history`);
      const T = { receipt: 'Nhập', issue: 'Xuất', adjustment: 'Kiểm kê', reserve: 'Giữ hàng', release: 'Nhả hàng', sync_in: 'Đồng bộ' };
      modal({ title: 'Lịch sử biến động kho', body: table(['Thời điểm', 'Loại', 'Thay đổi', 'Tồn sau', 'Ghi chú'], p.data.map((t) => [esc(String(t.created_at).replace('T', ' ').slice(0, 19)), esc(T[t.type] || t.type), num(t.quantity_change), num(t.balance_after), esc(t.note || (t.ref_type ? t.ref_type + ' #' + t.ref_id : ''))]), [2, 3]) });
    } catch (e) { toast(e.message, 'err'); }
  }
  load();
})();
