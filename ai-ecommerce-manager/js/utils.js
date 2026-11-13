/**
 * Helpers định dạng & UI chung
 */

export const vnd = x => Math.round(x).toLocaleString("vi-VN") + " ₫";
export const num = x => Math.round(x).toLocaleString("vi-VN");
export const pc = x => (x * 100).toFixed(1).replace(".", ",") + "%";
export const sg = x => (x >= 0 ? "+" : "") + pc(x);
export const chg = (a, b) => (b ? (a - b) / b : 0);

export function esc(s) {
  return String(s).replace(/[&<>]/g, c => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;" }[c]));
}

export function kpi(label, value, cls = "") {
  return `<div class="kpi"><span>${label}</span><b class="${cls}">${value}</b></div>`;
}

export function tbl(headers, rows, numCols = []) {
  if (!rows.length) {
    return `<div class="empty">Chưa có dữ liệu trong khoảng thời gian này.</div>`;
  }
  return `<div class="tw"><table>
    <tr>${headers.map((h, i) => `<th class="${numCols.includes(i) ? "n" : ""}">${h}</th>`).join("")}</tr>
    ${rows
      .map(
        r =>
          `<tr>${r
            .map((c, i) => `<td class="${numCols.includes(i) ? "n" : ""}">${c}</td>`)
            .join("")}</tr>`
      )
      .join("")}
  </table></div>`;
}

export function plc(platform) {
  return `<span class="${platform === "Shopee" ? "sp" : "tk"}">${platform}</span>`;
}

export function csv(name, headers, rows) {
  const t =
    "\ufeff" +
    [headers, ...rows]
      .map(r => r.map(c => `"${String(c).replace(/"/g, '""')}"`).join(","))
      .join("\n");
  const a = document.createElement("a");
  a.href = URL.createObjectURL(new Blob([t], { type: "text/csv" }));
  a.download = name;
  a.click();
}

export function rangeFromSelect(selectEl, todayIso, days) {
  const v = selectEl.value;
  const e = todayIso;
  let a, b = e;
  if (v === "1") a = e;
  else if (v === "2") {
    a = b = isoFromDays(days, 28); // hôm qua
  } else if (v === "m") a = "2026-11-01";
  else if (v === "p") {
    a = "2026-10-14";
    b = "2026-10-31";
  } else {
    const d = new Date(days[29]);
    d.setDate(d.getDate() - (+v - 1));
    a = isoDate(d);
  }
  return [a, b];
}

function isoDate(d) {
  return (
    d.getFullYear() +
    "-" +
    String(d.getMonth() + 1).padStart(2, "0") +
    "-" +
    String(d.getDate()).padStart(2, "0")
  );
}

function isoFromDays(days, idx) {
  return isoDate(days[idx]);
}
