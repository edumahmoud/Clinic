"use client";

import { useSession } from "@/components/session";
import { Shell } from "@/components/shell";
import { ForbiddenScreen } from "@/components/forbidden";

export default function PlatformLayout({ children }: { children: React.ReactNode }) {
  const { profile, mounted } = useSession();

  if (mounted && profile && !profile.platform) {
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
