"use client";

/** How often the board asks again. Named once, so the sentence and the timer agree. */
const REFRESH_SECONDS = 30;

import clsx from "clsx";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useRef, useState, useTransition } from "react";

import {
  cancelAppointment,
  collectPayment,
  issuePass,
  loadAppointments,
  loadObligation,
  transitionAppointment,
  type DeskAppointment,
  type Obligation,
} from "@/lib/actions/appointments";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { BookingMessage } from "./booking-message";
import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

type Action = "check-in" | "start" | "complete" | "no-show";

const STATUS_TABS = [
  "",
  "confirmed",
  "checked_in",
  "in_progress",
  "completed",
  "no_show",
] as const;

/** Which staff action each state allows. The API refuses anything else, so the board
 * never offers a button that would only come back refused. */
const NEXT_ACTIONS: Record<string, Action[]> = {
  confirmed: ["check-in", "no-show"],
  checked_in: ["start"],
  in_progress: ["complete"],
};

const ACTION_LABEL: Record<Action, MessageKey> = {
  "check-in": "desk.checkIn",
  start: "desk.start",
  complete: "desk.complete",
  "no-show": "desk.noShow",
};

const TONE: Record<string, "neutral" | "ok" | "warn" | "danger" | "info"> = {
  confirmed: "info",
  checked_in: "ok",
  in_progress: "ok",
  completed: "neutral",
  no_show: "danger",
  cancelled: "danger",
  pending_approval: "warn",
  awaiting_payment: "warn",
};

function timeOf(value: string): string {
  // The API answers in the clinic's own wall clock.
  return value.slice(11, 16);
}

