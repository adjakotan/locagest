"use client";

import { useState } from "react";
import { useForm } from "react-hook-form";
import { Mail, Plus, Trash2, UserCog } from "lucide-react";
import { useApi } from "@/hooks/useApi";
import { api } from "@/lib/api";
import { date } from "@/lib/format";
import { applyServerErrors, errorMessage } from "@/lib/forms";
import { Alert, Badge, Button, Card, Empty, Field, Input, Loading, Modal, PageHeader, Select } from "@/components/ui";
import { PERMISSION_LABELS, type Paginated, type Permission, type Property } from "@/types";

type Perms = Record<Permission, boolean>;
interface Overview {
  managers: { id: number; name: string; email: string; phone: string | null; properties: ({ property_id: number; name: string } & Perms)[] }[];
  invitations: ({ id: number; email: string; name: string | null; property: { id: number; name: string }; expires_at: string; expired: boolean } & Perms)[];
}
type InviteForm = { property_id: string; email: string; name: string } & Perms;

const PERMS = Object.keys(PERMISSION_LABELS) as Permission[];

function PermChips({ p }: { p: Perms }) {
  const on = PERMS.filter((k) => p[k]);
  return (
    <div className="flex flex-wrap gap-1">
      {on.length ? on.map((k) => <span key={k} className="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-medium text-brand-700 ring-1 ring-inset ring-brand-600/20">{PERMISSION_LABELS[k]}</span>)
        : <span className="text-xs text-slate-500">Consultation seule</span>}
    </div>
  );
}

