/**
 * Trợ lý AI (rule-based + Claude nếu có)
 */
import { aggregate, dayAgg, getDays, isoDate, dayRows } from "./data.js";
import { getProducts, getFeeRate } from "./config.js";
import { vnd, pc, esc, chg, sg } from "./utils.js";

let chat = [];
let busy = false;
let sample = null;

try {
  if (window.claude) {
    window.claude.use("sample").then(x => {
      sample = x;
    }).catch(() => {});
  }
} catch (_) {}

function rangeFromUI() {
  const rng = document.getElementById("rng");
  const days = getDays();
  const today = days[29];
  const todayIso = isoDate(today);
  const v = rng ? rng.value : "30";
  let a, b = todayIso;
  if (v === "1") a = todayIso;
  else if (v === "2") a = b = isoDate(days[28]);
  else if (v === "m") a = "2026-11-01";
  else if (v === "p") {
    a = "2026-10-14";
    b = "2026-10-31";
  } else {
    const d = new Date(today);
    d.setDate(d.getDate() - (+v - 1));
    a = isoDate(d);
  }
  return [a, b];
}

function prodStats(from, to) {
  const t = aggregate(from, to);
  const products = getProducts();
  const mid = isoDate(getDays()[14]);
  return products.map(p => {
    const os = t.os.filter(o => o.sku === p.sku);
    const L = os.filter(o => o.st !== "Đã hủy");
    const rev = L.reduce((a, o) => a + o.tot, 0);
    const q = L.reduce((a, o) => a + o.q, 0);
    const cost = os
      .filter(o => o.st !== "Đã hủy" && o.st !== "Hoàn hàng")
      .reduce((a, o) => a + o.cost, 0);
    const ref = os.reduce((a, o) => a + o.ref, 0);
    const d1 = L.filter(o => o.date <= mid).length;
    const d2 = L.filter(o => o.date > mid).length;
    return {
      ...p,
      rev,
      q,
      cost,
      pf: rev - ref - cost - rev * 0.105,
      rr: os.length ? os.filter(o => o.st === "Hoàn hàng").length / os.length : 0,
      tr: d1 ? (d2 - d1) / d1 : 0
    };
  });
}

