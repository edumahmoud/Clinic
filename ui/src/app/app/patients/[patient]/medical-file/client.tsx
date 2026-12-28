"use client";

import {
  AlertCircle,
  ArrowRight,
  CalendarClock,
  Download,
  FileHeart,
  FileImage,
  FileText,
  HeartPulse,
  Paperclip,
  PhoneCall,
  Printer,
  RefreshCw,
  ShieldCheck,
  Stethoscope,
  UserRound,
} from "lucide-react";
import Link from "next/link";
import { useEffect, useState } from "react";
import { EmptyState, PageHeader } from "@/components/ui";
import { RecordAttachments } from "@/components/record-attachments";
import { useSession } from "@/components/session";

type MedicalProfile = {
  blood_group: string | null;
  chronic_conditions: string[];
  allergies: string[];
  current_medications: string[];
  emergency_contact_name: string | null;
  emergency_contact_phone: string | null;
  emergency_contact_relationship: string | null;
};

type MedicalAttachment = {
  id: string;
  filename: string;
  mime_type: string;
  byte_size: number;
  uploaded_by_user_id?: string;
  created_at?: string;
  download_url: string;
};

type MedicalRecordEntry = {
  id: string;
  diagnosis: string | null;
  notes: string | null;
  corrects_record_id: string | null;
  created_at: string | null;
  attachments: MedicalAttachment[];
};

type MedicalPrescriptionLine = {
  drug_name: string;
  dose: string | null;
  frequency: string | null;
  duration: string | null;
  quantity: string | null;
  route: string | null;
  instructions: string | null;
  position: number;
};

type MedicalPrescription = {
  id: string;
  instructions: string | null;
  created_at: string | null;
  approved_at: string | null;
  approved_by_name: string | null;
  corrects_prescription_id: string | null;
  superseded: boolean;
  lines: MedicalPrescriptionLine[];
};

type MedicalVisit = {
  appointment_id: string;
  starts_at: string;
  status: string;
  doctor_name: string | null;
  records: MedicalRecordEntry[];
  prescriptions?: MedicalPrescription[];
};

type MedicalFile = {
  patient: { id: string; name: string };
  profile: MedicalProfile | null;
  visits: MedicalVisit[];
};

