"use client";

import Link from "next/link";
import { useState } from "react";
import { useApi } from "@/hooks/useApi";
import { qs } from "@/lib/api";
import { date, money } from "@/lib/format";
import { Alert, Badge, Cell, Empty, LinkButton, Loading, PageHeader, Pagination, Row, Select, Table } from "@/components/ui";
import type { Paginated, Property } from "@/types";

interface Share {
  id: number; amount: number; status: "pending" | "billed" | "cancelled"; status_label: string;
  expense: { id: number; amount: number; category: string; description: string | null; spent_at: string; mode: string; property: string };
  tenant: string; unit: string; invoice: { id: number; number: string } | null;
}

const badge: Record<Share["status"], string> = { pending: "pending", billed: "paid", cancelled: "cancelled" };

// F106 / F107 / RG24 : parts de dépenses refacturées et leur passage sur les factures.
export default function RebillingPage() {
  const [f, setF] = useState({ status: "", property: "", page: 1 });
  const { data, loading, error } = useApi<Paginated<Share>>(`/rebill-shares${qs(f)}`);
  const properties = useApi<Paginated<Property>>("/properties?per_page=200");

  return (
    <>
      <PageHeader
        title="Refacturation"
        subtitle="Dépenses avancées pour les locataires (eau commune, dégâts…) et leur répartition sur les factures."
        actions={<LinkButton href="/owner/expenses/new" variant="secondary">Refacturer une dépense</LinkButton>}
      />
      <div className="mb-4"><Alert kind="info">Les parts « à facturer » s&apos;ajoutent automatiquement à la prochaine facture de chaque locataire. L&apos;arrondi au franc près va sur la dernière part, pour que la somme soit exactement égale à la dépense.</Alert></div>
      <div className="mb-4 grid grid-cols-2 gap-2 sm:flex">
        <Select value={f.status} onChange={(e) => setF({ ...f, status: e.target.value, page: 1 })} className="sm:w-48" aria-label="Statut">
          <option value="">Toutes les parts</option>
          <option value="pending">À facturer</option>
          <option value="billed">Facturées</option>
          <option value="cancelled">Annulées</option>
        </Select>
        <Select value={f.property} onChange={(e) => setF({ ...f, property: e.target.value, page: 1 })} className="sm:w-60" aria-label="Bien">
          <option value="">Tous les biens</option>
          {properties.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
        </Select>
      </div>
      {loading && !data ? <Loading /> : error ? <Alert>{error}</Alert> : !data?.data.length ? <Empty title="Aucune dépense refacturée." /> : (
        <>
          <Table head={["Dépense", "Locataire", "Part", "Facture", "Statut"]}>
            {data.data.map((s) => (
              <Row key={s.id}>
                <Cell className="font-medium">
                  {s.expense.description || s.expense.category}
                  <span className="block text-xs font-normal text-slate-400">{s.expense.property} · {date(s.expense.spent_at)} · total {money(s.expense.amount)}</span>
                </Cell>
                <Cell label="Locataire">{s.tenant} <span className="text-xs text-slate-400">({s.unit})</span></Cell>
                <Cell label="Part" className="font-semibold tabular-nums">{money(s.amount)}</Cell>
                <Cell label="Facture">{s.invoice ? <Link href={`/owner/invoices/${s.invoice.id}`} className="text-brand-700 hover:underline">{s.invoice.number}</Link> : "—"}</Cell>
                <Cell><Badge status={badge[s.status]}>{s.status_label}</Badge></Cell>
              </Row>
            ))}
          </Table>
          <Pagination meta={data.meta} onPage={(page) => setF({ ...f, page })} />
        </>
      )}
    </>
  );
}
