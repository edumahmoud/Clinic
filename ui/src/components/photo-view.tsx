"use client";

import { useState } from "react";
import { Modal } from "@/components/ui";

/**
 * A person's picture, enlarged, with the picture itself to take away.
 *
 * The console draws faces at 26 to 64 pixels, which is enough to tell two people apart and
 * not enough to do anything with: a manager printing a badge, a doctor asking for the photo
 * on a form, or the desk sending it to a colleague all need the file. Pressing the face
 * opens it at size and offers it as a download named after the person - `image.png` in a
 * folder of ten downloads is a file nobody can find again.
 */
export function PhotoView({
  name,
  photoUrl,
  size = 40,
  className = "",
  children,
}: {
  name: string;
  photoUrl: string;
  size: number;
  className?: string;
  children: React.ReactNode;
}) {
  const [open, setOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [failed, setFailed] = useState<string | null>(null);

  const fileName = (): string => {
    // The extension comes from the address when it has one, and the type is guessed from
    // the same place: the server names its files, so this is a rename, not a conversion.
    const clean = photoUrl.split("?")[0] ?? "";
    const ext = /\.(png|jpe?g|webp)$/i.exec(clean)?.[1]?.toLowerCase() ?? "jpg";
    const safe = name.trim().replace(/[\\/:*?"<>|]+/g, "-").replace(/\s+/g, "-");

    return `صورة-${safe === "" ? "شخص" : safe}.${ext}`;
  };

  const save = async (): Promise<void> => {
    setSaving(true);
    setFailed(null);

    try {
      const answer = await fetch(photoUrl, { cache: "no-store" });

      if (!answer.ok) throw new Error(String(answer.status));

      const blob = await answer.blob();
      const url = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = url;
      link.download = fileName();
      link.click();
      URL.revokeObjectURL(url);
    } catch {
      setFailed("تعذّر تنزيل الصورة. جرّب مرة أخرى.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <>
      <button
        type="button"
        onClick={() => setOpen(true)}
        className={`cursor-zoom-in ${className}`}
        aria-label={`صورة ${name}`}
        style={{ width: size, height: size }}
      >
        {children}
      </button>
      <Modal
        open={open}
        onClose={() => setOpen(false)}
        title={name}
        subtitle="اضغط حفظ الصورة لتنزيلها."
        footer={
          <div className="flex justify-end gap-2">
            <button type="button" onClick={() => setOpen(false)} className="btn btn-ghost btn-sm">
              إغلاق
            </button>
            <button type="button" disabled={saving} onClick={() => void save()} className="btn btn-primary btn-sm">
              {saving ? "جارٍ الحفظ…" : "حفظ الصورة"}
            </button>
          </div>
        }
      >
        <div className="space-y-3">
          <img
            src={photoUrl}
            alt={name}
            className="mx-auto max-h-[60vh] w-auto max-w-full rounded-[4px] border border-[var(--line)] object-contain"
          />
          {failed === null ? null : <p className="text-[12px] font-semibold text-[var(--alert)]">{failed}</p>}
        </div>
      </Modal>
    </>
  );
}
