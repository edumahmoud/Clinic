import type { Metadata } from "next";
import { IBM_Plex_Sans_Arabic, Manrope } from "next/font/google";
import "./globals.css";
import { SessionProvider } from "@/components/session";
import { ToastProvider } from "@/components/toast";

const arabic = IBM_Plex_Sans_Arabic({
  variable: "--font-arabic",
  subsets: ["arabic", "latin"],
  weight: ["400", "500", "600", "700"],
  display: "swap",
});

const latin = Manrope({
  variable: "--font-latin",
  subsets: ["latin"],
  display: "swap",
});

export const metadata: Metadata = {
  title: "إدارة العيادات",
  // The tab's mark is the centre's own: a route, not a file in `public/`, so it follows
  // the institution rather than the deployment. The sizes are the ones browsers ask for,
  // and the apple icon is the one a home-screen shortcut takes.
  icons: {
    // One address, not four: every size was its own URL and its own round trip to the
    // API, so the tab had four chances to blink while the bytes arrived.
    icon: [
      { url: "/icon", sizes: "any", type: "image/svg+xml" },
    ],
    apple: [{ url: "/icon?size=180", sizes: "180x180" }],
    shortcut: [{ url: "/icon?size=32" }],
  },
  description:
    "واجهة إدارة عيادات حديثة مبنية على صلاحيات الـ back-end: مدير، طبيب، استقبال، محاسب، إدارة منصة، ومريض.",
};

export default function RootLayout({ children }: { children: React.ReactNode }) {
  return (
    <html lang="ar" dir="rtl" className={`${arabic.variable} ${latin.variable} h-full antialiased`}>
      <body className="min-h-full">
        <SessionProvider>
          <ToastProvider>{children}</ToastProvider>
        </SessionProvider>
      </body>
    </html>
  );
}
