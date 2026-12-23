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
import { useEffect, useMemo, useRef, useState } from "react";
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
import { navLabel } from "@/lib/nav";
import { notificationText } from "@/lib/labels";
import { centreMark, initials, setActiveCurrency } from "@/lib/format";
import { brandVariables } from "@/lib/palette";
import { sessionGate } from "@/lib/gate";
import { proxied } from "@/lib/url";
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
  specialties: Stethoscope,
  finance: Wallet,
  reports: ChartNoAxesCombined,
  team: UsersRound,
  settings: Settings,
  notifications: Bell,
  account: UserRound,
};

// The sidebar carries the work. Notifications and the account have their own doors in
// the header, on every screen, and repeating them here pushed the admin group below the
// fold on a laptop screen.
const GROUPS: Record<string, { label: string; keys: ScreenKey[] }> = {
  daily: { label: "العمل اليومي", keys: ["dashboard", "calls", "desk", "appointments", "patients"] },
  clinic: { label: "العيادة", keys: ["records", "doctors", "schedule", "services", "specialties"] },
  admin: { label: "الإدارة", keys: ["finance", "reports", "team", "settings"] },
};

const PLATFORM_NAV = [
  { href: "/platform", label: "لوحة المنصة", icon: LayoutDashboard, exact: true },
  { href: "/platform/providers", label: "المزوّدون", icon: Hospital, exact: false },
  { href: "/platform/activations", label: "طلبات الانضمام", icon: BadgeCheck, exact: false },
  { href: "/platform/audit", label: "سجل التدقيق", icon: ClipboardList, exact: false },
  { href: "/platform/settings", label: "إعدادات المنصة", icon: Settings, exact: false },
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
          src={proxied(logoUrl) ?? ""}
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
          {centreMark(name) || "م"}
        </span>
      )}
      <span className="leading-tight">
        <span className="block text-[16.5px] font-bold tracking-[-0.01em] text-white">{name ?? ""}</span>
        <span className="block text-[11.5px] text-[#9dbcb5]">{subtitle}</span>
      </span>
    </Link>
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
      title: navLabel(item, profile),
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
  const {
    profile,
    logout,
    branchId,
    setBranch,
    memberships,
    providerName,
    providerId,
    account,
    branding,
    mounted,
    signedIn,
  } = useSession();
  const inbox = useInbox();
  const [mobileOpen, setMobileOpen] = useState(false);
  // The branch the session is working in, by the name the API gave with the membership:
  // an id is not a name, and a screen that prints one has told nobody anything.
  const branchLabel =
    memberships.find((one) => one.branch_id === branchId)?.branch_name ??
    memberships.find((one) => one.branch_name !== null)?.branch_name ??
    "";
  const [searchOpen, setSearchOpen] = useState(false);
  const [notifOpen, setNotifOpen] = useState(false);
  const [accountOpen, setAccountOpen] = useState(false);
  // The two menus and the elements they hang from, so a click anywhere else closes them.
  const accountMenu = useRef<HTMLDivElement | null>(null);
  const notifMenu = useRef<HTMLDivElement | null>(null);


  const platform = pathname.startsWith("/platform");

  // The centre's one colour becomes the whole ramp: the sidebar, the buttons, the links,
  // the selected nav item, the focus ring and the tinted panels all read these variables,
  // so a colour changed in settings repaints the interface with no rebuild.
  useEffect(() => {
    const root = document.documentElement;

    // Both colours the centre chose: the one it is known by and its own second colour.
    for (const [name, value] of Object.entries(brandVariables(branding.colour, branding.secondary))) {
      root.style.setProperty(name, value);
    }
  }, [branding.colour, branding.secondary]);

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
    setAccountOpen(false);
  }, [pathname]);

  // A menu closes when the person looks away from it: a click or a tap anywhere else, or
  // Escape. A menu that stays open until its own button is pressed again sits on top of
  // the page underneath it.
  useEffect(() => {
    if (!accountOpen && !notifOpen) return;

    const away = (event: MouseEvent | TouchEvent): void => {
      const target = event.target as Node | null;

      if (target === null) return;
      if (accountOpen && accountMenu.current?.contains(target) === true) return;
      if (notifOpen && notifMenu.current?.contains(target) === true) return;

      setAccountOpen(false);
      setNotifOpen(false);
    };

    const escape = (event: KeyboardEvent): void => {
      if (event.key !== "Escape") return;

      setAccountOpen(false);
      setNotifOpen(false);
    };

    document.addEventListener("mousedown", away);
    document.addEventListener("touchstart", away);
    document.addEventListener("keydown", escape);

    return () => {
      document.removeEventListener("mousedown", away);
      document.removeEventListener("touchstart", away);
      document.removeEventListener("keydown", escape);
    };
  }, [accountOpen, notifOpen]);

  // Waiting is not signed out: while the session is still answering, the shell holds a
  // quiet placeholder. Only an answer of "no session" draws the door.
  const gate = sessionGate({ mounted, signedIn, hasProfile: profile !== null });

  if (gate === "waiting") {
    return (
      <div className="grid min-h-screen place-items-center bg-[#f5f7f3]" aria-busy="true">
        <div className="flex items-center gap-2 text-[13px] font-semibold text-[#8b9690]">
          <span className="size-2 animate-pulse rounded-full bg-[var(--brand)]" />
          جارٍ التحميل…
        </div>
      </div>
    );
  }

  if (gate === "signed-out" || !profile) {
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



  return (
    <div className="min-h-screen bg-[#f5f7f3]">
      {/* desktop sidebar */}
      <aside
        className={`sidebar-bg hide-scrollbar fixed inset-y-0 right-0 z-40 hidden w-[272px] flex-col overflow-y-auto px-4 py-5 lg:flex ${
          platform ? "accent-violet" : ""
        }`}
      >
        {isPlatformRole ? null : (
          // The centre says who it is at the top of the sidebar: its mark, its name and
          // the line it wrote about itself, centred as one block. The header is a toolbar
          // and carries none of it.
          <div className="mb-3 flex shrink-0 flex-col items-center gap-1.5 border-b border-white/10 pb-3 text-center">
            {branding.logoUrl === null ? (
              <span className="grid size-11 place-items-center rounded-2xl bg-white/[.12] text-[15px] font-bold text-white">
                {centreMark(branding.name) || "م"}
              </span>
            ) : (
              <img
                src={branding.logoUrl ?? ""}
                alt={branding.name ?? ""}
                className="size-11 rounded-2xl bg-white object-contain p-1"
              />
            )}
            {branding.name === null ? null : (
              <p className="max-w-[22ch] text-[13.5px] font-bold leading-5 text-white">{branding.name}</p>
            )}
            {branding.slogan === null ? null : (
              <p className="max-w-[24ch] text-[10px] leading-4 text-[#9dbcb5]">{branding.slogan}</p>
            )}
          </div>
        )}

        <nav className="hide-scrollbar mt-1 min-h-0 flex-1 overflow-y-auto">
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
                    {navLabel(item, profile)}
                  </Link>
                );
              })}
            </div>
          ) : (
            <div className="space-y-3.5">
              {Object.entries(GROUPS).map(([group, config]) => {
                const items = nav.filter((item: NavItem) => config.keys.includes(item.key));
                if (items.length === 0) return null;
                return (
                  <div key={group}>
                    <p className="mb-1 px-3 text-[9.5px] font-semibold tracking-[.06em] text-[#7f9c94]/80">{config.label}</p>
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
                            className={`group flex items-center gap-3 rounded-lg px-3 py-2 text-[13px] font-semibold transition ${
                              active ? "bg-white/[.14] text-white" : "text-[#a9c4bd] hover:bg-white/[.05] hover:text-white"
                            }`}
                          >
                            <span className={`grid size-7 place-items-center rounded-lg transition ${active ? "bg-white/[.14] text-white" : "bg-white/[.06] text-[#9dbcb5] group-hover:text-[#c8e4dc]"}`}>
                              <Icon size={17} strokeWidth={2} />
                            </span>
                            <span className="flex-1">{navLabel(item, profile)}</span>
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

              {/* The platform console is the account's, and an account that runs a centre
                  as well as the platform had no door to it: the sidebar only ever listed
                  the centre's screens, so the console was reachable only by typing its
                  address. */}
              {account.platform && !isPlatformRole ? (
                <div>
                  <p className="mb-1 px-3 text-[9.5px] font-semibold tracking-[.06em] text-[#7f9c94]/80">المنصة</p>
                  <Link
                    href="/platform"
                    className={`group flex items-center gap-3 rounded-lg px-3 py-2 text-[13px] font-semibold transition ${
                      platform ? "bg-white/[.14] text-white" : "text-[#a9c4bd] hover:bg-white/[.05] hover:text-white"
                    }`}
                  >
                    <span className={`grid size-7 place-items-center rounded-lg transition ${platform ? "bg-white/[.14] text-white" : "bg-white/[.06] text-[#9dbcb5] group-hover:text-[#c8e4dc]"}`}>
                      <LayoutDashboard size={17} strokeWidth={2} />
                    </span>
                    <span className="flex-1">لوحة المنصة</span>
                  </Link>
                </div>
              ) : null}
            </div>
          )}
        </nav>

        <div className="mt-3 shrink-0 border-t border-white/10 pt-3">
          {/* Who is signed in, and the door to their own account. There is no preview of
              another role: the account holds the roles it holds. */}
          <Link
            href={isPlatformRole ? "/platform/settings" : "/app/account"}
            className="block w-full rounded-2xl border border-white/10 bg-white/[.06] p-3 text-start transition hover:bg-white/[.1]"
          >
            <span className="flex items-center gap-3">
              <Avatar
                name={profile.name}
                color={profile.color}
                size={38}
                initials={profile.initials}
                photoUrl={account.photoUrl}
                className="avatar-ring"
              />
              <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-bold text-white">{profile.name}</span>
                <span className="mt-0.5 block text-[11px] text-[#9dbcb5]">{ROLE_LABEL[profile.id]}</span>
              </span>
            </span>
          </Link>
          <div className="mt-2 flex gap-2">
            {/* The centre's second colour, on the two doors at the foot of the sidebar: the
                pair read as the block's actions rather than as two more nav items. */}
            <Link
              href={isPlatformRole ? "/platform/settings" : "/app/account"}
              className="flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-[var(--secondary)] px-2 py-2 text-[11.5px] font-bold text-[var(--secondary-on)] transition hover:brightness-110"
            >
              <UserRound size={14} /> حسابي
            </Link>
            <button
              type="button"
              onClick={() => {
                logout();
                router.push("/");
              }}
              className="flex flex-1 items-center justify-center gap-1.5 rounded-xl bg-[var(--secondary)] px-2 py-2 text-[11.5px] font-bold text-[var(--secondary-on)] transition hover:brightness-110"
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
          className={`sidebar-bg hide-scrollbar absolute inset-y-0 right-0 flex w-[280px] flex-col overflow-y-auto px-4 py-5 transition-transform duration-300 ${
            mobileOpen ? "translate-x-0" : "translate-x-full"
          }`}
        >
          <div className="mb-3 flex justify-start">
            <button
              type="button"
              onClick={() => setMobileOpen(false)}
              className="grid size-9 place-items-center rounded-full border border-white/15 text-white"
              aria-label="إغلاق"
            >
              <X size={18} />
            </button>
          </div>

          {isPlatformRole ? null : (
            // The same block the desktop sidebar opens with, so the centre is named the
            // same way on a phone.
            <div className="mb-4 flex flex-col items-center gap-2 border-b border-white/10 pb-4 text-center">
              {branding.logoUrl === null ? (
                <span className="grid size-12 place-items-center rounded-2xl bg-white/[.12] text-[15px] font-bold text-white">
                  {centreMark(branding.name) || "م"}
                </span>
              ) : (
                <img
                  src={branding.logoUrl ?? ""}
                  alt={branding.name ?? ""}
                  className="size-12 rounded-2xl bg-white object-contain p-1"
                />
              )}
              {branding.slogan === null ? null : (
                <p className="max-w-[22ch] text-[10.5px] leading-4 text-[#9dbcb5]">{branding.slogan}</p>
              )}
            </div>
          )}
          {isPlatformRole
            ? PLATFORM_NAV.map((item) => {
                const active = item.exact ? pathname === item.href : pathname.startsWith(item.href);
                const Icon = item.icon;
                return (
                  <Link key={item.href} href={item.href} className={`mb-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-[14px] font-semibold ${active ? "bg-white/[.14] text-white" : "text-[#a9c4bd]"}`}>
                    <Icon size={18} /> {navLabel(item, profile)}
                  </Link>
                );
              })
            : Object.entries(GROUPS).map(([group, config]) => {
                const items = nav.filter((item: NavItem) => config.keys.includes(item.key));

                if (items.length === 0) return null;

                return (
                  <div key={group} className="mb-3">
                    <p className="mb-1 px-3 text-[10px] font-semibold tracking-[.06em] text-[#7f9c94]/80">{config.label}</p>
                    {items.map((item) => {
                      const Icon = NAV_ICONS[item.key];
                      const active = item.key === "dashboard" ? pathname === "/app" : pathname.startsWith(item.href);

                      return (
                        <Link
                          key={item.key}
                          href={item.href}
                          className={`mb-1 flex items-center gap-3 rounded-lg px-3 py-2.5 text-[14px] font-semibold ${
                            active ? "bg-white/[.14] text-white" : "text-[#a9c4bd]"
                          }`}
                        >
                          <Icon size={18} /> {navLabel(item, profile)}
                        </Link>
                      );
                    })}
                  </div>
                );
              })}
          <div className="mt-auto pt-4">
            <button type="button" onClick={() => { logout(); router.push("/"); }} className="btn btn-ghost mt-2 w-full">
              <LogOut size={15} /> تسجيل الخروج
            </button>
          </div>
        </aside>
      </div>

      {/* main */}
      <div className="lg:pr-[272px]">
        {/* One row, no boxes: the centre, the branch it is working in, the search, the bell
            and the account. Each element is separated by space alone; the only line is the
            rule under the row. */}
        <header className="sticky top-0 z-30 border-b border-[#e6ebe6]/80 bg-[#f5f7f3]/80 backdrop-blur-md">
          {/* The row is three groups: what the centre is working on at the start, the search
              with a width of its own, and the bell and the account together at the end. The
              free space sits between them, so neither the search nor the account floats. */}
          <div className="flex h-[56px] items-center gap-3 px-3 sm:px-5 lg:px-8">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="grid size-9 shrink-0 place-items-center rounded-lg text-[#0b2321] hover:bg-[#eef2ee] lg:hidden"
              aria-label="فتح القائمة"
            >
              <Menu size={19} />
            </button>

            {/* The centre's name and mark are not here: they head the sidebar. The header
                keeps only what it is for - the branch, the search, the bell and the
                account. */}
            {isPlatformRole ? (
              <Link href="/platform" className="flex min-w-0 shrink items-center gap-2">
                <span className="grid size-7 shrink-0 place-items-center rounded-lg bg-[var(--brand)] text-[11px] font-bold text-[var(--brand-on)]">
                  <ShieldCheck size={14} />
                </span>
                <span className="truncate text-[13px] font-bold text-[#0b2321]">إدارة المنصة</span>
              </Link>
            ) : null}

            {!isPlatformRole && !isPatientRole && profile.capabilities.includes("operations") && branches.length > 0 ? (
              <div className="hidden shrink-0 items-center gap-1 md:flex">
                <span className="text-[#c3cdc7]">/</span>
                <select
                  value={branchId}
                  onChange={(event) => setBranch(event.target.value)}
                  className="cursor-pointer appearance-none bg-transparent px-1 text-[12.5px] font-semibold text-[#5c6a64] outline-none hover:text-[#0b2321]"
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

            {/* A width of its own, not the whole middle: the magnifier and the words sit
                together at the leading edge, and the shortcut at the far one. */}
            <button
              type="button"
              onClick={() => setSearchOpen(true)}
              className="hidden h-9 w-full max-w-[360px] min-w-0 items-center gap-2 rounded-full border border-[#e2e8e2] bg-white/70 px-3.5 text-[12.5px] text-[#8b9690] transition hover:border-[#cfd9d2] hover:bg-white sm:flex"
            >
              <Search size={15} className="shrink-0" />
              <span className="truncate">بحث سريع…</span>
              <span className="ms-auto hidden rounded-md bg-[#f2f5f2] px-1.5 py-0.5 text-[10px] text-[#9aa59f] md:inline">⌘K</span>
            </button>

            {/* The free space is one gap, in the middle, where nothing is drawn. */}
            <span className="flex-1" />

            <div className="flex shrink-0 items-center gap-2">
            <div className="relative" ref={notifMenu}>
                <button
                  type="button"
                  onClick={() => setNotifOpen((value) => !value)}
                  className="relative grid size-9 place-items-center rounded-lg text-[#0b2321] hover:bg-[#eef2ee]"
                  aria-label="الإشعارات"
                >
                  <Bell size={18} />
                  {unread > 0 ? (
                    <span className="absolute -end-0.5 -top-0.5 grid min-w-[16px] place-items-center rounded-full bg-[#dd6a56] px-1 text-[9.5px] font-bold leading-[16px] text-white">
                      {unread > 9 ? "9+" : unread}
                    </span>
                  ) : null}
                </button>
                {notifOpen ? (
                  <div className="absolute end-0 top-11 z-40 w-[330px] rounded-2xl border border-[#e6ebe6] bg-white p-2 shadow-[0_30px_60px_-30px_rgba(11,35,33,.45)]">
                    <div className="flex items-center justify-between px-3 py-2">
                      <p className="text-[13px] font-bold text-[#0b2321]">الإشعارات</p>
                      <span className="text-[11px] text-[#8b9690]">{unread} غير مقروء</span>
                    </div>
                    <div className="max-h-[300px] space-y-1 overflow-y-auto">
                      {inbox.items.slice(0, 4).map((item) => {
                        const words = notificationText(item.eventType, item.payload);

                        return (
                          <div key={item.id} className="rounded-xl p-2.5 transition hover:bg-[#f5f8f5]">
                            <div className="flex items-start gap-2.5">
                              <span className={`mt-1 size-2 shrink-0 rounded-full ${item.readAt === null ? "bg-[var(--brand)]" : "bg-[#dfe6e0]"}`} />
                              <div className="min-w-0">
                                <p className="text-[12.5px] font-bold text-[#26332e]">{words.title}</p>
                                <p className="mt-0.5 line-clamp-2 text-[11.5px] leading-4 text-[#77837d]">{words.body}</p>
                                <p className="mt-1 text-[10.5px] text-[#9aa59f]">
                                  {new Intl.DateTimeFormat("ar-EG", { day: "numeric", month: "short", hour: "numeric", minute: "2-digit" }).format(new Date(item.createdAt.replace(" ", "T")))}
                                </p>
                              </div>
                            </div>
                          </div>
                        );
                      })}
                      {inbox.items.length === 0 ? <p className="px-3 py-4 text-center text-[11.5px] text-[#8b9690]">لا إشعارات.</p> : null}
                    </div>
                    <Link href="/app/notifications" className="mt-1 block rounded-xl bg-[#f0f6f2] py-2 text-center text-[12px] font-bold text-[var(--brand)]">
                      عرض كل الإشعارات
                    </Link>
                  </div>
                ) : null}
              </div>

              <div className="relative" ref={accountMenu}>
                <button
                  type="button"
                  onClick={() => setAccountOpen((value) => !value)}
                  className="flex items-center gap-2 rounded-lg px-1 py-1 hover:bg-[#eef2ee]"
                  aria-label="الحساب"
                >
                  <Avatar name={profile.name} color={profile.color} size={28} initials={profile.initials} photoUrl={account.photoUrl} />
                  <span className="hidden text-start leading-tight sm:block">
                    <span className="block max-w-[140px] truncate text-[12px] font-bold text-[#0b2321]">{profile.name}</span>
                    <span className="block text-[10px] text-[#8b9690]">{ROLE_LABEL[profile.id]}</span>
                  </span>
                  <ChevronDown size={13} className="hidden text-[#8b9690] sm:block" />
                </button>
                {accountOpen ? (
                  <div className="absolute end-0 top-11 z-40 w-[210px] overflow-hidden rounded-2xl border border-[#e6ebe6] bg-white p-1.5 shadow-[0_30px_60px_-30px_rgba(11,35,33,.45)]">
                    <Link
                      href="/app/account"
                      onClick={() => setAccountOpen(false)}
                      className="flex items-center gap-2 rounded-xl px-3 py-2 text-[12.5px] font-semibold text-[#26332e] hover:bg-[#f3f7f3]"
                    >
                      <UserRound size={15} />
                      حسابي
                    </Link>
                    <button
                      type="button"
                      onClick={() => { setAccountOpen(false); logout(); router.push("/"); }}
                      className="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-[12.5px] font-semibold text-[#a3432c] hover:bg-[#fdf1ee]"
                    >
                      <LogOut size={15} />
                      تسجيل الخروج
                    </button>
                  </div>
                ) : null}
              </div>
            </div>
          </div>
        </header>

        {/* A wide chart or a long row must never push the whole shell sideways on a
            phone: the page keeps its own width and scrolls inside. */}
        {/* `overflow-x-hidden` would make this element a scroll container of its own, and
            the page's scrollbar would then sit at the edge of the content column - a bar
            floating in the middle of the screen. `clip` cuts the same overflow without
            creating one, so the page scrolls and the bar stays at the window's edge. */}
        <main className="mx-auto w-full max-w-[1420px] overflow-x-clip px-4 pb-16 pt-6 sm:px-6 lg:px-8 lg:pt-8">
          {/* A number that has not answered is a fact about the account, and it stays on
              the screen until it does. */}
          {!isPlatformRole && !account.phoneVerified ? (
            <div className="mb-4 flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl border border-[#f2e3c8] bg-[#fdf8ee] px-3 py-2 text-[12px] text-[#8a6a1f]">
              <span className="font-bold">رقم موبايلك غير مؤكد.</span>
              <span>{account.phone === null ? "أضفه لتستعيد حسابك وتصلك رموز الدخول." : "أكّده لتستعيد حسابك وتصلك رموز الدخول عليه."}</span>
              <Link href="/verify-phone" className="font-bold text-[var(--brand)] underline">
                أكّد الرقم
              </Link>
            </div>
          ) : null}
          {children}
        </main>
      </div>

      <SearchPalette open={searchOpen} onClose={() => setSearchOpen(false)} onNavigate={(href) => router.push(href)} />
    </div>
  );
}
