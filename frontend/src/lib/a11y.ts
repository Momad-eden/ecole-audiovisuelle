/** aria-describedby d'un champ : identifiants sans doublon, ou rien. */
export function describedBy(...ids: (string | undefined | false)[]): string | undefined {
  const unique = [...new Set(ids.flatMap((id) => (id ? id.split(" ") : [])))];
  return unique.length ? unique.join(" ") : undefined;
}
