/** Brouillon de candidature gardé sur l'appareil : 7 jours au plus (ordinateur partagé, cybercafé). */
export const DRAFT_TTL_MS = 7 * 24 * 60 * 60 * 1000;

type Values = Record<string, unknown>;

export function packDraft(values: Values, now = Date.now()): string {
  return JSON.stringify({ savedAt: now, values });
}

/** Le brouillon s'il est encore valable ; null s'il est absent, expiré, illisible ou d'un ancien format. */
export function unpackDraft(raw: string | null, now = Date.now()): Values | null {
  if (!raw) return null;
  try {
    const parsed = JSON.parse(raw) as { savedAt?: unknown; values?: unknown };
    if (typeof parsed?.savedAt !== "number" || typeof parsed.values !== "object" || parsed.values === null) return null;
    return now - parsed.savedAt > DRAFT_TTL_MS ? null : (parsed.values as Values);
  } catch {
    return null;
  }
}
