"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import { bookForPatient, createPatient, linkPatient, searchPatients, type DeskAppointment, type DeskPatient } from "@/lib/actions/appointments";
import { translator, type Locale } from "@/lib/i18n";

import { BookingMessage } from "./booking-message";
import { BookingPicker, type OfferingChoice } from "./booking-picker";
import { Alert, Card, buttonClass, inputClass } from "./ui";

/** Booking a visit for a patient, at the desk.
 *
 * Two steps in one screen: who the visit is for, then when it is. The patient is either
 * found in the centre's own records or registered on the spot, and the picker then
 * books against that patient. */
export function DeskBooking({
  provider,
  locale,
  offerings,
}: {
  provider: string;
  locale: Locale;
  offerings: OfferingChoice[];
}) {
  const t = translator(locale);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [term, setTerm] = useState("");
  const [results, setResults] = useState<DeskPatient[]>([]);
  const [searched, setSearched] = useState(false);
  const [patient, setPatient] = useState<DeskPatient | null>(null);
  const [newName, setNewName] = useState("");
  const [newPhone, setNewPhone] = useState("");
  // A number the platform knows but this clinic has never seen: the desk verifies the
  // person first, and only then is the record linked and its name shown.
  const [awaitingLink, setAwaitingLink] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [confirmation, setConfirmation] = useState<DeskAppointment | null>(null);
  const [booked, setBooked] = useState<string | null>(null);

  function search() {
    start(async () => {
      const found = await searchPatients(provider, term);
      setResults(found);
      setSearched(true);
    });
  }

  function register() {
    start(async () => {
      const result = await createPatient(provider, { name: newName, phone: newPhone });

      if (result.requiresLink === true) {
        setError(null);
        setMessage(null);
        setAwaitingLink(newPhone.trim());

        return;
      }

      if (!result.ok || result.patient === undefined) {
        setError(t("desk.patientFailed"));

        return;
      }

      setError(null);
      setMessage(result.existing === true ? t("desk.existingPatient") : null);
      setPatient(result.patient);
    });
  }

  function link() {
    if (awaitingLink === null) {
      return;
    }

    start(async () => {
      const result = await linkPatient(provider, awaitingLink);

      if (!result.ok || result.patient === undefined) {
        setError(t("desk.patientFailed"));

        return;
      }

      setError(null);
      setAwaitingLink(null);
      setMessage(t("desk.linked"));
      setPatient(result.patient);
    });
  }

  if (patient !== null) {
    return (
      <div className="flex flex-col gap-4">
        <Card className="flex flex-wrap items-center gap-3 p-3">
          <span className="text-sm">
            {t("desk.bookingFor", { name: patient.name ?? "—" })}
            {patient.phone !== null ? (
              <span className="ms-2 text-xs text-ink-muted ltr-island">{patient.phone}</span>
            ) : null}
          </span>
          <button
            type="button"
            className={buttonClass("ghost", "sm")}
            onClick={() => {
              setPatient(null);
              setBooked(null);
              setConfirmation(null);
            }}
          >
            {t("desk.changePatient")}
          </button>
          {booked !== null ? (
            <button
              type="button"
              className={buttonClass("secondary", "sm")}
              onClick={() => router.push("/app/appointments")}
            >
              {t("desk.title")}
            </button>
          ) : null}
        </Card>

        {error !== null ? <Alert tone="danger">{error}</Alert> : null}
        {booked !== null ? <Alert tone="info">{t("desk.booked", { reference: booked })}</Alert> : null}

        {confirmation !== null ? <BookingMessage appointment={confirmation} locale={locale} /> : null}

        <BookingPicker
          offerings={offerings}
          locale={locale}
          onBook={async (slotId, branchId) => {
            const result = await bookForPatient(provider, { slotId, patientId: patient.id, branchId });

            if (result.ok) {
              setBooked(result.reference ?? "");
              setConfirmation(result.confirmation ?? null);
            }

            return { ok: result.ok, reference: result.reference, message: result.message };
          }}
        />
      </div>
    );
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      <Card className="flex flex-col gap-3 p-4">
        <form
          className="flex flex-wrap items-end gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            search();
          }}
        >
          <label className="flex min-w-48 flex-1 flex-col gap-1 text-xs text-ink-muted">
            {t("desk.searchPatients")}
            <input
              value={term}
              onChange={(event) => setTerm(event.target.value)}
              className={inputClass}
              placeholder={t("desk.patientSearch")}
            />
          </label>
          <button type="submit" className={buttonClass("secondary", "sm")} disabled={pending}>
            {t("desk.searchGo")}
          </button>
        </form>

        {searched && results.length === 0 ? (
          <p className="text-sm text-ink-soft">{t("desk.noPatients")}</p>
        ) : null}

        {results.length > 0 ? (
          <ul className="flex flex-col gap-1.5">
            {results.map((item) => (
              <li key={item.id} className="flex items-center gap-2 rounded-field border border-line px-2.5 py-2">
                <span className="min-w-0 flex-1">
                  <span className="block truncate text-sm font-semibold">{item.name ?? "—"}</span>
                  <span className="block text-xs text-ink-muted ltr-island">{item.phone ?? t("desk.noPhone")}</span>
                </span>
                <button type="button" className={buttonClass("primary", "sm")} onClick={() => setPatient(item)}>
                  {t("desk.choosePatient")}
                </button>
              </li>
            ))}
          </ul>
        ) : null}
      </Card>

      {awaitingLink !== null ? (
        <Card className="flex flex-col gap-2 border-warn p-4">
          <h2 className="text-base font-semibold">{t("desk.linkTitle")}</h2>
          <p className="text-sm text-ink-soft">{t("desk.linkBody")}</p>
          <div className="flex flex-wrap gap-1.5">
            <button type="button" disabled={pending} onClick={link} className={buttonClass("primary", "sm")}>
              {t("desk.linkConfirm")}
            </button>
            <button
              type="button"
              disabled={pending}
              onClick={() => setAwaitingLink(null)}
              className={buttonClass("ghost", "sm")}
            >
              {t("common.cancel")}
            </button>
          </div>
        </Card>
      ) : null}

      <Card className="flex flex-col gap-3 p-4">
        <div>
          <h2 className="text-base font-semibold">{t("desk.newPatient")}</h2>
          <p className="mt-1 text-sm text-ink-soft">{t("desk.newPatientHint")}</p>
        </div>

        <form
          className="flex flex-wrap items-end gap-2"
          onSubmit={(event) => {
            event.preventDefault();
            register();
          }}
        >
          <label className="flex min-w-40 flex-1 flex-col gap-1 text-xs text-ink-muted">
            {t("desk.patientName")}
            <input value={newName} onChange={(event) => setNewName(event.target.value)} className={inputClass} required />
          </label>
          <label className="flex min-w-36 flex-col gap-1 text-xs text-ink-muted">
            {t("desk.patientPhone")}
            <input
              value={newPhone}
              onChange={(event) => setNewPhone(event.target.value)}
              className={inputClass}
              inputMode="tel"
              dir="ltr"
            />
          </label>
        </form>

        <div className="flex justify-end border-t border-line-soft pt-3">
          <button
            type="button"
            onClick={register}
            className={buttonClass("primary", "sm")}
            disabled={pending || newName.trim() === ""}
          >
            {t("desk.createPatient")}
          </button>
        </div>
      </Card>
    </div>
  );
}
