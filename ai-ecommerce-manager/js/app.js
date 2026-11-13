/**
 * Entry point – điều hướng, đăng nhập, render tối ưu
 */
import { pages, bindPageHelpers } from "./pages.js";
import { openBot, showBub, ask, clearChat } from "./bot.js";
import { clearCache } from "./data.js";

const PAGES = [
  ["dashboard", "Tổng quan"],
  ["orders", "Đơn hàng"],
  ["products", "Sản phẩm"],
  ["ads", "Quảng cáo"],
  ["finance", "Tài chính"],
  ["daily", "Báo cáo ngày"],
  ["alerts", "Cảnh báo"],
  ["settings", "Cấu hình"]
];

const nav = document.getElementById("nav");
const main = document.getElementById("main");
const ttl = document.getElementById("ttl");
const rng = document.getElementById("rng");
const login = document.getElementById("login");
const bot = document.getElementById("bot");

// Build nav
nav.insertAdjacentHTML(
  "beforeend",
  PAGES.map(p => `<a data-p="${p[0]}" href="#${p[0]}">${p[1]}</a>`).join("")
);

// ---- Auth ----
function authed() {
  try {
    if (sessionStorage.getItem("demo_auth") === "1") return true;
  } catch (_) {}
  return window._auth === true;
}

function gate() {
  const a = authed();
  login.style.display = a ? "none" : "flex";
  bot.style.display = a ? "block" : "none";
  if (a) showBub();
  else {
    document.getElementById("bpanel").hidden = true;
    document.getElementById("bub").hidden = true;
    window._bubShown = false;
  }
}

window.doLogin = function () {
  const lu = document.getElementById("lu");
  const lp = document.getElementById("lp");
  const lerr = document.getElementById("lerr");
  if (lu.value.trim() === "admin" && lp.value === "demo1234") {
    try {
      sessionStorage.setItem("demo_auth", "1");
    } catch (_) {}
    window._auth = true;
    lerr.textContent = "";
    lp.value = "";
    gate();
  } else {
    lerr.textContent = "Sai tên đăng nhập hoặc mật khẩu.";
  }
};

window.logout = function () {
  try {
    sessionStorage.removeItem("demo_auth");
  } catch (_) {}
  window._auth = false;
  clearChat();
  gate();
};

// ---- Optimized render ----
let lastPage = null;
let lastRange = null;
let renderScheduled = false;

function getPageId() {
  const p = location.hash.slice(1) || "dashboard";
  return pages[p] ? p : "dashboard";
}

function doRender(forcePage) {
  renderScheduled = false;
  const pg = forcePage || getPageId();
  const rangeVal = rng.value;

  // Skip full re-render if nothing changed (except forced)
  if (!forcePage && pg === lastPage && rangeVal === lastRange && pg !== "settings") {
    return;
  }
  lastPage = pg;
  lastRange = rangeVal;

  nav.classList.remove("open");
  document.querySelectorAll("nav a").forEach(a =>
    a.classList.toggle("on", a.dataset.p === pg)
  );
  ttl.textContent = PAGES.find(x => x[0] === pg)[1];
  rng.style.display = ["settings", "alerts"].includes(pg) ? "none" : "";

  try {
    // settings không phụ thuộc range
    main.innerHTML = pg === "settings" ? pages.settings() : pages[pg](rng);
  } catch (e) {
    console.error(e);
    main.innerHTML = '<div class="empty">Có lỗi khi hiển thị trang. Hãy tải lại.</div>';
  }
}

/** Public render – có thể ép trang */
export function render(forcePage) {
  if (forcePage) {
    lastPage = null; // force
    doRender(forcePage);
    return;
  }
  if (renderScheduled) return;
  renderScheduled = true;
  requestAnimationFrame(() => doRender());
}

// Bind helpers that need render
bindPageHelpers(render);

// Range change
rng.addEventListener("change", () => {
  clearCache();
  lastRange = null;
  render();
});

// Hash navigation
window.addEventListener("hashchange", () => render());

// Expose bot
window.openBot = openBot;
window.ask = ask;

// Init
render();
gate();
