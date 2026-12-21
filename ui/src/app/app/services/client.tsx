"use client";

import { ClipboardList, Tag } from "lucide-react";
import { useState } from "react";
import { EmptyState, ListToolbar, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useCatalogue } from "@/lib/centre";
import { money } from "@/lib/format";

const MODE_LABEL: Record<string, string> = {
  slot: "موعد محدد",
  request: "طلب زيارة",
};

const POLICY_LABEL: Record<string, string> = {
  on_booking: "الدفع عند الحجز",
  on_visit: "الدفع عند الزيارة",
  none: "بلا دفع",
};

/**
 * The centre's services and what each one costs.
 *
 * Every row is the catalogue's own: a service, and under it the offerings that price it -
 * which doctor, which branch, how long, how much. The API can write a price
 * (`PATCH providers/{provider}/offerings/{offering}`); this screen only reads them, so it
 * offers no edit control it cannot finish.
 */
export default function ServicesPage() {
  const { providerId } = useSession();
  const { data, state, forbidden } = useCatalogue(providerId);
  const [query, setQuery] = useState("");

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

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الخدمات والأسعار"
        title="خدمات المركز وأسعارها"
        subtitle="كل خدمة كما هي في كتالوج المركز، ومعها من يقدّمها وبأي سعر."
      />

      <div className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
            <ClipboardList size={19} />
          </span>
          <div>
            <p className="text-[20px] font-bold leading-none text-[#0b2321]">{data.services.length}</p>
            <p className="mt-1 text-[11px] font-semibold text-[#77837d]">خدمة</p>
          </div>
        </div>
        <div className="panel flex items-center gap-3 p-4">
          <span className="grid size-11 place-items-center rounded-2xl bg-[#eaf6f3] text-[#0e8a74]">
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
            body="لم يرجع كتالوج المركز أي خدمة. الخدمات تُضاف من تطبيق المركز."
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
                        <div key={offering.id} className="flex items-center justify-between rounded-xl bg-[#f7faf8] px-2.5 py-2">
                          <div className="min-w-0">
                            <p className="truncate text-[12px] font-semibold text-[#26332e]">{doctorName(offering.doctorId)}</p>
                            <p className="truncate text-[10.5px] text-[#8b9690]">
                              {branchName(offering.branchId)} · {offering.durationMinutes} دقيقة ·{" "}
                              {MODE_LABEL[offering.bookingMode] ?? offering.bookingMode}
                              {POLICY_LABEL[offering.collectionPolicy] ? ` · ${POLICY_LABEL[offering.collectionPolicy]}` : ""}
                            </p>
                          </div>
                          <span className="ms-2 shrink-0 text-[12.5px] font-bold text-[#0e5e57]">
                            {money(offering.priceMinor, offering.currency)}
                          </span>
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
    </div>
  );
}
