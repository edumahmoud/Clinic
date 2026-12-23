"use client";

import { useSession } from "@/components/session";
import { Shell } from "@/components/shell";
import { ForbiddenScreen } from "@/components/forbidden";

/**
 * The console belongs to the account, not to a centre.
 *
 * `platform_admin` is a grant on the account, and the API answers it on `/auth/me`. The
 * gate used to read the shape of the chosen role instead, which only says "platform" when
 * the account belongs to no centre at all - so the person who administers the platform
 * and also runs a centre was refused the console they had every right to open, while the
 * API behind it answered them.
 */
export default function PlatformLayout({ children }: { children: React.ReactNode }) {
  const { account, mounted } = useSession();

  if (mounted && !account.platform) {
    return (
      <Shell>
        <ForbiddenScreen
          title="مساحة إدارة المنصة"
          body="هذه الشاشات لصلاحية platform_admin على مستوى الحساب — لا تُفتح بعضوية مركز."
          href="/app"
          linkLabel="العودة إلى المركز"
        />
      </Shell>
    );
  }

  return <Shell>{children}</Shell>;
}
