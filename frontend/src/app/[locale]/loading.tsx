"use client";

import { useT } from "@/components/i18n/LocaleProvider";

/**
 * En attendant une page lente à venir : la scène reste dans le noir et une ligne de lumière la balaie.
 * Elle n'apparaît qu'après un court instant (rien ne clignote sur une connexion rapide) et reste fixe en mouvement réduit.
 */
export default function Loading() {
  const t = useT().common;
  return (
    <div role="status" className="mx-auto flex min-h-[70vh] max-w-6xl items-center px-4 pt-32 sm:px-6">
      <div className="loading-light h-px w-full" aria-hidden />
      <span className="sr-only">{t.loadingPage}</span>
    </div>
  );
}
