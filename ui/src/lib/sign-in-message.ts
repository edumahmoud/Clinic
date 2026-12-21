/**
 * Why a sign-in was refused, in the words the person at the door can act on.
 *
 * One place, because two doors now open on the same session: the deployment's own and a
 * centre's own at `/c/{code}`. A refusal explained one way at one door and another way at
 * the other is two products.
 */
export function signInFailure(reason: string | undefined): string {
  switch (reason) {
    case "account_not_found":
      return "لا يوجد حساب بهذا البريد الإلكتروني.";
    case "bad_password":
      return "كلمة المرور غير صحيحة.";
    case "credentials":
      return "البريد أو كلمة المرور غير صحيحة.";
    case "throttled":
      return "محاولات كثيرة. انتظر قليلًا ثم حاول مرة أخرى.";
    case "inactive":
      return "هذا الحساب غير نشط.";
    case "patient_app_only":
      return "حساب المريض يُفتح من تطبيق ClinicFlow فقط، لا من الويب.";
    default:
      return "تعذّر الوصول إلى الخادم. حاول مرة أخرى.";
  }
}
