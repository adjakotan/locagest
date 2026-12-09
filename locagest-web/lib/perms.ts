"use client";

import { useAuth } from "./auth";
import type { ManagedProperty, Permission } from "@/types";

/**
 * F07 : ce que l'utilisateur connecté peut faire, pour adapter l'interface.
 * La vraie sécurité reste côté API (policies) : ceci ne fait que masquer les boutons inutiles.
 */
export function usePerms() {
  const { user } = useAuth();
  const isOwner = user?.role === "owner";
  const isManager = user?.role === "manager";
  const assignments: ManagedProperty[] = user?.managed_properties ?? [];

  /** Sans bien précisé : vrai si la permission existe sur au moins un bien. */
  const can = (perm: Permission, propertyId?: number | string | null): boolean => {
    if (isOwner) return true;
    if (!isManager) return false;
    return assignments.some((a) => a[perm] && (propertyId == null || propertyId === "" || a.property_id === Number(propertyId)));
  };

  /** Biens où la permission est accordée (null = tous, pour le propriétaire). */
  const propertyIdsWith = (perm: Permission): number[] | null =>
    isOwner ? null : assignments.filter((a) => a[perm]).map((a) => a.property_id);

  return { user, isOwner, isManager, can, propertyIdsWith, assignments };
}
