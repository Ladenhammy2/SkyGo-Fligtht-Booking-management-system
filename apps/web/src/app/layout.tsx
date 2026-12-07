import type { Metadata } from "next";
import { Fraunces, Inter } from "next/font/google";
import { Suspense } from "react";
import "./globals.css";
import DisplayProvider from "@/components/display-provider";
import SiteFooter from "@/components/site-footer";
import SiteHeader from "@/components/site-header";

const fraunces = Fraunces({
  variable: "--font-fraunces",
  subsets: ["latin"],
  axes: ["opsz", "SOFT", "WONK"],
});

const inter = Inter({
  variable: "--font-inter",
  subsets: ["latin"],
});

export const metadata: Metadata = {
  title: {
    default: "SkyGo — Your journey begins here",
    template: "%s · SkyGo",
  },
  description:
    "SkyGo — Juba's airline. Book flights across East Africa and the Gulf: Nairobi, Dubai, Entebbe, Addis Ababa and Wau.",
  icons: { icon: "/favicon.ico" },
};

export default function RootLayout({ children }: LayoutProps<"/">) {
  return (
    <html
      lang="en"
      className={`${fraunces.variable} ${inter.variable} h-full antialiased`}
    >
      <body className="min-h-full flex flex-col">
        <DisplayProvider>
          <Suspense fallback={null}>
            <SiteHeader />
          </Suspense>
          {children}
          <SiteFooter />
        </DisplayProvider>
      </body>
    </html>
  );
}
