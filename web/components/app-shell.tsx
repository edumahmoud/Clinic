"use client";

import clsx from "clsx";
import {
  BarChart3,
  Bell,
  CalendarDays,
  ChevronRight,
  ClipboardList,
  Layers,
  LayoutGrid,
  ListChecks,
  LogOut,
  MapPin,
  Menu,
  Moon,
  Palette,
  SlidersHorizontal,
  Stethoscope,
  Sun,
  Tag,
  UserRound,
  Users,
  Wallet,
  X,
} from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState, type ReactNode } from "react";

import { LOCALE_LABELS, LOCALES, translator, type Locale, type MessageKey } from "@/lib/i18n";
import type { NavGroup, NavIcon } from "@/lib/nav";
import { ACCENT_COOKIE, LOCALE_COOKIE, THEME_COOKIE, type Accent, type Prefs, type Theme } from "@/lib/cookies";
import type { Membership, SessionUser } from "@/lib/session";

import { LocaleSwitch } from "./locale-switch";

const icons: Record<NavIcon, typeof LayoutGrid> = {
  workspace: LayoutGrid,
  desk: ClipboardList,
  doctor: Stethoscope,
  calendar: CalendarDays,
  team: Users,
  services: ListChecks,
  branches: MapPin,
  settings: SlidersHorizontal,
  finance: Wallet,
  reports: BarChart3,
  notifications: Bell,
  offers: Tag,
  patients: UserRound,
  records: ClipboardList,
  specialties: Layers,
};

const ACCENTS: Accent[] = ["brand", "teal", "lime", "peach", "ink"];

const ACCENT_SWATCH: Record<Accent, string> = {
  brand: "#c9452f",
  teal: "#0e7c70",
  lime: "#5c7a16",
  peach: "#b4651b",
  ink: "#26333c",
};

function setCookie(name: string, value: string) {
  document.cookie = `${name}=${value}; path=/; max-age=31536000; samesite=lax`;
}

