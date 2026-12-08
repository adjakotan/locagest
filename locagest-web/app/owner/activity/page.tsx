"use client";

import { useState } from "react";
import { useApi } from "@/hooks/useApi";
import { qs } from "@/lib/api";
import { Alert, Empty, Loading, PageHeader, Pagination, Select } from "@/components/ui";
import type { Paginated, Property } from "@/types";

interface Log {
  id: number; action: string; description: string; created_at: string;
  user: { id: number; name: string; role: string; role_label: string } | null;
  property: { id: number; name: string } | null;
}

const ACTIONS = [
  { value: "", label: "Toutes les actions" },
  { value: "payment", label: "Paiements" },
  { value: "expense", label: "Dépenses" },
  { value: "lease", label: "Baux" },
  { value: "cash", label: "Caisse (retraits, transferts)" },
  { value: "manager", label: "Gestionnaires" },
  { value: "invoice", label: "Factures" },
  { value: "maintenance", label: "Signalements" },
  { value: "budget", label: "Budgets" },
];

const color = (a: string) =>
  a.endsWith("cancelled") || a.endsWith("rejected") || a.endsWith("removed") ? "bg-red-500"
    : a.endsWith("approved") || a.endsWith("confirmed") ? "bg-emerald-500"
      : a.startsWith("cash") ? "bg-amber-500" : "bg-brand-500";

function when(iso: string) {
  const [d, t] = iso.split(" ");
  const [y, m, day] = d.split("-");
  return `${day}/${m}/${y} à ${t?.slice(0, 5)}`;
}

// F09 : journal d'activité — qui a saisi, modifié ou annulé quoi, et quand.
export default function ActivityPage() {
  const [f, setF] = useState({ property: "", action: "", page: 1 });
  const { data, loading, error } = useApi<Paginated<Log>>(`/activity${qs(f)}`);
  const properties = useApi<Paginated<Property>>("/properties?per_page=200");

  return (
    <>
      <PageHeader title="Journal d'activité" subtitle="Qui a saisi, modifié ou annulé quoi, et quand." />
      <div className="mb-4 grid grid-cols-2 gap-2 sm:flex">
        <Select value={f.action} onChange={(e) => setF({ ...f, action: e.target.value, page: 1 })} className="sm:w-56" aria-label="Action">
          {ACTIONS.map((a) => <option key={a.value} value={a.value}>{a.label}</option>)}
        </Select>
        <Select value={f.property} onChange={(e) => setF({ ...f, property: e.target.value, page: 1 })} className="sm:w-60" aria-label="Bien">
          <option value="">Tous les biens</option>
          {properties.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </Select>
      </div>
      {loading && !data ? <Loading /> : error ? <Alert>{error}</Alert> : !data?.data.length ? <Empty title="Aucune activité enregistrée." /> : (
        <>
          <ol className="relative space-y-0 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            {data.data.map((l) => (
              <li key={l.id} className="flex gap-3 border-b border-slate-100 py-3 last:border-0">
                <span className={`mt-1.5 h-2.5 w-2.5 shrink-0 rounded-full ${color(l.action)}`} />
                <div className="min-w-0 flex-1">
                  <p className="text-sm text-slate-800">{l.description}</p>
                  <p className="mt-0.5 text-xs text-slate-500">
                    {l.user ? <><strong className="font-medium text-slate-600">{l.user.name}</strong> ({l.user.role_label.toLowerCase()})</> : "Système"}
                    {l.property && ` · ${l.property.name}`} · {when(l.created_at)}
                  </p>
                </div>
              </li>
            ))}
          </ol>
          <Pagination meta={data.meta} onPage={(page) => setF({ ...f, page })} />
        </>
      )}
    </>
  );
}
