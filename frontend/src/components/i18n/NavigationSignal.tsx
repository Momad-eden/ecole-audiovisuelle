"use client";

import { useLinkStatus } from "next/link";
import { useEffect } from "react";

/**
 * Placé dans chaque lien interne : pendant que la page demandée arrive, il le signale au gabarit
 * (html[data-navigating]), qui allume une fine ligne de lumière en haut de l'écran (.nav-light).
 * Contrairement à un loading.tsx, la réponse du serveur n'est pas diffusée en flux : une page inconnue garde son code 404.
 */
export function NavigationSignal() {
  const { pending } = useLinkStatus();

  useEffect(() => {
    if (!pending) return;
    const root = document.documentElement;
    root.dataset.navigating = "";
    return () => {
      delete root.dataset.navigating;
    };
  }, [pending]);

  return null;
}
