"use client";

import { useRef, useState } from "react";

import type { AttachmentKind } from "@/lib/attachments";
import { AlertCircle, Download, FileImage, FileText, Loader2, Paperclip, Trash2 } from "lucide-react";
import {
  ATTACHMENT_ACCEPT,
  ATTACHMENT_FALLBACK_LABEL,
  ATTACHMENT_MAX_LABEL,
  ATTACHMENT_TYPES_LABEL,
  attachmentProblem,
  attachmentSize,
  attachmentWhen,
  deleteAttachment,
  signedUploadUnavailable,
  uploadAttachment,
  type Attachment,
} from "@/lib/attachments";

/**
 * The attachments on one note: what is there, and the one control that adds another.
 *
 * The list is the API's answer, not the console's memory: after an upload or a delete the
 * screen re-reads, so what is on the page is what the server holds. A refusal keeps the
 * file's name in the sentence, because "the upload failed" over four files tells nobody
 * which one to try again.
 */
/** The four kinds, in the order a visit produces them, and the words the doctor reads. */
const ATTACHMENT_KINDS: { key: AttachmentKind; label: string }[] = [
  { key: "imaging", label: "أشعة" },
  { key: "lab", label: "تحاليل" },
  { key: "report", label: "تقارير" },
  { key: "other", label: "ملفات أخرى" },
];

