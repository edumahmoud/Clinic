import test from "node:test";
import assert from "node:assert/strict";

import { formatMoney, priceLabel, setActiveCurrency, symbolFor } from "../src/lib/currency.js";

/**
 * The centre's money is said in the centre's currency.
 *
 * A centre that bills in riyals must read riyals: the symbol comes from the currency the
 * API returned with the amount, or from the centre's own setting, never from a glyph the
 * interface assumed.
 */

test("a non-EGP centre formats with its own symbol", () => {
  assert.equal(formatMoney(123456, "SAR"), "1,234.56 ر.س");
  assert.equal(formatMoney(500000, "AED"), "5,000 د.إ");
  assert.equal(formatMoney(999, "USD"), "9.99 $");
});

test("an Egyptian centre keeps the pound", () => {
  assert.equal(formatMoney(500000, "EGP"), "5,000 ج.م");
  assert.equal(formatMoney(0, "EGP"), "0 ج.م");
});

test("a currency with no symbol prints its code, never another country's glyph", () => {
  assert.equal(symbolFor("XYZ"), "XYZ");
  assert.equal(formatMoney(1000, "XYZ"), "10 XYZ");
});

test("the centre's setting is what an amount without a code is said in", () => {
  setActiveCurrency("sar");
  assert.equal(formatMoney(250000), "2,500 ر.س");

  setActiveCurrency("EGP");
  assert.equal(formatMoney(250000), "2,500 ج.م");
});

test("with no currency known at all the number stands alone", () => {
  setActiveCurrency("");
  assert.equal(formatMoney(150000), "1,500");
  assert.equal(symbolFor(""), "");
});

test("an undetermined price is not a zero", () => {
  // Null is "nobody has decided yet"; zero is "this visit is free". Never the same text.
  assert.equal(priceLabel(null, "EGP"), "يُحدد لاحقاً");
  assert.equal(priceLabel(undefined, "EGP"), "يُحدد لاحقاً");
  assert.equal(priceLabel(0, "EGP"), "0 ج.م");
  assert.equal(priceLabel(45000, "EGP"), "450 ج.م");
  assert.notEqual(priceLabel(null, "EGP"), priceLabel(0, "EGP"));
});
