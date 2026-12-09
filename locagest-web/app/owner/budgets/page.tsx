"use client";

import { useState } from "react";
import { useForm } from "react-hook-form";
import { Plus, Trash2 } from "lucide-react";
import { useApi } from "@/hooks/useApi";
import { api, qs } from "@/lib/api";
import { money } from "@/lib/format";
import { applyServerErrors, errorMessage } from "@/lib/forms";
import { cn } from "@/lib/cn";
import { Alert, Button, Card, Empty, Field, Input, Loading, Modal, PageHeader, Select, Stat } from "@/components/ui";
import type { Budget, ExpenseCategory, Paginated, Property } from "@/types";

const MONTHS = ["Janvier", "Février", "Mars", "Avril", "Mai", "Juin", "Juillet", "Août", "Septembre", "Octobre", "Novembre", "Décembre"];
type Form = { property_id: string; category_id: string; month: string; amount: number };

function Bar({ percent }: { percent: number }) {
  const tone = percent >= 100 ? "bg-red-500" : percent >= 80 ? "bg-amber-500" : "bg-emerald-500";
  return (
    <div className="h-2 w-full overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100}>
      <div className={cn("h-full rounded-full transition-all", tone)} style={{ width: `${Math.min(100, percent)}%` }} />
    </div>
  );
}

