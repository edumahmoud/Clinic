"use client";

import { createContext, useCallback, useContext, useMemo, useState } from "react";
import { Check, Info, TriangleAlert } from "lucide-react";

type ToastKind = "success" | "info" | "warning";

interface ToastItem {
  id: number;
  title: string;
  body?: string;
  kind: ToastKind;
}

interface ToastValue {
  toast: (title: string, body?: string, kind?: ToastKind) => void;
}

const ToastContext = createContext<ToastValue | null>(null);

export function ToastProvider({ children }: { children: React.ReactNode }) {
  const [items, setItems] = useState<ToastItem[]>([]);

  const toast = useCallback((title: string, body?: string, kind: ToastKind = "success") => {
    const id = Date.now() + Math.random();
    setItems((prev) => [...prev.slice(-2), { id, title, body, kind }]);
    window.setTimeout(() => {
      setItems((prev) => prev.filter((item) => item.id !== id));
    }, 3600);
  }, []);

  const value = useMemo(() => ({ toast }), [toast]);

  return (
    <ToastContext.Provider value={value}>
      {children}
      <div className="fixed bottom-6 left-6 z-[80] flex w-[min(92vw,380px)] flex-col gap-2">
        {items.map((item) => (
          <div
            key={item.id}
            className="rise flex items-start gap-3 rounded-2xl border border-[var(--line-soft)] bg-white/95 p-3.5 shadow-[0_20px_45px_-25px_rgba(11,35,33,.45)] backdrop-blur"
            role="status"
          >
            <span
              className={
                item.kind === "success"
                  ? "mt-0.5 grid size-8 shrink-0 place-items-center rounded-full bg-[var(--secondary-soft)] text-[var(--secondary)]"
                  : item.kind === "warning"
                    ? "mt-0.5 grid size-8 shrink-0 place-items-center rounded-full bg-[var(--amber-soft)] text-[var(--amber)]"
                    : "mt-0.5 grid size-8 shrink-0 place-items-center rounded-full bg-[var(--sky-soft)] text-[var(--sky)]"
              }
            >
              {item.kind === "success" ? (
                <Check size={16} strokeWidth={2.5} />
              ) : item.kind === "warning" ? (
                <TriangleAlert size={16} strokeWidth={2} />
              ) : (
                <Info size={16} strokeWidth={2} />
              )}
            </span>
            <div className="min-w-0">
              <p className="text-[13.5px] font-bold text-[var(--ink)]">{item.title}</p>
              {item.body ? <p className="mt-0.5 text-[12px] leading-5 text-[var(--muted)]">{item.body}</p> : null}
            </div>
          </div>
        ))}
      </div>
    </ToastContext.Provider>
  );
}

export function useToast(): ToastValue {
  const context = useContext(ToastContext);
  if (!context) throw new Error("useToast must be used inside ToastProvider");
  return context;
}
