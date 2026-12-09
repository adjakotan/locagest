"use client";

import { Suspense, useState } from "react";
import { useSearchParams } from "next/navigation";
import Link from "next/link";
import { useApi } from "@/hooks/useApi";
import { api, download, qs } from "@/lib/api";
import { date, money } from "@/lib/format";
import { errorMessage } from "@/lib/forms";
import { usePerms } from "@/lib/perms";
import { Check, Plus, X } from "lucide-react";
import { Alert, Badge, Button, Cell, Empty, Input, LinkButton, Loading, Modal, PageHeader, Pagination, Row, Select, Table } from "@/components/ui";
import type { Expense, ExpenseCategory, Paginated, Property } from "@/types";

const STATUSES = [
  { value: "", label: "Tous les statuts" },
  { value: "pending", label: "En attente de validation" },
  { value: "approved", label: "Validées" },
  { value: "rejected", label: "Refusées" },
  { value: "cancelled", label: "Annulées" },
];

function ExpensesView() {
  const params = useSearchParams();
  const [f, setF] = useState({ property: "", category: "", month: "", status: params.get("status") ?? "", page: 1 });
  const { data, loading, error, reload } = useApi<Paginated<Expense>>(`/expenses${qs(f)}`);
  const pending = useApi<Paginated<Expense>>("/expenses?status=pending&per_page=1");
  const properties = useApi<Paginated<Property>>("/properties?per_page=200");
  const categories = useApi<{ data: ExpenseCategory[] }>("/expense-categories");
  const { can } = usePerms();
  const [msg, setMsg] = useState(params.get("created") === "pending" ? "pending" : "");
  const [detail, setDetail] = useState<Expense | null>(null);
  const [busy, setBusy] = useState<number | null>(null);

  const refresh = () => { reload(); pending.reload(); };

  const act = async (e: Expense, action: "approve" | "reject" | "cancel") => {
    let body: Record<string, string> = {};
    if (action === "cancel") {
      const reason = prompt(`Annuler la dépense de ${money(e.amount)} ? L'argent reviendra dans la ${e.funded_from_label.toLowerCase()}.\nMotif :`);
      if (!reason) return;
      body = { reason };
    } else if (action === "reject") {
      const reason = prompt(`Refuser la dépense de ${money(e.amount)} ?\nMotif (facultatif) :`);
      if (reason === null) return;
      body = { reason };
    } else if (!confirm(`Valider la dépense de ${money(e.amount)} ? Elle sera payée par la ${e.funded_from_label.toLowerCase()}.`)) {
      return;
    }
    setBusy(e.id);
    setMsg("");
    try {
      await api.post(`/expenses/${e.id}/${action}`, body);
      setDetail(null);
      refresh();
    } catch (err) {
      setMsg(errorMessage(err));
    } finally {
      setBusy(null);
    }
  };

  const openDetail = async (e: Expense) => {
    try {
      setDetail((await api.get<{ data: Expense }>(`/expenses/${e.id}`)).data);
    } catch (err) {
      setMsg(errorMessage(err));
    }
  };

  const pendingCount = pending.data?.meta?.total ?? 0;

  return (
    <>
      <PageHeader
        title="Dépenses"
        subtitle="Réparations, entretien, charges… payées depuis la caisse du bien"
        actions={can("can_record_expenses") && <LinkButton href="/owner/expenses/new"><Plus className="h-4 w-4" />Saisir une dépense</LinkButton>}
      />
      {msg === "pending" ? (
        <div className="mb-4"><Alert kind="info">Dépense enregistrée « en attente » : elle dépasse le seuil de validation. Le propriétaire a été prévenu.</Alert></div>
      ) : msg && <div className="mb-4"><Alert>{msg}</Alert></div>}
      {pendingCount > 0 && f.status !== "pending" && (
        <button onClick={() => setF({ ...f, status: "pending", page: 1 })} className="mb-4 flex w-full items-center justify-between rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-left text-sm text-amber-900 hover:bg-amber-100">
          <span><strong>{pendingCount}</strong> dépense(s) en attente de validation</span>
          <span className="font-medium">Voir →</span>
        </button>
      )}
      <div className="mb-4 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
        <Select value={f.status} onChange={(e) => setF({ ...f, status: e.target.value, page: 1 })} className="sm:w-56" aria-label="Statut">
          {STATUSES.map((s) => <option key={s.value} value={s.value}>{s.label}</option>)}
        </Select>
        <Select value={f.property} onChange={(e) => setF({ ...f, property: e.target.value, page: 1 })} className="sm:w-52" aria-label="Bien">
          <option value="">Tous les biens</option>
          {properties.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </Select>
        <Select value={f.category} onChange={(e) => setF({ ...f, category: e.target.value, page: 1 })} className="sm:w-52" aria-label="Catégorie">
          <option value="">Toutes les catégories</option>
          {categories.data?.data.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
        </Select>
        <Input type="month" value={f.month} onChange={(e) => setF({ ...f, month: e.target.value, page: 1 })} className="sm:w-44" aria-label="Mois" />
      </div>
      {loading && !data ? <Loading /> : error ? <Alert>{error}</Alert> : !data?.data.length ? <Empty title={f.status === "pending" ? "Aucune dépense en attente." : "Aucune dépense enregistrée."} /> : (
        <>
          <Table head={["Date", "Bien / logement", "Catégorie", "Description", "Payé par", "Montant", "Statut", ""]}>
            {data.data.map((e) => (
              <Row key={e.id} onClick={() => openDetail(e)}>
                <Cell>{date(e.spent_at)}</Cell>
                <Cell label="Bien" className="font-medium">{e.property?.name}{e.unit ? ` — ${e.unit.label}` : <span className="text-xs font-normal text-slate-400"> (parties communes)</span>}</Cell>
                <Cell label="Catégorie">{e.category?.name}</Cell>
                <Cell label="Description" className="text-slate-600">
                  {e.description || "—"}
                  {e.supplier && <span className="block text-xs text-slate-400">{e.supplier}</span>}
                  {e.rebill_mode !== "none" && <span className="mt-0.5 block text-xs font-medium text-violet-700">Refacturée · {e.rebill_mode_label.toLowerCase()}</span>}
                  {e.recorded_by && <span className="block text-xs text-slate-400">Saisie par {e.recorded_by.name}</span>}
                </Cell>
                <Cell label="Payé par">{e.funded_from_label}</Cell>
                <Cell label="Montant" className="font-semibold tabular-nums">{money(e.amount)}</Cell>
                <Cell><Badge status={e.status}>{e.status_label}</Badge></Cell>
                <Cell>
                  <div className="flex flex-wrap gap-1" onClick={(ev) => ev.stopPropagation()}>
                    {e.can_approve && (
                      <>
                        <Button variant="success" className="px-2 py-1" loading={busy === e.id} onClick={() => act(e, "approve")}><Check className="h-4 w-4" />Valider</Button>
                        <Button variant="ghostDanger" className="px-2 py-1" onClick={() => act(e, "reject")}>Refuser</Button>
                      </>
                    )}
                    {e.has_receipt && <Button variant="ghost" className="px-2 py-1" onClick={() => download(`/expenses/${e.id}/receipt`, undefined, true)}>Reçu</Button>}
                    {e.status === "approved" && can("can_record_expenses", e.property?.id) && <Button variant="ghostDanger" className="px-2 py-1" onClick={() => act(e, "cancel")}>Annuler</Button>}
                  </div>
                </Cell>
              </Row>
            ))}
          </Table>
          <Pagination meta={data.meta} onPage={(page) => setF({ ...f, page })} />
        </>
      )}

      <Modal open={!!detail} onClose={() => setDetail(null)} title="Détail de la dépense">
        {detail && (
          <div className="space-y-4 text-sm">
            <div className="flex items-start justify-between gap-3">
              <div>
                <p className="text-2xl font-bold tabular-nums text-slate-900">{money(detail.amount)}</p>
                <p className="text-slate-500">{detail.category?.name} · {date(detail.spent_at)}</p>
              </div>
              <Badge status={detail.status}>{detail.status_label}</Badge>
            </div>
            <dl className="grid grid-cols-2 gap-x-4 gap-y-2">
              <dt className="text-slate-500">Bien</dt><dd>{detail.property?.name}{detail.unit ? ` — ${detail.unit.label}` : " (parties communes)"}</dd>
              <dt className="text-slate-500">Payée par</dt><dd>{detail.funded_from_label} · {detail.method_label}</dd>
              {detail.supplier && <><dt className="text-slate-500">Fournisseur</dt><dd>{detail.supplier}</dd></>}
              {detail.description && <><dt className="text-slate-500">Description</dt><dd>{detail.description}</dd></>}
              <dt className="text-slate-500">Saisie par</dt><dd>{detail.recorded_by?.name ?? "—"}</dd>
              {detail.approved_by && <><dt className="text-slate-500">{detail.status === "rejected" ? "Refusée par" : "Validée par"}</dt><dd>{detail.approved_by.name}</dd></>}
              {detail.maintenance_request && <><dt className="text-slate-500">Signalement</dt><dd>{detail.maintenance_request.title}</dd></>}
              {detail.reject_reason && <><dt className="text-slate-500">Motif du refus</dt><dd>{detail.reject_reason}</dd></>}
              {detail.cancel_reason && <><dt className="text-slate-500">Motif d&apos;annulation</dt><dd>{detail.cancel_reason}</dd></>}
            </dl>
            {detail.rebill_mode !== "none" && (
              <div className="rounded-lg bg-violet-50 p-3">
                <p className="mb-2 font-medium text-violet-900">Refacturation : {detail.rebill_mode_label.toLowerCase()}</p>
                {!detail.rebill_shares?.length ? <p className="text-violet-800">Les parts seront calculées à la validation.</p> : (
                  <ul className="space-y-1">
                    {detail.rebill_shares.map((s) => (
                      <li key={s.id} className="flex justify-between gap-2">
                        <span>{s.tenant} <span className="text-slate-500">({s.unit})</span></span>
                        <span className="whitespace-nowrap tabular-nums">
                          {money(s.amount)}{" "}
                          {s.invoice ? <Link className="text-xs text-brand-700 underline" href={`/owner/invoices/${s.invoice.id}`}>{s.invoice.number}</Link>
                            : <span className="text-xs text-slate-500">{s.status === "cancelled" ? "annulée" : "à facturer"}</span>}
                        </span>
                      </li>
                    ))}
                  </ul>
                )}
              </div>
            )}
            {detail.can_approve && (
              <div className="flex gap-2">
                <Button variant="success" className="flex-1" loading={busy === detail.id} onClick={() => act(detail, "approve")}><Check className="h-4 w-4" />Valider</Button>
                <Button variant="secondary" className="flex-1" onClick={() => act(detail, "reject")}><X className="h-4 w-4" />Refuser</Button>
              </div>
            )}
          </div>
        )}
      </Modal>
    </>
  );
}

export default function ExpensesPage() {
  return <Suspense fallback={<Loading />}><ExpensesView /></Suspense>;
}
