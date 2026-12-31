/**
 * What a member is called on screen.
 *
 * The post is the job the API hired them into, and it is the only thing that says it: the
 * role is a permission shape, and the desk and the phone line are two posts under one role
 * (`booking_employee`). A header that prints the role prints «موظف استقبال» for a person
 * hired for the phones - which is the same fault reported twice, so it lives here now,
 * where a test can hold it.
 */

export const POST_LABEL = {
  supervisor: "مدير المركز",
  reception: "استقبال",
  call_center: "كول سنتر",
  doctor: "طبيب",
  accountant: "محاسب",
  branch_manager: "مدير الفرع",
};

/**
 * The post's own word when the API sends one it knows, the role's word otherwise.
 * `roleLabel` is passed in so this file owns no copy of the role map.
 */
export function memberLabel(post, roleLabel) {
  const fromPost = post === null || post === undefined ? undefined : POST_LABEL[post];

  return fromPost ?? roleLabel ?? "موظف";
}
