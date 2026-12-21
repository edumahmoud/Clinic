"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState, useTransition } from "react";

import { collectPayment, loadObligation, transitionAppointment, type Obligation } from "@/lib/actions/appointments";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { Alert, buttonClass } from "./ui";

type Action = "check-in" | "start" | "complete" | "no-show";

/** The same rule the day board follows: the state decides which action is offered. */
const NEXT_ACTIONS: Record<string, Action[]> = {
  confirmed: ["check-in", "no-show"],
  checked_in: ["start"],
  in_progress: ["complete"],
};

const LABEL: Record<Action, MessageKey> = {
  "check-in": "desk.checkIn",
  start: "desk.start",
  complete: "desk.complete",
  "no-show": "desk.noShow",
};

/** What the desk may do on this visit, and nothing else. */
export function VisitActions({
  provider,
  appointment,
  status,
  locale,
}: {
  provider: string;
  appointment: string;
  status: string;
  locale: Locale;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [refusal, setRefusal] = useState<string | null>(null);

  const [obligation, setObligation] = useState<Obligation | null>(null);
  const [amount, setAmount] = useState("");
  const [method, setMethod] = useState<"cash" | "card" | "transfer">("cash");
  const [said, setSaid] = useState<string | null>(null);

  const actions = NEXT_ACTIONS[status] ?? [];
  const closed = status === "completed" || status === "cancelled" || status === "no_show";

  useEffect(() => {
    let live = true;

    void (async () => {
      const result = await loadObligation(provider, appointment);

      if (live && result.ok && result.obligation) {
        setObligation(result.obligation);
        setAmount((result.obligation.remaining_minor / 100).toFixed(2));
      }
    })();

    return () => {
      live = false;
    };
  }, [provider, appointment]);

  if (actions.length === 0 && (obligation === null || obligation.remaining_minor <= 0)) {
    return null;
  }

  function act(action: Action) {
    setRefusal(null);

    start(async () => {
      const result = await transitionAppointment(provider, appointment, action);

      if (!result.ok) {
        setRefusal(result.message ?? t("desk.failed"));
        return;
      }

      router.refresh();
    });
  }

  return (
    <div className="flex flex-col gap-2">
      <div className="flex flex-wrap gap-2">
        {actions.map((action) => (
          <button
            key={action}
            type="button"
            disabled={pending}
            onClick={() => act(action)}
            className={buttonClass(action === "no-show" ? "secondary" : "primary", "sm")}
          >
            {t(LABEL[action])}
          </button>
        ))}
      </div>
      {refusal !== null ? <Alert tone="danger">{refusal}</Alert> : null}

      {obligation !== null && obligation.remaining_minor > 0 && !closed ? (
        <form
          className="flex flex-wrap items-end gap-2 border-t border-line pt-3"
          onSubmit={(event) => {
            event.preventDefault();
            setRefusal(null);
            setSaid(null);

            const minor = Math.round(Number(amount.replace(",", ".")) * 100);

            if (!Number.isFinite(minor) || minor <= 0) {
              setRefusal(t("desk.collectFailed"));
              return;
            }

            start(async () => {
              const result = await collectPayment(provider, obligation.id, { amountMinor: minor, method });

              if (!result.ok) {
                setRefusal(result.message ?? t("desk.collectFailed"));
                return;
              }

              setSaid(t("desk.collected"));
              setObligation(null);
              router.refresh();
            });
          }}
        >
          <label className="flex flex-col gap-1.5 text-sm">
            <span className="font-semibold text-ink-soft">{t("desk.amount")}</span>
            <input
              inputMode="decimal"
              value={amount}
              onChange={(event) => setAmount(event.target.value)}
              className="w-28 rounded-field border border-line px-3 py-2"
              required
            />
          </label>
          <label className="flex flex-col gap-1.5 text-sm">
            <span className="font-semibold text-ink-soft">{t("desk.method")}</span>
            <select
              value={method}
              onChange={(event) => setMethod(event.target.value as "cash" | "card" | "transfer")}
              className="rounded-field border border-line px-3 py-2"
            >
              <option value="cash">{t("desk.methods.cash")}</option>
              <option value="card">{t("desk.methods.card")}</option>
              <option value="transfer">{t("desk.methods.transfer")}</option>
            </select>
          </label>
          <button type="submit" disabled={pending} className={buttonClass("primary", "sm")}>
            {t("desk.collect")}
          </button>
          <span className="text-xs text-ink-muted">
            <span className="ltr-island num">{(obligation.remaining_minor / 100).toFixed(2)} {obligation.currency}</span>
          </span>
        </form>
      ) : null}

      {said !== null ? <Alert tone="info">{said}</Alert> : null}
    </div>
  );
}
