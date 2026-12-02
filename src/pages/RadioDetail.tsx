import { useEffect, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { PageHero } from "../components/PageHero";
import { AppDownloadLinks, appLinks } from "../components/AppDownloadLinks";
import { RemovalRequest } from "../components/RemovalRequest";
import { Globe, MapPin, Share2 } from "lucide-react";
import { demo, recordVisit, useApi } from "../api";
import { RadioCards } from "../components/RadioCards";
import { radioPath, type Radio, type Page } from "../domain";
import { FavoriteButton } from "../favorites";
import {
  IntegratedPlayer,
  RadioReconnectButton,
  useRadioRoutePlayback,
} from "../player";

export function RadioDetail({ initial }: { initial?: Radio }) {
  const { slug } = useParams();
  const result = useApi<Radio>(
    slug ? "/radios/" + encodeURIComponent(slug) : null,
  );
  const radio =
    result.data ??
    (result.loading && initial?.slug === slug ? initial : undefined);
  useRadioRoutePlayback(result.data);
  const title =
    radio?.name ?? (result.loading ? undefined : "Rádio indisponível");
  useEffect(() => {
    if (title) document.title = title + " | A7 Rádios";
  }, [title]);
  return result.loading && !radio ? (
    <div className="shell page" role="status">
      Carregando rádio…
    </div>
  ) : radio ? (
    <RadioProfile key={radio.id} radio={radio} />
  ) : (
    <PageHero
      variant="error"
      eyebrow="A7 Rádios On-Line"
      title="Rádio indisponível"
      description={result.error ?? "Esta rádio não está disponível."}
      action={
        <Link className="button primary" to="/radios/">
          Ver catálogo
        </Link>
      }
    />
  );
}

function RadioProfile({ radio }: { radio: Radio }) {
  const [visits, setVisits] = useState<number>();
  const [sharing, setSharing] = useState("");
  const related = useApi<Page>(
    "/radios?" +
      new URLSearchParams({ category: radio.category.slug, per_page: "5" }),
  );
  const sameCategory =
    related.data?.items.filter((item) => item.id !== radio.id) ?? [];
  const fallback = useApi<Page>(
    related.data && sameCategory.length < 4 ? "/radios?per_page=8" : null,
  );
  const others = [
    ...sameCategory,
    ...(fallback.data?.items.filter(
      (item) =>
        item.id !== radio.id &&
        !sameCategory.some((match) => match.id === item.id),
    ) ?? []),
  ].slice(0, 4);
  const count = visits ?? radio.visitCount;
  useEffect(() => {
    if (demo) return;
    let current = true;
    void recordVisit(radio.id)
      .then((count) => {
        if (current) setVisits(count);
      })
      .catch(() => undefined);
    return () => {
      current = false;
    };
  }, [radio.id]);
  async function share() {
    const url = new URL(radioPath(radio.slug), location.origin).href;
    try {
      if (navigator.share) await navigator.share({ title: radio.name, url });
      else {
        await navigator.clipboard.writeText(url);
        setSharing("Link copiado.");
      }
    } catch (error) {
      if (!(error instanceof DOMException && error.name === "AbortError"))
        setSharing(url);
    }
  }
  return (
    <>
      <header className="station-hero py-8 sm:py-12">
        <div className="shell">
          <nav
            className="breadcrumb flex flex-wrap gap-3"
            aria-label="Você está em"
          >
            <Link to="/">Início</Link>
            <span aria-hidden="true">/</span>
            <Link to="/radios/">Rádios</Link>
          </nav>

          <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
            <h1 className="min-w-0 break-words text-2xl font-extrabold tracking-tight text-white sm:text-3xl lg:text-4xl">
              {radio.name}
            </h1>
            <div className="station-favorite">
              <FavoriteButton slug={radio.slug} />
            </div>
          </div>

          <IntegratedPlayer radio={radio} visits={count} />

          <div className="station-actions mt-4 flex flex-wrap items-center gap-3">
            <RadioReconnectButton radio={radio} />

            <button type="button" onClick={share} className="button secondary">
              <Share2 size={18} aria-hidden="true" />
              Compartilhar
            </button>

            <div className="flex flex-wrap items-center gap-2 text-sm font-medium text-white/85 lg:ml-auto">
              <MapPin size={18} aria-hidden="true" />

              {radio.city && (
                <span className="rounded-lg border border-white/20 bg-white/5 px-3 py-2">
                  {radio.city}
                </span>
              )}

              {(radio.region || radio.country) && (
                <span className="rounded-lg border border-white/20 bg-white/5 px-3 py-2">
                  {[radio.region, radio.country].filter(Boolean).join(" - ")}
                </span>
              )}
            </div>
          </div>

          {sharing && (
            <p role="status" className="mt-3 break-all">
              {sharing}
            </p>
          )}
        </div>
      </header>
      <div className="shell page station-body">
        <section className="station-editorial content-section">
          <div>
            <h2>Sobre a rádio</h2>
            <p>{radio.description}</p>
          </div>
          {(radio.websiteUrl || appLinks(radio).length > 0 || !demo) && (
            <div className="station-links">
              {radio.websiteUrl && (
                <a
                  className="button secondary"
                  href={radio.websiteUrl}
                  target="_blank"
                  rel="noopener noreferrer"
                >
                  <Globe size={18} aria-hidden="true" /> Visitar site da Rádio
                </a>
              )}
              <AppDownloadLinks radio={radio} />
              {!demo && <RemovalRequest id={radio.id} name={radio.name} />}
            </div>
          )}
        </section>
        {!!others.length && (
          <section className="content-section">
            <div className="section-heading">
              <h2>Você também pode gostar</h2>
            </div>
            <RadioCards radios={others} />
          </section>
        )}
      </div>
    </>
  );
}