const dateLabel = (value: string): string => {
  const normalized = /[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`;
  const date = new Date(normalized);

  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
        dateStyle: "medium",
        timeStyle: "short",
        timeZone: "Africa/Cairo",
      }).format(date);
};

const dayLabel = (value: string): string => {
  const normalized = /[zZ]|[+-]\d\d:\d\d$/.test(value) ? value : `${value.replace(" ", "T")}Z`;
  const date = new Date(normalized);

  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat("ar-EG-u-nu-latn", { dateStyle: "full", timeZone: "Africa/Cairo" }).format(date);
};

const sizeLabel = (bytes: number): string => {
  if (bytes < 1024) return `${bytes} بايت`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} ك.ب`;

  return `${(bytes / (1024 * 1024)).toFixed(1)} م.ب`;
};

const PURPOSE_PRESETS = [
  { value: "continuity_of_care", label: "استمرارية الرعاية" },
  { value: "second_opinion", label: "رأي طبي ثانٍ" },
];

export default function PatientMedicalFileClient({ patientId }: { patientId: string }) {
  const { providerId, profile } = useSession();
  const [purpose, setPurpose] = useState("continuity_of_care");
  const [requestedPurpose, setRequestedPurpose] = useState("continuity_of_care");
  const [file, setFile] = useState<MedicalFile | null>(null);
  const [state, setState] = useState<"loading" | "ready" | "error">("loading");
  const [failure, setFailure] = useState<string | null>(null);
  const [failureKind, setFailureKind] = useState<"forbidden" | "missing" | "failed">("failed");
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    if (providerId === null || providerId === "" || profile?.id !== "doctor") return;

    let live = true;
    setState("loading");
    setFailure(null);

    const query = requestedPurpose.trim() === "" ? "" : `?purpose=${encodeURIComponent(requestedPurpose.trim())}`;
    void fetch(
      `/api/proxy/providers/${encodeURIComponent(providerId)}/patients/${encodeURIComponent(patientId)}/medical-file${query}`,
      { cache: "no-store" },
    )
      .then(async (response) => {
        const body = (await response.json().catch(() => ({}))) as MedicalFile & { reason?: string };
        if (!response.ok) {
          if (response.status === 403) {
            setFailureKind("forbidden");
            throw new Error("لا توجد موافقة فعالة تتيح قراءة هذا الملف لهذا الطبيب والغرض المحدد. اطلب من المريض منح الموافقة من تطبيقه.");
          }
          if (response.status === 404) {
            setFailureKind("missing");
            throw new Error("ملف المريض غير موجود في هذا المركز.");
          }
          setFailureKind("failed");
          throw new Error("تعذّرت قراءة الملف الطبي. حاول تاني.");
        }
        return body;
      })
      .then((body) => {
        if (!live) return;
        setFile(body);
        setState("ready");
      })
      .catch((error: unknown) => {
        if (!live) return;
        setFile(null);
        setFailure(error instanceof Error ? error.message : "تعذرت قراءة الملف الطبي.");
        setState("error");
      });

    return () => {
      live = false;
    };
  }, [providerId, profile?.id, patientId, requestedPurpose, attempt]);

  const backLink = (
    <Link href={`/app/patients/${patientId}`} className="btn btn-ghost">
      <ArrowRight size={15} /> ملف المريض
    </Link>
  );

  if (profile !== null && profile.id !== "doctor") {
    return (
      <div className="page-enter">
        <PageHeader eyebrow="الرعاية السريرية" title="الملف الطبي الممتد" actions={backLink} />
        <div className="panel">
          <EmptyState
            icon={<ShieldCheck size={20} />}
            title="الملف الطبي متاح للأطباء المعالجين فقط"
            body="لا يفتح الملف الطبي من أدوار الاستقبال أو الإشراف أو الإدارة. الوصول محصور في الطبيب الذي يعالج المريض، أو طبيب يملك موافقة صريحة من المريض."
          />
        </div>
      </div>
    );
  }

  const medical = file?.profile;
  const visitCount = file?.visits.length ?? 0;
  const recordCount = file?.visits.reduce((sum, visit) => sum + visit.records.length, 0) ?? 0;
  const attachmentCount =
    file?.visits.reduce((sum, visit) => sum + visit.records.reduce((inner, record) => inner + (record.attachments?.length ?? 0), 0), 0) ?? 0;
  const hasProfileData =
    medical !== null &&
    medical !== undefined &&
    (medical.blood_group !== null ||
      medical.chronic_conditions.length > 0 ||
      medical.allergies.length > 0 ||
      medical.current_medications.length > 0);

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الرعاية السريرية"
        title={file?.patient.name ?? "الملف الطبي الممتد"}
        subtitle="البيانات الصحية الثابتة وسجل الزيارات الطبية الموثق عبر كل مقدمي الرعاية. كل قراءة تخضع لسياسة الوصول وتُسجَّل في سجل التدقيق."
        actions={
          <>
            {backLink}
            <button type="button" onClick={() => window.print()} className="btn btn-ghost">
              <Printer size={15} /> طباعة
            </button>
            <button type="button" onClick={() => setAttempt((value) => value + 1)} className="btn btn-ghost">
              <RefreshCw size={15} /> تحديث
            </button>
          </>
        }
      />

      <div className="panel mb-4 p-4 sm:p-5">
        <div className="flex flex-wrap items-end gap-4">
          <div className="min-w-[220px] flex-1">
            <label htmlFor="medical-file-purpose" className="label">
              غرض الاطلاع
            </label>
            <input
              id="medical-file-purpose"
              className="input mt-2"
              value={purpose}
              onChange={(event) => setPurpose(event.target.value)}
              maxLength={120}
              placeholder="الغرض الذي وافق عليه المريض"
            />
          </div>
          <div className="flex flex-wrap items-center gap-2">
            {PURPOSE_PRESETS.map((preset) => {
              const active = requestedPurpose.trim() === preset.value;
              return (
                <button
                  key={preset.value}
                  type="button"
                  onClick={() => {
                    setPurpose(preset.value);
                    setRequestedPurpose(preset.value);
                    setAttempt((value) => value + 1);
                  }}
                  className={`rounded-full border px-3 py-1.5 text-[12px] font-semibold transition ${
                    active
                      ? "border-[var(--brand)] bg-[var(--brand-soft)] text-[var(--brand)]"
                      : "border-[var(--line)] bg-[var(--surface)] text-[var(--muted)] hover:border-[var(--line-soft)]"
                  }`}
                >
                  {preset.label}
                </button>
              );
            })}
            <button
              type="button"
              className="btn btn-primary"
              onClick={() => {
                setRequestedPurpose(purpose);
                setAttempt((value) => value + 1);
              }}
            >
              تطبيق الغرض
            </button>
          </div>
        </div>
        <p className="mt-2.5 flex items-start gap-1.5 text-[12px] leading-5 text-[var(--muted)]">
          <ShieldCheck size={13} className="mt-0.5 shrink-0" />
          للاطلاع على سجلات مقدم خدمة آخر، اكتب الغرض كما وافق عليه المريض. غرض مختلف يعني طلبًا مرفوضًا.
        </p>
      </div>

      {state === "loading" ? (
        <div className="grid gap-4">
          <div className="panel h-[132px] animate-pulse bg-[var(--wash)]" />
          <div className="panel h-[280px] animate-pulse bg-[var(--wash)]" />
        </div>
      ) : null}

      {state === "error" ? (
        <div className="panel p-5" role="alert">
          <div className="flex items-start gap-3">
            <span
              className={`grid size-10 shrink-0 place-items-center rounded-2xl ${
                failureKind === "forbidden" ? "bg-[var(--amber-soft)] text-[var(--amber)]" : "bg-[var(--alert-soft)] text-[var(--alert)]"
              }`}
            >
              {failureKind === "forbidden" ? <ShieldCheck size={19} /> : <AlertCircle size={19} />}
            </span>
            <div className="min-w-0">
              <p className="font-bold text-[var(--ink)]">
                {failureKind === "forbidden" ? "الوصول إلى هذا الملف غير مسموح" : failureKind === "missing" ? "الملف غير موجود" : "تعذّر فتح الملف"}
              </p>
              <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">{failure}</p>
              <div className="mt-3 flex flex-wrap gap-2">
                <button type="button" onClick={() => setAttempt((value) => value + 1)} className="btn btn-primary btn-sm">
                  <RefreshCw size={14} /> إعادة المحاولة
                </button>
                <Link href={`/app/patients/${patientId}`} className="btn btn-ghost btn-sm">
                  <ArrowRight size={14} /> ملف المريض
                </Link>
              </div>
            </div>
          </div>
        </div>
      ) : null}

      {state === "ready" && file !== null ? (
        <>
          <div className="mb-4 grid gap-3 sm:grid-cols-3">
            <SummaryTile icon={<CalendarClock size={18} />} label="زيارات موثقة" value={String(visitCount)} tone="brand" />
            <SummaryTile icon={<FileText size={18} />} label="ملاحظات سريرية" value={String(recordCount)} tone="sky" />
            <SummaryTile icon={<Paperclip size={18} />} label="مرفقات" value={String(attachmentCount)} tone="violet" />
          </div>

          <section className="panel mb-4 p-5">
            <div className="mb-4 flex items-center gap-2">
              <span className="grid size-8 place-items-center rounded-xl bg-[var(--brand-soft)] text-[var(--brand)]">
                <HeartPulse size={17} />
              </span>
              <div>
                <h2 className="text-[15px] font-bold text-[var(--ink)]">الملف الصحي الثابت</h2>
                <p className="text-[12px] text-[var(--muted)]">يحدّثه المريض بنفسه من تطبيقه، ويقرأه الطبيب المعالج هنا.</p>
              </div>
            </div>

            {hasProfileData || (medical !== null && medical !== undefined) ? (
              <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                <Fact
                  label="فصيلة الدم"
                  value={
                    medical?.blood_group === null || medical?.blood_group === undefined ? (
                      "غير مسجلة"
                    ) : (
                      <span dir="ltr" className="inline-block">{medical.blood_group}</span>
                    )
                  }
                  strong={medical?.blood_group !== null && medical?.blood_group !== undefined}
                />
                <Fact label="الأمراض المزمنة" value={<ChipList items={medical?.chronic_conditions} />} />
                <Fact label="الحساسية" value={<ChipList items={medical?.allergies} tone="coral" />} />
                <Fact label="الأدوية الحالية" value={<ChipList items={medical?.current_medications} />} />
                <Fact
                  label="جهة اتصال الطوارئ"
                  value={
                    medical?.emergency_contact_name === null || medical?.emergency_contact_name === undefined ? (
                      "غير مسجلة"
                    ) : (
                      <span>
                        {medical.emergency_contact_name}
                        {medical.emergency_contact_relationship === null ? "" : ` — ${medical.emergency_contact_relationship}`}
                      </span>
                    )
                  }
                />
                <Fact
                  label="هاتف الطوارئ"
                  value={
                    medical?.emergency_contact_phone === null || medical?.emergency_contact_phone === undefined ? (
                      "غير مسجل"
                    ) : (
                      <a href={`tel:${medical.emergency_contact_phone}`} className="inline-flex items-center gap-1.5 font-bold text-[var(--brand)] hover:underline" dir="ltr">
                        <PhoneCall size={12} /> {medical.emergency_contact_phone}
                      </a>
                    )
                  }
                />
              </div>
            ) : (
              <div className="rounded-xl border border-dashed border-[var(--line)] px-4 py-6 text-center">
                <p className="text-[14px] font-semibold text-[var(--ink-soft)]">لم يسجّل المريض بياناته الصحية الثابتة بعد</p>
                <p className="mt-1 text-[12px] text-[var(--muted)]">تظهر هنا فور تحديثها من تطبيق المريض: فصيلة الدم، الحساسية، الأمراض المزمنة والأدوية.</p>
              </div>
            )}
          </section>

          <section className="panel p-5">
            <div className="mb-4 flex flex-wrap items-center gap-2">
              <span className="grid size-8 place-items-center rounded-xl bg-[var(--brand-soft)] text-[var(--brand)]">
                <Stethoscope size={17} />
              </span>
              <div>
                <h2 className="text-[15px] font-bold text-[var(--ink)]">سجل الزيارات</h2>
                <p className="text-[12px] text-[var(--muted)]">ملاحظة كل زيارة كما كتبها طبيبها وقت الزيارة، مع تصحيحاتها ومرفقاتها.</p>
              </div>
              <span className="ms-auto rounded-full bg-[var(--wash)] px-2.5 py-1 text-[12px] font-semibold text-[var(--muted)]">{visitCount} زيارة</span>
            </div>

            {file.visits.length === 0 ? (
              <EmptyState
                icon={<FileHeart size={20} />}
                title="لا توجد زيارات موثقة"
                body="ستظهر هنا أي زيارة لهذا المريض مع ملاحظاتها السريرية. لا ملاحظة مكتوبة تعني زائرًا بلا سجل سريري."
              />
            ) : (
              <ol className="relative space-y-4 border-s-2 border-[var(--line-soft)] ps-5">
                {file.visits.map((visit) => (
                  <li key={visit.appointment_id} className="relative">
                    <span className="absolute -start-[27px] top-4 size-3 rounded-full border-2 border-white bg-[var(--brand)]" aria-hidden />
                    <article className="rounded-2xl border border-[var(--line)] bg-[var(--surface)] p-4">
                      <div className="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-b border-[var(--line-soft)] pb-3">
                        <span className="grid size-8 place-items-center rounded-full bg-[var(--brand-soft)] text-[var(--brand)]">
                          <UserRound size={15} />
                        </span>
                        <div className="min-w-0">
                          <p className="truncate text-[12px] font-bold text-[var(--ink-soft)]">{visit.doctor_name ?? "طبيب غير محدد"}</p>
                          <p className="text-[12px] text-[var(--muted)]">{dayLabel(visit.starts_at)}</p>
                        </div>
                        <span className="ms-auto text-[12px] text-[var(--muted)]">{dateLabel(visit.starts_at)}</span>
                      </div>

                      <div className="mt-3 space-y-2.5">
                        {visit.records.map((record) => (
                          <div key={record.id} className="rounded-xl bg-[var(--wash)] p-3.5">
                            {record.corrects_record_id ? (
                              <span className="mb-1.5 inline-flex items-center gap-1 rounded-full bg-[var(--amber-soft)] px-2 py-0.5 text-[12px] font-semibold text-[var(--amber)]">
                                تصحيح لسجل سابق
                              </span>
                            ) : null}
                            {record.diagnosis ? (
                              <p className="text-[12px] font-bold text-[var(--ink-soft)]">
                                <span className="text-[var(--muted)]">التشخيص: </span>
                                {record.diagnosis}
                              </p>
                            ) : null}
                            {record.notes ? (
                              <p className="mt-1.5 whitespace-pre-wrap text-[12px] leading-6 text-[var(--muted-strong)]">{record.notes}</p>
                            ) : null}
                            <RecordAttachments
                              providerId={providerId ?? ""}
                              recordId={record.id}
                              attachments={(record.attachments ?? []).map((one) => ({ uploaded_by_user_id: "", created_at: "", ...one }))}
                              canAdd={profile?.id === "doctor"}
                              onChanged={() => setAttempt((value) => value + 1)}
                            />
                            {record.created_at ? <p className="mt-2.5 text-[12px] text-[var(--muted)]">كُتبت: {dateLabel(record.created_at)}</p> : null}
                          </div>
                        ))}
                        {visit.records.length === 0 ? (
                          <p className="rounded-xl border border-dashed border-[var(--line)] px-3 py-3 text-center text-[12px] text-[var(--muted)]">
                            لا توجد ملاحظة سريرية مسجلة لهذه الزيارة.
                          </p>
                        ) : null}
                      </div>

                      {/* What was prescribed on this visit, in the same table the record
                          screen uses: a doctor reading the file reads the script the way
                          the pharmacy did. A superseded script stays, marked, because the
                          history of what the patient was told to take is the file. */}
                      {(visit.prescriptions ?? []).length === 0 ? null : (
                        <div className="mt-3 space-y-3">
                          {(visit.prescriptions ?? []).map((script) => (
                            <div key={script.id} className="rounded-xl bg-[var(--wash)] p-3.5">
                              <div className="mb-2 flex flex-wrap items-center gap-x-3 gap-y-1">
                                <p className="text-[12px] font-bold text-[var(--ink-soft)]">الروشتة</p>
                                {script.approved_at ? (
                                  <span className="rounded-full bg-[var(--brand-soft)] px-2 py-0.5 text-[12px] font-semibold text-[var(--brand)]">
                                    معتمدة{script.approved_by_name ? ` · ${script.approved_by_name}` : ""}
                                  </span>
                                ) : (
                                  <span className="rounded-full bg-[var(--line-soft)] px-2 py-0.5 text-[12px] text-[var(--muted)]">غير معتمدة</span>
                                )}
                                {script.corrects_prescription_id ? (
                                  <span className="rounded-full bg-[var(--amber-soft)] px-2 py-0.5 text-[12px] font-semibold text-[var(--amber)]">تصحيح لروشتة سابقة</span>
                                ) : null}
                                {script.superseded ? (
                                  <span className="rounded-full bg-[var(--amber-soft)] px-2 py-0.5 text-[12px] font-semibold text-[var(--amber)]">استُبدلت بتصحيح</span>
                                ) : null}
                                {script.created_at ? <span className="ms-auto text-[12px] text-[var(--muted)]">{dateLabel(script.created_at)}</span> : null}
                              </div>
                              <div className="overflow-x-auto">
                                <table className="w-full text-start text-[12px]">
                                  <thead>
                                    <tr className="border-b border-[var(--line)] text-[12px] text-[var(--muted)]">
                                      <th className="px-2 py-1.5 text-start font-semibold">الدواء</th>
                                      <th className="px-2 py-1.5 text-start font-semibold">الجرعة</th>
                                      <th className="px-2 py-1.5 text-start font-semibold">التكرار</th>
                                      <th className="px-2 py-1.5 text-start font-semibold">المدة</th>
                                      <th className="px-2 py-1.5 text-start font-semibold">الكمية</th>
                                      <th className="px-2 py-1.5 text-start font-semibold">الطريق</th>
                                      <th className="px-2 py-1.5 text-start font-semibold">تعليمات</th>
                                    </tr>
                                  </thead>
                                  <tbody className="divide-y divide-[var(--line-soft)]">
                                    {script.lines.map((line, index) => (
                                      <tr key={`${script.id}-${index}`}>
                                        <td className="px-2 py-1.5 font-semibold text-[var(--ink)]">{line.drug_name}</td>
                                        <td className="px-2 py-1.5 text-[var(--ink-soft)]">{line.dose ?? "—"}</td>
                                        <td className="px-2 py-1.5 text-[var(--ink-soft)]">{line.frequency ?? "—"}</td>
                                        <td className="px-2 py-1.5 text-[var(--ink-soft)]">{line.duration ?? "—"}</td>
                                        <td className="px-2 py-1.5 text-[var(--ink-soft)]">{line.quantity ?? "—"}</td>
                                        <td className="px-2 py-1.5 text-[var(--ink-soft)]">{line.route ?? "—"}</td>
                                        <td className="px-2 py-1.5 text-[var(--ink-soft)]">{line.instructions ?? "—"}</td>
                                      </tr>
                                    ))}
                                  </tbody>
                                </table>
                              </div>
                              {script.instructions ? (
                                <p className="mt-2 text-[12px] text-[var(--muted-strong)]">{script.instructions}</p>
                              ) : null}
                            </div>
                          ))}
                        </div>
                      )}
                    </article>
                  </li>
                ))}
              </ol>
            )}
          </section>

          <p className="mt-4 rounded-xl border border-[var(--amber-line)] bg-[var(--amber-soft)] px-3 py-2 text-[12px] leading-5 text-[var(--amber)]">
            كل قراءة لهذا الملف تُسجَّل في سجل تدقيق الوصول مع هويتك والغرض والنتيجة. الطبيب الذي ليس له علاقة علاجية بالمريض ولا موافقة منه لا
            يستطيع فتح الملف.
          </p>
        </>
      ) : null}
    </div>
  );
}

