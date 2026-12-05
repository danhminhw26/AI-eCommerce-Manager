/* Bot chibi: đánh giá ngày hôm nay từ số liệu thật; trò chuyện AI chạy qua backend (/api/v1/ai/chat) khi đã cấu hình khóa API. */
(function () {
  const { $, esc, num, vnd, pct, api, can, todayVN, addDays, blockers } = ECM;
  const root = document.getElementById('bot');
  if (!root) return;
  const avatar = root.dataset.avatar;
  root.innerHTML = `<div id="bub" class="bub" hidden role="status"></div>
    <div id="bpanel" hidden role="dialog" aria-label="Đánh giá hôm nay"><div class="bh"><b>Đánh giá hôm nay</b><button id="bclose" aria-label="Đóng">✕</button></div><div id="brev"><div class="skel"></div></div>
      <div id="aichat"></div></div>
        <button id="chibi" aria-label="Mở đánh giá hôm nay"><img alt="" src="${esc(avatar)}"><svg viewBox="0 0 60 44" aria-hidden="true"><rect x="19" y="32" width="9" height="11" rx="4" fill="#14213d"/><rect x="32" y="32" width="9" height="11" rx="4" fill="#14213d"/><ellipse cx="23.5" cy="42.5" rx="6" ry="2.5" fill="#fff" stroke="#14213d"/><ellipse cx="36.5" cy="42.5" rx="6" ry="2.5" fill="#fff" stroke="#14213d"/><rect x="5" y="14" width="9" height="16" rx="4.5" fill="#f1c9a5"/><rect x="46" y="14" width="9" height="16" rx="4.5" fill="#f1c9a5"/><rect x="14" y="8" width="32" height="27" rx="10" fill="#fff" stroke="#14213d" stroke-width="1.5"/><path d="M24 8l6 8 6-8z" fill="#14213d"/><rect x="29" y="16" width="2" height="9" fill="#14213d"/></svg></button>`;
  const bub = $('#bub'); const panel = $('#bpanel'); let cache = null;
  const chg = (a, b) => (b ? (a - b) / b : null);
  const sg = (x) => (x == null ? 'chưa có dữ liệu để so sánh' : (x >= 0 ? '+' : '') + pct(x));
  const safe = async (p) => { try { return await p; } catch (e) { return null; } };

  async function review() {
    if (cache) return cache;
    const t = todayVN(); const y = addDays(t, -1);
    const S = (a, b) => api('reports/summary', { query: { from: a, to: b } });
    const [T, Y, B, top, low, short, ints] = await Promise.all([
      S(t, t), S(y, y), S(addDays(t, -7), y),
      safe(api('reports/products', { query: { from: addDays(t, -29), to: t, sort: 'revenue', limit: 10 } })),
      can('inventory.view', 'inventory.manage') ? safe(api('inventory', { query: { low_stock: 1, per_page: 1 } })) : null,
      can('inventory.view', 'inventory.manage') ? safe(api('inventory/shortages')) : null,
      can('integrations.manage') ? safe(api('integrations')) : null,
    ]);
    const base = B.gross_sales / 7; const dY = chg(T.gross_sales, Y.gross_sales); const dB = chg(T.gross_sales, base);
    const noData = T.orders_total === 0 && B.orders_total === 0 && Y.orders_total === 0;
    const verdict = dB == null ? '' : dB >= 0.05 ? 'tốt, cao hơn mức trung bình 7 ngày trước' : dB <= -0.1 ? 'thấp hơn mức trung bình 7 ngày trước' : 'ổn định so với 7 ngày trước';
    const S2 = [];
    if (noData) {
      S2.push((ints && ints.every((s) => s.status !== 'connected')) ? 'Chưa có đơn hàng và chưa kết nối sàn nào: vào "Kết nối sàn" để bắt đầu.' : 'Chưa có đơn hàng nào trong 8 ngày qua.');
    } else {
      if (blockers(B) || blockers(T)) S2.push(`Chưa tính được lợi nhuận: ${blockers(B) || blockers(T)}. Khai báo giá vốn ở trang Sản phẩm.`);
      if (short && short.total > 0) S2.push(`${num(short.total)} dòng hàng của đơn không đủ tồn để giữ/xuất: nhập kho hoặc kiểm kê.`);
      if (low && low.total > 0) S2.push(`${num(low.total)} SKU sắp hết hàng: cân nhắc nhập thêm.`);
      if (dB != null && dB < -0.05) S2.push('Doanh thu thấp hơn trung bình 7 ngày: có thể thử voucher hoặc flash sale ngắn cho sản phẩm có lãi gộp cao (gợi ý chung, chưa kiểm chứng bằng dữ liệu).');
      if (B.return_rate != null && B.return_rate > 0.08) S2.push(`Tỷ lệ hoàn 7 ngày trước đó là ${pct(B.return_rate)}: kiểm tra mô tả, kích cỡ, chất lượng sản phẩm bị hoàn.`);
      const best = (top ? top.rows : []).filter((p) => !p.cost_missing && p.revenue > 0).map((p) => ({ ...p, m: p.gross_margin / p.revenue })).sort((a, b) => b.m - a.m)[0];
      if (best) S2.push(`"${best.name}" có lãi gộp cao nhất trong top doanh thu 30 ngày (${pct(best.m)}): cân nhắc đẩy quảng cáo.`);
    }
    (ints || []).filter((s) => ['expired', 'error'].includes(s.status)).forEach((s) => S2.push(`Kết nối ${s.name} cần xử lý: ${s.status === 'expired' ? 'ủy quyền đã hết hạn' : 'đang lỗi'}.`));
    cache = {
      head: noData ? 'Chưa có đơn hàng gần đây để đánh giá.' : `Hôm nay doanh thu ${vnd(T.gross_sales)} (${sg(dY)} so với hôm qua)${verdict ? '. Mình thấy ngày này ' + verdict : ''}.`,
      html: noData ? '' : `<h4>Số liệu ${esc(t)}</h4><ul><li>Doanh thu ${vnd(T.gross_sales)}, ${num(T.orders_valid)} đơn: ${sg(dY)} so với hôm qua, ${sg(dB)} so với trung bình 7 ngày trước (${vnd(base)}/ngày).</li>
        <li>Lợi nhuận tạm tính: ${T.profit == null ? 'chưa đủ dữ liệu' : vnd(T.profit)}.</li><li>Chi phí khác (gồm quảng cáo): ${vnd(T.expenses)}.</li></ul><p class="note">Đơn hôm nay chưa chốt trạng thái nên hoàn/hủy có thể thay đổi.</p>`,
      sol: S2.slice(0, 4),
    };
    return cache;
  }
  const solHtml = (r) => `${r.html}<h4>Giải pháp gợi ý</h4>${r.sol.length ? `<ul>${r.sol.map((s) => `<li>${esc(s)}</li>`).join('')}</ul>` : '<p class="note">Chưa có đề xuất mới từ số liệu hiện tại.</p>'}`;

  async function open() {
    bub.hidden = true;
    if (!panel.hidden) { panel.hidden = true; return; }
    panel.hidden = false;
    try { $('#brev').innerHTML = solHtml(await review()); } catch (e) { $('#brev').innerHTML = `<div class="err-box">${esc(e.message)}</div>`; }
  }
  $('#chibi').addEventListener('click', open);
  bub.addEventListener('click', open);
  $('#bclose').addEventListener('click', () => { panel.hidden = true; });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') panel.hidden = true; });


  // ---- trò chuyện AI (backend gọi mô hình; giao diện không giữ khóa) ----
  const TOOL = { get_business_summary: 'báo cáo tổng hợp', get_daily_metrics: 'số liệu theo ngày', get_top_products: 'xếp hạng sản phẩm', project_month_end_revenue: 'dự báo cuối tháng', get_inventory_status: 'tồn kho', get_connection_status: 'trạng thái kết nối' };
  const DEEP = 'Hãy đánh giá tình hình kinh doanh hôm nay so với hôm qua và 7 ngày trước, rồi đưa 3 giải pháp hữu ích có số liệu.';
  async function setupChat() {
    const box = $('#aichat');
    if (!can('ai.use')) { box.innerHTML = '<p class="note">Tài khoản chưa có quyền dùng trợ lý AI.</p>'; return; }
    let st; try { st = await api('ai/status'); } catch (e) { box.innerHTML = `<p class="note">${esc(e.message)}</p>`; return; }
    if (!st.enabled) { box.innerHTML = '<p class="note">Trò chuyện AI đang tắt: máy chủ chưa cấu hình ANTHROPIC_API_KEY.</p>'; return; }
    box.innerHTML = `<div class="bar" style="margin:8px 0"><button class="pri" id="aideep">Phân tích sâu bằng AI</button></div><div class="chat" id="chatlog" style="height:auto;max-height:220px"></div>
      <div class="bar" style="margin:8px 0 0"><input id="aiq" maxlength="2000" placeholder="Hỏi về kinh doanh, kinh tế..." style="flex:1;min-width:0"><button class="pri" id="aisend">Gửi</button></div>
      <p class="note">Số liệu do máy chủ truy vấn từ database. Trợ lý có thể sai: hãy đối chiếu trước khi quyết định.</p>`;
    const log = $('#chatlog'); let convId = null; let busy = false;
    try { convId = Number(sessionStorage.getItem('ecm.conv')) || null; } catch (e) { /* bỏ qua */ }
    const add = (cls, text) => { const d = document.createElement('div'); d.className = 'm ' + cls; d.textContent = text; log.appendChild(d); log.scrollTop = log.scrollHeight; return d; };
    async function send(text) {
      text = (text || '').trim(); if (!text || busy) return;
      busy = true; $('#aisend').disabled = true; add('u', text);
      const wait = add('', 'Đang tra cứu dữ liệu...');
      try {
        const r = await api('ai/chat', { method: 'POST', body: { message: text, conversation_id: convId } });
        convId = r.conversation_id; try { sessionStorage.setItem('ecm.conv', String(convId)); } catch (e) { /* bỏ qua */ }
        wait.textContent = r.reply + (r.tools_used.length ? '\n\n(Đã tra: ' + r.tools_used.map((n) => TOOL[n] || n).join(', ') + ')' : '');
      } catch (e) { wait.textContent = 'Không trả lời được: ' + e.message; }
      busy = false; $('#aisend').disabled = false; log.scrollTop = log.scrollHeight;
    }
    $('#aisend').addEventListener('click', () => { const i = $('#aiq'); const v = i.value; i.value = ''; send(v); });
    $('#aiq').addEventListener('keydown', (e) => { if (e.key === 'Enter') { const v = e.target.value; e.target.value = ''; send(v); } });
    $('#aideep').addEventListener('click', () => send(DEEP));
  }
  setupChat();

  let seen = false; try { seen = sessionStorage.getItem('ecm.bub') === '1'; } catch (e) { /* bỏ qua */ }
  if (!seen) {
    review().then((r) => { bub.textContent = r.head + ' Bấm vào mình để xem chi tiết.'; bub.hidden = false; try { sessionStorage.setItem('ecm.bub', '1'); } catch (e) { /* bỏ qua */ } }).catch(() => {});
  }
})();
