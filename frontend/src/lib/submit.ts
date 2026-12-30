/** Résultat de l'envoi d'un formulaire public : jamais d'exception, même sans connexion. */
export type SubmitResult<T> =
  | { kind: "ok"; data: T }
  | { kind: "invalid"; errors: Record<string, string[]> }
  | { kind: "tooMany" }
  | { kind: "tooLarge" }
  | { kind: "network" }
  | { kind: "failed" };

/** Envoie un objet (JSON) ou un FormData (pièces jointes) à l'API publique. */
export async function submitForm<T = unknown>(url: string, body: FormData | object): Promise<SubmitResult<T>> {
  const multipart = body instanceof FormData;
  let response: Response;
  try {
    response = await fetch(url, {
      method: "POST",
      headers: multipart ? { Accept: "application/json" } : { "Content-Type": "application/json", Accept: "application/json" },
      body: multipart ? body : JSON.stringify(body),
    });
  } catch {
    return { kind: "network" };
  }

  if (response.status === 413) return { kind: "tooLarge" };
  if (response.status === 429) return { kind: "tooMany" };
  const json = (await response.json().catch(() => null)) as { data?: T; errors?: Record<string, string[]> } | null;
  if (response.status === 422) return { kind: "invalid", errors: json?.errors ?? {} };
  if (!response.ok) return { kind: "failed" };
  return { kind: "ok", data: json?.data as T };
}

/** Pièces jointes : 10 Mo par fichier (règle Laravel) et 50 Mo au total (Nginx coupe à 60 Mo). */
export const MAX_FILE_BYTES = 10 * 1024 * 1024;
export const MAX_TOTAL_BYTES = 50 * 1024 * 1024;

export function attachmentsProblem(sizes: number[]): "file" | "total" | null {
  if (sizes.some((size) => size > MAX_FILE_BYTES)) return "file";
  return sizes.reduce((sum, size) => sum + size, 0) > MAX_TOTAL_BYTES ? "total" : null;
}
