"use client";

import { useState } from "react";
import { Download, FileSpreadsheet } from "lucide-react";
import { useApi } from "@/hooks/useApi";
import { download, qs } from "@/lib/api";
import { date, money, today } from "@/lib/format";
import { errorMessage } from "@/lib/forms";
import { cn } from "@/lib/cn";
import { Alert, Button, Card, Input, Loading, PageHeader, Select, Stat } from "@/components/ui";
import type { FinancialReport, Paginated, Property } from "@/types";

const PRESETS = [
  { key: "month", label: "Ce mois" },
  { key: "last", label: "Mois dernier" },
  { key: "year", label: "Cette année" },
  { key: "lastyear", label: "Année dernière" },
];

function presetRange(key: string): { from: string; to: string } {
  const d = new Date();
  const y = d.getFullYear();
  const m = d.getMonth();
  const iso = (dt: Date) => `${dt.getFullYear()}-${String(dt.getMonth() + 1).padStart(2, "0")}-${String(dt.getDate()).padStart(2, "0")}`;
  switch (key) {
    case "month": return { from: iso(new Date(y, m, 1)), to: today() };
    case "last": return { from: iso(new Date(y, m - 1, 1)), to: iso(new Date(y, m, 0)) };
    case "lastyear": return { from: `${y - 1}-01-01`, to: `${y - 1}-12-31` };
    default: return { from: `${y}-01-01`, to: today() };
  }
}

const signed = (n: number) => <span className={cn("tabular-nums", n < 0 && "text-red-700")}>{money(n)}</span>;

