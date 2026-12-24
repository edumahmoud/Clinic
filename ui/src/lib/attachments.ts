/**
 * The images and PDFs that hang off one clinical note.
 *
 * The rules are the API's, restated here so a file that would be refused is refused
 * before it travels: the server caps a file at 4 MB (it runs as a serverless function
 * that refuses a body over 4.5 MB before PHP sees it) and takes PDF, JPEG and PNG only.
 * The console says the same thing in the same numbers rather than discovering the limit
 * halfway through an upload.
 */

import { useCallback, useEffect, useState } from "react";

export interface Attachment {
  id: string;
  filename: string;
  mime_type: string;
  byte_size: number;
  uploaded_by_user_id: string;
  created_at: string;
  download_url: string;
}

export const ATTACHMENT_MAX_BYTES = 4194304;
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
    return `«${file.name}» أكبر من ٤ ميجابايت، فلم يُرفع.`;
  }

  return null;
}

/** The API's refusal reasons, said as sentences. */
const REFUSALS: Record<string, string> = {
  attachment_required: "لم يصل أي ملف إلى الخادم.",
  unsupported_attachment_type: `الخادم لا يقبل هذا النوع. المقبول: ${ATTACHMENT_TYPES_LABEL}.`,
  attachment_too_large: "الخادم يرفض أي ملف أكبر من ٤ ميجابايت.",
  not_the_record_author: "المرفقات يضيفها كاتب الملاحظة وحده، لا غيرُه.",
  // The API's own reason string for a disk that dies with the instance.
  attachment_storage_not_durable: "التخزين على الخادم غير مهيّأ بعد، فلا تُحفظ الملفات.",
};

const reasonOf = (body: unknown): string | null => {
  if (typeof body !== "object" || body === null) return null;

  const reason = (body as { reason?: unknown }).reason;

  return typeof reason === "string" ? reason : null;
};

export type UploadAnswer = { ok: true; attachment: Attachment } | { ok: false; message: string };

/**
 * One file, with progress.
 *
 * XMLHttpRequest rather than fetch because only XHR reports how much of the body has
 * gone up; a 4 MB file on a clinic's line is long enough that a spinner with no number
 * reads as a hang.
 */
export function uploadAttachment(
  providerId: string,
  recordId: string,
  file: File,
  onProgress: (percent: number) => void,
): Promise<UploadAnswer> {
  return new Promise((resolve) => {
    const body = new FormData();
    body.append("file", file);

    const request = new XMLHttpRequest();
    request.open("POST", `/api/proxy/providers/${encodeURIComponent(providerId)}/medical-records/${encodeURIComponent(recordId)}/attachments`);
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
          resolve({ ok: false, message: `رُفع «${file.name}» لكن الخادم لم يُرجع المرفق.` });
          return;
        }
        onProgress(100);
        resolve({ ok: true, attachment });
        return;
      }

      const reason = reasonOf(parsed);
      const said = reason === null ? null : REFUSALS[reason];
      resolve({
        ok: false,
        message: said ?? `تعذّر رفع «${file.name}». حاول مرة أخرى، وإن تكرر فحدّث الصفحة.`,
      });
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

  if (answer === null) return { ok: false, message: "تعذّر الوصول إلى الخادم." };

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
