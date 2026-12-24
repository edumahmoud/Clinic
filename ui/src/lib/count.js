/**
 * A count with its noun, in the agreement Arabic actually uses.
 *
 * Zero takes the plural after «لا», one the singular, two the dual without a digit,
 * three to ten the plural, eleven to ninety-nine the singular in the accusative
 * («70 موعدًا», not «70 مواعيد»), and a hundred and over the bare singular again.
 * «11 خدمة واحدة» is not a count, it is a typo a reader notices before the number.
 *
 * @param {number} value
 * @param {{ one: string, two: string, few: string, many: string, plain: string }} forms
 * @returns {string}
 */
export function counted(value, forms) {
  if (value === 0) return `لا ${forms.few}`;
  if (value === 1) return forms.one;
  if (value === 2) return forms.two;
  if (value >= 3 && value <= 10) return `${value} ${forms.few}`;
  if (value <= 99) return `${value} ${forms.many}`;

  return `${value} ${forms.plain}`;
}

/** The nouns the console counts, with every form Arabic asks for. */
export const DOCTOR_COUNT = { one: "طبيب واحد", two: "طبيبان", few: "أطباء", many: "طبيبًا", plain: "طبيب" };
export const APPOINTMENT_COUNT = { one: "موعد واحد", two: "موعدان", few: "مواعيد", many: "موعدًا", plain: "موعد" };
export const PATIENT_COUNT = { one: "مريض واحد", two: "مريضان", few: "مرضى", many: "مريضًا", plain: "مريض" };
export const VISIT_COUNT = { one: "زيارة واحدة", two: "زيارتان", few: "زيارات", many: "زيارة", plain: "زيارة" };
export const SERVICE_COUNT = { one: "خدمة واحدة", two: "خدمتان", few: "خدمات", many: "خدمة", plain: "خدمة" };
export const MEMBER_COUNT = { one: "عضو واحد", two: "عضوان", few: "أعضاء", many: "عضوًا", plain: "عضو" };
export const SPECIALTY_COUNT = { one: "تخصص واحد", two: "تخصصان", few: "تخصصات", many: "تخصصًا", plain: "تخصص" };
export const NOTICE_COUNT = { one: "إشعار واحد", two: "إشعاران", few: "إشعارات", many: "إشعارًا", plain: "إشعار" };
export const CAPABILITY_COUNT = { one: "صلاحية واحدة", two: "صلاحيتان", few: "صلاحيات", many: "صلاحية", plain: "صلاحية" };
export const BRANCH_COUNT = { one: "فرع واحد", two: "فرعان", few: "فروع", many: "فرعًا", plain: "فرع" };
