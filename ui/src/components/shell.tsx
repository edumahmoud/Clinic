"use client";

import { Archive, BadgeCheck, History, Bell, CalendarCheck, CalendarDays, CalendarPlus, ChartNoAxesCombined, ChevronDown, ClipboardList, FileHeart, Hourglass, Hospital, LayoutDashboard, LogOut, MapPin, Megaphone, Menu, PhoneCall, Search, Settings, ShieldCheck, Sparkles, Stethoscope, UserRound, Users, UsersRound, Wallet, X } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useMemo, useRef, useState } from "react";
import { useCatalogue, useInbox } from "@/lib/centre";
import { ROLE_LABEL, isReadOnlyScreen, visibleNav, type NavItem, type ScreenKey } from "@/lib/permissions";
import { useSession } from "@/components/session";
import { navLabel } from "@/lib/nav";
import { notificationText } from "@/lib/labels";
import { centreMark, setActiveCurrency } from "@/lib/format";
import { brandVariables } from "@/lib/palette";
import { sessionGate } from "@/lib/gate";
import { Avatar, Modal } from "@/components/ui";
import { activeHref } from "@/lib/nav-active.js";

const NAV_ICONS: Record<ScreenKey, React.ComponentType<{ size?: number; strokeWidth?: number; className?: string }>> = {
  dashboard: LayoutDashboard,
  book: CalendarPlus,
  calls: PhoneCall,
  desk: CalendarCheck,
  appointments: CalendarDays,
  waiting: Hourglass,
  archive: Archive,
  patients: Users,
  records: FileHeart,
  doctors: Stethoscope,
  schedule: CalendarDays,
  services: Sparkles,
  specialties: Stethoscope,
  branches: MapPin,
  finance: Wallet,
  reports: ChartNoAxesCombined,
  audit: History,
  team: UsersRound,
  messages: Megaphone,
  settings: Settings,
  notifications: Bell,
  account: UserRound,
};

/**
 * Four areas, and everything that belongs together sits in one of them.
 *
 * The order inside an area is the order of the day: the desk opens the home screen,
 * then works the queue, the list and the phone. Notifications and the account are not
 * here at all - they have a permanent place in the header, and repeating them pushed
 * the admin area off a laptop screen.
 */
/**
 * Four areas, and everything that belongs together sits in one of them.
 *
 * The order inside an area is the order of the day: the desk opens the home screen,
 * then works the queue, the list, the phone. Notifications and the account are not
 * here at all - they have a permanent place in the header, and repeating them pushed
 * the admin area off a laptop screen.
 *
 * This list is the sidebar. The rules about who may open what live in `lib/nav.js`, and
 * a key missing from here is a screen nobody can reach: `branches` shipped a route, a
 * permission and a nav entry in #47, and still had no way in, because this list never
 * learned about it. Keep the two in step.
 */
const GROUPS: { label: string; keys: ScreenKey[] }[] = [
  { label: "يوم العمل", keys: ["dashboard", "desk"] },
  // Taking a booking, making the calls those bookings still owe, and reading the diary
  // they produced are one job with three screens, so they are one section: a person who
  // books a visit needs the queue that calls it and the day it lands in.
  { label: "الحجز والمواعيد", keys: ["book", "calls", "appointments", "waiting"] },
  { label: "المرضى والسجلات", keys: ["patients", "records"] },
  { label: "العيادة", keys: ["doctors", "schedule", "services", "specialties", "branches"] },
  { label: "الإدارة", keys: ["finance", "reports", "audit", "team", "messages", "settings"] },
];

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

    return visibleNav(profile).map((item) => ({
      id: item.href,
      title: navLabel(item, profile),
      href: item.href,
    }));
  }, [profile]);

  const results = items.filter((item) => item.title.includes(query.trim()));

  // Closing clears the question, so the next open starts empty without an effect that
  // writes state on every render.
  const close = (): void => {
    setQuery("");
    onClose();
  };

  return (
    <Modal open={open} onClose={close} title="بحث سريع" width="max-w-[480px]">
      <div className="relative mb-2">
        <Search size={15} className="pointer-events-none absolute end-3 top-1/2 -translate-y-1/2 text-[var(--muted-light)]" />
        <input
          autoFocus
          value={query}
          onChange={(event) => setQuery(event.target.value)}
          placeholder="ابحث عن صفحة…"
          className="input pe-9 text-[14px]"
        />
      </div>
      <div className="grid gap-0.5">
        {results.length === 0 ? (
          <p className="px-2 py-6 text-center text-[12px] text-[var(--muted)]">لا نتائج مطابقة.</p>
        ) : (
          results.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => {
                onNavigate(item.href);
                close();
              }}
              className="flex items-center justify-between rounded-[6px] px-2 py-2 text-start hover:bg-[var(--brand-soft)]"
            >
              <span className="text-[14px] font-semibold text-[var(--ink)]">{item.title}</span>
            </button>
          ))
        )}
      </div>
    </Modal>
  );
}

