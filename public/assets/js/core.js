/* Tiện ích dùng chung: gọi API, định dạng, toast, modal, bộ lọc thời gian. Không có dữ liệu mẫu ở đây. */
(function () {
  'use strict';
  const APP = window.APP || { perms: [] };
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (n) => (n == null ? '–' : Math.round(n).toLocaleString('vi-VN'));
  const vnd = (n) => (n == null ? '–' : num(n) + ' ₫');
  const pct = (x) => (x == null ? '–' : (x * 100).toFixed(1).replace('.', ',') + '%');
  const can = (...p) => p.some((x) => APP.perms.includes(x));
  const STATUS = { pending: 'Chờ xử lý', processing: 'Đang xử lý', shipped: 'Đang giao', completed: 'Hoàn tất', cancelled: 'Đã hủy', returned: 'Hoàn hàng' };
  const PLATFORM = { shopee: 'Shopee', tiktok_shop: 'TikTok Shop' };
  const plat = (c) => `<span class="${c === 'shopee' ? 'sp' : 'tk'}">${esc(PLATFORM[c] || c || '–')}</span>`;
  const NA = 'Chưa đủ dữ liệu';

  // ---- ngày theo múi giờ Việt Nam ----
  const todayVN = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Ho_Chi_Minh' });
  const addDays = (iso, n) => { const d = new Date(iso + 'T00:00:00Z'); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
  const monthStart = (iso) => iso.slice(0, 8) + '01';
  function presetRange(p, from, to) {
    const t = todayVN();
    switch (p) {
      case 'today': return { from: t, to: t };
      case 'yesterday': return { from: addDays(t, -1), to: addDays(t, -1) };
      case '7d': return { from: addDays(t, -6), to: t };
      case 'month': return { from: monthStart(t), to: t };
      case 'lastmonth': { const e = addDays(monthStart(t), -1); return { from: monthStart(e), to: e }; }
      case 'custom': return { from: from || addDays(t, -29), to: to || t };
      default: return { from: addDays(t, -29), to: t };
    }
  }
  const Range = {
    state: (() => { try { return JSON.parse(localStorage.getItem('ecm.range')) || { p: '30d' }; } catch (e) { return { p: '30d' }; } })(),
    get() { return presetRange(this.state.p, this.state.from, this.state.to); },
    save() { try { localStorage.setItem('ecm.range', JSON.stringify(this.state)); } catch (e) { /* bỏ qua */ } },
  };

  // ---- gọi API ----
  const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
  async function api(path, { method = 'GET', body, query } = {}) {
    let url = '/api/v1/' + path.replace(/^\//, '');
    if (query) {
      const q = new URLSearchParams();
      Object.entries(query).forEach(([k, v]) => { if (v !== '' && v != null && v !== false) q.set(k, v === true ? 1 : v); });
      if ([...q].length) url += '?' + q;
    }
    const res = await fetch(url, {
      method, credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': csrf(), ...(body && !(body instanceof FormData) ? { 'Content-Type': 'application/json' } : {}) },
      body: body ? (body instanceof FormData ? body : JSON.stringify(body)) : undefined,
    });
    if (res.status === 401 || res.status === 419) { location.href = '/login'; throw new Error('Phiên đăng nhập đã hết hạn.'); }
    if (res.status === 204) return null;
    let data = null;
    try { data = await res.json(); } catch (e) { /* không phải JSON */ }
    if (!res.ok) {
      const errs = data && data.errors ? Object.values(data.errors).flat().join(' ') : '';
      const err = new Error(errs || (data && data.message) || `Lỗi ${res.status}`);
      err.status = res.status;
      throw err;
    }
    return data;
  }
  const rq = () => { const r = Range.get(); return { from: r.from, to: r.to }; };

  // ---- giao diện ----
  function toast(msg, type) {
    const t = document.createElement('div');
    t.className = 'toast' + (type === 'err' ? ' err' : '');
    t.textContent = msg;
    $('#toasts').appendChild(t);
    setTimeout(() => t.remove(), type === 'err' ? 6000 : 3500);
  }
  const skeleton = (el) => { el.innerHTML = '<div class="skel"></div>'; };
  const emptyBox = (msg) => `<div class="empty">${esc(msg)}</div>`;
  function errorBox(el, err, retry) {
    el.innerHTML = `<div class="err-box" role="alert">${esc(err.message || 'Có lỗi xảy ra.')} <button class="retry">Thử lại</button></div>`;
    $('.retry', el)?.addEventListener('click', retry);
  }
  /** rows: mảng các mảng ô, mỗi ô là HTML đã được esc() ở nơi gọi. */
  function table(head, rows, numCols = []) {
    if (!rows.length) return emptyBox('Chưa có dữ liệu trong khoảng này.');
    const n = (i) => (numCols.includes(i) ? ' class="n"' : '');
    return `<div class="tw"><table><thead><tr>${head.map((h, i) => `<th${n(i)}>${esc(h)}</th>`).join('')}</tr></thead><tbody>${rows.map((r) => `<tr>${r.map((c, i) => `<td${n(i)}>${c}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`;
  }
  const kpi = (label, value, cls = '', sub = '') => `<div class="kpi"><span>${esc(label)}</span><b class="${cls}">${value}</b>${sub ? `<span>${sub}</span>` : ''}</div>`;
  const pager = (p) => (!p || p.last_page <= 1) ? '' : `<div class="pager"><button data-pg="${p.current_page - 1}" ${p.current_page <= 1 ? 'disabled' : ''}>‹ Trước</button><span>Trang ${p.current_page}/${p.last_page} · ${num(p.total)} bản ghi</span><button data-pg="${p.current_page + 1}" ${p.current_page >= p.last_page ? 'disabled' : ''}>Sau ›</button></div>`;
  const onPager = (root, fn) => $$('[data-pg]', root).forEach((b) => b.addEventListener('click', () => fn(+b.dataset.pg)));
  const profitCell = (r) => (r.profit == null
    ? `<span class="tag warn" title="${esc(blockers(r))}">${NA}</span>`
    : `<span class="${r.profit < 0 ? 'neg' : 'pos'}">${vnd(r.profit)}</span>`);
  function blockers(r) {
    const b = r.profit_blockers || {}; const out = [];
    if (b.missing_cost_items) out.push(`${num(b.missing_cost_items)} dòng hàng chưa có giá vốn`);
    if (b.orders_missing_fees) out.push(`${num(b.orders_missing_fees)} đơn hoàn tất chưa có phí sàn`);
    return out.join('; ');
  }

  /** Hộp thoại. opts: {title, body (HTML), submit, onSubmit(root, close), wide}. Trả về hàm đóng. */
  function modal({ title, body, submit, onSubmit, onOpen }) {
    const ov = document.createElement('div');
    ov.className = 'ov';
    ov.innerHTML = `<div class="dlg" role="dialog" aria-modal="true" aria-label="${esc(title)}"><h3>${esc(title)}</h3><div class="mb">${body}</div><div class="acts"><button type="button" class="cancel">${submit ? 'Hủy' : 'Đóng'}</button>${submit ? `<button type="button" class="pri ok">${esc(submit)}</button>` : ''}</div></div>`;
    document.body.appendChild(ov);
    const close = () => { ov.remove(); document.removeEventListener('keydown', onKey); };
    const onKey = (e) => { if (e.key === 'Escape') close(); };
    document.addEventListener('keydown', onKey);
    ov.addEventListener('mousedown', (e) => { if (e.target === ov) close(); });
    $('.cancel', ov).addEventListener('click', close);
    const root = $('.mb', ov);
    if (submit) {
      const ok = $('.ok', ov);
      ok.addEventListener('click', async () => {
        ok.disabled = true;
        try { await onSubmit(root, close); } catch (e) { toast(e.message, 'err'); } finally { ok.disabled = false; }
      });
    }
    if (onOpen) onOpen(root, close);
    return close;
  }
  const confirmBox = (msg, label, fn) => modal({ title: 'Xác nhận', body: `<p>${esc(msg)}</p>`, submit: label || 'Đồng ý', onSubmit: async (r, close) => { await fn(); close(); } });

  /** Biểu đồ cột chồng theo ngày và theo sàn (SVG). rows: kết quả /reports/daily. */
  function dailyChart(rows) {
    const days = [...new Set(rows.map((r) => r.date))].sort();
    if (!days.length) return emptyBox('Chưa có đơn hàng trong khoảng này.');
    const by = (d, p) => rows.filter((r) => r.date === d && r.platform === p).reduce((t, r) => t + r.gross_sales, 0);
    const tot = (d) => rows.filter((r) => r.date === d).reduce((t, r) => t + r.gross_sales, 0);
    const mx = Math.max(1, ...days.map(tot)); const W = 600; const H = 210; const bw = W / days.length; let g = '';
    days.forEach((d, i) => {
      let y = H - 20;
      [['shopee', 'var(--shopee)'], ['tiktok_shop', 'var(--tt)']].forEach(([p, col]) => {
        const v = by(d, p); const h = (v / mx) * (H - 40); y -= h;
        if (v > 0) g += `<rect x="${i * bw + bw * 0.12}" y="${y}" width="${bw * 0.76}" height="${h}" fill="${col}"><title>${esc(d)} · ${esc(PLATFORM[p])}: ${esc(vnd(v))}</title></rect>`;
      });
      if (days.length <= 15 || i % 5 === 0) g += `<text x="${i * bw + bw / 2}" y="${H - 6}" text-anchor="middle">${esc(d.slice(8))}/${esc(d.slice(5, 7))}</text>`;
    });
    return `<svg viewBox="0 0 ${W} ${H}" width="100%" role="img" aria-label="Doanh thu theo ngày">${g}</svg><div class="leg"><i style="background:var(--shopee)"></i>Shopee<i style="background:var(--tt)"></i>TikTok Shop</div>`;
  }

  // ---- khung chung: menu mobile, giao diện sáng/tối, bộ lọc thời gian ----
  let inited = false;
  function initChrome() {
    if (inited) return;
    inited = true;
    $('#menuBtn')?.addEventListener('click', () => $('#nav').classList.toggle('open'));
    const th = (() => { try { return localStorage.getItem('ecm.theme'); } catch (e) { return null; } })();
    if (th) document.documentElement.dataset.theme = th;
    $('#themeBtn')?.addEventListener('click', () => {
      const dark = (document.documentElement.dataset.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')) === 'dark';
      document.documentElement.dataset.theme = dark ? 'light' : 'dark';
      try { localStorage.setItem('ecm.theme', dark ? 'light' : 'dark'); } catch (e) { /* bỏ qua */ }
    });
    const sel = $('#rng'); const f = $('#rfrom'); const t = $('#rto');
    if (!sel) return;
    sel.value = Range.state.p;
    const sync = () => {
      const c = sel.value === 'custom'; f.hidden = t.hidden = !c;
      const r = Range.get(); f.value = r.from; t.value = r.to;
    };
    const change = () => {
      Range.state = { p: sel.value, from: f.value, to: t.value };
      if (sel.value === 'custom' && f.value > t.value) { toast('Ngày bắt đầu phải trước ngày kết thúc.', 'err'); return; }
      Range.save(); sync(); document.dispatchEvent(new Event('rangechange'));
    };
    sel.addEventListener('change', change); f.addEventListener('change', change); t.addEventListener('change', change);
    sync();
  }
  document.addEventListener('DOMContentLoaded', initChrome);
  if (document.readyState !== 'loading') initChrome();

  /** Chạy loader ngay và mỗi khi đổi khoảng thời gian. */
  function onRange(fn) { fn(); document.addEventListener('rangechange', fn); }

  window.ECM = { APP, $, $$, esc, num, vnd, pct, can, STATUS, PLATFORM, plat, NA, todayVN, addDays, Range, api, rq, toast, skeleton, emptyBox, errorBox, table, kpi, pager, onPager, profitCell, blockers, modal, confirmBox, dailyChart, onRange };
})();