// F113–F115, F65 : résultat net, rentabilité par logement (RG14), cautions détenues, exports PDF / Excel.
export default function ReportsPage() {
  const [f, setF] = useState({ ...presetRange("year"), property: "" });
  const { data, loading, error } = useApi<FinancialReport>(`/reports/financial${qs(f)}`);
  const properties = useApi<Paginated<Property>>("/properties?per_page=200");
  const [msg, setMsg] = useState("");
  const [busy, setBusy] = useState("");

  const exportAs = async (format: "pdf" | "xlsx") => {
    setBusy(format);
    setMsg("");
    try {
      await download(`/reports/financial/export${qs({ ...f, format })}`, `rapport-financier-${f.from}-${f.to}.${format}`);
    } catch (e) {
      setMsg(errorMessage(e));
    } finally {
      setBusy("");
    }
  };

  const t = data?.totals;
  const maxBar = data ? Math.max(1, ...data.months.map((m) => Math.max(m.collected, m.expenses))) : 1;

  return (
    <>
      <PageHeader
        title="Rapports financiers"
        subtitle="Résultat net = encaissements − dépenses non refacturées"
        actions={
          <>
            <Button variant="secondary" loading={busy === "pdf"} onClick={() => exportAs("pdf")}><Download className="h-4 w-4" />PDF</Button>
            <Button variant="secondary" loading={busy === "xlsx"} onClick={() => exportAs("xlsx")}><FileSpreadsheet className="h-4 w-4" />Excel</Button>
          </>
        }
      />
      <div className="mb-3 flex flex-wrap gap-1.5">
        {PRESETS.map((p) => {
          const r = presetRange(p.key);
          const active = r.from === f.from && r.to === f.to;
          return <button key={p.key} onClick={() => setF({ ...f, ...r })} className={cn("rounded-full px-3 py-1 text-sm font-medium ring-1 ring-inset transition", active ? "bg-brand-600 text-white ring-brand-600" : "bg-white text-slate-600 ring-slate-300 hover:bg-slate-50")}>{p.label}</button>;
        })}
      </div>
      <div className="mb-5 grid grid-cols-2 gap-2 sm:flex">
        <Input type="date" value={f.from} max={f.to} onChange={(e) => setF({ ...f, from: e.target.value })} className="sm:w-44" aria-label="Du" />
        <Input type="date" value={f.to} min={f.from} onChange={(e) => setF({ ...f, to: e.target.value })} className="sm:w-44" aria-label="Au" />
        <Select value={f.property} onChange={(e) => setF({ ...f, property: e.target.value })} className="col-span-2 sm:w-60" aria-label="Bien">
          <option value="">Vue consolidée (tous les biens)</option>
          {properties.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </Select>
      </div>
      <Alert>{msg}</Alert>
      {loading && !data ? <Loading /> : error ? <Alert>{error}</Alert> : data && t && (
        <div className="space-y-6">
          <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <Stat label="Encaissements" value={money(t.collected)} hint={`Facturé : ${money(t.billed)}`} />
            <Stat label="Dépenses" value={money(t.expenses)} hint={`dont refacturées : ${money(t.rebilled_expenses)}`} />
            <Stat label="Résultat net" value={money(t.net)} tone={t.net < 0 ? "bad" : "good"} />
            <Stat label="Cautions détenues" value={money(data.deposits.total)} hint="Hors caisse, à restituer un jour" />
          </div>

          <Card title="Résultat par mois">
            <div className="space-y-3">
              {data.months.map((m) => (
                <div key={m.month} className="grid grid-cols-[90px_1fr_auto] items-center gap-3 text-sm sm:grid-cols-[130px_1fr_130px]">
                  <span className="text-slate-600">{m.label}</span>
                  <div className="space-y-1">
                    <div className="h-2 rounded-full bg-emerald-500" style={{ width: `${(m.collected / maxBar) * 100}%` }} title={`Encaissé ${money(m.collected)}`} />
                    <div className="h-2 rounded-full bg-red-400" style={{ width: `${(m.expenses / maxBar) * 100}%` }} title={`Dépensé ${money(m.expenses)}`} />
                  </div>
                  <span className="text-right font-semibold">{signed(m.net)}</span>
                </div>
              ))}
              <p className="flex gap-4 pt-1 text-xs text-slate-500"><span className="flex items-center gap-1"><i className="h-2 w-3 rounded bg-emerald-500" />Encaissé</span><span className="flex items-center gap-1"><i className="h-2 w-3 rounded bg-red-400" />Dépensé</span></p>
            </div>
          </Card>

          <Card title="Rentabilité par logement">
            <p className="mb-3 text-xs text-slate-500">Les dépenses communes d&apos;un bien sont réparties entre ses logements au prorata du loyer. Les dépenses refacturées n&apos;y entrent pas.</p>
            <div className="space-y-5">
              {data.properties.map((p) => (
                <div key={p.id}>
                  <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-100 pb-1">
                    <p className="font-semibold text-slate-900">{p.name}</p>
                    <p className="text-sm text-slate-600">Encaissé {money(p.collected)} · Dépenses {money(p.expenses)} · Résultat <strong>{signed(p.net)}</strong></p>
                  </div>
                  <div className="overflow-x-auto">
                    <table className="w-full min-w-[560px] text-sm">
                      <thead className="text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr><th className="py-1.5 font-medium">Logement</th><th className="text-right font-medium">Loyer</th><th className="text-right font-medium">Encaissé</th><th className="text-right font-medium">Dépenses directes</th><th className="text-right font-medium">Part commune</th><th className="text-right font-medium">Résultat</th></tr>
                      </thead>
                      <tbody className="divide-y divide-slate-100">
                        {p.units.map((u) => (
                          <tr key={u.id}>
                            <td className="py-1.5">{u.label}</td>
                            <td className="text-right tabular-nums text-slate-500">{money(u.rent)}</td>
                            <td className="text-right tabular-nums">{money(u.collected)}</td>
                            <td className="text-right tabular-nums">{money(u.direct_expenses)}</td>
                            <td className="text-right tabular-nums">{money(u.common_share)}</td>
                            <td className="text-right font-semibold">{signed(u.net)}{u.margin !== null && <span className="ml-1 text-xs font-normal text-slate-400">({u.margin} %)</span>}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              ))}
            </div>
          </Card>

          <div className="grid gap-6 lg:grid-cols-2">
            <Card title="Dépenses par catégorie">
              {!data.categories.length ? <p className="text-sm text-slate-500">Aucune dépense sur la période.</p> : (
                <ul className="space-y-2 text-sm">
                  {data.categories.map((c) => (
                    <li key={c.category} className="flex justify-between gap-2">
                      <span>{c.category}{c.rebilled > 0 && <span className="ml-1 text-xs text-violet-700">(dont {money(c.rebilled)} refacturés)</span>}</span>
                      <span className="font-medium tabular-nums">{money(c.amount)}</span>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
            <Card title="Budgets : prévu / réalisé">
              {!data.budgets.length ? <p className="text-sm text-slate-500">Aucun budget sur la période.</p> : (
                <ul className="space-y-2 text-sm">
                  {data.budgets.map((b) => (
                    <li key={b.id} className="flex justify-between gap-2">
                      <span>{b.category.name} <span className="text-xs text-slate-400">{b.property.name} · {b.period_label}</span></span>
                      <span className={cn("whitespace-nowrap font-medium tabular-nums", b.percent >= 100 ? "text-red-700" : b.percent >= 80 ? "text-amber-700" : "")}>{money(b.spent)} / {money(b.amount)}</span>
                    </li>
                  ))}
                </ul>
              )}
            </Card>
          </div>

          <Card title={`Cautions détenues — ${money(data.deposits.total)}`}>
            {!data.deposits.items.length ? <p className="text-sm text-slate-500">Aucune caution détenue.</p> : (
              <ul className="divide-y divide-slate-100 text-sm">
                {data.deposits.items.map((d) => (
                  <li key={d.lease_id} className="flex justify-between gap-2 py-2">
                    <span>{d.tenant} <span className="text-xs text-slate-400">{d.property} — {d.unit} · depuis le {date(d.since)}</span></span>
                    <span className="font-medium tabular-nums">{money(d.amount)}</span>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        </div>
      )}
    </>
  );
}
