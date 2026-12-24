"use client";

import { VISIT_COUNT, counted, visitState } from "@/lib/format";
import { useState } from "react";
import { DataNotice } from "@/components/data-notice";
import { useSession } from "@/components/session";
import { correctMedicalRecord, useMedicalOrders, useMedicalRecord, writeMedicalRecord } from "@/lib/centre";
import { time12 } from "@/lib/format";
import { useTodayVisits } from "@/lib/visits";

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

  const current = selected ?? visits.find((visit) => visit.status === "completed")?.id ?? visits[0]?.id ?? null;
  const { record, history, state: recordState, reload: reloadRecord } = useMedicalRecord(providerId, current);
  // A note is the visit's own doctor's to write, and the API is the one that decides: the
  // console keys off the visit's doctor being the signed-in one, and shows the server's
  // own sentence when it refuses. There is no gate switch to pre-check here.
  const [form, setForm] = useState<"new" | "correct" | null>(null);
  const [diagnosis, setDiagnosis] = useState("");
  const [notes, setNotes] = useState("");
  const [saving, setSaving] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const { orders } = useMedicalOrders(providerId, current);
  const visit = visits.find((row) => row.id === current);
  const ownVisit = visit !== undefined && profile?.doctorProfileId !== null && profile?.doctorProfileId !== undefined && visit.doctorId === profile.doctorProfileId;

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
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[#e3e7e4] pb-3">
        <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <h1 className="text-[20px] font-semibold text-[#101815]">السجلات الطبية</h1>
          <span className="text-[12px] tabular-nums text-[#5c6a64]">
            {state === "loading" ? "جارٍ التحميل" : counted(visits.length, VISIT_COUNT)}
          </span>
        </div>
      </header>

      <DataNotice state={state} staleSince={staleSince} onRetry={reload} what="زيارات اليوم" />

      <div className="grid gap-6 xl:grid-cols-12 [&>*]:min-w-0">
        {/* Two columns, each scrolling on its own: the day's visits on one side and the
            opened note on the other. A clinical note is a document and a day can hold ten
            visits, so the page itself does not grow past the fold. */}
        <section className="xl:col-span-4 xl:max-h-[calc(100vh-150px)] xl:overflow-y-auto">
          {visits.length === 0 ? (
            <p className="border-b border-[#eef1ef] py-6 text-[14px] text-[#5c6a64]">لا زيارات في هذا اليوم.</p>
          ) : (
            <ul>
              {visits.map((row) => (
                <li key={row.id}>
                  <button
                    type="button"
                    onClick={() => setSelected(row.id)}
                    aria-current={row.id === current ? "true" : undefined}
                    className={`flex min-h-11 w-full flex-col justify-center gap-0.5 border-b border-[#eef1ef] px-2 py-1.5 text-start ${
                      row.id === current ? "border-s-2 border-s-[#101815] bg-[#f4f6f4]" : "border-s-2 border-s-transparent hover:bg-[#f7f8f7]"
                    }`}
                  >
                    <span className="flex items-baseline gap-2">
                      <span className="w-[52px] shrink-0 whitespace-nowrap text-[12px] tabular-nums text-[#5c6a64]">
                        {time12(row.time)}
                      </span>
                      <span className="min-w-0 flex-1 truncate text-[14px] text-[#101815]">{row.patientName}</span>
                    </span>
                    <span className="flex items-baseline gap-2 ps-[60px]">
                      <span className="min-w-0 flex-1 truncate text-[12px] text-[#5c6a64]">{row.doctorName}</span>
                      <span className="shrink-0 text-[12px] text-[#5c6a64]">{visitState(row.status).label}</span>
                    </span>
                  </button>
                </li>
              ))}
            </ul>
          )}
        </section>

        <section className="xl:col-span-8 xl:max-h-[calc(100vh-150px)] xl:overflow-y-auto">
          {visit === undefined ? (
            <p className="border-b border-[#eef1ef] py-6 text-[14px] text-[#5c6a64]">اختر زيارة لتقرأ ملاحظتها.</p>
          ) : (
            <>
              <div className="flex max-w-[680px] flex-wrap items-baseline gap-x-3 gap-y-1 border-b border-[#e3e7e4] pb-3">
                <p className="text-[15px] font-semibold text-[#101815]">{visit.patientName}</p>
                <p className="text-[12px] text-[#5c6a64]">
                  {visit.doctorName} · {visit.serviceName} · {time12(visit.time)}
                </p>
                <p className="text-[12px] tabular-nums text-[#5c6a64]">{visit.ref}</p>
                <span className="text-[12px] text-[#5c6a64]">{visitState(visit.status).label}</span>
              </div>

              {recordState === "loading" ? (
                <p className="border-b border-[#eef1ef] py-6 text-[12px] text-[#5c6a64]">جارٍ تحميل الملاحظة…</p>
              ) : record === null && form !== "new" ? (
                <div className="flex flex-wrap items-baseline gap-3 border-b border-[#eef1ef] py-6">
                  <p className="text-[14px] text-[#5c6a64]">لا ملاحظة مسجّلة لهذه الزيارة.</p>
                  {ownVisit ? (
                    <button type="button" onClick={() => setForm("new")} className="text-[12px] font-semibold text-[#3a4642] hover:underline">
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
                  <p className="border-b border-[#e3e7e4] pb-1 pt-3 text-[12px] font-semibold text-[#3a4642]">الملاحظة الحالية</p>
                  <div className="border-b border-[#eef1ef] py-3">
                    <p className="mb-1 text-[12px] font-semibold text-[#5c6a64]">التشخيص</p>
                    <p className="text-[14px] leading-6 text-[#101815]">{record.diagnosis ?? "لم يُكتب تشخيص."}</p>
                  </div>
                  <div className="border-b border-[#eef1ef] py-3">
                    <p className="mb-1 text-[12px] font-semibold text-[#5c6a64]">الملاحظات</p>
                    <p className="text-[14px] leading-6 text-[#101815]">{record.notes ?? "لا ملاحظات."}</p>
                  </div>
                  {history.length > 1 ? (
                    <p className="py-2 text-[12px] text-[#5c6a64]">
                      عُدّلت {history.length - 1} مرة. الأصل محفوظ كما كُتب، وكل تصحيح يضاف بعده.
                    </p>
                  ) : null}
                  {ownVisit && form !== "correct" ? (
                    <button
                      type="button"
                      onClick={() => {
                        setForm("correct");
                        setDiagnosis(record.diagnosis ?? "");
                        setNotes(record.notes ?? "");
                        setFailure(null);
                      }}
                      className="mt-2 text-[12px] font-semibold text-[#3a4642] hover:underline"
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

              <div className="mt-4 max-w-[680px]">
                <p className="mb-1 text-[12px] font-semibold text-[#5c6a64]">ما طلبه الطبيب</p>
                {orders.length === 0 ? (
                  <p className="border-b border-[#eef1ef] py-3 text-[12px] text-[#5c6a64]">لا طلبات على هذه الزيارة.</p>
                ) : (
                  <ul>
                    {orders.map((order) => (
                      <li key={order.id} className="flex min-h-9 items-baseline gap-2 border-b border-[#f4f6f4] py-1.5">
                        {/* A type the console has no Arabic for prints nothing: an English
                            enum inside an Arabic row is worse than the missing word. */}
                        <span className="shrink-0 text-[12px] text-[#5c6a64]">{ORDER_LABEL[order.type] ?? ""}</span>
                        <span className="min-w-0 text-[12px] text-[#101815]">{order.title}</span>
                        <span className="shrink-0 text-[12px] text-[#5c6a64]">{order.status === "requested" ? "مطلوب" : ""}</span>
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
    <div className="max-w-[680px] border-b border-[#eef1ef] py-3">
      <p className="mb-2 border-b border-[#e3e7e4] pb-1 text-[12px] font-semibold text-[#3a4642]">{label}</p>
      <label className="mb-1 block text-[12px] text-[#5c6a64]" htmlFor="note-diagnosis">
        التشخيص
      </label>
      <input
        id="note-diagnosis"
        value={diagnosis}
        onChange={(event) => onDiagnosis(event.target.value)}
        maxLength={5000}
        className="mb-3 w-full border border-[#dfe4e1] px-2.5 py-2 text-[14px] text-[#101815] outline-none focus:border-[#3a4642]"
      />
      <label className="mb-1 block text-[12px] text-[#5c6a64]" htmlFor="note-notes">
        الملاحظات
      </label>
      <textarea
        id="note-notes"
        value={notes}
        onChange={(event) => onNotes(event.target.value)}
        maxLength={5000}
        rows={5}
        className="w-full border border-[#dfe4e1] px-2.5 py-2 text-[14px] leading-6 text-[#101815] outline-none focus:border-[#3a4642]"
      />
      {failure === null ? null : <p className="mt-2 text-[12px] font-semibold text-[#a3432c]">{failure}</p>}
      <div className="mt-2 flex items-center gap-3">
        <button
          type="button"
          onClick={onSave}
          disabled={saving || (diagnosis.trim() === "" && notes.trim() === "")}
          className="rounded-[4px] bg-[#c1412c] px-3 py-1.5 text-[12px] font-semibold text-white disabled:opacity-40"
        >
          {saving ? "جارٍ الحفظ…" : action}
        </button>
        <button type="button" onClick={onCancel} className="text-[12px] font-semibold text-[#5c6a64] hover:underline">
          إلغاء
        </button>
      </div>
    </div>
  );
}
