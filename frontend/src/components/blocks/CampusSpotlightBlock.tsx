import { Check } from "lucide-react";
import { LocaleLink } from "@/components/i18n/LocaleLink";
import { InView } from "@/components/motion/InView";
import { ButtonLink } from "@/components/ui/ButtonLink";
import { Emphasis } from "@/components/ui/Emphasis";
import { MediaImage } from "@/components/ui/MediaImage";
import { Container } from "@/components/ui/Section";
import { UniverseVisual } from "@/components/universe/UniverseVisual";
import { getDictionary } from "@/lib/i18n";
import { frenchSpacing } from "@/lib/utils";
import type { BlockProps, CampusSpotlightData } from "./types";

/**
 * Campus à la une : le nom de la ville en très grand, sur la photo du lieu, éclairé par une poursuite
 * qui s'allume une seule fois à l'arrivée (rien ne bouge en mouvement réduit).
 * Accroche, points forts, photo et adresse viennent de la fiche du lieu ; le bloc peut les remplacer.
 */
export function CampusSpotlightBlock({ data, locale }: BlockProps<CampusSpotlightData>) {
  const { campus: t, common } = getDictionary(locale);
  const campus = data.campus;
  if (!campus) return null;

  const city = campus.city ?? campus.name;
  const image = data.image ?? campus.image;
  const title = data.title || campus.tagline;
  const text = data.text || campus.description;
  const facts = data.facts ?? [];
  const programs = data.programs ?? [];
  const headingId = `campus-${campus.slug}`;

  return (
    <section aria-labelledby={headingId} className="scene-dark relative isolate overflow-hidden bg-night py-20 text-ink sm:py-28" style={{ ["--accent" as string]: "var(--color-brand)" }}>
      <div className="absolute inset-0 -z-20 lg:left-[34%]">
        {image ? (
          <MediaImage image={image} sizes="(min-width: 1024px) 66vw, 100vw" className="opacity-60" />
        ) : (
          <InView className="absolute inset-y-10 right-6 left-1/3 opacity-50 lg:left-1/4 lg:top-[38%]"><UniverseVisual kind="stage" /></InView>
        )}
        <div className="absolute inset-0 bg-gradient-to-t from-night via-night/85 to-night/40 lg:bg-gradient-to-r lg:from-night lg:via-night/70 lg:to-transparent" aria-hidden />
      </div>
      <InView className="pointer-events-none absolute inset-0 -z-10">
        <div className="campus-spot absolute inset-0" aria-hidden />
      </InView>

      <Container>
        <div className="max-w-2xl">
          <p className="cartel text-[var(--accent-ink)]">{data.eyebrow || t.spotlight}</p>
          <h2 id={headingId} className="display campus-city mt-5 text-[clamp(4.25rem,15vw,11.5rem)] uppercase">
            <span className="sr-only">{campus.name}</span>
            <span aria-hidden>{city}</span>
          </h2>
          {title && <p className="display mt-6 text-2xl leading-tight text-balance sm:text-3xl"><Emphasis text={title} /></p>}
          {text && <p className="mt-5 max-w-xl text-lg text-ink/85">{frenchSpacing(text)}</p>}

          {campus.highlights.length > 0 && (
            <ul className="mt-8 space-y-3">
              {campus.highlights.map((highlight) => (
                <li key={highlight} className="flex gap-3"><Check className="mt-0.5 size-5 shrink-0 text-[var(--accent-ink)]" aria-hidden />{frenchSpacing(highlight)}</li>
              ))}
            </ul>
          )}

          {facts.length > 0 && (
            <dl className="mt-10 grid grid-cols-2 gap-x-8 gap-y-6 border-t border-line pt-6 sm:grid-cols-4">
              {facts.map((fact) => (
                <div key={`${fact.value}-${fact.label}`} className="flex flex-col-reverse gap-1">
                  <dt className="text-sm text-ink-muted">{fact.label}</dt>
                  <dd className="display text-3xl">{fact.value}</dd>
                </div>
              ))}
            </dl>
          )}

          {programs.length > 0 && (
            <div className="mt-10">
              <h3 className="cartel">{t.programsHere}</h3>
              <ul className="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-lg">
                {programs.map((program) => (
                  <li key={program.slug}>
                    <LocaleLink href={`/emsi/formations/${program.slug}`} className="underline decoration-line underline-offset-[6px] hover:text-[var(--accent-ink)] hover:decoration-current">
                      {frenchSpacing(program.title)}
                    </LocaleLink>
                  </li>
                ))}
              </ul>
            </div>
          )}

          <div className="mt-10 flex flex-wrap gap-3">
            <ButtonLink href={`/candidater?campus=${campus.slug}`}>{t.apply(city)}</ButtonLink>
            {campus.pageUrl && <ButtonLink href={campus.pageUrl} variant="secondary">{t.discover}</ButtonLink>}
            {campus.mapUrl && <ButtonLink href={campus.mapUrl} variant="secondary">{common.directions}</ButtonLink>}
          </div>
        </div>
      </Container>
    </section>
  );
}
