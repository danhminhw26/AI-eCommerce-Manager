/**
 * Các trang giao diện
 */
import {
  aggregate,
  dayRows,
  getOrders,
  getStatusList,
  getDays,
  getToday,
  isoDate,
  clearCache,
  rebuildOrderCosts
} from "./data.js";
import {
  getFee,
  getProducts,
  updateFee,
  updateProductCost,
  updateProductPrice,
  resetToDefault,
  getFeeRate
} from "./config.js";
import { vnd, num, pc, kpi, tbl, plc, csv, esc } from "./utils.js";

let orderFilter = { q: "", pl: "", st: "" };
let dailyFilter = "";
let alertThresholds = { drop: 30, ret: 8, roas: 3, ads: 25 };

function currentRange(rngEl) {
  const days = getDays();
  const today = getToday();
  const todayIso = isoDate(today);
  const v = rngEl.value;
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

function chart(from, to) {
  const rows = dayRows(from, to);
  const days = [...new Set(rows.map(r => r.d))];
  const mx = Math.max(
    1,
    ...days.map(d => rows.filter(r => r.d === d).reduce((t, r) => t + r.rev, 0))
  );
  const W = 600,
    H = 210,
    bw = W / days.length;
  let g = "";
  days.forEach((d, i) => {
    let y = H - 20;
    ["Shopee", "TikTok Shop"].forEach(p => {
      const r = rows.find(x => x.d === d && x.p === p) || { rev: 0 };
      const h = (r.rev / mx) * (H - 40);
      y -= h;
      g += `<rect x="${i * bw + bw * 0.12}" y="${y}" width="${bw * 0.76}" height="${h}" fill="${
        p === "Shopee" ? "var(--shopee)" : "var(--tt)"
      }"><title>${d} · ${p}: ${vnd(r.rev)}</title></rect>`;
    });
    if (days.length <= 15 || i % 5 === 0) {
      g += `<text x="${i * bw + bw / 2}" y="${H - 6}" text-anchor="middle">${d.slice(8)}/${d.slice(
        5,
        7
      )}</text>`;
    }
  });
  return `<svg viewBox="0 0 ${W} ${H}" width="100%" role="img" aria-label="Doanh thu theo ngày">${g}</svg>
    <div class="leg"><i style="background:var(--shopee)"></i>Shopee<i style="background:var(--tt)"></i>TikTok Shop</div>`;
}

function prodStats(from, to) {
  const t = aggregate(from, to);
  const tot = t.rev || 1;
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
    const feeAvg = rev * 0.105; // ước lượng cho biên SKU
    const d1 = L.filter(o => o.date <= mid).length;
    const d2 = L.filter(o => o.date > mid).length;
    return {
      ...p,
      rev,
      q,
      cost,
      pf: rev - ref - cost - feeAvg,
      rr: os.length ? os.filter(o => o.st === "Hoàn hàng").length / os.length : 0,
      share: rev / tot,
      tr: d1 ? (d2 - d1) / d1 : 0
    };
  });
}