// F111 : budget annuel ou mensuel par bien et par catégorie ; prévu / réalisé ; alertes à 80 % et 100 %.
export default function BudgetsPage() {
  const year = new Date().getFullYear();
  const [f, setF] = useState({ year: String(year), property: "" });
  const { data, loading, error, reload } = useApi<{ year: number; data: Budget[]; totals: { amount: number; spent: number } }>(`/budgets${qs(f)}`);
  const properties = useApi<Paginated<Property>>("/properties?per_page=200");
  const categories = useApi<{ data: ExpenseCategory[] }>("/expense-categories");
  const [open, setOpen] = useState(false);
  const [msg, setMsg] = useState("");
  const [formError, setFormError] = useState("");
  const form = useForm<Form>({ defaultValues: { month: "" } });

  const openForm = (b?: Budget) => {
    setFormError("");
    form.reset(b
      ? { property_id: String(b.property.id), category_id: String(b.category.id), month: b.month ? String(b.month) : "", amount: b.amount }
      : { property_id: f.property || String(properties.data?.data[0]?.id ?? ""), category_id: "", month: "", amount: undefined as unknown as number });
    setOpen(true);
  };

  const submit = async (v: Form) => {
    setFormError("");
    try {
      await api.post("/budgets", { property_id: Number(v.property_id), category_id: Number(v.category_id), year: Number(f.year), month: v.month ? Number(v.month) : null, amount: Number(v.amount) });
      setOpen(false);
      reload();
    } catch (e) {
      setFormError(applyServerErrors(e, form.setError));
    }
  };

  const remove = async (b: Budget) => {
    if (!confirm(`Supprimer le budget « ${b.category.name} » (${b.period_label}) de ${b.property.name} ?`)) return;
    try {
      await api.delete(`/budgets/${b.id}`);
      reload();
    } catch (e) {
      setMsg(errorMessage(e));
    }
  };

  const totals = data?.totals;
  const overall = totals && totals.amount ? Math.floor((totals.spent * 100) / totals.amount) : 0;

  return (
    <>
      <PageHeader title="Budgets" subtitle="Prévu / réalisé par bien et par catégorie. Vous êtes prévenu à 80 % puis à 100 %." actions={<Button onClick={() => openForm()}><Plus className="h-4 w-4" />Nouveau budget</Button>} />
      <div className="mb-4 grid grid-cols-2 gap-2 sm:flex">
        <Select value={f.year} onChange={(e) => setF({ ...f, year: e.target.value })} className="sm:w-32" aria-label="Année">
          {[year - 1, year, year + 1].map((y) => <option key={y} value={y}>{y}</option>)}
        </Select>
        <Select value={f.property} onChange={(e) => setF({ ...f, property: e.target.value })} className="sm:w-60" aria-label="Bien">
          <option value="">Tous les biens</option>
          {properties.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </Select>
      </div>
      <Alert>{msg}</Alert>
      {loading && !data ? <Loading /> : error ? <Alert>{error}</Alert> : !data?.data.length ? (
        <Empty title={`Aucun budget pour ${f.year}.`}><Button onClick={() => openForm()}>Créer un budget</Button></Empty>
      ) : (
        <div className="space-y-4">
          <div className="grid gap-3 sm:grid-cols-3">
            <Stat label="Prévu" value={money(totals?.amount)} />
            <Stat label="Réalisé" value={money(totals?.spent)} tone={overall >= 100 ? "bad" : overall >= 80 ? "warn" : "default"} hint={`${overall} % du prévu`} />
            <Stat label="Reste" value={money((totals?.amount ?? 0) - (totals?.spent ?? 0))} tone={(totals?.amount ?? 0) - (totals?.spent ?? 0) < 0 ? "bad" : "good"} />
          </div>
          <div className="grid gap-3 md:grid-cols-2">
            {data.data.map((b) => (
              <Card key={b.id}>
                <div className="flex items-start justify-between gap-2">
                  <button onClick={() => openForm(b)} className="min-w-0 text-left">
                    <p className="font-semibold text-slate-900">{b.category.name}</p>
                    <p className="text-xs text-slate-500">{b.property.name} · {b.period_label}</p>
                  </button>
                  <button onClick={() => remove(b)} className="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label="Supprimer"><Trash2 className="h-4 w-4" /></button>
                </div>
                <div className="mt-3"><Bar percent={b.percent} /></div>
                <div className="mt-2 flex justify-between text-sm">
                  <span className="tabular-nums text-slate-700">{money(b.spent)} <span className="text-slate-400">/ {money(b.amount)}</span></span>
                  <span className={cn("font-semibold tabular-nums", b.percent >= 100 ? "text-red-700" : b.percent >= 80 ? "text-amber-700" : "text-emerald-700")}>{b.percent} %</span>
                </div>
                {b.remaining < 0 && <p className="mt-1 text-xs font-medium text-red-600">Dépassement de {money(-b.remaining)}</p>}
              </Card>
            ))}
          </div>
        </div>
      )}

      <Modal open={open} onClose={() => setOpen(false)} title={`Budget ${f.year}`}>
        <form onSubmit={form.handleSubmit(submit)} className="space-y-4" noValidate>
          <Alert>{formError}</Alert>
          <Field label="Bien" error={form.formState.errors.property_id?.message} required>
            <Select {...form.register("property_id", { required: "Choisissez le bien." })}>
              <option value="">— Choisir —</option>
              {properties.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </Select>
          </Field>
          <Field label="Catégorie" error={form.formState.errors.category_id?.message} required>
            <Select {...form.register("category_id", { required: "Choisissez la catégorie." })}>
              <option value="">— Choisir —</option>
              {categories.data?.data.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </Select>
          </Field>
          <div className="grid grid-cols-2 gap-3">
            <Field label="Période" hint="Annuel ou un mois précis">
              <Select {...form.register("month")}>
                <option value="">Toute l&apos;année</option>
                {MONTHS.map((m, i) => <option key={m} value={i + 1}>{m}</option>)}
              </Select>
            </Field>
            <Field label="Montant prévu (FCFA)" error={form.formState.errors.amount?.message} required>
              <Input type="number" min={1} {...form.register("amount", { required: "Indiquez le montant." })} />
            </Field>
          </div>
          <p className="text-xs text-slate-500">Un budget existant pour ce bien, cette catégorie et cette période est mis à jour.</p>
          <Button type="submit" loading={form.formState.isSubmitting} className="w-full">Enregistrer</Button>
        </form>
      </Modal>
    </>
  );
}
