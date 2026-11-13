/**
 * Cấu hình phí sàn & giá vốn – lưu localStorage
 */
const STORAGE_KEY = "aem_config_v1";

const DEFAULT_FEE = {
  "Shopee": 0.12,
  "TikTok Shop": 0.09
};

const DEFAULT_PRODUCTS = [
  { sku: "SKU-001", name: "Áo thun cotton basic", price: 159000, cost: 62000 },
  { sku: "SKU-002", name: "Quần jeans slim", price: 329000, cost: 140000 },
  { sku: "SKU-003", name: "Túi tote canvas", price: 129000, cost: 41000 },
  { sku: "SKU-004", name: "Giày sneaker trắng", price: 459000, cost: 210000 },
  { sku: "SKU-005", name: "Nón lưỡi trai", price: 99000, cost: 28000 },
  { sku: "SKU-006", name: "Áo khoác gió", price: 389000, cost: 170000 },
  { sku: "SKU-007", name: "Balo laptop 15 inch", price: 429000, cost: 190000 },
  { sku: "SKU-008", name: "Tất cổ cao (set 5)", price: 79000, cost: 22000 },
  { sku: "SKU-009", name: "Ví da mini", price: 219000, cost: 85000 },
  { sku: "SKU-010", name: "Kính mát unisex", price: 149000, cost: 45000 }
];

function loadConfig() {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return { fee: { ...DEFAULT_FEE }, products: DEFAULT_PRODUCTS.map(p => ({ ...p })) };
    const parsed = JSON.parse(raw);
    return {
      fee: { ...DEFAULT_FEE, ...(parsed.fee || {}) },
      products: Array.isArray(parsed.products) && parsed.products.length
        ? parsed.products
        : DEFAULT_PRODUCTS.map(p => ({ ...p }))
    };
  } catch {
    return { fee: { ...DEFAULT_FEE }, products: DEFAULT_PRODUCTS.map(p => ({ ...p })) };
  }
}

function saveConfig(cfg) {
  localStorage.setItem(STORAGE_KEY, JSON.stringify(cfg));
}

function resetConfig() {
  localStorage.removeItem(STORAGE_KEY);
  return loadConfig();
}

// Runtime config (mutable)
let config = loadConfig();

export function getFee() {
  return config.fee;
}

export function getFeeRate(platform) {
  return config.fee[platform] ?? 0.1;
}

export function getProducts() {
  return config.products;
}

export function getProductBySku(sku) {
  return config.products.find(p => p.sku === sku);
}

export function updateFee(platform, rate) {
  const r = Math.max(0, Math.min(1, Number(rate) || 0));
  config.fee[platform] = r;
  saveConfig(config);
  return config.fee;
}

export function updateProductCost(sku, cost) {
  const p = config.products.find(x => x.sku === sku);
  if (p) {
    p.cost = Math.max(0, Math.round(Number(cost) || 0));
    saveConfig(config);
  }
  return p;
}

export function updateProductPrice(sku, price) {
  const p = config.products.find(x => x.sku === sku);
  if (p) {
    p.price = Math.max(0, Math.round(Number(price) || 0));
    saveConfig(config);
  }
  return p;
}

export function resetToDefault() {
  config = resetConfig();
  return config;
}

export function getConfigSnapshot() {
  return JSON.parse(JSON.stringify(config));
}