function SummaryTile({
  icon,
  label,
  value,
  tone,
}: {
  icon: React.ReactNode;
  label: string;
  value: string;
  tone: "brand" | "sky" | "violet";
}) {
  const tones: Record<string, string> = {
    brand: "bg-[var(--brand-soft)] text-[var(--brand)]",
    sky: "bg-[var(--sky-soft)] text-[var(--sky)]",
    violet: "bg-[var(--violet-soft)] text-[var(--violet)]",
  };

  return (
    <div className="panel flex items-center gap-3.5 p-4">
      <span className={`grid size-11 shrink-0 place-items-center rounded-2xl ${tones[tone]}`}>{icon}</span>
      <div>
        <p className="text-[12px] font-semibold text-[var(--muted)]">{label}</p>
        <p className="mt-0.5 text-[22px] font-bold leading-none text-[var(--ink)]">{value}</p>
      </div>
    </div>
  );
}

function Fact({ label, value, strong = false }: { label: string; value: React.ReactNode; strong?: boolean }) {
  return (
    <div className="rounded-xl bg-[var(--wash)] p-3.5">
      <p className="text-[12px] font-semibold text-[var(--muted)]">{label}</p>
      <div className={`mt-1.5 text-[12px] leading-5 ${strong ? "text-[16px] font-bold text-[var(--brand)]" : "font-semibold text-[var(--ink-soft)]"}`}>
        {typeof value === "string" ? <span className="whitespace-pre-wrap">{value}</span> : value}
      </div>
    </div>
  );
}

function ChipList({ items, tone = "brand" }: { items: string[] | undefined; tone?: "brand" | "coral" }) {
  if (items === undefined || items.length === 0) {
    return <span className="font-normal text-[var(--muted)]">لا توجد بيانات مسجلة</span>;
  }

  const colours =
    tone === "coral"
      ? "border-[var(--alert-line)] bg-[var(--alert-soft)] text-[var(--alert)]"
      : "border-[var(--line-soft)] bg-[var(--surface)] text-[var(--ink-soft)]";

  return (
    <span className="mt-0.5 flex flex-wrap gap-1.5">
      {items.map((item, index) => (
        <span key={`${item}-${index}`} className={`rounded-full border px-2 py-0.5 text-[12px] font-semibold ${colours}`}>
          {item}
        </span>
      ))}
    </span>
  );
}
