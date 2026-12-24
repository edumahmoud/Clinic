"use client";

import { ImagePlus, Plus } from "lucide-react";
import { SERVICE_COUNT, counted } from "@/lib/format";
import { useEffect, useState } from "react";
import { Modal, SearchInput } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { send, updateOffering, useCatalogue, type CatalogueOffering } from "@/lib/centre";
import { fieldErrorsFrom, refusalMessage } from "@/lib/validation";
import { proxied } from "@/lib/url";
import { money, price as priceText } from "@/lib/format";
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
  // «يُحدد لاحقاً»: a price nobody has set yet, which is not a zero.
  const [undetermined, setUndetermined] = useState(false);
  const [duration, setDuration] = useState(30);
  const [mode, setMode] = useState("instant");
  const [policy, setPolicy] = useState("pay_at_clinic");
  const [busy, setBusy] = useState(false);

  // Adding a service: the catalogue row, its picture, and the price it is booked at.
  const [adding, setAdding] = useState(false);
  const [serviceForm, setServiceForm] = useState({
    code: "",
    nameAr: "",
    nameEn: "",
    descriptionAr: "",
    descriptionEn: "",
    duration: "30",
    status: "active",
    category: "",
    price: "",
    undetermined: false,
    doctor: "",
    branch: "",
    photo: null as File | null,
  });
  const [serviceErrors, setServiceErrors] = useState<Record<string, string>>({});
  const [categories, setCategories] = useState<{ id: string; name: string }[]>([]);

  // The centre's own categories, for the service form. Read when the form opens rather
  // than with the page: the list is only needed by the person adding a service.
  useEffect(() => {
    if (!adding || providerId === null) return;

    let live = true;

    void fetch(`/api/proxy/providers/${providerId}/categories`, { cache: "no-store" })
      .then((answer) => (answer.ok ? answer.json() : { data: [] }))
      .then((body: { data?: { id: string; name: string }[] }) => {
        if (live) setCategories(body.data ?? []);
      })
      .catch(() => undefined);

    return () => {
      live = false;
    };
  }, [adding, providerId]);

  // Prices are the centre's commercial terms: the supervisor sets them, and the staff
  // grant is what the API asks for from anybody else.
  const canPrice = profile !== null && !profile.readOnly && (profile.roles.includes("provider_supervisor") || canCapability(profile, "staff"));

  const openAdd = (): void => {
    setServiceForm({
      code: "",
      nameAr: "",
      nameEn: "",
      descriptionAr: "",
      descriptionEn: "",
      duration: "30",
      status: "active",
      category: "",
      price: "",
      undetermined: false,
      // A price belongs to a doctor's offering; with one doctor there is no question to ask.
      doctor: data.doctors.length === 1 ? data.doctors[0].id : "",
      branch: "",
      photo: null,
    });
    setServiceErrors({});
    setAdding(true);
  };

  const addService = async (): Promise<void> => {
    if (providerId === null) return;

    const errors: Record<string, string> = {};

    if (serviceForm.nameAr.trim() === "") errors.name_ar = "اسم الخدمة بالعربية مطلوب.";
    if (serviceForm.nameEn.trim() === "") errors.name_en = "اسم الخدمة بالإنجليزية مطلوب.";

    const minutes = Number(serviceForm.duration);
    if (!Number.isFinite(minutes) || minutes < 5 || minutes > 240) errors.default_duration_minutes = "المدة بين ٥ و٢٤٠ دقيقة.";

    // Three states, kept apart: a number, deliberately undetermined, or nothing typed.
    const undetermined = serviceForm.undetermined;
    const price = undetermined || serviceForm.price.trim() === "" ? null : Number(serviceForm.price);
    if (price !== null && (!Number.isFinite(price) || price < 0)) errors.price = "اكتب سعرًا رقميًا.";
    if (price !== null && serviceForm.doctor === "") errors.doctor = "اختر الطبيب الذي يُقدّم الخدمة، فالسعر سعره.";

    if (Object.keys(errors).length > 0) {
      setServiceErrors(errors);

      return;
    }

    setServiceErrors({});
    setBusy(true);

    try {
      const created = (await send(`providers/${providerId}/services`, "POST", {
        // The code is the clinic's own short name for the service; one is made from the
        // clock when the manager leaves it empty, so the row is never refused for it.
        service_code:
          serviceForm.code.trim() === ""
            ? `SVC-${Date.now().toString().slice(-6)}`
            : serviceForm.code.trim().toUpperCase(),
        name_ar: serviceForm.nameAr.trim(),
        name_en: serviceForm.nameEn.trim(),
        description_ar: serviceForm.descriptionAr.trim() === "" ? null : serviceForm.descriptionAr.trim(),
        description_en: serviceForm.descriptionEn.trim() === "" ? null : serviceForm.descriptionEn.trim(),
        category_id: serviceForm.category === "" ? null : serviceForm.category,
        default_duration_minutes: Math.round(minutes),
        status: serviceForm.status === "active" ? "active" : "inactive",
      })) as { service_id?: string };

      const serviceId = created.service_id ?? "";

      if (serviceId === "") throw new Error("service_not_created");

      if (serviceForm.photo !== null) {
        const form = new FormData();
        form.append("photo", serviceForm.photo);

        await fetch(`/api/proxy/providers/${providerId}/services/${serviceId}/photo`, { method: "POST", body: form }).catch(
          () => null,
        );
      }

      // The offering is written whenever the manager named a doctor: a price may be a
      // number or deliberately undetermined, and both are a decision worth recording.
      if (serviceForm.doctor !== "" && (price !== null || undetermined)) {
        await send(`providers/${providerId}/offerings`, "POST", {
          doctor_profile_id: serviceForm.doctor,
          provider_service_id: serviceId,
          branch_id: serviceForm.branch === "" ? null : serviceForm.branch,
          booking_mode: "instant",
          duration_minutes: Math.round(minutes),
          price_minor: price === null ? null : Math.round(price * 100),
          price_undetermined: undetermined,
        });
      }

      const currency = data.offerings[0]?.currency ?? "EGP";

      toast(
        "أُضيفت الخدمة",
        price === null ? serviceForm.nameAr.trim() : `${serviceForm.nameAr.trim()} — ${money(Math.round(price * 100), currency)}`,
        "success",
      );
      setAdding(false);
      reload();
    } catch (error) {
      const refused = fieldErrorsFrom(error);

      if (Object.keys(refused).length > 0) {
        setServiceErrors(refused);
        toast("لم تُضف الخدمة", "راجع الحقول المعلَّمة أدناه.", "warning");
      } else {
        toast("لم تُضف الخدمة", refusalMessage(error) ?? "تعذّر الحفظ. حاول مرة أخرى.", "warning");
      }
    } finally {
      setBusy(false);
    }
  };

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
    // An undetermined price opens the field empty with its own tick on.
    setUndetermined(offering.priceMinor === null);
    setPrice(offering.priceMinor === null ? "" : String(offering.priceMinor / 100));
    setDuration(offering.durationMinutes);
    setMode(offering.bookingMode);
    setPolicy(offering.collectionPolicy);
    setEditing({ offering, service });
  };

  const savePrice = async () => {
    if (providerId === null || editing === null) return;

    const minor = undetermined ? null : Math.round(Number(price === "" ? "0" : price) * 100);

    if (minor !== null && (!Number.isFinite(minor) || minor < 0)) {
      toast("سعر غير صالح", "اكتب مبلغًا صحيحًا أو صفرًا.", "warning");

      return;
    }

    setBusy(true);
    try {
      await updateOffering(providerId, editing.offering.id, {
        price_minor: minor,
        price_undetermined: undetermined,
        duration_minutes: duration,
        booking_mode: mode,
        collection_policy: policy,
      });
      toast(
        "حُفظ السعر",
        `${editing.service} · ${minor === null ? "يُحدد لاحقاً" : money(minor, editing.offering.currency)}`,
        "success",
      );
      setEditing(null);
      reload();
    } catch {
      toast("لم يُحفظ", "رفض الخادم التعديل. الأسعار لمن يملك صلاحية الفريق.", "warning");
    } finally {
      setBusy(false);
    }
  };

  // A service with no price anywhere is one the desk cannot book: a fact about the
  // catalogue, so it sits beside the title rather than in a strip of its own.
  const unpriced = services.filter((service) =>
    data.offerings.filter((offering) => offering.serviceId === service.id).every((offering) => offering.priceMinor === null),
  ).length;

  return (
    <div className="page-enter">
      {/* A catalogue is a column of services, each with the doctors who price it. A name
          and a price on opposite edges of a 1440 screen are two stray lines, not a row. */}
      <div className="max-w-[900px]">
        <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[#e3e7e4] pb-3">
          <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <h1 className="text-[20px] font-semibold text-[#101815]">الخدمات والأسعار</h1>
            <span className="text-[12px] tabular-nums text-[#6b7772]">
              {state === "loading" ? "جارٍ التحميل" : counted(services.length, SERVICE_COUNT)}
              {state === "ready" && unpriced > 0 ? ` · ${unpriced} بلا سعر` : ""}
            </span>
          </div>
          {canPrice ? (
            <button type="button" onClick={openAdd} className="btn btn-primary btn-sm">
              <Plus size={14} />
              أضف خدمة
            </button>
          ) : null}
        </header>

        <div className="mt-3">
          <SearchInput value={query} onChange={setQuery} placeholder="اسم الخدمة أو رمزها…" />
        </div>

        {state === "error" ? (
          <p className="mt-3 border-s-2 border-[#a3432c] ps-2 text-[12px] font-semibold text-[#a3432c]">
            {forbidden ? "الكتالوج يُعرض لمن يعمل في المركز." : "تعذّر تحميل الخدمات"}
          </p>
        ) : services.length === 0 && state === "ready" ? (
          <p className="mt-3 border-b border-[#eef1ef] py-6 text-[13px] text-[#6b7772]">
            {query.trim() === "" ? "لا خدمات في الكتالوج بعد." : "لا خدمة بهذا الاسم أو الرمز."}
          </p>
        ) : (
          <div className="mt-4">
            {/* The columns sit next to each other inside a capped column: spread to the
                edges of a wide window, a row reads as three separate words. And a price
                list needs its columns named once, or a row of numbers makes him guess. */}
            <div className="hidden grid-cols-[minmax(0,320px)_150px_110px_1fr] items-baseline gap-x-3 border-b border-[#e3e7e4] pb-1 text-[11px] font-semibold text-[#6b7772] sm:grid">
              <span>الطبيب</span>
              <span>الفرع</span>
              <span className="text-start">السعر</span>
            </div>
            {services.map((service) => {
              const offerings = data.offerings.filter((offering) => offering.serviceId === service.id);

              // What every offering of this service agrees on is a fact about the service, and
              // is written once above them. What differs (which branch, how long, how it is
              // booked and paid) stays on the offering it belongs to. Reading the same four
              // facts under four doctor names was noise, not information.
              const agreed = (pick: (offering: CatalogueOffering) => string): string | null => {
                const values = new Set(offerings.map(pick));
                return values.size === 1 ? [...values][0] : null;
              };
              // A price every offering agrees on is a fact about the service, and is
              // written once beside its name; a doctor's line carries a price only when
              // that doctor's price is different.
              const prices = new Set(offerings.map((offering) => `${offering.priceMinor}:${offering.currency}`));
              const shared = prices.size === 1 && offerings[0] !== undefined ? offerings[0] : null;
              const serviceFacts = [
                agreed((offering) => `${offering.durationMinutes} دقيقة`),
                // A mode with no Arabic name prints nothing: a raw English enum in an Arabic
                // line is worse than the missing fact.
                agreed((offering) => MODE_LABEL[offering.bookingMode] ?? ""),
                agreed((offering) => POLICY_LABEL[offering.collectionPolicy] ?? ""),
              ].filter((value): value is string => value !== null && value !== "");

              return (
                <div key={service.id} className="border-b border-[#eef1ef] py-2.5">
                  {/* The service is not one of the doctor columns: it has its own two
                      lines, so its duration cannot read as a branch - but its price is
                      still a price, and sits under the heading that names one. */}
                  <div className="grid grid-cols-[minmax(0,320px)_150px_110px_1fr] items-baseline gap-x-3">
                    <div className="col-span-2 min-w-0">
                      <div className="flex flex-wrap items-baseline gap-x-2">
                        <p className="text-[13px] font-semibold text-[#101815]">{service.nameAr}</p>
                        <span className="text-[11px] tabular-nums text-[#8b9690]">{service.code}</span>
                      </div>
                      {serviceFacts.length === 0 ? null : (
                        <p className="mt-0.5 text-[11px] text-[#6b7772]">{serviceFacts.join(" · ")}</p>
                      )}
                    </div>
                    <span className="text-start text-[13px] font-semibold tabular-nums text-[#101815]">
                      {shared === null ? "" : priceText(shared.priceMinor, shared.currency)}
                    </span>
                  </div>

                  {offerings.length === 0 ? (
                    <p className="mt-1 text-[12px] text-[#8b9690]">لا سعر معروض لهذه الخدمة بعد.</p>
                  ) : (
                    <div className="mt-1">
                      {offerings.map((offering) => {
                        // Only what this offering does differently from its siblings.
                        // The branch has its own column, so it is not repeated here.
                        const own = [
                          agreed((other) => `${other.durationMinutes}`) === null
                            ? `${offering.durationMinutes} دقيقة`
                            : null,
                          agreed((other) => other.bookingMode) === null
                            ? (MODE_LABEL[offering.bookingMode] ?? null)
                            : null,
                          agreed((other) => other.collectionPolicy) === null
                            ? (POLICY_LABEL[offering.collectionPolicy] ?? null)
                            : null,
                        ].filter((value): value is string => value !== null && value !== "");

                        return (
                          <div
                            key={offering.id}
                            className="grid min-h-11 grid-cols-[1fr_auto] items-baseline gap-x-3 border-t border-[#f4f6f4] py-1.5 sm:min-h-8 sm:grid-cols-[minmax(0,320px)_150px_110px_1fr] sm:py-1"
                          >
                            {/* The name is the row's own affordance, not a word repeated in
                                the price column; and it never truncates - two سارةs must
                                stay two different rows. At 390 the branch drops under it. */}
                            {canPrice ? (
                              <button
                                type="button"
                                onClick={() => openPrice(offering, service.nameAr)}
                                aria-label={`تعديل سعر ${service.nameAr} عند ${doctorName(offering.doctorId)}`}
                                className="col-span-2 min-w-0 text-start text-[12px] text-[#3a4642] hover:underline sm:col-span-1"
                              >
                                {doctorName(offering.doctorId)}
                                {own.length === 0 ? null : (
                                  <span className="ms-2 text-[11px] text-[#8b9690]">{own.join(" · ")}</span>
                                )}
                              </button>
                            ) : (
                              <p className="col-span-2 min-w-0 text-[12px] text-[#3a4642] sm:col-span-1">
                                {doctorName(offering.doctorId)}
                                {own.length === 0 ? null : (
                                  <span className="ms-2 text-[11px] text-[#8b9690]">{own.join(" · ")}</span>
                                )}
                              </p>
                            )}
                            <p className="min-w-0 truncate text-[11px] text-[#8b9690] sm:text-[12px] sm:text-[#6b7772]">
                              {offering.branchId === null ? "كل الفروع" : branchName(offering.branchId)}
                            </p>
                            {/* Money is not the action and not a live state, so it is ink. */}
                            <span className="text-[13px] font-semibold tabular-nums text-[#101815]">
                              {shared === null ? priceText(offering.priceMinor, offering.currency) : ""}
                            </span>
                          </div>
                        );
                      })}
                    </div>
                  )}
                </div>
              );
            })}
          </div>
        )}
      </div>


      <Modal
        open={adding}
        onClose={() => setAdding(false)}
        title="خدمة جديدة"
        subtitle="الخدمة تُكتب في كتالوج المركز باسمها ومدتها وصورتها، وسعرها يُكتب على عرض الطبيب الذي يقدّمها."
        footer={
          <>
            <button type="button" onClick={() => setAdding(false)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy} onClick={() => void addService()} className="btn btn-primary btn-sm">
              {busy ? "جارٍ الحفظ…" : "أضف الخدمة"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="service-code">
                رمز الخدمة (اختياري)
              </label>
              <input
                id="service-code"
                dir="ltr"
                className="input"
                placeholder="يُولَّد تلقائيًا"
                value={serviceForm.code}
                onChange={(event) => setServiceForm({ ...serviceForm, code: event.target.value })}
              />
            </div>
            <div>
              <label className="label" htmlFor="service-category">
                التصنيف (اختياري)
              </label>
              <select
                id="service-category"
                className="input"
                value={serviceForm.category}
                onChange={(event) => setServiceForm({ ...serviceForm, category: event.target.value })}
              >
                <option value="">بلا تصنيف</option>
                {categories.map((one) => (
                  <option key={one.id} value={one.id}>
                    {one.name}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="service-name-ar">
                الاسم بالعربية
              </label>
              <input
                id="service-name-ar"
                className="input"
                aria-invalid={serviceErrors.name_ar !== undefined}
                value={serviceForm.nameAr}
                onChange={(event) => setServiceForm({ ...serviceForm, nameAr: event.target.value })}
              />
              {serviceErrors.name_ar === undefined ? null : (
                <p className="mt-1 text-[11px] text-[#a3432c]">{serviceErrors.name_ar}</p>
              )}
            </div>
            <div>
              <label className="label" htmlFor="service-name-en">
                الاسم بالإنجليزية
              </label>
              <input
                id="service-name-en"
                dir="ltr"
                className="input"
                aria-invalid={serviceErrors.name_en !== undefined}
                value={serviceForm.nameEn}
                onChange={(event) => setServiceForm({ ...serviceForm, nameEn: event.target.value })}
              />
              {serviceErrors.name_en === undefined ? null : (
                <p className="mt-1 text-[11px] text-[#a3432c]">{serviceErrors.name_en}</p>
              )}
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="service-description-ar">
                وصف بالعربية (اختياري)
              </label>
              <input
                id="service-description-ar"
                className="input"
                value={serviceForm.descriptionAr}
                onChange={(event) => setServiceForm({ ...serviceForm, descriptionAr: event.target.value })}
              />
            </div>
            <div>
              <label className="label" htmlFor="service-description-en">
                وصف بالإنجليزية (اختياري)
              </label>
              <input
                id="service-description-en"
                dir="ltr"
                className="input"
                value={serviceForm.descriptionEn}
                onChange={(event) => setServiceForm({ ...serviceForm, descriptionEn: event.target.value })}
              />
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-3">
            <div>
              <label className="label" htmlFor="service-duration">
                المدة (دقيقة)
              </label>
              <input
                id="service-duration"
                className="input"
                inputMode="numeric"
                aria-invalid={serviceErrors.default_duration_minutes !== undefined}
                value={serviceForm.duration}
                onChange={(event) => setServiceForm({ ...serviceForm, duration: event.target.value })}
              />
              {serviceErrors.default_duration_minutes === undefined ? null : (
                <p className="mt-1 text-[11px] text-[#a3432c]">{serviceErrors.default_duration_minutes}</p>
              )}
            </div>
            <div>
              <label className="label" htmlFor="service-price">
                السعر
              </label>
              <input
                id="service-price"
                className="input"
                inputMode="decimal"
                placeholder={serviceForm.undetermined ? "يُحدد لاحقاً" : "اختياري"}
                disabled={serviceForm.undetermined}
                aria-invalid={serviceErrors.price !== undefined}
                value={serviceForm.undetermined ? "" : serviceForm.price}
                onChange={(event) => setServiceForm({ ...serviceForm, price: event.target.value })}
              />
              <label className="mt-1.5 flex cursor-pointer items-center gap-1.5 text-[11.5px] font-semibold text-[#26332e]">
                <input
                  type="checkbox"
                  className="size-4 accent-[var(--brand)]"
                  checked={serviceForm.undetermined}
                  onChange={(event) => setServiceForm({ ...serviceForm, undetermined: event.target.checked })}
                />
                يُحدد لاحقاً
              </label>
              {serviceErrors.price === undefined ? null : <p className="mt-1 text-[11px] text-[#a3432c]">{serviceErrors.price}</p>}
            </div>
            <div>
              <label className="label" htmlFor="service-status">
                الحالة
              </label>
              <select
                id="service-status"
                className="input"
                value={serviceForm.status}
                onChange={(event) => setServiceForm({ ...serviceForm, status: event.target.value })}
              >
                <option value="active">مفعّلة</option>
                <option value="inactive">موقوفة</option>
              </select>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="service-doctor">
                الطبيب الذي يقدّمها
              </label>
              <select
                id="service-doctor"
                className="input"
                aria-invalid={serviceErrors.doctor !== undefined}
                value={serviceForm.doctor}
                onChange={(event) => setServiceForm({ ...serviceForm, doctor: event.target.value })}
              >
                <option value="">اختر الطبيب</option>
                {data.doctors.map((doctor) => (
                  <option key={doctor.id} value={doctor.id}>
                    {doctor.name}
                  </option>
                ))}
              </select>
              {serviceErrors.doctor === undefined ? (
                <p className="mt-1 text-[11px] text-[#9aa59f]">السعر سعر الطبيب: يُكتب على عرضه في الفرع.</p>
              ) : (
                <p className="mt-1 text-[11px] text-[#a3432c]">{serviceErrors.doctor}</p>
              )}
            </div>
            <div>
              <label className="label" htmlFor="service-branch">
                الفرع (اختياري)
              </label>
              <select
                id="service-branch"
                className="input"
                value={serviceForm.branch}
                onChange={(event) => setServiceForm({ ...serviceForm, branch: event.target.value })}
              >
                <option value="">كل الفروع</option>
                {data.branches.map((branch) => (
                  <option key={branch.id} value={branch.id}>
                    {branch.name}
                  </option>
                ))}
              </select>
            </div>
          </div>

          <div className="flex items-center gap-3">
            <span className="input">
              {serviceForm.photo === null ? (
                <ImagePlus size={18} className="text-[#b3bdb7]" />
              ) : (
                <img src={URL.createObjectURL(serviceForm.photo)} alt="معاينة صورة الخدمة" className="size-12 object-cover" />
              )}
            </span>
            <label
              htmlFor="service-photo"
              className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-[#cfdad4] bg-white px-3 py-2 text-[12px] font-semibold text-[#26332e]"
            >
              <input
                id="service-photo"
                className="hidden"
                type="file"
                accept="image/png,image/jpeg,image/webp"
                onChange={(event) => setServiceForm({ ...serviceForm, photo: event.target.files?.[0] ?? null })}
              />
              <ImagePlus size={14} />
              <span>{serviceForm.photo === null ? "صورة الخدمة" : "تغيير الصورة"}</span>
            </label>
            <span className="text-[11px] text-[#9aa59f]">PNG أو JPG أو WebP، حتى ٢ ميجابايت.</span>
          </div>
        </div>
      </Modal>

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
