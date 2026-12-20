import { redirect } from "next/navigation";

import { PlatformProviders } from "@/components/platform-providers";
import { loadProviders } from "@/lib/actions/platform";
import { translator } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("platform.title");

export default async function PlatformPage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const { locale } = await readPrefs();
  const t = translator(locale);

  // A platform grant is on the account, not on a clinic: no membership is consulted.
  if (session.user.platform_admin !== true) {
    redirect("/app");
  }

  const loaded = await loadProviders();

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("platform.title")}</h1>
        <p className="text-sm text-ink-soft">{t("platform.hint")}</p>
      </header>

      <PlatformProviders locale={locale} initial={loaded.providers} total={loaded.total} />
    </div>
  );
}
