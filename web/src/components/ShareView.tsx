import { useEffect, useState } from "react";
import { ApiError, endpoints, type WishShare } from "../api/client";
import { useApp } from "../context";
import { useT } from "../i18n";
import { errorMessage } from "../lib/errors";
import { formatReleaseDate } from "../lib/format";
import { GameArt } from "./GameArt";
import { ShareButton, shareUrlOf } from "./ShareButton";
import { Badge, Button, Icon, Notice, Spinner } from "./ui";
import { VoteCount } from "./VoteCount";

/** Wish id of a `/share/<id>` path, null for every other path. */
export function shareIdOf(pathname: string): number | null {
  const m = /^\/share\/([1-9]\d{0,15})\/?$/.exec(pathname);
  return m ? Number(m[1]) : null;
}

const linkButton =
  "inline-flex h-10 items-center justify-center gap-1.5 rounded-wv-sm px-4 text-sm font-medium whitespace-nowrap transition-colors";

/** Public page of one wish (what guests may see), opened from a shared link. */
export function ShareView({ id }: { id: number }) {
  const t = useT();
  const { info } = useApp();
  const [share, setShare] = useState<WishShare | null>(null);
  const [error, setError] = useState<"not_found" | string | null>(null);
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let active = true;
    setShare(null);
    setError(null);
    endpoints.share(id).then(
      (res) => active && setShare(res),
      (e: unknown) => active && setError(e instanceof ApiError && e.status === 404 ? "not_found" : errorMessage(e)),
    );
    return () => {
      active = false;
    };
  }, [id, attempt]);

  useEffect(() => {
    if (share) document.title = `${share.title} · ${info.name}`;
  }, [share, info.name]);

  const wishlistLink = (
    <a href="/" className={`${linkButton} border border-border bg-surface-2 text-text hover:border-muted/40 hover:bg-border`}>
      {t("share.toWishlist")}
    </a>
  );

  if (error === "not_found") {
    return (
      <section className="mx-auto flex max-w-md flex-col items-center gap-4 py-10 text-center">
        <h1 className="font-heading text-xl font-bold">{t("share.notFound")}</h1>
        <p className="text-sm text-muted">{t("share.notFoundHint")}</p>
        {wishlistLink}
      </section>
    );
  }
  if (error) {
    return (
      <section className="mx-auto flex max-w-md flex-col items-center gap-4 py-10 text-center">
        <Notice tone="danger">{error}</Notice>
        <Button onClick={() => setAttempt((n) => n + 1)}>{t("common.retry")}</Button>
      </section>
    );
  }
  if (!share) {
    return (
      <div className="grid place-items-center py-16 text-muted">
        <Spinner label={t("app.loading")} />
      </div>
    );
  }

  const release = formatReleaseDate(share.release_date);
  const facts: [string, string][] = [];
  if (share.genres.length > 0) facts.push([t("share.genres"), share.genres.join(", ")]);
  if (share.developers.length > 0) facts.push([t("share.developers"), share.developers.join(", ")]);
  if (release) facts.push([t("share.released"), release]);

  return (
    <article
      aria-labelledby="share-title"
      className="mx-auto flex w-full max-w-2xl flex-col overflow-hidden rounded-wv border border-border bg-surface shadow-wv"
    >
      <GameArt src={share.image_url} title={share.title} className="aspect-[460/215]" />
      <div className="flex flex-col gap-4 p-5 sm:p-6">
        <div className="flex flex-col gap-2">
          <div className="flex flex-wrap items-center gap-2">
            {share.available ? (
              <Badge tone="success">{t("availability.available")}</Badge>
            ) : (
              <Badge>{t("availability.not_available")}</Badge>
            )}
          </div>
          <h1 id="share-title" className="font-heading text-2xl leading-tight font-bold">
            {share.title}
          </h1>
          <p>
            <VoteCount votes={share.votes} />
          </p>
        </div>

        {share.available && share.description && <p className="text-sm leading-relaxed">{share.description}</p>}

        {share.available && facts.length > 0 && (
          <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
            {facts.map(([label, value]) => (
              <div key={label} className="contents">
                <dt className="text-muted">{label}</dt>
                <dd>{value}</dd>
              </div>
            ))}
          </dl>
        )}

        {!share.available && <p className="text-sm text-muted">{t("share.notAvailableHint")}</p>}

        <div className="flex flex-wrap items-center gap-2 pt-1">
          {share.available && share.gamevault_url && (
            <a
              href={share.gamevault_url}
              target="_blank"
              rel="noopener noreferrer"
              className={`${linkButton} bg-accent text-accent-text shadow-wv-sm hover:bg-accent/80 hover:shadow-wv`}
            >
              <Icon name="gamepad" />
              {t("share.openInGameVault")}
            </a>
          )}
          {wishlistLink}
          <ShareButton title={share.title} url={share.share_url ?? shareUrlOf(share.id)} label className="h-10 px-4" />
        </div>
      </div>
    </article>
  );
}
