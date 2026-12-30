"use client";

import { LogOut, ShieldCheck } from "lucide-react";

import { useSession } from "@/components/session";

/**
 * The centre's own name and picture, on every door.
 *
 * There is no mark of the platform here: a person signing in works for one clinic, and a
 * product's name above the form is somebody else's brand on the clinic's door. When the
 * centre is not known yet - the door before anyone has signed in - nothing is drawn at
 * all, because a guessed name is worse than a clean screen.
 */
export function BrandMark() {
  const { branding } = useSession();

  if (branding.name === null || branding.name.trim() === "") return null;

  return (
    <div className="mb-8 flex items-center gap-4">
      {branding.logoUrl === null ? null : (
        <span className="grid size-12 shrink-0 place-items-center overflow-hidden rounded-[15px] border border-[var(--line)] bg-[var(--surface)]">
          {/* The door is a coloured panel: the logo without its white card sits on it,
              and the original is what a centre with nothing stripped still draws. */}
          <img
            src={branding.logoTransparentUrl ?? branding.logoUrl}
            alt={branding.name}
            className="size-12 object-contain"
          />
        </span>
      )}
      <div className="min-w-0">
        <p className="text-[19px] font-bold leading-none text-[var(--ink)]">{branding.name}</p>
        {branding.slogan === null || branding.slogan.trim() === "" ? null : (
          <p className="mt-1 text-[12px] text-[var(--muted)]">{branding.slogan}</p>
        )}
      </div>
    </div>
  );
}

/**
 * The frame the two first-sign-in screens share: the form on the inline-start side, and
 * the panel that says which step of the way the person is on the other.
 */
/**
 * The way out of a door that is not the app's.
 *
 * Every screen a person reaches before their account is open - the number, the code, the
 * password, the wizard that asks for a centre - is a screen they may need to leave: the
 * wrong account, a hire that was never activated, a number that is not theirs. The button
 * clears the session and goes back to the door, and it asks the API for nothing, so no
 * grant and no membership stands between a person and the exit.
 */
export function SignOutOfTheDoor() {
  const { logout } = useSession();

  return (
    <button
      type="button"
      onClick={logout}
      className="inline-flex items-center gap-1.5 rounded-[6px] border border-[var(--line)] bg-[var(--surface)] px-2.5 py-1.5 text-[12px] font-semibold text-[var(--muted-strong)] transition-colors hover:border-[var(--ink)] hover:text-[var(--ink)]"
    >
      <LogOut size={13} />
      تسجيل الخروج
    </button>
  );
}

export function DoorShell({
  title,
  body,
  steps,
  active,
  panelLabel = "أول دخول للحساب",
  panelLead = "خطوات معدودة ثم يبدأ اليوم",
  panelTitle = "حسابك جاهز،",
  panelAccent = "وناقصه كلمة مرور.",
  panelBody = "المركز أنشأ حسابك، وأنت وحدك من يملكه من الآن: رقمك، ثم الكود الذي يصله، ثم كلمة مرور لا يعرفها أحد غيرك.",
  panelFooter = "لا تشارك الكود ولا كلمة المرور مع أحد، ولا حتى مع من يقول إنه من المركز.",
  children,
}: {
  title: string;
  body: string;
  steps: string[];
  active: number;
  panelLabel?: string;
  panelLead?: string;
  panelTitle?: string;
  panelAccent?: string;
  panelBody?: string;
  panelFooter?: string;
  children: React.ReactNode;
}) {
  return (
    <main className="relative min-h-screen overflow-hidden bg-[var(--wash)]">
      <div className="pointer-events-none absolute -left-32 top-24 size-[420px] rounded-full bg-[#e9e3d6]/70 blur-[80px]" />
      <div className="pointer-events-none absolute -bottom-24 -right-24 size-[360px] rounded-full bg-[#f7efe0]/70 blur-[90px]" />

      <div className="relative z-10 grid min-h-screen lg:grid-cols-[1.02fr_.98fr]">
        <section className="relative flex flex-col justify-center px-5 py-10 sm:px-10 lg:px-16 xl:px-24">
          <div className="mx-auto w-full max-w-[460px]">
            {/* The exit is the card's own header row, on the same edge as the form: pinned
                to the corner of the screen it straddled the card's border and read as
                floating over the layout instead of belonging to it. A person who opened
                the wrong account still finds it first, above everything they have to
                read, but inside the card rather than over its edge. */}
            <div className="mb-6 flex justify-start">
              <SignOutOfTheDoor />
            </div>
            <BrandMark />
            <h1 className="text-[27px] font-bold leading-[1.25] tracking-[-0.02em] text-[var(--ink)]">{title}</h1>
            <p className="mt-2 text-[13.5px] leading-6 text-[var(--muted)]">{body}</p>
            <div className="mt-7">{children}</div>
          </div>
        </section>

        <section className="relative hidden overflow-hidden lg:flex">
          <div className="sidebar-bg absolute inset-0">
            <div className="dot-pattern absolute inset-0 opacity-40" />
            <div className="absolute -left-20 top-16 size-[380px] rounded-full border border-white/[.08]" />
            <div className="absolute -left-32 top-4 size-[520px] rounded-full border border-white/[.06]" />
            <div
              className="absolute -bottom-24 -right-16 size-[420px] rounded-full blur-[80px]"
              style={{ background: "color-mix(in srgb, var(--brand) 25%, transparent)" }}
            />
          </div>

          <div className="relative z-10 flex w-full flex-col justify-between p-10 xl:p-14">
            <div className="flex items-center gap-2 text-[12px] font-semibold text-[#b9cbbd]">
              <ShieldCheck size={16} />
              <span>{panelLabel}</span>
            </div>

            <div>
              <p className="section-label text-[#8fa596]">{panelLead}</p>
              <h2 className="mt-3 max-w-[22ch] text-[34px] font-bold leading-[1.25] tracking-[-0.02em] text-white xl:text-[40px]">
                {panelTitle}{" "}
                <span className="text-[#a8c6b4]">{panelAccent}</span>
              </h2>
              <p className="mt-4 max-w-[36ch] text-[14px] leading-7 text-[#c2c4b4]">
                {panelBody}
              </p>

              <ol className="mt-8 space-y-2.5">
                {steps.map((label, index) => {
                  const done = index < active;
                  const current = index === active;

                  return (
                    <li
                      key={label}
                      className={
                        current
                          ? "flex items-center gap-3 rounded-2xl border border-[#a8c6b4]/35 bg-[#a8c6b4]/[.12] p-3.5"
                          : "flex items-center gap-3 rounded-2xl border border-white/10 bg-white/[.06] p-3.5"
                      }
                    >
                      <span
                        className={
                          done || current
                            ? "grid size-7 place-items-center rounded-full bg-[#a8c6b4] text-[12px] font-bold text-[#1e2b24]"
                            : "grid size-7 place-items-center rounded-full border border-white/25 text-[12px] font-bold text-[#a8b0a2]"
                        }
                      >
                        {done ? "✓" : index + 1}
                      </span>
                      <span className={current ? "text-[12px] font-bold text-white" : "text-[12px] text-[#c2c4b4]"}>
                        {label}
                      </span>
                    </li>
                  );
                })}
              </ol>
            </div>

            <p className="text-[12px] leading-5 text-[#8fa596]">{panelFooter}</p>
          </div>
        </section>
      </div>
    </main>
  );
}
