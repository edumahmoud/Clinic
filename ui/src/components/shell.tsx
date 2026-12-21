"use client";

import {
  Activity,
  BadgeCheck,
  Bell,
  Building2,
  CalendarCheck,
  CalendarDays,
  CalendarPlus,
  PhoneCall,
  ChartNoAxesCombined,
  ChevronDown,
  ChevronsUpDown,
  ClipboardList,
  FileHeart,
  Hospital,
  LayoutDashboard,
  LifeBuoy,
  LogOut,
  Menu,
  Search,
  Settings,
  ShieldCheck,
  Sparkles,
  Stethoscope,
  UserRound,
  Users,
  UsersRound,
  Wallet,
  X,
} from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { useInbox } from "@/lib/centre";
import {
  CAPABILITY_LABEL,
  ROLE_LABEL,
  canScreen,
  isReadOnlyScreen,
  profileFor,
  visibleNav,
  type NavItem,
  type ScreenKey,
} from "@/lib/permissions";
import type { Capability, RoleId } from "@/lib/types";
import { branchName, useSession } from "@/components/session";
import { useCentreBranding } from "@/lib/centre";
import { centreMark, initials, setActiveCurrency } from "@/lib/format";
import { brandVariables } from "@/lib/palette";
import { Avatar, Modal, ToneBadge } from "@/components/ui";

const NAV_ICONS: Record<ScreenKey, React.ComponentType<{ size?: number; strokeWidth?: number; className?: string }>> = {
  dashboard: LayoutDashboard,
  book: CalendarPlus,
  calls: PhoneCall,
  desk: CalendarCheck,
  appointments: CalendarDays,
  patients: Users,
  records: FileHeart,
  doctors: Stethoscope,
  schedule: CalendarDays,
  services: Sparkles,
  finance: Wallet,
  reports: ChartNoAxesCombined,
  team: UsersRound,
  settings: Settings,
  notifications: Bell,
  account: UserRound,
};

const GROUPS: Record<string, { label: string; keys: ScreenKey[] }> = {
  daily: { label: "العمل اليومي", keys: ["dashboard", "desk", "appointments", "patients"] },
  clinic: { label: "العيادة", keys: ["records", "doctors", "schedule", "services"] },
  admin: { label: "الإدارة", keys: ["finance", "reports", "team", "settings"] },
  personal: { label: "الحساب", keys: ["notifications", "account"] },
};

const PLATFORM_NAV = [
  { href: "/platform", label: "لوحة المنصة", icon: LayoutDashboard, exact: true },
  { href: "/platform/providers", label: "المزوّدون", icon: Hospital, exact: false },
  { href: "/platform/activations", label: "طلبات الانضمام", icon: BadgeCheck, exact: false },
  { href: "/platform/audit", label: "سجل التدقيق", icon: ClipboardList, exact: false },
  { href: "/platform/settings", label: "إعدادات المنصة", icon: Settings, exact: false },
];

const ROLE_ORDER: RoleId[] = [
  "provider_supervisor",
  "doctor",
  "booking_employee",
  "accountant",
  "platform_admin",
  "patient",
];

function Brand({
  platform = false,
  name = null,
  logoUrl = null,
  subtitle = "",
}: {
  platform?: boolean;
  name?: string | null;
  logoUrl?: string | null;
  subtitle?: string;
}) {
  return (
    <Link href={platform ? "/platform" : "/app"} className="flex items-center gap-3 px-2">
      {logoUrl === null ? (
        <span className="grid size-11 shrink-0 place-items-center rounded-[14px] bg-white/10 text-[13.5px] font-bold text-white">
          {centreMark(name) || <Building2 size={17} />}
        </span>
      ) : (
        <img
          src={logoUrl}
          alt={name ?? ""}
          className="size-11 shrink-0 rounded-[14px] bg-white/10 object-contain"
          onError={(event) => {
            // A logo that will not load is not a broken image on the institution's own
            // mark: the letters stand in for it.
            event.currentTarget.style.display = "none";
            const fallback = event.currentTarget.nextElementSibling;

            if (fallback instanceof HTMLElement) fallback.style.display = "grid";
          }}
        />
      )}
      {logoUrl === null ? null : (
        <span className="hidden size-11 shrink-0 place-items-center rounded-[14px] bg-white/10 text-[13.5px] font-bold text-white">
          {centreMark(name)}
        </span>
      )}
      <span className="leading-tight">
        <span className="block text-[16.5px] font-bold tracking-[-0.01em] text-white">{name ?? ""}</span>
        <span className="block text-[11.5px] text-[#9dbcb5]">{subtitle}</span>
      </span>
    </Link>
  );
}

