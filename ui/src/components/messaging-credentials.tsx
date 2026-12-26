"use client";

import { useEffect, useState } from "react";
import { Save, Send } from "lucide-react";
import { useToast } from "@/components/toast";
import { normalisePhone } from "@/lib/phone";
import { send, useMessaging } from "@/lib/centre";

/**
 * The key the centre's patient codes are sent with.
 *
 * A manager could not fix what he could not see: the key lived in a server setting, so a
 * code that never arrived was a question with no answer on any screen. Here the state is
 * visible - which key is in force, where it comes from, and its last four characters -
 * and the test button sends one real message and shows the provider's own answer, so
 * "no credit on the account" reads as the provider's words and not as a guess.
 *
 * The key is write-only. It is typed, sent, and from then on the screen shows four
 * characters; nothing on this screen can bring the rest back.
 */
export interface MessagingCredentialsProps {
  providerId: string;
  /** The signed-in manager's own number, which the test box starts from. */
  phone: string | null;
}

/** What the provider answered to a test, in the shape the API hands back. */
interface TestAnswer {
  ok: boolean;
  status: number | null;
  message: string | null;
  errorCode: string | null;
  answer: unknown;
}

const stamp = (iso: string | null): string | null => {
  if (iso === null) return null;

  const when = new Date(iso);

  if (Number.isNaN(when.getTime())) return null;

  return new Intl.DateTimeFormat("ar-EG", {
    dateStyle: "medium",
    timeStyle: "short",
    timeZone: "Africa/Cairo",
  }).format(when);
};

const answerText = (answer: unknown): string | null => {
  if (answer === null || answer === undefined) return null;

  if (typeof answer === "string") return answer.trim() === "" ? null : answer;

  try {
    return JSON.stringify(answer, null, 2);
  } catch {
    return null;
  }
};

