(function () {
  const { $, $$, esc, num, vnd, pct, api, rq, table, errorBox, skeleton, pager, onPager, modal, confirmBox, toast, can, onRange } = ECM;
  const view = $('#view'); const manage = can('products.manage');
  let tab = 'list'; const f = { q: '', page: 1, cat: '' }; let sort = 'revenue'; let cats = [];
  const loadCats = async () => { try { cats = await api('categories'); } catch (e) { cats = []; } };

  $$('#tabs button').forEach((b) => b.addEventListener('click', () => {
    tab = b.dataset.t; $$('#tabs button').forEach((x) => x.classList.toggle('on', x === b)); load();
  }));
  const load = () => (tab === 'list' ? loadList() : loadPerf());

  async function loadList() {
    skeleton(view);
    try {
      await loadCats();
      const p = await api('products', { query: { q: f.q, category_id: f.cat, page: f.page, per_page: 20 } });
      view.innerHTML = `<div class="card"><div class="bar"><input id="q" placeholder="Tìm tên hoặc SKU" value="${esc(f.q)}" style="min-width:220px">
          <select id="cf"><option value="">Mọi danh mục</option>${cats.map((c) => `<option value="${c.id}" ${String(f.cat) === String(c.id) ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select>
          ${manage ? '<button class="pri" id="add">+ Thêm sản phẩm</button> <button id="cm">Danh mục</button>' : ''}</div>
        ${table(['', 'Sản phẩm', 'Danh mục', 'SKU', 'Giá bán', 'Giá vốn', ''], p.data.map((x) => {
          const vs = x.variants || []; const prices = vs.map((v) => v.price);
          const miss = vs.some((v) => v.cost_price == null);
          const im = (x.images || []).find((i) => i.is_primary) || (x.images || [])[0];
          return [im ? `<img src="${esc(im.src)}" alt="" width="36" height="36" loading="lazy" style="object-fit:cover;border-radius:6px">` : '', esc(x.name), esc(x.category ? x.category.name : '–'), esc(vs.map((v) => v.sku).join(', ')), prices.length ? (Math.min(...prices) === Math.max(...prices) ? vnd(prices[0]) : vnd(Math.min(...prices)) + ' – ' + vnd(Math.max(...prices))) : '–',
            miss ? '<span class="tag warn">Thiếu giá vốn</span>' : '<span class="tag ok">Đủ</span>',
            manage ? `<button data-e="${x.id}">Sửa</button> <button class="danger" data-d="${x.id}" data-n="${esc(x.name)}">Xóa</button>` : ''];
        }), [4])}${pager(p)}</div>`;
      let t; $('#q').addEventListener('input', (e) => { clearTimeout(t); t = setTimeout(() => { f.q = e.target.value; f.page = 1; loadList(); $('#q')?.focus(); }, 350); });
      $('#cf').addEventListener('change', (e) => { f.cat = e.target.value; f.page = 1; loadList(); });
      $('#add')?.addEventListener('click', () => form(null));
      $('#cm')?.addEventListener('click', manageCats);
      $$('[data-e]', view).forEach((b) => b.addEventListener('click', () => form(b.dataset.e)));
      $$('[data-d]', view).forEach((b) => b.addEventListener('click', () => confirmBox(`Xóa sản phẩm "${b.dataset.n}"? Lịch sử đơn hàng vẫn được giữ.`, 'Xóa', async () => {
        try { await api('products/' + b.dataset.d, { method: 'DELETE' }); toast('Đã xóa sản phẩm.'); loadList(); } catch (e) { toast(e.message, 'err'); throw e; }
      })));
      onPager(view, (n) => { f.page = n; loadList(); });
    } catch (e) { errorBox(view, e, load); }
  }


  async function manageCats() {
    await loadCats();
    const row = (c) => `<tr><td>${esc(c.name)}${c.parent_id ? ' <span class="mut">(con của #' + c.parent_id + ')</span>' : ''}</td><td class="n">${c.products_count}</td><td><button data-rn="${c.id}" data-n="${esc(c.name)}">Đổi tên</button> <button class="danger" data-rd="${c.id}" data-n="${esc(c.name)}">Xóa</button></td></tr>`;
    modal({
      title: 'Danh mục sản phẩm',
      body: `<div class="bar"><input id="nc" placeholder="Tên danh mục mới" maxlength="150" style="flex:1"><button class="pri" id="addc">Thêm</button></div>
        ${cats.length ? `<div class="tw"><table><thead><tr><th>Danh mục</th><th class="n">Sản phẩm</th><th></th></tr></thead><tbody>${cats.map(row).join('')}</tbody></table></div>` : '<div class="empty">Chưa có danh mục.</div>'}
        <p class="note">Xóa danh mục không xóa sản phẩm: chúng chuyển về "Chưa phân loại".</p>`,
      onOpen: (root, close) => {
        const again = () => { close(); loadList(); manageCats(); };
        $('#addc', root).addEventListener('click', async () => { const v = $('#nc', root).value.trim(); if (!v) return; try { await api('categories', { method: 'POST', body: { name: v } }); again(); } catch (e) { toast(e.message, 'err'); } });
        $$('[data-rn]', root).forEach((b) => b.addEventListener('click', async () => { const v = prompt('Tên mới cho danh mục', b.dataset.n); if (!v || !v.trim()) return; try { await api('categories/' + b.dataset.rn, { method: 'PUT', body: { name: v.trim() } }); again(); } catch (e) { toast(e.message, 'err'); } }));
        $$('[data-rd]', root).forEach((b) => b.addEventListener('click', async () => { if (!confirm('Xóa danh mục "' + b.dataset.n + '"?')) return; try { await api('categories/' + b.dataset.rd, { method: 'DELETE' }); again(); } catch (e) { toast(e.message, 'err'); } }));
      },
    });
  }


  const imgHtml = (list) => (list.length ? list.map((i) => `<span style="display:inline-block;margin:0 8px 8px 0;text-align:center"><img src="${esc(i.src)}" alt="" width="72" height="72" style="object-fit:cover;border-radius:8px;border:${i.is_primary ? '3px solid var(--navy2)' : '1px solid var(--line)'}"><br>${i.is_primary ? '<span class="tag ok">Ảnh chính</span>' : `<button type="button" data-pri="${i.id}">Đặt chính</button>`} <button type="button" class="danger" data-del="${i.id}" aria-label="Xóa ảnh">✕</button></span>`).join('') : '<p class="note">Chưa có ảnh.</p>');
  function imageBox(root, id, list) {
    const box = $('#imgs', root);
    const refresh = async () => { try { list = (await api('products/' + id)).images || []; } catch (e) { /* giữ danh sách cũ */ } draw(); };
    const draw = () => {
      box.innerHTML = imgHtml(list);
      $$('[data-pri]', box).forEach((b) => b.addEventListener('click', async () => { try { await api('images/' + b.dataset.pri + '/primary', { method: 'PUT' }); refresh(); } catch (e) { toast(e.message, 'err'); } }));
      $$('[data-del]', box).forEach((b) => b.addEventListener('click', async () => { try { await api('images/' + b.dataset.del, { method: 'DELETE' }); refresh(); } catch (e) { toast(e.message, 'err'); } }));
    };
    $('#imgup', root).addEventListener('change', async (e) => {
      for (const file of e.target.files) {
        const fd = new FormData(); fd.append('image', file);
        try { await api(`products/${id}/images`, { method: 'POST', body: fd }); } catch (err) { toast(`${file.name}: ${err.message}`, 'err'); }
      }
      e.target.value = ''; refresh();
    });
    draw();
  }

  const vrow = (v = {}) => `<div class="vrow" data-vid="${esc(v.id || '')}">
    <label>SKU<input name="sku" value="${esc(v.sku || '')}" required maxlength="100"></label>
    <label>Phân loại<input name="name" value="${esc(v.name || '')}" maxlength="150"></label>
    <label>Giá bán (₫)<input name="price" type="number" min="0" step="1" value="${esc(v.price ?? '')}" required></label>
    <label>Giá vốn (₫)<input name="cost_price" type="number" min="0" step="1" value="${esc(v.cost_price ?? '')}" placeholder="Chưa khai báo"></label>
    <button type="button" class="danger rm" aria-label="Bỏ dòng">✕</button></div>`;

  async function form(id) {
    await loadCats();
    let p = { name: '', description: '', category_id: null, variants: [{}] };
    try { if (id) p = await api('products/' + id); } catch (e) { toast(e.message, 'err'); return; }
    modal({
      title: id ? 'Sửa sản phẩm' : 'Thêm sản phẩm', submit: 'Lưu',
      body: `<div class="f"><label style="grid-column:1/-1">Tên sản phẩm<input id="pn" value="${esc(p.name)}" required maxlength="255"></label>
        <label>Danh mục<select id="pc"><option value="">Chưa phân loại</option>${cats.map((c) => `<option value="${c.id}" ${p.category_id === c.id ? 'selected' : ''}>${esc(c.name)}</option>`).join('')}</select></label>
        <label style="grid-column:1/-1">Mô tả<textarea id="pd" rows="3" maxlength="10000">${esc(p.description || '')}</textarea></label></div>
        ${id ? '<h4>Ảnh sản phẩm</h4><div id="imgs"></div><input type="file" id="imgup" accept="image/jpeg,image/png,image/webp" multiple><p class="note">JPG, PNG hoặc WebP, tối đa 3 MB mỗi ảnh, 8 ảnh mỗi sản phẩm. Ảnh lưu trên máy chủ.</p>' : '<p class="note">Lưu sản phẩm trước, rồi mở lại bằng nút Sửa để thêm ảnh.</p>'}
        <h4>Biến thể / SKU</h4><div id="vs">${(p.variants.length ? p.variants : [{}]).map(vrow).join('')}</div>
        <button type="button" id="addv">+ Thêm biến thể</button><p class="note">Để trống giá vốn nếu chưa biết: hệ thống sẽ không tính lợi nhuận cho đến khi có giá vốn.</p>`,
      onOpen: (root) => {
        if (id) imageBox(root, id, p.images || []);
        const bind = () => $$('.rm', root).forEach((b) => { b.onclick = () => { if ($$('.vrow', root).length > 1 && !b.closest('.vrow').dataset.vid) b.closest('.vrow').remove(); else toast('Không thể bỏ biến thể đã lưu hoặc biến thể duy nhất.', 'err'); }; });
        $('#addv', root).onclick = () => { $('#vs', root).insertAdjacentHTML('beforeend', vrow()); bind(); };
        bind();
      },
      onSubmit: async (root, close) => {
        const variants = $$('.vrow', root).map((r) => {
          const g = (n) => $(`[name=${n}]`, r).value.trim();
          const v = { sku: g('sku'), name: g('name') || null, price: Number(g('price')), cost_price: g('cost_price') === '' ? null : Number(g('cost_price')) };
          if (r.dataset.vid) v.id = Number(r.dataset.vid);
          return v;
        });
        const body = { name: $('#pn', root).value.trim(), description: $('#pd', root).value.trim() || null, category_id: $('#pc', root).value ? Number($('#pc', root).value) : null, variants };
        await api(id ? 'products/' + id : 'products', { method: id ? 'PUT' : 'POST', body });
        toast('Đã lưu sản phẩm.'); close(); loadList();
      },
    });
  }

  async function loadPerf() {
    skeleton(view);
    try {
      const r = await api('reports/products', { query: { ...rq(), sort, limit: 20 } });
      view.innerHTML = `<div class="card"><div class="bar"><label>Xếp hạng theo <select id="so"><option value="revenue" ${sort === 'revenue' ? 'selected' : ''}>Doanh thu</option><option value="quantity" ${sort === 'quantity' ? 'selected' : ''}>Số lượng bán</option></select></label></div>
        ${table(['#', 'SKU', 'Sản phẩm', 'SL bán', 'Doanh thu', 'Tỷ trọng (trong danh sách)', 'Giá vốn', 'Lãi gộp'], r.rows.map((p, i) => [i + 1, esc(p.sku || '–'), esc(p.name), num(p.quantity), vnd(p.revenue), pct(p.revenue_share_in_list), vnd(p.cogs),
          p.cost_missing ? '<span class="tag warn">Thiếu giá vốn</span>' : `<span class="${p.gross_margin < 0 ? 'neg' : 'pos'}">${vnd(p.gross_margin)}</span>`]), [3, 4, 5, 6, 7])}
        <p class="note">Không tính đơn hủy và đơn hoàn hàng. Lãi gộp = doanh thu SKU − giá vốn, chưa gồm phí sàn, vận chuyển, quảng cáo.</p></div>`;
      $('#so').addEventListener('change', (e) => { sort = e.target.value; loadPerf(); });
    } catch (e) { errorBox(view, e, load); }
  }
  onRange(() => { if (tab === 'perf') loadPerf(); else if (!view.dataset.init) { view.dataset.init = 1; loadList(); } });
})();
