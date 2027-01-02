"use client";

import { Pencil, CalendarDays, Clock, Plus, Sparkles, Stethoscope, UserPlus } from "lucide-react";
import Link from "next/link";
import { useState, useEffect } from "react";
import { Avatar, EmptyState, ListToolbar, Modal, PageHeader, SearchInput, ToneBadge } from "@/components/ui";
import { PhotoView } from "@/components/photo-view";
import { useSession } from "@/components/session";
import { useToast } from "@/components/toast";
import { useCatalogue, useMarketCatalogue } from "@/lib/centre";
import { addMember, updateMember } from "@/lib/team";
import { normalisePhone } from "@/lib/phone";
import { fieldErrorsFrom, refusalMessage } from "@/lib/validation";
import { proxied } from "@/lib/url";
import { BRANCH_COUNT, SERVICE_COUNT, counted } from "@/lib/format";
import {
  readWeek,
  refusalText,
  saveWeek,
  WEEKDAYS,
  type AvailabilityDay,
  type DoctorWeek,
} from "@/lib/availability";

/**
 * The doctors who work here.
 *
 * The list is the centre's own catalogue: the doctors the API names for this provider,
 * with the speciality the centre filed them under, the licence the platform recorded, how
 * many services each one offers and the lowest price they start from. A doctor is added
 * through the members route - the same route the team screen uses - and their week is read
 * and written through the availability route the app generates its slots from.
 */