function answer(q) {
  q = q.toLowerCase();
  const [a, b] = rangeFromUI();
  const t = aggregate(a, b);
  const per = `Khoảng thời gian: ${a} đến ${b}. `;

  if (/so sánh|hôm qua/.test(q)) {
    const x = dayAgg(0);
    const y = dayAgg(1);
    const df = y.rev ? (x.rev - y.rev) / y.rev : 0;
    return `Hôm nay (${x.d}): ${vnd(x.rev)}, ${x.n} đơn.\nHôm qua (${y.d}): ${vnd(y.rev)}, ${y.n} đơn.\nChênh lệch: ${df >= 0 ? "+" : ""}${pc(df)}.\nLưu ý: đơn hôm nay có thể chưa chốt trạng thái.`;
  }
  if (/hôm nay|doanh thu/.test(q) && !/dự báo|phần trăm|%/.test(q)) {
    return (
      per +
      `Doanh thu ${vnd(t.rev)} từ ${t.L.length} đơn (Shopee ${vnd(aggregate(a, b, "Shopee").rev)}, TikTok Shop ${vnd(aggregate(a, b, "TikTok Shop").rev)}).`
    );
  }
  if (/lợi nhuận cao|sàn nào/.test(q)) {
    const s = aggregate(a, b, "Shopee");
    const k = aggregate(a, b, "TikTok Shop");
    const w = s.profit > k.profit ? "Shopee" : "TikTok Shop";
    return (
      per +
      `${w} có lợi nhuận tạm tính cao hơn: Shopee ${vnd(s.profit)} (biên ${pc(s.profit / (s.rev || 1))}), TikTok Shop ${vnd(k.profit)} (biên ${pc(k.profit / (k.rev || 1))}).`
    );
  }
  if (/top|bán chạy/.test(q)) {
    return (
      per +
      "Top 10 theo số lượng bán:\n" +
      [...prodStats(a, b)]
        .sort((x, y) => y.q - x.q)
        .map((p, i) => `${i + 1}. ${p.name}: ${p.q} sản phẩm`)
        .join("\n")
    );
  }
  if (/giảm doanh|giảm doanh thu|sản phẩm nào/.test(q)) {
    const l = prodStats(a, b)
      .filter(p => p.tr < 0)
      .sort((x, y) => x.tr - y.tr);
    return l.length
      ? "So sánh 15 ngày gần nhất với 15 ngày trước đó (số đơn). Sản phẩm giảm:\n" +
          l.map(p => `• ${p.name}: ${pc(p.tr)}`).join("\n")
      : "Không có sản phẩm nào giảm số đơn.";
  }
  if (/tại sao|vì sao|giảm lợi nhuận/.test(q)) {
    const h = t;
    return (
      per +
      `Mình chỉ có số liệu, chưa đủ bằng chứng để kết luận nguyên nhân. Cơ cấu chi phí: phí sàn ${pc(h.fee / (h.rev || 1))}, quảng cáo ${pc(h.ads / (h.rev || 1))}, giá vốn ${pc(h.cost / (h.rev || 1))}, hoàn tiền ${pc(h.ref / (h.rev || 1))} doanh thu. Hãy so sánh với kỳ trước để xem khoản nào tăng.`
    );
  }
  if (/quảng cáo.*(phần trăm|%)|chiếm/.test(q)) {
    return per + `Chi phí quảng cáo ${vnd(t.ads)}, chiếm ${pc(t.ads / (t.rev || 1))} doanh thu.`;
  }
  if (/dự báo/.test(q)) {
    const days = getDays();
    const m = days.filter(d => d.getMonth() === 10);
    const r = m.reduce(
      (x, d) =>
        x +
        aggregate(isoDate(d), isoDate(d)).rev,
      0
    );
    const avg = r / m.length;
    return `Tháng 11 đã có ${m.length} ngày, doanh thu ${vnd(r)}, trung bình ${vnd(avg)}/ngày.\nNếu giữ mức trung bình, cuối tháng khoảng ${vnd(avg * 30)} (ước tính tuyến tính đơn giản, chưa tính mùa vụ hay khuyến mãi).`;
  }
  if (/đề xuất|tập trung|nên/.test(q)) {
    const l = [...prodStats(a, b)]
      .map(p => ({ ...p, m: p.pf / (p.rev || 1) }))
      .sort((x, y) => y.m - x.m)
      .slice(0, 3);
    return (
      "Ứng viên chạy quảng cáo (biên lợi nhuận cao, tỷ lệ hoàn thấp):\n" +
      l.map(p => `• ${p.name}: biên ${pc(p.m)}, hoàn ${pc(p.rr)}`).join("\n") +
      "\nĐây là gợi ý từ dữ liệu mô phỏng, chưa phải kết luận kinh doanh."
    );
  }
  return "Mình chưa hiểu câu hỏi này trong bản demo. Hãy thử một trong các câu hỏi gợi ý bên trên.";
}

