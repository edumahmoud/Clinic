"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import {
  createService,
  updateService,
  uploadServicePhoto,
  type ActionState,
} from "@/lib/actions/catalogue";
import type { CatalogueCategory, CatalogueService } from "@/lib/catalogue";
import { priceToInput } from "@/lib/catalogue";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

const KINDS = ["direct", "treatment", "followup"] as const;
const STATUSES = ["active", "paused", "retired"] as const;

function knownMessage(t: ReturnType<typeof translator>, state: ActionState | null): string | null {
  if (state === null) {
    return null;
  }

  if (state.ok) {
    return null;
  }

  const key = `error.${state.message ?? "failed"}` as MessageKey;
  const translated = t(key);

  return translated === key ? t("error.failed") : translated;
}

function ServiceFields({
  t,
  categories,
  service,
  withStatus,
}: {
  t: ReturnType<typeof translator>;
  categories: CatalogueCategory[];
  service?: CatalogueService;
  withStatus: boolean;
}) {
  return (
    <div className="grid gap-3 md:grid-cols-2">
      <label className="flex flex-col gap-1.5 text-sm">
        <span className="font-semibold text-ink-soft">{t("services.code")}</span>
        <input name="service_code" defaultValue={service?.service_code ?? ""} required className={inputClass} />
      </label>

      <label className="flex flex-col gap-1.5 text-sm">
        <span className="font-semibold text-ink-soft">{t("services.duration")}</span>
        <input
          name="duration_minutes"
          type="number"
          min={5}
          max={480}
          defaultValue={service?.duration_minutes ?? 30}
          required
          className={inputClass}
        />
      </label>

      <label className="flex flex-col gap-1.5 text-sm">
        <span className="font-semibold text-ink-soft">{t("services.nameAr")}</span>
        <input name="name_ar" defaultValue={service?.name_ar ?? ""} required className={inputClass} />
      </label>

      <label className="flex flex-col gap-1.5 text-sm">
        <span className="font-semibold text-ink-soft">{t("services.nameEn")}</span>
        <input name="name_en" dir="ltr" defaultValue={service?.name_en ?? ""} required className={inputClass} />
      </label>

      <label className="flex flex-col gap-1.5 text-sm">
        <span className="font-semibold text-ink-soft">{t("services.kind")}</span>
        <select name="kind" defaultValue={service?.kind ?? "direct"} className={inputClass}>
          {KINDS.map((kind) => (
            <option key={kind} value={kind}>
              {t(`services.kinds.${kind}` as MessageKey)}
            </option>
          ))}
        </select>
      </label>

      <label className="flex flex-col gap-1.5 text-sm">
        <span className="font-semibold text-ink-soft">{t("services.category")}</span>
        <select name="category_id" defaultValue={service?.category_id ?? ""} className={inputClass}>
          <option value="">{t("services.noCategory")}</option>
          {categories.map((category) => (
            <option key={category.id} value={category.id}>
              {category.name}
            </option>
          ))}
        </select>
      </label>

      <label className="flex flex-col gap-1.5 text-sm">
        <span className="font-semibold text-ink-soft">{t("services.price")}</span>
        <input
          name="price"
          dir="ltr"
          inputMode="decimal"
          defaultValue={priceToInput(service?.price_minor ?? null)}
          placeholder="0.00"
          className={inputClass}
        />
      </label>

      <label className="flex flex-col gap-1.5 text-sm">
        <span className="font-semibold text-ink-soft">{t("services.sessions")}</span>
        <input
          name="sessions"
          type="number"
          min={1}
          max={60}
          defaultValue={service?.sessions ?? ""}
          className={inputClass}
        />
      </label>

      <label className="flex flex-col gap-1.5 text-sm md:col-span-2">
        <span className="font-semibold text-ink-soft">{t("services.description")}</span>
        <input
          name="description_ar"
          defaultValue={service?.description_ar ?? ""}
          maxLength={500}
          className={inputClass}
        />
      </label>

      {withStatus ? (
        <label className="flex flex-col gap-1.5 text-sm">
          <span className="font-semibold text-ink-soft">{t("services.status")}</span>
          <select name="status" defaultValue={service?.status ?? "active"} className={inputClass}>
            {STATUSES.map((status) => (
              <option key={status} value={status}>
                {t(`services.statuses.${status}` as MessageKey)}
              </option>
            ))}
          </select>
        </label>
      ) : null}
    </div>
  );
}

