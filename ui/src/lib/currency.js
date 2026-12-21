/**
 * The centre's money, said the way the centre's own currency says it.
 *
 * A centre that bills in riyals must never read a pound sign because the deployment was
 * built in Cairo. The symbol comes from the centre's currency setting (providers
 * .default_currency), read from the API; a code with no symbol known here is printed as
 * the code itself, never as a different currency's glyph.
 */

const SYMBOLS = {
  EGP: "ج.م",
  SAR: "ر.س",
  AED: "د.إ",
  QAR: "ر.ق",
  KWD: "د.ك",
  BHD: "د.ب",
  OMR: "ر.ع",
  JOD: "د.أ",
  MAD: "د.م",
  TND: "د.ت",
  DZD: "د.ج",
  LYD: "د.ل",
  IQD: "د.ع",
  SDG: "ج.س",
  USD: "$",
  EUR: "€",
  GBP: "£",
  TRY: "₺",
};

/** The centre's currency, once the shell has read it from the API. */
let active = "";

/** @param {unknown} code */
export function setActiveCurrency(code) {
  active = typeof code === "string" ? code.trim().toUpperCase() : "";
}

/** @returns {string} */
export function activeCurrency() {
  return active;
}

/**
 * @param {unknown} code
 * @returns {string} the symbol for a known currency, else the code itself
 */
export function symbolFor(code) {
  const clean = typeof code === "string" ? code.trim().toUpperCase() : "";

  if (clean === "") return "";

  return Object.prototype.hasOwnProperty.call(SYMBOLS, clean) ? SYMBOLS[clean] : clean;
}

/**
 * @param {number} minor
 * @param {string} [code]
 * @returns {string}
 */
export function formatMoney(minor, code) {
  const currency = typeof code === "string" && code.trim() !== "" ? code : active;
  const value = Number(minor ?? 0) / 100;
  const formatted = new Intl.NumberFormat("ar-EG-u-nu-latn", {
    style: "decimal",
    maximumFractionDigits: value % 1 === 0 ? 0 : 2,
    minimumFractionDigits: 0,
  }).format(Number.isFinite(value) ? value : 0);
  const symbol = symbolFor(currency);

  return symbol === "" ? formatted : `${formatted} ${symbol}`;
}

/** What a price says when nobody has set one: never a number, never a zero. */
export const UNDETERMINED_PRICE = "يُحدد لاحقاً";

/**
 * A price as a person reads it, including the one that is not set yet.
 *
 * An undetermined price is null on the row, which is a different fact from zero: zero is
 * a visit that costs nothing, null is a visit whose price nobody has decided. The two are
 * never printed the same way.
 *
 * @param {number | null | undefined} minor the amount in minor units, or null
 * @param {string} [code] the currency the amount is in
 * @returns {string}
 */
export function priceLabel(minor, code) {
  if (minor === null || minor === undefined) return UNDETERMINED_PRICE;

  return formatMoney(minor, code);
}

export const CURRENCY_SYMBOLS = SYMBOLS;
