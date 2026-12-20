"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import { createOffering, type ActionState } from "@/lib/actions/catalogue";
import type {
  CatalogueBranch,
  CatalogueDoctor,
  CatalogueService,
  Offering,
} from "@/lib/catalogue";
import { priceToInput } from "@/lib/catalogue";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Card, buttonClass, inputClass } from "./ui";

const MODES = ["instant", "approval"] as const;
const POLICIES = ["pay_at_clinic", "online_required", "either"] as const;

/** The API names the policy in snake case; the words a person reads are keys. */
const POLICY_KEY: Record<string, MessageKey> = {
  pay_at_clinic: "offerings.payAtClinic",
  online_required: "offerings.onlineRequired",
  either: "offerings.either",
};

export function OfferingsManager({
  provider,
  offerings,
  services,
  doctors,
  branches,
  locale,
}: {
  provider: string;
  offerings: Offering[];
  services: CatalogueService[];
  doctors: CatalogueDoctor[];
  branches: CatalogueBranch[];
  locale: Locale;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [adding, setAdding] = useState(false);
  const [state, setState] = useState<ActionState | null>(null);

  const blocked = doctors.length === 0 || services.length === 0;

  function submit(form: FormData) {
    start(async () => {
      const result = await createOffering(provider, form);

      setState(result);

      if (result.ok) {
        setAdding(false);
        router.refresh();
      }
    });
  }

  const error =
    state !== null && !state.ok
      ? t(`error.${state.message ?? "failed"}` as MessageKey) === `error.${state.message ?? "failed"}`
        ? t("error.failed")
        : t(`error.${state.message ?? "failed"}` as MessageKey)
      : null;

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      {blocked ? (
        <Alert tone="info">{doctors.length === 0 ? t("offerings.noDoctors") : t("offerings.noServices")}</Alert>
      ) : (
        <div className="flex justify-end">
          <button type="button" className={buttonClass("primary")} onClick={() => setAdding((open) => !open)}>
            {t("offerings.add")}
          </button>
        </div>
      )}

      {adding && !blocked ? (
        <Card className="p-5">
          <form
            onSubmit={(event) => {
              event.preventDefault();
              submit(new FormData(event.currentTarget));
            }}
            className="grid gap-3 md:grid-cols-2"
          >
            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("offerings.doctor")}</span>
              <select name="doctor_profile_id" required className={inputClass}>
                {doctors.map((doctor) => (
                  <option key={doctor.id} value={doctor.id}>
                    {doctor.name}
                  </option>
                ))}
              </select>
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("offerings.service")}</span>
              <select name="provider_service_id" required className={inputClass}>
                {services
                  .filter((service) => service.status === "active")
                  .map((service) => (
                    <option key={service.id} value={service.id}>
                      {service.name_ar}
                    </option>
                  ))}
              </select>
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("offerings.branch")}</span>
              <select name="branch_id" className={inputClass}>
                <option value="">{t("offerings.allBranches")}</option>
                {branches.map((branch) => (
                  <option key={branch.id} value={branch.id}>
                    {branch.name}
                  </option>
                ))}
              </select>
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("services.duration")}</span>
              <input
                name="duration_minutes"
                type="number"
                min={5}
                max={480}
                defaultValue={30}
                required
                className={inputClass}
              />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("services.price")}</span>
              <input name="price" dir="ltr" inputMode="decimal" placeholder="0.00" required className={inputClass} />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("offerings.bookingMode")}</span>
              <select name="booking_mode" className={inputClass}>
                {MODES.map((mode) => (
                  <option key={mode} value={mode}>
                    {t(`offerings.${mode}` as MessageKey)}
                  </option>
                ))}
              </select>
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("offerings.collection")}</span>
              <select name="collection_policy" className={inputClass}>
                {POLICIES.map((policy) => (
                  <option key={policy} value={policy}>
                    {t(POLICY_KEY[policy] ?? "offerings.payAtClinic")}
                  </option>
                ))}
              </select>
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

      {offerings.length === 0 ? (
        <Card className="p-8 text-center text-sm text-ink-soft">{t("offerings.noOfferings")}</Card>
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-line text-xs text-ink-muted">
                  <th className="p-3 text-start font-semibold">{t("offerings.service")}</th>
                  <th className="p-3 text-start font-semibold">{t("offerings.doctor")}</th>
                  <th className="p-3 text-start font-semibold">{t("offerings.branch")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.duration")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.price")}</th>
                  <th className="p-3 text-start font-semibold">{t("offerings.bookingMode")}</th>
                  <th className="p-3 text-start font-semibold">{t("offerings.collection")}</th>
                  <th className="p-3 text-end font-semibold" />
                </tr>
              </thead>

              <tbody>
                {offerings.map((offering) => {
                  const service = services.find((item) => item.id === offering.service_id) ?? null;
                  const doctor = doctors.find((item) => item.id === offering.doctor_profile_id) ?? null;
                  const branch = branches.find((item) => item.id === offering.branch_id) ?? null;

                  return (
                    <tr key={offering.id} className="border-b border-line-soft last:border-0">
                      <td className="p-3">{service?.name_ar ?? "—"}</td>
                      <td className="p-3">{doctor?.name ?? "—"}</td>
                      <td className="p-3">{branch?.name ?? t("offerings.allBranches")}</td>
                      <td className="p-3 num">{offering.duration_minutes}</td>
                      <td className="p-3">
                        <span className="ltr-island num">
                          {priceToInput(offering.price_minor)} {offering.currency}
                        </span>
                      </td>
                      <td className="p-3">{t(`offerings.${offering.booking_mode}` as MessageKey)}</td>
                      <td className="p-3">{t(POLICY_KEY[offering.collection_policy] ?? "offerings.payAtClinic")}</td>
                      <td className="p-3 text-end">
                        <Link
                          href={`/app/schedule/${offering.id}`}
                          className={buttonClass("secondary", "sm")}
                        >
                          {t("schedule.openLink")}
                        </Link>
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