export function RecordAttachments({
  providerId,
  recordId,
  attachments,
  canAdd,
  onChanged,
}: {
  providerId: string;
  recordId: string;
  attachments: Attachment[];
  canAdd: boolean;
  onChanged: () => void;
}) {
  const input = useRef<HTMLInputElement | null>(null);
  const [busy, setBusy] = useState<string | null>(null);
  const [percent, setPercent] = useState(0);
  const [failure, setFailure] = useState<string | null>(null);
  const [deleting, setDeleting] = useState<string | null>(null);
  // What the next file is. An X-ray and a lab result are read for different reasons, and
  // a single list of files made the doctor open them to find out which was which.
  const [kind, setKind] = useState<AttachmentKind>("other");

  const add = async (file: File): Promise<void> => {
    const problem = attachmentProblem(file);

    if (problem !== null) {
      setFailure(problem);
      return;
    }

    setFailure(null);
    setBusy(file.name);
    setPercent(0);

    const answer = await uploadAttachment(providerId, recordId, file, setPercent, kind);

    setBusy(null);
    setPercent(0);

    if (!answer.ok) {
      setFailure(answer.message);
      return;
    }

    onChanged();
  };

  const remove = async (attachment: Attachment): Promise<void> => {
    setFailure(null);
    setDeleting(attachment.id);

    const answer = await deleteAttachment(providerId, recordId, attachment.id);

    setDeleting(null);

    if (!answer.ok) {
      setFailure(answer.message);
      return;
    }

    onChanged();
  };

  return (
    <div className="mt-3 border-t border-[var(--line)] pt-2.5">
      <div className="mb-2 flex items-center justify-between gap-2">
        <p className="flex items-center gap-1 text-[12px] font-semibold text-[var(--muted)]">
          <Paperclip size={11} /> المرفقات
          {attachments.length === 0 ? <span className="font-normal"> · لا مرفقات بعد</span> : null}
        </p>
        {canAdd ? (
          <>
            {/* What the file is, chosen before it is attached: the doctor knows it is an
                X-ray, and the patient reads by that word rather than by the file name. */}
            <select
              value={kind}
              disabled={busy !== null}
              onChange={(event) => setKind(event.target.value as AttachmentKind)}
              className="me-2 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-1.5 py-0.5 text-[12px] text-[var(--ink)] disabled:opacity-40"
              aria-label="نوع الملف"
            >
              {ATTACHMENT_KINDS.map((one) => (
                <option key={one.key} value={one.key}>
                  {one.label}
                </option>
              ))}
            </select>
            <input
              ref={input}
              type="file"
              accept={ATTACHMENT_ACCEPT}
              className="hidden"
              onChange={(event) => {
                const file = event.target.files?.[0];
                event.target.value = "";
                if (file !== undefined) void add(file);
              }}
            />
            <button
              type="button"
              disabled={busy !== null}
              onClick={() => input.current?.click()}
              className="text-[12px] font-semibold text-[var(--brand)] hover:underline disabled:opacity-40"
            >
              {busy === null ? "إضافة مرفق" : "جارٍ الرفع…"}
            </button>
          </>
        ) : null}
      </div>

      {busy !== null ? (
        <div className="mb-2">
          <div className="flex items-center justify-between gap-2 text-[12px] text-[var(--muted-strong)]">
            <span className="flex min-w-0 items-center gap-1.5">
              <Loader2 size={12} className="shrink-0 animate-spin" />
              <span className="truncate">{busy}</span>
            </span>
            <span className="shrink-0 tabular-nums">{percent}%</span>
          </div>
          <div className="mt-1 h-[3px] w-full bg-[var(--line-soft)]">
            <div className="h-[3px] bg-[var(--brand)] transition-[width] duration-150" style={{ width: `${percent}%` }} />
          </div>
        </div>
      ) : null}

      {failure !== null ? (
        <p className="mb-2 flex items-start gap-1.5 border border-[var(--alert-line)] bg-[var(--alert-soft)] px-2 py-1.5 text-[12px] leading-5 text-[var(--alert)]" role="alert">
          <AlertCircle size={12} className="mt-1 shrink-0" />
          <span>{failure}</span>
        </p>
      ) : null}

      {attachments.length === 0 ? null : (
        <div className="space-y-3">
          {ATTACHMENT_KINDS.filter((one) => attachments.some((file) => (file.kind ?? "other") === one.key)).map((one) => (
            <div key={one.key}>
              <p className="mb-1 text-[11px] font-semibold text-[var(--muted)]">{one.label}</p>
              <ul className="divide-y divide-[var(--line-soft)]">
          {attachments.filter((file) => (file.kind ?? "other") === one.key).map((attachment) => (
            <li key={attachment.id} className="flex items-center gap-2 py-1.5">
              {attachment.mime_type.startsWith("image/") ? (
                <FileImage size={14} className="shrink-0 text-[var(--muted)]" />
              ) : (
                <FileText size={14} className="shrink-0 text-[var(--muted)]" />
              )}
              <a
                href={attachment.download_url}
                target="_blank"
                rel="noopener noreferrer"
                className="min-w-0 flex-1 truncate text-[12px] font-semibold text-[var(--ink)] hover:text-[var(--brand)]"
              >
                {attachment.filename}
              </a>
              <span className="shrink-0 text-[12px] tabular-nums text-[var(--muted)]">{attachmentSize(attachment.byte_size)}</span>
              <span className="hidden shrink-0 text-[12px] text-[var(--muted)] sm:block">{attachmentWhen(attachment.created_at)}</span>
              <a
                href={attachment.download_url}
                target="_blank"
                rel="noopener noreferrer"
                className="grid size-6 shrink-0 place-items-center text-[var(--muted)] hover:text-[var(--brand)]"
                aria-label={`تنزيل ${attachment.filename}`}
              >
                <Download size={13} />
              </a>
              {canAdd ? (
                <button
                  type="button"
                  disabled={deleting === attachment.id}
                  onClick={() => void remove(attachment)}
                  className="grid size-6 shrink-0 place-items-center text-[var(--muted)] hover:text-[var(--alert)] disabled:opacity-40"
                  aria-label={`حذف ${attachment.filename}`}
                >
                  <Trash2 size={13} />
                </button>
              ) : null}
            </li>
          ))}
              </ul>
            </div>
          ))}
        </div>
      )}

      {canAdd ? (
        <p className="mt-1.5 text-[12px] text-[var(--muted)]">
          {signedUploadUnavailable()
            ? `المقبول: ${ATTACHMENT_TYPES_LABEL}، وبحد أقصى ${ATTACHMENT_FALLBACK_LABEL} للملف.`
            : `المقبول: ${ATTACHMENT_TYPES_LABEL}، وبحد أقصى ${ATTACHMENT_MAX_LABEL} للملف. الملف يُرفع إلى التخزين مباشرة.`}
        </p>
      ) : null}
    </div>
  );
}
