"use client";

import { useState } from "react";
import { Download } from "lucide-react";
import { api, ApiError } from "@/lib/api";
import { money } from "@/lib/format";
import { Alert, Button, Field, Input } from "@/components/ui";

const TEMPLATE = "﻿libelle;type;loyer\nChambre 1;chambre;35000\nChambre 2;chambre;35000\nAppartement A1;appartement;120000\nBoutique 1;boutique;50000\n";

// F15 : import de logements depuis un fichier CSV ou Excel (tout ou rien).
export function UnitImport({ propertyId, onDone }: { propertyId: number; onDone: () => void }) {
  const [file, setFile] = useState<File | null>(null);
  const [errors, setErrors] = useState<string[]>([]);
  const [done, setDone] = useState<{ created: number; rows: { label: string; type_label: string; default_rent: number }[] } | null>(null);
  const [busy, setBusy] = useState(false);

  const template = () => {
    const url = URL.createObjectURL(new Blob([TEMPLATE], { type: "text/csv;charset=utf-8" }));
    const a = document.createElement("a");
    a.href = url;
    a.download = "modele-logements.csv";
    a.click();
    URL.revokeObjectURL(url);
  };

  const submit = async () => {
    if (!file) return;
    setBusy(true);
    setErrors([]);
    const fd = new FormData();
    fd.append("file", file);
    try {
      setDone(await api.post(`/properties/${propertyId}/units/import`, fd));
    } catch (e) {
      setErrors(e instanceof ApiError ? (Object.values(e.errors).flat().length ? Object.values(e.errors).flat() : [e.message]) : ["Impossible de joindre le serveur."]);
    } finally {
      setBusy(false);
    }
  };

  if (done) {
    return (
      <div className="space-y-4">
        <Alert kind="success">{done.created} logement(s) importé(s).</Alert>
        <ul className="max-h-60 divide-y divide-slate-100 overflow-y-auto text-sm">
          {done.rows.map((r) => <li key={r.label} className="flex justify-between py-1.5"><span>{r.label} <span className="text-slate-400">· {r.type_label}</span></span><span className="tabular-nums">{money(r.default_rent)}</span></li>)}
        </ul>
        <Button className="w-full" onClick={onDone}>Terminer</Button>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <p className="text-sm text-slate-600">Fichier <strong>CSV</strong> (séparateur « ; » ou « , ») ou <strong>Excel</strong>, avec l&apos;en-tête <code className="rounded bg-slate-100 px-1">libelle ; type ; loyer</code>. Types acceptés : chambre, appartement, maison, boutique.</p>
      <Button type="button" variant="secondary" onClick={template}><Download className="h-4 w-4" />Télécharger le modèle</Button>
      <Field label="Fichier" hint="5 Mo maximum, 1 000 lignes maximum">
        <Input type="file" accept=".csv,.txt,.xlsx,.xls,.ods" onChange={(e) => { setFile(e.target.files?.[0] ?? null); setErrors([]); }} />
      </Field>
      {errors.length > 0 && (
        <Alert>
          <p className="font-medium">Aucun logement n&apos;a été importé :</p>
          <ul className="mt-1 list-disc space-y-0.5 pl-4">{errors.slice(0, 15).map((m) => <li key={m}>{m}</li>)}</ul>
          {errors.length > 15 && <p className="mt-1">… et {errors.length - 15} autre(s) erreur(s).</p>}
        </Alert>
      )}
      <Button className="w-full" disabled={!file} loading={busy} onClick={submit}>Importer</Button>
    </div>
  );
}