function RoleSwitcher({
  open,
  onClose,
  current,
  onPick,
}: {
  open: boolean;
  onClose: () => void;
  current: RoleId;
  onPick: (role: RoleId) => void;
}) {
  return (
    <Modal
      open={open}
      onClose={onClose}
      title="جرّب الواجهة بدور مختلف"
      subtitle="كل دور يرى الشاشات والأزرار التي تسمح بها صلاحياته فقط — تمامًا كما في الـ Back-end."
      width="max-w-[720px]"
    >
      <div className="grid gap-2.5 sm:grid-cols-2">
        {ROLE_ORDER.map((roleId) => {
          const profile = profileFor(roleId);
          const active = roleId === current;
          return (
            <button
              key={roleId}
              type="button"
              onClick={() => onPick(roleId)}
              className={`group rounded-2xl border p-3.5 text-start transition ${
                active
                  ? "border-[var(--brand)] bg-[var(--brand-soft)] ring-2 ring-[var(--brand)]/10"
                  : "border-[#e6ebe6] hover:border-[#c9d8d0] hover:bg-[#fafcf9]"
              }`}
            >
              <div className="flex items-start gap-3">
                <Avatar name={profile.title} color={profile.color} size={38} initials={initials(profile.title)} />
                <div className="min-w-0 flex-1">
                  <div className="flex items-center gap-2">
                    <p className="text-[14px] font-bold text-[#0b2321]">{profile.title}</p>
                    {active ? (
                      <span className="rounded-full bg-[var(--brand)] px-2 py-0.5 text-[10px] font-bold text-white">الحالي</span>
                    ) : null}
                  </div>
                  <p className="mt-0.5 line-clamp-2 text-[12px] leading-5 text-[#66736d]">{profile.description}</p>
                  <div className="mt-2 flex flex-wrap gap-1">
                    {profile.roles.includes("provider_supervisor") ? (
                      <span className="chip chip-mint">كل الصلاحيات</span>
                    ) : profile.capabilities.length > 0 ? (
                      profile.capabilities.slice(0, 3).map((cap: Capability) => (
                        <span key={cap} className="chip chip-gray">
                          {CAPABILITY_LABEL[cap]}
                        </span>
                      ))
                    ) : (
                      <span className="chip chip-gray">
                        {profile.platform ? "نطاق المنصة" : profile.patient ? "سجل المريض" : "لا صلاحيات"}
                      </span>
                    )}
                  </div>
                </div>
              </div>
            </button>
          );
        })}
      </div>
      <p className="mt-4 text-[11.5px] leading-5 text-[#8b9690]">
        ملاحظة: هذا التبديل بين عضوياتك الحقيقية في المركز. الصلاحيات تُشتق من العضوية التي تختارها، في
        قاعدة البيانات.
      </p>
    </Modal>
  );
}

