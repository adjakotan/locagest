"use client";

import { useState } from "react";
import { useApi } from "@/hooks/useApi";
import { qs } from "@/lib/api";
import { money } from "@/lib/format";
import { FileUp, Plus } from "lucide-react";
import { FileImport } from "@/components/forms/FileImport";
import { Alert, Badge, Button, Cell, Empty, Input, LinkButton, Loading, Modal, PageHeader, Pagination, Row, Table } from "@/components/ui";
import type { Paginated, Tenant } from "@/types";
import { usePerms } from "@/lib/perms";

// F21 : recherche par nom ou téléphone.
export default function TenantsPage() {
  const { can, isOwner } = usePerms();
  const [importOpen, setImportOpen] = useState(false);
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const { data, loading, error, reload } = useApi<Paginated<Tenant>>(`/tenants${qs({ search, page })}`);

  return (
    <>
      <PageHeader title="Locataires" actions={
        <>
          {isOwner && <Button variant="secondary" onClick={() => setImportOpen(true)}><FileUp className="h-4 w-4" />Importer</Button>}
          {can("can_manage_leases") && <LinkButton href="/owner/tenants/new"><Plus className="h-4 w-4" />Nouveau locataire</LinkButton>}
        </>
      } />
      <Modal open={importOpen} onClose={() => setImportOpen(false)} title="Importer des locataires">
        <FileImport
          endpoint="/tenants/import"
          templateName="modele-locataires.csv"
          template={"nom;telephone;email;piece;contact d'urgence\nAïcha Dossou;+229 96 11 22 33;aicha@example.com;;\nJean Hounkpatin;+229 95 44 55 66;;CNI 123456;+229 97 00 00 00\n"}
          columns={<>Colonnes : <code className="rounded bg-slate-100 px-1">nom ; telephone</code> (obligatoires), puis <code className="rounded bg-slate-100 px-1">email ; piece ; contact d&apos;urgence</code> (facultatifs). Un téléphone déjà enregistré est ignoré.</>}
          renderRow={(r) => <><span>{String(r.full_name)}</span><span className="text-slate-500">{String(r.phone)}</span></>}
          onDone={() => { setImportOpen(false); reload(); }}
        />
      </Modal>
      <Input placeholder="Rechercher par nom ou téléphone…" value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} className="mb-4 sm:max-w-sm" />
      {loading && !data ? <Loading /> : error ? <Alert>{error}</Alert> : !data?.data.length ? (
        <Empty title={search ? "Aucun locataire trouvé." : "Aucun locataire enregistré."}>{!search && can("can_manage_leases") && <LinkButton href="/owner/tenants/new">Ajouter un locataire</LinkButton>}</Empty>
      ) : (
        <>
          <Table head={["Nom", "Téléphone", "Logement", "Solde dû", "Compte"]}>
            {data.data.map((t) => (
              <Row key={t.id} href={`/owner/tenants/${t.id}`}>
                <Cell className="font-medium text-slate-800">{t.full_name}</Cell>
                <Cell label="Tél.">{t.phone}</Cell>
                <Cell label="Logement">{t.active_lease ? `${t.active_lease.unit?.label} — ${t.active_lease.unit?.property?.name}` : <span className="text-slate-400">Aucun bail en cours</span>}</Cell>
                <Cell label="Solde dû" className={(t.balance_due ?? 0) > 0 ? "font-semibold tabular-nums text-red-700" : "tabular-nums"}>{money(t.balance_due)}</Cell>
                <Cell label="Compte">{t.has_account ? <Badge status="confirmed">Actif</Badge> : t.invitation_pending ? <Badge status="pending">Invité</Badge> : <span className="text-slate-400">—</span>}</Cell>
              </Row>
            ))}
          </Table>
          <Pagination meta={data.meta} onPage={setPage} />
        </>
      )}
    </>
  );
}
