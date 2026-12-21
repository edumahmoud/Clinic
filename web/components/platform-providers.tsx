"use client";

import { useState, useTransition } from "react";

import { loadProviders, setProviderStatus, type PlatformProvider } from "@/lib/actions/platform";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass } from "./ui";

const STATUSES = ["", "pending", "active", "suspended", "closed"] as const;

const TONE: Record<string, "neutral" | "ok" | "warn" | "danger"> = {
  active: "ok",
  pending: "warn",
  suspended: "danger",
  closed: "neutral",
};

/** Every clinic on the platform, and the one decision that belongs to the platform. */
export function PlatformProviders({
  locale,
  initial,
  total,
}: {
  locale: Locale;
  initial: PlatformProvider[];
  total: number;
}) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [providers, setProviders] = useState<PlatformProvider[]>(initial);
  const [count, setCount] = useState(total);
  const [status, setStatus] = useState<string>("");
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  function reload(next: string) {
    start(async () => {
      const result = await loadProviders(next);

      if (!result.ok) {
        setError(t("error.failed"));

        return;
      }

      setError(null);
      setProviders(result.providers);
      setCount(result.total);
    });
  }

  function change(provider: PlatformProvider, next: "pending" | "active" | "suspended" | "closed") {
    start(async () => {
      const result = await setProviderStatus(provider.id, next);

      if (!result.ok) {
        setError(t("platform.failed"));

        return;
      }

      setError(null);
      setMessage(t("platform.changed", { name: provider.display_name }));
      reload(status);
    });
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      <Card className="flex flex-wrap items-center gap-1.5 p-3">
        {STATUSES.map((option) => (
          <button
            key={option === "" ? "all" : option}
            type="button"
            onClick={() => {
              setStatus(option);
              reload(option);
            }}
            aria-pressed={status === option}
            className={
              status === option
                ? "rounded-field border border-brand bg-brand-tint px-2.5 py-1.5 text-xs font-semibold text-brand"
                : "rounded-field border border-line px-2.5 py-1.5 text-xs text-ink-soft"
            }
          >
            {option === "" ? t("desk.all") : t(`platform.statuses.${option}` as MessageKey)}
          </button>
        ))}
        <span className="ms-auto text-xs text-ink-muted">{t("platform.count", { count })}</span>
      </Card>

      {providers.length === 0 ? (
        <Card className="p-6 text-center text-sm text-ink-soft">{t("platform.empty")}</Card>
      ) : (
        <div className="flex flex-col gap-2">
          {providers.map((provider) => (
            <Card key={provider.id} className="transition-colors hover:border-brand/30 flex flex-col gap-2 p-3">
              <div className="flex flex-wrap items-center gap-2">
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-sm font-semibold">{provider.display_name}</span>
                  <span className="block truncate text-xs text-ink-muted">
                    {provider.legal_name} · {provider.provider_type} · {provider.country_code}
                  </span>
                </span>
                <Badge tone={TONE[provider.status] ?? "neutral"}>
                  {t(`platform.statuses.${provider.status}` as MessageKey)}
                </Badge>
                <span className="text-xs text-ink-muted">
                  {t("platform.members", { count: provider.members })} · {t("platform.branches", { count: provider.branches })}
                </span>
              </div>

              <div className="flex flex-wrap gap-1.5">
                {provider.status !== "active" ? (
                  <button
                    type="button"
                    disabled={pending}
                    onClick={() => change(provider, "active")}
                    className={buttonClass("primary", "sm")}
                  >
                    {t("platform.activate")}
                  </button>
                ) : null}
                {provider.status !== "suspended" ? (
                  <button
                    type="button"
                    disabled={pending}
                    onClick={() => change(provider, "suspended")}
                    className={buttonClass("secondary", "sm")}
                  >
                    {t("platform.suspend")}
                  </button>
                ) : null}
                {provider.status !== "closed" ? (
                  <button
                    type="button"
                    disabled={pending}
                    onClick={() => change(provider, "closed")}
                    className={buttonClass("ghost", "sm")}
                  >
                    {t("platform.close")}
                  </button>
                ) : null}
              </div>
            </Card>
          ))}
        </div>
      )}
    </div>
  );
}
