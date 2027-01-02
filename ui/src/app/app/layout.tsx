"use client";

import { usePathname, useRouter } from "next/navigation";
import { useEffect } from "react";
import { Shell } from "@/components/shell";
import { ForbiddenScreen } from "@/components/forbidden";
import { useSession } from "@/components/session";
import { canScreen, homeFor, landingFor, ROLE_LABEL, type ScreenKey } from "@/lib/permissions";
import { installRequestTimeout } from "@/lib/net";
import type { RoleProfile } from "@/lib/types";

const ROUTES: Record<string, ScreenKey> = {
  "/app": "dashboard",
  "/app/book": "book",
  "/app/calls": "calls",
  "/app/desk": "desk",
  "/app/appointments": "appointments",
  "/app/appointments/waiting": "waiting",
  "/app/patients": "patients",
  "/app/records": "records",
  "/app/doctors": "doctors",
  "/app/schedule": "schedule",
  "/app/services": "services",
  "/app/finance": "finance",
  "/app/reports": "reports",
  "/app/team": "team",
  "/app/settings": "settings",
  "/app/notifications": "notifications",
  "/app/account": "account",
};

export default function AppLayout({ children }: { children: React.ReactNode }) {
  // Every request this console makes gets a deadline: a call the server never answers
  // fails and shows its error instead of leaving a button disabled for ever.
  useEffect(() => {
    installRequestTimeout();
  }, []);

  const pathname = usePathname();
  const router = useRouter();
  const { profile, mounted, signedIn, memberships, pending, answered } = useSession();

  // No session, no dashboard: the API would refuse every call the screens make, so the
  // person is sent to the door instead of being shown a shell full of refusals.
  useEffect(() => {
    if (!mounted) return;

    if (!signedIn) {
      router.replace("/");

      return;
    }

    // A staff account with no centre has one step left, and it is not this screen. A member
    // the centre has hired but not activated is not that account: their membership exists
    // and says so, and the shell answers them with a screen of their own. And nothing is
    // decided before the answer is in.
    if (answered && !pending && memberships.length === 0) router.replace("/start");
  }, [mounted, signedIn, answered, pending, memberships.length, router]);

  // The root is a role's own front door, not a dashboard every role must be able to read:
  // the phone line works the calls page, so `/app` sends it there rather than refusing it.
  useEffect(() => {
    if (!mounted || !profile) return;
    if (pathname === "/app" && !canScreen(profile, "dashboard")) router.replace(landingFor(profile));
  }, [mounted, profile, pathname, router]);

  const key = ROUTES[pathname];
  const allowed = !key || !profile ? true : canScreen(profile, key);

  if (mounted && profile && profile.patient && pathname.startsWith("/app")) {
    return (
      <Shell>
        <ForbiddenScreen
          title="هذا الدور لا يعمل داخل مركز طبي"
          body={`${ROLE_LABEL[profile.id]} يملك نطاقًا مختلفًا عن شاشات المركز.`}
          href="/"
          linkLabel={profile.patient ? "فتح بوابة المريض" : "رجوع"}
        />
      </Shell>
    );
  }

  if (mounted && profile && !allowed) {
    // Back goes to the screen this member works from, resolved from the same grants that
    // choose their landing - never a hard-coded home they may not have. A member whose
    // grants open nothing gets no button, because there is nowhere honest to send them.
    const home = homeFor(profile);

    return (
      <Shell>
        <ForbiddenScreen
          title="لا تملك صلاحية فتح هذه الشاشة"
          body={
            home === null
              ? `شاشة «${labelFor(key, profile)}» تحتاج صلاحية إضافية، وصلاحياتك الحالية لا تفتح أي شاشة. اطلب من مدير المركز مراجعة صلاحياتك.`
              : `شاشة «${labelFor(key, profile)}» تحتاج صلاحية إضافية. دورك الحالي: ${profile.title === "" ? ROLE_LABEL[profile.id] : profile.title}.`
          }
          {...(home === null ? {} : { href: home, linkLabel: "العودة" })}
        />
      </Shell>
    );
  }

  return <Shell>{children}</Shell>;
}

function labelFor(key?: ScreenKey, profile?: RoleProfile | null): string {
  const labels: Record<ScreenKey, string> = {
    dashboard: "الرئيسية",
    book: "حجز موعد",
    calls: "تأكيد الحجز",
    desk: "مكتب الاستقبال",
    appointments: "المواعيد المؤكدة",
    waiting: "في الانتظار",
    archive: "أرشيف المواعيد",
    patients: "المرضى",
    records: "السجلات الطبية",
    doctors: "الأطباء",
    schedule: "الجدول الأسبوعي",
    services: "الخدمات والأسعار",
    specialties: "التخصصات",
    branches: "الفروع",
    finance: "المالية والتحصيل",
    reports: "التقارير",
    audit: "سجل النشاط",
    team: "فريق العمل",
    settings: "إعدادات المركز",
    notifications: "الإشعارات",
    account: "حسابي",
  };
  if (!key) return "الشاشة";

  // The worklist is one screen with one name: it holds the calls still owed, whoever is
  // reading it. The old split - «مكالمات الكول سنتر» for the caller and «الزيارات
  // المؤكدة» for the desk - named the screen after its result, which is what the owner
  // caught: the label said confirmed while the work was unconfirmed.

  return labels[key];
}
