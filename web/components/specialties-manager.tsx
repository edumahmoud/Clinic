"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import { createSpecialty, updateSpecialty, type ActionState } from "@/lib/actions/catalogue";
import type { CatalogueSpecialty } from "@/lib/catalogue";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

export function SpecialtiesManager({
  provider,
  specialties,
  locale,
}: {
  provider: string;
  specialties: CatalogueSpecialty[];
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

  const error =
    state !== null && !state.ok
      ? state.message === "specialty_exists"
        ? t("specialties.exists")
        : t(`error.${state.message ?? "failed"}` as MessageKey) === `error.${state.message ?? "failed"}`
          ? t("error.failed")
          : t(`error.${state.message ?? "failed"}` as MessageKey)
      : null;

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      <div className="flex justify-end">
        <button type="button" className={buttonClass("primary")} onClick={() => setAdding((open) => !open)}>
          {t("specialties.add")}
        </button>
      </div>

      {adding ? (
        <Card className="p-5">
          <form
            onSubmit={(event) => {
              event.preventDefault();
              const data = new FormData(event.currentTarget);
              run(() => createSpecialty(provider, data));
            }}
            className="flex flex-wrap items-end gap-3"
          >
            <label className="flex min-w-56 flex-1 flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("specialties.name")}</span>
              <input name="name" required minLength={2} maxLength={120} className={inputClass} />
            </label>

            <label className="flex w-28 flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("specialties.order")}</span>
              <input name="sort_order" type="number" min={0} max={1000} defaultValue={0} className={inputClass} />
            </label>

            <button type="submit" className={buttonClass("primary")} disabled={pending}>
              {t("save")}
            </button>
            <button type="button" className={buttonClass("secondary")} onClick={() => setAdding(false)}>
              {t("common.cancel")}
            </button>
          </form>
        </Card>
      ) : null}

      {specialties.length === 0 ? (
        <Card className="p-8 text-center text-sm text-ink-soft">{t("specialties.noSpecialties")}</Card>
      ) : (
        <div className="flex flex-col gap-3">
          {specialties.map((specialty) => (
            <Card key={specialty.id} className="transition-colors hover:border-brand/30 p-4">
              {editing === specialty.id ? (
                <form
                  onSubmit={(event) => {
                    event.preventDefault();
                    const data = new FormData(event.currentTarget);
                    run(() => updateSpecialty(provider, specialty.id, data));
                  }}
                  className="flex flex-wrap items-end gap-3"
                >
                  <label className="flex min-w-56 flex-1 flex-col gap-1.5 text-sm">
                    <span className="font-semibold text-ink-soft">{t("specialties.name")}</span>
                    <input name="name" defaultValue={specialty.name} required className={inputClass} />
                  </label>

                  <label className="flex w-28 flex-col gap-1.5 text-sm">
                    <span className="font-semibold text-ink-soft">{t("specialties.order")}</span>
                    <input
                      name="sort_order"
                      type="number"
                      min={0}
                      max={1000}
                      defaultValue={specialty.sort_order}
                      className={inputClass}
                    />
                  </label>

                  <label className="flex items-center gap-2 pb-3 text-sm">
                    <input
                      name="is_active"
                      type="checkbox"
                      value="1"
                      defaultChecked={specialty.is_active}
                      className="size-4 accent-[var(--cf-brand)]"
                    />
                    {t("specialties.show")}
                  </label>

                  <button type="submit" className={buttonClass("primary", "sm")} disabled={pending}>
                    {t("save")}
                  </button>
                  <button type="button" className={buttonClass("secondary", "sm")} onClick={() => setEditing(null)}>
                    {t("common.cancel")}
                  </button>
                </form>
              ) : (
                <div className="flex flex-wrap items-center gap-3">
                  <div className="min-w-0 flex-1">
                    <strong className="block truncate text-[15px]">{specialty.name}</strong>
                    <span className="text-xs text-ink-muted">
                      {t("specialties.doctors")}: <span className="num">{specialty.doctors_count}</span>
                    </span>
                  </div>

                  {specialty.is_active ? null : <Badge tone="neutral">{t("specialties.hidden")}</Badge>}

                  <button
                    type="button"
                    className={buttonClass("secondary", "sm")}
                    onClick={() => setEditing(specialty.id)}
                  >
                    {t("services.edit")}
                  </button>

                  <button
                    type="button"
                    className={buttonClass(specialty.is_active ? "ghost" : "primary", "sm")}
                    disabled={pending}
                    onClick={() => {
                      const data = new FormData();
                      data.set("name", specialty.name);
                      data.set("sort_order", String(specialty.sort_order));
                      data.set("is_active", specialty.is_active ? "0" : "1");
                      run(() => updateSpecialty(provider, specialty.id, data));
                    }}
                  >
                    {specialty.is_active ? t("specialties.hide") : t("specialties.show")}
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
