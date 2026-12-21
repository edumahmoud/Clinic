"use client";

import { ClipboardList, Pencil, Tag } from "lucide-react";
import { useState } from "react";
import { EmptyState, ListToolbar, Modal, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { updateOffering, useCatalogue, type CatalogueOffering } from "@/lib/centre";
import { money } from "@/lib/format";
import { canCapability } from "@/lib/permissions";

/** The two ways a service is booked, as the API names them. */
const MODE_LABEL: Record<string, string> = {
  instant: "موعد مؤكد فورًا",
  approval: "طلب يُراجع",
};

/** When the money is collected, as the API names it. */
const POLICY_LABEL: Record<string, string> = {
  online_required: "الدفع أونلاين إلزامي",
  pay_at_clinic: "الدفع في المركز",
  either: "أونلاين أو في المركز",
};

/**
 * The centre's services and what each one costs.
 *
 * Every row is the catalogue's own: a service, and under it the offerings that price it -
 * which doctor, which branch, how long, how much. A price is written where the API keeps
 * it, on the offering (`PATCH providers/{provider}/offerings/{offering}`), and only by the
 * people the API lets write one: a screen that showed the control to everybody would be
 * offering a door the server shuts.
 */
export default function ServicesPage() {
  const { providerId, profile } = useSession();
  const { toast } = useToast();
  const { data, state, forbidden, reload } = useCatalogue(providerId);
  const [query, setQuery] = useState("");

  const [editing, setEditing] = useState<{ offering: CatalogueOffering; service: string } | null>(null);
  const [price, setPrice] = useState("");
  const [duration, setDuration] = useState(30);
  const [mode, setMode] = useState("instant");
  const [policy, setPolicy] = useState("pay_at_clinic");
  const [busy, setBusy] = useState(false);

  // Prices are the centre's commercial terms: the supervisor sets them, and the staff
  // grant is what the API asks for from anybody else.
  const canPrice = profile !== null && !profile.readOnly && (profile.roles.includes("provider_supervisor") || canCapability(profile, "staff"));

  const doctorName = (id: string) => data.doctors.find((doctor) => doctor.id === id)?.name ?? "طبيب";
  const branchName = (id: string | null) =>
    id === null ? "كل الفروع" : data.branches.find((branch) => branch.id === id)?.name ?? "فرع";

  const needle = query.trim();
  const services = data.services.filter(
    (service) =>
      needle === "" ||
      service.nameAr.includes(needle) ||
      service.nameEn.toLowerCase().includes(needle.toLowerCase()) ||
      service.code.includes(needle),
  );

  const openPrice = (offering: CatalogueOffering, service: string) => {
    setPrice(String(offering.priceMinor / 100));
    setDuration(offering.durationMinutes);
    setMode(offering.bookingMode);
    setPolicy(offering.collectionPolicy);
    setEditing({ offering, service });
  };

  const savePrice = async () => {
    if (providerId === null || editing === null) return;

    const minor = Math.round(Number(price === "" ? "0" : price) * 100);

    if (!Number.isFinite(minor) || minor < 0) {
      toast("سعر غير صالح", "اكتب مبلغًا صحيحًا أو صفرًا.", "warning");

      return;
    }

    setBusy(true);
    try {
      await updateOffering(providerId, editing.offering.id, {
        price_minor: minor,
        duration_minutes: duration,
        booking_mode: mode,
        collection_policy: policy,
      });
      toast("حُفظ السعر", `${editing.service} · ${money(minor, editing.offering.currency)}`, "success");
      setEditing(null);
      reload();
    } catch {
      toast("لم يُحفظ", "رفض الخادم التعديل. الأسعار لمن يملك صلاحية الفريق.", "warning");
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الخدمات والأسعار"
        title="خدمات المركز وأسعارها"
        subtitle="كل خدمة كما هي في كتالوج المركز، ومعها من يقدّمها وبأي سعر."
      />

      <div className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
            <ClipboardList size={19} />
          </span>
          <div>
            <p className="text-[20px] font-bold leading-none text-[#0b2321]">{data.services.length}</p>
            <p className="mt-1 text-[11px] font-semibold text-[#77837d]">خدمة</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[var(--brand-soft)] text-[var(--brand)]">
            <Tag size={19} />
          </span>
          <div>
            <p className="text-[20px] font-bold leading-none text-[#0b2321]">{data.offerings.length}</p>
            <p className="mt-1 text-[11px] font-semibold text-[#77837d]">سعر معروض</p>
          </div>
        </div>
      </div>

      <div className="panel p-4 sm:p-5">
        <ListToolbar search={<SearchInput value={query} onChange={setQuery} placeholder="اسم الخدمة أو رمزها…" />}>
          <h2 className="text-[16.5px] font-bold text-[#0b2321]">
            الخدمات
            <span className="ms-2 text-[11.5px] font-semibold text-[#8b9690]">
              {state === "loading" ? "جارٍ التحميل…" : `${services.length} معروضة`}
            </span>
          </h2>
        </ListToolbar>

        {state === "error" ? (
          <p className="py-6 text-center text-[12.5px] font-semibold text-[#a3432c]">
            {forbidden ? "الكتالوج يُعرض لمن يعمل في المركز." : "تعذّر تحميل الخدمات"}
          </p>
        ) : services.length === 0 && state === "ready" ? (
          <EmptyState
            icon={<ClipboardList size={20} />}
            title="لا خدمات بعد"
            body="لم يُرجع كتالوج المركز أي خدمة. الخدمات تُضاف من تطبيق المركز."
          />
        ) : (
          <div className="space-y-2.5">
            {services.map((service) => {
              const offerings = data.offerings.filter((offering) => offering.serviceId === service.id);

              return (
                <div key={service.id} className="rounded-2xl border border-[#e6ebe6] bg-white p-3.5">
                  <div className="flex flex-wrap items-center gap-2">
                    <p className="text-[13.5px] font-bold text-[#0b2321]">{service.nameAr}</p>
                    <span className="text-[11.5px] text-[#8b9690]">{service.nameEn}</span>
                    <ToneBadge tone="gray">{service.code}</ToneBadge>
                    <span className="ms-auto text-[11.5px] font-semibold text-[#77837d]">{service.durationMinutes} دقيقة</span>
                  </div>

                  {offerings.length === 0 ? (
                    <p className="mt-2 text-[11.5px] text-[#8b9690]">لا سعر معروض لهذه الخدمة بعد.</p>
                  ) : (
                    <div className="mt-2.5 grid gap-1.5 sm:grid-cols-2 xl:grid-cols-3">
                      {offerings.map((offering) => (
                        <div key={offering.id} className="flex items-center justify-between gap-2 rounded-xl bg-[var(--brand-tint)] px-2.5 py-2">
                          <div className="min-w-0">
                            <p className="truncate text-[12px] font-semibold text-[#26332e]">{doctorName(offering.doctorId)}</p>
                            <p className="truncate text-[10.5px] text-[#8b9690]">
                              {branchName(offering.branchId)} · {offering.durationMinutes} دقيقة ·{" "}
                              {MODE_LABEL[offering.bookingMode] ?? offering.bookingMode}
                              {POLICY_LABEL[offering.collectionPolicy] ? ` · ${POLICY_LABEL[offering.collectionPolicy]}` : ""}
                            </p>
                          </div>
                          <div className="flex shrink-0 items-center gap-1.5">
                            <span className="text-[12.5px] font-bold text-[var(--brand)]">
                              {money(offering.priceMinor, offering.currency)}
                            </span>
                            {canPrice ? (
                              <button
                                type="button"
                                onClick={() => openPrice(offering, service.nameAr)}
                                aria-label={`تعديل سعر ${service.nameAr}`}
                                className="grid size-7 place-items-center rounded-lg text-[var(--brand)] hover:bg-white"
                              >
                                <Pencil size={12} />
                              </button>
                            ) : null}
                          </div>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        )}
      </div>

      <Modal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title="سعر الخدمة"
        subtitle={
          editing === null
            ? ""
            : `${editing.service} · ${doctorName(editing.offering.doctorId)} · ${branchName(editing.offering.branchId)}`
        }
        footer={
          <>
            <button type="button" onClick={() => setEditing(null)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy} onClick={() => void savePrice()} className="btn btn-primary btn-sm">
              {busy ? "جارٍ الحفظ…" : "احفظ السعر"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="offering-price">
                السعر ({editing === null ? "" : editing.offering.currency})
              </label>
              <input
                id="offering-price"
                dir="ltr"
                inputMode="decimal"
                className="input"
                value={price}
                onChange={(event) => setPrice(event.target.value)}
              />
            </div>
            <div>
              <label className="label" htmlFor="offering-duration">
                مدة الزيارة (دقيقة)
              </label>
              <input
                id="offering-duration"
                type="number"
                min={5}
                max={480}
                className="input"
                value={duration}
                onChange={(event) => setDuration(Number(event.target.value))}
              />
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="offering-mode">
                طريقة الحجز
              </label>
              <select id="offering-mode" className="input" value={mode} onChange={(event) => setMode(event.target.value)}>
                <option value="instant">موعد مؤكد فورًا</option>
                <option value="approval">طلب يُراجع</option>
              </select>
            </div>
            <div>
              <label className="label" htmlFor="offering-policy">
                تحصيل المبلغ
              </label>
              <select id="offering-policy" className="input" value={policy} onChange={(event) => setPolicy(event.target.value)}>
                <option value="pay_at_clinic">الدفع في المركز</option>
                <option value="online_required">الدفع أونلاين إلزامي</option>
                <option value="either">أونلاين أو في المركز</option>
              </select>
            </div>
          </div>

          <p className="rounded-xl bg-[var(--brand-tint)] px-3 py-2 text-[11.5px] leading-5 text-[#66736d]">
            السعر يُكتب على هذا العرض نفسه (طبيب وفرع وخدمة)، ويُسجَّل في سجل التدقيق. تغييره لا يغيّر أسعار
            الخدمة عند بقية الأطباء أو الفروع.
          </p>
        </div>
      </Modal>
    </div>
  );
}
