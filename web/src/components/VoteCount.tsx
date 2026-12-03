import { useT } from "../i18n";
import { formatNumber } from "../lib/format";

/** Vote counter as on the wish cards: the number and "vote(s)", no names. */
export function VoteCount({ votes }: { votes: number }) {
  const t = useT();
  return (
    <span className="text-sm">
      <strong className="text-lg tabular-nums">{formatNumber(votes)}</strong>{" "}
      <span className="text-muted">{t(votes === 1 ? "wish.vote" : "wish.votes")}</span>
    </span>
  );
}
