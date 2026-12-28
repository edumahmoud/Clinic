/**
 * The images and PDFs that hang off one clinical note.
 *
 * A file the API can carry in one request goes through the API: a scan that has to be
 * attached today cannot wait on the bucket's browser-upload rule. A file the API cannot
 * carry - anything over 4 MB, because the serverless function refuses a body over 4.5 MB,
 * not because of any rule of the centre's - asks for a signed upload, goes straight into
 * the bucket, and then tells the API to record it. That is what keeps the old 4 MB
 * ceiling from being the ceiling at all: up to 50 MB.
 *
 * The steps are the API's, and so are the numbers: PDF, JPEG and PNG, 50 MB, a signed
 * URL that lives 15 minutes, and the same author check on the signing step as on the
 * record step. A file that would be refused is refused here first, in the same words,
 * rather than discovered halfway up.
 */

import { useCallback, useEffect, useState } from "react";

export interface Attachment {
  id: string;
  filename: string;
  mime_type: string;
  /** What the file is. A deployment older than the field sends nothing. */
  kind?: AttachmentKind;
  byte_size: number;
  uploaded_by_user_id: string;
  created_at: string;
  download_url: string;
}

export const ATTACHMENT_MAX_BYTES = 52428800;
/** What a body through the API can still carry, for a deployment without the signed route. */
const LEGACY_MAX_BYTES = 4194304;
export const ATTACHMENT_MAX_LABEL = "٥٠ ميجا";
/** What a server without the signed route can carry: the old request-body ceiling. */
export const ATTACHMENT_FALLBACK_LABEL = "٤ ميجابايت";

// Set once a server answers the signing call with 404/405: this deployment does not have
// the signed route, so the screen stops promising a limit it cannot honour.
let signedRouteMissing = false;

export function signedUploadUnavailable(): boolean {
  return signedRouteMissing;
}
export const ATTACHMENT_ACCEPT = "application/pdf,image/jpeg,image/png";
export const ATTACHMENT_TYPES_LABEL = "PDF أو JPG أو PNG";

/** What is wrong with this file, in a sentence a person can act on. Null means it is fine. */
export function attachmentProblem(file: File): string | null {
  if (!["application/pdf", "image/jpeg", "image/png"].includes(file.type)) {
    return `«${file.name}» ليس ملفًا مقبولًا. المقبول: ${ATTACHMENT_TYPES_LABEL}.`;
  }

  if (file.size <= 0) {
    return `«${file.name}» فارغ، فلم يُرفع.`;
  }

  if (file.size > ATTACHMENT_MAX_BYTES) {
    return `«${file.name}» أكبر من ${ATTACHMENT_MAX_LABEL}، فلم يُرفع.`;
  }

  return null;
}

/** The API's refusal reasons, said as sentences. */
const REFUSALS: Record<string, string> = {
  attachment_required: "لم يصل أي ملف. أعد اختياره وحاول تاني.",
  unsupported_attachment_type: `هذا النوع غير مقبول. المقبول: ${ATTACHMENT_TYPES_LABEL}.`,
  attachment_too_large: `أقصى حجم للملف ${ATTACHMENT_MAX_LABEL}. اختر ملفًا أصغر.`,
  not_the_record_author: "المرفقات يضيفها كاتب الملاحظة وحده، لا غيرُه.",
  // The API's own reason string for a disk that dies with the instance.
  attachment_storage_not_durable: "حفظ الملفات غير متاح حاليًا. أخبر مدير المركز.",
  // The record step's own refusals: the file reached the bucket but the API would not
  // own it, or what arrived is not what was signed.
  attachment_upload_missing: "لم يصل الملف إلى التخزين. أعد المحاولة.",
  attachment_size_mismatch: "حجم الملف في التخزين لا يطابق ما طُلب رفعه. أعد المحاولة.",
  attachment_type_mismatch: "نوع الملف في التخزين لا يطابق ما طُلب رفعه. أعد المحاولة.",
  attachment_path_not_ours: "مسار الملف ليس من مسارات المركز. أعد المحاولة.",
  attachment_already_recorded: "الملف مسجّل بالفعل على هذه الملاحظة.",
};

