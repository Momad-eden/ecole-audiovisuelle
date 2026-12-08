import { expect, test } from "@playwright/test";
import { DRAFT_TTL_MS, packDraft, unpackDraft } from "./draft";

test("le brouillon se relit pendant 7 jours, puis disparaît", () => {
  const raw = packDraft({ firstName: "Awa" }, 1_000);
  expect(unpackDraft(raw, 1_000 + DRAFT_TTL_MS)).toEqual({ firstName: "Awa" });
  expect(unpackDraft(raw, 1_001 + DRAFT_TTL_MS)).toBeNull();
});

test("absent, illisible ou ancien format sans date : ignoré", () => {
  expect(unpackDraft(null)).toBeNull();
  expect(unpackDraft("{pas du json")).toBeNull();
  expect(unpackDraft(JSON.stringify({ firstName: "Awa" }))).toBeNull();
});
