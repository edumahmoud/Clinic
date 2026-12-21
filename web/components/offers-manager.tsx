"use client";

import { useState, useTransition } from "react";

import { createOffer, loadOffers, setOfferStatus, type Offer, type OfferForm } from "@/lib/actions/offers";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

function money(minor: number | null): string {
  return minor === null ? "—" : (minor / 100).toFixed(2);
}

/** The centre's price offers: what is running, and what it takes off. */
export function OffersManager({
  provider,
  locale,
  initial,
  form,
  today,
}: {
  provider: string;
  locale: Locale;
  initial: Offer[];
  form: OfferForm;
  today: string;
}) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [offers, setOffers] = useState<Offer[]>(initial);
  const [name, setName] = useState("");
  const [kind, setKind] = useState<"percent" | "amount">("percent");
  const [percent, setPercent] = useState("10");
  const [amount, setAmount] = useState("");
  const [scope, setScope] = useState<"all" | "service" | "doctor" | "branch">("all");
  const [service, setService] = useState("");
  const [doctor, setDoctor] = useState("");
  const [branch, setBranch] = useState("");
  const [startsAt, setStartsAt] = useState(today);
  const [endsAt, setEndsAt] = useState(today);
  const [maxUses, setMaxUses] = useState("");
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  function reload() {
    start(async () => {
      const result = await loadOffers(provider);

      if (result.ok) {
        setOffers(result.offers);
      }
    });
  }

  function submit() {
    start(async () => {
      const result = await createOffer(provider, {
        name,
        kind,
        percent,
        amount,
        scope,
        service,
        doctor,
        branch,
        startsAt,
        endsAt,
        maxUses,
      });

      if (!result.ok) {
        setError(t("offers.failed"));

        return;
      }

      setError(null);
      setMessage(t("offers.created"));
      setName("");
      setAmount("");
      setMaxUses("");
      reload();
    });
  }

  function toggle(offer: Offer) {
    start(async () => {
      const next = offer.status === "active" ? "paused" : "active";
      const result = await setOfferStatus(provider, offer.id, next);

      if (!result.ok) {
        setError(t("offers.failed"));

        return;
      }

      setError(null);
      reload();
    });
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      {offers.length === 0 ? (
        <Card className="p-6 text-center text-sm text-ink-soft">{t("offers.empty")}</Card>
      ) : (
        <div className="flex flex-col gap-2">
          {offers.map((offer) => (
            <Card key={offer.id} className="transition-colors hover:border-brand/30 flex flex-wrap items-center gap-2 p-3">
              <span className="min-w-0 flex-1">
                <span className="block truncate text-sm font-semibold">{offer.name}</span>
                <span className="block text-xs text-ink-muted">
                  {offer.kind === "percent"
                    ? t("offers.percentOff", { value: offer.percent_off ?? 0 })
                    : t("offers.amountOff", { value: money(offer.amount_off_minor) })}
                  {" · "}
                  {t(`offers.scopes.${offer.scope}` as MessageKey)}
                  {" · "}
                  <span className="num ltr-island">
                    {offer.starts_at.slice(0, 10)} → {offer.ends_at.slice(0, 10)}
                  </span>
                </span>
              </span>
              <Badge tone={offer.status === "active" ? "ok" : "neutral"}>
                {offer.status === "active" ? t("offers.active") : t("offers.paused")}
              </Badge>
              <span className="text-xs text-ink-muted">{t("offers.used", { count: offer.used_count })}</span>
              <button
                type="button"
                disabled={pending}
                onClick={() => toggle(offer)}
                className={buttonClass("secondary", "sm")}
              >
                {offer.status === "active" ? t("offers.pause") : t("offers.resume")}
              </button>
            </Card>
          ))}
        </div>
      )}

      <Card className="flex flex-col gap-3 p-4">
        <h2 className="text-base font-semibold">{t("offers.add")}</h2>

        <div className="flex flex-wrap items-end gap-2">
          <label className="flex min-w-44 flex-1 flex-col gap-1 text-xs text-ink-muted">
            {t("offers.name")}
            <input value={name} onChange={(event) => setName(event.target.value)} className={inputClass} />
          </label>

          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("offers.kind")}
            <select
              value={kind}
              onChange={(event) => setKind(event.target.value as "percent" | "amount")}
              className={inputClass}
            >
              <option value="percent">{t("offers.kinds.percent")}</option>
              <option value="amount">{t("offers.kinds.amount")}</option>
            </select>
          </label>

          {kind === "percent" ? (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("offers.percent")}
              <input
                value={percent}
                onChange={(event) => setPercent(event.target.value)}
                className={clsxInput}
                inputMode="numeric"
                dir="ltr"
              />
            </label>
          ) : (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("offers.amount")}
              <input
                value={amount}
                onChange={(event) => setAmount(event.target.value)}
                className={clsxInput}
                inputMode="decimal"
                dir="ltr"
              />
            </label>
          )}

          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("offers.scope")}
            <select
              value={scope}
              onChange={(event) => setScope(event.target.value as "all" | "service" | "doctor" | "branch")}
              className={inputClass}
            >
              <option value="all">{t("offers.scopes.all")}</option>
              <option value="service">{t("offers.scopes.service")}</option>
              <option value="doctor">{t("offers.scopes.doctor")}</option>
              <option value="branch">{t("offers.scopes.branch")}</option>
            </select>
          </label>

          {scope === "service" ? (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("offers.service")}
              <select value={service} onChange={(event) => setService(event.target.value)} className={inputClass}>
                <option value="">—</option>
                {form.services.map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.name_ar}
                  </option>
                ))}
              </select>
            </label>
          ) : null}

          {scope === "doctor" ? (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("offers.doctor")}
              <select value={doctor} onChange={(event) => setDoctor(event.target.value)} className={inputClass}>
                <option value="">—</option>
                {form.doctors.map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.name ?? "—"}
                  </option>
                ))}
              </select>
            </label>
          ) : null}

          {scope === "branch" ? (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("offers.branch")}
              <select value={branch} onChange={(event) => setBranch(event.target.value)} className={inputClass}>
                <option value="">—</option>
                {form.branches.map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.name}
                  </option>
                ))}
              </select>
            </label>
          ) : null}

          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("offers.from")}
            <input type="date" value={startsAt} onChange={(event) => setStartsAt(event.target.value)} className={inputClass} />
          </label>
          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("offers.to")}
            <input type="date" value={endsAt} onChange={(event) => setEndsAt(event.target.value)} className={inputClass} />
          </label>
          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("offers.maxUses")}
            <input
              value={maxUses}
              onChange={(event) => setMaxUses(event.target.value)}
              className={clsxInput}
              inputMode="numeric"
              dir="ltr"
            />
          </label>

        </div>

        <div className="flex justify-end border-t border-line-soft pt-3">
          <button
            type="button"
            onClick={submit}
            disabled={pending || name.trim() === ""}
            className={buttonClass("primary", "sm")}
          >
            {t("offers.create")}
          </button>
        </div>
      </Card>
    </div>
  );
}

const clsxInput = `${inputClass} w-24`;
