"use client";

import { ClipboardList, Eye, EyeOff, ImagePlus, Pencil, Plus, Tag } from "lucide-react";
import { useEffect, useState } from "react";
import { Figures, EmptyState, ListToolbar, Modal, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { send, updateOffering, useCatalogue, type CatalogueOffering, type ServiceKind } from "@/lib/centre";
import { fieldErrorsFrom, refusalMessage } from "@/lib/validation";
import { proxied } from "@/lib/url";
import { money, price as priceText } from "@/lib/format";
import { canCapability } from "@/lib/permissions";

/**
 * The letter every reference of this service starts with.
 *
 * The reference is read down a telephone line, so the letter is the service's identity:
 * K-0001 has to keep meaning a consultation. It is asked for when the service is created
 * and it is the one thing about a service the manager can change afterwards - here, on the
 * service itself, because a letter he cannot see is a letter he cannot correct. A letter
 * another service already holds is refused by name and the row keeps the one it had.
 */
function ServiceLetter({
  providerId,
  serviceId,
  letter,
  canEdit,
  onDone,
}: {
  providerId: string;
  serviceId: string;
  letter: string | null;
  canEdit: boolean;
  onDone: () => void;
}) {
  const { toast } = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const [draft, setDraft] = useState(letter ?? "");
  // A service with no letter is the one state that has to be fixed rather than shown:
  // until it has one, the desk cannot book it.
  const [editing, setEditing] = useState(letter === null);

  useEffect(() => {
    setDraft(letter ?? "");
  }, [letter]);

  const save = async (): Promise<void> => {
    const next = draft.trim().toUpperCase();

    if (next === (letter ?? "")) {
      setEditing(false);

      return;
    }

    if (!/^[A-Z]$/.test(next)) {
      toast("لم يُحفظ", "حرف لاتيني واحد فقط.", "warning");
      setDraft(letter ?? "");

      return;
    }

    setBusy("save");

    try {
      await send(`providers/${providerId}/services/${serviceId}`, "PATCH", { booking_letter: next });
      toast("تم", `كل حجز جديد على هذه الخدمة يبدأ بـ ${next}-.`, "success");
      setEditing(false);
      onDone();
    } catch (error) {
      const fields = fieldErrorsFrom(error);
      toast("لم يُحفظ", fields.booking_letter ?? refusalMessage(error) ?? "هذا الحرف مستخدم لخدمة أخرى.", "warning");
      setDraft(letter ?? "");
    } finally {
      setBusy(null);
    }
  };

  if (!canEdit) {
    return (
      <span dir="ltr" className="text-[12px] font-bold tabular-nums text-[var(--ink-soft)]">
        {letter === null ? "—" : `${letter}-…`}
      </span>
    );
  }

  if (editing) {
    return (
      <span className="inline-flex items-center gap-1">
        <input
          aria-label="حرف رقم الحجز"
          value={draft}
          maxLength={1}
          dir="ltr"
          disabled={busy === "toUpperCase"}
          onChange={(event) => setDraft(event.target.value.toUpperCase())}
          onBlur={() => void save()}
          onKeyDown={(event) => {
            if (event.key === "Enter") void save();
            if (event.key === "Escape") {
              setDraft(letter ?? "");
              setEditing(letter !== null);
            }
          }}
          className="h-6 w-7 rounded-[4px] border border-[var(--line)] bg-[var(--surface)] text-center text-[12px] font-bold tabular-nums text-[var(--ink)] outline-none focus:border-[var(--ink)]"
          autoFocus
        />
        <span className="text-[11px] text-[var(--muted)]">-…</span>
      </span>
    );
  }

  return (
    <button
      type="button"
      onClick={() => setEditing(true)}
      title="تغيير الحرف الذي يبدأ به رقم الحجز"
      className="inline-flex items-center gap-1 rounded-[4px] border border-[var(--line)] px-1.5 py-0.5 text-[12px] font-bold tabular-nums text-[var(--ink-soft)] hover:border-[var(--ink)] hover:text-[var(--ink)]"
    >
      <span dir="ltr">{letter}-…</span>
      <Pencil size={10} strokeWidth={2} aria-hidden />
    </button>
  );
}

/** The two ways a service is booked, as the API names them. */
/**
 * The service's picture: what the app draws on its disc, and the one thing about a
 * service that could only be set while it was being created.
 *
 * The bytes live in the API's own `service_photos` row, so this only sends a file and
 * asks the page to read the catalogue again: the URL carries the checksum, which is what
 * makes a replaced picture appear instead of a cached one.
 */
function ServicePhoto({
  providerId,
  serviceId,
  name,
  photoUrl,
  canEdit,
  onDone,
}: {
  providerId: string;
  serviceId: string;
  name: string;
  photoUrl: string | null;
  canEdit: boolean;
  onDone: () => void;
}) {
  const { toast } = useToast();
  const [busy, setBusy] = useState<string | null>(null);
  const inputId = `service-photo-${serviceId}`;

  const upload = async (file: File): Promise<void> => {
    const form = new FormData();
    form.append("photo", file);
    setBusy("upload");
    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/services/${serviceId}/photo`, {
        method: "POST",
        body: form,
      });
      if (!answer.ok) throw new Error(String(answer.status));
      onDone();
      toast("حُفظت الصورة", `صورة ${name} صارت ما يراه المريض.`, "success");
    } catch {
      toast("لم تُحفظ", "تعذّر رفع صورة الخدمة. PNG أو JPG أو WebP، حتى ٢ ميجابايت.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const remove = async (): Promise<void> => {
    setBusy("remove");
    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/services/${serviceId}/photo`, {
        method: "DELETE",
      });
      if (!answer.ok) throw new Error(String(answer.status));
      onDone();
    } catch {
      toast("لم تُحذف", "تعذّر حذف صورة الخدمة.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const src = proxied(photoUrl);

  return (
    <span className="flex items-center gap-1.5">
      {src === null ? (
        <span className="grid size-9 place-items-center rounded-[4px] border border-[var(--line-soft)] text-[var(--muted-light)]">
          <ImagePlus size={14} />
        </span>
      ) : (
        <img src={src} alt={`صورة ${name}`} className="size-9 rounded-[4px] border border-[var(--line-soft)] object-cover" />
      )}
      {canEdit ? (
        <>
          <label
            htmlFor={inputId}
            className="cursor-pointer text-[11px] font-semibold text-[var(--brand)] hover:underline"
          >
            {busy === "upload" ? "…" : src === null ? "صورة" : "تغيير"}
          </label>
          <input
            id={inputId}
            type="file"
            className="hidden"
            accept="image/png,image/jpeg,image/webp"
            onChange={(event) => {
              const file = event.target.files?.[0];
              event.target.value = "";
              if (file !== undefined) void upload(file);
            }}
          />
          {src === null ? null : (
            <button
              type="button"
              onClick={() => void remove()}
              disabled={busy === "remove"}
              className="text-[11px] text-[var(--muted)] hover:text-[var(--alert)]"
            >
              حذف
            </button>
          )}
        </>
      ) : null}
    </span>
  );
}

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
/**
 * The offerings of one service, gathered by doctor.
 *
 * An offering is a doctor, a service and a branch, so a doctor who sells the service in
 * two branches has two rows. The screen reads people, not rows: one row per doctor, with
 * the branches underneath.
 *
 * @param {CatalogueOffering[]} offerings
 * @returns {Map<string, CatalogueOffering[]>}
 */
function groupByDoctor(offerings: CatalogueOffering[]): Map<string, CatalogueOffering[]> {
  const byDoctor = new Map<string, CatalogueOffering[]>();

  for (const offering of offerings) {
    const rows = byDoctor.get(offering.doctorId) ?? [];
    rows.push(offering);
    byDoctor.set(offering.doctorId, rows);
  }

  return byDoctor;
}

export default function ServicesPage() {
  const { providerId, branchId, profile } = useSession();
  const { toast } = useToast();
  const { data, state, forbidden, reload } = useCatalogue(providerId, branchId);
  const [query, setQuery] = useState("");

  const [editing, setEditing] = useState<{ offering: CatalogueOffering; service: string } | null>(null);
  // Binding a service to a branch: which service and branch, which of that branch's
  // doctors, and the price this branch charges. The price is asked for here because a
  // branch's price is the centre's decision, never a copy of another branch's.
  const [binding, setBinding] = useState<{ serviceId: string; serviceName: string; branchId: string; branchName: string } | null>(
    null,
  );
  const [bindingDoctors, setBindingDoctors] = useState<string[]>([]);
  const [bindingPrice, setBindingPrice] = useState("");
  // A price is one of two decisions, never a blank: a number (zero is «مجانًا», a price
  // the centre set) or «يُحدد لاحقًا», which is the API's price_undetermined.
  const [bindingUndetermined, setBindingUndetermined] = useState(false);
  const [bindingError, setBindingError] = useState("");
  const [price, setPrice] = useState("");
  // «يُحدد لاحقاً»: a price nobody has set yet, which is not a zero.
  const [undetermined, setUndetermined] = useState(false);
  const [duration, setDuration] = useState(30);
  const [mode, setMode] = useState("instant");
  const [policy, setPolicy] = useState("pay_at_clinic");
  const [busy, setBusy] = useState<string | null>(null);

  // Adding a service: the catalogue row, its picture, and the price it is booked at.
  const [adding, setAdding] = useState(false);
  const [serviceForm, setServiceForm] = useState({
    code: "",
    // The letter every reference of this service starts with, and the count it keeps.
    letter: "",
    nameAr: "",
    nameEn: "",
    descriptionAr: "",
    descriptionEn: "",
    duration: "30",
    status: "active",
    // What the service is, not what it costs. A follow-up is its own classification: it
    // is not a consultation, and its price is set when the visit is taken.
    kind: "direct" as ServiceKind,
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
      letter: "",
      nameAr: "",
      nameEn: "",
      descriptionAr: "",
      descriptionEn: "",
      duration: "30",
      status: "active",
      kind: "direct" as ServiceKind,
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

    // One Latin capital per service: it is what makes K-0001 mean a consultation and
    // nothing else, and the reference is read aloud over the telephone.
    const letter = serviceForm.letter.trim().toUpperCase();
    if (letter === "") errors.booking_letter = "اختر حرفًا يبدأ به رقم الحجز.";
    else if (!/^[A-Z]$/.test(letter)) errors.booking_letter = "حرف لاتيني واحد فقط.";
    else if (takenLetters.has(letter)) errors.booking_letter = "هذا الحرف مستخدم لخدمة أخرى.";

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
    setBusy("addService");

    try {
      const created = (await send(`providers/${providerId}/services`, "POST", {
        // The code is the clinic's own short name for the service; one is made from the
        // clock when the manager leaves it empty, so the row is never refused for it.
        service_code:
          serviceForm.code.trim() === ""
            ? `SVC-${Date.now().toString().slice(-6)}`
            : serviceForm.code.trim().toUpperCase(),
        booking_letter: letter,
        name_ar: serviceForm.nameAr.trim(),
        name_en: serviceForm.nameEn.trim(),
        description_ar: serviceForm.descriptionAr.trim() === "" ? null : serviceForm.descriptionAr.trim(),
        description_en: serviceForm.descriptionEn.trim() === "" ? null : serviceForm.descriptionEn.trim(),
        category_id: serviceForm.category === "" ? null : serviceForm.category,
        default_duration_minutes: Math.round(minutes),
        kind: serviceForm.kind,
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
      setBusy(null);
    }
  };

  const doctorName = (id: string) => data.doctors.find((doctor) => doctor.id === id)?.name ?? "طبيب";
  /**
   * Shown in this branch, or hidden from it.
   *
   * One switch per row, because a branch is what the switch is about: the centre may sell
   * a service everywhere and this branch may not offer it. The row stays on the screen
   * when it is hidden - greyed, with the switch the other way - so a service that was
   * turned off is found again instead of becoming invisible.
   */
  const toggleShown = async (offering: CatalogueOffering): Promise<void> => {
    const shown = offering.status === "active";
    try {
      await updateOffering(providerId ?? "", offering.id, { status: shown ? "paused" : "active" });
      reload();
      toast(
        shown ? "أُخفيت الخدمة" : "أُظهرت الخدمة",
        shown ? "لم تعد تظهر في هذا الفرع." : "تظهر الآن في هذا الفرع.",
        "success",
      );
    } catch {
      toast("لم تُحفظ", "تعذّر تغيير ظهور الخدمة في الفرع.", "warning");
    }
  };

  const branchName = (id: string | null) =>
    id === null ? "كل الفروع" : data.branches.find((branch) => branch.id === id)?.name ?? "فرع";

  // The doctors this branch can be bound to: the ones the centre filed under it, plus the
  // ones filed under no branch at all, who work everywhere.
  const doctorsAt = (branchId: string) =>
    data.doctors.filter((doctor) => doctor.branchId === null || doctor.branchId === branchId);

  // The doctors a branch can still be given: the ones who do not already sell this
  // service there. A doctor already on the line is added to, never added twice.
  const freeDoctors = (target: { serviceId: string; branchId: string }) =>
    doctorsAt(target.branchId).filter(
      (doctor) =>
        !data.offerings.some(
          (offering) =>
            offering.serviceId === target.serviceId &&
            offering.branchId === target.branchId &&
            offering.doctorId === doctor.id,
        ),
    );

  const openBind = (service: { id: string; nameAr: string }, branchId: string): void => {
    setBinding({ serviceId: service.id, serviceName: service.nameAr, branchId, branchName: branchName(branchId) });
    setBindingDoctors([]);
    setBindingPrice("");
    setBindingUndetermined(false);
    setBindingError("");
  };

  // One offering per chosen doctor: the offering is a doctor, a service and a branch, so
  // binding a service to a branch means saying which of its doctors sell it there.
  const bindBranch = async (): Promise<void> => {
    if (providerId === null || binding === null) return;

    const price = Number(bindingPrice);
    const service = data.services.find((one) => one.id === binding.serviceId);

    // Blank is refused either way; zero is a price (free), and it is not the same answer
    // as "decided later", so the screen asks which of the two the manager means.
    if (!bindingUndetermined && (bindingPrice.trim() === "" || !Number.isFinite(price) || price < 0)) {
      setBindingError("اكتب سعر هذه الخدمة في هذا الفرع، أو اختر «يُحدد لاحقًا». لا يُنسخ سعر فرع آخر.");

      return;
    }

    if (bindingDoctors.length === 0) {
      setBindingError("اختر طبيبًا واحدًا على الأقل من أطباء هذا الفرع.");

      return;
    }

    setBindingError("");
    setBusy("bindBranch");

    try {
      for (const doctorId of bindingDoctors) {
        await send(`providers/${providerId}/offerings`, "POST", {
          doctor_profile_id: doctorId,
          provider_service_id: binding.serviceId,
          branch_id: binding.branchId,
          booking_mode: "instant",
          duration_minutes: service?.durationMinutes ?? 30,
          price_minor: bindingUndetermined ? null : Math.round(price * 100),
          price_undetermined: bindingUndetermined,
        });
      }

      toast("أُسندت الخدمة", `أصبحت «${binding.serviceName}» معروضة في ${binding.branchName}.`, "success");
      setBinding(null);
      await reload();
    } catch {
      toast("لم تُحفظ", "تعذّر إسناد الخدمة إلى الفرع.", "warning");
    } finally {
      setBusy(null);
    }
  };

  // A branch that was stopped keeps its rows and prices, so starting it again is a
  // switch, not a new binding: the doctors and prices are already there.
  const rebindBranch = async (offeringRows: CatalogueOffering[]): Promise<void> => {
    setBusy("rebindBranch");

    try {
      for (const row of offeringRows) {
        await updateOffering(providerId ?? "", row.id, { status: "active" });
      }

      await reload();
      toast("أُعيدت الخدمة في الفرع", "عادت تظهر بنفس الأطباء والأسعار المحفوظة.", "success");
    } catch {
      toast("لم تُحفظ", "تعذّر إعادة الخدمة في الفرع.", "warning");
    } finally {
      setBusy(null);
    }
  };

  // Hiding keeps the row and its price: the centre stops selling the service there, it
  // does not lose what it decided about it.
  const unbindBranch = async (offeringRows: CatalogueOffering[]): Promise<void> => {
    setBusy("unbindBranch");

    try {
      for (const row of offeringRows) {
        await updateOffering(providerId ?? "", row.id, { status: "paused" });
      }

      await reload();
      toast("أُوقفت الخدمة في الفرع", "بقيت الأسعار محفوظة، ويمكن إظهارها مرة أخرى.", "success");
    } catch {
      toast("لم تُحفظ", "تعذّر إيقاف الخدمة في الفرع.", "warning");
    } finally {
      setBusy(null);
    }
  };

  // The letters the centre has already given away: one per service, so no two services
  // mint the same reference.
  const takenLetters = new Set(
    data.services
      .map((service) => (service.letter ?? "").toUpperCase())
      .filter((letter) => letter !== ""),
  );

  // The suggestion is the first letter of the English name that no other service holds.
  // The manager may always type another: the name suggests, it does not decide.
  const suggestLetter = (nameEn: string): string => {
    for (const character of nameEn.toUpperCase()) {
      if (character >= "A" && character <= "Z" && !takenLetters.has(character)) return character;
    }

    return "";
  };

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

    setBusy("savePrice");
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
      toast("لم يُحفظ", "تعذّر حفظ التعديل. الأسعار لمن يملك صلاحية الفريق.", "warning");
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="page-enter">
      <PageHeader
        eyebrow="الخدمات والأسعار"
        title="خدمات المركز وأسعارها"
        subtitle="كل خدمة كما هي في كتالوج المركز، ومعها من يقدّمها وبأي سعر."
      />

      <Figures
        items={[
          { label: "سعر معروض", value: data.offerings.filter((offering) => offering.priceMinor !== null).length },
          { label: "بلا سعر", value: data.offerings.filter((offering) => offering.priceMinor === null).length },
        ]}
      />

      <div className="panel p-4 sm:p-5">
        <ListToolbar search={<SearchInput value={query} onChange={setQuery} placeholder="اسم الخدمة أو رمزها…" />}>
          <h2 className="text-[16.5px] font-bold text-[var(--ink)]">
            الخدمات
            <span className="ms-2 text-[12px] font-semibold text-[var(--muted)]">
              {state === "loading" ? "جارٍ التحميل…" : `${services.length} معروضة`}
            </span>
          </h2>
          {canPrice ? (
            <button type="button" onClick={openAdd} className="btn btn-primary btn-sm">
              <Plus size={14} /> إضافة خدمة
            </button>
          ) : null}
        </ListToolbar>

        {state === "error" ? (
          <p className="py-6 text-center text-[12px] font-semibold text-[var(--alert)]">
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
                <div key={service.id} className="rounded-2xl border border-[var(--line)] bg-[var(--surface)] p-3.5">
                  <div className="flex flex-wrap items-center gap-2">
                    <ServicePhoto
                      providerId={providerId ?? ""}
                      serviceId={service.id}
                      name={service.nameAr}
                      photoUrl={service.photoUrl}
                      canEdit={canPrice}
                      onDone={reload}
                    />
                    <p className="text-[13.5px] font-bold text-[var(--ink)]">{service.nameAr}</p>
                    <span className="text-[12px] text-[var(--muted)]">{service.nameEn}</span>
                    <ToneBadge tone="gray">{service.code}</ToneBadge>
                    {/* The classification, where it is not the ordinary one: a follow-up
                        is not a consultation, and the desk should see that on the row. */}
                    {service.kind === "followup" ? (
                      <ToneBadge tone="amber">متابعة</ToneBadge>
                    ) : service.kind === "treatment" ? (
                      <ToneBadge tone="gray">علاج</ToneBadge>
                    ) : null}
                    <ServiceLetter
                      providerId={providerId ?? ""}
                      serviceId={service.id}
                      letter={service.letter}
                      canEdit={canPrice}
                      onDone={reload}
                    />
                  </div>

                  {offerings.length === 0 ? (
                    <p className="mt-2 text-[12px] text-[var(--muted)]">لا سعر معروض لهذه الخدمة بعد.</p>
                  ) : (
                    <div className="mt-2 border-t border-[var(--line-soft)]">
                      {/* One row per doctor: a doctor who sells the service in two
                          branches is one person, so the branch and its price sit under the
                          name instead of repeating it. */}
                      {[...groupByDoctor(offerings)].map(([doctorId, rows]) => (
                        <div key={doctorId} className="border-b border-[var(--wash)] py-2 last:border-b-0">
                          <p className="text-[12.5px] font-semibold text-[var(--ink-soft)]">{doctorName(doctorId)}</p>
                          <div className="mt-1 grid gap-1.5">
                            {rows.map((offering) => (
                              <div
                                key={offering.id}
                                className={`flex items-center justify-between gap-3 ${
                                  offering.status === "active" ? "" : "opacity-55"
                                }`}
                              >
                                <div className="flex min-w-0 items-baseline gap-2">
                                  <span className="truncate text-[11.5px] text-[var(--muted)]">
                                    {branchName(offering.branchId)}
                                  </span>
                                  {offering.status === "active" ? null : (
                                    <span className="shrink-0 rounded border border-[var(--line-soft)] px-1 text-[10px] font-semibold leading-4 text-[var(--muted)]">
                                      مخفي
                                    </span>
                                  )}
                                </div>
                                <div className="flex shrink-0 items-center gap-2">
                                  {offering.offer === null ? (
                                    <span className="text-[12px] font-bold text-[var(--brand)]">
                                      {/* Zero is a price the centre set, and the app says
                                          «مجانًا» for it; the console says the same word so the
                                          two screens cannot describe one service two ways. An
                                          undetermined price is null, and reads «يُحدد لاحقاً». */}
                                      {offering.priceMinor === 0
                                        ? "مجانًا"
                                        : priceText(offering.priceMinor, offering.currency)}
                                    </span>
                                  ) : (
                                    <span className="flex items-baseline gap-2">
                                      <span className="text-[12px] text-[var(--muted)] line-through">
                                        {priceText(offering.priceMinor, offering.currency)}
                                      </span>
                                      <span className="text-[12px] font-bold text-[var(--brand)]">
                                        {priceText(offering.offer.finalMinor, offering.currency)}
                                      </span>
                                      <span className="rounded border border-[var(--brand)] px-1 text-[10px] font-semibold leading-4 text-[var(--brand)]">
                                        عرض
                                      </span>
                                    </span>
                                  )}
                                  {canPrice ? (
                                    <button
                                      type="button"
                                      onClick={() => void toggleShown(offering)}
                                      aria-label={
                                        offering.status === "active"
                                          ? `إخفاء ${service.nameAr} في ${branchName(offering.branchId)}`
                                          : `إظهار ${service.nameAr} في ${branchName(offering.branchId)}`
                                      }
                                      title={offering.status === "active" ? "ظاهرة في هذا الفرع" : "مخفية في هذا الفرع"}
                                      className="grid size-6 place-items-center rounded-md text-[var(--muted)] hover:bg-[var(--wash)] hover:text-[var(--brand)]"
                                    >
                                      {offering.status === "active" ? <Eye size={12} /> : <EyeOff size={12} />}
                                    </button>
                                  ) : null}
                                  {canPrice ? (
                                    <button
                                      type="button"
                                      onClick={() => openPrice(offering, service.nameAr)}
                                      aria-label={`تعديل سعر ${service.nameAr} في ${branchName(offering.branchId)}`}
                                      className="grid size-6 place-items-center rounded-md text-[var(--muted)] hover:bg-[var(--wash)] hover:text-[var(--brand)]"
                                    >
                                      <Pencil size={12} />
                                    </button>
                                  ) : null}
                                </div>
                              </div>
                            ))}
                          </div>
                        </div>
                      ))}
                    </div>
                  )}

                  {/* Which branches sell this service. A service is one row in the
                      centre's catalogue; selling it in a branch is a doctor's offering
                      there, so this line is where a branch is added or stopped. */}
                  <div className="mt-2 border-t border-[var(--line-soft)] pt-2">
                    <p className="text-[11px] font-semibold text-[var(--muted)]">الفروع</p>
                    {data.branches.map((branch) => {
                      const inBranch = offerings.filter((offering) => offering.branchId === branch.id);
                      // Doctors, not rows: a doctor can have more than one row here (a
                      // paused one beside an active one), and the line counts people.
                      const selling = [
                        ...new Set(inBranch.filter((offering) => offering.status === "active").map((offering) => offering.doctorId)),
                      ];
                      const shown = selling.length > 0;
                      // One price reads only when the branch charges one price: two
                      // doctors can be priced differently in the same branch, and a line
                      // that showed the first one would hide the other.
                      const prices = new Set(
                        inBranch.filter((offering) => offering.status === "active").map((offering) => offering.priceMinor),
                      );
                      const onePrice = prices.size === 1 ? inBranch[0].priceMinor : null;

                      return (
                        <div key={branch.id} className="flex flex-wrap items-center justify-between gap-2 py-1">
                          <span className="text-[12px] text-[var(--ink-soft)]">{branch.name}</span>
                          <div className="flex items-center gap-2">
                            <span className="text-[11px] text-[var(--muted)]">
                              {inBranch.length === 0
                                ? "غير مسندة"
                                : selling.length === 0
                                  ? "موقوفة"
                                  : `${selling.length} ${selling.length === 1 ? "طبيب" : "أطباء"} · ${
                                    prices.size > 1
                                      ? "أسعار مختلفة"
                                      : onePrice === null
                                        ? "يُحدد لاحقًا"
                                        : priceText(onePrice, inBranch[0].currency)
                                  }`}
                            </span>
                            {canPrice ? (
                              <>
                                {/* A branch that already sells the service still takes
                                    another doctor: that is how one more doctor joins a
                                    branch, without touching the ones already there. */}
                                {shown ? (
                                  <button
                                    type="button"
                                    disabled={busy === "bindBranch" || freeDoctors({ serviceId: service.id, branchId: branch.id }).length === 0}
                                    onClick={() => openBind(service, branch.id)}
                                    aria-label={`إضافة طبيب إلى ${service.nameAr} في ${branch.name}`}
                                    className="rounded-md border border-[var(--brand)] px-2 py-0.5 text-[11px] font-semibold text-[var(--brand)] disabled:border-[var(--line-soft)] disabled:text-[var(--muted)]"
                                  >
                                    إضافة طبيب
                                  </button>
                                ) : null}
                                <button
                                  type="button"
                                  disabled={busy === "unbindBranch" || busy === "rebindBranch"}
                                  onClick={() =>
                                    shown
                                      ? void unbindBranch(inBranch.filter((one) => one.status === "active"))
                                      : inBranch.length > 0
                                        ? void rebindBranch(inBranch)
                                        : openBind(service, branch.id)
                                  }
                                  aria-label={
                                    shown
                                      ? `إيقاف ${service.nameAr} في ${branch.name}`
                                      : inBranch.length > 0
                                        ? `إظهار ${service.nameAr} في ${branch.name}`
                                        : `إسناد ${service.nameAr} إلى ${branch.name}`
                                  }
                                  className={`rounded-md border px-2 py-0.5 text-[11px] font-semibold ${
                                    shown
                                      ? "border-[var(--line-soft)] text-[var(--muted)]"
                                      : "border-[var(--brand)] text-[var(--brand)]"
                                  }`}
                                >
                                  {shown ? "إيقاف" : inBranch.length > 0 ? "إظهار" : "إسناد"}
                                </button>
                              </>
                            ) : null}
                          </div>
                        </div>
                      );
                    })}
                  </div>
                </div>
              );
            })}
          </div>
        )}
      </div>

      <Modal
        open={binding !== null}
        onClose={() => setBinding(null)}
        title="إسناد الخدمة إلى فرع"
        subtitle={binding === null ? "" : `${binding.serviceName} · ${binding.branchName}`}
        footer={
          <>
            <button type="button" onClick={() => setBinding(null)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy === "bindBranch"} onClick={() => void bindBranch()} className="btn btn-primary btn-sm">
              {busy === "bindBranch" ? "جارٍ الإسناد…" : "أسند الخدمة"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          <div>
            <label className="label" htmlFor="binding-price">
              سعر الخدمة في {binding?.branchName ?? "الفرع"}
            </label>
            <input
              id="binding-price"
              inputMode="decimal"
              className="input"
              value={bindingUndetermined ? "" : bindingPrice}
              disabled={bindingUndetermined}
              onChange={(event) => setBindingPrice(event.target.value)}
            />
            <p className="mt-1 text-[11px] text-[var(--muted)]">
              سعر هذا الفرع وحده. لا يُنسخ سعر فرع آخر. اكتب صفرًا إن كانت الخدمة مجانية.
            </p>
            <label className="mt-2 flex items-center gap-2 text-[12px] text-[var(--ink-soft)]">
              <input
                type="checkbox"
                checked={bindingUndetermined}
                onChange={(event) => {
                  setBindingUndetermined(event.target.checked);
                  if (event.target.checked) setBindingPrice("");
                }}
              />
              يُحدد لاحقًا (ليس صفرًا)
            </label>
          </div>
          <div>
            <p className="label">أطباء الفرع</p>
            <div className="grid gap-1">
              {binding === null ? null : freeDoctors(binding).length === 0 ? (
                <p className="text-[12px] text-[var(--muted)]">
                  كل أطباء هذا الفرع مسندون لهذه الخدمة بالفعل.
                </p>
              ) : (
                freeDoctors(binding).map((doctor) => (
                  <label key={doctor.id} className="flex items-center gap-2 text-[12px] text-[var(--ink-soft)]">
                    <input
                      type="checkbox"
                      checked={bindingDoctors.includes(doctor.id)}
                      onChange={(event) =>
                        setBindingDoctors((current) =>
                          event.target.checked ? [...current, doctor.id] : current.filter((id) => id !== doctor.id),
                        )
                      }
                    />
                    {doctor.name}
                    {doctor.branchId === null ? (
                      <span className="text-[10px] text-[var(--muted)]">(يعمل في كل الفروع)</span>
                    ) : null}
                  </label>
                ))
              )}
            </div>
          </div>
          {bindingError === "" ? null : (
            <p className="text-[12px] font-semibold text-[var(--alert)]">{bindingError}</p>
          )}
        </div>
      </Modal>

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
            <button type="button" disabled={busy === "addService"} onClick={() => void addService()} className="btn btn-primary btn-sm">
              {busy === "addService" ? "جارٍ الحفظ…" : "أضف الخدمة"}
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
              <label className="label" htmlFor="service-kind">
                نوع الخدمة
              </label>
              <select
                id="service-kind"
                className="input"
                value={serviceForm.kind}
                onChange={(event) => setServiceForm({ ...serviceForm, kind: event.target.value as ServiceKind })}
              >
                <option value="direct">خدمة مباشرة</option>
                <option value="treatment">علاج</option>
                <option value="followup">متابعة</option>
              </select>
              <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">
                {serviceForm.kind === "followup"
                  ? "المتابعة تصنيف لوحده: سعرها يبدأ فارغًا ويحدده الاستقبال عند الحجز، ولا يأخذ سعر الكشف."
                  : serviceForm.kind === "treatment"
                    ? "العلاج يفتحه الطبيب من الزيارة، ولا يُحجز مباشرة."
                    : "الخدمة المباشرة تُحجز من الاستقبال أو من التطبيق."}
              </p>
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
                <p className="mt-1 text-[12px] text-[var(--alert)]">{serviceErrors.name_ar}</p>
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
                onChange={(event) => {
                  const nameEn = event.target.value;
                  // Until the manager types a letter of their own, the name keeps the
                  // suggestion current: an untouched field follows the name it came from.
                  const suggested = suggestLetter(serviceForm.nameEn);
                  const mine = serviceForm.letter !== "" && serviceForm.letter !== suggested;

                  setServiceForm({
                    ...serviceForm,
                    nameEn,
                    letter: mine ? serviceForm.letter : suggestLetter(nameEn),
                  });
                }}
              />
              {serviceErrors.name_en === undefined ? null : (
                <p className="mt-1 text-[12px] text-[var(--alert)]">{serviceErrors.name_en}</p>
              )}
            </div>
          </div>

          <div>
            <label className="label" htmlFor="service-letter">
              حرف المرجع
            </label>
            <input
              id="service-letter"
              dir="ltr"
              maxLength={1}
              className="input w-16 text-center text-[15px] font-bold uppercase"
              aria-invalid={serviceErrors.booking_letter !== undefined}
              value={serviceForm.letter}
              onChange={(event) => setServiceForm({ ...serviceForm, letter: event.target.value.toUpperCase() })}
            />
            {serviceErrors.booking_letter === undefined ? (
              <p className="mt-1 text-[11px] text-[var(--muted)]">
                حرف واحد لاتيني يبدأ به رقم كل حجز لهذه الخدمة: K-0001، ثم K-0002. لا يتكرر داخل المركز.
              </p>
            ) : (
              <p className="mt-1 text-[12px] text-[var(--alert)]">{serviceErrors.booking_letter}</p>
            )}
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
                <p className="mt-1 text-[12px] text-[var(--alert)]">{serviceErrors.default_duration_minutes}</p>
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
              <label className="mt-1.5 flex cursor-pointer items-center gap-1.5 text-[12px] font-semibold text-[var(--ink-soft)]">
                <input
                  type="checkbox"
                  className="size-4 accent-[var(--brand)]"
                  checked={serviceForm.undetermined}
                  onChange={(event) => setServiceForm({ ...serviceForm, undetermined: event.target.checked })}
                />
                يُحدد لاحقاً
              </label>
              {serviceErrors.price === undefined ? null : <p className="mt-1 text-[12px] text-[var(--alert)]">{serviceErrors.price}</p>}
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
                <p className="mt-1 text-[12px] text-[var(--muted)]">السعر سعر الطبيب: يُكتب على عرضه في الفرع.</p>
              ) : (
                <p className="mt-1 text-[12px] text-[var(--alert)]">{serviceErrors.doctor}</p>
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
                <ImagePlus size={18} className="text-[var(--muted-light)]" />
              ) : (
                <img src={URL.createObjectURL(serviceForm.photo)} alt="معاينة صورة الخدمة" className="size-12 object-cover" />
              )}
            </span>
            <label
              htmlFor="service-photo"
              className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-[var(--line-strong)] bg-[var(--surface)] px-3 py-2 text-[12px] font-semibold text-[var(--ink-soft)]"
            >
              <input
                id="service-photo"
                className="hidden"
                type="file"
                accept="image/png,image/jpeg,image/webp"
                onChange={(event) => setServiceForm({ ...serviceForm, photo: event.target.files?.[0] ?? null })}
              />
              <ImagePlus size={14} />
              <span>{serviceForm.photo === null ? "اختر صورة الخدمة" : "تغيير الصورة"}</span>
            </label>
            <span className="min-w-0 max-w-[200px] truncate text-[12px] text-[var(--ink)]" dir="ltr">
              {serviceForm.photo === null ? "لم تُختر صورة بعد" : serviceForm.photo.name}
            </span>
            <span className="text-[12px] text-[var(--muted)]">PNG أو JPG أو WebP، حتى ٢ ميجابايت.</span>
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
            <button type="button" disabled={busy === "savePrice"} onClick={() => void savePrice()} className="btn btn-primary btn-sm">
              {busy === "savePrice" ? "جارٍ الحفظ…" : "احفظ السعر"}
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

          <p className="rounded-xl bg-[var(--brand-tint)] px-3 py-2 text-[12px] leading-5 text-[var(--muted)]">
            السعر يُكتب على هذا العرض نفسه (طبيب وفرع وخدمة)، ويُسجَّل في سجل التدقيق. تغييره لا يغيّر أسعار
            الخدمة عند بقية الأطباء أو الفروع.
          </p>
        </div>
      </Modal>
    </div>
  );
}