export default function DoctorsPage() {
  const { providerId, branchId } = useSession();
  const { toast } = useToast();
  // The branch the console picked narrows the list to the doctors the centre sells there:
  // the filter used to change the label in the rail and nothing else.
  const { data, state, forbidden, reload } = useCatalogue(providerId, branchId);
  const { specialties, branches, reloadSpecialties } = useMarketCatalogue(providerId);
  const [query, setQuery] = useState("");

  const [adding, setAdding] = useState(false);
  const [busy, setBusy] = useState<string | null>(null);
  const [name, setName] = useState("");
  const [email, setEmail] = useState("");
  const [phone, setPhone] = useState("");
  const [password, setPassword] = useState("");
  const [specialty, setSpecialty] = useState("");
  const [syndicate, setSyndicate] = useState("");
  // What the API refused, field by field: the screen shows each message under its own
  // field instead of one sentence about all of them.
  const [fieldErrors, setFieldErrors] = useState<Record<string, string>>({});
  const [branch, setBranch] = useState("");
  // The face and the services belong to the same step as the name: a doctor added here is
  // ready to be booked, not a row that needs three more screens.
  const [photo, setPhoto] = useState<File | null>(null);
  const [photoPreview, setPhotoPreview] = useState<string | null>(null);
  const [picked, setPicked] = useState<Record<string, string>>({});
  // Services whose price is not decided yet: the row keeps "no number", not a zero.
  const [later, setLater] = useState<Record<string, boolean>>({});

  // Editing a doctor: the member row behind the card, its fields, and the face.
  const [editing, setEditing] = useState<{
    membershipId: string;
    doctorId: string;
    name: string;
    email: string;
    license: string;
    specialty: string;
    photoUrl: string | null;
  } | null>(null);
  // The doctor's services, one row per service in the catalogue: what is linked to this
  // doctor, at what price, and whether the price is deliberately not decided yet. A
  // service added while the doctor was being created is on this list like any other,
  // because the list is the catalogue and the link is a row of its own.
  const [editServices, setEditServices] = useState<
    Record<string, { offeringId: string | null; checked: boolean; price: string; later: boolean; branchId: string | null }>
  >({});
  // What the services looked like when the dialog opened: a row nobody touched is a row
  // nobody meant to write, and writing it is how a save turned into "some services were
  // not saved" for a doctor whose services were never the subject.
  const [editBaseline, setEditBaseline] = useState<Record<string, { checked: boolean; price: string; later: boolean; branchId: string | null }>>({});
  const [editPhoto, setEditPhoto] = useState<File | null>(null);
  const [editRemovePhoto, setEditRemovePhoto] = useState(false);
  const [editErrors, setEditErrors] = useState<Record<string, string>>({});
  const [editBusy, setEditBusy] = useState(false);

  // The clinic's own speciality list: a doctor is filed under one of its names, so making
  // one belongs to the form that needs it.
  const [specialtyOpen, setSpecialtyOpen] = useState(false);
  const [newSpecialty, setNewSpecialty] = useState("");
  const [specialtyBusy, setSpecialtyBusy] = useState(false);
  const [specialtyError, setSpecialtyError] = useState<string | null>(null);

  const addSpecialty = async (): Promise<void> => {
    if (providerId === null) return;

    const name = newSpecialty.trim();

    if (name.length < 2) {
      setSpecialtyError("اكتب اسم التخصص، حرفين على الأقل.");

      return;
    }

    setSpecialtyBusy(true);
    setSpecialtyError(null);

    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/specialties`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ name }),
      }).catch(() => null);

      const body = (answer === null ? {} : await answer.json().catch(() => ({}))) as {
        specialty?: { id: string; name: string };
        message?: string;
      };

      if (answer === null || !answer.ok) {
        setSpecialtyError(body.message ?? "لم يُضف التخصص. حاول مرة أخرى.");

        return;
      }

      reloadSpecialties();
      setSpecialty("");
      // The manager stays open: a centre setting itself up writes three or four of these
      // in a row, and closing after each one makes that four separate trips.
      toast("أُضيف التخصص", name, "success");
    } finally {
      setSpecialtyBusy(false);
    }
  };

  const [weekFor, setWeekFor] = useState<{ id: string; name: string } | null>(null);
  const [week, setWeek] = useState<DoctorWeek | null>(null);
  const [weekState, setWeekState] = useState<"idle" | "loading" | "ready" | "error">("idle");
  const [weekBranch, setWeekBranch] = useState("");
  // Verifying a doctor the platform has not verified yet: one press, on the row itself.
  const [verifying, setVerifying] = useState<string | null>(null);
  const [copyFrom, setCopyFrom] = useState("");
  const [duration, setDuration] = useState(30);
  const [days, setDays] = useState<Record<number, AvailabilityDay>>({});

  const needle = query.trim();
  const rows = data.doctors.map((doctor) => {
    const offerings = data.offerings.filter((offering) => offering.doctorId === doctor.id);
    // Only decided prices count towards "from": an undetermined one is not a zero.
    const prices = offerings
      .map((offering) => offering.priceMinor)
      .filter((minor): minor is number => minor !== null);
    const services = new Set(offerings.map((offering) => offering.serviceId));
    const branchIds = new Set(offerings.map((offering) => offering.branchId).filter((id): id is string => id !== null));

    return {
      ...doctor,
      services: services.size,
      branches: branchIds.size,
      from: prices.length === 0 ? null : Math.min(...prices),
      currency: offerings[0]?.currency ?? "",
    };
  });
  const shown = needle === "" ? rows : rows.filter((row) => `${row.name} ${row.specialty ?? ""}`.includes(needle));

  // The centre vouching for a doctor it hired: the API marks the profile and this
  // centre's affiliation verified, and the list then says so instead of offering it again.
  const verifyDoctor = async (doctorId: string, name: string): Promise<void> => {
    if (providerId === null) return;

    setVerifying(doctorId);

    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/doctors/${encodeURIComponent(doctorId)}/verify`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
      }).catch(() => null);

      if (answer === null || !answer.ok) {
        toast("تعذر التوثيق", "لم يقبل الخادم توثيق هذا الطبيب. أعد المحاولة.", "warning");

        return;
      }

      toast("تم التوثيق", `${name} صار موثّقًا، ويظهر الآن في حجز المركز.`, "success");
      reload();
    } finally {
      setVerifying(null);
    }
  };

  const openAdd = () => {
    setName("");
    setEmail("");
    setPhone("");
    setPassword("");
    setSpecialty("");
    setSyndicate("");
    setBranch("");
    setPhoto(null);
    setPhotoPreview(null);
    setPicked({});
    setLater({});
    setFieldErrors({});
    setAdding(true);
  };

  // The service is offered in a branch, always: an offering with no branch is a row the
  // week screen cannot open and the patient app cannot book. A centre with one branch is
  // not asked a question with one answer - the branch is chosen for it.
  useEffect(() => {
    if (branches.length === 1 && branch === "") setBranch(branches[0].id);
  }, [branches, branch]);

  const saveDoctor = async () => {
    if (providerId === null) return;

    if (name.trim() === "" || email.trim() === "") {
      toast("ناقص", "اسم الطبيب وبريده مطلوبان.", "warning");

      return;
    }

    if (branches.length > 1 && branch === "") {
      toast("اختر الفرع", "خدمات الطبيب تُسعَّر في فرع، والأسبوع يُحفظ لكل فرع على حدة.", "warning");

      return;
    }

    // The app lists the doctors a patient can actually book: a doctor with no service is
    // a row nobody can reach from the phone. So the step is not finished without one.
    const chosen = Object.entries(picked).filter(([id, price]) => later[id] === true || price.trim() !== "");

    if (chosen.length === 0) {
      toast("اختر خدمة", "الطبيب يظهر في تطبيق المرضى بمجرد إضافته، ولا يُحجز إلا بخدمة. اختر خدمة واكتب سعرها.", "warning");

      return;
    }

    if (chosen.some(([id, price]) => later[id] !== true && (!Number.isFinite(Number(price)) || Number(price) < 0))) {
      toast("سعر غير صحيح", "اكتب سعرًا رقميًا لكل خدمة مختارة.", "warning");

      return;
    }

    if (syndicate.trim() === "") {
      toast("رقم النقابة مطلوب", "بدون رقم النقابة يُضاف العضو دون ملف طبيب، فلا يظهر في هذه القائمة.", "warning");

      return;
    }

    if (password !== "" && password.length < 8) {
      toast("كلمة المرور قصيرة", "كلمة المرور المؤقتة ٨ أحرف على الأقل.", "warning");

      return;
    }

    // The number as the API reads it, from whatever was typed. Nothing here asks for a
    // country code: a local number is what the manager has in front of him.
    const number = normalisePhone(phone);

    if ("error" in number) {
      setFieldErrors({ phone: number.error });

      return;
    }

    setFieldErrors({});
    setBusy("saveDoctor");
    try {
      const created = (await addMember(providerId, {
        email: email.trim(),
        name: name.trim(),
        password: password === "" ? undefined : password,
        phone: number.value === "" ? undefined : number.value,
        role: "doctor",
        preset: "doctor",
        specialty_id: specialty === "" ? null : specialty,
        syndicate_number: syndicate.trim(),
        branch_id: branch === "" ? null : branch,
      })) as { doctor_profile_id?: string | null };

      // The profile the face and the services hang on comes back with the member: the
      // doctor exists the moment this route answers, so nothing here has to guess which
      // catalogue row is the one just added.
      const profileId = created.doctor_profile_id ?? "";
      // The doctor exists as a member. The rest of the step - the face and the services
      // they offer - is written against the profile the API has just made, so the doctor
      // is bookable when this form closes rather than after three more screens.
      const added = await afterMember(profileId);

      toast(
        added === "" ? "أُضيف الطبيب" : "أُضيف الطبيب، وبعض الخطوات لم تكتمل",
        added === "" ? name.trim() : `${name.trim()} — ${added}`,
        added === "" ? "success" : "info",
      );
      setAdding(false);
      reload();
    } catch (error) {
      const refused = fieldErrorsFrom(error);

      if (Object.keys(refused).length > 0) {
        // Each message sits under the field it belongs to; the sentence is only the
        // headline, and it no longer guesses which field was wrong.
        setFieldErrors(refused);
        toast("لم يُضف الطبيب", "راجع الحقول المعلَّمة أدناه.", "warning");
      } else {
        toast("لم يُضف الطبيب", refusalMessage(error) ?? "تعذّر الحفظ. حاول مرة أخرى.", "warning");
      }
    } finally {
      setBusy(null);
    }
  };

  /**
   * A new service in the catalogue, with its picture, from inside the doctor form.
   *
   * A centre whose first doctor has nothing to offer should not have to leave this screen
   * to make the first service; the row it writes is the same one the services screen writes.
   */
  const afterMember = async (doctorProfileId: string): Promise<string> => {
    if (providerId === null || doctorProfileId === "") return "";

    const doctor = { id: doctorProfileId };

    const notes: string[] = [];

    if (photo !== null) {
      const form = new FormData();
      form.append("photo", photo);

      const answer = await fetch(`/api/proxy/providers/${providerId}/doctors/${doctor.id}/photo`, {
        method: "POST",
        body: form,
      }).catch(() => null);

      if (answer === null || !answer.ok) notes.push("الصورة لم تُرفع");
    }

    for (const [serviceId, price] of Object.entries(picked)) {
      const service = data.services.find((row) => row.id === serviceId);
      const amount = Number(price);

      const undetermined = later[serviceId] === true;

      if (service === undefined || (!undetermined && (!Number.isFinite(amount) || amount < 0))) continue;

      const answer = await fetch(`/api/proxy/providers/${providerId}/offerings`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          doctor_profile_id: doctor.id,
          provider_service_id: serviceId,
          branch_id: branch === "" ? null : branch,
          booking_mode: "instant",
          duration_minutes: service.durationMinutes,
          price_minor: undetermined ? null : Math.round(amount * 100),
          price_undetermined: undetermined,
        }),
      }).catch(() => null);

      if (answer === null || !answer.ok) notes.push(`خدمة «${service.nameAr}» لم تُسند`);
    }

    return notes.join(" · ");
  };

  /**
   * Opening a doctor for editing.
   *
   * The card is a catalogue row; the fields the clinic edits are the member's (name,
   * address, licence) and the affiliation's (speciality). The membership id is what the
   * patch needs, so it is read from the team list by the doctor's profile.
   */
  const openEdit = async (doctor: {
    id: string;
    name: string;
    specialty: string | null;
    license: string | null;
    photoUrl: string | null;
  }): Promise<void> => {
    if (providerId === null) return;

    const members = (await fetch(`/api/proxy/providers/${providerId}/members`, { cache: "no-store" })
      .then((answer) => (answer.ok ? answer.json() : null))
      .catch(() => null)) as {
      data?: {
        membership_id: string;
        doctor_profile_id: string | null;
        license: string | null;
        user: { name: string; email: string };
      }[];
    } | null;

    const member = (members?.data ?? []).find((row) => row.doctor_profile_id === doctor.id);

    if (member === undefined) {
      toast("تعذّر فتح الطبيب", "لم نجد عضويته في المركز. حدّث الصفحة وحاول مرة أخرى.", "warning");

      return;
    }

    setEditPhoto(null);
    setEditRemovePhoto(false);
    setEditErrors({});

    const mine = data.offerings.filter((offering) => offering.doctorId === doctor.id);
    const services: Record<string, { offeringId: string | null; checked: boolean; price: string; later: boolean; branchId: string | null }> = {};

    for (const service of data.services) {
      const offering = mine.find((one) => one.serviceId === service.id);

      services[service.id] = {
        offeringId: offering?.id ?? null,
        checked: offering !== undefined,
        price: offering === undefined || offering.priceMinor === null ? "" : String(offering.priceMinor / 100),
        later: offering !== undefined && offering.priceMinor === null,
        branchId: offering?.branchId ?? null,
      };
    }

    setEditServices(services);
    setEditBaseline(
      Object.fromEntries(
        Object.entries(services).map(([id, row]) => [id, { checked: row.checked, price: row.price, later: row.later, branchId: row.branchId }]),
      ),
    );
    setEditing({
      membershipId: member.membership_id,
      doctorId: doctor.id,
      name: member.user.name,
      email: member.user.email,
      license: member.license ?? doctor.license ?? "",
      specialty: specialties.find((one) => one.name === doctor.specialty)?.id ?? "",
      photoUrl: doctor.photoUrl,
    });
  };

  /**
   * Why a service was not saved, in the words a manager can act on.
   *
   * The API answers a refusal with a `reason` and an unexpected failure with Laravel's
   * own "Server Error", which is a sentence about the server and nothing about the
   * service. Neither belongs on a screen next to a doctor's name.
   */
  const whyNotSaved = (body: { reason?: string; message?: string } | null): string => {
    switch (body?.reason) {
      case "offering_not_found":
        return "الخدمة لم تعد موجودة على هذا الطبيب، حدّث الصفحة";
      case "branch_not_found":
        return "الفرع غير موجود، اختر فرعًا آخر";
      case "approval_mode_retired":
        return "الحجز بموافقة لم يعد متاحًا";
      case "online_collection_not_available":
        return "الدفع أونلاين غير متاح بعد";
      default:
        return "تعذّر حفظ هذه الخدمة، حاول مرة أخرى";
    }
  };

  const saveEdit = async (): Promise<void> => {
    if (providerId === null || editing === null) return;

    const errors: Record<string, string> = {};

    if (editing.name.trim() === "") errors.name = "اسم الطبيب مطلوب.";
    if (editing.email.trim() === "") errors.email = "بريد الطبيب مطلوب.";
    if (editing.license.trim() !== "" && !/^\d{4,60}$/.test(editing.license.trim())) {
      errors.license = "رقم النقابة من ٤ إلى ٦٠ رقمًا.";
    }

    if (Object.keys(errors).length > 0) {
      setEditErrors(errors);

      return;
    }

    setEditErrors({});
    setEditBusy(true);

    try {
      await updateMember(providerId, editing.membershipId, {
        name: editing.name.trim(),
        email: editing.email.trim(),
        license: editing.license.trim() === "" ? undefined : editing.license.trim(),
        specialty_id: editing.specialty === "" ? null : editing.specialty,
      });

      if (editPhoto !== null) {
        const form = new FormData();
        form.append("photo", editPhoto);

        const answer = await fetch(`/api/proxy/providers/${providerId}/doctors/${editing.doctorId}/photo`, {
          method: "POST",
          body: form,
        }).catch(() => null);

        if (answer === null || !answer.ok) throw new Error("photo_not_saved");
      }

      if (editRemovePhoto) {
        await fetch(`/api/proxy/providers/${providerId}/doctors/${editing.doctorId}/photo`, { method: "DELETE" }).catch(
          () => null,
        );
      }

      // The services, written one link at a time: a tick makes the offering, a price
      // changes it, and an untick retires it - the row is kept, so the visits already
      // booked against it still know what they were for.
      const notes: string[] = [];

      for (const [serviceId, row] of Object.entries(editServices)) {
        const service = data.services.find((one) => one.id === serviceId);

        if (service === undefined) continue;

        // Nothing typed, nothing ticked, nothing changed: there is no request to send.
        const before = editBaseline[serviceId];

        if (
          before !== undefined &&
          before.checked === row.checked &&
          before.price === row.price &&
          before.later === row.later &&
          before.branchId === row.branchId
        ) {
          continue;
        }

        const amount = row.later ? null : row.price.trim() === "" ? null : Number(row.price);
        const ready = row.later || (amount !== null && Number.isFinite(amount) && amount >= 0);

        if (row.checked && row.offeringId === null) {
          if (!ready) {
            notes.push(`${service.nameAr}: السعر ناقص`);

            continue;
          }

          const answer = await fetch(`/api/proxy/providers/${providerId}/offerings`, {
            method: "POST",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
              doctor_profile_id: editing.doctorId,
              provider_service_id: serviceId,
              branch_id: row.branchId ?? data.branches[0]?.id ?? null,
              booking_mode: "instant",
              duration_minutes: service.durationMinutes,
              price_minor: row.later ? null : Math.round((amount ?? 0) * 100),
              price_undetermined: row.later,
            }),
          }).catch(() => null);

          if (answer === null || !answer.ok) {
            const body = answer === null ? null : ((await answer.json().catch(() => null)) as { reason?: string; message?: string } | null);

            notes.push(`${service.nameAr}: ${whyNotSaved(body)}`);
          }

          continue;
        }

        if (row.checked && row.offeringId !== null) {
          if (!ready) {
            notes.push(`${service.nameAr}: السعر ناقص`);

            continue;
          }

          const answer = await fetch(`/api/proxy/providers/${providerId}/offerings/${row.offeringId}`, {
            method: "PATCH",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({
              price_minor: row.later ? null : Math.round((amount ?? 0) * 100),
              price_undetermined: row.later,
            }),
          }).catch(() => null);

          if (answer === null || !answer.ok) notes.push(`${service.nameAr}: لم يُحفظ سعره`);

          continue;
        }

        if (!row.checked && row.offeringId !== null) {
          const answer = await fetch(`/api/proxy/providers/${providerId}/offerings/${row.offeringId}`, {
            method: "PATCH",
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify({ status: "retired" }),
          }).catch(() => null);

          if (answer === null || !answer.ok) {
            // The API's own sentence: a bare "did not remove" leaves the manager with no
            // idea whether it was a permission, a price, or the network.
            const body = answer === null ? null : ((await answer.json().catch(() => null)) as { reason?: string; message?: string } | null);

            notes.push(`${service.nameAr}: ${whyNotSaved(body)}`);
          }
        }
      }

      toast(
        notes.length === 0 ? "حُفظ الطبيب" : "حُفظ الطبيب، وبعض الخدمات لم تُحفظ",
        notes.length === 0 ? `${editing.name.trim()} — التغييرات ظاهرة الآن` : `${editing.name.trim()} — ${notes.join(" · ")}`,
        notes.length === 0 ? "success" : "info",
      );
      setEditing(null);
      reload();
    } catch (error) {
      const refused = fieldErrorsFrom(error);

      if (Object.keys(refused).length > 0) {
        setEditErrors(refused);
        toast("لم يُحفظ", "راجع الحقول المعلَّمة أدناه.", "warning");
      } else {
        toast("لم يُحفظ", refusalMessage(error) ?? "تعذّر الحفظ. حاول مرة أخرى.", "warning");
      }
    } finally {
      setEditBusy(false);
    }
  };

  // A service a doctor carries in no branch is a service whose week cannot be kept: the
  // week is per branch. The screen that says so gives the way out itself instead of
  // sending the person to another screen to find it.
  const linkOffering = async (offeringId: string, branchId: string): Promise<void> => {
    if (providerId === null || weekFor === null) return;

    setBusy("linkOffering");
    try {
      const answer = await fetch(`/api/proxy/providers/${providerId}/offerings/${offeringId}`, {
        method: "PATCH",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ branch_id: branchId }),
      });

      if (!answer.ok) throw new Error(String(answer.status));

      const read = await readWeek(providerId, weekFor.id);

      setWeek(read);
      const first = read.branches[0];

      setWeekBranch(first?.branchId ?? "");
      setDays(daysOf(first?.days ?? []));
      toast("رُبط بالفرع", "الخدمة صارت في فرع، وأسبوعه جاهز للحفظ.", "success");
      reload();
    } catch {
      toast("لم يُربط", "تعذّر ربط الخدمة بالفرع. حاول مرة أخرى.", "warning");
    } finally {
      setBusy(null);
    }
  };

  const openWeek = async (doctor: { id: string; name: string }) => {
    if (providerId === null) return;

    setWeekFor(doctor);
    setWeek(null);
    setWeekState("loading");

    try {
      const read = await readWeek(providerId, doctor.id);

      setWeek(read);
      setDuration(read.durationMinutes);

      const first = read.branches[0];

      setWeekBranch(first?.branchId ?? "");
      setDays(daysOf(first?.days ?? []));
      setWeekState("ready");
    } catch {
      setWeekState("error");
    }
  };

  const pickBranch = (branchId: string) => {
    setWeekBranch(branchId);
    setCopyFrom("");
    setDays(daysOf(week?.branches.find((one) => one.branchId === branchId)?.days ?? []));
  };

  // A week written once should not be written again from memory: the other branch's days
  // are filled in here as a draft, and they are only saved when the person saves.
  const copyWeekFrom = () => {
    const source = week?.branches.find((one) => one.branchId === copyFrom);

    if (source === undefined || source.days.length === 0) {
      toast("لا أسبوع هناك", "الفرع المختار ليس فيه أسبوع محفوظ بعد.", "warning");

      return;
    }

    setDays(daysOf(source.days));
    toast("نُسخ الأسبوع", `${source.branchName} · راجعه ثم احفظه لهذا الفرع`, "success");
  };

  const toggleDay = (weekday: number) => {
    setDays((current) => {
      const next = { ...current };

      if (next[weekday] === undefined) {
        next[weekday] = { weekday, from: "09:00", to: "17:00", breakFrom: null, breakTo: null, maxAppointments: null };
      } else {
        delete next[weekday];
      }

      return next;
    });
  };

  const editDay = (weekday: number, patch: Partial<AvailabilityDay>) => {
    setDays((current) => {
      const day = current[weekday];

      if (day === undefined) return current;

      return { ...current, [weekday]: { ...day, ...patch } };
    });
  };

  const saveTheWeek = async () => {
    if (providerId === null || weekFor === null || weekBranch === "") return;

    const chosen = Object.values(days).sort((a, b) => a.weekday - b.weekday);

    if (chosen.length === 0) {
      toast("لا أيام", "اختر يومًا واحدًا على الأقل.", "warning");

      return;
    }

    setBusy("saveTheWeek");
    try {
      const saved = await saveWeek(providerId, weekFor.id, weekBranch, duration, chosen);

      setWeek(saved);
      toast("حُفظ الأسبوع", `${weekFor.name} · ${chosen.length} يومًا · المواعيد المتاحة تُولَّد منه`, "success");
    } catch (error) {
      toast("لم يُحفظ الأسبوع", refusalText(error instanceof Error ? error.message : ""), "warning");
    } finally {
      setBusy(null);
    }
  };

  // The services this doctor carries in no branch: the reason a week cannot be kept, and
  // the thing the week screen fixes in place.
  const unlinked =
    weekFor === null
      ? []
      : data.offerings
          .filter((one) => one.doctorId === weekFor.id && one.branchId === null)
          .map((one) => ({
            offeringId: one.id,
            serviceName: data.services.find((service) => service.id === one.serviceId)?.nameAr ?? "خدمة",
          }));


  return (
    <div className="page-enter">
      {/* A list of people is a column, not a canvas: the name and the three actions on
          opposite edges of a 1440 screen are two stray lines, not a row. */}
      <div className="max-w-[900px]">
      <header className="flex flex-wrap items-baseline justify-between gap-3 border-b border-[var(--line)] pb-3">
        <div className="flex items-baseline gap-3">
          <h1 className="text-[20px] font-semibold text-[var(--ink)]">الأطباء</h1>
          <span className="text-[12px] tabular-nums text-[var(--muted)]">
            {state === "loading" ? "جارٍ التحميل" : `${shown.length} طبيب`}
          </span>
        </div>
        <button type="button" onClick={openAdd} className="btn btn-primary btn-sm">
          <UserPlus size={14} />
          أضف طبيبًا
        </button>
      </header>

      {/* The three things a doctor needs beside him: the specialities he is filed under,
          the services he can be booked for, and the week he works. They sit under the
          search box as words, not as buttons competing with the one action above. */}
      <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
        <SearchInput value={query} onChange={setQuery} placeholder="اسم الطبيب أو تخصصه…" />
        <Link href="/app/specialties" className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
          التخصصات
        </Link>
        <button
          type="button"
          onClick={() => setSpecialtyOpen(true)}
          className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline"
        >
          تخصص سريع
        </button>
        <Link href="/app/services" className="text-[12px] font-semibold text-[var(--muted-strong)] hover:underline">
          الخدمات والأسعار
        </Link>
      </div>

      {state === "error" ? (
        <p className="mt-3 border-s-2 border-[var(--alert)] ps-2 text-[12px] font-semibold text-[var(--alert)]">
          {forbidden ? "قائمة الأطباء تُعرض لمن يعمل في المركز." : "تعذّر تحميل الأطباء."}
        </p>
      ) : null}

      {shown.length === 0 && state === "ready" ? (
        <p className="mt-3 border-b border-[var(--line-soft)] py-6 text-[14px] text-[var(--muted)]">
          {query.trim() === ""
            ? "لا أطباء في هذا المركز بعد. أضف طبيبًا برقم نقابته ليظهر هنا ويصبح له ملف."
            : "لا طبيب بهذا الاسم أو التخصص."}
        </p>
      ) : (
        <div className="mt-2">
          {shown.map((doctor) => (
            <div
              key={doctor.id}
              className="flex min-h-11 flex-col gap-1 border-b border-[var(--line-soft)] py-2 sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-3 sm:py-1.5"
            >
              <div className="min-w-0 flex-1">
                <p className="truncate text-[14px] text-[var(--ink)]">{doctor.name}</p>
                <p className="mt-0.5 truncate text-[12px] text-[var(--muted)]">
                  {doctor.specialty ?? "بلا تخصص مسجّل"}
                  {" · "}
                  {doctor.services === 0 ? "لا خدمة مسجّلة" : counted(doctor.services, SERVICE_COUNT)}
                  {doctor.branches > 0 ? ` · ${counted(doctor.branches, BRANCH_COUNT)}` : ""}
                  {doctor.license === null ? "" : ` · ترخيص ${doctor.license}`}
                  {doctor.verification === "verified" ? "" : " · بانتظار التوثيق"}
                </p>
              </div>
              {/* On a phone the actions are their own band under a hairline: a word that
                  shares a line with the doctor's facts reads as one of them. */}
              <div className="flex shrink-0 items-center gap-3 border-t border-[var(--wash)] pt-1.5 text-[12px] sm:border-0 sm:pt-0">
                <button
                  type="button"
                  onClick={() => void openEdit(doctor)}
                  className="font-semibold text-[var(--muted-strong)] hover:underline"
                >
                  تعديل
                </button>
                <button
                  type="button"
                  onClick={() => void openWeek(doctor)}
                  className="font-semibold text-[var(--muted-strong)] hover:underline"
                >
                  أسبوعه
                </button>
                {doctor.verification === "verified" ? (
                  <span className="text-[var(--muted)]">موثّق</span>
                ) : (
                  <button
                    type="button"
                    disabled={verifying === doctor.id}
                    onClick={() => void verifyDoctor(doctor.id, doctor.name)}
                    className="font-semibold text-[var(--brand)] hover:underline disabled:opacity-50"
                  >
                    {verifying === doctor.id ? "جارٍ التوثيق…" : "توثيق"}
                  </button>
                )}
                <Link
                  href={`/app/schedule?doctor=${doctor.reference ?? doctor.id}`}
                  className="font-semibold text-[var(--muted-strong)] hover:underline"
                >
                  جدوله
                </Link>
              </div>
            </div>
          ))}
        </div>
      )}

      </div>

      <Modal
        open={specialtyOpen}
        onClose={() => setSpecialtyOpen(false)}
        title="تخصصات المركز"
        subtitle="قائمة المركز الخاصة. الطبيب يُسجَّل تحت واحد منها، ويظهر اسمها بجانبه في تطبيق المرضى."
        footer={
          <>
            {/* The whole list has its own screen: renaming, switching off and removing a
                name are not things this one field can do. */}
            <Link href="/app/specialties" className="btn btn-soft btn-sm me-auto">
              إدارة القائمة كاملة
            </Link>
            <button type="button" onClick={() => setSpecialtyOpen(false)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={specialtyBusy} onClick={() => void addSpecialty()} className="btn btn-primary btn-sm">
              {specialtyBusy ? "جارٍ الحفظ…" : "أضف التخصص"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          {/* What the centre has now: the list the doctor form chooses from, so an empty
              list is visible here rather than discovered inside another form. */}
          <div className="input">
            <p className="mb-2 text-[12px] font-bold text-[var(--ink-soft)]">في القائمة الآن: {specialties.length} تخصص</p>
            {specialties.length === 0 ? (
              <p className="text-[12px] text-[var(--muted)]">
                لا تخصصات بعد. اكتب أول واحد تحت، وكل طبيب يُضاف بعده يُسجَّل تحت واحد منها.
              </p>
            ) : (
              <div className="flex flex-wrap gap-1.5">
                {specialties.map((one) => (
                  <span
                    key={one.id}
                    className="rounded-lg bg-[var(--brand-soft)] px-2.5 py-1 text-[12px] font-semibold text-[var(--brand-dark)]"
                  >
                    {one.name}
                  </span>
                ))}
              </div>
            )}
          </div>

        <div>
          <label className="label" htmlFor="new-specialty">
            تخصص جديد
          </label>
          <input
            id="new-specialty"
            className="input"
            placeholder="تقويم الأسنان"
            aria-invalid={specialtyError !== null}
            value={newSpecialty}
            onChange={(event) => setNewSpecialty(event.target.value)}
          />
          {specialtyError === null ? (
            <p className="mt-1 text-[12px] text-[var(--muted)]">الاسم كما يقوله المركز لمرضاه.</p>
          ) : (
            <p className="mt-1 text-[12px] text-[var(--alert)]">{specialtyError}</p>
          )}
        </div>
        </div>
      </Modal>

      <Modal
        open={editing !== null}
        onClose={() => setEditing(null)}
        title={`تعديل ${editing?.name ?? ""}`}
        subtitle="ما يُحفظ هنا يُكتب على العضو وعلى ملف الطبيب، ويظهر في الكتالوج بعد الحفظ."
        footer={
          <>
            <button type="button" onClick={() => setEditing(null)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={editBusy} onClick={() => void saveEdit()} className="btn btn-primary btn-sm">
              {editBusy ? "جارٍ الحفظ…" : "احفظ التعديل"}
            </button>
          </>
        }
      >
        {editing === null ? null : (
          <div className="grid gap-3">
            <div className="flex items-center gap-3">
              <span className="grid size-14 shrink-0 place-items-center overflow-hidden rounded-2xl border border-[var(--line)] bg-[var(--surface)]">
                {editPhoto !== null ? (
                  <img src={URL.createObjectURL(editPhoto)} alt="معاينة صورة الطبيب" className="size-14 object-cover" />
                ) : editRemovePhoto || editing.photoUrl === null ? (
                  <Stethoscope size={20} className="text-[var(--muted-light)]" />
                ) : (
                  <PhotoView name={editing.name} photoUrl={proxied(editing.photoUrl) ?? ""} size={56}>
                    <img src={proxied(editing.photoUrl) ?? ""} alt={editing.name} className="size-14 object-cover" />
                  </PhotoView>
                )}
              </span>
              <div className="flex flex-wrap items-center gap-2">
                <label
                  htmlFor="edit-doctor-photo"
                  className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-[var(--line-strong)] bg-[var(--surface)] px-3 py-2 text-[12px] font-semibold text-[var(--ink-soft)]"
                >
                  <input
                    id="edit-doctor-photo"
                    className="hidden"
                    type="file"
                    accept="image/png,image/jpeg,image/webp"
                    onChange={(event) => {
                      setEditPhoto(event.target.files?.[0] ?? null);
                      setEditRemovePhoto(false);
                    }}
                  />
                  <Plus size={14} />
                  <span>{editing.photoUrl === null ? "اختر صورة الطبيب" : "تغيير الصورة"}</span>
                </label>
                <span className="min-w-0 max-w-[200px] truncate text-[12px] text-[var(--ink)]" dir="ltr">
                  {editPhoto === null ? "" : editPhoto.name}
                </span>
                {editing.photoUrl === null ? null : (
                  <button
                    type="button"
                    onClick={() => {
                      setEditPhoto(null);
                      setEditRemovePhoto(true);
                    }}
                    className="input"
                  >
                    إزالة الصورة
                  </button>
                )}
              </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="label" htmlFor="edit-doctor-name">
                  الاسم
                </label>
                <input
                  id="edit-doctor-name"
                  className="input"
                  aria-invalid={editErrors.name !== undefined}
                  value={editing.name}
                  onChange={(event) => setEditing({ ...editing, name: event.target.value })}
                />
                {editErrors.name === undefined ? null : <p className="mt-1 text-[12px] text-[var(--alert)]">{editErrors.name}</p>}
              </div>
              <div>
                <label className="label" htmlFor="edit-doctor-email">
                  البريد
                </label>
                <input
                  id="edit-doctor-email"
                  dir="ltr"
                  className="input"
                  aria-invalid={editErrors.email !== undefined}
                  value={editing.email}
                  onChange={(event) => setEditing({ ...editing, email: event.target.value })}
                />
                {editErrors.email === undefined ? null : <p className="mt-1 text-[12px] text-[var(--alert)]">{editErrors.email}</p>}
              </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="label" htmlFor="edit-doctor-license">
                  رقم النقابة
                </label>
                <input
                  id="edit-doctor-license"
                  dir="ltr"
                  inputMode="numeric"
                  className="input"
                  aria-invalid={editErrors.license !== undefined}
                  value={editing.license}
                  onChange={(event) => setEditing({ ...editing, license: event.target.value })}
                />
                {editErrors.license === undefined ? null : (
                  <p className="mt-1 text-[12px] text-[var(--alert)]">{editErrors.license}</p>
                )}
              </div>
              <div>
                <label className="label" htmlFor="edit-doctor-specialty">
                  التخصص
                </label>
                <select
                  id="edit-doctor-specialty"
                  className="input"
                  value={editing.specialty}
                  onChange={(event) => setEditing({ ...editing, specialty: event.target.value })}
                >
                  <option value="">بلا تخصص مسجّل</option>
                  {specialties.map((one) => (
                    <option key={one.id} value={one.id}>
                      {one.name}
                    </option>
                  ))}
                </select>
              </div>
            </div>

            {/* Every service the centre has, not only the ones made after this doctor:
                the list is the catalogue, and a tick is the link. A service attached while
                the doctor was being created is already ticked here, and its price - or its
                «يُحدد لاحقاً» - is editable like any other. */}
            <div className="input">
              <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <p className="text-[12px] font-bold text-[var(--ink-soft)]">خدمات الطبيب وأسعارها</p>
                <Link href="/app/services" className="text-[12px] font-semibold text-[var(--brand)]">
                  الخدمات والأسعار
                </Link>
              </div>

              {data.services.length === 0 ? (
                <p className="text-[12px] text-[var(--muted)]">لا خدمات في كتالوج المركز بعد.</p>
              ) : (
                <div className="grid gap-1.5">
                  {data.services.map((service) => {
                    const row = editServices[service.id] ?? {
                      offeringId: null,
                      checked: false,
                      price: "",
                      later: false,
                      branchId: null,
                    };

                    return (
                      <div
                        key={service.id}
                        className={
                          row.checked
                            ? "grid grid-cols-[1fr_104px] items-center gap-2 rounded-lg border border-[var(--brand)]/40 bg-[var(--brand-soft)]/40 px-2 py-1.5"
                            : "grid grid-cols-[1fr_104px] items-center gap-2 rounded-lg border border-[var(--line-soft)] px-2 py-1.5"
                        }
                      >
                        <label className="flex min-w-0 items-center gap-2">
                          <input
                            type="checkbox"
                            className="size-4 shrink-0 accent-[var(--brand)]"
                            checked={row.checked}
                            aria-label={`ربط ${service.nameAr}`}
                            onChange={(event) =>
                              setEditServices({
                                ...editServices,
                                [service.id]: { ...row, checked: event.target.checked },
                              })
                            }
                          />
                          <span className="truncate text-[12px] font-semibold text-[var(--ink-soft)]">{service.nameAr}</span>
                        </label>
                        <div className="flex flex-col items-stretch gap-1">
                          <input
                            className="input h-8 w-full px-2 py-1 text-center text-[12px] disabled:opacity-40"
                            inputMode="decimal"
                            placeholder={row.later ? "لاحقاً" : "السعر"}
                            disabled={!row.checked || row.later}
                            aria-label={`سعر ${service.nameAr}`}
                            value={row.later ? "" : row.price}
                            onChange={(event) =>
                              setEditServices({ ...editServices, [service.id]: { ...row, price: event.target.value } })
                            }
                          />
                          <label className="flex cursor-pointer items-center justify-center gap-1 text-[12px] font-semibold text-[var(--muted)]">
                            <input
                              type="checkbox"
                              className="size-3 accent-[var(--brand)]"
                              disabled={!row.checked}
                              checked={row.later}
                              aria-label={`سعر ${service.nameAr} يُحدد لاحقاً`}
                              onChange={(event) =>
                                setEditServices({ ...editServices, [service.id]: { ...row, later: event.target.checked } })
                              }
                            />
                            يُحدد لاحقاً
                          </label>
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>
          </div>
        )}
      </Modal>

      <Modal
        open={adding}
        onClose={() => setAdding(false)}
        title="طبيب جديد"
        subtitle="الاسم والبريد ورقم النقابة: برقم النقابة يُنشأ ملف الطبيب، وبهذا الملف يظهر هنا ويصبح له أسبوع."
        footer={
          <>
            <button type="button" onClick={() => setAdding(false)} className="btn btn-soft btn-sm">
              إلغاء
            </button>
            <button type="button" disabled={busy === "saveDoctor"} onClick={() => void saveDoctor()} className="btn btn-primary btn-sm">
              {busy === "saveDoctor" ? "جارٍ الإضافة…" : "أضف الطبيب"}
            </button>
          </>
        }
      >
        <div className="grid gap-3">
          {/* The face first: it is what the patient sees in the app beside the name. */}
          <div className="flex items-center gap-3">
            <span className="grid size-14 shrink-0 place-items-center overflow-hidden rounded-2xl border border-[var(--line)] bg-[var(--surface)]">
              {photoPreview === null ? (
                <Stethoscope size={20} className="text-[var(--muted-light)]" />
              ) : (
                <img src={photoPreview} alt="معاينة صورة الطبيب" className="size-14 object-cover" />
              )}
            </span>
            <div className="min-w-0">
              <label htmlFor="doctor-photo" className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-dashed border-[var(--line-strong)] bg-[var(--surface)] px-3 py-2 text-[12px] font-semibold text-[var(--ink-soft)]">
                <input
                  id="doctor-photo"
                  className="hidden"
                  type="file"
                  accept="image/png,image/jpeg,image/webp"
                  onChange={(event) => {
                    const file = event.target.files?.[0] ?? null;
                    setPhoto(file);
                    setPhotoPreview(file === null ? null : URL.createObjectURL(file));
                  }}
                />
                <Plus size={14} />
                <span>{photo === null ? "اختر صورة الطبيب" : "تغيير الصورة"}</span>
              </label>
              <p className="mt-1 truncate text-[12px] text-[var(--ink)]" dir="ltr">
                {photo === null ? "لم تُختر صورة بعد" : photo.name}
              </p>
              <p className="mt-1 text-[12px] text-[var(--muted)]">PNG أو JPG أو WebP، حتى ٢ ميجابايت.</p>
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="doctor-name">
                الاسم
              </label>
              <input
                id="doctor-name"
                className="input"
                aria-invalid={fieldErrors.name !== undefined}
                value={name}
                onChange={(event) => setName(event.target.value)}
              />
              {fieldErrors.name === undefined ? null : (
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.name}</p>
              )}
            </div>
            <div>
              <label className="label" htmlFor="doctor-email">
                البريد
              </label>
              <input
                id="doctor-email"
                dir="ltr"
                className="input"
                aria-invalid={fieldErrors.email !== undefined}
                value={email}
                onChange={(event) => setEmail(event.target.value)}
              />
              {fieldErrors.email === undefined ? null : (
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.email}</p>
              )}
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="doctor-phone">
                الهاتف (اختياري)
              </label>
              <input
                id="doctor-phone"
                dir="ltr"
                inputMode="tel"
                placeholder="01012345678"
                className="input"
                aria-invalid={fieldErrors.phone !== undefined}
                value={phone}
                onChange={(event) => setPhone(event.target.value)}
              />
              {fieldErrors.phone === undefined ? (
                <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">اكتبه كما تكتبه عادةً، مثل 01012345678.</p>
              ) : (
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.phone}</p>
              )}
            </div>
            <div>
              <label className="label" htmlFor="doctor-password">
                كلمة مرور مؤقتة (إن لم يكن له حساب)
              </label>
              <input
                id="doctor-password"
                type="password"
                dir="ltr"
                placeholder="8 أحرف على الأقل"
                className="input"
                aria-invalid={fieldErrors.password !== undefined}
                value={password}
                onChange={(event) => setPassword(event.target.value)}
              />
              {fieldErrors.password === undefined ? null : (
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.password}</p>
              )}
            </div>
          </div>

          <div className="grid gap-3 sm:grid-cols-2">
            <div>
              <label className="label" htmlFor="doctor-syndicate">
                رقم النقابة
              </label>
              <input
                id="doctor-syndicate"
                dir="ltr"
                inputMode="numeric"
                className="input"
                aria-invalid={fieldErrors.syndicate_number !== undefined}
                value={syndicate}
                onChange={(event) => setSyndicate(event.target.value)}
              />
              {fieldErrors.syndicate_number === undefined ? null : (
                <p className="mt-1 text-[12px] leading-5 text-[var(--alert)]">{fieldErrors.syndicate_number}</p>
              )}
            </div>
            <div>
              <label className="label" htmlFor="doctor-specialty">
                التخصص
              </label>
              <div className="flex items-center gap-1.5">
                <select
                  id="doctor-specialty"
                  className="input"
                  value={specialty}
                  onChange={(event) => setSpecialty(event.target.value)}
                >
                  <option value="">بلا تخصص مسجّل</option>
                  {specialties.map((one) => (
                    <option key={one.id} value={one.id}>
                      {one.name}
                    </option>
                  ))}
                </select>
                <button
                  type="button"
                  onClick={() => {
                    setSpecialtyError(null);
                    setSpecialtyOpen(true);
                  }}
                  className="inline-flex shrink-0 items-center gap-1 rounded-xl border border-[var(--line-strong)] bg-[var(--surface)] px-2.5 py-2 text-[12px] font-semibold text-[var(--ink-soft)]"
                >
                  <Plus size={12} /> تخصص
                </button>
              </div>
              {specialties.length === 0 ? (
                <p className="mt-1 text-[12px] text-[var(--alert)]">
                  لا تخصصات في قائمة المركز بعد. أضف واحدًا من زر «تخصص» ليظهر هنا.
                </p>
              ) : null}
            </div>
          </div>

          <div>
            <label className="label" htmlFor="doctor-branch">
              الفرع
            </label>
            <select id="doctor-branch" className="input" value={branch} onChange={(event) => setBranch(event.target.value)}>
              <option value="">كل الفروع</option>
              {branches.map((one) => (
                <option key={one.id} value={one.id}>
                  {one.name}
                </option>
              ))}
            </select>
          </div>

          {/* The services, in the same step: a doctor with none cannot be booked and cannot
              be given a week, and «أضف خدمة جديدة» is here whether or not the centre has any. */}
          <div className="input">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
              <p className="text-[12px] font-bold text-[var(--ink-soft)]">خدمات الطبيب وأسعارها</p>
              <Link
                href="/app/services"
                className="inline-flex items-center gap-1 rounded-lg bg-[var(--brand-soft)] px-2 py-1 text-[12px] font-bold text-[var(--brand-dark)]"
              >
                <Plus size={12} /> خدمة غير موجودة؟ أضفها من الخدمات والأسعار
              </Link>
            </div>

            {data.services.length === 0 ? (
              <p className="text-[12px] text-[var(--muted)]">لا خدمات في كتالوج المركز بعد. أضف أول خدمة من هنا.</p>
            ) : (
              <div className="grid gap-1.5">
                {data.services.map((service) => {
                  const chosen = service.id in picked;
                  return (
                    // Three fixed columns: the picture, the name with its tick, and the
                    // price. The price cell is always there, so ticking one service does
                    // not shift the rows above and below it.
                    <div
                      key={service.id}
                      className={
                        chosen
                          ? "grid grid-cols-[32px_1fr_104px] items-center gap-2 rounded-lg border border-[var(--brand)]/40 bg-[var(--brand-soft)]/40 px-2 py-1.5"
                          : "grid grid-cols-[32px_1fr_104px] items-center gap-2 rounded-lg border border-[var(--line-soft)] px-2 py-1.5"
                      }
                    >
                      <span className="grid size-8 place-items-center overflow-hidden rounded-md bg-[var(--wash)]">
                        {service.photoUrl === null ? (
                          <Sparkles size={14} className="text-[var(--muted-light)]" />
                        ) : (
                          <img
                            src={proxied(service.photoUrl) ?? ""}
                            alt={service.nameAr}
                            className="size-8 object-cover"
                            onError={(event) => {
                              // A picture that fails to load leaves the placeholder rather
                              // than a broken frame.
                              event.currentTarget.style.display = "none";
                            }}
                          />
                        )}
                      </span>
                      <label className="flex min-w-0 items-center gap-2">
                        <input
                          type="checkbox"
                          className="size-4 shrink-0 accent-[var(--brand)]"
                          checked={chosen}
                          onChange={(event) => {
                            const next = { ...picked };

                            if (event.target.checked) next[service.id] = "";
                            else delete next[service.id];

                            setPicked(next);
                          }}
                        />
                        <span className="truncate text-[12px] font-semibold text-[var(--ink-soft)]">{service.nameAr}</span>
                      </label>
                      <div className="flex flex-col items-stretch gap-1">
                        <input
                          className={
                            chosen && later[service.id] !== true
                              ? "input h-8 w-full px-2 py-1 text-center text-[12px]"
                              : "input h-8 w-full px-2 py-1 text-center text-[12px] opacity-40"
                          }
                          inputMode="decimal"
                          placeholder={later[service.id] === true ? "لاحقاً" : "السعر"}
                          disabled={!chosen || later[service.id] === true}
                          aria-label={`سعر ${service.nameAr}`}
                          value={later[service.id] === true ? "" : (picked[service.id] ?? "")}
                          onChange={(event) => setPicked({ ...picked, [service.id]: event.target.value })}
                        />
                        <label
                          className={
                            chosen
                              ? "flex cursor-pointer items-center justify-center gap-1 text-[12px] font-semibold text-[var(--muted)]"
                              : "flex items-center justify-center gap-1 text-[12px] font-semibold text-[var(--muted-light)]"
                          }
                        >
                          <input
                            type="checkbox"
                            className="size-3 accent-[var(--brand)]"
                            disabled={!chosen}
                            checked={later[service.id] === true}
                            onChange={(event) => setLater({ ...later, [service.id]: event.target.checked })}
                          />
                          يُحدد لاحقاً
                        </label>
                      </div>
                    </div>
                  );
                })}
              </div>
            )}

          </div>

          <p className="rounded-xl bg-[var(--brand-tint)] px-3 py-2 text-[12px] leading-5 text-[var(--muted)]">
            الطبيب يُضاف بعضوية في المركز بصلاحية السجلات الطبية، ويظهر في تطبيق المرضى بمجرد إضافته. أسبوعه يُضبط بعد
            الإضافة من زر «أسبوعه».
          </p>
        </div>
      </Modal>

      <Modal
        open={weekFor !== null}
        onClose={() => setWeekFor(null)}
        title={weekFor === null ? "أسبوع الطبيب" : `أسبوع ${weekFor.name}`}
        subtitle="الأيام والساعات التي يعمل فيها، ومدة الجلسة. المواعيد المتاحة التي يحجزها المرضى تُولَّد من هذا الأسبوع."
        width="max-w-[720px]"
        footer={
          <>
            <button type="button" onClick={() => setWeekFor(null)} className="btn btn-soft btn-sm">
              إغلاق
            </button>
            <button
              type="button"
              disabled={busy === "saveTheWeek" || weekBranch === ""}
              onClick={() => void saveTheWeek()}
              className="btn btn-primary btn-sm"
            >
              {busy === "saveTheWeek" ? "جارٍ الحفظ…" : "احفظ الأسبوع"}
            </button>
          </>
        }
      >
        {weekState === "loading" ? (
          <p className="py-8 text-center text-[14px] text-[var(--muted)]">جارٍ تحميل الأسبوع…</p>
        ) : weekState === "error" ? (
          <p className="py-8 text-center text-[14px] text-[var(--alert)]">تعذّر تحميل أسبوع هذا الطبيب.</p>
        ) : week !== null && week.branches.length === 0 ? (
          <div className="py-6 text-center">
            <p className="text-[14px] font-semibold text-[var(--ink)]">لا فرع في هذا المركز بعد</p>
            <p className="mx-auto mt-1 max-w-[420px] text-[12px] leading-5 text-[var(--muted)]">
              الأسبوع يُحفظ لكل فرع على حدة، ولا فرع في المركز حتى يُضاف واحد. أضف فرعًا ثم عُد إلى هنا.
            </p>
            {/* The way out is a button, always: a sentence that names a screen the person
                then has to find is not a step. */}
            <Link href="/app/branches" className="btn btn-primary btn-sm mt-3">
              <Plus size={14} /> أضف فرعًا
            </Link>
          </div>
        ) : week === null ? null : (
          <div className="grid gap-3">
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="label" htmlFor="week-branch">
                  الفرع
                </label>
                <select
                  id="week-branch"
                  className="input"
                  value={weekBranch}
                  onChange={(event) => pickBranch(event.target.value)}
                >
                  {week.branches.map((one) => (
                    <option key={one.branchId} value={one.branchId}>
                      {one.branchName === "" ? "فرع" : one.branchName}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label className="label" htmlFor="week-duration">
                  مدة الجلسة (دقيقة)
                </label>
                <input
                  id="week-duration"
                  type="number"
                  min={5}
                  max={240}
                  className="input"
                  value={duration}
                  onChange={(event) => setDuration(Number(event.target.value))}
                />
              </div>
            </div>

            {/* A service with no branch cannot be sold anywhere, and the week screen is
                where the manager notices: linking it here is one click, into this branch. */}
            {unlinked.length === 0 ? null : (
              <div className="rounded-2xl border border-[var(--line)] px-3 py-2">
                <p className="text-[12px] font-semibold text-[var(--ink)]">خدمات بلا فرع</p>
                <div className="mt-1 divide-y divide-[var(--line-soft)]">
                  {unlinked.map((one) => (
                    <div key={one.offeringId} className="flex flex-wrap items-center justify-between gap-2 py-1.5">
                      <span className="text-[12px] text-[var(--ink)]">{one.serviceName}</span>
                      <button
                        type="button"
                        disabled={busy === "saveTheWeek" || weekBranch === ""}
                        onClick={() => void linkOffering(one.offeringId, weekBranch)}
                        className="btn btn-soft btn-sm disabled:opacity-40"
                      >
                        اربطه بهذا الفرع
                      </button>
                    </div>
                  ))}
                </div>
              </div>
            )}

            {/* A week already written in another branch is the quickest start for this
                one: it fills the form, and the form is still the thing that gets saved. */}
            {week.branches.filter((one) => one.branchId !== weekBranch && one.days.length > 0).length > 0 ? (
              <div className="flex items-end gap-2">
                <div className="grow">
                  <label className="label" htmlFor="week-copy-from">
                    انسخ أسبوعًا من فرع
                  </label>
                  <select
                    id="week-copy-from"
                    className="input"
                    value={copyFrom}
                    onChange={(event) => setCopyFrom(event.target.value)}
                  >
                    <option value="">اختر فرعًا فيه أسبوع محفوظ…</option>
                    {week.branches
                      .filter((one) => one.branchId !== weekBranch && one.days.length > 0)
                      .map((one) => (
                        <option key={one.branchId} value={one.branchId}>
                          {one.branchName === "" ? "فرع" : one.branchName}
                        </option>
                      ))}
                  </select>
                </div>
                <button
                  type="button"
                  disabled={copyFrom === "" || busy === "saveTheWeek"}
                  onClick={copyWeekFrom}
                  className="btn btn-soft btn-sm"
                >
                  انسخ
                </button>
              </div>
            ) : null}

            <div className="overflow-hidden rounded-2xl border border-[var(--line)]">
              <div className="hidden grid-cols-[84px_repeat(5,minmax(0,1fr))] gap-2 border-b border-[var(--line-soft)] bg-[var(--wash)] px-3 py-1.5 text-[12px] font-semibold text-[var(--muted)] sm:grid">
                <span>اليوم</span>
                <span>من</span>
                <span>إلى</span>
                <span>استراحة من</span>
                <span>استراحة إلى</span>
                <span>عدد الحجوزات</span>
              </div>
              {WEEKDAYS.map((label, weekday) => {
                const day = days[weekday];
                const on = day !== undefined;

                return (
                  <div
                    key={label}
                    className={`grid grid-cols-2 items-center gap-2 px-3 py-2 sm:grid-cols-[84px_repeat(5,minmax(0,1fr))] ${
                      weekday === 0 ? "" : "border-t border-[var(--line-soft)]"
                    }`}
                  >
                    <label className="col-span-2 flex items-center gap-1.5 text-[12px] font-semibold text-[var(--ink)] sm:col-span-1">
                      <input type="checkbox" checked={on} onChange={() => toggleDay(weekday)} />
                      {label}
                    </label>
                    {on ? (
                      <>
                        <input
                          type="time"
                          dir="ltr"
                          aria-label={`${label} من`}
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.from}
                          onChange={(event) => editDay(weekday, { from: event.target.value })}
                        />
                        <input
                          type="time"
                          dir="ltr"
                          aria-label={`${label} إلى`}
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.to}
                          onChange={(event) => editDay(weekday, { to: event.target.value })}
                        />
                        <input
                          type="time"
                          dir="ltr"
                          aria-label={`${label} استراحة من`}
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.breakFrom ?? ""}
                          onChange={(event) =>
                            // The field writes its own value and nothing else: a start typed
                            // here must not invent an end, and an end typed below must not
                            // overwrite the start. Whether the two ends make a break is the
                            // API's question, asked when the week is saved.
                            editDay(weekday, { breakFrom: event.target.value === "" ? null : event.target.value })
                          }
                        />
                        <input
                          type="time"
                          dir="ltr"
                          aria-label={`${label} استراحة إلى`}
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.breakTo ?? ""}
                          onChange={(event) =>
                            editDay(weekday, { breakTo: event.target.value === "" ? null : event.target.value })
                          }
                        />
                        {/* The day's own number of visits. Empty means the doctor's own
                            cap decides, and a doctor with neither takes whatever fits. */}
                        <input
                          type="number"
                          min={1}
                          max={200}
                          dir="ltr"
                          aria-label={`${label} عدد الحجوزات`}
                          placeholder="بلا حد"
                          className="input h-8 min-w-0 px-2 text-[12px]"
                          value={day.maxAppointments ?? ""}
                          onChange={(event) =>
                            editDay(weekday, {
                              maxAppointments: event.target.value === "" ? null : Number(event.target.value),
                            })
                          }
                        />
                      </>
                    ) : (
                      <span className="col-span-2 text-[12px] text-[var(--muted)] sm:col-span-5">لا يعمل</span>
                    )}
                  </div>
                );
              })}
            </div>

            <p className="rounded-xl bg-[var(--brand-tint)] px-3 py-2 text-[12px] leading-5 text-[var(--muted)]">
              الحفظ يكتب أسبوع هذا الطبيب في الفرع المختار ويولّد المواعيد المتاحة لخدماته فيه. «عدد الحجوزات» حدّ اليوم
              وحده: اتركه فارغًا ليحكم حدّ الطبيب، وإن كان لا حدّ له فلا حدّ لليوم. الاستراحة تحتاج بداية ونهاية، وتقع
              داخل ساعات اليوم.
            </p>
          </div>
        )}
      </Modal>
    </div>
  );
}

/** The week as a map the form can toggle, starting from the days the API answered. */
function daysOf(read: AvailabilityDay[]): Record<number, AvailabilityDay> {
  const map: Record<number, AvailabilityDay> = {};

  for (const day of read) map[day.weekday] = day;

  return map;
}
