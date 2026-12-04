import Alpine from "alpinejs";
import { onCLS, onINP, onLCP } from "web-vitals";

window.Alpine = Alpine;

/**
 * Local-date helpers.
 *
 * `new Date().toISOString()` and `new Date('YYYY-MM-DD')` are UTC-based. With a
 * worldwide audience that is wrong twice over:
 *
 *   - "today" defaults show yesterday for the first hours of the day in
 *     Asia/Australia and tomorrow for the last hours of the day in the
 *     Americas;
 *   - a date picked in a `<input type="date">` is parsed as UTC midnight, so
 *     every derived date (due dates, next period, age) lands one day early
 *     for every user west of UTC.
 *
 * These helpers keep date-only values as local calendar dates, and convert a
 * wall-clock time in an explicit IANA zone to a real instant for the timezone
 * converter.
 */
window.T4SDate = (() => {
  const pad = (value) => String(value).padStart(2, "0");
  const format = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

  const today = () => format(new Date());

  const parseDate = (iso) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(iso || "").trim());
    if (!match) return null;
    const date = new Date(Number(match[1]), Number(match[2]) - 1, Number(match[3]));
    return Number.isNaN(date.getTime()) ? null : date;
  };

  const addDays = (iso, days) => {
    const date = parseDate(iso);
    if (!date) return "";
    date.setDate(date.getDate() + (Number(days) || 0));
    return format(date);
  };

  /**
   * Whole calendar days between two dates, immune to daylight-saving shifts.
   * Subtracting local midnights and dividing by 24h loses an hour twice a year,
   * which used to knock a day off "weeks pregnant" and "days remaining".
   */
  const daysBetween = (from, to) => {
    const start = from instanceof Date ? from : parseDate(from);
    const end = to instanceof Date ? to : parseDate(to);
    if (!start || !end) return 0;
    const a = Date.UTC(start.getFullYear(), start.getMonth(), start.getDate());
    const b = Date.UTC(end.getFullYear(), end.getMonth(), end.getDate());
    return Math.round((b - a) / 86400000);
  };

  const nowInput = () => {
    const now = new Date();
    return `${format(now)}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
  };

  /** Current wall-clock time in `timeZone`, as a `datetime-local` value. */
  const nowInZone = (timeZone) => {
    try {
      const parts = new Intl.DateTimeFormat("en-US", {
        timeZone,
        hour12: false,
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
      })
        .formatToParts(new Date())
        .reduce((acc, part) => {
          if (part.type !== "literal") acc[part.type] = part.value;
          return acc;
        }, {});
      return `${parts.year}-${parts.month}-${parts.day}T${String(Number(parts.hour) % 24).padStart(2, "0")}:${parts.minute}`;
    } catch (error) {
      return nowInput();
    }
  };

  /**
   * Turn a `datetime-local` string that is meant to be read in `timeZone` into
   * the matching UTC instant. Parsing it with `new Date(value)` would silently
   * use the browser's zone instead, which is the bug this replaces.
   */
  const zonedToInstant = (localDateTime, timeZone) => {
    const value = String(localDateTime || "").trim();
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(value)) return null;

    const guess = new Date(`${value.length === 16 ? value : value.slice(0, 16)}:00Z`);
    if (Number.isNaN(guess.getTime())) return null;

    try {
      const parts = new Intl.DateTimeFormat("en-US", {
        timeZone,
        hour12: false,
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
        hour: "2-digit",
        minute: "2-digit",
        second: "2-digit",
      })
        .formatToParts(guess)
        .reduce((acc, part) => {
          if (part.type !== "literal") acc[part.type] = part.value;
          return acc;
        }, {});

      const asZoned = Date.UTC(
        Number(parts.year),
        Number(parts.month) - 1,
        Number(parts.day),
        Number(parts.hour) % 24,
        Number(parts.minute),
        Number(parts.second),
      );

      return new Date(guess.getTime() - (asZoned - guess.getTime()));
    } catch (error) {
      return guess;
    }
  };

  return { pad, format, today, parseDate, addDays, daysBetween, nowInput, nowInZone, zonedToInstant };
})();

// Dynamic code-split loaders for tool-specific libraries
window.loadQRCode = () => import("qrcode").then((m) => { window.QRCode = m.default || m; return window.QRCode; });
window.loadJsBarcode = () => import("jsbarcode").then((m) => { window.JsBarcode = m.default || m; return window.JsBarcode; });
window.loadPdfLib = () => import("pdf-lib").then((m) => { window.PDFLib = m.default || m; return window.PDFLib; });
window.loadPdfJs = async () => {
  if (window.pdfjsLib) return window.pdfjsLib;
  const [pdfjsLib, workerMod] = await Promise.all([
    import("pdfjs-dist/build/pdf.mjs"),
    import("pdfjs-dist/build/pdf.worker.min.mjs?url"),
  ]);
  pdfjsLib.GlobalWorkerOptions.workerSrc = workerMod.default;
  window.pdfjsLib = pdfjsLib;
  return pdfjsLib;
};
window.loadJsQR = () => import("jsqr").then((m) => { window.jsQR = m.default || m; return window.jsQR; });
window.loadFflate = () => import("fflate").then((m) => { window.fflate = m.default || m; return window.fflate; });
window.downloadCsvBlob = (csvContent, filename) => {
  const blob = new Blob(["\uFEFF" + csvContent], { type: "text/csv;charset=utf-8;" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
};

// Theme manager
Alpine.data("themeManager", () => ({
  theme: localStorage.getItem("theme") || (window.matchMedia("(prefers-color-scheme: dark)").matches ? "wise-dark" : "wise-light"),
  init() {
    this.applyTheme(this.theme);
  },
  toggle() {
    this.theme = this.theme === "wise-dark" ? "wise-light" : "wise-dark";
    localStorage.setItem("theme", this.theme);
    this.applyTheme(this.theme);
  },
  applyTheme(theme) {
    document.documentElement.setAttribute("data-theme", theme);
  },
}));

// Safe clipboard writer with non-HTTPS / legacy browser textarea fallback
window.copyTextSafe = async (text) => {
  const value = String(text ?? "");
  if (navigator.clipboard && window.isSecureContext) {
    try {
      await navigator.clipboard.writeText(value);
      return true;
    } catch {
      // Fall through to execCommand fallback
    }
  }
  const ta = document.createElement("textarea");
  ta.value = value;
  ta.setAttribute("readonly", "");
  ta.style.position = "fixed";
  ta.style.opacity = "0";
  ta.style.pointerEvents = "none";
  document.body.appendChild(ta);
  ta.select();
  let ok = false;
  try {
    ok = document.execCommand("copy");
  } finally {
    document.body.removeChild(ta);
  }
  return ok;
};

// Global tool copy-to-clipboard handler
Alpine.data("clipboard", () => ({
  copied: false,
  async copy(text) {
    await window.copyTextSafe(text);
    this.copied = true;
    setTimeout(() => {
      this.copied = false;
    }, 2000);
  },
}));

// Cookie consent banner (Consent Mode v2 signals)
const CONSENT_STORAGE_KEY = "t4s-consent";

Alpine.data("consentBanner", () => ({
  visible: false,
  init() {
    let stored = null;
    try {
      stored = JSON.parse(localStorage.getItem(CONSENT_STORAGE_KEY) || "null");
    } catch {
      stored = null;
    }
    if (stored) {
      this.apply(stored);
    } else {
      this.visible = true;
    }
  },
  accept() {
    this.save({
      ad_storage: "granted",
      ad_user_data: "granted",
      ad_personalization: "granted",
      analytics_storage: "granted",
    });
  },
  reject() {
    this.save({
      ad_storage: "denied",
      ad_user_data: "denied",
      ad_personalization: "denied",
      analytics_storage: "denied",
    });
  },
  save(consent) {
    try {
      localStorage.setItem(CONSENT_STORAGE_KEY, JSON.stringify(consent));
    } catch {
      // Ignore storage failures (private mode / disabled storage).
    }
    this.apply(consent);
    this.visible = false;
  },
  apply(consent) {
    if (typeof window.gtag === "function") {
      window.gtag("consent", "update", consent);
    }
  },
}));

/**
 * htmx — server-driven partial updates.
 *
 * Loaded lazily: the library is a separate chunk that is only fetched when a
 * page actually contains `hx-*` attributes. The 137 client-side tools keep
 * their current payload, and htmx pages still work without JavaScript because
 * the underlying forms are ordinary POSTs.
 */
if (document.querySelector("[hx-post],[hx-get],[hx-put],[hx-delete]")) {
  import("htmx.org").then(({ default: htmx }) => {
    htmx.config.selfRequestsOnly = true;
    htmx.config.includeIndicatorStyles = false;
    htmx.config.allowScriptTags = false;
    htmx.config.historyCacheSize = 0;
    window.htmx = htmx;
    // The ESM build does not self-initialise when it is imported after the
    // document has loaded, so bind the attributes explicitly.
    htmx.process(document.body);
  });
}

/**
 * Core Web Vitals field data.
 *
 * Reported to GA4 only when the visitor granted analytics consent, so no
 * measurement hits are sent under the denied-by-default Consent Mode state.
 * Values are sent as a single `web_vitals` event per metric (LCP, INP, CLS)
 * after the metric is finalized, which keeps the main thread free.
 */
const analyticsConsentGranted = () => {
  try {
    const consent = JSON.parse(localStorage.getItem(CONSENT_STORAGE_KEY) || "null");
    return Boolean(consent && consent.analytics_storage === "granted");
  } catch {
    return false;
  }
};

const reportWebVital = (metric) => {
  if (typeof window.gtag !== "function" || !analyticsConsentGranted()) {
    return;
  }

  window.gtag("event", "web_vitals", {
    event_category: "Web Vitals",
    event_label: metric.id,
    // GA4 custom metrics must be integers; CLS is a small fraction, so it is
    // scaled by 1000 (a CLS of 0.1 is reported as 100).
    value: Math.round(metric.name === "CLS" ? metric.value * 1000 : metric.value),
    metric_name: metric.name,
    metric_value: metric.value,
    metric_delta: metric.delta,
    metric_rating: metric.rating,
    non_interaction: true,
  });
};

onLCP(reportWebVital);
onINP(reportWebVital);
onCLS(reportWebVital);

Alpine.start();