// ---- Pages ----
export const pages = {
  dashboard(rngEl) {
    const [a, b] = currentRange(rngEl);
    const t = aggregate(a, b);
    const sp = aggregate(a, b, "Shopee");
    const tk = aggregate(a, b, "TikTok Shop");
    return `
      <div class="grid">
        ${kpi("Tổng doanh thu", vnd(t.rev))}
        ${kpi("Tổng đơn hàng", num(t.L.length))}
        ${kpi("Sản phẩm bán ra", num(t.qty))}
        ${kpi("Doanh thu Shopee", vnd(sp.rev))}
        ${kpi("Doanh thu TikTok Shop", vnd(tk.rev))}
        ${kpi("Chi phí quảng cáo", vnd(t.ads))}
        ${kpi("Phí sàn", vnd(t.fee))}
        ${kpi("Giá vốn", vnd(t.cost))}
        ${kpi("Lợi nhuận tạm tính", vnd(t.profit), t.profit >= 0 ? "pos" : "neg")}
        ${kpi("Tỷ lệ hoàn hàng", pc(t.ret), t.ret > 0.08 ? "neg" : "")}
        ${kpi("Tỷ lệ hủy đơn", pc(t.canc), t.canc > 0.1 ? "neg" : "")}
      </div>
      <div class="row">
        <div class="card"><h3>Doanh thu theo ngày và theo sàn</h3>${chart(a, b)}</div>
        <div class="card">
          <h3>So sánh hai sàn</h3>
          ${tbl(
            ["", "Shopee", "TikTok"],
            [
              ["Đơn", sp.L.length, tk.L.length],
              ["Doanh thu", vnd(sp.rev), vnd(tk.rev)],
              ["Lợi nhuận", vnd(sp.profit), vnd(tk.profit)],
              ["Tỷ lệ hoàn", pc(sp.ret), pc(tk.ret)]
            ]
          )}
          <p class="mut">Lợi nhuận tạm tính = doanh thu − hoàn tiền − phí sàn − quảng cáo − giá vốn. Phí sàn lấy từ cấu hình.</p>
        </div>
      </div>`;
  },

  orders(rngEl) {
    const [a, b] = currentRange(rngEl);
    const { os } = aggregate(a, b);
    const f = os
      .filter(
        o =>
          (!orderFilter.pl || o.pl === orderFilter.pl) &&
          (!orderFilter.st || o.st === orderFilter.st) &&
          (!orderFilter.q ||
            (o.id + o.name + o.sku).toLowerCase().includes(orderFilter.q.toLowerCase()))
      )
      .sort((x, y) => y.date.localeCompare(x.date));
    window._of = f;
    const ST = getStatusList();
    return `
      <div class="card">
        <div class="bar">
          <input id="oq" placeholder="Tìm mã đơn, SKU, tên" value="${esc(orderFilter.q)}"
            oninput="window.__setOrderQ(this.value)">
          <select onchange="window.__setOrderPl(this.value)">
            <option value="">Mọi sàn</option>
            <option ${orderFilter.pl === "Shopee" ? "selected" : ""}>Shopee</option>
            <option ${orderFilter.pl === "TikTok Shop" ? "selected" : ""}>TikTok Shop</option>
          </select>
          <select onchange="window.__setOrderSt(this.value)">
            <option value="">Mọi trạng thái</option>
            ${ST.map(x => `<option ${orderFilter.st === x[0] ? "selected" : ""}>${x[0]}</option>`).join("")}
          </select>
          <button class="pri" onclick="window.__exportOrders()">Xuất CSV</button>
          <span class="mut">${f.length} đơn</span>
        </div>
        ${tbl(
          ["Mã đơn", "Sàn", "Ngày", "Trạng thái", "SKU", "Sản phẩm", "SL", "Giá bán", "Giảm giá", "Ship", "Tổng", "Hoàn"],
          f.slice(0, 60).map(o => [
            o.id,
            plc(o.pl),
            o.date,
            `<span class="tag">${o.st}</span>`,
            o.sku,
            o.name,
            o.q,
            num(o.price),
            num(o.dc),
            num(o.sh),
            num(o.tot),
            o.ref ? `<span class="neg">${num(o.ref)}</span>` : "–"
          ]),
          [6, 7, 8, 9, 10, 11]
        )}
        ${f.length > 60 ? '<p class="mut">Hiển thị 60 đơn đầu; dùng bộ lọc hoặc xuất CSV để xem đủ.</p>' : ""}
      </div>`;
  },

  products(rngEl) {
    const [a, b] = currentRange(rngEl);
    const ps = prodStats(a, b);
    const top = (key, title, fn) =>
      `<div class="card"><h3>${title}</h3>${tbl(
        ["#", "Sản phẩm", "Giá trị"],
        [...ps]
          .sort((x, y) => y[key] - x[key])
          .slice(0, 10)
          .map((p, i) => [i + 1, p.name, fn(p)]),
        [2]
      )}</div>`;

    return `
      <div class="card">
        <h3>Hiệu quả theo SKU</h3>
        <p class="mut">Giá vốn lấy từ cấu hình. Lợi nhuận SKU đã trừ phí sàn ước theo 10,5%. Xu hướng so sánh nửa sau với nửa đầu khoảng đang chọn.</p>
        ${tbl(
          ["SKU", "Sản phẩm", "SL bán", "Doanh thu", "Giá vốn", "Lợi nhuận", "Tỷ lệ hoàn", "Tỷ trọng", "Xu hướng"],
          ps.map(p => [
            p.sku,
            p.name,
            p.q,
            vnd(p.rev),
            vnd(p.cost),
            vnd(p.pf),
            pc(p.rr),
            pc(p.share),
            `<span class="${p.tr < 0 ? "neg" : "pos"}">${p.tr > 0 ? "+" : ""}${pc(p.tr)}</span>`
          ]),
          [2, 3, 4, 5, 6, 7, 8]
        )}
      </div>
      <div class="row">
        ${top("rev", "Top 10 doanh thu", p => vnd(p.rev))}
        ${top("q", "Top 10 bán chạy", p => p.q)}
      </div>
      <div class="row">
        ${top("pf", "Top 10 lợi nhuận", p => vnd(p.pf))}
        ${top("rr", "Tỷ lệ hoàn cao nhất", p => pc(p.rr))}
      </div>`;
  },

  ads(rngEl) {
    const [a, b] = currentRange(rngEl);
    const { ad } = aggregate(a, b);
    const by = filterFn => {
      const a2 = ad.filter(filterFn);
      const sp = a2.reduce((t, x) => t + x.sp, 0);
      const im = a2.reduce((t, x) => t + x.im, 0);
      const ck = a2.reduce((t, x) => t + x.ck, 0);
      const rv = a2.reduce((t, x) => t + x.rv, 0);
      const od = a2.reduce((t, x) => t + x.ord, 0);
      return [
        vnd(sp),
        num(im),
        num(ck),
        pc(ck / (im || 1)),
        vnd(sp / (ck || 1)),
        vnd((sp / (im || 1)) * 1000),
        od,
        vnd(rv),
        (rv / (sp || 1)).toFixed(2).replace(".", ",")
      ];
    };
    const H = ["", "Chi phí", "Hiển thị", "Nhấp", "CTR", "CPC", "CPM", "Đơn quy gán", "Doanh thu QC", "ROAS"];
    return `
      <div class="card">
        <h3>Theo nền tảng</h3>
        ${tbl(
          H,
          [
            ["Shopee Ads", ...by(x => x.pl === "Shopee")],
            ["TikTok Ads", ...by(x => x.pl !== "Shopee")],
            ["Tổng", ...by(() => true)]
          ],
          [1, 2, 3, 4, 5, 6, 7, 8, 9]
        )}
      </div>
      <div class="card">
        <h3>Theo ngày</h3>
        ${tbl(
          ["Ngày", "Sàn", "Chi phí", "Hiển thị", "Nhấp", "Doanh thu QC", "ROAS"],
          [...ad]
            .reverse()
            .slice(0, 30)
            .map(x => [
              x.date,
              plc(x.pl),
              vnd(x.sp),
              num(x.im),
              num(x.ck),
              vnd(x.rv),
              (x.rv / x.sp).toFixed(2).replace(".", ",")
            ]),
          [2, 3, 4, 5, 6]
        )}
      </div>
      <div class="card">
        <h3>Nhập dữ liệu quảng cáo từ CSV/Excel</h3>
        <p class="mut">Dùng khi sàn chưa cấp quyền API. Bản demo chỉ đọc tên tệp.</p>
        <input type="file" accept=".csv,.xlsx" onchange="this.nextElementSibling.textContent=this.files[0]?'Đã chọn '+this.files[0].name+' (chưa xử lý trong bản demo)':''">
        <p class="mut"></p>
      </div>`;
  },

  finance(rngEl) {
    const [a, b] = currentRange(rngEl);
    const t = aggregate(a, b);
    const sp = aggregate(a, b, "Shopee");
    const tk = aggregate(a, b, "TikTok Shop");
    const R = a2 => [
      vnd(a2.rev),
      vnd(a2.ref),
      vnd(a2.rev - a2.ref),
      vnd(a2.fee),
      vnd(a2.ads),
      vnd(a2.cost),
      vnd(a2.rev - a2.ref - a2.fee),
      vnd(a2.profit)
    ];
    const fee = getFee();
    return `
      <div class="card">
        <h3>Đối soát theo sàn</h3>
        ${tbl(
          ["Khoản mục", "Shopee", "TikTok Shop", "Tổng"],
          [
            "Doanh thu bán hàng",
            "Hoàn tiền",
            "Doanh thu sau hoàn",
            "Phí sàn (hoa hồng, giao dịch, dịch vụ)",
            "Chi phí quảng cáo",
            "Giá vốn",
            "Tiền thực nhận (trước QC, giá vốn)",
            "Lợi nhuận tạm tính"
          ].map((l, i) => [l, R(sp)[i], R(tk)[i], R(t)[i]]),
          [1, 2, 3]
        )}
        <p class="mut">Phí sàn hiện tại: Shopee ${(fee["Shopee"] * 100).toFixed(1)}%, TikTok Shop ${(fee["TikTok Shop"] * 100).toFixed(1)}%. Có thể chỉnh ở trang Cấu hình.</p>
      </div>
      <div class="card">
        <h3>Giá vốn theo SKU (có thể chỉnh ở Cấu hình)</h3>
        ${tbl(
          ["SKU", "Sản phẩm", "Giá bán", "Giá vốn", "Biên gộp"],
          getProducts().map(p => [
            p.sku,
            p.name,
            vnd(p.price),
            vnd(p.cost),
            pc(1 - p.cost / p.price)
          ]),
          [2, 3, 4]
        )}
      </div>`;
  },

  daily(rngEl) {
    const [a, b] = currentRange(rngEl);
    const f = dailyFilter;
    const r = dayRows(a, b, f || undefined).reverse();
    window._dr = r;
    return `
      <div class="card">
        <div class="bar">
          <select onchange="window.__setDailyFilter(this.value)">
            <option value="">Tổng hợp hai sàn</option>
            <option ${f === "Shopee" ? "selected" : ""}>Shopee</option>
            <option ${f === "TikTok Shop" ? "selected" : ""}>TikTok Shop</option>
          </select>
          <button class="pri" onclick="window.__exportDaily()">Xuất CSV</button>
        </div>
        ${tbl(
          ["Ngày", "Sàn", "Đơn", "SP bán", "Doanh thu", "Hoàn tiền", "Phí sàn", "Quảng cáo", "Giá vốn", "Lợi nhuận"],
          r.map(x => [
            x.d,
            plc(x.p),
            x.ord,
            x.q,
            num(x.rev),
            num(x.ref),
            num(x.fee),
            num(x.ad),
            num(x.cost),
            `<span class="${x.pf < 0 ? "neg" : "pos"}">${num(x.pf)}</span>`
          ]),
          [2, 3, 4, 5, 6, 7, 8, 9]
        )}
      </div>`;
  },

  alerts(rngEl) {
    const [a, b] = currentRange(rngEl);
    // Simple 3-day drop check using dayRows
    const days = getDays();
    const recent = dayRows(isoDate(days[27]), isoDate(days[29]));
    const prev = dayRows(isoDate(days[24]), isoDate(days[26]));
    const a3 = recent.reduce((t, r) => t + r.rev, 0);
    const b3 = prev.reduce((t, r) => t + r.rev, 0);
    const t = aggregate(a, b);
    const roas = t.ad.reduce((x, y) => x + y.rv, 0) / (t.ads || 1);
    const drop = b3 ? ((b3 - a3) / b3) * 100 : 0;
    const AL = [];
    if (drop > alertThresholds.drop) {
      AL.push([
        "",
        "Doanh thu giảm mạnh",
        `3 ngày gần nhất giảm ${drop.toFixed(0)}% so với 3 ngày trước đó (một phần do đơn gần đây chưa chốt).`
      ]);
    }
    if (t.ret * 100 > alertThresholds.ret) {
      AL.push(["", "Tỷ lệ hoàn tăng", `Tỷ lệ hoàn ${pc(t.ret)}, vượt ngưỡng ${alertThresholds.ret}%.`]);
    }
    if (roas < alertThresholds.roas) {
      AL.push(["w", "ROAS thấp", `ROAS ${roas.toFixed(2)} thấp hơn ngưỡng ${alertThresholds.roas}.`]);
    }
    if ((t.ads / (t.rev || 1)) * 100 > alertThresholds.ads) {
      AL.push([
        "w",
        "Chi phí quảng cáo cao",
        `QC chiếm ${pc(t.ads / (t.rev || 1))} doanh thu.`
      ]);
    }
    AL.push(
      ["w", "Token sắp hết hạn (mô phỏng)", "Token Shopee còn 3 ngày. Trong bản thật hệ thống sẽ tự làm mới hoặc nhắc bạn."],
      ["", "Đồng bộ thất bại (mô phỏng)", "TikTok Shop: lần đồng bộ đơn hàng lúc 03:00 gặp lỗi rate limit, đã tự thử lại."]
    );

    const inp = (k, l) =>
      `<label>${l} <input type="number" style="width:70px" value="${alertThresholds[k]}"
        onchange="window.__setThreshold('${k}', this.value)"></label>`;

    return `
      <div class="card">
        <h3>Ngưỡng cảnh báo</h3>
        <div class="bar">
          ${inp("drop", "Doanh thu giảm (%)")}
          ${inp("ret", "Tỷ lệ hoàn (%)")}
          ${inp("roas", "ROAS tối thiểu")}
          ${inp("ads", "QC tối đa (% DT)")}
        </div>
      </div>
      <div class="card">
        <h3>Cảnh báo hiện tại</h3>
        ${AL.map(x => `<div class="al ${x[0]}"><b>${x[1]}</b><br>${x[2]}</div>`).join("")}
      </div>`;
  },

  settings() {
    const fee = getFee();
    const products = getProducts();
    return `
      <div class="card">
        <h3>Phí sàn (%)</h3>
        <p class="mut">Tỷ lệ phí dùng để tính lợi nhuận tạm tính. Thay đổi sẽ áp dụng ngay cho mọi báo cáo.</p>
        <div class="cfg-grid">
          <label>Shopee (%)
            <input type="number" step="0.1" min="0" max="100" id="fee-shopee"
              value="${(fee["Shopee"] * 100).toFixed(1)}">
          </label>
          <label>TikTok Shop (%)
            <input type="number" step="0.1" min="0" max="100" id="fee-tiktok"
              value="${(fee["TikTok Shop"] * 100).toFixed(1)}">
          </label>
        </div>
        <div class="bar" style="margin-top:12px">
          <button class="pri" onclick="window.__saveFees()">Lưu phí sàn</button>
        </div>
      </div>

      <div class="card">
        <h3>Giá vốn & giá bán theo SKU</h3>
        <p class="mut">Chỉnh giá vốn thực tế. Sau khi lưu, lợi nhuận và báo cáo sẽ được tính lại.</p>
        ${tbl(
          ["SKU", "Sản phẩm", "Giá bán (₫)", "Giá vốn (₫)", "Biên gộp"],
          products.map(p => [
            p.sku,
            p.name,
            `<input type="number" style="width:110px" id="price-${p.sku}" value="${p.price}">`,
            `<input type="number" style="width:110px" id="cost-${p.sku}" value="${p.cost}">`,
            pc(1 - p.cost / p.price)
          ]),
          [2, 3, 4]
        )}
        <div class="bar" style="margin-top:12px">
          <button class="pri" onclick="window.__saveProducts()">Lưu giá vốn / giá bán</button>
          <button class="danger" onclick="window.__resetConfig()">Khôi phục mặc định</button>
        </div>
      </div>

      <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(260px,1fr))">
        ${["Shopee Open Platform", "TikTok Shop Open API"]
          .map(
            n => `
          <div class="card">
            <h3>${n}</h3>
            <p><span class="tag neg">CHƯA KẾT NỐI</span></p>
            <p class="mut">Cần Partner ID/Key (Shopee) hoặc App Key/Secret (TikTok Shop), cấp quyền qua OAuth. Khóa bí mật chỉ nằm ở backend.</p>
            <button onclick="alert('Bản demo chưa kết nối API.')">Kết nối gian hàng</button>
          </div>`
          )
          .join("")}
        <div class="card">
          <h3>Quảng cáo (TikTok Marketing API, Shopee Ads)</h3>
          <p><span class="tag neg">CHƯA KẾT NỐI</span></p>
          <p class="mut">Cấp quyền riêng. Trong lúc chờ, dùng nhập CSV/Excel ở trang Quảng cáo.</p>
        </div>
      </div>

      <div class="card">
        <h3>Cài đặt hệ thống</h3>
        <div class="bar">
          <label>Giao diện
            <select onchange="document.documentElement.dataset.theme=this.value">
              <option value="light">Sáng</option>
              <option value="dark">Tối</option>
            </select>
          </label>
          <span class="mut">Múi giờ Asia/Ho_Chi_Minh · Tiền tệ VND · Ngôn ngữ Tiếng Việt</span>
        </div>
      </div>`;
  }
};

