"use client";

import Link from "next/link";
import { useCallback, useEffect, useRef, useState } from "react";
import { Bell, CheckCheck } from "lucide-react";
import { api } from "@/lib/api";
import { cn } from "@/lib/cn";
import type { AppNotification } from "@/types";

const dot: Record<AppNotification["level"], string> = {
  info: "bg-brand-500",
  success: "bg-emerald-500",
  warning: "bg-amber-500",
  danger: "bg-red-500",
};

function ago(iso: string) {
  const diff = (Date.now() - new Date(iso.replace(" ", "T")).getTime()) / 60000;
  if (diff < 1) return "à l'instant";
  if (diff < 60) return `il y a ${Math.floor(diff)} min`;
  if (diff < 1440) return `il y a ${Math.floor(diff / 60)} h`;
  return `il y a ${Math.floor(diff / 1440)} j`;
}

/** L3 : notifications internes (facture émise, paiement déclaré, dépense à valider, budget, signalement…). */
export function NotificationBell({ light = false }: { light?: boolean }) {
  const [items, setItems] = useState<AppNotification[]>([]);
  const [unread, setUnread] = useState(0);
  const [open, setOpen] = useState(false);
  const ref = useRef<HTMLDivElement>(null);

  const load = useCallback(async () => {
    try {
      const res = await api.get<{ data: AppNotification[]; unread: number }>("/notifications?limit=20");
      setItems(res.data);
      setUnread(res.unread);
    } catch {
      /* silencieux : la cloche ne bloque jamais la page */
    }
  }, []);

  useEffect(() => {
    load();
    const t = setInterval(load, 60_000);
    return () => clearInterval(t);
  }, [load]);

  useEffect(() => {
    if (!open) return;
    const close = (e: MouseEvent) => ref.current && !ref.current.contains(e.target as Node) && setOpen(false);
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, [open]);

  const markRead = async (n: AppNotification) => {
    setOpen(false);
    if (n.read_at) return;
    try {
      const res = await api.post<{ unread: number }>(`/notifications/${n.id}/read`);
      setUnread(res.unread);
      setItems((all) => all.map((x) => (x.id === n.id ? { ...x, read_at: new Date().toISOString() } : x)));
    } catch {}
  };

  const readAll = async () => {
    try {
      await api.post("/notifications/read-all");
      setUnread(0);
      setItems((all) => all.map((x) => ({ ...x, read_at: x.read_at ?? new Date().toISOString() })));
    } catch {}
  };

  return (
    <div className="relative" ref={ref}>
      <button
        onClick={() => { setOpen(!open); if (!open) load(); }}
        className={cn("relative rounded-lg p-2 transition", light ? "text-white hover:bg-white/10" : "text-slate-500 hover:bg-slate-100 hover:text-slate-700")}
        aria-label={`Notifications${unread ? ` (${unread} non lues)` : ""}`}
      >
        <Bell className="h-5 w-5" />
        {unread > 0 && <span className="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] font-bold text-white">{unread > 9 ? "9+" : unread}</span>}
      </button>
      {open && (
        <div className="fixed inset-x-3 top-16 z-50 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl sm:absolute sm:inset-x-auto sm:right-0 sm:top-11 sm:w-96">
          <div className="flex items-center justify-between border-b border-slate-100 px-4 py-2.5">
            <p className="text-sm font-semibold text-slate-900">Notifications</p>
            {unread > 0 && <button onClick={readAll} className="flex items-center gap-1 text-xs font-medium text-brand-700 hover:underline"><CheckCheck className="h-3.5 w-3.5" /> Tout marquer comme lu</button>}
          </div>
          <ul className="max-h-[60vh] divide-y divide-slate-100 overflow-y-auto">
            {!items.length && <li className="px-4 py-8 text-center text-sm text-slate-500">Aucune notification.</li>}
            {items.map((n) => (
              <li key={n.id}>
                <Link href={n.url} onClick={() => markRead(n)} className={cn("flex gap-3 px-4 py-3 transition hover:bg-slate-50", !n.read_at && "bg-brand-50/40")}>
                  <span className={cn("mt-1.5 h-2 w-2 shrink-0 rounded-full", n.read_at ? "bg-slate-200" : dot[n.level] ?? dot.info)} />
                  <span className="min-w-0">
                    <span className={cn("block text-sm", n.read_at ? "text-slate-600" : "font-medium text-slate-900")}>{n.title}</span>
                    <span className="mt-0.5 block text-xs text-slate-500">{n.body}</span>
                    <span className="mt-1 block text-[11px] text-slate-400">{ago(n.created_at)}</span>
                  </span>
                </Link>
              </li>
            ))}
          </ul>
        </div>
      )}
    </div>
  );
}
