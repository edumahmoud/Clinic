"use client";

import { useRouter } from "next/navigation";
import { useState, useTransition } from "react";

import type { ActionState } from "@/lib/actions/catalogue";
import {
  createMember,
  resetMemberPassword,
  setMemberStatus,
  updateMember,
} from "@/lib/actions/team";
import type { CatalogueBranch, CatalogueSpecialty } from "@/lib/catalogue";
import { translator, type Locale, type MessageKey } from "@/lib/i18n";

import { PasswordInput } from "./password-input";
import { Alert, Badge, Card, buttonClass, inputClass } from "./ui";

export type Member = {
  membership_id: string;
  user: { id: string; name: string; email: string };
  license?: string | null;
  job_title?: string | null;
  specialty?: string | null;
  status?: string;
  roles?: string[];
  capabilities?: string[];
};

const ROLES = ["booking_employee", "doctor", "provider_supervisor"] as const;
const CAPABILITIES = ["operations", "collection", "finance", "clinical", "reports", "staff"] as const;

export function TeamManager({
  provider,
  members,
  branches,
  specialties,
  locale,
}: {
  provider: string;
  members: Member[];
  branches: CatalogueBranch[];
  specialties: CatalogueSpecialty[];
  locale: Locale;
}) {
  const t = translator(locale);
  const router = useRouter();
  const [pending, start] = useTransition();
  const [adding, setAdding] = useState(false);
  const [role, setRole] = useState<(typeof ROLES)[number]>("booking_employee");
  const [editing, setEditing] = useState<string | null>(null);
  const [state, setState] = useState<ActionState | null>(null);
  const [issued, setIssued] = useState<{ name: string; password: string } | null>(null);

  function run(work: () => Promise<ActionState>) {
    start(async () => {
      const result = await work();

      setState(result);

      if (result.ok) {
        setAdding(false);
        setEditing(null);
        router.refresh();
      }
    });
  }

  const error =
    state !== null && !state.ok
      ? t(`error.${state.message ?? "failed"}` as MessageKey) === `error.${state.message ?? "failed"}`
        ? t("error.failed")
        : t(`error.${state.message ?? "failed"}` as MessageKey)
      : null;

  return (
    <div className="flex flex-col gap-4">
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}

      {issued !== null ? (
        <Alert tone="info">
          {t("team.resetFor", { name: issued.name })}: <strong className="ltr-island num">{issued.password}</strong>{" "}
          {t("team.resetOnce")}
        </Alert>
      ) : null}

      <div className="flex justify-end">
        <button type="button" className={buttonClass("primary")} onClick={() => setAdding((open) => !open)}>
          {t("team.add")}
        </button>
      </div>

      {adding ? (
        <Card className="p-5">
          <form
            onSubmit={(event) => {
              event.preventDefault();
              run(() => createMember(provider, new FormData(event.currentTarget)));
            }}
            className="grid gap-3 md:grid-cols-2"
          >
            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("team.name")}</span>
              <input name="name" required minLength={2} className={inputClass} />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("email")}</span>
              <input name="email" type="email" dir="ltr" required className={inputClass} />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("team.temporaryPassword")}</span>
              <PasswordInput
                id="member-password"
                name="password"
                minLength={12}
                required
                showLabel={t("password.show")}
                hideLabel={t("password.hide")}
              />
            </label>

            <label className="flex flex-col gap-1.5 text-sm">
              <span className="font-semibold text-ink-soft">{t("team.role")}</span>
              <select
                name="role"
                value={role}
                onChange={(event) => setRole(event.target.value as (typeof ROLES)[number])}
                className={inputClass}
              >
                {ROLES.map((option) => (
                  <option key={option} value={option}>
                    {t(`roles.${option}` as MessageKey)}
                  </option>
                ))}
              </select>
            </label>

            {role === "provider_supervisor" ? null : (
              <label className="flex flex-col gap-1.5 text-sm">
                <span className="font-semibold text-ink-soft">{t("team.branch")}</span>
                <select name="branch_id" className={inputClass}>
                  <option value="">{t("offerings.allBranches")}</option>
                  {branches.map((branch) => (
                    <option key={branch.id} value={branch.id}>
                      {branch.name}
                    </option>
                  ))}
                </select>
              </label>
            )}

            {role === "booking_employee" ? (
              <label className="flex flex-col gap-1.5 text-sm">
                <span className="font-semibold text-ink-soft">{t("team.jobTitle")}</span>
                <input name="job_title" placeholder={t("team.jobTitleHint")} className={inputClass} />
              </label>
            ) : null}

            {role === "doctor" ? (
              <>
                <label className="flex flex-col gap-1.5 text-sm">
                  <span className="font-semibold text-ink-soft">{t("team.license")}</span>
                  <input name="syndicate_number" dir="ltr" inputMode="numeric" className={inputClass} />
                </label>

                <label className="flex flex-col gap-1.5 text-sm">
                  <span className="font-semibold text-ink-soft">{t("team.specialty")}</span>
                  <select name="specialty_id" className={inputClass}>
                    <option value="">{t("common.none")}</option>
                    {specialties.map((specialty) => (
                      <option key={specialty.id} value={specialty.id}>
                        {specialty.name}
                      </option>
                    ))}
                  </select>
                </label>
              </>
            ) : null}

            <fieldset className="md:col-span-2">
              <legend className="mb-2 text-sm font-semibold text-ink-soft">{t("team.capabilities")}</legend>
              <div className="flex flex-wrap gap-2">
                {CAPABILITIES.map((capability) => (
                  <label
                    key={capability}
                    className="flex items-center gap-2 rounded-full border border-line px-3 py-1.5 text-xs"
                  >
                    <input
                      type="checkbox"
                      name="capabilities"
                      value={capability}
                      className="size-3.5 accent-[var(--cf-brand)]"
                    />
                    {t(`capabilities.${capability}` as MessageKey)}
                  </label>
                ))}
              </div>
            </fieldset>

            <div className="flex items-end gap-2 md:col-span-2">
              <button type="submit" className={buttonClass("primary")} disabled={pending}>
                {t("save")}
              </button>
              <button type="button" className={buttonClass("secondary")} onClick={() => setAdding(false)}>
                {t("common.cancel")}
              </button>
            </div>
          </form>
        </Card>
      ) : null}

      {members.length === 0 ? (
        <Card className="p-8 text-center text-sm text-ink-soft">{t("team.empty")}</Card>
      ) : (
        <div className="flex flex-col gap-3">
          {members.map((member) => {
            const roles = member.roles ?? [];
            const capabilities = member.capabilities ?? [];
            const active = (member.status ?? "active") === "active";

            return (
              <Card key={member.membership_id} className="transition-colors hover:border-brand/30 p-4">
                {editing === member.membership_id ? (
                  <form
                    onSubmit={(event) => {
                      event.preventDefault();
                      run(() => updateMember(provider, member.membership_id, new FormData(event.currentTarget)));
                    }}
                    className="grid gap-3 md:grid-cols-2"
                  >
                    <label className="flex flex-col gap-1.5 text-sm">
                      <span className="font-semibold text-ink-soft">{t("team.name")}</span>
                      <input name="name" defaultValue={member.user.name} required className={inputClass} />
                    </label>

                    <label className="flex flex-col gap-1.5 text-sm">
                      <span className="font-semibold text-ink-soft">{t("email")}</span>
                      <input name="email" type="email" dir="ltr" defaultValue={member.user.email} className={inputClass} />
                    </label>

                    {roles.includes("doctor") ? (
                      <label className="flex flex-col gap-1.5 text-sm">
                        <span className="font-semibold text-ink-soft">{t("team.license")}</span>
                        <input
                          name="license"
                          dir="ltr"
                          defaultValue={member.license ?? ""}
                          className={inputClass}
                        />
                      </label>
                    ) : null}

                    <fieldset className="md:col-span-2">
                      <legend className="mb-2 text-sm font-semibold text-ink-soft">{t("team.capabilities")}</legend>
                      <div className="flex flex-wrap gap-2">
                        {CAPABILITIES.map((capability) => (
                          <label
                            key={capability}
                            className="flex items-center gap-2 rounded-full border border-line px-3 py-1.5 text-xs"
                          >
                            <input
                              type="checkbox"
                              name="capabilities"
                              value={capability}
                              defaultChecked={capabilities.includes(capability)}
                              className="size-3.5 accent-[var(--cf-brand)]"
                            />
                            {t(`capabilities.${capability}` as MessageKey)}
                          </label>
                        ))}
                      </div>
                    </fieldset>

                    <div className="flex items-end gap-2 md:col-span-2">
                      <button type="submit" className={buttonClass("primary", "sm")} disabled={pending}>
                        {t("save")}
                      </button>
                      <button
                        type="button"
                        className={buttonClass("secondary", "sm")}
                        onClick={() => setEditing(null)}
                      >
                        {t("common.cancel")}
                      </button>
                    </div>
                  </form>
                ) : (
                  <div className="flex flex-wrap items-center gap-3">
                    <div className="min-w-0 flex-1">
                      <strong className="block truncate text-[15px]">{member.user.name}</strong>
                      <span className="block truncate text-xs text-ink-muted">{member.user.email}</span>
                      <div className="mt-2 flex flex-wrap gap-1.5">
                        {roles.map((memberRole) => (
                          <span
                            key={memberRole}
                            className="rounded-full bg-brand-tint px-2.5 py-1 text-xs font-semibold text-brand"
                          >
                            {memberRole === "booking_employee" && member.job_title !== null && member.job_title !== undefined
                              ? member.job_title
                              : t(`roles.${memberRole}` as MessageKey)}
                          </span>
                        ))}
                        {member.specialty !== null && member.specialty !== undefined ? (
                          <span className="rounded-full bg-line-soft px-2.5 py-1 text-xs text-ink-soft">
                            {member.specialty}
                          </span>
                        ) : null}
                        {capabilities.map((capability) => (
                          <span key={capability} className="rounded-full bg-line-soft px-2.5 py-1 text-xs text-ink-soft">
                            {t(`capabilities.${capability}` as MessageKey)}
                          </span>
                        ))}
                      </div>
                    </div>

                    <Badge tone={active ? "ok" : "warn"}>
                      {t(`statuses.${member.status ?? "active"}` as MessageKey)}
                    </Badge>

                    <div className="flex flex-wrap gap-2">
                      <button
                        type="button"
                        className={buttonClass("secondary", "sm")}
                        onClick={() => setEditing(member.membership_id)}
                      >
                        {t("services.edit")}
                      </button>

                      <button
                        type="button"
                        className={buttonClass("secondary", "sm")}
                        disabled={pending}
                        onClick={() =>
                          start(async () => {
                            const result = await resetMemberPassword(provider, member.membership_id);

                            if (result.ok && result.password !== undefined) {
                              setIssued({ name: member.user.name, password: result.password });
                            }
                          })
                        }
                      >
                        {t("team.resetPassword")}
                      </button>

                      <button
                        type="button"
                        className={buttonClass(active ? "danger" : "primary", "sm")}
                        disabled={pending}
                        onClick={() =>
                          run(() => setMemberStatus(provider, member.membership_id, active ? "suspend" : "activate"))
                        }
                      >
                        {active ? t("team.suspend") : t("team.activate")}
                      </button>
                    </div>
                  </div>
                )}
              </Card>
            );
          })}
        </div>
      )}
    </div>
  );
}
