/**
 * What the worklist says.
 *
 * It is one screen with one job now: the calls still owed, whoever is reading it. The old
 * split - the phone line's words for the caller and the desk's for the reader - named the
 * screen after its result and told the desk it had calls to make. The owner settled it:
 * «تأكيد الحجز» holds what still needs the call, and «المواعيد المؤكدة» holds what the
 * calls produced.
 */

const COPY = {
  nav: "تأكيد الحجز",
  eyebrow: "الحجز والمواعيد",
  title: "تأكيد الحجز",
  subtitle: "كل حجز ما زال ينتظر مكالمة التأكيد، أيًّا كان يومه، الأقدم أولًا. القائمة تفرغ كلما تمت المكالمات.",
  hint:
    "استلام المكالمة يضع اسمك على الحجز ويبقيه في القائمة، فلا يتصل به زميل مرة ثانية. " +
    "التأكيد ينقل الحجز إلى «المواعيد المؤكدة». «لم يرد» يلغي الحجز ويرجّع الوقت للمنصة، " +
    "ويفضل في الأرشيف كملغي بسبب عدم الرد.",
};

/** The screen's own words. One version: the work is the same for everyone who works it. */
export const callsCopy = (_reception) => COPY;
