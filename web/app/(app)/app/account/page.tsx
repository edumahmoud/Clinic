import { AccountSettings } from "@/components/account-settings";
import { Badge, Card } from "@/components/ui";
import { translator, type MessageKey } from "@/lib/i18n";
import { pageMetadata } from "@/lib/metadata";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("account.title");

export default async function AccountPage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const prefs = await readPrefs();
  const memberships = await readMemberships(session.token);
  const t = translator(prefs.locale);

  const active = memberships.filter((membership) => membership.membership_status === "active");
  const roles = Array.from(new Set(active.flatMap((membership) => membership.roles)));

  const roleLabel = (role: string): string => {
    const key = `roles.${role}` as MessageKey;
    const label = t(key);

    return label === key ? role : label;
  };

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("account.title")}</h1>
        <p className="text-sm text-ink-soft">{t("account.hint")}</p>
      </header>

      <Card className="flex flex-col gap-3 p-5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <span className="text-sm text-ink-muted">{t("account.name")}</span>
          <strong className="text-sm">{session.user.name}</strong>
        </div>
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line-soft pt-3">
          <span className="text-sm text-ink-muted">{t("account.email")}</span>
          <span className="text-sm">{session.user.email ?? "—"}</span>
        </div>
        {roles.length > 0 ? (
          <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line-soft pt-3">
            <span className="text-sm text-ink-muted">{t("workspace.roles")}</span>
            <span className="flex flex-wrap gap-1.5">
              {roles.map((role) => (
                <Badge key={role} tone="neutral">
                  {roleLabel(role)}
                </Badge>
              ))}
            </span>
          </div>
        ) : null}
      </Card>

      <AccountSettings prefs={prefs} />
    </div>
  );
}
