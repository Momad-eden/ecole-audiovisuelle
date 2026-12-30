import Image from "next/image";
import type { Image as ImageData } from "@/lib/types";
import { cn } from "@/lib/utils";

type Props = { image: ImageData | null | undefined; sizes: string; className?: string; priority?: boolean; fallbackAlt?: string; fit?: "cover" | "contain" };

/** Image optimisée (AVIF/WebP, tailles adaptées) occupant son conteneur ; « contain » pour les logos (jamais recadrés). */
export function MediaImage({ image, sizes, className, priority, fallbackAlt = "", fit = "cover" }: Props) {
  if (!image?.url) return null;
  return (
    <Image
      src={image.url}
      alt={image.alt || fallbackAlt}
      fill
      sizes={sizes}
      priority={priority}
      className={cn(fit === "contain" ? "object-contain" : "object-cover", className)}
    />
  );
}

/** Crédit de la photo (médiathèque), posé discrètement dans un coin de son cadre (le cadre doit être `relative`). */
export function ImageCredit({ image, className }: { image: ImageData | null | undefined; className?: string }) {
  if (!image?.credit) return null;
  return (
    <small className={cn("pointer-events-none absolute right-3 bottom-3 z-10 max-w-[80%] truncate rounded-full bg-black/70 px-2.5 py-0.5 text-[0.7rem] leading-5 text-white", className)}>
      {image.credit}
    </small>
  );
}