export function AppointmentsBoard({
  provider,
  locale,
  branches,
  doctors,
  initial,
  today,
}: {
  provider: string;
  locale: Locale;
  branches: Array<{ id: string; name: string }>;
  doctors: Array<{ id: string; name: string }>;
  initial: { appointments: DeskAppointment[]; total: number };
  today: string;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [day, setDay] = useState(today);
  const [status, setStatus] = useState<string>("");
  const [branch, setBranch] = useState("");
  const [doctor, setDoctor] = useState("");
  const [term, setTerm] = useState("");
  const [rows, setRows] = useState<DeskAppointment[]>(initial.appointments);
  const [total, setTotal] = useState(initial.total);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [pass, setPass] = useState<{ id: string; code: string } | null>(null);
  const [collecting, setCollecting] = useState<string | null>(null);
  const [obligation, setObligation] = useState<Obligation | null>(null);
  const [amount, setAmount] = useState("");
  const [method, setMethod] = useState<"cash" | "card" | "transfer">("cash");

  function refresh(next?: { day?: string; status?: string; branch?: string; doctor?: string; term?: string }) {
    const query = {
      day: next?.day ?? day,
      status: next?.status ?? status,
      branch: next?.branch ?? branch,
      doctor: next?.doctor ?? doctor,
      term: next?.term ?? term,
    };

    start(async () => {
      const result = await loadAppointments({
        provider,
        from: query.day,
        to: query.day,
        status: query.status,
        branch: query.branch,
        doctor: query.doctor,
        q: query.term,
      });

      if (!result.ok) {
        setError(result.message === "unreachable" ? t("error.unreachable") : t("error.failed"));

        return;
      }

      setError(null);
      setRows(result.appointments);
      setTotal(result.total);
    });
  }

  // A patient booking from the app closes a slot on the same rows this board reads, so
  // the board asks again on its own: every 30 seconds while the tab is visible, and the
  // moment the tab comes back into view.
  const refreshRef = useRef(refresh);
  refreshRef.current = refresh;

  useEffect(() => {
    const tick = () => {
      if (document.visibilityState === "visible") {
        refreshRef.current();
      }
    };

    const timer = window.setInterval(tick, REFRESH_SECONDS * 1000);
    document.addEventListener("visibilitychange", tick);
    window.addEventListener("focus", tick);

    return () => {
      window.clearInterval(timer);
      document.removeEventListener("visibilitychange", tick);
      window.removeEventListener("focus", tick);
    };
  }, []);

  function act(appointment: DeskAppointment, action: Action) {
    start(async () => {
      const result = await transitionAppointment(provider, appointment.id, action);

      if (!result.ok) {
        setError(t("desk.actionFailed"));
        refresh();

        return;
      }

      setError(null);
      setMessage(t("desk.updated"));
      refresh();
    });
  }

  function cancel(appointment: DeskAppointment) {
    if (!window.confirm(t("desk.cancelConfirm"))) {
      return;
    }

    start(async () => {
      const result = await cancelAppointment(appointment.id);

      if (!result.ok) {
        setError(t("desk.actionFailed"));

        return;
      }

      setError(null);
      setMessage(t("desk.updated"));
      refresh();
    });
  }

  function openCollect(appointment: DeskAppointment) {
    setCollecting(appointment.id);
    setObligation(null);
    setAmount("");

    start(async () => {
      const result = await loadObligation(provider, appointment.id);

      if (!result.ok) {
        setError(result.message === "failed" ? t("desk.noFinance") : t("error.failed"));

        return;
      }

      if (result.obligation === null || result.obligation === undefined) {
        setError(t("desk.noObligation"));
        setCollecting(null);

        return;
      }

      setError(null);
      setObligation(result.obligation);
      setAmount((result.obligation.remaining_minor / 100).toFixed(2));
    });
  }

  function collect(appointment: DeskAppointment) {
    if (obligation === null) {
      return;
    }

    const minor = Math.round(Number(amount.replace(",", ".")) * 100);

    if (!Number.isFinite(minor) || minor <= 0) {
      setError(t("desk.collectFailed"));

      return;
    }

    start(async () => {
      const result = await collectPayment(provider, obligation.id, { amountMinor: minor, method });

      if (!result.ok) {
        setError(result.message === "failed" ? t("desk.noFinance") : t("desk.collectFailed"));

        return;
      }

      setError(null);
      setMessage(t("desk.collected"));
      setCollecting(null);
      setObligation(null);
      refresh();
    });
  }

  function issue(appointment: DeskAppointment) {
    start(async () => {
      const result = await issuePass(provider, appointment.id);

      if (!result.ok || result.code === undefined) {
        setError(t("desk.actionFailed"));

        return;
      }

      setError(null);
      setPass({ id: appointment.id, code: result.code });
    });
  }

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      <Card className="flex flex-col gap-3 p-4" aria-busy={pending}>
        <div className="flex flex-wrap items-end gap-2">
          <label className="flex flex-col gap-1 text-xs text-ink-muted">
            {t("desk.day")}
            <input
              type="date"
              value={day}
              onChange={(event) => {
                setDay(event.target.value);
                refresh({ day: event.target.value });
              }}
              className={clsx(inputClass, "w-40")}
            />
          </label>

          {branches.length > 1 ? (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("desk.branch")}
              <select
                value={branch}
                onChange={(event) => {
                  setBranch(event.target.value);
                  refresh({ branch: event.target.value });
                }}
                className={clsx(inputClass, "w-44")}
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

          {doctors.length > 0 ? (
            <label className="flex flex-col gap-1 text-xs text-ink-muted">
              {t("desk.doctor")}
              <select
                value={doctor}
                onChange={(event) => {
                  setDoctor(event.target.value);
                  refresh({ doctor: event.target.value });
                }}
                className={clsx(inputClass, "w-48")}
              >
                <option value="">{t("desk.all")}</option>
                {doctors.map((item) => (
                  <option key={item.id} value={item.id}>
                    {item.name}
                  </option>
                ))}
              </select>
            </label>
          ) : null}

          <form
            className="flex flex-1 items-end gap-2"
            onSubmit={(event) => {
              event.preventDefault();
              refresh();
            }}
          >
            <label className="flex min-w-40 flex-1 flex-col gap-1 text-xs text-ink-muted">
              {t("desk.search")}
              <input
                value={term}
                onChange={(event) => setTerm(event.target.value)}
                className={inputClass}
                inputMode="search"
              />
            </label>
            <button type="submit" className={buttonClass("secondary", "sm")} disabled={pending}>
              {t("desk.searchGo")}
            </button>
          </form>
        </div>

        <div className="flex flex-wrap gap-1.5">
          {STATUS_TABS.map((tab) => (
            <button
              key={tab === "" ? "all" : tab}
              type="button"
              onClick={() => {
                setStatus(tab);
                refresh({ status: tab });
              }}
              aria-pressed={status === tab}
              className={clsx(
                "rounded-field border px-2.5 py-1.5 text-xs",
                status === tab ? "border-brand bg-brand-tint font-semibold text-brand" : "border-line text-ink-soft",
              )}
            >
              {tab === "" ? t("desk.all") : t(`desk.statuses.${tab}` as MessageKey)}
            </button>
          ))}
          <span className="ms-auto self-center text-xs text-ink-muted">
            {t("desk.count", { count: total })} · {t("desk.autoRefresh", { seconds: REFRESH_SECONDS })}
          </span>
        </div>
      </Card>

      {rows.length === 0 ? (
        <Card className="p-6 text-center text-sm text-ink-soft">{t("desk.empty")}</Card>
      ) : (
        <div className="flex flex-col gap-2">
          {rows.map((appointment) => {
            const actions = NEXT_ACTIONS[appointment.status] ?? [];
            const closed = appointment.status === "completed" || appointment.status === "cancelled" || appointment.status === "no_show";

            return (
              <Card key={appointment.id} className="relative flex flex-col gap-2 p-3 transition-colors hover:border-brand/40 hover:bg-brand-tint/30">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="w-14 shrink-0 text-base font-bold num">{timeOf(appointment.starts_at)}</span>

                  <span className="min-w-0 flex-1">
                    {/* The row opens the visit; the actions below stay above it. */}
                    <Link
                      href={`/app/visit/${appointment.id}`}
                      className="block truncate text-sm font-semibold after:absolute after:inset-0 after:rounded-field after:content-[''] hover:text-brand hover:underline"
                    >
                      {appointment.patient_name ?? "—"}
                    </Link>
                    <span className="block truncate text-xs text-ink-muted">
                      <span className="ltr-island">{appointment.patient_phone ?? t("desk.noPhone")}</span>
                      {appointment.booking_reference !== null ? ` · ${appointment.booking_reference}` : ""}
                    </span>
                  </span>

                  <Badge tone={TONE[appointment.status] ?? "neutral"}>
                    {t(`desk.statuses.${appointment.status}` as MessageKey) === `desk.statuses.${appointment.status}`
                      ? appointment.status
                      : t(`desk.statuses.${appointment.status}` as MessageKey)}
                  </Badge>

                  {appointment.payment_state !== null ? (
                    <Badge tone={appointment.payment_state === "paid" ? "ok" : "warn"}>
                      {t(`desk.payments.${appointment.payment_state}` as MessageKey) ===
                      `desk.payments.${appointment.payment_state}`
                        ? appointment.payment_state
                        : t(`desk.payments.${appointment.payment_state}` as MessageKey)}
                    </Badge>
                  ) : null}
                </div>

                <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-muted">
                  <span>{appointment.service_name ?? "—"}</span>
                  <span aria-hidden="true">·</span>
                  <span>{appointment.doctor_name ?? "—"}</span>
                  {appointment.branch_name !== null ? (
                    <>
                      <span aria-hidden="true">·</span>
                      <span>{appointment.branch_name}</span>
                    </>
                  ) : null}
                  <span aria-hidden="true">·</span>
                  <span className="num ltr-island">
                    {(appointment.price_minor / 100).toFixed(2)} {appointment.currency}
                  </span>
                </div>

                {!closed ? (
                  <div className="relative z-10 flex flex-wrap gap-1.5">
                    {actions.map((action) => (
                      <button
                        key={action}
                        type="button"
                        disabled={pending}
                        onClick={() => act(appointment, action)}
                        className={clsx(
                          action === "no-show" ? buttonClass("secondary", "sm") : buttonClass("primary", "sm"),
                        )}
                      >
                        {t(ACTION_LABEL[action])}
                      </button>
                    ))}

                    {appointment.status === "confirmed" ? (
                      <button
                        type="button"
                        disabled={pending}
                        onClick={() => issue(appointment)}
                        className={buttonClass("secondary", "sm")}
                      >
                        {t("desk.pass")}
                      </button>
                    ) : null}

                    {appointment.payment_state !== "paid" ? (
                      <button
                        type="button"
                        disabled={pending}
                        onClick={() => openCollect(appointment)}
                        className={buttonClass("secondary", "sm")}
                      >
                        {t("desk.collect")}
                      </button>
                    ) : null}

                    <button
                      type="button"
                      disabled={pending}
                      onClick={() => cancel(appointment)}
                      className={buttonClass("ghost", "sm")}
                    >
                      {t("desk.cancel")}
                    </button>
                  </div>
                ) : null}

                <BookingMessage appointment={appointment} locale={locale} />

                {pass !== null && pass.id === appointment.id ? (
                  <p className="rounded-field bg-line-soft px-2 py-1.5 text-sm">
                    {t("desk.passIssued", { code: pass.code })}
                  </p>
                ) : null}

                {collecting === appointment.id && obligation !== null ? (
                  <div className="flex flex-wrap items-end gap-2 rounded-field border border-line p-2.5">
                    <span className="text-xs text-ink-muted">
                      {t("desk.remaining")}:{" "}
                      <strong className="num ltr-island">
                        {(obligation.remaining_minor / 100).toFixed(2)} {obligation.currency}
                      </strong>
                    </span>
                    <label className="flex flex-col gap-1 text-xs text-ink-muted">
                      {t("desk.amount")}
                      <input
                        value={amount}
                        onChange={(event) => setAmount(event.target.value)}
                        inputMode="decimal"
                        dir="ltr"
                        className={clsx(inputClass, "w-28")}
                      />
                    </label>
                    <label className="flex flex-col gap-1 text-xs text-ink-muted">
                      {t("desk.method")}
                      <select
                        value={method}
                        onChange={(event) => setMethod(event.target.value as "cash" | "card" | "transfer")}
                        className={inputClass}
                      >
                        <option value="cash">{t("desk.methods.cash")}</option>
                        <option value="card">{t("desk.methods.card")}</option>
                        <option value="transfer">{t("desk.methods.transfer")}</option>
                      </select>
                    </label>
                    <button
                      type="button"
                      disabled={pending}
                      onClick={() => collect(appointment)}
                      className={buttonClass("primary", "sm")}
                    >
                      {t("desk.collected")}
                    </button>
                    <button
                      type="button"
                      disabled={pending}
                      onClick={() => {
                        setCollecting(null);
                        setObligation(null);
                      }}
                      className={buttonClass("ghost", "sm")}
                    >
                      {t("common.cancel")}
                    </button>
                  </div>
                ) : null}
              </Card>
            );
          })}
        </div>
      )}
    </div>
  );
}
