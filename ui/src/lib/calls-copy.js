/**
 * What the calls screen says, to whom.
 *
 * One screen, two jobs. The phone line works it - claims a call, decides it - and the
 * desk reads what those calls decided. A single heading told the desk it had calls to
 * make, which is not its work, so the words follow the capability that opened the
 * screen. Kept in plain JavaScript so a test can hold both versions to account.
 */

const WORKING = {
  nav: "مكالمات الكول سنتر",
  eyebrow: "الكول سنتر",
  title: "مكالمات الكول سنتر",
  subtitle: "حجوزات اليوم المختار من منتصف ليل الفرع: استلم المكالمة، ثم أكّد أو سجّل عدم التأكيد أو ألغِ.",
  hint:
    "التأكيد وعدم التأكيد يسجّلان نتيجة المكالمة فقط، والوقت يبقى محجوزًا. الإلغاء وحده يعيد الوقت للمنصة. " +
    "واستلام المكالمة يجعل المريض في قائمتك وحدك، ويمنع زميلًا من القرار عليه في اللحظة نفسها.",
};

const READING = {
  nav: "الزيارات المؤكدة",
  eyebrow: "الاستقبال",
  title: "الزيارات المؤكدة",
  subtitle: "زيارات يومك في فرعك بعد المكالمة: المؤكدة وغير المؤكدة، لتعرف من سيأتي ومن لم يؤكد. لا شيء هنا يحتاج إجراءً منك.",
  hint:
    "هذه القائمة للقراءة: الكول سنتر هو من يتصل ويؤكد أو يلغي، ونتيجة المكالمة تظهر هنا بمجرد أن يسجّلها. " +
    "الصفحة تُحدِّث نفسها كل ثلاث ثوانٍ، والزيارة لا تحتاج منك زرًّا.",
};

/** The screen's own words: the phone line's, or the desk's. */
export const callsCopy = (reception) => (reception ? READING : WORKING);
