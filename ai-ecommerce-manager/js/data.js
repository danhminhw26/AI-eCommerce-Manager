/**
 * Dữ liệu mô phỏng + bộ nhớ đệm aggregate
 */
import { getProducts, getFeeRate } from "./config.js";

const TODAY = new Date(2026, 10, 13); // 13/11/2026
const DAYS = [];
for (let i = 29; i >= 0; i--) {
  const d = new Date(TODAY);
  d.setDate(d.getDate() - i);
  DAYS.push(d);
}

const iso = d =>
  d.getFullYear() +
  "-" +
  String(d.getMonth() + 1).padStart(2, "0") +
  "-" +
  String(d.getDate()).padStart(2, "0");

// Seeded RNG
let seed = 20261113;
const rnd = () => (seed = (seed * 1664525 + 1013904223) % 4294967296) / 4294967296;
const ri = (a, b) => a + Math.floor(rnd() * (b - a + 1));

const ST = [
  ["Hoàn tất", 0.78],
  ["Đã hủy", 0.08],
  ["Hoàn hàng", 0.06],
  ["Đang giao", 0.08]
];

let ORDERS = [];
let ADS = [];
let dataReady = false;

function buildData() {
  if (dataReady) return;
  const products = getProducts();
  ORDERS = [];
  ADS = [];
  let n = 0;
  seed = 20261113; // reset seed for reproducibility

  DAYS.forEach((d, di) => {
    ["Shopee", "TikTok Shop"].forEach(pl => {
      const k = pl === "Shopee" ? 1 : 0.85;
      const boost = di >= 25 && pl === "TikTok Shop" ? 0.55 : 1;
      const cnt = Math.round(ri(7, 15) * k * boost * (di > 26 ? 1 : 1));

      for (let j = 0; j < cnt; j++) {
        const p = products[ri(0, products.length - 1)];
        const q = ri(1, 3);
        const dc = rnd() < 0.4 ? Math.round((p.price * q * 0.08) / 1000) * 1000 : 0;
        const sh = ri(0, 2) * 8000;
        let r = rnd(),
          st = di > 26 ? "Đang giao" : ST[0][0],
          a = 0;
        if (di <= 26) {
          for (const x of ST) {
            a += x[1];
            if (r <= a) {
              st = x[0];
              break;
            }
          }
        }
        const tot = p.price * q - dc + sh;
        ORDERS.push({
          id: (pl === "Shopee" ? "SP" : "TT") + (26110000 + ++n),
          pl,
          date: iso(d),
          st,
          sku: p.sku,
          name: p.name,
          q,
          price: p.price,
          dc,
          sh,
          tot,
          ref: st === "Hoàn hàng" ? tot - sh : 0,
          cost: p.cost * q
        });
      }

      const sp = ri(250, 520) * 1000 * k;
      const im = ri(9000, 20000);
      const ck = Math.round((im * ri(18, 40)) / 1000);
      const rv = (sp * (pl === "Shopee" ? ri(32, 55) : ri(25, 48))) / 10;
      ADS.push({
        date: iso(d),
        pl,
        sp,
        im,
        ck,
        ord: Math.round(rv / 230000),
        rv
      });
    });
  });
  dataReady = true;
}

/** Gọi khi giá vốn / giá bán thay đổi để cập nhật lại cost trên đơn */
export function rebuildOrderCosts() {
  const products = getProducts();
  const map = Object.fromEntries(products.map(p => [p.sku, p]));
  ORDERS.forEach(o => {
    const p = map[o.sku];
    if (p) {
      o.price = p.price;
      o.cost = p.cost * o.q;
      // giữ nguyên dc, sh, tot đã tạo (demo)
    }
  });
  clearCache();
}

export function getDays() {
  return DAYS;
}

export function getToday() {
  return TODAY;
}

export function isoDate(d) {
  return iso(d);
}

export function getOrders() {
  buildData();
  return ORDERS;
}

export function getAds() {
  buildData();
  return ADS;
}

export function getStatusList() {
  return ST;
}

// ---- Cache aggregate ----
const cache = new Map();

function cacheKey(from, to, platform) {
  return `${from}|${to}|${platform || "all"}`;
}

export function clearCache() {
  cache.clear();
}

export function live(o) {
  return o.st !== "Đã hủy";
}

/**
 * Aggregate theo khoảng ngày + sàn (có cache)
 */
export function aggregate(from, to, platform) {
  buildData();
  const key = cacheKey(from, to, platform);
  if (cache.has(key)) return cache.get(key);

  const os = ORDERS.filter(
    o => o.date >= from && o.date <= to && (!platform || o.pl === platform)
  );
  const ad = ADS.filter(
    x => x.date >= from && x.date <= to && (!platform || x.pl === platform)
  );
  const L = os.filter(live);
  const rev = L.reduce((t, o) => t + o.tot, 0);
  const ref = os.reduce((t, o) => t + o.ref, 0);

  // Phí sàn dùng cấu hình hiện tại
  const fee = L.reduce((t, o) => t + o.tot * getFeeRate(o.pl), 0);
  const cost = os
    .filter(o => live(o) && o.st !== "Hoàn hàng")
    .reduce((t, o) => t + o.cost, 0);
  const ads = ad.reduce((t, x) => t + x.sp, 0);

  const result = {
    os,
    L,
    ad,
    rev,
    ref,
    fee,
    cost,
    ads,
    qty: L.reduce((t, o) => t + o.q, 0),
    profit: rev - ref - fee - cost - ads,
    canc: os.filter(o => !live(o)).length / (os.length || 1),
    ret: os.filter(o => o.st === "Hoàn hàng").length / (os.length || 1)
  };
  cache.set(key, result);
  return result;
}

export function dayRows(from, to, platform) {
  buildData();
  const out = [];
  DAYS.map(iso)
    .filter(d => d >= from && d <= to)
    .forEach(d => {
      ["Shopee", "TikTok Shop"]
        .filter(p => !platform || p === platform)
        .forEach(p => {
          const os = ORDERS.filter(o => o.date === d && o.pl === p);
          const L = os.filter(live);
          const rev = L.reduce((t, o) => t + o.tot, 0);
          const ref = os.reduce((t, o) => t + o.ref, 0);
          const fee = rev * getFeeRate(p);
          const adRec = ADS.find(x => x.date === d && x.pl === p);
          const ad = adRec ? adRec.sp : 0;
          const cost = os
            .filter(o => live(o) && o.st !== "Hoàn hàng")
            .reduce((t, o) => t + o.cost, 0);
          out.push({
            d,
            p,
            ord: L.length,
            q: L.reduce((t, o) => t + o.q, 0),
            rev,
            ref,
            fee,
            ad,
            cost,
            pf: rev - ref - fee - ad - cost
          });
        });
    });
  return out;
}

export function dayAgg(offsetFromToday) {
  buildData();
  const d = iso(DAYS[29 - offsetFromToday]);
  const os = ORDERS.filter(o => o.date === d && live(o));
  return { d, rev: os.reduce((t, o) => t + o.tot, 0), n: os.length };
}
