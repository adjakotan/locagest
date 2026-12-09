"use client";

import { useState } from "react";
import { useForm } from "react-hook-form";
import { Pencil, Plus, Trash2 } from "lucide-react";
import { useApi } from "@/hooks/useApi";
import { api } from "@/lib/api";
import { money, PAYMENT_METHODS } from "@/lib/format";
import { applyServerErrors, errorMessage } from "@/lib/forms";
import { Alert, Badge, Button, Cell, Empty, Field, Input, Loading, Modal, PageHeader, Row, Select, Table } from "@/components/ui";
import type { ExpenseCategory, Paginated, Property, RecurringExpense } from "@/types";

type Form = { property_id: string; unit_id: string; category_id: string; amount: number; day_of_month: number; method: string; funded_from: "main" | "reserve"; supplier: string; description: string; active: boolean };

// F116 : dépenses récurrentes (ex. salaire du gardien) préparées chaque mois, à valider.
export default function RecurringPage() {
  const { data, loading, error, reload } = useApi<{ data: RecurringExpense[] }>("/recurring-expenses");
  const properties = useApi<Paginated<Property>>("/properties?per_page=200");
  const categories = useApi<{ data: ExpenseCategory[] }>("/expense-categories");
  const [editing, setEditing] = useState<RecurringExpense | "new" | null>(null);
  const [msg, setMsg] = useState("");
  const [formError, setFormError] = useState("");
  const form = useForm<Form>();
  const propertyId = form.watch("property_id");
  const property = useApi<{ data: Property }>(editing && propertyId ? `/properties/${propertyId}` : null);

  const open = (r?: RecurringExpense) => {
    setFormError("");
    form.reset(r ? {
      property_id: String(r.property.id), unit_id: r.unit ? String(r.unit.id) : "", category_id: String(r.category.id), amount: r.amount,
      day_of_month: r.day_of_month, method: r.method, funded_from: r.funded_from, supplier: r.supplier ?? "", description: r.description ?? "", active: r.active,
    } : { property_id: String(properties.data?.data[0]?.id ?? ""), unit_id: "", category_id: "", day_of_month: 28, method: "cash", funded_from: "main", supplier: "", description: "", active: true, amount: undefined as unknown as number });
    setEditing(r ?? "new");
  };

  const submit = async (v: Form) => {
    setFormError("");
    const body = { ...v, property_id: Number(v.property_id), unit_id: v.unit_id ? Number(v.unit_id) : null, category_id: Number(v.category_id), amount: Number(v.amount), day_of_month: Number(v.day_of_month) };
    try {
      if (editing === "new") await api.post("/recurring-expenses", body);
      else if (editing) await api.put(`/recurring-expenses/${editing.id}`, body);
      setEditing(null);
      reload();
    } catch (e) {
      setFormError(applyServerErrors(e, form.setError));
    }
  };

  const remove = async (r: RecurringExpense) => {
    if (!confirm(`Supprimer « ${r.description || r.category.name} » ? Les dépenses déjà préparées restent.`)) return;
    try {
      await api.delete(`/recurring-expenses/${r.id}`);
      reload();
    } catch (e) {
      setMsg(errorMessage(e));
    }
  };

  const total = data?.data.filter((r) => r.active).reduce((s, r) => s + r.amount, 0) ?? 0;

  return (
    <>
      <PageHeader
        title="Dépenses récurrentes"
        subtitle="Préparées automatiquement chaque mois au jour choisi, en attente de votre validation."
        actions={<Button onClick={() => open()}><Plus className="h-4 w-4" />Ajouter</Button>}
      />
      <Alert>{msg}</Alert>
      {loading && !data ? <Loading /> : error ? <Alert>{error}</Alert> : !data?.data.length ? (
        <Empty title="Aucune dépense récurrente.">Ex. salaire du gardien, abonnement d&apos;entretien, ramassage des ordures.</Empty>
      ) : (
        <>
          <p className="mb-3 text-sm text-slate-600">Total mensuel prévu : <strong className="tabular-nums">{money(total)}</strong> (pris en compte dans la prévision de trésorerie)</p>
          <Table head={["Libellé", "Bien", "Jour", "Payé par", "Montant", "Dernière", "Statut", ""]}>
            {data.data.map((r) => (
              <Row key={r.id}>
                <Cell className="font-medium">{r.description || r.category.name}<span className="block text-xs font-normal text-slate-400">{r.category.name}{r.supplier && ` · ${r.supplier}`}</span></Cell>
                <Cell label="Bien">{r.property.name}{r.unit && ` — ${r.unit.label}`}</Cell>
                <Cell label="Jour">le {r.day_of_month}</Cell>
                <Cell label="Payé par">{r.funded_from_label}</Cell>
                <Cell label="Montant" className="font-semibold tabular-nums">{money(r.amount)}</Cell>
                <Cell label="Dernière préparation">{r.last_generated_period ?? "—"}</Cell>
                <Cell><Badge status={r.active ? "approved" : "ended"}>{r.active ? "Active" : "Suspendue"}</Badge></Cell>
                <Cell>
                  <div className="flex gap-1">
                    <Button variant="ghost" className="px-2 py-1" onClick={() => open(r)} aria-label="Modifier"><Pencil className="h-4 w-4" /></Button>
                    <Button variant="ghostDanger" className="px-2 py-1" onClick={() => remove(r)} aria-label="Supprimer"><Trash2 className="h-4 w-4" /></Button>
                  </div>
                </Cell>
              </Row>
            ))}
          </Table>
        </>
      )}

      <Modal open={!!editing} onClose={() => setEditing(null)} title={editing === "new" ? "Nouvelle dépense récurrente" : "Modifier la dépense récurrente"}>
        <form onSubmit={form.handleSubmit(submit)} className="space-y-4" noValidate>
          <Alert>{formError}</Alert>
          <Field label="Libellé" hint="Ex. Salaire du gardien"><Input {...form.register("description")} /></Field>
          <div className="grid grid-cols-2 gap-3">
            <Field label="Bien" error={form.formState.errors.property_id?.message} required>
              <Select {...form.register("property_id", { required: "Choisissez le bien." })}>
                {properties.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
              </Select>
            </Field>
            <Field label="Logement">
              <Select {...form.register("unit_id")}>
                <option value="">Parties communes</option>
                {property.data?.data.units?.map((u) => <option key={u.id} value={u.id}>{u.label}</option>)}
              </Select>
            </Field>
          </div>
          <Field label="Catégorie" error={form.formState.errors.category_id?.message} required>
            <Select {...form.register("category_id", { required: "Choisissez la catégorie." })}>
              <option value="">— Choisir —</option>
              {categories.data?.data.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </Select>
          </Field>
          <div className="grid grid-cols-2 gap-3">
            <Field label="Montant (FCFA)" error={form.formState.errors.amount?.message} required><Input type="number" min={1} {...form.register("amount", { required: "Indiquez le montant." })} /></Field>
            <Field label="Jour du mois (1–28)" error={form.formState.errors.day_of_month?.message} required><Input type="number" min={1} max={28} {...form.register("day_of_month")} /></Field>
            <Field label="Moyen de paiement"><Select {...form.register("method")}>{PAYMENT_METHODS.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}</Select></Field>
            <Field label="Payée par"><Select {...form.register("funded_from")}><option value="main">Caisse principale</option><option value="reserve">Réserve</option></Select></Field>
          </div>
          <Field label="Fournisseur"><Input {...form.register("supplier")} /></Field>
          <label className="flex items-center gap-2 text-sm text-slate-700"><input type="checkbox" {...form.register("active")} /> Active (préparée chaque mois)</label>
          <Button type="submit" loading={form.formState.isSubmitting} className="w-full">Enregistrer</Button>
        </form>
      </Modal>
    </>
  );
}
