import type { Metadata } from "next";


import { pageMetadata } from "@/lib/metadata";
import { Badge, Card, type Tone } from "@/components/ui";
import { translator, type Locale, type MessageKey, type Translate } from "@/lib/i18n";
import { readPrefs } from "@/lib/prefs";
import { readMemberships, readSession } from "@/lib/session";

export const generateMetadata = () => pageMetadata("workspace.title");

const statusTone: Record<string, Tone> = {
  active: "ok",
  pending: "warn",
  suspended: "danger",
  inactive: "neutral",
  revoked: "neutral",
};

function roleLabel(t: Translate, role: string): string {
  return t(`roles.${role}` as MessageKey);
}

function capabilityLabel(t: Translate, capability: string): string {
  return t(`capabilities.${capability}` as MessageKey);
}

export default async function WorkspacePage() {
  const session = await readSession();

  if (session.kind !== "ready") {
    return null;
  }

  const memberships = await readMemberships(session.token);
  const { locale } = await readPrefs();
  const t = translator(locale as Locale);

  return (
    <div className="flex flex-col gap-5">
      <header className="flex flex-col gap-1">
        <h1 className="text-2xl font-semibold tracking-tight">{t("workspace.title")}</h1>
        <p className="text-sm text-ink-soft">{t("workspace.hint")}</p>
      </header>

      {memberships.length === 0 ? (
        <Card className="p-8 text-center">
          <p className="mx-auto max-w-md text-sm leading-relaxed text-ink-soft">{t("workspace.empty")}</p>
        </Card>
      ) : (
        <div className="grid gap-4 lg:grid-cols-2">
          {memberships.map((membership) => {
            const active = membership.membership_status === "active";

            return (
              <Card key={`${membership.membership_id}-${membership.branch_id ?? "all"}`} className="p-5">
                <div className="flex items-start gap-3">
                  <span
                    className="grid size-10 shrink-0 place-items-center rounded-field bg-brand-tint font-bold text-brand"
                    aria-hidden="true"
                  >
                    {membership.provider_name.slice(0, 1)}
                  </span>

                  <div className="min-w-0 flex-1">
                    <h2 className="truncate text-lg font-semibold">{membership.provider_name}</h2>
                    <p className="text-sm text-ink-soft">
                      {membership.branch_name ?? t("workspace.allBranches")}
                    </p>
                  </div>

                  <Badge tone={statusTone[membership.membership_status] ?? "neutral"}>
                    {t(`statuses.${membership.membership_status}` as MessageKey)}
                  </Badge>
                </div>

                {active ? (
                  <div className="mt-3 flex flex-wrap gap-1.5">
                    {membership.roles.map((role) => (
                      <span
                        key={`role-${role}`}
                        className="rounded-full bg-brand-tint px-2.5 py-1 text-xs font-semibold text-brand"
                      >
                        {roleLabel(t, role)}
                      </span>
                    ))}
                    {membership.capabilities.map((capability) => (
                      <span
                        key={`capability-${capability}`}
                        className="rounded-full bg-line-soft px-2.5 py-1 text-xs font-semibold text-ink-soft"
                      >
                        {capabilityLabel(t, capability)}
                      </span>
                    ))}
                  </div>
                ) : (
                  <p className="mt-3 text-sm text-ink-muted">{t("workspace.noAccess")}</p>
                )}

                {membership.provider_status !== "active" ? (
                  <p className="mt-3">
                    <Badge tone="warn">{t(`statuses.${membership.provider_status}` as MessageKey)}</Badge>
                  </p>
                ) : null}
              </Card>
            );
          })}
        </div>
      )}
    </div>
  );
}