function SearchPalette({
  open,
  onClose,
  onNavigate,
}: {
  open: boolean;
  onClose: () => void;
  onNavigate: (href: string) => void;
}) {
  const { profile } = useSession();
  const [query, setQuery] = useState("");
  const items = useMemo(() => {
    if (!profile) return [];
    const nav = visibleNav(profile).map((item) => ({
      id: item.href,
      title: item.label,
      group: "الصفحة",
      href: item.href,
    }));
    return nav;
  }, [profile]);

  const results = items.filter((item) => item.title.includes(query.trim()) || item.group.includes(query.trim()));

  useEffect(() => {
    if (!open) setQuery("");
  }, [open]);

  return (
    <Modal open={open} onClose={onClose} title="بحث سريع" width="max-w-[520px]">
      <div className="relative">
        <Search size={18} className="absolute right-3.5 top-3.5 text-[#8a968f]" />
        <input
          autoFocus
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          placeholder="ابحث عن صفحة أو قسم…"
          className="input search-input w-full pe-3 ps-3 pr-10 text-[14px]"
          style={{ backgroundPosition: "right 12px center", paddingRight: "12px", paddingLeft: "40px" }}
        />
      </div>
      <div className="mt-3 grid gap-1.5">
        {results.length === 0 ? (
          <p className="rounded-xl bg-[#fafbf9] px-4 py-6 text-center text-[13px] text-[#8b9690]">لا نتائج مطابقة.</p>
        ) : (
          results.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => {
                onNavigate(item.href);
                onClose();
              }}
              className="flex items-center justify-between rounded-xl px-3.5 py-2.5 text-start transition hover:bg-[var(--brand-soft)]"
            >
              <span className="flex items-center gap-3">
                <span className="grid size-8 place-items-center rounded-lg bg-[var(--brand-soft)] text-[var(--brand)]">
                  {item.href === "/app" ? <LayoutDashboard size={16} /> : <ArrowUpRightIcon />}
                </span>
                <span className="text-[13.5px] font-semibold text-[#2f3c37]">{item.title}</span>
              </span>
              <span className="text-[11px] text-[#9aa59f]">{item.group}</span>
            </button>
          ))
        )}
      </div>
    </Modal>
  );
}

function ArrowUpRightIcon() {
  return (
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
      <path d="M7 17 17 7M9 7h8v8" />
    </svg>
  );
}

