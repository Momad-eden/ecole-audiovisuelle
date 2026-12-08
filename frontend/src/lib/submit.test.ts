import { expect, test } from "@playwright/test";
import { attachmentsProblem, MAX_FILE_BYTES, submitForm } from "./submit";

const MB = 1024 * 1024;

function stubFetch(answer: () => Promise<Response>) {
  const original = globalThis.fetch;
  globalThis.fetch = (() => answer()) as typeof fetch;
  return () => { globalThis.fetch = original; };
}

test("coupure réseau : un résultat « network », jamais d'exception", async () => {
  const restore = stubFetch(() => Promise.reject(new TypeError("Failed to fetch")));
  try {
    expect(await submitForm("/api/x", { a: 1 })).toEqual({ kind: "network" });
  } finally { restore(); }
});

test("réussite : les données de la réponse", async () => {
  const restore = stubFetch(async () => Response.json({ data: { reference: "EMSI-1" } }, { status: 201 }));
  try {
    expect(await submitForm("/api/x", { a: 1 })).toEqual({ kind: "ok", data: { reference: "EMSI-1" } });
  } finally { restore(); }
});

test("erreurs de validation, trop d'envois, envoi trop lourd, panne", async () => {
  const cases: [Response, unknown][] = [
    [Response.json({ errors: { phone: ["Invalide"] } }, { status: 422 }), { kind: "invalid", errors: { phone: ["Invalide"] } }],
    [new Response("", { status: 429 }), { kind: "tooMany" }],
    [new Response("<html>413</html>", { status: 413 }), { kind: "tooLarge" }],
    [new Response("<html>502</html>", { status: 502 }), { kind: "failed" }],
  ];
  for (const [response, expected] of cases) {
    const restore = stubFetch(async () => response);
    try {
      expect(await submitForm("/api/x", new FormData())).toEqual(expected);
    } finally { restore(); }
  }
});

test("pièces jointes : 10 Mo par fichier, 50 Mo au total", () => {
  expect(attachmentsProblem([2 * MB, 3 * MB])).toBeNull();
  expect(attachmentsProblem([MAX_FILE_BYTES + 1])).toBe("file");
  expect(attachmentsProblem([9 * MB, 9 * MB, 9 * MB, 9 * MB, 9 * MB, 9 * MB])).toBe("total");
});