export function todayReview() {
  const days = getDays();
  const td = isoDate(days[29]);
  const yd = isoDate(days[28]);
  const T = aggregate(td, td);
  const Y = aggregate(yd, yd);
  const B = aggregate(isoDate(days[22]), yd);
  const base = B.rev / 7;
  const rvT = T.ad.reduce((x, y) => x + y.rv, 0);
  const roas = rvT / (T.ads || 1);
  const dY = chg(T.rev, Y.rev);
  const dB = chg(T.rev, base);
  const vd =
    dB >= 0.05
      ? "tốt, cao hơn mức trung bình 7 ngày trước"
      : dB <= -0.1
        ? "thấp hơn mức trung bình 7 ngày trước"
        : "ổn định so với 7 ngày trước";

  const ps = prodStats(isoDate(days[0]), td);
  const pr = p => {
    const a = aggregate(td, td, p);
    return a.ad.reduce((x, y) => x + y.rv, 0) / (a.ads || 1);
  };
  const rS = pr("Shopee");
  const rT = pr("TikTok Shop");
  const S = [];
  if (roas < 3 || T.ads / (T.rev || 1) > 0.25) {
    S.push(
      `Quảng cáo đang kém hiệu quả (ROAS ${roas.toFixed(2).replace(".", ",")}). Giảm ngân sách ở ${rS < rT ? "Shopee Ads" : "TikTok Ads"} (ROAS ${Math.min(rS, rT).toFixed(2).replace(".", ",")}) và dồn sang ${rS < rT ? "TikTok" : "Shopee"} (${Math.max(rS, rT).toFixed(2).replace(".", ",")}).`
    );
  }
  if (dB < -0.05) {
    S.push(`Doanh thu thấp hơn mức trung bình, thử voucher hoặc flash sale ngắn cho sản phẩm biên cao để kéo đơn.`);
  }
  const bm = [...ps]
    .filter(p => p.rev > 0)
    .map(p => ({ ...p, m: p.pf / p.rev }))
    .sort((x, y) => y.m - x.m)[0];
  if (bm) {
    S.push(
      `Đẩy quảng cáo cho "${bm.name}": biên lợi nhuận ${pc(bm.m)} (30 ngày), tỷ lệ hoàn ${pc(bm.rr)}.`
    );
  }
  const hr = [...ps].sort((x, y) => y.rr - x.rr)[0];
  if (hr && hr.rr > 0.07) {
    S.push(`"${hr.name}" có tỷ lệ hoàn ${pc(hr.rr)}: kiểm tra mô tả, kích cỡ, chất lượng đóng gói.`);
  }
  const dc = [...ps].filter(p => p.tr < -0.1).sort((x, y) => x.tr - y.tr)[0];
  if (dc) {
    S.push(
      `"${dc.name}" giảm ${pc(-dc.tr)} số đơn so với 15 ngày trước: xem lại giá, ảnh chính và đối thủ.`
    );
  }
  S.push(
    "Chuẩn bị sớm cho 12.12: chốt tồn kho và ngân sách quảng cáo (gợi ý chung, chưa dựa trên dữ liệu tồn kho)."
  );

  return {
    head: `Hôm nay doanh thu ${vnd(T.rev)} (${sg(dY)} so với hôm qua). Mình thấy ngày này ${vd}.`,
    html: `<h4>Đánh giá (${td}, dữ liệu mô phỏng)</h4>
      <ul>
        <li>Doanh thu ${vnd(T.rev)}, ${T.L.length} đơn: ${sg(dY)} so với hôm qua, ${sg(dB)} so với trung bình 7 ngày trước (${vnd(base)}/ngày).</li>
        <li>Lợi nhuận tạm tính ${vnd(T.profit)}, biên ${pc(T.profit / (T.rev || 1))}.</li>
        <li>Quảng cáo ${vnd(T.ads)} (${pc(T.ads / (T.rev || 1))} doanh thu), ROAS ${roas.toFixed(2).replace(".", ",")}.</li>
      </ul>
      <p class="mut" style="margin:0 0 6px">Đơn hôm nay chưa chốt trạng thái nên hoàn/hủy có thể thay đổi.</p>
      <h4>Giải pháp gợi ý</h4>
      <ul>${S.slice(0, 4).map(x => `<li>${esc(x)}</li>`).join("")}</ul>`
  };
}

function drawChat() {
  const el = document.getElementById("bchat");
  if (!el) return;
  el.innerHTML = chat.map(m => `<div class="m ${m[0]}">${esc(m[1])}</div>`).join("");
  el.scrollTop = 1e9;
}

export function openBot(keep) {
  const bub = document.getElementById("bub");
  const bpanel = document.getElementById("bpanel");
  const brev = document.getElementById("brev");
  if (bub) bub.hidden = true;
  if (keep !== true && bpanel && !bpanel.hidden) {
    bpanel.hidden = true;
    return;
  }
  if (brev) brev.innerHTML = todayReview().html;
  if (bpanel) bpanel.hidden = false;
  drawChat();
}

export function showBub() {
  if (window._bubShown) return;
  window._bubShown = true;
  const bub = document.getElementById("bub");
  if (bub) {
    bub.textContent = todayReview().head + " Bấm vào mình để xem giải pháp.";
    bub.hidden = false;
  }
}

export async function ask(q) {
  q = (q || "").trim();
  if (!q || busy) return;
  openBot(true);
  chat.push(["u", q]);

  if (!sample) {
    chat.push(["", answer(q)]);
    drawChat();
    return;
  }

  chat.push(["", "Đang suy nghĩ..."]);
  busy = true;
  drawChat();

  const upd = x => {
    chat[chat.length - 1][1] = x;
    const last = document.getElementById("bchat")?.lastElementChild;
    if (last) last.textContent = x;
    const el = document.getElementById("bchat");
    if (el) el.scrollTop = 1e9;
  };

  try {
    // Simplified: no tool calling in this modular version for brevity
    // Falls back to rule-based if complex path fails
    const r = await sample(
      chat.slice(0, -1).map(m => ({
        role: m[0] === "u" ? "user" : "assistant",
        content: m[1]
      })),
      { cache: false, modelTier: "complex" }
    );
    upd(r.text || answer(q));
  } catch (e) {
    upd(
      e?.code === "not_granted"
        ? "Bạn chưa cho phép mình gọi Claude. Hãy bấm Gửi lại và chọn cho phép."
        : e?.code === "rate_limited"
          ? "Đang bị giới hạn lượt gọi, hãy thử lại sau ít phút."
          : answer(q)
    );
  }
  busy = false;
}

export function clearChat() {
  chat = [];
  drawChat();
}
