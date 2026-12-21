"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import { transitionAppointment } from "@/lib/actions/appointments";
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

  const actions = NEXT_ACTIONS[status] ?? [];

  if (actions.length === 0) {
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
    </div>
  );
}