export function ServicesManager({
  provider,
  services,
  categories,
  locale,
}: {
  provider: string;
  services: CatalogueService[];
  categories: CatalogueCategory[];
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

  const error = knownMessage(t, state);

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      <div className="flex justify-end">
        <button type="button" className={buttonClass("primary")} onClick={() => setAdding((open) => !open)}>
          {t("services.add")}
        </button>
      </div>

      {adding ? (
        <Card className="p-5">
          <form
            onSubmit={(event) => {
              event.preventDefault();
              const data = new FormData(event.currentTarget);
              run(() => createService(provider, data));
            }}
          >
            <ServiceFields t={t} categories={categories} withStatus={false} />

            <div className="mt-4 flex gap-2">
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

      {services.length === 0 ? (
        <Card className="p-8 text-center text-sm text-ink-soft">{t("services.noServices")}</Card>
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-line text-xs text-ink-muted">
                  <th className="p-3 text-start font-semibold">{t("services.photo")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.code")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.nameAr")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.kind")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.duration")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.price")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.category")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.status")}</th>
                  <th className="p-3 text-end font-semibold" />
                </tr>
              </thead>

              <tbody>
                {services.map((service) => {
                  const category = categories.find((item) => item.id === service.category_id) ?? null;
                  const isEditing = editing === service.id;

                  if (isEditing) {
                    return (
                      <tr key={service.id} className="border-b border-line-soft bg-line-soft/40">
                        <td colSpan={9} className="p-4">
                          <form
                            onSubmit={(event) => {
                              event.preventDefault();
                              const data = new FormData(event.currentTarget);
                              run(() => updateService(provider, service.id, data));
                            }}
                          >
                            <ServiceFields t={t} categories={categories} service={service} withStatus />

                            <div className="mt-4 flex gap-2">
                              <button type="submit" className={buttonClass("primary", "sm")} disabled={pending}>
                                {t("services.save")}
                              </button>
                              <button
                                type="button"
                                className={buttonClass("secondary", "sm")}
                                onClick={() => setEditing(null)}
                              >
                                {t("common.cancel")}
                              </button>
                            </div>
                          </form>
                        </td>
                      </tr>
                    );
                  }

                  return (
                    <tr key={service.id} className="border-b border-line-soft last:border-0">
                      <td className="p-3">
                        <div className="flex items-center gap-2">
                          {service.photo_url !== null ? (
                            // eslint-disable-next-line @next/next/no-img-element
                            <img
                              src={service.photo_url}
                              alt=""
                              className="size-10 rounded-field border border-line object-cover"
                            />
                          ) : (
                            <span className="grid size-10 place-items-center rounded-field border border-dashed border-line text-xs text-ink-muted">
                              {t("common.none")}
                            </span>
                          )}

                          <label className="cursor-pointer text-xs font-semibold text-brand hover:underline">
                            {t("services.uploadPhoto")}
                            <input
                              type="file"
                              accept="image/*"
                              className="hidden"
                              onChange={(event) => {
                                const file = event.target.files?.[0];

                                if (file === undefined) {
                                  return;
                                }

                                const data = new FormData();
                                data.set("photo", file);
                                run(() => uploadServicePhoto(provider, service.id, data));
                              }}
                            />
                          </label>
                        </div>
                      </td>
                      <td className="p-3">
                        <span className="ltr-island num">{service.service_code}</span>
                      </td>
                      <td className="p-3">
                        <strong className="block">{service.name_ar}</strong>
                        <span className="block text-xs text-ink-muted">{service.name_en}</span>
                      </td>
                      <td className="p-3">{t(`services.kinds.${service.kind}` as MessageKey)}</td>
                      <td className="p-3 num">{service.duration_minutes}</td>
                      <td className="p-3">
                        {service.price_minor === null ? (
                          "—"
                        ) : (
                          <span className="ltr-island num">
                            {priceToInput(service.price_minor)} {service.currency}
                          </span>
                        )}
                      </td>
                      <td className="p-3">{category?.name ?? t("services.noCategory")}</td>
                      <td className="p-3">
                        <Badge tone={service.status === "active" ? "ok" : service.status === "paused" ? "warn" : "neutral"}>
                          {t(`services.statuses.${service.status}` as MessageKey)}
                        </Badge>
                      </td>
                      <td className="p-3 text-end">
                        <button
                          type="button"
                          className={buttonClass("secondary", "sm")}
                          onClick={() => setEditing(service.id)}
                        >
                          {t("services.edit")}
                        </button>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </Card>
      )}
    </div>
  );
}