export function AppShell({
  user,
  memberships,
  unread,
  prefs,
  nav,
  children,
}: {
  user: SessionUser;
  memberships: Membership[];
  unread: number;
  prefs: Prefs;
  nav: NavGroup[];
  children: ReactNode;
}) {
  const t = translator(prefs.locale);
  const router = useRouter();
  const pathname = usePathname();

  const [collapsed, setCollapsed] = useState(false);
  const [drawer, setDrawer] = useState(false);
  const [signingOut, setSigningOut] = useState(false);

  useEffect(() => {
    try {
      setCollapsed(window.localStorage.getItem("cf-nav") === "collapsed");
    } catch {
      setCollapsed(false);
    }
  }, []);

  useEffect(() => {
    setDrawer(false);
  }, [pathname]);

  function toggleCollapsed() {
    const next = !collapsed;
    setCollapsed(next);

    try {
      window.localStorage.setItem("cf-nav", next ? "collapsed" : "expanded");
    } catch {
      // A browser that refuses storage still folds for this page.
    }
  }

  function chooseTheme(theme: Theme) {
    setCookie(THEME_COOKIE, theme);
    router.refresh();
  }

  function chooseAccent(accent: Accent) {
    setCookie(ACCENT_COOKIE, accent);
    router.refresh();
  }

  function chooseLocale(locale: Locale) {
    setCookie(LOCALE_COOKIE, locale);
    router.refresh();
  }

  async function signOut() {
    setSigningOut(true);

    try {
      await fetch("/api/session", { method: "DELETE" });
    } finally {
      router.replace("/login");
      router.refresh();
    }
  }

  const clinic = memberships.find((membership) => membership.membership_status === "active") ?? memberships[0];
  const branchName = clinic?.branch_name ?? null;

  const navBody = (
    <>
      <div className="flex min-h-11 items-center gap-2 px-2">
        <span
          className="grid size-9 shrink-0 place-items-center rounded-field bg-brand-tint text-sm font-bold text-brand"
          aria-hidden="true"
        >
          {clinic === undefined ? "CF" : clinic.provider_name.slice(0, 1)}
        </span>
        <span className={clsx("min-w-0 flex-1", collapsed && "md:hidden")}>
          <span className="block truncate text-[15px] font-bold">{clinic?.provider_name ?? t("appName")}</span>
          {branchName !== null ? <span className="block truncate text-xs text-ink-muted">{branchName}</span> : null}
        </span>
        <button
          type="button"
          onClick={toggleCollapsed}
          className="hidden size-8 shrink-0 place-items-center rounded-field border border-brand bg-brand-tint text-brand hover:bg-brand hover:text-on-brand md:grid"
          aria-label={collapsed ? t("shell.expand") : t("shell.collapse")}
          aria-expanded={!collapsed}
        >
          <ChevronRight size={16} className={clsx("transition", collapsed ? "rotate-180" : "", "rtl:rotate-180 rtl:data-[collapsed=true]:rotate-0")} />
        </button>
      </div>

      <nav className="mt-4 flex flex-1 flex-col gap-1 overflow-y-auto">
        {nav.map((group, index) => (
          <div key={group.title ?? `group-${index}`} className="flex flex-col gap-1">
            {group.title !== null ? (
              <span className={clsx("px-2 pt-3 text-xs text-ink-muted", collapsed && "md:hidden")}>
                {t(group.title)}
              </span>
            ) : null}

            {group.items.map((item) => {
              const Icon = icons[item.icon];
              const active = pathname === item.href || (item.href !== "/app" && pathname.startsWith(item.href));

              return (
                <Link
                  key={item.href}
                  href={item.href}
                  title={t(item.label)}
                  aria-current={active ? "page" : undefined}
                  className={clsx(
                    "flex items-center gap-2.5 rounded-field px-3 py-2.5 text-[15px] transition",
                    active
                      ? "bg-brand-tint font-semibold text-brand"
                      : "text-ink-soft hover:bg-line-soft hover:text-ink",
                    collapsed && "md:justify-center md:px-0",
                  )}
                >
                  <Icon size={20} className="shrink-0" aria-hidden="true" />
                  <span className={clsx("truncate", collapsed && "md:hidden")}>{t(item.label)}</span>
                </Link>
              );
            })}
          </div>
        ))}
      </nav>
    </>
  );

  return (
    <div className="min-h-dvh">
      {/* The drawer below 960px: the same navigation, over the content. */}
      {drawer ? (
        <div className="fixed inset-0 z-40 md:hidden">
          <button
            type="button"
            className="absolute inset-0 bg-ink/40"
            aria-label={t("close")}
            onClick={() => setDrawer(false)}
          />
          <aside className="absolute inset-y-0 start-0 flex w-[280px] max-w-[86vw] flex-col gap-3 border-e border-line bg-surface p-3 shadow-panel">
            <div className="flex justify-end">
              <button
                type="button"
                onClick={() => setDrawer(false)}
                className="grid size-9 place-items-center rounded-field border border-line"
                aria-label={t("close")}
              >
                <X size={18} />
              </button>
            </div>
            {navBody}
          </aside>
        </div>
      ) : null}

      <div
        className="md:grid"
        style={{ gridTemplateColumns: collapsed ? "84px 1fr" : "248px 1fr" }}
      >
        <aside className="sticky top-0 hidden h-dvh flex-col gap-3 border-e border-line bg-surface p-3 md:flex">
          {navBody}
        </aside>

        <div className="flex min-h-dvh min-w-0 flex-col">
          <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-line bg-surface px-4 md:px-6">
            <button
              type="button"
              onClick={() => setDrawer(true)}
              className="grid size-11 place-items-center rounded-field border border-line md:hidden"
              aria-label={t("shell.menu")}
            >
              <Menu size={18} />
            </button>

            <div className="min-w-0 flex-1" />

            <Link
              href="/app/notifications"
              className="relative grid size-11 place-items-center rounded-field text-ink hover:bg-line-soft"
              aria-label={t("shell.notifications")}
            >
              <Bell size={19} aria-hidden="true" />
              {unread > 0 ? (
                <span className="absolute end-1 top-1 min-w-4 rounded-full bg-brand px-1 text-[10.5px] font-bold leading-4 text-on-brand">
                  {unread > 99 ? "99+" : unread}
                </span>
              ) : null}
            </Link>

            <div className="hidden md:block">
              <LocaleSwitch locale={prefs.locale} />
            </div>

            <details className="relative">
              <summary
                className="grid size-11 cursor-pointer list-none place-items-center rounded-field text-ink hover:bg-line-soft"
                aria-label={t("shell.appearance")}
              >
                <Palette size={19} aria-hidden="true" />
              </summary>

              <div className="absolute end-0 z-40 mt-1 w-56 rounded-card border border-line bg-surface p-3 shadow-panel">
                <p className="mb-2 text-xs font-semibold text-ink-muted">{t("shell.appearance")}</p>
                <div className="flex gap-2">
                  <button
                    type="button"
                    onClick={() => chooseTheme("light")}
                    aria-pressed={prefs.theme === "light"}
                    className={clsx(
                      "flex flex-1 items-center justify-center gap-1.5 rounded-field border px-2 py-2 text-sm",
                      prefs.theme === "light" ? "border-brand bg-brand-tint text-brand" : "border-line",
                    )}
                  >
                    <Sun size={15} aria-hidden="true" /> {t("shell.themeLight")}
                  </button>
                  <button
                    type="button"
                    onClick={() => chooseTheme("dark")}
                    aria-pressed={prefs.theme === "dark"}
                    className={clsx(
                      "flex flex-1 items-center justify-center gap-1.5 rounded-field border px-2 py-2 text-sm",
                      prefs.theme === "dark" ? "border-brand bg-brand-tint text-brand" : "border-line",
                    )}
                  >
                    <Moon size={15} aria-hidden="true" /> {t("shell.themeDark")}
                  </button>
                </div>

                <p className="mb-2 mt-3 text-xs font-semibold text-ink-muted">{t("shell.accent")}</p>
                <div className="flex gap-2">
                  {ACCENTS.map((accent) => (
                    <button
                      key={accent}
                      type="button"
                      onClick={() => chooseAccent(accent)}
                      aria-pressed={prefs.accent === accent}
                      aria-label={t(`accent.${accent}` as MessageKey)}
                      title={t(`accent.${accent}` as MessageKey)}
                      style={{ backgroundColor: ACCENT_SWATCH[accent] }}
                      className={clsx(
                        "size-8 rounded-field border-2",
                        prefs.accent === accent ? "border-ink" : "border-transparent",
                      )}
                    />
                  ))}
                </div>

                <div className="mt-3 md:hidden">
                  <p className="mb-2 text-xs font-semibold text-ink-muted">{t("shell.language")}</p>
                  <div className="flex flex-wrap gap-1.5">
                    {LOCALES.map((locale) => (
                      <button
                        key={locale}
                        type="button"
                        onClick={() => chooseLocale(locale)}
                        aria-pressed={prefs.locale === locale}
                        className={clsx(
                          "rounded-field border px-2 py-1 text-xs",
                          prefs.locale === locale ? "border-brand bg-brand-tint text-brand" : "border-line",
                        )}
                      >
                        {LOCALE_LABELS[locale]}
                      </button>
                    ))}
                  </div>
                </div>
              </div>
            </details>

            <div className="flex items-center gap-2 border-s border-line ps-3">
              <span className="grid size-8 place-items-center rounded-full bg-brand-tint text-sm font-bold text-brand">
                {user.name.slice(0, 1)}
              </span>
              <span className="hidden text-sm leading-tight md:block">
                <strong className="block max-w-40 truncate">{user.name}</strong>
                <small className="block max-w-40 truncate text-xs text-ink-muted">{user.email ?? ""}</small>
              </span>
            </div>

            <button
              type="button"
              onClick={() => void signOut()}
              disabled={signingOut}
              className="flex items-center gap-1.5 rounded-field px-2.5 py-2 text-sm font-semibold text-brand hover:bg-brand-tint disabled:opacity-60"
            >
              <LogOut size={16} aria-hidden="true" className="rtl:rotate-180" />
              <span className="hidden md:inline">{t("signOut")}</span>
            </button>
          </header>

          <main className="mx-auto w-full max-w-[1180px] flex-1 px-4 py-5 md:px-6 md:py-6">{children}</main>
        </div>
      </div>
    </div>
  );
}
