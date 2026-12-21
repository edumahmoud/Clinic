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
  title: "ClinicFlow — إدارة العيادات",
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