const reasonOf = (body: unknown): string | null => {
  if (typeof body !== "object" || body === null) return null;

  const reason = (body as { reason?: unknown }).reason;

  return typeof reason === "string" ? reason : null;
};

export type UploadAnswer = { ok: true; attachment: Attachment } | { ok: false; message: string };

/** The four kinds a file can be. A file that names none is «other». */
export type AttachmentKind = "imaging" | "lab" | "report" | "other";

/** What the API signed: where to put the bytes, and how. */
interface SignedUpload {
  path: string;
  url: string;
  method: string;
  headers: Record<string, string>;
}

interface SignedAnswer {
  upload?: Partial<SignedUpload>;
  limits?: { max_bytes?: number };
}

/**
 * One file: ask for a signed upload, put the bytes straight into the bucket, then tell
 * the API to record it.
 *
 * Progress is reported as it happens - signing, then the PUT, then the record - because
 * a 40 MB file on a clinic's line is long enough that a spinner with no number reads as
 * a hang. XMLHttpRequest carries the PUT because only XHR reports how much of the body
 * has gone up.
 *
 * A file that never reaches the bucket leaves no row: the record step is what creates
 * the attachment, so a failed or abandoned PUT records nothing.
 */
export async function uploadAttachment(
  providerId: string,
  recordId: string,
  file: File,
  onProgress: (percent: number) => void,
  /** What the file is: an X-ray, a lab result, a report, or something else. */
  kind: AttachmentKind = "other",
): Promise<UploadAnswer> {
  const base = `/api/proxy/providers/${encodeURIComponent(providerId)}/medical-records/${encodeURIComponent(recordId)}/attachments`;

  onProgress(0);

  // A file the API can carry in one request goes through the API, not the bucket. The
  // bucket's CORS rule is not the console's to set, and a scan the desk needs attached
  // today cannot wait for it to be set. The signed path stays for what the API cannot
  // carry: the function refuses a body over 4.5 MB, so anything above 4 MB still goes
  // straight to the bucket.
  if (file.size <= LEGACY_MAX_BYTES) {
    const throughApi = await uploadThroughApi(base, file, onProgress, kind);

    if (throughApi.ok || signedRouteMissing) return throughApi;

    // The API refused it. If the refusal names the file, it will be refused the same way
    // by the bucket, so it is the answer; if it does not, one try the other way costs
    // less than a second refusal in the desk's face.
    if (throughApi.message.includes("«")) return throughApi;

    const signed = await askToSign(`${base}/sign`, file, kind);
    if (signed !== "not_signed_yet" && signed.ok) return putAndRecord(base, signed.upload, file, onProgress, kind);

    return throughApi;
  }

  const signed = await askToSign(`${base}/sign`, file, kind);

  // A deployment that has not got the signed route yet cannot take a file this size at
  // all, and saying so is better than telling the desk the upload is broken.
  if (signed === "not_signed_yet") {
    return {
      ok: false,
      message: `«${file.name}» أكبر من ${ATTACHMENT_FALLBACK_LABEL}. اختر ملفًا أصغر.`,
    };
  }

  if (signed.ok === false) return signed;

  return putAndRecord(base, signed.upload, file, onProgress, kind);
}

/** The signed path: the bytes to the bucket, then the API records what arrived. */
async function putAndRecord(
  base: string,
  upload: SignedUpload,
  file: File,
  onProgress: (percent: number) => void,
  kind: AttachmentKind,
): Promise<UploadAnswer> {
  onProgress(5);
  const put = await putBytes(upload, file, (percent) => onProgress(5 + Math.round(percent * 0.9)));
  if (put !== null) return { ok: false, message: put };

  onProgress(95);
  return record(base, upload, file, () => onProgress(100), kind);
}

