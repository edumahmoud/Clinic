/**
 * The appointment, as the patient reads it on WhatsApp.
 *
 * This is the message the owner approved, line for line: his words, his order, his
 * dayparts. The desk sends it by hand from his own WhatsApp, so this text is the one a
 * patient actually receives - it is not a draft to be improved on.
 *
 * It is built here rather than in the screen so a test can hold it to the approved text.
 * Every value arrives as a finished string: there is no translator template, so a patient
 * can never be shown a literal `{name}` or `:name`.
 */

/** Egypt's own numerals, the ones the message is written in. */
const AR_DIGITS = ["٠", "١", "٢", "٣", "٤", "٥", "٦", "٧", "٨", "٩"];

/**
 * A number written the way the message writes numbers: Arabic-Indic digits, no grouping.
 * The phone number is the one exception and keeps Western digits, as a number to dial.
 */
export function arabicDigits(value) {
  return String(value).replace(/\d/g, (one) => AR_DIGITS[Number(one)]);
}

/**
 * A stored number as it is printed in a sentence: local, Western digits, no spaces.
 * `+20842610100` reads `0842610100`, and a mobile reads `01012345678`.
 */
export function phoneToken(raw) {
  const digits = String(raw ?? "").replace(/[^\d+]/g, "");

  if (digits === "") return "";

  const national = digits.startsWith("+20")
    ? digits.slice(3)
    : digits.startsWith("20") && digits.length > 10
      ? digits.slice(2)
      : digits;

  return national.startsWith("0") ? national : `0${national}`;
}

/**
 * Morning or evening, and nothing finer.
 *
 * The owner's answer: two words only, cut at noon. Before twelve is صباحاً, from twelve is
 * مساءً. If he ever wants a different cut, it is this one comparison.
 */
export function daypart(hour24) {
  const hour = ((hour24 % 24) + 24) % 24;

  return hour < 12 ? "صباحاً" : "مساءً";
}

/**
 * The visit's clock, said in the message's own words.
 *
 * `time12` is the console's one formatter for a visit's time, and this reads it rather than
 * formatting again: the digits stay exactly as the day list prints them, «:00» is dropped
 * because «٩ صباحاً» is how a person says nine, and the marker becomes the word - so the
 * message and the list can never disagree about the same visit.
 *
 * @param {string} twelve e.g. «٩:٠٠ ص» or «١٢:٣٠ م»
 * @returns {{clock: string, part: string}}
 */
export function clockWords(twelve) {
  const said = String(twelve ?? "").trim();
  const marker = /\s*([صم])\s*$/.exec(said)?.[1];
  // The console prints tabular numerals in Latin digits; the message is written in the
  // numerals the rest of it uses, so the digits are translated here and nowhere else.
  const digits = arabicDigits(said.replace(/\s*[صم]\s*$/, "").replace(/:00$/, ""));

  return { clock: digits, part: marker === "م" ? "مساءً" : marker === "ص" ? "صباحاً" : "" };
}

/** The first name, because the message greets a person and not a file. */
export function firstName(fullName) {
  const name = String(fullName ?? "").trim();

  return name === "" ? "" : name.split(/\s+/)[0];
}

/**
 * @param {{
 *   patientName: string,
 *   centreName: string,
 *   day: string,
 *   clock: string,
 *   part: string,
 *   doctorName: string,
 *   serviceName: string,
 *   branchName: string,
 *   priceMinor: number | null,
 *   currencyWord: string,
 *   reference: string,
 *   branchPhone: string,
 * }} visit
 * @returns {string} the message, in the owner's own words
 */
export function confirmationMessage({
  patientName,
  centreName,
  day,
  clock,
  part,
  doctorName,
  serviceName,
  branchName,
  priceMinor,
  currencyWord = "جنيه",
  reference,
  branchPhone,
}) {
  const phone = phoneToken(branchPhone);
  const price = priceMinor === null || priceMinor === undefined ? "" : arabicDigits(Math.round(priceMinor / 100));
  const doctor = String(doctorName ?? "").trim();
  const service = String(serviceName ?? "").trim();
  const who = [doctor, service].filter((one) => one !== "").join(" · ");

  const lines = [
    `أهلاً ${firstName(patientName)}،`,
    `موعدك في ${centreName} اتأكد.`,
    "",
    `${day} — الساعة ${clock}${part === "" ? "" : ` ${part}`}`,
    who,
    // The branch's own name may already say «فرع»: the line says it once.
    branchName === "" ? "" : /^فرع/.test(branchName) ? branchName : `فرع ${branchName}`,
    "",
    `سعر الخدمة: ${price} ${currencyWord}`,
    `رقم الحجز: ${reference}`,
    phone === "" ? "" : `للاستفسار: ${phone}`,
    "",
    "وياريت تكون عندنا قبل الموعد من ١٥ لـ ٣٠ دقيقة.",
  ];

  return lines.filter((line, at) => !(line === "" && lines[at - 1] === "")).join("\n");
}
