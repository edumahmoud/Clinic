"use client";

import { VISIT_COUNT, counted, visitState } from "@/lib/format";
import Link from "next/link";
import { useEffect, useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { useSession } from "@/components/session";
import {
  correctMedicalRecord,
  correctPrescription,
  useMedicalOrders,
  useMedicalRecord,
  useCentre,
  useCatalogue,
  send,
  approvePrescription,
  usePrescriptions,
  writeMedicalRecord,
  writePrescription,
  type Prescription,
  type PrescriptionBody,
} from "@/lib/centre";
import { Check, Plus } from "lucide-react";
import { time12 } from "@/lib/format";
import { RecordAttachments } from "@/components/record-attachments";
import { useRecordAttachments } from "@/lib/attachments";
import { useProviderPatient, useTodayVisits, type Visit } from "@/lib/visits";
import { recordTarget, recordsScope, writesThisVisit } from "@/lib/records-scope";

const ORDER_LABEL: Record<string, string> = {
  lab: "تحليل",
  imaging: "أشعة",
  procedure: "إجراء",
};

const ORDER_TONE: Record<string, "sky" | "violet" | "amber"> = {
  lab: "sky",
  imaging: "violet",
  procedure: "amber",
};

/**
 * Today's clinical notes, one visit at a time.
 *
 * The API answers a record per appointment, not a list of records, so the left column is
 * the day's visits and the right column is the note of the visit that was opened. Writing
 * a note is closed on the server while the clinical wording waits for the clinical lead
 * (gate G-05), so this screen reads and does not offer a form it could not save.
 */
export default function RecordsPage() {
  const { providerId, branchId, profile } = useSession();
  const { visits, state, staleSince, reload } = useTodayVisits(providerId, branchId);
  const [selected, setSelected] = useState<string | null>(null);

  // A screen that was sent to a visit opens that visit: the doctor pressed start on it,
  // so the note, the files and the prescription are about that visit and not about
  // whichever row the list would have chosen. Read from the address rather than a hook,
  // so the page stays prerenderable, and cleared once it has been honoured so a reload
  // does not keep dragging the screen back.
  useEffect(() => {
    if (typeof window === "undefined") return;

    const wanted = new URLSearchParams(window.location.search).get("visit");
    if (wanted === null || wanted === "") return;

    setSelected(wanted);
    window.history.replaceState(null, "", "/app/records");
  }, []);

  // A doctor's screen is their own visits, and nothing else: the note is the visit's own
  // doctor's to write, the server refuses anyone else, and a list that opens on somebody
  // else's visit shows a read-only screen to the one person who could have written it.
  const doctorProfileId = profile?.doctorProfileId ?? null;
  // The rule lives in `lib/records-scope.js` so a test can hold it to account.
  const mine = recordsScope(visits, doctorProfileId) as Visit[];

  // The visit the screen was sent to, if it is one this member may see; otherwise the
  // screen's own first choice.
  const current =
    recordTarget(mine, selected) ??
    mine.find((visit) => visit.status === "completed")?.id ??
    mine[0]?.id ??
    null;
  const { record, history, state: recordState, reload: reloadRecord } = useMedicalRecord(providerId, current);
  // The attachments belong to the note, so they are read for the note that is open.
  const { attachments, reload: reloadAttachments } = useRecordAttachments(providerId, record?.id ?? null);
  // A note is the visit's own doctor's to write, and the API is the one that decides: the
  // console keys off the visit's doctor being the signed-in one, and shows the server's
  // own sentence when it refuses. There is no gate switch to pre-check here.
  const [form, setForm] = useState<"new" | "correct" | null>(null);
  const [ending, setEnding] = useState(false);
  const [diagnosis, setDiagnosis] = useState("");
  const [notes, setNotes] = useState("");
  const [saving, setSaving] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const { orders } = useMedicalOrders(providerId, current);
  const visit = mine.find((row) => row.id === current);
  const ownVisit = writesThisVisit(visit, doctorProfileId);
  // A visit that is over is a record, not a draft. Its doctor reads it and writes nothing:
  // not his own earlier visit, and not a colleague's. A change to it is a correction, made
  // from the visit being worked on, and the old words stay as they were.
  const visitOpen =
    visit !== undefined &&
    !["completed", "no_show", "cancelled_by_patient", "cancelled_by_provider", "rescheduled"].includes(visit.status);
  const mayWrite = ownVisit && visitOpen;

  // The end of the visit is the doctor's own act, on the doctor's own route: the API
  // refuses anyone else, and refuses a visit that has not started.
  const endVisit = async (): Promise<void> => {
    if (providerId === null || current === null) return;

    setEnding(true);
    setFailure(null);

    try {
      await send(`me/doctor/appointments/${encodeURIComponent(current)}/confirm`, "POST", { action: "complete" });
      reload();
      reloadRecord();
    } catch (problem) {
      setFailure(problem instanceof Error ? problem.message : "تعذر إنهاء الزيارة");
    } finally {
      setEnding(false);
    }
  };

  const save = async (): Promise<void> => {
    if (providerId === null || current === null) return;
    if (diagnosis.trim() === "" && notes.trim() === "") {
      setFailure("اكتب التشخيص أو الملاحظة قبل الحفظ.");

      return;
    }

    setSaving(true);
    setFailure(null);

    try {
      if (form === "correct" && record !== null) {
        await correctMedicalRecord(providerId, record.id, { diagnosis: diagnosis.trim(), notes: notes.trim() });
      } else {
        await writeMedicalRecord(providerId, current, { diagnosis: diagnosis.trim(), notes: notes.trim() });
      }

      setForm(null);
      setDiagnosis("");
      setNotes("");
      reloadRecord();
    } catch (error) {
      // The API's own Arabic sentence, where the action was.
      setFailure(error instanceof Error && error.message !== "" ? error.message : "لم تُحفظ الملاحظة.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="page-enter">
      {/* A day's notes: the visits on one side, the note on the other, both on the same
          plane with rules between rows. Nothing here is a card. */}
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">السجلات الطبية</h1>
          <span className="text-[12px] tabular-nums text-[var(--muted)]">
            {state === "loading" ? "جارٍ التحميل" : counted(mine.length, VISIT_COUNT)}
          </span>
        </div>
      </header>

      <DataNotice state={state} staleSince={staleSince} onRetry={reload} what="زيارات اليوم" />

      <div className="grid gap-6 xl:grid-cols-12 [&>*]:min-w-0">
        {/* Two columns, each scrolling on its own: the day's visits on one side and the
            opened note on the other. A clinical note is a document and a day can hold ten
            visits, so the page itself does not grow past the fold. */}
        <section className="xl:col-span-4 xl:max-h-[calc(100vh-150px)] xl:overflow-y-auto">
          {mine.length === 0 ? (
            <p className="border-b border-[var(--line-soft)] py-6 text-[14px] text-[var(--muted)]">لا زيارات في هذا اليوم.</p>
          ) : (
            <ul>
              {mine.map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    onClick={() => setSelected(row.id)}
                    aria-current={row.id === current ? "true" : undefined}
                    className={`flex min-h-11 w-full flex-col justify-center gap-0.5 border-b border-[var(--line-soft)] px-2 py-1.5 text-start ${
                      row.id === current ? "border-s-2 border-s-[var(--ink)] bg-[var(--wash)]" : "border-s-2 border-s-transparent hover:bg-[var(--wash)]"
                    }`}
                  >
                    <span className="flex items-baseline gap-2">
                      <span className="w-[52px] shrink-0 whitespace-nowrap text-[12px] tabular-nums text-[var(--muted)]">
                        {time12(row.time)}
                      </span>
                      <span className="min-w-0 flex-1 truncate text-[14px] text-[var(--ink)]">{row.patientName}</span>
                    </span>
                    <span className="flex items-baseline gap-2 ps-[60px]">
                      <span className="min-w-0 flex-1 truncate text-[12px] text-[var(--muted)]">{row.doctorName}</span>
                      <span className="shrink-0 text-[12px] text-[var(--muted)]">{visitState(row.status).label}</span>
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="xl:col-span-8 xl:max-h-[calc(100vh-150px)] xl:overflow-y-auto">
          {visit === undefined ? (
            <p className="border-b border-[var(--line-soft)] py-6 text-[14px] text-[var(--muted)]">اختر زيارة لتقرأ ملاحظتها.</p>
          ) : (
            <>
              <div className="flex max-w-[680px] flex-wrap items-baseline gap-x-3 gap-y-1 border-b border-[var(--line)] pb-3">
                {/* The patient's name is the way to the rest of them: a visit is one
                    page of a file, and the doctor reading it is the one who needs the
                    other pages. */}
                <Link
                  href={`/app/patients/${encodeURIComponent(visit.patientId)}/medical-file`}
                  className="text-[15px] font-semibold text-[var(--brand)] underline decoration-[var(--brand)]/40 underline-offset-2 hover:decoration-[var(--brand)]"
                >
                  {visit.patientName}
                </Link>
                <p className="text-[12px] text-[var(--muted)]">
                  {visit.doctorName} · {visit.serviceName} · {time12(visit.time)}
                </p>
                <p className="text-[12px] tabular-nums text-[var(--muted)]">{visit.ref}</p>
                <span className="text-[12px] text-[var(--muted)]">{visitState(visit.status).label}</span>
                {/* The visit ends where the note ends: the doctor finishes the note and
                    closes the visit on the same screen, instead of hunting for the row in
                    the day list. The API decides - the visit's own doctor, and a visit
                    that is in the clinic. */}
                {ownVisit && visit.status === "in_progress" ? (
                  <button
                    type="button"
                    className="btn btn-primary btn-sm ms-auto"
                    disabled={ending}
                    onClick={() => void endVisit()}
                  >
                    <Check size={14} /> إنهاء الزيارة
                  </button>
                ) : null}
              </div>

              {recordState === "loading" ? (
                <p className="border-b border-[var(--line-soft)] py-6 text-[12px] text-[var(--muted)]">جارٍ تحميل الملاحظة…</p>
              ) : record === null && form !== "new" ? (
                <div className="flex flex-wrap items-baseline gap-3 border-b border-[var(--line-soft)] py-6">
                  <p className="text-[14px] text-[var(--muted)]">لا ملاحظة مسجّلة لهذه الزيارة.</p>
                  {mayWrite ? (
                    <button type="button" onClick={() => setForm("new")} className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
                      اكتب ملاحظة الزيارة
                    </button>
                  ) : null}
                </div>
              ) : form === "new" ? (
                <NoteForm
                  diagnosis={diagnosis}
                  notes={notes}
                  onDiagnosis={setDiagnosis}
                  onNotes={setNotes}
                  failure={failure}
                  saving={saving}
                  label="الملاحظة التي تكتبها"
                  action="حفظ الملاحظة"
                  onCancel={() => {
                    setForm(null);
                    setFailure(null);
                  }}
                  onSave={() => void save()}
                />
              ) : record === null ? null : (
                <div className="max-w-[680px]">
                  {/* Two blocks, named: what is recorded, and - when the form is open -
                      what is being added. The same two words over both left the reader to
                      work out which text was already the record. */}
                  <p className="border-b border-[var(--line)] pb-1 pt-3 text-[12px] font-semibold text-[var(--muted-strong)]">الملاحظة الحالية</p>
                  <div className="border-b border-[var(--line-soft)] py-3">
                    <p className="mb-1 text-[12px] font-semibold text-[var(--muted)]">التشخيص</p>
                    <p className="text-[14px] leading-6 text-[var(--ink)]">{record.diagnosis ?? "لم يُكتب تشخيص."}</p>
                  </div>
                  <div className="border-b border-[var(--line-soft)] py-3">
                    <p className="mb-1 text-[12px] font-semibold text-[var(--muted)]">الملاحظات</p>
                    <p className="text-[14px] leading-6 text-[var(--ink)]">{record.notes ?? "لا ملاحظات."}</p>
                  </div>
                  <RecordAttachments
                    providerId={providerId ?? ""}
                    recordId={record.id}
                    attachments={attachments}
                    canAdd={mayWrite}
                    onChanged={reloadAttachments}
                  />
                  {history.length > 1 ? (
                    <p className="py-2 text-[12px] text-[var(--muted)]">
                      عُدّلت {history.length - 1} مرة. الأصل محفوظ كما كُتب، وكل تصحيح يضاف بعده.
                    </p>
                  ) : null}
                  {mayWrite && form !== "correct" ? (
                    <button
                      type="button"
                      onClick={() => {
                        setForm("correct");
                        setDiagnosis(record.diagnosis ?? "");
                        setNotes(record.notes ?? "");
                        setFailure(null);
                      }}
                      className="mt-2 text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
                    >
                      تصحيح الملاحظة
                    </button>
                  ) : null}
                  {form === "correct" ? (
                    <NoteForm
                      diagnosis={diagnosis}
                      notes={notes}
                      onDiagnosis={setDiagnosis}
                      onNotes={setNotes}
                      failure={failure}
                      saving={saving}
                      label="التصحيح الذي تضيفه"
                      action="أضف التصحيح"
                      onCancel={() => {
                        setForm(null);
                        setFailure(null);
                      }}
                      onSave={() => void save()}
                    />
                  ) : null}
                </div>
              )}

              <PrescriptionBlock
                providerId={providerId}
                appointmentId={visit.id}
                ownVisit={mayWrite}
                patientId={visit.patientId}
                patientName={visit.patientName}
                doctorId={visit.doctorId}
                doctorName={visit.doctorName}
                visitRef={visit.ref}
                visitDate={visit.date}
                visitTime={visit.time}
                diagnosis={record?.diagnosis ?? null}
              />

              <div className="mt-4 max-w-[680px]">
                <p className="mb-1 text-[12px] font-semibold text-[var(--muted)]">ما طلبه الطبيب</p>
                {orders.length === 0 ? (
                  <p className="border-b border-[var(--line-soft)] py-3 text-[12px] text-[var(--muted)]">لا طلبات على هذه الزيارة.</p>
                ) : (
                  <ul>
                    {orders.map((order) => (
                      <li key={order.id} className="flex min-h-9 items-baseline gap-2 border-b border-[var(--wash)] py-1.5">
                        {/* A type the console has no Arabic for prints nothing: an English
                            enum inside an Arabic row is worse than the missing word. */}
                        <span className="shrink-0 text-[12px] text-[var(--muted)]">{ORDER_LABEL[order.type] ?? ""}</span>
                        <span className="min-w-0 text-[12px] text-[var(--ink)]">{order.title}</span>
                        <span className="shrink-0 text-[12px] text-[var(--muted)]">{order.status === "requested" ? "مطلوب" : ""}</span>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            </>
          )}
        </section>
      </div>

      {/* The old line said this screen was for reading and notes came from the doctor's
          app. It is not true any more, and a screen that tells a doctor he cannot write on
          it while offering him the form is the worst kind of stale sentence. */}
    </div>
  );
}

/**
 * The note's own two fields, written once and amended by appending.
 *
 * There is no signature on a note and no edit: the API keeps one note per visit and adds
 * a correction beside it, so the form offers «تصحيح» and never «تعديل».
 */
function NoteForm({
  diagnosis,
  notes,
  onDiagnosis,
  onNotes,
  failure,
  saving,
  label,
  action,
  onCancel,
  onSave,
}: {
  diagnosis: string;
  notes: string;
  onDiagnosis: (value: string) => void;
  onNotes: (value: string) => void;
  failure: string | null;
  saving: boolean;
  label: string;
  action: string;
  onCancel: () => void;
  onSave: () => void;
}) {
  return (
    <div className="max-w-[680px] border-b border-[var(--line-soft)] py-3">
      <p className="mb-2 border-b border-[var(--line)] pb-1 text-[12px] font-semibold text-[var(--muted-strong)]">{label}</p>
      <label className="mb-1 block text-[12px] text-[var(--muted)]" htmlFor="note-diagnosis">
        التشخيص
      </label>
      <input
        id="note-diagnosis"
        value={diagnosis}
        onChange={(event) => onDiagnosis(event.target.value)}
        maxLength={5000}
        className="mb-3 w-full border border-[var(--line-strong)] px-2.5 py-2 text-[14px] text-[var(--ink)] outline-none focus:border-[var(--muted-strong)]"
      />
      <label className="mb-1 block text-[12px] text-[var(--muted)]" htmlFor="note-notes">
        الملاحظات
      </label>
      <textarea
        id="note-notes"
        value={notes}
        onChange={(event) => onNotes(event.target.value)}
        maxLength={5000}
        rows={5}
        className="w-full border border-[var(--line-strong)] px-2.5 py-2 text-[14px] leading-6 text-[var(--ink)] outline-none focus:border-[var(--muted-strong)]"
      />
      {failure === null ? null : <p className="mt-2 text-[12px] font-semibold text-[var(--alert)]">{failure}</p>}
      <div className="mt-2 flex items-center gap-3">
        <button
          type="button"
          onClick={onSave}
          disabled={saving || (diagnosis.trim() === "" && notes.trim() === "")}
          className="rounded-[4px] bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-40"
        >
          {saving ? "جارٍ الحفظ…" : action}
        </button>
        <button type="button" onClick={onCancel} className="text-[12px] font-semibold text-[var(--muted)] hover:underline">
          إلغاء
        </button>
      </div>
    </div>
  );
}

const RX_FIELDS: { key: keyof Omit<Prescription["lines"][number], "position">; label: string; width: string }[] = [
  { key: "drugName", label: "الدواء", width: "min-w-[150px] flex-1" },
  { key: "dose", label: "الجرعة", width: "w-[86px]" },
  { key: "frequency", label: "التكرار", width: "w-[96px]" },
  { key: "duration", label: "المدة", width: "w-[80px]" },
  { key: "quantity", label: "الكمية", width: "w-[64px]" },
  { key: "route", label: "الطريق", width: "w-[76px]" },
  { key: "instructions", label: "تعليمات", width: "min-w-[120px] flex-1" },
];

const emptyLine = () => ({
  drugName: "",
  dose: "",
  frequency: "",
  duration: "",
  quantity: "",
  route: "",
  instructions: "",
});

/**
 * The visit's prescription: a script of lines, written once by the visit's own doctor and
 * amended by appending. The print is the same page with a print stylesheet, the way the
 * receipt prints - not a second document rendered on the server.
 */
function PrescriptionBlock({
  providerId,
  appointmentId,
  ownVisit,
  patientId,
  patientName,
  doctorId,
  doctorName,
  visitRef,
  visitDate,
  visitTime,
  diagnosis,
}: {
  providerId: string | null;
  appointmentId: string;
  ownVisit: boolean;
  patientId: string;
  patientName: string;
  doctorId: string;
  doctorName: string;
  visitRef: string;
  visitDate: string;
  visitTime: string;
  diagnosis: string | null;
}) {
  const { current, chain, reload } = usePrescriptions(providerId, appointmentId);
  // What a pharmacy needs on the sheet: whose script it is, how old they are, who wrote
  // it and where. Read from the API the console already has, and each part printed only
  // when the API answered it.
  const { patient } = useProviderPatient(providerId, patientId);
  const { centre } = useCentre(providerId);
  const { data: catalogue } = useCatalogue(providerId);
  const specialty = catalogue.doctors.find((one) => one.id === doctorId)?.specialty ?? "";

  const age = ((): string => {
    const born = patient?.dateOfBirth;

    if (born === undefined || born === null || born === "") return "";

    const then = new Date(born.replace(" ", "T"));
    const now = new Date();
    let years = now.getFullYear() - then.getFullYear();
    const beforeBirthday = now.getMonth() < then.getMonth() || (now.getMonth() === then.getMonth() && now.getDate() < then.getDate());

    if (beforeBirthday) years -= 1;

    return years > 0 && years < 130 ? `${years} سنة` : "";
  })();
  const [mode, setMode] = useState<"new" | "correct" | null>(null);
  const [lines, setLines] = useState<ReturnType<typeof emptyLine>[]>([emptyLine()]);
  const [instructions, setInstructions] = useState("");
  const [saving, setSaving] = useState(false);
  const [approving, setApproving] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);

  // Signing is its own act, not a side effect of saving: the doctor reads the script back
  // and signs it, and a correction after that is signed again.
  const approve = async (): Promise<void> => {
    if (providerId === null || current === null) return;

    setApproving(true);
    setFailure(null);

    try {
      await approvePrescription(providerId, current.id);
      reload();
    } catch (problem) {
      setFailure(problem instanceof Error ? problem.message : "تعذر اعتماد الروشتة");
    } finally {
      setApproving(false);
    }
  };

  const open = (which: "new" | "correct"): void => {
    setMode(which);
    setFailure(null);

    if (which === "correct" && current !== null) {
      setLines(current.lines.length === 0 ? [emptyLine()] : current.lines.map((line) => ({ ...line })));
      setInstructions(current.instructions ?? "");
    } else {
      setLines([emptyLine()]);
      setInstructions("");
    }
  };

  // A line with no drug is not a line: the API has nothing to print for it.
  const usable = lines.filter((line) => line.drugName.trim() !== "");

  const save = async (): Promise<void> => {
    if (providerId === null) return;

    const body: PrescriptionBody = {
      instructions: instructions.trim(),
      lines: usable.map((line, index) => ({
        drug_name: line.drugName.trim(),
        dose: line.dose.trim(),
        frequency: line.frequency.trim(),
        duration: line.duration.trim(),
        quantity: line.quantity.trim(),
        route: line.route.trim(),
        instructions: line.instructions.trim(),
        position: index + 1,
      })),
    };

    setSaving(true);
    setFailure(null);

    try {
      if (mode === "correct" && current !== null) {
        await correctPrescription(providerId, current.id, body);
      } else {
        await writePrescription(providerId, appointmentId, body);
      }

      setMode(null);
      reload();
    } catch (error) {
      setFailure(error instanceof Error && error.message !== "" ? error.message : "لم تُحفظ الروشتة.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="mt-4 max-w-[680px]">
      <div className="mb-1 flex items-baseline gap-3 border-b border-[var(--line)] pb-1">
        <p className="text-[12px] font-semibold text-[var(--muted-strong)]">الروشتة</p>
        {current === null ? null : (
          <button type="button" onClick={() => window.print()} className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
            طباعة
          </button>
        )}
        {current === null && ownVisit && mode === null ? (
          <button type="button" onClick={() => open("new")} className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
            اكتب الروشتة
          </button>
        ) : null}
        {current !== null && ownVisit && mode === null ? (
          <button type="button" onClick={() => open("correct")} className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
            تصحيح الروشتة
          </button>
        ) : null}
        {current !== null && current.approvedAt === null && ownVisit && mode === null ? (
          <button type="button" className="btn btn-primary btn-sm" disabled={approving} onClick={() => void approve()}>
            <Check size={14} /> اعتماد الروشتة
          </button>
        ) : null}
        {current !== null && current.approvedAt !== null ? (
          <span className="text-[12px] font-semibold text-[var(--brand)]">
            معتمدة · {time12(current.approvedAt.slice(11, 16))}
          </span>
        ) : null}
        {chain.length > 1 ? <span className="text-[12px] text-[var(--muted)]">عُدّلت {chain.length - 1} مرة</span> : null}
      </div>

      {current !== null && ownVisit && mode === null ? (
        // The add is on the screen the doctor reads, not behind the word «تصحيح»: a
        // script that already has one drug is exactly where a second one is added.
        <div className="mb-2">
          <button type="button" className="btn btn-ghost btn-sm" onClick={() => open("correct")}>
            <Plus size={14} /> أضف صنفًا
          </button>
        </div>
      ) : null}

      {current === null && mode === null ? (
        <p className="py-3 text-[12px] text-[var(--muted)]">لا روشتة على هذه الزيارة.</p>
      ) : null}

      {current !== null && mode === null ? (
        <div>
          {/* The screen names its columns the way the print does: a value with no header
              makes the reader remember the order. */}
          <div className="flex items-baseline gap-2 border-b border-[var(--line)] pb-1 text-[12px] text-[var(--muted)]">
            <span className="min-w-[150px] flex-1">الدواء</span>
            <span className="w-[86px]">الجرعة</span>
            <span className="w-[96px]">التكرار</span>
            <span className="w-[80px]">المدة</span>
            <span className="w-[64px]">الكمية</span>
            <span className="w-[76px]">الطريق</span>
            <span className="min-w-[120px] flex-1">تعليمات</span>
          </div>
          {current.lines.map((line) => (
            <div key={`${current.id}-${line.position}`} className="flex items-baseline gap-2 border-b border-[var(--wash)] py-1.5 text-[12px]">
              <span className="min-w-[150px] flex-1 text-[14px] text-[var(--ink)]">{line.drugName}</span>
              <span className="w-[86px] text-[var(--muted)]">{line.dose}</span>
              <span className="w-[96px] text-[var(--muted)]">{line.frequency}</span>
              <span className="w-[80px] text-[var(--muted)]">{line.duration}</span>
              <span className="w-[64px] tabular-nums text-[var(--muted)]">{line.quantity}</span>
              <span className="w-[76px] text-[var(--muted)]">{line.route}</span>
              <span className="min-w-[120px] flex-1 text-[var(--muted)]">{line.instructions}</span>
            </div>
          ))}
          {current.instructions === null || current.instructions === "" ? null : (
            <p className="py-2 text-[12px] leading-5 text-[var(--muted-strong)]">{current.instructions}</p>
          )}
        </div>
      ) : null}

      {mode === null ? null : (
        <div className="border-b border-[var(--line-soft)] py-3">
          <p className="mb-2 border-b border-[var(--line)] pb-1 text-[12px] font-semibold text-[var(--muted-strong)]">
            {mode === "correct" ? "الروشتة التي تضيفها" : "روشتة الزيارة"}
          </p>
          {lines.map((line, index) => (
            <div key={index} className="mb-2 flex flex-wrap items-end gap-1.5">
              {RX_FIELDS.map((field) => (
                <label key={field.key} className={`${field.width} block`}>
                  <span className="mb-0.5 block text-[12px] text-[var(--muted)]">{field.label}</span>
                  <input
                    value={line[field.key]}
                    onChange={(event) => {
                      const next = lines.slice();
                      next[index] = { ...next[index], [field.key]: event.target.value };
                      setLines(next);
                    }}
                    className="w-full border border-[var(--line-strong)] px-2 py-1 text-[12px] text-[var(--ink)] outline-none focus:border-[var(--muted-strong)]"
                  />
                </label>
              ))}
              <button
                type="button"
                onClick={() => setLines(lines.filter((_, at) => at !== index))}
                className="pb-1.5 text-[12px] text-[var(--muted)] hover:text-[var(--alert)]"
                aria-label="احذف السطر"
              >
                حذف
              </button>
            </div>
          ))}
          <button type="button" onClick={() => setLines([...lines, emptyLine()])} className="btn btn-ghost btn-sm">
            <Plus size={14} /> أضف صنفًا
          </button>
          <label className="mt-2 block">
            <span className="mb-0.5 block text-[12px] text-[var(--muted)]">تعليمات الروشتة</span>
            <textarea
              value={instructions}
              onChange={(event) => setInstructions(event.target.value)}
              rows={2}
              className="w-full border border-[var(--line-strong)] px-2 py-1.5 text-[12px] text-[var(--ink)] outline-none focus:border-[var(--muted-strong)]"
            />
          </label>
          {failure === null ? null : <p className="mt-2 text-[12px] font-semibold text-[var(--alert)]">{failure}</p>}
          <div className="mt-2 flex items-center gap-3">
            <button
              type="button"
              onClick={() => void save()}
              disabled={saving || usable.length === 0}
              className="rounded-[4px] bg-[var(--brand)] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-40"
            >
              {saving ? "جارٍ الحفظ…" : mode === "correct" ? "أضف التصحيح" : "حفظ الروشتة"}
            </button>
            <button
              type="button"
              onClick={() => {
                setMode(null);
                setFailure(null);
              }}
              className="text-[12px] font-semibold text-[var(--muted)] hover:underline"
            >
              إلغاء
            </button>
          </div>
        </div>
      )}

      {/* The print is the same page under a print stylesheet: everything else is hidden,
          and this block is what the printer sees. */}
      {current === null ? null : (
        <div className="rx-print hidden">
          {/* A sheet that leaves the screen and goes to a pharmacy has to say whose script
              it is and who wrote it, or it cannot be filled. */}
          <div className="flex items-start justify-between border-b-2 border-black pb-2">
            <div>
              {/* The Arabic name is the one the centre calls itself on its own paper. */}
              <p className="text-[18px] font-bold">{centre?.nameAr ?? centre?.displayName ?? ""}</p>
              {centre?.phone === null || centre?.phone === undefined || centre?.phone === "" ? null : (
                <p className="text-[12px]">
                  <span dir="ltr">{centre.phone}</span>
                </p>
              )}
            </div>
            <p className="text-[16px] font-bold">روشتة طبية</p>
          </div>
          <div className="mt-2 grid grid-cols-2 gap-x-6 gap-y-1 text-[12px]">
            <p>المريض: {patientName}</p>
            {age === "" ? null : <p>السن: {age}</p>}
            <p>رقم الزيارة: {visitRef}</p>
            <p>الطبيب: {doctorName}{specialty === "" ? "" : ` — ${specialty}`}</p>
            <p>
              تاريخ الزيارة: <span dir="ltr">{visitDate}</span> · <span dir="ltr">{visitTime}</span>
            </p>
            {diagnosis === null || diagnosis === "" ? null : <p>التشخيص: {diagnosis}</p>}
          </div>
          <table className="mt-3 w-full border-collapse text-[12px]">
            <thead>
              <tr>
                {RX_FIELDS.map((field) => (
                  <th key={field.key} className="border-b border-[var(--ink)] p-1 text-start">
                    {field.label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {current.lines.map((line) => (
                <tr key={line.position}>
                  {RX_FIELDS.map((field) => (
                    <td key={field.key} className="border-b border-[var(--line-strong)] p-1">
                      {line[field.key]}
                    </td>
                  ))}
                </tr>
              ))}
            </tbody>
          </table>
          {current.instructions === null || current.instructions === "" ? null : (
            <p className="mt-2 text-[12px]">{current.instructions}</p>
          )}
          {/* A sheet that leaves the building unsigned is not finished: the stamp is what
              a pharmacy looks for. On the doctor's side of the page. */}
          <div className="mt-12 flex items-start justify-between text-[12px]">
            <div className="w-[240px]">
              <div className="h-10 border-b border-black" />
              <p className="mt-1">التوقيع والختم</p>
              <p className="text-[12px]">{doctorName}</p>
            </div>
            <div className="w-[240px]" />
          </div>
        </div>
      )}
    </div>
  );
}
