"use client";

import { useState, useTransition } from "react";

import { loadRevenue, type Revenue } from "@/lib/actions/finance";
import { translator, type Locale } from "@/lib/i18n";

import { Alert, Card, inputClass } from "./ui";

function money(minor: number, currency: string): string {
  return `${(minor / 100).toFixed(2)} ${currency}`;
}

/** The provider's own money for a period: collected, refunded and the net, from the ledger. */
export function FinanceReports({
  provider,
  locale,
  branches,
  initial,
  range,
}: {
  provider: string;
  locale: Locale;
  branches: Array<{ id: string; name: string }>;
  initial: Revenue;
  range: { from: string; to: string };
}) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [from, setFrom] = useState(range.from);
  const [to, setTo] = useState(range.to);
  const [branch, setBranch] = useState("");
  const [revenue, setRevenue] = useState<Revenue>(initial);
  const [error, setError] = useState<string | null>(null);

  function refresh(next?: { from?: string; to?: string; branch?: string }) {
    start(async () => {
      const result = await loadRevenue(provider, {
        from: next?.from ?? from,
        to: next?.to ?? to,
        branch: next?.branch ?? branch,
      });

      if (!result.ok) {
        setError(result.message === "unreachable" ? t("error.unreachable") : t("finance.failed"));

        return;
      }

      setError(null);
      setRevenue(result.revenue);
    });
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      <Card className="flex flex-wrap items-end gap-2 p-4">
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("finance.from")}
          <input
            type="date"
            value={from}
            onChange={(event) => {
              setFrom(event.target.value);
              refresh({ from: event.target.value });
            }}
            className={inputClass}
          />
        </label>
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("finance.to")}
          <input
            type="date"
            value={to}
            onChange={(event) => {
              setTo(event.target.value);
              refresh({ to: event.target.value });
            }}
            className={inputClass}
          />
        </label>
        {branches.length > 1 ? (
          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("finance.branch")}
            <select
              value={branch}
              onChange={(event) => {
                setBranch(event.target.value);
                refresh({ branch: event.target.value });
              }}
              className={inputClass}
            >
              <option value="">{t("desk.all")}</option>
              {branches.map((item) => (
                <option key={item.id} value={item.id}>
                  {item.name}
                </option>
              ))}
            </select>
          </label>
        ) : null}
      </Card>

      <div className="grid gap-3 sm:grid-cols-3">
        {revenue.totals.length === 0 ? (
          <Card className="p-4 text-sm text-ink-soft sm:col-span-3">{t("finance.empty")}</Card>
        ) : (
          revenue.totals.map((total) => (
            <Card key={total.currency} className="flex flex-col gap-1 p-4">
              <span className="text-xs text-ink-muted">
                {t("finance.total")} · {total.currency}
              </span>
              <strong className="text-lg num ltr-island">{money(total.net_minor, total.currency)}</strong>
              <span className="text-xs text-ink-soft num ltr-island">
                {t("finance.collected")}: {money(total.collected_minor, total.currency)} · {t("finance.refunded")}:{" "}
                {money(total.refunded_minor, total.currency)}
              </span>
              <span className="text-xs text-ink-muted">
                {t("finance.entries")}: {total.entries}
              </span>
            </Card>
          ))
        )}
      </div>

      {revenue.periods.length > 0 ? (
        <Card className="overflow-x-auto p-0">
          <table className="w-full text-sm">
            <thead className="bg-line-soft text-xs text-ink-muted">
              <tr>
                <th className="px-3 py-2 text-start font-semibold">{t("finance.day")}</th>
                <th className="px-3 py-2 text-start font-semibold">{t("finance.collected")}</th>
                <th className="px-3 py-2 text-start font-semibold">{t("finance.refunded")}</th>
                <th className="px-3 py-2 text-start font-semibold">{t("finance.net")}</th>
                <th className="px-3 py-2 text-start font-semibold">{t("finance.entries")}</th>
              </tr>
            </thead>
            <tbody>
              {revenue.periods.map((period) => (
                <tr key={`${period.day}-${period.branch_id ?? "all"}-${period.currency}`} className="border-t border-line-soft">
                  <td className="px-3 py-2 num ltr-island">{period.day}</td>
                  <td className="px-3 py-2 num ltr-island">{money(period.collected_minor, period.currency)}</td>
                  <td className="px-3 py-2 num ltr-island">{money(period.refunded_minor, period.currency)}</td>
                  <td className="px-3 py-2 num ltr-island font-semibold">{money(period.net_minor, period.currency)}</td>
                  <td className="px-3 py-2">{period.entries}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </Card>
      ) : null}
    </div>
  );
}
