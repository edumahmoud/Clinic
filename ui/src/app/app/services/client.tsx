"use client";

import {
  Clock3,
  CreditCard,
  Download,
  LockKeyhole,
  Pencil,
  Plus,
  ShieldCheck,
  Sparkles,
  Stethoscope,
  ToggleLeft,
  ToggleRight,
} from "lucide-react";
import { useState } from "react";
import { Avatar, Modal, PageHeader, ToneBadge } from "@/components/ui";
import { useToast } from "@/components/toast";
import { useSession } from "@/components/session";
import { services } from "@/lib/data";
import { canManageServices } from "@/lib/permissions";
import { money } from "@/lib/format";

const CATEGORIES = ["الكل", "القلب", "الأسنان", "الجلدية", "الأشعة", "التحاليل", "العلاج الطبيعي"];

export default function ServicesPage() {
  const { profile } = useSession();
  const { toast } = useToast();
  const [category, setCategory] = useState("الكل");
  const [addOpen, setAddOpen] = useState(false);
  const [name, setName] = useState("");
  const [price, setPrice] = useState("");
  const [duration, setDuration] = useState("30");

  if (!profile) return null;
  const canEdit = canManageServices(profile);
  const readOnly = !canEdit;

  const filtered = category === "الكل" ? services : services.filter((service) => service.category === category);

  const submit = () => {
    if (!name.trim() || !price) {
      toast("بيانات ناقصة", "أدخل اسم الخدمة والسعر.", "warning");
      return;
    }
    toast("تمت إضافة الخدمة", `${name} · ${price} ج.م · ${duration} دقيقة`);
    setAddOpen(false);
    setName("");
    setPrice("");
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الخدمات والأسعار"
        title="كتالوج الخدمات"
        subtitle="ما يُعرض على المريض: الخدمة، السعر، المدة، وطريقة الدفع — بعملة المركز."
        actions={
          <>
            <button type="button" onClick={() => toast("تم تنزيل الكتالوج", "CSV — الخدمات والأسعار.", "info")} className="btn btn-ghost">
              <Download size={16} /> تصدير
            </button>
            <button type="button" onClick={() => setAddOpen(true)} className="btn btn-primary" disabled={!canEdit}>
              <Plus size={16} /> خدمة جديدة
            </button>
          </>
        }
      />

      {readOnly ? (
        <div className="mb-4 flex items-center gap-2 rounded-2xl border border-[#e6ebe6] bg-[#fafbf9] px-4 py-3 text-[12.5px] font-semibold text-[#66736d]">
          <LockKeyhole size={15} /> هذا الدور يطّلع على الخدمات فقط — التعديل يتطلب صلاحية staff.
        </div>
      ) : null}

      <div className="mb-4 flex flex-wrap gap-2">
        {CATEGORIES.map((item) => (
          <button
            key={item}
            type="button"
            onClick={() => setCategory(item)}
            className={`rounded-full px-4 py-2 text-[12.5px] font-semibold transition ${
              category === item ? "bg-[#0e5e57] text-white" : "border border-[#e6ebe6] bg-white text-[#5c6a64] hover:bg-[#f0f5f1]"
            }`}
          >
            {item}
          </button>
        ))}
      </div>

      <div className="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
        {filtered.map((service) => (
          <div key={service.id} className="panel panel-hover p-4">
            <div className="flex items-start justify-between gap-3">
              <div className="flex items-center gap-3">
                <span className="grid size-11 place-items-center rounded-2xl bg-[#eef6f2] text-[#0e5e57]">
                  <Stethoscope size={19} />
                </span>
                <div>
                  <p className="text-[14.5px] font-bold text-[#0b2321]">{service.name}</p>
                  <p className="mt-0.5 text-[10.5px] text-[#8b9690]">
                    {service.category} · {service.duration} دقيقة
                  </p>
                </div>
              </div>
              {canEdit ? (
                <button type="button" onClick={() => toast("تعديل الخدمة", `${service.name} — سيُفتح النموذج.`, "info")} className="text-[#8b9690] hover:text-[#0e5e57]">
                  <Pencil size={15} />
                </button>
              ) : null}
            </div>

            <div className="mt-4 flex items-end justify-between">
              <div>
                <p className="text-[24px] font-bold leading-none text-[#0b2321]">{money(service.priceMinor)}</p>
                <p className="mt-1 text-[10.5px] text-[#8b9690]">لكل زيارة</p>
              </div>
              <ToneBadge tone={service.mode === "instant" ? "green" : "violet"}>
                {service.mode === "instant" ? "حجز فوري" : "بموافقة"}
              </ToneBadge>
            </div>

            <div className="mt-3 flex flex-wrap gap-1.5">
              <span className="chip chip-gray">
                <Clock3 size={10} /> {service.duration} د
              </span>
              <span className="chip chip-gray">
                <CreditCard size={10} /> {service.policy === "pay_at_clinic" ? "دفع في العيادة" : service.policy === "pay_online" ? "دفع أونلاين" : "الدفعان"}
              </span>
              <span className="chip chip-mint">{service.bookings} حجز</span>
            </div>

            {canEdit ? (
              <div className="mt-3 flex items-center justify-between border-t border-[#eef2ee] pt-3">
                <span className="text-[10.5px] font-semibold text-[#66736d]">ظاهرة للمرضى</span>
                <button
                  type="button"
                  onClick={() => toast("تحديث الظهور", `${service.name} — تم تحديث الحالة.`)}
                  className="text-[#0e8a74]"
                >
                  <ToggleRight size={22} />
                </button>
              </div>
            ) : null}
          </div>
        ))}
      </div>

      <section className="panel mt-4 flex flex-wrap items-center justify-between gap-3 p-4">
        <div className="flex items-center gap-3">
          <span className="grid size-10 place-items-center rounded-xl bg-[#eef6f2] text-[#0e5e57]">
            <ShieldCheck size={18} />
          </span>
          <div>
            <p className="text-[13px] font-bold text-[#0b2321]">الأسعار بالجنيه المصري — بتفصيل دقيق</p>
            <p className="mt-0.5 text-[11px] text-[#8b9690]">
              كل عرض (offering) يربط خدمة بطبيب وفرع بسعر ومدة خاصين. تعديل السعر يُسجّل في سجل التدقيق.
            </p>
          </div>
        </div>
        <span className="chip chip-ink">
          <Sparkles size={11} /> {services.length} خدمات نشطة
        </span>
      </section>

      <Modal
        open={addOpen}
        onClose={() => setAddOpen(false)}
        title="إضافة خدمة جديدة"
        subtitle="الخدمة تُعرض في الكتالوج ويمكن ربطها بأكثر من طبيب لاحقًا."
        footer={
          <>
            <button type="button" onClick={() => setAddOpen(false)} className="btn btn-ghost">
              إلغاء
            </button>
            <button type="button" onClick={submit} className="btn btn-primary">
              حفظ الخدمة
            </button>
          </>
        }
      >
        <div className="grid gap-4 sm:grid-cols-2">
          <div>
            <label className="label">اسم الخدمة</label>
            <input value={name} onChange={(event) => setName(event.target.value)} className="input" placeholder="مثال: استشارة القلب" />
          </div>
          <div>
            <label className="label">التخصص</label>
            <select className="select">
              <option>القلب</option>
              <option>الأسنان</option>
              <option>الجلدية</option>
              <option>الأشعة</option>
            </select>
          </div>
          <div>
            <label className="label">السعر (ج.م)</label>
            <input value={price} onChange={(event) => setPrice(event.target.value)} className="input" placeholder="350" inputMode="numeric" />
          </div>
          <div>
            <label className="label">المدة (دقيقة)</label>
            <select value={duration} onChange={(event) => setDuration(event.target.value)} className="select">
              <option>15</option>
              <option>20</option>
              <option>30</option>
              <option>45</option>
              <option>60</option>
            </select>
          </div>
          <div>
            <label className="label">نوع الحجز</label>
            <select className="select">
              <option>حجز فوري</option>
              <option>بموافقة الطبيب</option>
            </select>
          </div>
          <div>
            <label className="label">الرسوم</label>
            <select className="select">
              <option>الدفع في العيادة</option>
              <option>الدفع أونلاين</option>
              <option>الاثنان</option>
            </select>
          </div>
        </div>
      </Modal>
    </div>
  );
}
