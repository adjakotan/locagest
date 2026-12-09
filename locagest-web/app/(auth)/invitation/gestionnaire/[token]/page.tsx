"use client";

import Link from "next/link";
import { useState } from "react";
import { useParams, useRouter } from "next/navigation";
import { useForm } from "react-hook-form";
import { zodResolver } from "@hookform/resolvers/zod";
import { z } from "zod";
import { api } from "@/lib/api";
import { useAuth } from "@/lib/auth";
import { applyServerErrors } from "@/lib/forms";
import { useApi } from "@/hooks/useApi";
import { Alert, Button, Field, Input, Loading } from "@/components/ui";
import type { User } from "@/types";

// F06 : le gestionnaire crée son compte à partir du lien reçu par e-mail.
const schema = z
  .object({
    name: z.string().min(2, "Indiquez votre nom."),
    phone: z.string().optional(),
    password: z.string().min(8, "Au moins 8 caractères."),
    password_confirmation: z.string(),
  })
  .refine((d) => d.password === d.password_confirmation, { path: ["password_confirmation"], message: "Les deux mots de passe ne correspondent pas." });
type Form = z.infer<typeof schema>;

interface Invitation { email: string; name: string | null; owner: string; property: string; permissions: string }

export default function ManagerInvitationPage() {
  const { token } = useParams<{ token: string }>();
  const router = useRouter();
  const { setUser } = useAuth();
  const { data, loading, error } = useApi<Invitation>(`/manager-invitations/${token}`);
  const [formError, setFormError] = useState("");
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm<Form>({ resolver: zodResolver(schema), values: data ? { name: data.name ?? "", phone: "", password: "", password_confirmation: "" } : undefined });

  if (loading) return <Loading />;
  if (error || !data) {
    return (
      <div className="space-y-4 text-center">
        <Alert>{error ?? "Lien invalide."}</Alert>
        <p className="text-sm text-slate-600">Demandez au propriétaire de vous renvoyer une invitation.</p>
        <Link href="/login" className="text-brand-600 hover:underline">Aller à la connexion</Link>
      </div>
    );
  }

  const onSubmit = async (values: Form) => {
    setFormError("");
    try {
      const res = await api.post<{ data: User }>(`/manager-invitations/${token}/accept`, values);
      setUser(res.data);
      router.replace("/owner");
    } catch (e) {
      setFormError(applyServerErrors(e, setError));
    }
  };

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="space-y-4" noValidate>
      <h1 className="text-xl font-bold text-slate-900">Devenir gestionnaire</h1>
      <p className="text-sm text-slate-600">
        <strong>{data.owner}</strong> vous confie la gestion de <strong>{data.property}</strong>. Vos droits : {data.permissions}.
      </p>
      <p className="text-sm text-slate-600">Votre compte sera créé pour <strong>{data.email}</strong>.</p>
      <Alert>{formError}</Alert>
      <Field label="Nom complet" error={errors.name?.message} required><Input autoComplete="name" {...register("name")} /></Field>
      <Field label="Téléphone"><Input type="tel" autoComplete="tel" {...register("phone")} /></Field>
      <Field label="Mot de passe" error={errors.password?.message} required><Input type="password" autoComplete="new-password" {...register("password")} /></Field>
      <Field label="Confirmation" error={errors.password_confirmation?.message} required><Input type="password" autoComplete="new-password" {...register("password_confirmation")} /></Field>
      <Button type="submit" loading={isSubmitting} className="w-full">Créer mon compte</Button>
    </form>
  );
}