/**
 * Two faces of the same rail. Both carry the same structure, rows and rules; only the
 * surface and the ink change, so the choice is about the shell reading as one piece with
 * the page or as a separate panel, never about a different navigation.
 */
type RailTone = {
  aside: string;
  head: string;
  headName: string;
  headBranch: string;
  headSelect: string;
  logo: string;
  sectionRule: string;
  sectionLabel: string;
  row: string;
  rowActive: string;
  badge: string;
  foot: string;
  footName: string;
  footRole: string;
  footIcon: string;
  close: string;
};

const TONES: Record<"rail" | "paper", RailTone> = {
  rail: {
    aside: "sidebar-bg",
    head: "border-white/10",
    headName: "text-white",
    headBranch: "text-[#8fada6]",
    headSelect: "border-white/20 text-white",
    logo: "bg-white/10 text-white",
    sectionRule: "bg-white/[.14]",
    sectionLabel: "text-[#c6d6d1]",
    row: "font-normal text-[#9db3ac] hover:bg-white/[.05] hover:text-white",
    rowActive: "bg-white/[.07] font-semibold text-white",
    badge: "bg-white/15 text-white",
    foot: "border-white/10",
    footName: "text-white",
    footRole: "text-[#8fada6]",
    footIcon: "text-[#9db3ac] hover:bg-white/10 hover:text-white",
    close: "border-white/15 text-white",
  },
  // The rail wears the centre's own colour, not a paper grey: the header and the sidebar
  // are the two places a person sees the clinic they work for. Every word on them is
  // `--brand-on`, the colour the ramp proved readable on that base (white on a dark
  // colour, ink on a pale one), and the hierarchy is weight and size rather than opacity:
  // a faded word on a coloured rail is a word that fails 4.5:1.
  paper: {
    aside: "border-e border-[var(--rail-line)] bg-[var(--rail)]",
    head: "border-[var(--rail-line)]",
    headName: "text-[var(--rail-on)]",
    headBranch: "text-[var(--rail-on)]",
    headSelect: "border-[var(--rail-line)] text-[var(--rail-on)]",
    logo: "bg-[var(--brand-soft)] text-[var(--brand)]",
    sectionRule: "bg-[var(--rail-line)]",
    sectionLabel: "text-[var(--rail-on)]",
    row: "font-normal text-[var(--rail-on)] hover:bg-[var(--brand-soft)] hover:text-[var(--rail-on)]",
    // The selected row is where the second colour earns its place: a fill behind the row
    // and a bar in the shade of it that can be read, never a coloured surface.
    // The current page is marked in the centre's own colour: the row is a tenth of it
    // over the rail's paper and the bar is the colour itself. The second colour is a
    // cool wash that has no place inside a warm surface - it was a cold stripe in a warm
    // room - so the rail no longer borrows it for anything.
    rowActive: "font-semibold text-[var(--rail-on)]",
    badge: "bg-[var(--brand-soft)] text-[var(--brand)]",
    foot: "border-[var(--rail-line)]",
    footName: "text-[var(--rail-on)]",
    footRole: "text-[var(--rail-on)]",
    footIcon: "text-[var(--rail-on)] hover:bg-[var(--brand-soft)] hover:text-[var(--rail-on)]",
    close: "border-[var(--rail-line)] text-[var(--rail-on)]",
  },
};

