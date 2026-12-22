"use client";

import { useEffect, useState } from "react";
import { AlertCircle, FileText, HeartPulse, RefreshCw, ShieldCheck, UserRound } from "lucide-react";
import { PageHeader } from "@/components/ui";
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

type MedicalVisit = {
  appointment_id: string;
  starts_at: string;
  status: string;
  doctor_name: string | null;
  records: MedicalRecordEntry[];
};

type MedicalFile = {
  patient: { id: string; name: string };
  profile: MedicalProfile | null;
  visits: MedicalVisit[];
};

const showList = (items: string[] | undefined): string =>
  items === undefined || items.length === 0 ? "لا توجد بيانات مسجلة" : items.join("، ");

const dateLabel = (value: string): string => {
  const normalized = /[zZ]|[+-]\\d\\d:\\d\\d$/.test(value)
    ? value
    : `${value.replace(" ", "T")}Z`;
  const date = new Date(normalized);

  return Number.isNaN(date.getTime())
    ? value
    : new Intl.DateTimeFormat("ar-EG", {
        dateStyle: "medium",
        timeStyle: "short",
        timeZone: "Africa/Cairo",
      }).format(date);
};

export default function PatientMedicalFileClient({ patientId }: { patientId: string }) {
  const { providerId, profile } = useSession();
  const [purpose, setPurpose] = useState("continuity_of_care");
  const [requestedPurpose, setRequestedPurpose] = useState("continuity_of_care");
  const [file, setFile] = useState<MedicalFile | null>(null);
  const [state, setState] = useState<"loading" | "ready" | "error">("loading");
  const [failure, setFailure] = useState<string | null>(null);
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
          throw new Error(response.status === 403
            ? "لا توجد موافقة فعالة تتيح قراءة هذا الملف لهذا الطبيب والغرض المحدد."
            : response.status === 404
              ? "ملف المريض غير موجود."
              : "تعذرت قراءة الملف الطبي من الخادم.");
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

  if (profile !== null && profile.id !== "doctor") {
    return (
      <div className="panel p-6 text-center">
        <ShieldCheck className="mx-auto mb-3 text-[#8b9690]" size={24} />
        <p className="font-bold text-[#0b2321]">الملف الطبي متاح للأطباء المعالجين فقط</p>
      </div>
    );
  }

  const medical = file?.profile;

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الرعاية السريرية"
        title={file?.patient.name ?? "الملف الطبي الممتد"}
        subtitle="البيانات الصحية الثابتة وسجل الزيارات الطبية الموثق. كل قراءة تخضع لسياسة الوصول وتسجل في سجل التدقيق."
        actions={
          <button type="button" onClick={() => setAttempt((value) => value + 1)} className="btn btn-ghost">
            <RefreshCw size={15} /> تحديث
          </button>
        }
      />

      <div className="panel mb-4 p-4">
        <label htmlFor="medical-file-purpose" className="label">غرض الاطلاع</label>
        <div className="mt-2 flex flex-wrap gap-2">
          <input
            id="medical-file-purpose"
            className="input min-w-[220px] flex-1"
            value={purpose}
            onChange={(event) => setPurpose(event.target.value)}
            maxLength={120}
            placeholder="الغرض الذي وافق عليه المريض"
          />
          <button type="button" className="btn btn-primary" onClick={() => { setRequestedPurpose(purpose); setAttempt((value) => value + 1); }}>
            تطبيق الغرض
          </button>
        </div>
        <p className="mt-2 text-[11px] leading-5 text-[#8b9690]">
          عند الاطلاع على سجلات مقدم خدمة آخر، يجب أن يطابق الغرض النص الذي وافق عليه المريض.
        </p>
      </div>

      {state === "loading" ? (
        <div className="panel p-8 text-center text-[13px] text-[#77837d]">جارٍ تحميل الملف الطبي…</div>
      ) : null}

      {state === "error" ? (
        <div className="panel flex items-start gap-3 p-5" role="alert">
          <AlertCircle className="mt-0.5 shrink-0 text-[#a3432c]" size={19} />
          <div>
            <p className="font-bold text-[#0b2321]">تعذر فتح الملف</p>
            <p className="mt-1 text-[12px] leading-5 text-[#a3432c]">{failure}</p>
          </div>
        </div>
      ) : null}

      {state === "ready" && file !== null ? (
        <>
          <section className="panel mb-4 p-5">
            <div className="mb-4 flex items-center gap-2">
              <HeartPulse size={18} className="text-[var(--brand)]" />
              <h2 className="text-[15px] font-bold text-[#0b2321]">الملف الصحي الثابت</h2>
            </div>
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
              <Fact label="فصيلة الدم" value={medical?.blood_group ?? "غير مسجلة"} />
              <Fact label="الأمراض المزمنة" value={showList(medical?.chronic_conditions)} />
              <Fact label="الحساسية" value={showList(medical?.allergies)} />
              <Fact label="الأدوية الحالية" value={showList(medical?.current_medications)} />
              <Fact label="جهة اتصال الطوارئ" value={medical?.emergency_contact_name ?? "غير مسجلة"} />
              <Fact label="هاتف الطوارئ" value={medical?.emergency_contact_phone ?? "غير مسجل"} />
            </div>
          </section>

          <section className="panel p-5">
            <div className="mb-4 flex items-center gap-2">
              <FileText size={18} className="text-[var(--brand)]" />
              <h2 className="text-[15px] font-bold text-[#0b2321]">سجل الزيارات</h2>
              <span className="ms-auto text-[11px] text-[#8b9690]">{file.visits.length} زيارة</span>
            </div>
            {file.visits.length === 0 ? (
              <p className="py-8 text-center text-[12px] text-[#8b9690]">لا توجد زيارات مسجلة.</p>
            ) : (
              <div className="space-y-3">
                {file.visits.map((visit) => (
                  <article key={visit.appointment_id} className="rounded-2xl border border-[#e6ebe6] p-4">
                    <div className="flex flex-wrap items-center gap-2">
                      <UserRound size={15} className="text-[#77837d]" />
                      <span className="text-[12px] font-bold text-[#26332e]">{visit.doctor_name ?? "طبيب غير محدد"}</span>
                      <span className="ms-auto text-[11px] text-[#8b9690]">{dateLabel(visit.starts_at)}</span>
                    </div>
                    <div className="mt-3 space-y-2">
                      {visit.records.map((record) => (
                        <div key={record.id} className="rounded-xl bg-[#f7f9f6] p-3">
                          {record.corrects_record_id ? (
                            <p className="mb-1 text-[10px] font-semibold text-[#8b9690]">تصحيح لسجل سابق</p>
                          ) : null}
                          {record.diagnosis ? <p className="text-[12px] font-bold text-[#26332e]">{record.diagnosis}</p> : null}
                          {record.notes ? <p className="mt-1 whitespace-pre-wrap text-[12px] leading-5 text-[#66736d]">{record.notes}</p> : null}
                          {record.attachments?.length ? (
                            <div className="mt-3 border-t border-[#e6ebe6] pt-2">
                              <p className="mb-1 text-[10.5px] font-semibold text-[#8b9690]">المرفقات</p>
                              <div className="flex flex-wrap gap-2">
                                {record.attachments.map((attachment) => (
                                  <a
                                    key={attachment.id}
                                    href={attachment.download_url}
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    className="rounded-lg border border-[#dce8e1] px-2.5 py-1.5 text-[11px] font-semibold text-[var(--brand)] hover:bg-[#f7f9f6]"
                                  >
                                    {attachment.filename}
                                  </a>
                                ))}
                              </div>
                            </div>
                          ) : null}
                          {record.created_at ? <p className="mt-2 text-[10px] text-[#8b9690]">{dateLabel(record.created_at)}</p> : null}
                        </div>
                      ))}
                      {visit.records.length === 0 ? (
                        <p className="text-[11px] text-[#8b9690]">لا توجد ملاحظة سريرية مسجلة لهذه الزيارة.</p>
                      ) : null}
                    </div>
                  </article>
                ))}
              </div>
            )}
          </section>
        </>
      ) : null}
    </div>
  );
}

function Fact({ label, value }: { label: string; value: string }) {
  return (
    <div className="rounded-xl bg-[#f7f9f6] p-3">
      <p className="text-[10.5px] font-semibold text-[#8b9690]">{label}</p>
      <p className="mt-1 whitespace-pre-wrap text-[12px] font-semibold leading-5 text-[#26332e]">{value}</p>
    </div>
  );
}
