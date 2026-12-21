import type { Metadata, Viewport } from "next";
import { IBM_Plex_Sans_Arabic } from "next/font/google";

import { dirOf } from "@/lib/i18n";
import { readPrefs } from "@/lib/prefs";

import "./globals.css";

const plex = IBM_Plex_Sans_Arabic({
  subsets: ["arabic", "latin"],
  weight: ["400", "500", "600", "700"],
  variable: "--font-plex-arabic",
  display: "swap",
});

export const metadata: Metadata = {
  title: { default: "ClinicFlow", template: "%s · ClinicFlow" },
  description: "ClinicFlow, the clinic's working day in one place.",
};

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  themeColor: "#c9452f",
};

export default async function RootLayout({ children }: { children: React.ReactNode }) {
  const { locale, theme, accent } = await readPrefs();

  return (
    <html
      lang={locale}
      dir={dirOf(locale)}
      data-theme={theme}
      data-accent={accent}
      className={plex.variable}
    >
      <body>{children}</body>
    </html>
  );
}