/** One line of the sidebar: an icon and a word, nothing wrapped around them. */
function NavRow({
  href,
  label,
  Icon,
  active,
  badge,
  readOnly,
  onClick,
  tone,
}: {
  href: string;
  label: string;
  Icon: React.ComponentType<{ size?: number; strokeWidth?: number }>;
  active: boolean;
  badge?: number;
  readOnly?: boolean;
  onClick?: () => void;
  tone: RailTone;
}) {
  return (
    <Link
      href={href}
      onClick={onClick}
      aria-current={active ? "page" : undefined}
      className={`relative isolate flex h-[32px] items-center gap-2.5 rounded-[8px] px-2.5 text-[12.5px] transition-colors ${
        active ? tone.rowActive : tone.row
      }`}
    >
      {/* The selected row is one shape on every screen: the same fill and the same bar at
          the row's own edge, drawn inside the row so the words never shift when it is
          chosen. Two screens that mark the current page differently read as two products. */}
      {active ? (
        <>
          <span
            aria-hidden
            className="absolute inset-0 -z-10 rounded-[8px]"
            style={{ backgroundColor: "color-mix(in srgb, var(--brand) 10%, transparent)" }}
          />
          <span aria-hidden className="absolute inset-y-1.5 start-0 w-[3px] rounded-full bg-[var(--brand)]" />
        </>
      ) : null}
      <Icon size={16} strokeWidth={1.8} />
      <span className="min-w-0 flex-1 truncate">{label}</span>
      {typeof badge === "number" && badge > 0 ? (
        <span className={`rounded-[4px] px-1 text-[12px] font-semibold leading-5 ${tone.badge}`}>{badge}</span>
      ) : null}
    </Link>
  );
}

