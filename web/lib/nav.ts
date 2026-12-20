import type { MessageKey } from "./i18n";
import type { Membership } from "./session";

export type NavIcon =
  | "workspace"
  | "desk"
  | "doctor"
  | "calendar"
  | "team"
  | "services"
  | "branches"
  | "settings"
  | "finance"
  | "reports"
  | "notifications"
  | "offers"
  | "specialties"
  | "patients"
  | "records";

export type NavItem = { href: string; label: MessageKey; icon: NavIcon };

export type NavGroup = { title: MessageKey | null; items: NavItem[] };

/** The screens this build actually serves.
 *
 * A section joins the sidebar the day its page exists: the chrome never carries a link
 * to a page that is not there. Each phase appends its prefixes here as it lands. */
const BUILT_PREFIXES: string[] = ["/app/platform", "/app/account", "/app/appointments", "/app/doctor", "/app/availability", "/app/finance", "/app/notifications", "/app/settings", "/app/offers", "/app/services", "/app/specialties", "/app/offerings", "/app/branches", "/app/team", "/app/schedule"];

function isBuilt(href: string): boolean {
  if (href === "/app") {
    return true;
  }

  return BUILT_PREFIXES.some((prefix) => prefix !== "/app" && href.startsWith(prefix));
}

/** What this person may open, from the grants the API already answers with. */
export function navFor(memberships: Membership[], platformAdmin = false): NavGroup[] {
  const items: NavItem[] = [
    { href: "/app", label: "shell.nav.workspace", icon: "workspace" },
    { href: "/app/account", label: "shell.nav.account", icon: "settings" },
  ];

  const active = memberships.filter((membership) => membership.membership_status === "active");
  const first = active[0];

  if (first !== undefined) {
    const supervisor = active.some((membership) => membership.roles.includes("provider_supervisor"));
    const operations = active.some((membership) => membership.capabilities.includes("operations"));
    const doctor = active.some((membership) => membership.roles.includes("doctor"));
    const money = active.some(
      (membership) =>
        membership.capabilities.includes("reports") ||
        membership.capabilities.includes("finance") ||
        membership.roles.includes("provider_supervisor"),
    );

    const branch = first.branch_id === null ? "" : `/${first.branch_id}`;

    if (operations || supervisor) {
      items.push({
        href: `/app/desk/${first.provider_id}${branch}`,
        label: "shell.nav.desk",
        icon: "desk",
      });
      items.push({
        href: "/app/appointments",
        label: "shell.nav.appointments",
        icon: "calendar",
      });
      items.push({ href: "/app/patients", label: "shell.nav.patients", icon: "patients" });
    }

    if (doctor) {
      items.push({ href: "/app/doctor", label: "shell.nav.doctor", icon: "doctor" });
      items.push({ href: "/app/availability", label: "shell.nav.availability", icon: "calendar" });
    }

    if (money) {
      items.push({ href: "/app/reports", label: "shell.nav.reports", icon: "reports" });
      items.push({
        href: `/app/finance/${first.provider_id}${branch}`,
        label: "shell.nav.finance",
        icon: "finance",
      });
    }
  }

  const admin: NavItem[] = [];

  if (memberships.some((membership) => membership.roles.includes("provider_supervisor"))) {
    admin.push(
      { href: "/app/team", label: "shell.nav.team", icon: "team" },
      { href: "/app/services", label: "shell.nav.services", icon: "services" },
      { href: "/app/specialties", label: "shell.nav.specialties", icon: "specialties" },
      { href: "/app/offerings", label: "shell.nav.offerings", icon: "services" },
      { href: "/app/branches", label: "shell.nav.branches", icon: "branches" },
      { href: "/app/settings", label: "shell.nav.settings", icon: "settings" },
      { href: "/app/offers", label: "shell.nav.offers", icon: "offers" },
    );
  }

  if (platformAdmin) {
    items.push({ href: "/app/platform", label: "shell.nav.platform", icon: "settings" });
  }

  const groups: NavGroup[] = [
    { title: null, items: items.filter((item) => isBuilt(item.href)) },
    {
      title: "shell.nav.admin",
      items: admin.filter((item) => isBuilt(item.href)),
    },
  ];

  return groups.filter((group) => group.items.length > 0);
}
