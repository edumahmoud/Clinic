"use client";

import { CalendarDays, FileHeart, HeartPulse, Home, LogOut, Wallet } from "lucide-react";
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { Avatar } from "@/components/ui";
import { useSession } from "@/components/session";
import { ForbiddenScreen } from "@/components/forbidden";

export default function PatientLayout({ children }: { children: React.ReactNode }) {
  const { profile, mounted, logout } = useSession();
  const router = useRouter();
  const pathname = usePathname();

  if (mounted && profile && !profile.patient) {
    return (
      <div className="min-h-screen bg-[#f5f7f3]">
        <ForbiddenScreen
          title="بوابة المريض"
          body="هذه المساحة لحساب المريض — مواعيده وسجله ومدفوعاته فقط."
          href="/app"
          linkLabel="العودة إلى المركز"
        />
      </div>
    );
  }

  if (!profile) {
    return (
      <div className="grid min-h-screen place-items-center bg-[#f5f7f3]">
        <div className="text-center">
          <p className="text-[15px] font-bold text-[#0b2321]">سجّل الدخول كمريض أولًا</p>
          <Link href="/" className="btn btn-primary mt-4">
            تسجيل الدخول
          </Link>
        </div>
      </div>
    );
  }

  const nav = [
    { href: "/patient", label: "رئيسية", icon: Home },
    { href: "/patient#appointments", label: "مواعيدي", icon: CalendarDays },
    { href: "/patient#records", label: "سجلّي", icon: FileHeart },
    { href: "/patient#payments", label: "مدفوعاتي", icon: Wallet },
  ];

  return (
    <div className="min-h-screen bg-[#f5f7f3]">
      <header className="sticky top-0 z-30 border-b border-[#e9eee9]/80 bg-[#f5f7f3]/85 backdrop-blur-xl">
        <div className="mx-auto flex h-[66px] max-w-[1180px] items-center gap-4 px-4 sm:px-6">
          <Link href="/patient" className="flex items-center gap-2.5">
            <span className="relative grid size-10 place-items-center">
              <span className="brand-ring absolute inset-0 rounded-[12px]" />
              <span className="absolute inset-[2px] rounded-[10px] bg-[#082a27]" />
              <HeartPulse size={18} className="relative text-[#8ee6d1]" />
            </span>
            <span className="leading-tight">
              <span className="block text-[15px] font-bold text-[#0b2321]">ClinicFlow</span>
              <span className="block text-[10.5px] text-[#8b9690]">بوابة المريض</span>
            </span>
          </Link>
          <nav className="ms-auto hidden items-center gap-1 md:flex">
            {nav.map((item) => {
              const Icon = item.icon;
              const active = pathname === item.href.split("#")[0];
              return (
                <a key={item.href} href={item.href} className={`flex items-center gap-1.5 rounded-xl px-3.5 py-2 text-[12.5px] font-semibold transition ${active ? "bg-white text-[#0e5e57] shadow-sm" : "text-[#5c6a64] hover:bg-white/70"}`}>
                  <Icon size={15} /> {item.label}
                </a>
              );
            })}
          </nav>
          <div className="ms-auto flex items-center gap-2 md:ms-0">
            <Avatar name={profile.name} color={profile.color} size={34} initials={profile.initials} />
            <button
              type="button"
              onClick={() => {
                logout();
                router.push("/");
              }}
              className="grid size-9 place-items-center rounded-xl border border-[#e6ebe6] bg-white text-[#66736d] hover:bg-[#f0f4f0]"
            >
              <LogOut size={15} />
            </button>
          </div>
        </div>
      </header>
      <div className="hide-scrollbar flex gap-1 overflow-x-auto border-b border-[#e9eee9] bg-[#f5f7f3]/90 px-4 py-2 md:hidden">
        {nav.map((item) => {
          const Icon = item.icon;
          const active = pathname === item.href.split("#")[0];
          return (
            <a
              key={item.href}
              href={item.href}
              className={`flex shrink-0 items-center gap-1.5 rounded-full px-3.5 py-1.5 text-[11.5px] font-semibold transition ${
                active ? "bg-[#0e5e57] text-white" : "bg-white text-[#5c6a64] shadow-sm"
              }`}
            >
              <Icon size={13} /> {item.label}
            </a>
          );
        })}
      </div>
      <main className="mx-auto w-full max-w-[1180px] px-4 pb-16 pt-6 sm:px-6">{children}</main>
    </div>
  );
}