// F06–F08 : inviter un gestionnaire, lui attribuer des biens, régler ses permissions par bien, le retirer.
export default function ManagersPage() {
  const { data, loading, error, reload } = useApi<Overview>("/managers");
  const properties = useApi<Paginated<Property>>("/properties?per_page=200");
  const [inviteOpen, setInviteOpen] = useState(false);
  const [edit, setEdit] = useState<{ managerId: number; managerName: string; propertyId: number; propertyName: string; perms: Perms } | null>(null);
  const [msg, setMsg] = useState<{ kind: "success" | "error"; text: string; url?: string | null } | null>(null);
  const [formError, setFormError] = useState("");
  const form = useForm<InviteForm>();

  const openInvite = (email = "", name = "") => {
    setFormError("");
    form.reset({ property_id: String(properties.data?.data[0]?.id ?? ""), email, name, can_record_payments: true, can_record_expenses: false, can_manage_leases: false, can_handle_maintenance: true });
    setInviteOpen(true);
  };

  const invite = async (v: InviteForm) => {
    setFormError("");
    try {
      const res = await api.post<{ message: string; url: string | null }>(`/properties/${v.property_id}/managers`, v);
      setInviteOpen(false);
      setMsg({ kind: "success", text: res.message, url: res.url });
      reload();
    } catch (e) {
      setFormError(applyServerErrors(e, form.setError));
    }
  };

  const savePerms = async () => {
    if (!edit) return;
    try {
      await api.put(`/properties/${edit.propertyId}/managers/${edit.managerId}`, edit.perms);
      setEdit(null);
      reload();
    } catch (e) {
      setMsg({ kind: "error", text: errorMessage(e) });
    }
  };

  const removeFrom = async (managerId: number, name: string, propertyId: number, propertyName: string) => {
    if (!confirm(`Retirer ${propertyName} à ${name} ? Ses saisies passées restent dans l'historique.`)) return;
    try {
      await api.delete(`/properties/${propertyId}/managers/${managerId}`);
      setEdit(null);
      reload();
    } catch (e) {
      setMsg({ kind: "error", text: errorMessage(e) });
    }
  };

  const cancelInvitation = async (id: number) => {
    if (!confirm("Annuler cette invitation ?")) return;
    try {
      await api.delete(`/manager-invitations/${id}`);
      reload();
    } catch (e) {
      setMsg({ kind: "error", text: errorMessage(e) });
    }
  };

  return (
    <>
      <PageHeader title="Gestionnaires" subtitle="Déléguez un ou plusieurs biens, avec des droits précis sur chacun." actions={<Button onClick={() => openInvite()}><Plus className="h-4 w-4" />Inviter un gestionnaire</Button>} />
      {msg && (
        <div className="mb-4">
          <Alert kind={msg.kind}>
            {msg.text}
            {msg.url && <span className="mt-1 block break-all text-xs">Lien (développement) : <a href={msg.url} className="underline">{msg.url}</a></span>}
          </Alert>
        </div>
      )}
      {loading && !data ? <Loading /> : error ? <Alert>{error}</Alert> : (
        <div className="space-y-6">
          {!data?.managers.length && !data?.invitations.length && (
            <Empty title="Aucun gestionnaire." icon={UserCog}>Un gestionnaire peut enregistrer les paiements, saisir les dépenses, gérer les baux ou les signalements des biens que vous lui confiez.</Empty>
          )}
          {data?.managers.map((m) => (
            <Card key={m.id} title={<span>{m.name} <span className="text-sm font-normal text-slate-500">· {m.email}{m.phone && ` · ${m.phone}`}</span></span>}
              action={<Button variant="secondary" className="px-3 py-1.5" onClick={() => openInvite(m.email, m.name)}>Attribuer un autre bien</Button>}>
              <ul className="divide-y divide-slate-100">
                {m.properties.map((p) => (
                  <li key={p.property_id} className="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                      <p className="text-sm font-medium text-slate-800">{p.name}</p>
                      <PermChips p={p} />
                    </div>
                    <div className="flex gap-1">
                      <Button variant="ghost" className="px-2 py-1" onClick={() => setEdit({ managerId: m.id, managerName: m.name, propertyId: p.property_id, propertyName: p.name, perms: Object.fromEntries(PERMS.map((k) => [k, p[k]])) as Perms })}>Permissions</Button>
                      <Button variant="ghostDanger" className="px-2 py-1" onClick={() => removeFrom(m.id, m.name, p.property_id, p.name)}>Retirer</Button>
                    </div>
                  </li>
                ))}
              </ul>
            </Card>
          ))}
          {!!data?.invitations.length && (
            <Card title="Invitations en attente">
              <ul className="divide-y divide-slate-100">
                {data.invitations.map((i) => (
                  <li key={i.id} className="flex flex-col gap-2 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div className="min-w-0">
                      <p className="flex items-center gap-2 text-sm font-medium text-slate-800"><Mail className="h-4 w-4 text-slate-400" />{i.name ? `${i.name} · ` : ""}{i.email}</p>
                      <p className="text-xs text-slate-500">{i.property.name} · {i.expired ? <Badge status="late">Expirée</Badge> : `valable jusqu'au ${date(i.expires_at)}`}</p>
                      <PermChips p={i} />
                    </div>
                    <div className="flex gap-1">
                      {i.expired && <Button variant="ghost" className="px-2 py-1" onClick={() => openInvite(i.email, i.name ?? "")}>Renvoyer</Button>}
                      <Button variant="ghostDanger" className="px-2 py-1" onClick={() => cancelInvitation(i.id)} aria-label="Annuler"><Trash2 className="h-4 w-4" /></Button>
                    </div>
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </div>
      )}

      <Modal open={inviteOpen} onClose={() => setInviteOpen(false)} title="Inviter un gestionnaire">
        <form onSubmit={form.handleSubmit(invite)} className="space-y-4" noValidate>
          <Alert>{formError}</Alert>
          <div className="grid gap-3 sm:grid-cols-2">
            <Field label="E-mail" error={form.formState.errors.email?.message} required><Input type="email" {...form.register("email", { required: "Indiquez l'e-mail." })} /></Field>
            <Field label="Nom"><Input {...form.register("name")} /></Field>
          </div>
          <Field label="Bien confié" error={form.formState.errors.property_id?.message} required>
            <Select {...form.register("property_id", { required: "Choisissez le bien." })}>
              {properties.data?.data.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}
            </Select>
          </Field>
          <fieldset>
            <legend className="mb-2 text-sm font-medium text-slate-700">Permissions sur ce bien</legend>
            <div className="grid gap-2 sm:grid-cols-2">
              {PERMS.map((k) => (
                <label key={k} className="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700"><input type="checkbox" {...form.register(k)} />{PERMISSION_LABELS[k]}</label>
              ))}
            </div>
            <p className="mt-2 text-xs text-slate-500">Sans permission, le gestionnaire peut seulement consulter. Les retraits, budgets et rapports restent réservés au propriétaire.</p>
          </fieldset>
          <Button type="submit" loading={form.formState.isSubmitting} className="w-full">Envoyer l&apos;invitation</Button>
        </form>
      </Modal>

      <Modal open={!!edit} onClose={() => setEdit(null)} title="Permissions">
        {edit && (
          <div className="space-y-4">
            <p className="text-sm text-slate-600"><strong>{edit.managerName}</strong> sur <strong>{edit.propertyName}</strong></p>
            <div className="grid gap-2 sm:grid-cols-2">
              {PERMS.map((k) => (
                <label key={k} className="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 text-sm text-slate-700">
                  <input type="checkbox" checked={edit.perms[k]} onChange={(e) => setEdit({ ...edit, perms: { ...edit.perms, [k]: e.target.checked } })} />
                  {PERMISSION_LABELS[k]}
                </label>
              ))}
            </div>
            <div className="flex gap-2">
              <Button className="flex-1" onClick={savePerms}>Enregistrer</Button>
              <Button variant="ghostDanger" onClick={() => removeFrom(edit.managerId, edit.managerName, edit.propertyId, edit.propertyName)}>Retirer le bien</Button>
            </div>
          </div>
        )}
      </Modal>
    </>
  );
}