export function MessagingCredentials({ providerId, phone }: MessagingCredentialsProps) {
  const { toast } = useToast();
  const { messaging, state, reload } = useMessaging(providerId);

  // The typed key is never filled from the record: there is nothing to fill it with.
  const [apiKey, setApiKey] = useState("");
  const [baseUrl, setBaseUrl] = useState("https://api.authevo.dev");
  const [language, setLanguage] = useState("ar");
  const [busy, setBusy] = useState(false);
  const [testPhone, setTestPhone] = useState(phone ?? "");
  const [testing, setTesting] = useState(false);
  const [answer, setAnswer] = useState<TestAnswer | null>(null);

  // The stored endpoint and language are what the boxes show; a centre that never saved
  // them shows the defaults the deployment would have used anyway.
  useEffect(() => {
    if (messaging === null) return;

    setBaseUrl(messaging.baseUrl);
    setLanguage(messaging.language);
  }, [messaging?.baseUrl, messaging?.language]);

  // The manager's own number arrives with the session, after this section may have
  // mounted: fill an untouched box rather than overwrite what he is typing.
  useEffect(() => {
    if (phone === null || phone === "") return;

    setTestPhone((current) => (current.trim() === "" ? phone : current));
  }, [phone]);

  const saved = messaging === null ? null : messaging.keySet ? `••••${messaging.keyLast4 ?? "----"}` : null;

  const sourceLine =
    messaging === null
      ? null
      : messaging.source === "database"
        ? `من الداتابيز ${saved ?? ""}`.trim()
        : `من إعدادات السيرفر ${saved ?? ""}`.trim();

  const save = async () => {
    if (apiKey.trim() !== "" && apiKey.trim().length < 8) {
      toast("المفتاح قصير", "المفتاح الذي لصقته أقصر من أن يكون مفتاحًا. راجع نسخه من لوحة المزوّد.", "warning");

      return;
    }

    if (!/^https?:\/\//i.test(baseUrl.trim())) {
      toast("العنوان غير صحيح", "عنوان المزوّد يبدأ بـ https://.", "warning");

      return;
    }

    setBusy(true);
    try {
      await send(`providers/${providerId}/messaging`, "PUT", {
        gateway: "authevo",
        // An empty box means "keep the key that is saved": saving the endpoint must not
        // erase the secret beside it.
        api_key: apiKey.trim() === "" ? null : apiKey.trim(),
        base_url: baseUrl.trim(),
        language,
      });

      setApiKey("");
      setAnswer(null);
      toast("حُفظ المفتاح", "الرسائل تُرسل بالمفتاح الجديد من الآن.", "success");
      reload();
    } catch {
      toast("لم يُحفظ", "تعذّر حفظ المفتاح. تأكد أنك مدير المركز.", "warning");
    } finally {
      setBusy(false);
    }
  };

  const test = async () => {
    const parsed = normalisePhone(testPhone);

    if ("error" in parsed) {
      toast("الرقم غير صحيح", parsed.error, "warning");

      return;
    }

    if (parsed.value === "") {
      toast("اكتب رقمًا", "الاختبار يرسل رسالة حقيقية، فاكتب الرقم الذي تريد استلامها عليه.", "warning");

      return;
    }

    setTesting(true);
    setAnswer(null);
    try {
      // The key in the box is the one tested, saved or not: the manager should learn a
      // key is wrong before it is stored, not after.
      const result = await send<{
        ok?: boolean;
        status?: number | null;
        message?: string | null;
        error_code?: string | null;
        provider_answer?: unknown;
      }>(`providers/${providerId}/messaging/test`, "POST", {
        phone: parsed.value,
        ...(apiKey.trim() === "" ? {} : { api_key: apiKey.trim() }),
      });

      setAnswer({
        ok: result.ok === true,
        status: typeof result.status === "number" ? result.status : null,
        message: typeof result.message === "string" && result.message !== "" ? result.message : null,
        errorCode: typeof result.error_code === "string" && result.error_code !== "" ? result.error_code : null,
        answer: result.provider_answer ?? null,
      });
    } catch {
      setAnswer({
        ok: false,
        status: null,
        message: "تعذّر الوصول إلى الخادم. لم تُرسل رسالة.",
        errorCode: null,
        answer: null,
      });
    } finally {
      setTesting(false);
    }
  };

  const raw = answer === null ? null : answerText(answer.answer);

  return (
    <section className="border-t border-[var(--line)] pt-4">
      <div className="mb-3 flex flex-wrap items-baseline justify-between gap-2">
        <h2 className="flex flex-wrap items-baseline gap-x-2 gap-y-1 text-[14px] font-semibold text-[var(--ink)]">
          رسائل المرضى
          <span className="text-[12px] font-normal text-[var(--muted)]">كود الدخول يُرسل على واتساب</span>
        </h2>
        <button type="button" disabled={busy || state === "loading"} onClick={() => void save()} className="btn btn-primary btn-sm">
          <Save size={14} />
          {busy ? "جارٍ الحفظ…" : "حفظ المفتاح"}
        </button>
      </div>

      <div className="grid gap-4 xl:grid-cols-12 [&>*]:min-w-0">
        <div className="space-y-3 xl:col-span-7">
          {state === "error" ? (
            <p className="text-[12px] font-semibold text-[var(--alert)]">تعذّر تحميل حالة المفتاح</p>
          ) : null}

          <label className="block">
            <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">مفتاح المزوّد</span>
            <input
              value={apiKey}
              onChange={(event) => setApiKey(event.target.value)}
              type="password"
              dir="ltr"
              autoComplete="off"
              spellCheck={false}
              placeholder={messaging === null ? "—" : saved === null ? "الصق المفتاح" : "مفتاح جديد (اتركه فارغًا للإبقاء على الحالي)"}
              className="input"
            />
            {/* The state of what is saved, and where it comes from: the one line a manager
                needs before he decides to replace it. */}
            {messaging === null ? (
              <span className="mt-1 block text-[12px] text-[var(--muted)]">جارٍ قراءة المفتاح…</span>
            ) : messaging.keySet ? (
              <span className="mt-1 flex flex-wrap items-baseline gap-x-2 text-[12px] text-[var(--muted)]">
                <span className="font-semibold text-[var(--ink)]">{sourceLine}</span>
                {stamp(messaging.updatedAt) === null ? null : <span>آخر حفظ {stamp(messaging.updatedAt)}</span>}
              </span>
            ) : (
              <span className="mt-1 block text-[12px] font-semibold text-[var(--alert)]">
                لا يوجد مفتاح — لن يصل كود الدخول لأي مريض.
              </span>
            )}
          </label>

          <div className="grid gap-3 sm:grid-cols-3">
            <label className="block sm:col-span-2">
              <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">عنوان المزوّد</span>
              <input
                value={baseUrl}
                onChange={(event) => setBaseUrl(event.target.value)}
                dir="ltr"
                spellCheck={false}
                className="input"
              />
            </label>
            <label className="block">
              <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">لغة الرسالة</span>
              <select value={language} onChange={(event) => setLanguage(event.target.value)} className="input">
                <option value="ar">العربية</option>
                <option value="en">English</option>
              </select>
            </label>
          </div>

          <p className="text-[12px] text-[var(--muted)]">
            المفتاح يُحفظ مشفّرًا ولا يمكن عرضه بعد الحفظ، وأربعة أحرف منه هي ما يظهر هنا. المزوّد الحالي:{" "}
            <span dir="ltr" className="text-[var(--ink)]">Authevo</span>
          </p>
        </div>

        <div className="border-t border-[var(--line)] pt-3 xl:col-span-5 xl:border-s xl:border-t-0 xl:ps-4 xl:pt-0">
          <span className="mb-1 block text-[12px] font-semibold text-[var(--muted)]">اختبار الإرسال</span>
          <div className="flex flex-wrap items-end gap-2">
            <label className="min-w-0 flex-1">
              <span className="sr-only">رقم الاختبار</span>
              <input
                value={testPhone}
                onChange={(event) => setTestPhone(event.target.value)}
                dir="ltr"
                inputMode="tel"
                placeholder="+201234567890"
                className="input"
              />
            </label>
            <button
              type="button"
              disabled={testing}
              onClick={() => void test()}
              className="btn btn-ghost btn-sm shrink-0 border border-[var(--line)]"
            >
              <Send size={14} />
              {testing ? "جارٍ الإرسال…" : "إرسال رسالة تجريبية"}
            </button>
          </div>

          <p className="mt-2 text-[12px] text-[var(--muted)]">
            الرسالة التجريبية رسالة حقيقية تُرسل الآن إلى الرقم المكتوب، بكود ظاهر هو {"000000"} وليس كودًا لأحد.
          </p>

          {answer === null ? null : answer.ok ? (
            <div className="mt-3 border-s-2 border-[var(--ink)] ps-2">
              <p className="text-[12px] font-semibold text-[var(--ink)]">
                قبل المزوّد الرسالة{answer.status === null ? "" : ` (${answer.status})`}.
              </p>
              {raw === null ? null : (
                <pre dir="ltr" className="mt-1 max-h-40 overflow-auto whitespace-pre-wrap break-all text-[11px] text-[var(--muted)]">
                  {raw}
                </pre>
              )}
            </div>
          ) : (
            <div className="mt-3 border-s-2 border-[var(--alert)] ps-2">
              <p className="flex flex-wrap items-baseline gap-x-2 text-[12px] font-semibold text-[var(--alert)]">
                رُفضت الرسالة
                {answer.errorCode === null ? null : (
                  <span dir="ltr" className="font-mono text-[11px]">
                    {answer.errorCode}
                  </span>
                )}
                {answer.status === null ? null : <span className="tabular-nums">({answer.status})</span>}
              </p>
              {answer.message === null ? null : <p className="mt-1 text-[12px] text-[var(--ink)]">{answer.message}</p>}
              {raw === null ? null : (
                <pre dir="ltr" className="mt-1 max-h-40 overflow-auto whitespace-pre-wrap break-all text-[11px] text-[var(--muted)]">
                  {raw}
                </pre>
              )}
            </div>
          )}
        </div>
      </div>
    </section>
  );
}
