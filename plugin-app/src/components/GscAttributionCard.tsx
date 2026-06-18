import { __ } from "../lib/i18n";
import { BULK_COLORS } from "./bulk-styles";

type Agg = { pos: number; ctr: number; clicks: number; impr: number };
type Row = { post_id: number; url: string; rewrite_date: string; before: Agg; after: Agg;
  delta: { pos: number; ctr: number; clicks: number; impr: number }; maturity: string };

const card: React.CSSProperties = { border: "1px solid #dbe4ec", borderRadius: 8, padding: 12, fontSize: 13, background: "#fff", marginTop: 8 };
const sub: React.CSSProperties = { borderTop: "1px solid #e0e0e0", paddingTop: 8, marginTop: 8 };
const badgeFor = (m: string): React.CSSProperties => ({
  fontSize: 11, padding: "1px 6px", borderRadius: 8, marginLeft: 8,
  background: m === "mature" ? "#e7f5e7" : m === "no_search_data" ? "#eee" : "#fff8e5",
  color: m === "mature" ? BULK_COLORS.applyGreen : BULK_COLORS.warnYellow,
});
const MATURITY_LABEL: Record<string, string> = {
  mature: "mature", preliminary: "preliminary", too_early: "too early", no_search_data: "no search data",
};

function deltaColor(d: number, lowerIsBetter = false): string {
  const improved = lowerIsBetter ? d < 0 : d > 0;
  if (d === 0) return BULK_COLORS.mutedFg;
  return improved ? BULK_COLORS.applyGreen : BULK_COLORS.destructiveRed;
}

function PostRow({ r }: { r: Row }) {
  if (r.maturity === "no_search_data") {
    return (
      <div style={sub}>
        <div style={{ fontFamily: "monospace", fontSize: 12 }}>{r.url}</div>
        <div style={{ color: BULK_COLORS.mutedFg }}>{__("No search traffic for this page yet.")}</div>
      </div>
    );
  }
  return (
    <div style={sub}>
      <div style={{ fontFamily: "monospace", fontSize: 12 }}>
        {r.url}<span style={badgeFor(r.maturity)}>{__(MATURITY_LABEL[r.maturity] ?? r.maturity)}</span>
      </div>
      <div style={{ marginTop: 2 }}>
        {__("Position")}: {r.before.pos.toFixed(1)} → <strong style={{ color: deltaColor(r.delta.pos, true) }}>{r.after.pos.toFixed(1)}</strong>
        {"   "}{__("CTR")}: {(r.before.ctr * 100).toFixed(1)}% → <strong style={{ color: deltaColor(r.delta.ctr) }}>{(r.after.ctr * 100).toFixed(1)}%</strong>
        {"   "}{__("Clicks")}: {r.before.clicks} → <strong style={{ color: deltaColor(r.delta.clicks) }}>{r.after.clicks}</strong>
      </div>
      <div style={{ fontSize: 11, color: BULK_COLORS.mutedFg }}>{__("Rewritten")} {r.rewrite_date}</div>
    </div>
  );
}

export function GscAttributionCard({ result }: { result: unknown }) {
  const r = result as any;
  if (r?.state === "not_connected" || r?.state === "needs_reverify") {
    return <div style={card}>{__("Connect Google Search Console (Subscription tab) to attribute results to your rewrites.")}</div>;
  }
  if (r?.state === "rate_limited") return <div style={card}>{__("Search Console is rate-limiting — try again shortly.")}</div>;
  if (r?.error === "no_rewrite") return <div style={card}>{__("No SEO rewrite recorded for this post yet.")}</div>;

  const rows: Row[] = Array.isArray(r?.results) ? r.results.filter((x: any) => x && (x.maturity || x.before)) : (r?.before ? [r] : []);
  if (rows.length === 0) return <div style={card}>{__("No attribution data.")}</div>;
  return <div style={card}>{rows.map(row => <PostRow key={row.post_id} r={row} />)}</div>;
}