/** Step one: what the API will accept, and where it wants the bytes. */
async function askToSign(
  path: string,
  file: File,
  kind: AttachmentKind,
): Promise<{ ok: true; upload: SignedUpload } | { ok: false; message: string } | "not_signed_yet"> {
  const answer = await fetch(path, {
    method: "POST",
    cache: "no-store",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ filename: file.name, mime_type: file.type, byte_size: file.size, kind }),
  }).catch(() => null);

  // The signed route is newer than this console: a 404 or 405 means this server does not
  // have it, which is not the file's fault and is not a refusal either.
  if (answer !== null && (answer.status === 404 || answer.status === 405)) {
    signedRouteMissing = true;

    return "not_signed_yet";
  }
  if (answer === null) return { ok: false, message: `تعذّر رفع «${file.name}». تحقّق من الاتصال وحاول تاني.` };

  const body = (await answer.json().catch(() => null)) as SignedAnswer | null;

  if (!answer.ok) {
    const said = REFUSALS[reasonOf(body) ?? ""];
    return { ok: false, message: said ?? `تعذّر رفع «${file.name}». حاول مرة أخرى، وإن تكرر فحدّث الصفحة.` };
  }

  const upload = body?.upload;
  if (
    typeof upload?.path !== "string" ||
    typeof upload.url !== "string" ||
    typeof upload.method !== "string" ||
    typeof upload.headers !== "object" ||
    upload.headers === null
  ) {
    return { ok: false, message: `تعذّر تجهيز مكان لـ«${file.name}». حاول تاني.` };
  }

  return { ok: true, upload: { path: upload.path, url: upload.url, method: upload.method, headers: upload.headers } };
}

/** Step two: the bytes go to the bucket, with exactly the headers the API signed. */
function putBytes(upload: SignedUpload, file: File, onProgress: (percent: number) => void): Promise<string | null> {
  return new Promise((resolve) => {
    const request = new XMLHttpRequest();
    request.open(upload.method, upload.url);
    request.timeout = 15 * 60 * 1000;
    for (const [name, value] of Object.entries(upload.headers)) request.setRequestHeader(name, value);
    request.upload.onprogress = (event) => {
      if (event.lengthComputable && event.total > 0) onProgress(Math.round((event.loaded / event.total) * 100));
    };
    request.onerror = () => resolve(`تعذّر رفع «${file.name}» إلى التخزين: انقطع الاتصال.`);
    request.ontimeout = () => resolve(`تعذّر رفع «${file.name}» إلى التخزين: انتهى وقت الانتظار.`);
    request.onload = () => {
      if (request.status >= 200 && request.status < 300) {
        resolve(null);
        return;
      }

      resolve(`تعذّر رفع «${file.name}» إلى التخزين. أعد المحاولة.`);
    };
    request.send(file);
  });
}

/** Step three: the API records what is now in the bucket, and answers with the row. */
async function record(
  base: string,
  upload: SignedUpload,
  file: File,
  done: () => void,
  kind: AttachmentKind,
): Promise<UploadAnswer> {
  const answer = await fetch(`${base}/record`, {
    method: "POST",
    cache: "no-store",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ path: upload.path, filename: file.name, mime_type: file.type, byte_size: file.size, kind }),
  }).catch(() => null);

  if (answer === null) return { ok: false, message: `رُفع «${file.name}» لكن لم يُسجَّل على الملاحظة. أعد المحاولة.` };

  const body = (await answer.json().catch(() => null)) as { attachment?: Attachment } | null;

  if (!answer.ok) {
    const said = REFUSALS[reasonOf(body) ?? ""];
    return {
      ok: false,
      message: said ?? `رُفع «${file.name}» لكن لم يُسجَّل على الملاحظة. أعد المحاولة.`,
    };
  }

  const attachment = body?.attachment;
  if (attachment === undefined) return { ok: false, message: `رُفع «${file.name}» لكن لم يصل. حاول تاني.` };

  done();
  return { ok: true, attachment };
}