// Expose filter setters for inline handlers
export function bindPageHelpers(renderFn) {
  window.__setOrderQ = q => {
    orderFilter.q = q;
    renderFn("orders");
  };
  window.__setOrderPl = v => {
    orderFilter.pl = v;
    renderFn("orders");
  };
  window.__setOrderSt = v => {
    orderFilter.st = v;
    renderFn("orders");
  };
  window.__exportOrders = () => {
    const f = window._of || [];
    csv(
      "don-hang-demo.csv",
      ["Mã đơn", "Sàn", "Ngày", "Trạng thái", "SKU", "Sản phẩm", "SL", "Giá", "Giảm giá", "Phí ship", "Tổng", "Hoàn tiền"],
      f.map(o => [o.id, o.pl, o.date, o.st, o.sku, o.name, o.q, o.price, o.dc, o.sh, o.tot, o.ref])
    );
  };
  window.__setDailyFilter = v => {
    dailyFilter = v;
    renderFn("daily");
  };
  window.__exportDaily = () => {
    const r = window._dr || [];
    csv(
      "bao-cao-ngay-demo.csv",
      ["Ngày", "Sàn", "Đơn", "SP bán", "Doanh thu", "Hoàn", "Phí sàn", "Quảng cáo", "Giá vốn", "Lợi nhuận"],
      r.map(x => [x.d, x.p, x.ord, x.q, Math.round(x.rev), Math.round(x.ref), Math.round(x.fee), Math.round(x.ad), Math.round(x.cost), Math.round(x.pf)])
    );
  };
  window.__setThreshold = (k, v) => {
    alertThresholds[k] = +v;
    renderFn("alerts");
  };
  window.__saveFees = () => {
    const s = parseFloat(document.getElementById("fee-shopee").value) / 100;
    const t = parseFloat(document.getElementById("fee-tiktok").value) / 100;
    updateFee("Shopee", s);
    updateFee("TikTok Shop", t);
    clearCache();
    alert("Đã lưu phí sàn.");
    renderFn("settings");
  };
  window.__saveProducts = () => {
    getProducts().forEach(p => {
      const priceEl = document.getElementById("price-" + p.sku);
      const costEl = document.getElementById("cost-" + p.sku);
      if (priceEl) updateProductPrice(p.sku, priceEl.value);
      if (costEl) updateProductCost(p.sku, costEl.value);
    });
    rebuildOrderCosts();
    clearCache();
    alert("Đã lưu giá vốn / giá bán.");
    renderFn("settings");
  };
  window.__resetConfig = () => {
    if (confirm("Khôi phục phí sàn và giá vốn về mặc định?")) {
      resetToDefault();
      rebuildOrderCosts();
      clearCache();
      renderFn("settings");
    }
  };
}
