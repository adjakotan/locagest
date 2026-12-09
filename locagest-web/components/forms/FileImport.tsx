"use client";

import { useState } from "react";
import { Download } from "lucide-react";
import { api, ApiError } from "@/lib/api";
import { Alert, Button, Field, Input } from "@/components/ui";

type Result = { created: number; skipped: number; rows: Record<string, unknown>[]; errors: { line: number; message: string }[] };

/**
 * F15 / US 3.5 : import d'un fichier CSV ou Excel. Les lignes valides sont créées ;
 * les lignes en erreur et les doublons sont listés sans bloquer les autres.
 */
export function FileImport({ endpoint, template, templateName, columns, renderRow, onDone }: {
  endpoint: string;
  template: string;
  templateName: string;
  columns: React.ReactNode;
  renderRow: (row: Record<string, unknown>) => React.ReactNode;
  onDone: () => void;
}) {
  const [file, setFile] = useState<File | null>(null);
  const [error, setError] = useState("");
  const [result, setResult] = useState<Result | null>(null);
  const [busy, setBusy] = useState(false);

  const downloadTemplate = () => {
    const url = URL.createObjectURL(new Blob(["﻿" + template], { type: "text/csv;charset=utf-8" }));
    const a = document.createElement("a");
    a.href = url;
    a.download = templateName;
    a.click();
    URL.revokeObjectURL(url);
  };

  const submit = async () => {
    if (!file) return;
    setBusy(true);
    setError("");
    const fd = new FormData();
    fd.append("file", file);
    try {
      setResult(await api.post<Result>(endpoint, fd));
    } catch (e) {
      setError(e instanceof ApiError ? Object.values(e.errors).flat()[0] ?? e.message : "Impossible de joindre le serveur.");
    } finally {
      setBusy(false);
    }
  };

  if (result) {
    return (
      <div className="space-y-4">
        <Alert kind={result.created ? "success" : "info"}>
          {result.created} ligne(s) importée(s){result.skipped ? `, ${result.skipped} ligne(s) ignorée(s)` : ""}.
        </Alert>
        {result.rows.length > 0 && (
          <ul className="max-h-48 divide-y divide-slate-100 overflow-y-auto text-sm">
            {result.rows.map((r, i) => <li key={i} className="flex justify-between gap-2 py-1.5">{renderRow(r)}</li>)}
          </ul>
        )}
        {result.errors.length > 0 && (
          <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">
            <p className="mb-1 font-medium">Lignes non importées :</p>
            <ul className="max-h-40 list-disc space-y-0.5 overflow-y-auto pl-4">{result.errors.map((e) => <li key={e.line}>{e.message}</li>)}</ul>
          </div>
        )}
        <Button className="w-full" onClick={onDone}>Terminer</Button>
      </div>
    );
  }

  return (
    <div className="space-y-4">
      <p className="text-sm text-slate-600">Fichier <strong>CSV</strong> (séparateur « ; » ou « , ») ou <strong>Excel</strong>, avec une ligne d&apos;en-tête. {columns}</p>
      <Button type="button" variant="secondary" onClick={downloadTemplate}><Download className="h-4 w-4" />Télécharger le modèle</Button>
      <Field label="Fichier" hint="5 Mo et 1 000 lignes maximum. Les doublons sont ignorés.">
        <Input type="file" accept=".csv,.txt,.xlsx,.xls,.ods" onChange={(e) => { setFile(e.target.files?.[0] ?? null); setError(""); }} />
      </Field>
      <Alert>{error}</Alert>
      <Button className="w-full" disabled={!file} loading={busy} onClick={submit}>Importer</Button>
    </div>
  );
}