export function Shell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const { profile, role, switchRole, logout, branchId, setBranch, memberships, providerName, providerId } = useSession();
  // The centre's own face, from its own record: what it is called, the colour it picked
  // and its logo. The deployment's name has no place inside a centre's workspace.
  const { branding } = useCentreBranding(providerId);
  const inbox = useInbox();
  const [mobileOpen, setMobileOpen] = useState(false);
  // Two shapes of the same panel, so the manager can pick the one he wants before either
  // ships: `?nav=b` draws the card, the default draws the flat list. Nothing else differs.
  const [variant, setVariant] = useState<"a" | "b">("a");
  useEffect(() => {
    const asked = new URLSearchParams(window.location.search).get("nav");
    if (asked === "b") setVariant("b");
  }, []);
  const card = variant === "b";
  // The branch the session is working in, by the name the API gave with the membership:
  // an id is not a name, and a screen that prints one has told nobody anything.
  const branchLabel =
    memberships.find((one) => one.branch_id === branchId)?.branch_name ??
    memberships.find((one) => one.branch_name !== null)?.branch_name ??
    "";
  const [roleOpen, setRoleOpen] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);
  const [notifOpen, setNotifOpen] = useState(false);


  const platform = pathname.startsWith("/platform");

  // The centre's one colour becomes the whole ramp: the sidebar, the buttons, the links,
  // the selected nav item, the focus ring and the tinted panels all read these variables,
  // so a colour changed in settings repaints the interface with no rebuild.
  useEffect(() => {
    const root = document.documentElement;

    for (const [name, value] of Object.entries(brandVariables(branding.colour))) {
      root.style.setProperty(name, value);
    }
  }, [branding.colour]);

  // The tab's own mark is the centre's: its initial on its colour, drawn as an SVG icon
  // the browser reads, so the icon follows the setting like everything else.
  useEffect(() => {
    if (platform) return;

    const initial = centreMark(branding.name) || "م";
    const colour = brandVariables(branding.colour)["--brand"];
    const on = brandVariables(branding.colour)["--brand-on"];
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="16" fill="${colour}"/><text x="32" y="44" font-family="system-ui, sans-serif" font-size="34" font-weight="700" text-anchor="middle" fill="${on}">${initial}</text></svg>`;
    const href = `data:image/svg+xml,${encodeURIComponent(svg)}`;

    let link = document.querySelector<HTMLLinkElement>("link[rel='icon']");

    if (link === null) {
      link = document.createElement("link");
      link.rel = "icon";
      document.head.appendChild(link);
    }

    link.type = "image/svg+xml";
    link.href = href;
  }, [branding.name, branding.colour, platform]);

  useEffect(() => {
    if (platform || branding.name === null) return;

    document.title = branding.name;
  }, [branding.name, platform]);

  // Every amount on every screen is said in the centre's own currency, read from its own
  // record. A centre that bills in riyals never reads a pound sign.
  useEffect(() => {
    setActiveCurrency(branding.currency ?? "");
  }, [branding.currency]);

  const nav = useMemo(() => (profile ? visibleNav(profile) : []), [profile]);
  const unread = inbox.unread;
  // The branches the session was handed: one per membership, deduplicated by id.
  const branches = useMemo(() => {
    const seen = new Map<string, string>();

    for (const membership of memberships) {
      if (membership.branch_id !== null && membership.branch_name !== null) seen.set(membership.branch_id, membership.branch_name);
    }

    return Array.from(seen, ([id, name]) => ({ id, name }));
  }, [memberships]);
  const currentBranch = branchName(branchId);

  useEffect(() => {
    setMobileOpen(false);
    setNotifOpen(false);
  }, [pathname]);

  if (!profile) {
    return (
      <div className="grid min-h-screen place-items-center bg-[#f5f7f3]">
        <div className="text-center">
          <div className="mx-auto mb-4 grid size-14 place-items-center rounded-2xl bg-[var(--brand)] text-white">
            <ShieldCheck size={24} />
          </div>
          <p className="text-[15px] font-bold text-[#0b2321]">يجب تسجيل الدخول أولًا</p>
          <Link href="/" className="btn btn-primary mt-4">
            العودة إلى تسجيل الدخول
          </Link>
        </div>
      </div>
    );
  }

  const isPlatformRole = profile.platform;
  const isPatientRole = profile.patient;

  const pickRole = (next: RoleId) => {
    switchRole(next);
    setRoleOpen(false);
    if (next === "platform_admin") router.push("/platform");
    else router.push("/app");
  };

  return (
    <div className="min-h-screen bg-[#f5f7f3]">
      {/* desktop sidebar */}
      <aside
        className={`sidebar-bg fixed inset-y-0 right-0 z-40 hidden w-[272px] flex-col overflow-y-auto px-4 py-5 lg:flex ${
          platform ? "accent-violet" : ""
        }`}
      >
        {card ? (
          <div className="rounded-3xl border border-white/10 bg-white/[.07] p-4">
            <Brand
              platform={isPlatformRole}
              name={isPlatformRole ? "المنصة" : branding.name}
              logoUrl={isPlatformRole ? null : branding.logoUrl}
              subtitle=""
            />
            <div className="mt-3 flex items-center gap-1.5 border-t border-white/10 pt-2.5 text-[11px] text-[#b9d2cb]">
              <Building2 size={12} className="shrink-0" />
              <span className="min-w-0 flex-1 truncate text-start">{branchLabel === "" ? "بلا فرع محدّد" : branchLabel}</span>
              <span className="size-1.5 shrink-0 rounded-full bg-[#8ee6d1]" title="المركز نشط" />
            </div>
          </div>
        ) : (
          <div className="px-1">
            <Brand
              platform={isPlatformRole}
              name={isPlatformRole ? "المنصة" : branding.name}
              logoUrl={isPlatformRole ? null : branding.logoUrl}
              subtitle=""
            />
            <div className="mt-3 flex items-center gap-1.5 px-1 text-[11px] text-[#a9c4bd]">
              <Building2 size={12} className="shrink-0" />
              <span className="min-w-0 flex-1 truncate text-start">{branchLabel === "" ? "بلا فرع محدّد" : branchLabel}</span>
              <span className="size-1.5 shrink-0 rounded-full bg-[#8ee6d1]" title="المركز نشط" />
            </div>
          </div>
        )}
        <div className={card ? "mt-3" : "mt-2"}>
          {isPlatformRole ? (
            <div className="rounded-2xl border border-white/10 bg-white/[.07] p-3.5">
              <div className="flex items-center gap-3">
                <span className="grid size-10 place-items-center rounded-xl bg-white/10 text-[#8ee6d1]">
                  <ShieldCheck size={20} />
                </span>
                <div className="min-w-0">
                  <p className="truncate text-[13.5px] font-bold text-white">سلطة المنصة</p>
                  <p className="mt-0.5 text-[11px] text-[#9dbcb5]">صلاحيات على مستوى المنصة</p>
                </div>
              </div>
              <div className="mt-3 flex items-center gap-1.5 text-[11px] text-[#9dbcb5]">
                <span className="size-1.5 rounded-full bg-[#7fe0c8]" />
                جلسة إدارية نشطة · {profile.name}
              </div>
            </div>
          ) : null}
        </div>

        <nav className="mt-5 flex-1">
          {isPlatformRole ? (
            <div className="space-y-1">
              {PLATFORM_NAV.map((item) => {
                const active = item.exact ? pathname === item.href : pathname.startsWith(item.href);
                const Icon = item.icon;
                return (
                  <Link
                    key={item.href}
                    href={item.href}
                    className={`flex items-center gap-3 rounded-xl px-3 py-2.5 text-[13.5px] font-semibold transition ${
                      active ? "bg-white/[.13] text-white shadow-[inset_0_1px_0_rgba(255,255,255,.12)]" : "text-[#a9c4bd] hover:bg-white/[.06] hover:text-white"
                    }`}
                  >
                    <span className={`grid size-8 place-items-center rounded-lg ${active ? "bg-[#8ee6d1]/15 text-[#8ee6d1]" : "bg-white/[.06] text-[#9dbcb5]"}`}>
                      <Icon size={17} strokeWidth={2} />
                    </span>
                    {item.label}
                  </Link>
                );
              })}
            </div>
          ) : (
            <div className="space-y-5">
              {Object.entries(GROUPS).map(([group, config]) => {
                const items = nav.filter((item: NavItem) => config.keys.includes(item.key));
                if (items.length === 0) return null;
                return (
                  <div key={group}>
                    <p className="mb-1.5 px-3 text-[10.5px] font-bold tracking-[.08em] text-[#7f9c94]">{config.label}</p>
                    <div className="space-y-0.5">
                      {items.map((item) => {
                        const Icon = NAV_ICONS[item.key];
                        const active =
                          item.key === "dashboard" ? pathname === "/app" : pathname.startsWith(item.href) && item.href !== "/app";
                        const readOnly = isReadOnlyScreen(profile, item.key);
                        return (
                          <Link
                            key={item.key}
                            href={item.href}
                            className={`group flex items-center gap-3 text-[13.5px] font-semibold transition ${
                              card
                                ? `mx-1 rounded-full px-3 py-2.5 ${active ? "bg-white/[.16] text-white" : "text-[#a9c4bd] hover:bg-white/[.07] hover:text-white"}`
                                : `rounded-lg border-s-2 px-3 py-2.5 ${active ? "border-[#8ee6d1] bg-white/[.10] text-white" : "border-transparent text-[#a9c4bd] hover:border-white/20 hover:bg-white/[.05] hover:text-white"}`
                            }`}
                          >
                            <span className={`grid size-8 place-items-center transition ${card ? "rounded-full" : "rounded-lg"} ${active ? "bg-[#8ee6d1]/20 text-[#8ee6d1]" : "bg-white/[.06] text-[#9dbcb5] group-hover:text-[#c8e4dc]"}`}>
                              <Icon size={17} strokeWidth={2} />
                            </span>
                            <span className="flex-1">{item.label}</span>
                            {item.key === "notifications" && unread > 0 ? (
                              <span className="grid size-5 place-items-center rounded-full bg-[#8ee6d1] text-[10.5px] font-bold text-[#062a26]">
                                {unread}
                              </span>
                            ) : null}
                            {readOnly ? <span className="size-1.5 rounded-full bg-[#c98a24]" title="قراءة فقط" /> : null}
                          </Link>
                        );
                      })}
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </nav>

        <div className="mt-4 border-t border-white/10 pt-4">
          <button
            type="button"
            onClick={() => setRoleOpen(true)}
            className="w-full rounded-2xl border border-white/10 bg-white/[.06] p-3 text-start transition hover:bg-white/[.1]"
          >
            <span className="flex items-center gap-3">
              <Avatar name={profile.name} color={profile.color} size={38} initials={profile.initials} className="avatar-ring" />
              <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-bold text-white">{profile.name}</span>
                <span className="mt-0.5 block text-[11px] text-[#9dbcb5]">{ROLE_LABEL[profile.id]}</span>
              </span>
              <ChevronsUpDown size={15} className="text-[#9dbcb5]" />
            </span>
            <span className="mt-2 block text-[10.5px] text-[#7f9c94]">تبديل العضوية</span>
          </button>
          <div className="mt-2 flex gap-2">
            <Link
              href={isPlatformRole ? "/platform/settings" : "/app/account"}
              className="flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-white/10 px-2 py-2 text-[11.5px] font-semibold text-[#a9c4bd] transition hover:bg-white/[.06] hover:text-white"
            >
              <UserRound size={14} /> حسابي
            </Link>
            <button
              type="button"
              onClick={() => {
                logout();
                router.push("/");
              }}
              className="flex flex-1 items-center justify-center gap-1.5 rounded-xl border border-white/10 px-2 py-2 text-[11.5px] font-semibold text-[#a9c4bd] transition hover:bg-white/[.06] hover:text-white"
            >
              <LogOut size={14} /> خروج
            </button>
          </div>
        </div>
      </aside>

      {/* mobile sidebar */}
      <div className={`fixed inset-0 z-50 lg:hidden ${mobileOpen ? "" : "pointer-events-none"}`}>
        <button
          type="button"
          aria-label="إغلاق القائمة"
          className={`absolute inset-0 bg-[#06201d]/45 backdrop-blur-[2px] transition ${mobileOpen ? "opacity-100" : "opacity-0"}`}
          onClick={() => setMobileOpen(false)}
        />
        <aside
          className={`sidebar-bg absolute inset-y-0 right-0 flex w-[280px] flex-col overflow-y-auto px-4 py-5 transition-transform duration-300 ${
            mobileOpen ? "translate-x-0" : "translate-x-full"
          }`}
        >
          <div className={`mb-5 flex items-center justify-between ${card ? "rounded-3xl border border-white/10 bg-white/[.07] p-3" : ""}`}>
            <Brand
              platform={isPlatformRole}
              name={isPlatformRole ? "المنصة" : branding.name}
              logoUrl={isPlatformRole ? null : branding.logoUrl}
              subtitle=""
            />
            <button
              type="button"
              onClick={() => setMobileOpen(false)}
              className="grid size-9 place-items-center rounded-full border border-white/15 text-white"
              aria-label="إغلاق"
            >
              <X size={18} />
            </button>
          </div>
          {isPlatformRole
            ? PLATFORM_NAV.map((item) => {
                const active = item.exact ? pathname === item.href : pathname.startsWith(item.href);
                const Icon = item.icon;
                return (
                  <Link key={item.href} href={item.href} className={`mb-1 flex items-center gap-3 rounded-xl px-3 py-3 text-[14px] font-semibold ${active ? "bg-white/[.13] text-white" : "text-[#a9c4bd]"}`}>
                    <Icon size={18} /> {item.label}
                  </Link>
                );
              })
            : nav.map((item) => {
                const Icon = NAV_ICONS[item.key];
                const active = item.key === "dashboard" ? pathname === "/app" : pathname.startsWith(item.href);
                return (
                  <Link key={item.key} href={item.href} className={`mb-1 flex items-center gap-3 px-3 py-3 text-[14px] font-semibold ${card ? "rounded-full" : "rounded-lg border-s-2"} ${active ? "bg-white/[.13] text-white" : "text-[#a9c4bd]"} ${card || active ? "" : "border-transparent"}`}>
                    <Icon size={18} /> {item.label}
                  </Link>
                );
              })}
          <div className="mt-auto pt-4">
            <button type="button" onClick={() => { setRoleOpen(true); setMobileOpen(false); }} className="btn btn-soft w-full">
              <ChevronsUpDown size={15} /> تبديل الدور
            </button>
            <button type="button" onClick={() => { logout(); router.push("/"); }} className="btn btn-ghost mt-2 w-full">
              <LogOut size={15} /> تسجيل الخروج
            </button>
          </div>
        </aside>
      </div>

      {/* main */}
      <div className="lg:pr-[272px]">
        <header className="sticky top-0 z-30 border-b border-[#e9eee9]/80 bg-[#f5f7f3]/85 backdrop-blur-xl">
          <div className="flex h-[68px] items-center gap-3 px-4 sm:px-6 lg:px-8">
            <Link href={isPlatformRole ? "/platform" : "/app"} className="flex items-center gap-2 lg:hidden">
              {branding.logoUrl === null ? (
                <span className="grid size-9 place-items-center rounded-xl bg-[var(--brand)] text-[12px] font-bold text-[var(--brand-on)]">
                  {centreMark(branding.name)}
                </span>
              ) : (
                <img src={branding.logoUrl} alt={branding.name ?? ""} className="size-9 rounded-xl bg-white object-contain" />
              )}
              <span className="text-[13px] font-bold text-[#0b2321]">{branding.name ?? ""}</span>
            </Link>
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="grid size-10 place-items-center rounded-xl border border-[#e6ebe6] bg-white text-[#0b2321] lg:hidden"
              aria-label="فتح القائمة"
            >
              <Menu size={19} />
            </button>
            <button
              type="button"
              onClick={() => setSearchOpen(true)}
              className="hidden h-10 min-w-0 flex-1 max-w-[300px] items-center gap-2.5 rounded-xl border border-[#e6ebe6] bg-white/80 px-3.5 text-[13px] text-[#8b9690] transition hover:border-[#d5ddd7] hover:bg-white sm:flex"
            >
              <Search size={16} />
              <span className="truncate">بحث سريع…</span>
              <span className="ms-auto rounded-md border border-[#e6ebe6] bg-[#fafbf9] px-1.5 py-0.5 text-[10px] text-[#8b9690]">⌘K</span>
            </button>
            <div className="flex flex-1 items-center justify-end gap-2 sm:gap-3">
              {!isPlatformRole && !isPatientRole && profile.capabilities.includes("operations") ? (
                <div className="hidden items-center gap-2 rounded-xl border border-[#e6ebe6] bg-white/80 px-2 py-1.5 md:flex">
                  <Building2 size={15} className="text-[var(--brand)]" />
                  <select
                    value={branchId}
                    onChange={(event) => setBranch(event.target.value)}
                    className="bg-transparent text-[12.5px] font-semibold text-[#2f3c37] outline-none"
                    aria-label="اختيار الفرع"
                  >
                    {branches.map((branch) => (
                      <option key={branch.id} value={branch.id}>
                        {branch.name}
                      </option>
                    ))}
                  </select>
                  <ChevronDown size={13} className="text-[#8b9690]" />
                </div>
              ) : null}
              <div className="hidden text-[12px] font-medium text-[#66736d] md:block">
                {new Intl.DateTimeFormat("ar-EG", { weekday: "long", day: "numeric", month: "long" }).format(new Date())}
              </div>
              <div className="relative">
                <button
                  type="button"
                  onClick={() => setNotifOpen((value) => !value)}
                  className="relative grid size-10 place-items-center rounded-xl border border-[#e6ebe6] bg-white/80 text-[#0b2321] transition hover:bg-white"
                  aria-label="الإشعارات"
                >
                  <Bell size={18} />
                  {unread > 0 ? (
                    <span className="absolute end-2 top-2 size-2 rounded-full bg-[#dd6a56] ring-2 ring-white" />
                  ) : null}
                </button>
                {notifOpen ? (
                  <div className="absolute end-0 top-12 z-40 w-[330px] rounded-2xl border border-[#e6ebe6] bg-white p-2 shadow-[0_30px_60px_-30px_rgba(11,35,33,.45)]">
                    <div className="flex items-center justify-between px-3 py-2">
                      <p className="text-[13px] font-bold text-[#0b2321]">الإشعارات</p>
                      <span className="text-[11px] text-[#8b9690]">{unread} غير مقروء</span>
                    </div>
                    <div className="max-h-[300px] space-y-1 overflow-y-auto">
                      {inbox.items.slice(0, 4).map((item) => (
                        <div key={item.id} className="rounded-xl p-2.5 transition hover:bg-[#f5f8f5]">
                          <div className="flex items-start gap-2.5">
                            <span className={`mt-1 size-2 shrink-0 rounded-full ${item.readAt === null ? "bg-[var(--brand)]" : "bg-[#dfe6e0]"}`} />
                            <div className="min-w-0">
                              <p className="text-[12.5px] font-bold text-[#26332e]">{item.eventType}</p>
                              <p className="mt-0.5 line-clamp-2 text-[11.5px] leading-4 text-[#77837d]">
                                {new Intl.DateTimeFormat("ar-EG", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit" }).format(new Date(item.createdAt.replace(" ", "T")))}
                              </p>
                            </div>
                          </div>
                        </div>
                      ))}
                      {inbox.items.length === 0 ? <p className="px-3 py-4 text-center text-[11.5px] text-[#8b9690]">لا إشعارات.</p> : null}
                    </div>
                    <Link href="/app/notifications" className="mt-1 block rounded-xl bg-[#f0f6f2] py-2 text-center text-[12px] font-bold text-[var(--brand)]">
                      عرض كل الإشعارات
                    </Link>
                  </div>
                ) : null}
              </div>
              <button type="button" onClick={() => setRoleOpen(true)} className="hidden items-center gap-2 rounded-xl border border-[#e6ebe6] bg-white/80 py-1.5 ps-1.5 pe-3 transition hover:bg-white sm:flex">
                <Avatar name={profile.name} color={profile.color} size={30} initials={profile.initials} />
                <span className="text-start leading-tight">
                  <span className="block text-[12px] font-bold text-[#0b2321]">{profile.name}</span>
                  <span className="block text-[10px] text-[#8b9690]">{ROLE_LABEL[profile.id]}</span>
                </span>
              </button>
            </div>
          </div>
        </header>

        {/* A wide chart or a long row must never push the whole shell sideways on a
            phone: the page keeps its own width and scrolls inside. */}
        <main className="mx-auto w-full max-w-[1420px] overflow-x-hidden px-4 pb-16 pt-6 sm:px-6 lg:px-8 lg:pt-8">{children}</main>
      </div>

      <RoleSwitcher open={roleOpen} onClose={() => setRoleOpen(false)} current={profile.id} onPick={pickRole} />
      <SearchPalette open={searchOpen} onClose={() => setSearchOpen(false)} onNavigate={(href) => router.push(href)} />
    </div>
  );
}
