import { expect, test } from "@playwright/test";
import { describedBy } from "./a11y";

test("aria-describedby : identifiants sans doublon, rien si vide", () => {
  expect(describedBy("nom-error", undefined, "nom-error")).toBe("nom-error");
  expect(describedBy("a b", "b c")).toBe("a b c");
  expect(describedBy(undefined, false)).toBeUndefined();
});