export function Shell({ children }: { children: React.ReactNode }) {
  const pathname = usePathname();
  const router = useRouter();
  const { profile, logout, branchId, setBranch, memberships, account, branding, mounted, signedIn, providerId, error: sessionError, pending, answered, reloadAccount } = useSession();
  const inbox = useInbox();
  const [mobileOpen, setMobileOpen] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);
  const [notifOpen, setNotifOpen] = useState(false);
  const [accountOpen, setAccountOpen] = useState(false);
  const [waited, setWaited] = useState(false);
  // B is the shipped face of the rail: the shell and the content are one surface. A, the
  // dark rail, is still reachable at ?nav=rail so the two can be held side by side.
  const [railTone, setRailTone] = useState<"rail" | "paper">("paper");
  const accountMenu = useRef<HTMLDivElement | null>(null);
  const notifMenu = useRef<HTMLDivElement | null>(null);

  // The centre's one colour becomes the whole ramp: the sidebar, the buttons, the links,
  // the selected nav item, the focus ring and the tinted panels all read these variables,
  // so a colour changed in settings repaints the interface with no rebuild.
  useEffect(() => {
    const root = document.documentElement;

    // Both of the centre's colours are passed in: the header wears the first and the rail
    // wears the second, and everything either of them needs - the readable text on them,
    // the shade of a selected row, the line under the header - is derived from them here.
    for (const [name, value] of Object.entries(brandVariables(branding.colour, branding.secondary))) {
      root.style.setProperty(name, value);
    }
  }, [branding.colour]);

  // The tab's own mark is the centre's: its initial on its colour, drawn as an SVG icon
  // the browser reads, so the icon follows the setting like everything else.
  useEffect(() => {
    const initial = centreMark(branding.name) || "م";
    const colour = brandVariables(branding.colour)["--brand"];
    const on = brandVariables(branding.colour)["--brand-on"];
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="14" fill="${colour}"/><text x="32" y="44" font-family="system-ui, sans-serif" font-size="34" font-weight="700" text-anchor="middle" fill="${on}">${initial}</text></svg>`;
    const href = `data:image/svg+xml,${encodeURIComponent(svg)}`;

    let link = document.querySelector<HTMLLinkElement>("link[rel='icon']");

    if (link === null) {
      link = document.createElement("link");
      link.rel = "icon";
      document.head.appendChild(link);
    }

    link.type = "image/svg+xml";
    link.href = href;
  }, [branding.name, branding.colour]);

  useEffect(() => {
    if (branding.name === null) return;

    document.title = branding.name;
  }, [branding.name]);

  // Every amount on every screen is said in the centre's own currency, read from its own
  // record. A centre that bills in riyals never reads a pound sign.
  useEffect(() => {
    setActiveCurrency(branding.currency ?? "");
  }, [branding.currency]);

  const nav = useMemo(() => (profile ? visibleNav(profile) : []), [profile]);
  const unread = inbox.unread;

  // Who may choose a branch, and it is a permission question rather than a data question:
  // a grant that names a branch is a grant for that branch, and the API refuses another
  // one. So the choice is offered only to a member whose own grant is provider-wide, and
  // only when the centre really has more than one branch. A receptionist at one branch
  // never sees this control, which is the whole point.
  // The catalogue is read here, with the other hooks, because a hook may not sit after
  // the gate's early returns.
  // The switcher is the manager's alone. The call centre works across every branch too,
  // but it works across them at once - it books and reads for any branch without choosing
  // one - so offering it a per-branch view would be a different job than the one it has.
  const providerWide =
    profile !== null &&
    !profile.patient &&
    profile.roles.includes("provider_supervisor") &&
    memberships.some((one) => one.provider_wide && one.roles.includes(profile.id));
  const catalogue = useCatalogue(providerWide ? providerId : null);
  const branchOptions = catalogue.data.branches;
  const canSwitchBranches = providerWide && branchOptions.length > 1;
  useEffect(() => {
    setMobileOpen(false);
    setNotifOpen(false);
    setAccountOpen(false);
  }, [pathname]);

  // ?nav=paper draws the light rail and ?drawer=1 opens the phone drawer, so either face
  // can be rendered and reviewed from one running build. Both go once one is chosen.
  useEffect(() => {
    const params = new URLSearchParams(window.location.search);
    const face = params.get("nav");

    if (face === "paper" || face === "rail") setRailTone(face);
    if (params.get("drawer") === "1") setMobileOpen(true);
  }, []);

  const tone = TONES[railTone];

  // The centre's texture, repeated over whichever colour the surface carries.
  //
  // One picture, two surfaces: the header over the centre's colour and the rail over its
  // own. `soft-light` keeps the colour underneath in charge, so a busy texture lightens
  // and darkens the surface instead of replacing it, and the words on top keep the
  // contrast the palette proved. A centre with no pattern gets no style at all, and the
  // surfaces stay exactly the flat colour they were.
  const patternStyle =
    branding.patternUrl === null
      ? undefined
      : {
          backgroundImage: `url(${branding.patternUrl})`,
          backgroundRepeat: "repeat" as const,
          backgroundSize: "140px 140px",
          backgroundBlendMode: "soft-light" as const,
        };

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

  const gate = sessionGate({ mounted, signedIn, hasProfile: profile !== null });

  // Signed in with no centre at all: the centre step is where that account belongs, not
  // a spinner. There is one door for it, because there is nothing above a centre.
  useEffect(() => {
    if (mounted && signedIn && answered && !pending && sessionError === null && memberships.length === 0) {
      router.replace("/start");
    }
  }, [mounted, signedIn, answered, pending, sessionError, memberships.length, router]);

  useEffect(() => {
    if (gate !== "waiting") {
      setWaited(false);

      return;
    }

    const timer = setTimeout(() => setWaited(true), 12000);

    return () => clearTimeout(timer);
  }, [gate]);

  // On the staff list and not yet activated: the centre has not said yes yet, so there is
  // no screen to wait for. The words say what to do, and the way out is a button.
  if (mounted && pending) {
    return (
      <div className="grid min-h-screen place-items-center bg-[var(--bg)]">
        <div className="max-w-[340px] px-4 text-center">
          <div className="mx-auto mb-3 grid size-11 place-items-center rounded-[8px] bg-[var(--brand-tint)] text-[var(--brand)]">
            <ShieldCheck size={20} />
          </div>
          <p className="text-[15px] font-bold text-[var(--ink)]">حسابك لم يُفعَّل بعد</p>
          <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">
            أنت على قائمة موظفي المركز، وينتظر تفعيل مدير المركز. كلّم مدير المركز ليُفعّل حسابك، وبعدها ادخل تاني.
          </p>
          <button type="button" className="btn btn-soft btn-sm mt-3" onClick={logout}>
            تسجيل الخروج
          </button>
        </div>
      </div>
    );
  }

  // A phone that lost its connection halfway must not be left on a spinner: the answer is
  // said out loud, with the retry next to it. A wait longer than a page load says the same
  // thing, because no answer is also an answer.
  if (sessionError !== null || (gate === "waiting" && waited)) {
    return (
      <div className="grid min-h-screen place-items-center bg-[var(--bg)]">
        <div className="max-w-[320px] px-4 text-center">
          <p className="text-[14px] font-bold text-[var(--ink)]">تعذّر تحميل حسابك</p>
          <p className="mt-1 text-[12px] leading-5 text-[var(--muted)]">انقطع الاتصال في المنتصف. بياناتك كما هي — أعد المحاولة.</p>
          <button type="button" className="btn btn-primary mt-3" onClick={() => void reloadAccount()}>
            حاول تاني
          </button>
        </div>
      </div>
    );
  }

  if (gate === "waiting") {
    return (
      <div className="grid min-h-screen place-items-center bg-[var(--bg)]" aria-busy="true">
        <div className="flex items-center gap-2 text-[12px] font-semibold text-[var(--muted)]">
          <span className="size-1.5 animate-pulse rounded-full bg-[var(--brand)]" />
          جارٍ التحميل…
        </div>
      </div>
    );
  }

  if (gate === "signed-out" || !profile) {
    return (
      <div className="grid min-h-screen place-items-center bg-[var(--bg)]">
        <div className="text-center">
          <div className="mx-auto mb-3 grid size-11 place-items-center rounded-[8px] bg-[var(--brand)] text-white">
            <ShieldCheck size={20} />
          </div>
          <p className="text-[14px] font-bold text-[var(--ink)]">يجب تسجيل الدخول أولًا</p>
          <Link href="/" className="btn btn-primary mt-3">
            العودة إلى تسجيل الدخول
          </Link>
        </div>
      </div>
    );
  }

  const isPatientRole = profile.patient;
  const branchLabel =
    memberships.find((one) => one.branch_id === branchId)?.branch_name ??
    memberships.find((one) => one.branch_name !== null)?.branch_name ??
    "";


  // One row owns the address: the longest href the path falls under. The old prefix test
  // lit a section and the page inside it at the same time.
  const active = activeHref(pathname, nav.map((item: NavItem) => item.href));

  const navBody = (tone: RailTone, onNavigate?: () => void) => (
      <div>
        {GROUPS.map((group, index) => {
          // The order inside an area is the order of the day, so it comes from the
          // group's own list rather than from the order the nav catalogue happens to
          // declare its items in.
          const items = group.keys
            .map((key) => nav.find((item: NavItem) => item.key === key))
            .filter((item): item is NavItem => item !== undefined);

          if (items.length === 0) return null;

          // An area is a break in the rail, not a smaller line of text: a rule across
          // the full width, air above it, and a name that carries more weight than any
          // row under it. Nineteen equal rows is what the grouping has to answer.
          return (
            <section key={group.label} className={index === 0 ? "" : "mt-3.5"}>
              {index === 0 ? null : <div className={`mb-2 h-px w-full ${tone.sectionRule}`} />}
              {/* A section of one is a row that lost its heading, not a heading over a
                  row: the label is drawn only when there is something to group. */}
              {items.length < 2 ? null : (
                <p className={`mb-1 px-2.5 text-[11px] font-semibold ${tone.sectionLabel}`}>{group.label}</p>
              )}
              <div className="grid gap-px">
                {items.map((item) => (
                  <NavRow
                    key={item.key}
                    href={item.href}
                    label={navLabel(item, profile)}
                    Icon={NAV_ICONS[item.key]}
                    active={item.href === active}
                    badge={item.key === "notifications" ? unread : undefined}
                    readOnly={isReadOnlyScreen(profile, item.key)}
                    onClick={onNavigate}
                    tone={tone}
                  />
                ))}
              </div>
            </section>
          );
        })}
      </div>
    );

  // The centre says who it is once, at the head of the rail: mark, name and the branch
  // it is working in, on three tight lines. A slogan is marketing copy inside a working
  // tool and does not go here.
  const railHead = (tone: RailTone) => (
      <div className={`mb-3 border-b pb-2.5 ${tone.head}`}>
        <div className="flex items-center gap-2">
          {branding.logoUrl === null ? (
            <span className={`grid size-7 shrink-0 place-items-center rounded-[5px] text-[12px] font-bold ${tone.logo}`}>
              {centreMark(branding.name) || "م"}
            </span>
          ) : (
            // The header is a coloured surface, so it draws the copy without the white
            // card. A centre whose upload needed no stripping has only the original, and
            // that is what this falls back to.
            <img
              src={branding.logoTransparentUrl ?? branding.logoUrl}
              alt=""
              className="size-7 shrink-0 rounded-[5px] bg-[var(--surface)] object-contain"
            />
          )}
          <span className={`min-w-0 truncate text-[14px] font-semibold ${tone.headName}`}>{branding.name ?? "المركز"}</span>
        </div>
        {canSwitchBranches ? (
          <div className="mt-2">
            <p className={`mb-1 px-1 text-[12px] font-semibold ${tone.sectionLabel}`}>الفرع</p>
            <div className="grid gap-px">
              {[{ id: "", name: "كل الفروع" }, ...branchOptions].map((one) => {
                const active = branchId === one.id;

                return (
                  <button
                    key={one.id === "" ? "all" : one.id}
                    type="button"
                    onClick={() => setBranch(one.id)}
                    aria-current={active ? "true" : undefined}
                    className={`flex h-[28px] items-center gap-2 rounded-[3px] px-2 text-start text-[12px] transition-colors ${
                      active ? "bg-[var(--brand-soft)] font-semibold text-[var(--ink)]" : `font-normal ${tone.row}`
                    }`}
                  >
                    <MapPin size={11} className="shrink-0" />
                    <span className="min-w-0 flex-1 truncate">{one.name}</span>
                  </button>
                );
              })}
            </div>
          </div>
        ) : (
          <p className={`mt-1.5 flex items-center gap-1 truncate text-[12px] ${tone.headBranch}`}>
            <MapPin size={11} className="shrink-0" />
            <span className="truncate">{branchLabel === "" ? "كل الفروع" : branchLabel}</span>
          </p>
        )}
      </div>
    );

  return (
    <div className="min-h-screen bg-[var(--bg)]">
      {/* desktop sidebar */}
      <aside
        className={`fixed inset-y-0 right-0 z-40 hidden w-[224px] flex-col overflow-y-auto px-2.5 py-3.5 lg:flex ${tone.aside}`}
        style={patternStyle}
      >
        {railHead(tone)}
        <nav className="min-h-0 flex-1 overflow-y-auto overscroll-contain">{navBody(tone)}</nav>
      </aside>

      {/* mobile sidebar */}
      <div className={`fixed inset-0 z-50 lg:hidden ${mobileOpen ? "" : "pointer-events-none"}`}>
        <button
          type="button"
          aria-label="إغلاق القائمة"
          className={`absolute inset-0 bg-[var(--ink)]/40 transition ${mobileOpen ? "opacity-100" : "opacity-0"}`}
          onClick={() => setMobileOpen(false)}
        />
        <aside
          className={`absolute inset-y-0 right-0 flex w-[244px] flex-col overflow-y-auto px-2.5 py-3.5 transition-transform duration-200 ${tone.aside} ${
            mobileOpen ? "translate-x-0" : "translate-x-full"
          }`}
          style={patternStyle}
        >
          <div className={`mb-3 border-b pb-2.5 ${tone.head}`}>
            <div className="flex items-center justify-between gap-2">
              <span className={`min-w-0 truncate text-[14px] font-semibold ${tone.headName}`}>{branding.name ?? "المركز"}</span>
              <button
                type="button"
                onClick={() => setMobileOpen(false)}
                className={`grid size-8 shrink-0 place-items-center rounded-[5px] border ${tone.close}`}
                aria-label="إغلاق"
              >
                <X size={16} />
              </button>
            </div>
            <p className={`mt-1.5 flex items-center gap-1 truncate text-[12px] ${tone.headBranch}`}>
              <MapPin size={11} className="shrink-0" />
              <span className="truncate">{branchLabel === "" ? "كل الفروع" : branchLabel}</span>
            </p>
          </div>
          <nav className="min-h-0 flex-1 overflow-y-auto overscroll-contain">{navBody(tone, () => setMobileOpen(false))}</nav>
          </aside>
      </div>

      {/* main */}
      <div className="lg:pr-[224px]">
        {/* The header wears the same colour as the rail: the centre's own, with the words on
          it in the colour the ramp proved readable on that base. */}
      {/* The centre's colour as it chose it. White on #ce5840 reads at 4.12:1, which is
          under the rule - and the owner chose the colour over the rule, which is his call
          to make: a clinic's own red is worth more to it than a tenth of a point. */}
      <header
        className="sticky top-0 z-30 border-b border-[var(--brand-dark)] bg-[var(--brand)] text-[var(--brand-on)]"
        style={patternStyle}
      >
          <div className="flex h-[52px] items-center gap-3 px-4 lg:px-6">
            <button
              type="button"
              onClick={() => setMobileOpen(true)}
              className="grid size-8 shrink-0 place-items-center rounded-[6px] text-[var(--brand-on)] hover:bg-[var(--brand-on)]/12 lg:hidden"
              aria-label="فتح القائمة"
            >
              <Menu size={18} />
            </button>

            {canSwitchBranches ? (
              <div className="flex shrink-0 items-center gap-1.5 lg:hidden">
                <span className="text-[12px] text-[var(--muted)]">الفرع</span>
                <div className="relative">
                  <select
                    value={branchId}
                    onChange={(event) => setBranch(event.target.value)}
                    className="max-w-[124px] cursor-pointer appearance-none truncate rounded-[6px] border border-[var(--line-strong)] bg-[var(--surface)] py-1 pe-2 ps-6 text-[12px] font-semibold text-[var(--ink)] outline-none focus:border-[var(--brand)] sm:max-w-none"
                    aria-label="اختيار الفرع"
                  >
                    <option value="">كل الفروع</option>
                    {branchOptions.map((branch) => (
                      <option key={branch.id} value={branch.id}>
                        {branch.name}
                      </option>
                    ))}
                  </select>
                  <ChevronDown size={12} className="pointer-events-none absolute start-1.5 top-1/2 -translate-y-1/2 text-[var(--muted)]" />
                </div>
              </div>
            ) : null}

            <span className="flex-1" />

            <button
              type="button"
              onClick={() => setSearchOpen(true)}
              className="hidden h-8 w-[200px] items-center gap-2 rounded-[6px] border border-[var(--line-strong)] bg-[var(--surface)] px-2.5 text-[12px] text-[var(--muted)] hover:border-[var(--brand)] lg:w-[260px] sm:flex"
            >
              <Search size={14} className="shrink-0" />
              <span className="truncate">بحث…</span>
            </button>

            <div className="relative" ref={notifMenu}>
              <button
                type="button"
                onClick={() => setNotifOpen((value) => !value)}
                className="relative grid size-8 place-items-center rounded-[6px] text-[var(--brand-on)] hover:bg-[var(--brand-on)]/12"
                aria-label="الإشعارات"
              >
                <Bell size={17} />
                {unread > 0 ? (
                  <span className="absolute -end-2 -top-2 grid size-[18px] place-items-center rounded-full bg-[#b8462f] text-[11px] font-bold leading-none text-white">
                    {unread > 9 ? "9+" : unread}
                  </span>
                ) : null}
              </button>
              {notifOpen ? (
                <div className="absolute end-0 top-10 z-40 w-[320px] rounded-[10px] border border-[var(--line)] bg-[var(--surface)] p-1.5 shadow-[var(--shadow-overlay)]">
                  <div className="flex items-center justify-between px-2 py-1.5">
                    <p className="text-[12px] font-semibold text-[var(--ink)]">الإشعارات</p>
                    <span className="text-[12px] text-[var(--muted)]">{unread} غير مقروء</span>
                  </div>
                  <div className="max-h-[300px] overflow-y-auto">
                    {inbox.items.slice(0, 5).map((item) => {
                      const words = notificationText(item.eventType, item.payload);

                      return (
                        <div key={item.id} className="rounded-[6px] px-2 py-1.5 hover:bg-[var(--wash)]">
                          <div className="flex items-start gap-2">
                            <span
                              className={`mt-1.5 size-1.5 shrink-0 rounded-full ${
                                item.readAt === null ? "bg-[var(--brand)]" : "bg-[var(--wash)]"
                              }`}
                            />
                            <div className="min-w-0">
                              <p className="text-[12px] font-semibold text-[var(--ink)]">{words.title}</p>
                              <p className="line-clamp-2 text-[12px] text-[var(--muted)]">{words.body}</p>
                            </div>
                          </div>
                        </div>
                      );
                    })}
                    {inbox.items.length === 0 ? (
                      <p className="px-2 py-4 text-center text-[12px] text-[var(--muted)]">لا إشعارات.</p>
                    ) : null}
                  </div>
                  <Link
                    href="/app/notifications"
                    className="mt-1 block rounded-[6px] bg-[var(--brand-soft)] py-1.5 text-center text-[12px] font-semibold text-[var(--brand)]"
                  >
                    عرض كل الإشعارات
                  </Link>
                </div>
              ) : null}
            </div>

            <div className="relative" ref={accountMenu}>
              <button
                type="button"
                onClick={() => setAccountOpen((value) => !value)}
                className="flex shrink-0 items-center gap-2 rounded-[6px] px-1 py-1 hover:bg-[var(--brand-on)]/12"
                aria-label="الحساب"
              >
                <Avatar name={profile.name} color={profile.color} size={26} initials={profile.initials} photoUrl={account.photoUrl} />
                <span className="hidden text-start leading-tight sm:block">
                  <span className="block max-w-[130px] truncate text-[12px] font-semibold text-[var(--brand-on)]">{profile.name}</span>
                  <span className="block text-[12px] text-[var(--brand-on)]">{profile.title === "" ? ROLE_LABEL[profile.id] : profile.title}</span>
                </span>
                <ChevronDown size={12} className="hidden text-[var(--brand-on)] sm:block" />
              </button>
              {accountOpen ? (
                <div className="absolute end-0 top-10 z-40 w-[190px] overflow-hidden rounded-[10px] border border-[var(--line)] bg-[var(--surface)] p-1 shadow-[var(--shadow-overlay)]">
                  <Link
                    href="/app/account"
                    onClick={() => setAccountOpen(false)}
                    className="flex items-center gap-2 rounded-[6px] px-2 py-1.5 text-[12px] font-medium text-[var(--ink)] hover:bg-[var(--wash)]"
                  >
                    <UserRound size={14} />
                    حسابي
                  </Link>
                  <button
                    type="button"
                    onClick={() => {
                      setAccountOpen(false);
                      logout();
                      router.push("/");
                    }}
                    className="flex w-full items-center gap-2 rounded-[6px] px-2 py-1.5 text-[12px] font-medium text-[var(--alert)] hover:bg-[var(--alert-soft)]"
                  >
                    <LogOut size={14} />
                    تسجيل الخروج
                  </button>
                </div>
              ) : null}
            </div>
          </div>
        </header>

        <main className="mx-auto w-full max-w-[1320px] overflow-x-clip px-4 pb-12 pt-5 sm:px-6 xl:pb-0">
          {/* A number that has not answered is a fact about the account, and it stays on
              the screen until it does. */}
          {!account.phoneVerified ? (
            <div className="mb-4 flex flex-wrap items-center gap-x-2 gap-y-1 rounded-[8px] border border-[var(--amber-line)] bg-[var(--amber-soft)] px-3 py-1.5 text-[12px] text-[var(--amber)]">
              <span className="font-semibold">رقم موبايلك غير مؤكد.</span>
              <span>{account.phone === null ? "أضفه لتستعيد حسابك وتصلك رموز الدخول." : "أكّده لتستعيد حسابك وتصلك رموز الدخول عليه."}</span>
              <Link href="/verify-phone" className="font-semibold text-[var(--brand)] underline">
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
