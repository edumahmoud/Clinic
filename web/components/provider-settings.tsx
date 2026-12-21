"use client";

import Link from "next/link";

import { useState, useTransition } from "react";

import { saveProvider, uploadLogo, type ProviderProfile } from "@/lib/actions/provider";
import { translator, type Locale } from "@/lib/i18n";

import { Alert, Card, buttonClass, inputClass } from "./ui";

/** The centre's own settings: the name every screen shows, and the logo every screen draws. */
export function ProviderSettings({
  provider,
  locale,
  profile,
}: {
  provider: string;
  locale: Locale;
  profile: ProviderProfile | null;
}) {
  const t = translator(locale);
  const [pending, start] = useTransition();
  const [name, setName] = useState(profile?.display_name ?? "");
  const [phone, setPhone] = useState(profile?.phone ?? "");
  const [address, setAddress] = useState(profile?.address ?? "");
  const [logoVersion, setLogoVersion] = useState<string>(String(Date.now()));
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  function saveName() {
    start(async () => {
      const result = await saveProvider(provider, { name, phone, address });

      if (!result.ok) {
        setError(t("settings.failed"));

        return;
      }

      setError(null);
      setMessage(t("settings.saved"));
    });
  }

  function saveLogo(file: File) {
    start(async () => {
      const result = await uploadLogo(provider, file);

      if (!result.ok) {
        setError(t("settings.logoFailed"));

        return;
      }

      setError(null);
      setMessage(t("settings.logoSaved"));
      setLogoVersion(String(Date.now()));
    });
  }

  return (
    <div className="flex flex-col gap-4" aria-busy={pending}>
      {error !== null ? <Alert tone="danger">{error}</Alert> : null}
      {message !== null ? <Alert tone="info">{message}</Alert> : null}

      <Card className="flex flex-col gap-3 p-4">
        <h2 className="text-base font-semibold">{t("settings.name")}</h2>
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("settings.name")}
          <input value={name} onChange={(event) => setName(event.target.value)} className={inputClass} />
        </label>
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("settings.phone")}
          <input
            value={phone}
            onChange={(event) => setPhone(event.target.value)}
            className={inputClass}
            inputMode="tel"
            dir="ltr"
          />
        </label>
        <label className="flex flex-col gap-1 text-xs text-ink-muted">
          {t("settings.address")}
          <input value={address} onChange={(event) => setAddress(event.target.value)} className={inputClass} />
        </label>
        <button
          type="button"
          onClick={saveName}
          disabled={pending || name.trim() === ""}
          className={buttonClass("primary", "sm")}
        >
          {t("save")}
        </button>
      </Card>

      <Card className="flex flex-col gap-3 p-4">
        <h2 className="text-base font-semibold">{t("settings.logo")}</h2>
        <p className="text-sm text-ink-soft">{t("settings.logoHint")}</p>

        <div className="flex items-center gap-3">
          {/* The logo comes from its own public route, so a new one shows without a reload. */}
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={`/api/v1/providers/${provider}/logo?v=${logoVersion}`}
            alt={t("settings.logo")}
            className="size-16 rounded-field border border-line bg-surface object-contain p-1"
          />
          <label className={buttonClass("secondary", "sm")}>
            {t("settings.uploadLogo")}
            <input
              type="file"
              accept="image/*"
              className="hidden"
              onChange={(event) => {
                const file = event.target.files?.[0];

                if (file !== undefined) {
                  saveLogo(file);
                }
              }}
            />
          </label>
        </div>
      </Card>
    </div>
  );
}
