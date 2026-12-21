"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import { createBranch, updateBranch } from "@/lib/actions/branches";
import type { ActionState } from "@/lib/actions/catalogue";
import type { CatalogueBranch } from "@/lib/catalogue";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

const STATUSES = ["active", "suspended", "closed"] as const;

export function BranchesManager({
  provider,
  branches,
  locale,
}: {
  provider: string;
  branches: CatalogueBranch[];
  locale: Locale;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [adding, setAdding] = useState(false);
  const [editing, setEditing] = useState<string | null>(null);
  const [state, setState] = useState<ActionState | null>(null);

  function run(work: () => Promise<ActionState>) {
    start(async () => {
      const result = await work();

      setState(result);

      if (result.ok) {
        setAdding(false);
        setEditing(null);
        router.refresh();
      }
    });
  }

  const error = state !== null && !state.ok ? t("error.failed") : null;

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      <div className="flex justify-end">
        <button type="button" className={buttonClass("primary")} onClick={() => setAdding((open) => !open)}>
          {t("branches.add")}
        </button>
      </div>

      {adding ? (
        <Card className="p-5">
          <form
            onSubmit={(event) => {
              event.preventDefault();
              run(() => createBranch(provider, new FormData(event.currentTarget)));
            }}
            className="grid gap-3 md:grid-cols-2"
          >
            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("branches.code")}</span>
              <input name="code" required maxLength={40} className={inputClass} />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("branches.name")}</span>
              <input name="name" required className={inputClass} />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("branches.city")}</span>
              <input name="city" className={inputClass} />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("branches.phone")}</span>
              <input name="phone" dir="ltr" className={inputClass} />
            </label>

            <label className="flex flex-col gap-1.5 text-sm md:col-span-2">
              <span className="font-semibold text-ink-soft">{t("branches.address")}</span>
              <input name="address_line" className={inputClass} />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("branches.timezone")}</span>
              <input name="timezone" dir="ltr" placeholder="Africa/Cairo" className={inputClass} />
            </label>

            <div className="flex items-end gap-2 md:col-span-2">
              <button type="submit" className={buttonClass("primary")} disabled={pending}>
                {t("save")}
              </button>
              <button type="button" className={buttonClass("secondary")} onClick={() => setAdding(false)}>
                {t("common.cancel")}
              </button>
            </div>
          </form>
        </Card>
      ) : null}

      {branches.length === 0 ? (
        <Card className="p-8 text-center text-sm text-ink-soft">{t("branches.empty")}</Card>
      ) : (
        <div className="flex flex-col gap-3">
          {branches.map((branch) => (
            <Card key={branch.id} className="transition-colors hover:border-brand/30 p-4">
              {editing === branch.id ? (
                <form
                  onSubmit={(event) => {
                    event.preventDefault();
                    run(() => updateBranch(provider, branch.id, new FormData(event.currentTarget)));
                  }}
                  className="grid gap-3 md:grid-cols-2"
                >
                  <label className="flex flex-col gap-1.5 text-sm">
                    <span className="font-semibold text-ink-soft">{t("branches.name")}</span>
                    <input name="name" defaultValue={branch.name} required className={inputClass} />
                  </label>

                  <label className="flex flex-col gap-1.5 text-sm">
                    <span className="font-semibold text-ink-soft">{t("branches.city")}</span>
                    <input name="city" defaultValue={branch.city ?? ""} className={inputClass} />
                  </label>

                  <label className="flex flex-col gap-1.5 text-sm">
                    <span className="font-semibold text-ink-soft">{t("branches.status")}</span>
                    <select name="status" defaultValue={branch.status} className={inputClass}>
                      {STATUSES.map((status) => (
                        <option key={status} value={status}>
                          {t(`branches.statuses.${status}` as MessageKey)}
                        </option>
                      ))}
                    </select>
                  </label>

                  <div className="flex items-end gap-2">
                    <button type="submit" className={buttonClass("primary", "sm")} disabled={pending}>
                      {t("save")}
                    </button>
                    <button type="button" className={buttonClass("secondary", "sm")} onClick={() => setEditing(null)}>
                      {t("common.cancel")}
                    </button>
                  </div>
                </form>
              ) : (
                <div className="flex flex-wrap items-center gap-3">
                  <div className="min-w-0 flex-1">
                    <strong className="block truncate text-[15px]">{branch.name}</strong>
                    <span className="text-xs text-ink-muted">
                      <span className="ltr-island">{branch.code}</span>
                      {branch.city !== null ? ` · ${branch.city}` : ""}
                    </span>
                  </div>

                  <Badge tone={branch.status === "active" ? "ok" : "neutral"}>
                    {t(`branches.statuses.${branch.status}` as MessageKey) ===
                    `branches.statuses.${branch.status}`
                      ? branch.status
                      : t(`branches.statuses.${branch.status}` as MessageKey)}
                  </Badge>

                  <button
                    type="button"
                    className={buttonClass("secondary", "sm")}
                    onClick={() => setEditing(branch.id)}
                  >
                    {t("services.edit")}
                  </button>
                </div>
              )}
            </Card>
          ))}
        </div>
      )}
    </div>
  );
}
