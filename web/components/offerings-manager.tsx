"use client";

import { Check } from "lucide-react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useMemo, useState, useTransition } from "react";

import { saveOfferingLinks, type LinkChange } from "@/lib/actions/catalogue";
import { priceToInput } from "@/lib/catalogue";
import type { CatalogueBranch, CatalogueDoctor, CatalogueService, Offering } from "@/lib/catalogue";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Card, buttonClass, inputClass } from "./ui";

/** Which way round the screen is read: one doctor's services, or one service's doctors. */
type Direction = "doctor" | "service";

/** One line of the matrix: whether it is linked, and at what price and length. */
type Row = { on: boolean; price: string; duration: string };

function toMinor(value: string): number {
  const amount = Number(value.replace(",", "."));

  return Number.isFinite(amount) ? Math.round(amount * 100) : 0;
}

function toMinutes(value: string): number {
  const parsed = Number.parseInt(value, 10);

  return Number.isFinite(parsed) && parsed >= 5 ? parsed : 30;
}

/**
 * Linking doctors to services, both ways round, on one screen.
 *
 * The old screen was the API's create payload with a form around it: one link per
 * submission, and a flat list afterwards. This one answers the two questions a desk
 * actually asks - what does this doctor do here, and who does this service here - by
 * ticking a column of services against one doctor, or the other way round. Price and
 * length sit beside every tick, and one save writes the whole difference: new links,
 * changed numbers, and links switched off by unticking.
 */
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

  const [direction, setDirection] = useState<Direction>("doctor");
  const [branch, setBranch] = useState<string>("");
  const [chosen, setChosen] = useState<string>("");
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState(false);
  const [draft, setDraft] = useState<{ key: string; rows: Record<string, Row> }>({ key: "", rows: {} });

  const activeServices = useMemo(() => services.filter((service) => service.status === "active"), [services]);
  const scoped = useMemo(
    () => offerings.filter((offering) => (offering.branch_id ?? "") === branch),
    [offerings, branch],
  );

  const list: Array<{ id: string; label: string }> =
    direction === "doctor"
      ? activeServices.map((service) => ({ id: service.id, label: service.name_ar }))
      : doctors.map((doctor) => ({ id: doctor.id, label: doctor.name }));

  const selectedId = chosen !== "" ? chosen : (list[0]?.id ?? "");
  const selectedName = list.find((item) => item.id === selectedId)?.label ?? "";

  /** The link this line already has, when it has one. */
  function linkOf(rowId: string): Offering | undefined {
    return scoped.find((offering) =>
      direction === "doctor"
        ? offering.doctor_profile_id === selectedId && offering.service_id === rowId
        : offering.service_id === selectedId && offering.doctor_profile_id === rowId,
    );
  }

  const contextKey = `${direction}|${branch}|${selectedId}`;

  const initial = useMemo(() => {
    const rows: Record<string, Row> = {};

    for (const item of list) {
      const link = scoped.find((offering) =>
        direction === "doctor"
          ? offering.doctor_profile_id === selectedId && offering.service_id === item.id
          : offering.service_id === selectedId && offering.doctor_profile_id === item.id,
      );
      const service = direction === "doctor" ? activeServices.find((entry) => entry.id === item.id) : activeServices.find((entry) => entry.id === selectedId);

      rows[item.id] = link === undefined
        ? {
            on: false,
            price: service?.price_minor === null || service?.price_minor === undefined ? "" : priceToInput(service.price_minor),
            duration: String(service?.duration_minutes ?? 30),
          }
        : { on: true, price: priceToInput(link.price_minor), duration: String(link.duration_minutes) };
    }

    return rows;
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [contextKey, offerings, services, doctors]);

  const rows = draft.key === contextKey ? draft.rows : initial;

  function edit(rowId: string, change: Partial<Row>) {
    setSaved(false);
    setDraft({ key: contextKey, rows: { ...rows, [rowId]: { ...rows[rowId], ...change } } });
  }

  const ticked = list.filter((item) => rows[item.id]?.on === true).length;

  function save() {
    const changes: LinkChange[] = [];

    for (const item of list) {
      const before = initial[item.id];
      const after = rows[item.id];
      const link = linkOf(item.id);

      if (before === undefined || after === undefined) {
        continue;
      }

      if (!before.on && after.on) {
        changes.push({
          op: "create",
          doctor_profile_id: direction === "doctor" ? selectedId : item.id,
          provider_service_id: direction === "doctor" ? item.id : selectedId,
          branch_id: branch === "" ? null : branch,
          duration_minutes: toMinutes(after.duration),
          price_minor: toMinor(after.price),
          booking_mode: "instant",
          collection_policy: "pay_at_clinic",
        });

        continue;
      }

      if (before.on && !after.on && link !== undefined) {
        changes.push({ op: "update", offering: link.id, status: "inactive" });

        continue;
      }

      if (before.on && after.on && link !== undefined) {
        const price = toMinor(after.price);
        const duration = toMinutes(after.duration);

        if (price !== link.price_minor || duration !== link.duration_minutes) {
          changes.push({ op: "update", offering: link.id, price_minor: price, duration_minutes: duration });
        }
      }
    }

    if (changes.length === 0) {
      setSaved(true);

      return;
    }

    start(async () => {
      const result = await saveOfferingLinks(provider, changes);

      if (result.ok) {
        setError(null);
        setSaved(true);
        setDraft({ key: "", rows: {} });
        router.refresh();

        return;
      }

      setSaved(false);
      setError(
        result.message === "unreachable" || result.message === "unauthenticated"
          ? t(`error.${result.message}` as MessageKey)
          : (result.message ?? t("error.failed")),
      );
    });
  }

  if (doctors.length === 0 || activeServices.length === 0) {
    return (
      <Alert tone="info">{doctors.length === 0 ? t("offerings.noDoctors") : t("offerings.noServices")}</Alert>
    );
  }

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {saved ? <Alert tone="info">{t("offerings.savedNote")}</Alert> : null}

      <Card className="flex flex-col gap-3 p-4">
        <div className="flex flex-wrap items-center gap-2">
          <div className="flex rounded-field border border-line p-0.5">
            {(["doctor", "service"] as Direction[]).map((way) => (
              <button
                key={way}
                type="button"
                onClick={() => {
                  setDirection(way);
                  setChosen("");
                  setSaved(false);
                }}
                aria-pressed={direction === way}
                className={
                  direction === way
                    ? "rounded-field bg-brand-tint px-3 py-1.5 text-sm font-semibold text-brand"
                    : "rounded-field px-3 py-1.5 text-sm text-ink-soft hover:bg-line-soft"
                }
              >
                {way === "doctor" ? t("offerings.byDoctor") : t("offerings.byService")}
              </button>
            ))}
          </div>

          <label className="ms-auto flex items-center gap-2 text-sm text-ink-soft">
            {t("offerings.branch")}
            <select
              value={branch}
              onChange={(event) => {
                setBranch(event.target.value);
                setSaved(false);
              }}
              className={inputClass + " w-44"}
            >
              <option value="">{t("offerings.allBranches")}</option>
              {branches.map((entry) => (
                <option key={entry.id} value={entry.id}>
                  {entry.name}
                </option>
              ))}
            </select>
          </label>
        </div>

        <p className="text-sm text-ink-soft">{t("offerings.matrixHint")}</p>

        <div className="flex flex-wrap gap-1.5">
          {list.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => {
                setChosen(item.id);
                setSaved(false);
              }}
              aria-pressed={selectedId === item.id}
              className={
                selectedId === item.id
                  ? "rounded-field border border-select bg-select-tint px-3 py-1.5 text-sm font-semibold text-select-ink"
                  : "rounded-field border border-line bg-surface px-3 py-1.5 text-sm text-ink-soft hover:bg-line-soft"
              }
            >
              {item.label}
            </button>
          ))}
        </div>
      </Card>

      <Card className="overflow-hidden">
        <div className="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
          <p className="text-sm font-semibold">
            {direction === "doctor" ? t("offerings.pickDoctor") : t("offerings.pickService")}: {selectedName}
          </p>
          <span className="text-xs text-ink-muted">{t("offerings.offeredCount", { count: ticked })}</span>
        </div>

        <ul className="divide-y divide-line-soft">
          {list.map((item) => {
            const row = rows[item.id];

            if (row === undefined) {
              return null;
            }

            return (
              <li key={item.id} className="flex flex-wrap items-center gap-3 px-4 py-2.5">
                <button
                  type="button"
                  role="checkbox"
                  aria-checked={row.on}
                  aria-label={item.label}
                  onClick={() => edit(item.id, { on: !row.on })}
                  className={
                    row.on
                      ? "grid size-6 shrink-0 place-items-center rounded-[7px] border border-select bg-select-tint text-select-ink"
                      : "grid size-6 shrink-0 place-items-center rounded-[7px] border border-line bg-surface text-transparent hover:border-brand"
                  }
                >
                  <Check size={14} strokeWidth={3} aria-hidden="true" />
                </button>

                <span className={row.on ? "min-w-0 flex-1 truncate text-sm font-semibold" : "min-w-0 flex-1 truncate text-sm text-ink-soft"}>
                  {item.label}
                </span>

                <label className="flex items-center gap-1.5 text-xs text-ink-muted">
                  {t("services.price")}
                  <input
                    value={row.price}
                    onChange={(event) => edit(item.id, { price: event.target.value })}
                    onFocus={() => edit(item.id, { on: true })}
                    dir="ltr"
                    inputMode="decimal"
                    disabled={!row.on}
                    className={inputClass + " w-24 text-sm"}
                  />
                </label>

                <label className="flex items-center gap-1.5 text-xs text-ink-muted">
                  {t("services.duration")}
                  <input
                    value={row.duration}
                    onChange={(event) => edit(item.id, { duration: event.target.value })}
                    onFocus={() => edit(item.id, { on: true })}
                    type="number"
                    min={5}
                    max={480}
                    disabled={!row.on}
                    className={inputClass + " w-20 text-sm"}
                  />
                </label>
              </li>
            );
          })}
        </ul>

        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line bg-surface-soft px-4 py-3">
          <p className="text-xs text-ink-muted">{t("offerings.saveHint")}</p>
          <button type="button" className={buttonClass("primary")} onClick={save} disabled={pending}>
            {pending ? t("loading") : t("offerings.saveAll")}
          </button>
        </div>
      </Card>

      {offerings.length > 0 ? (
        <details className="rounded-card border border-line bg-surface">
          <summary className="cursor-pointer px-4 py-3 text-sm font-semibold">
            {t("offerings.allLinks")} ({offerings.length})
          </summary>

          <div className="overflow-x-auto border-t border-line">
            <table className="w-full text-sm">
              <thead>
                <tr className="border-b border-line text-xs text-ink-muted">
                  <th className="p-3 text-start font-semibold">{t("offerings.service")}</th>
                  <th className="p-3 text-start font-semibold">{t("offerings.doctor")}</th>
                  <th className="p-3 text-start font-semibold">{t("offerings.branch")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.duration")}</th>
                  <th className="p-3 text-start font-semibold">{t("services.price")}</th>
                  <th className="p-3 text-end font-semibold" />
                </tr>
              </thead>

              <tbody>
                {offerings.map((offering) => {
                  const service = services.find((item) => item.id === offering.service_id) ?? null;
                  const doctor = doctors.find((item) => item.id === offering.doctor_profile_id) ?? null;
                  const at = branches.find((item) => item.id === offering.branch_id) ?? null;

                  return (
                    <tr key={offering.id} className="border-b border-line-soft last:border-0">
                      <td className="p-3">{service?.name_ar ?? "—"}</td>
                      <td className="p-3">{doctor?.name ?? "—"}</td>
                      <td className="p-3">{at?.name ?? t("offerings.allBranches")}</td>
                      <td className="p-3 num">{offering.duration_minutes}</td>
                      <td className="p-3">
                        <span className="ltr-island num">
                          {priceToInput(offering.price_minor)} {offering.currency}
                        </span>
                      </td>
                      <td className="p-3 text-end">
                        <Link href={`/app/schedule/${offering.id}`} className={buttonClass("secondary", "sm")}>
                          {t("schedule.openLink")}
                        </Link>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </details>
      ) : null}
    </div>
  );
}