/** The older route: one multipart body through the API, for a server without signing. */
function uploadThroughApi(base: string, file: File, onProgress: (percent: number) => void, kind: AttachmentKind): Promise<UploadAnswer> {
  return new Promise((resolve) => {
    const body = new FormData();
    body.append("file", file);
    body.append("kind", kind);

    const request = new XMLHttpRequest();
    request.open("POST", base);
    request.upload.onprogress = (event) => {
      if (event.lengthComputable && event.total > 0) onProgress(Math.round((event.loaded / event.total) * 100));
    };
    request.onerror = () => resolve({ ok: false, message: `تعذّر رفع «${file.name}»: انقطع الاتصال.` });
    request.ontimeout = () => resolve({ ok: false, message: `تعذّر رفع «${file.name}»: انتهى وقت الانتظار.` });
    request.onload = () => {
      let parsed: unknown = null;
      try {
        parsed = JSON.parse(request.responseText);
      } catch {
        parsed = null;
      }

      if (request.status === 201 || request.status === 200) {
        const attachment = (parsed as { attachment?: Attachment } | null)?.attachment;
        if (attachment === undefined) {
          resolve({ ok: false, message: `رُفع «${file.name}» لكن لم يصل. حاول تاني.` });
          return;
        }
        onProgress(100);
        resolve({ ok: true, attachment });
        return;
      }

      const said = REFUSALS[reasonOf(parsed) ?? ""];
      resolve({ ok: false, message: said ?? `تعذّر رفع «${file.name}». حاول مرة أخرى، وإن تكرر فحدّث الصفحة.` });
    };
    request.send(body);
  });
}

export async function deleteAttachment(
  providerId: string,
  recordId: string,
  attachmentId: string,
): Promise<{ ok: boolean; message: string | null }> {
  const answer = await fetch(
    `/api/proxy/providers/${encodeURIComponent(providerId)}/medical-records/${encodeURIComponent(recordId)}/attachments/${encodeURIComponent(attachmentId)}`,
    { method: "DELETE" },
  ).catch(() => null);

  if (answer === null) return { ok: false, message: "تعذّر الاتصال. تحقّق من الشبكة وحاول تاني." };

  // The API answers 200 with {deleted:true}; a 204 would be just as good an answer.
  if (answer.ok) return { ok: true, message: null };

  const body = await answer.json().catch(() => null);
  const reason = reasonOf(body);

  return {
    ok: false,
    message: (reason === null ? null : REFUSALS[reason]) ?? "لم يُحذف المرفق. حدّث الصفحة وحاول مرة أخرى.",
  };
}

/** A size a person reads at a glance: 812 بايت, 240 ك.ب, 3.4 م.ب. */
export function attachmentSize(bytes: number): string {
  if (bytes < 1024) return `${bytes} بايت`;
  if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} ك.ب`;

  return `${(bytes / (1024 * 1024)).toFixed(1)} م.ب`;
}

/**
 * The attachments on one note, read from the API.
 *
 * The console never keeps its own copy of the list: an upload or a delete re-reads, so
 * the page shows what the server holds rather than what this browser believes.
 */
export function useRecordAttachments(
  providerId: string | null,
  recordId: string | null,
): { attachments: Attachment[]; state: "idle" | "loading" | "ready" | "error"; reload: () => void } {
  const [attachments, setAttachments] = useState<Attachment[]>([]);
  const [state, setState] = useState<"idle" | "loading" | "ready" | "error">("idle");
  const [tick, setTick] = useState(0);

  const reload = useCallback(() => setTick((value) => value + 1), []);

  useEffect(() => {
    if (providerId === null || providerId === "" || recordId === null || recordId === "") {
      setAttachments([]);
      setState("idle");

      return;
    }

    let live = true;
    setState("loading");

    void fetch(
      `/api/proxy/providers/${encodeURIComponent(providerId)}/medical-records/${encodeURIComponent(recordId)}/attachments`,
      { cache: "no-store" },
    )
      .then(async (answer) => {
        const body = (await answer.json().catch(() => ({}))) as { data?: Attachment[] };

        if (!answer.ok) throw new Error("attachments_unreadable");
        if (!live) return;

        setAttachments(body.data ?? []);
        setState("ready");
      })
      .catch(() => {
        if (!live) return;

        setAttachments([]);
        setState("error");
      });

    return () => {
      live = false;
    };
  }, [providerId, recordId, tick]);

  return { attachments, state, reload };
}

/** When a file was added, as a person reads it: ٢٤ ديسمبر، ٦:٠٢ م. */
export function attachmentWhen(iso: string, timeZone = "Africa/Cairo"): string {
  const at = new Date(iso);

  if (Number.isNaN(at.getTime())) return "";

  return new Intl.DateTimeFormat("ar-EG-u-nu-latn", {
    timeZone,
    day: "numeric",
    month: "long",
    hour: "numeric",
    minute: "2-digit",
  }).format(at);
}
