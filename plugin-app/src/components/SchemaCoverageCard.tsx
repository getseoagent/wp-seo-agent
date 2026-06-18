import { __ } from "../lib/i18n";

export interface SchemaCoveragePost {
  post_id: number;
  url: string;
  title: string;
  current: string[];
  candidates: string[];
}

export interface SchemaCoverageData {
  posts: SchemaCoveragePost[];
  next_cursor: string | null;
  totals: {
    total_scanned: number;
    with_any: number;
    with_recommended: number;
    gaps_total: number;
  };
}

type ErrorShape = { ok: false; error: string; message?: string };

const SUPPORTED = ["Article", "FAQPage", "HowTo"] as const;

const cardStyle: React.CSSProperties = { border: "1px solid #c3c4c7", padding: 12, borderRadius: 4, background: "#fff", marginTop: 8 };
const summaryRow: React.CSSProperties = { display: "flex", gap: 16, marginBottom: 12, fontSize: 13, color: "#1d2327", flexWrap: "wrap" };
const breakdownStyle: React.CSSProperties = { display: "grid", gridTemplateColumns: "auto 1fr", gap: "4px 12px", fontSize: 12, color: "#1d2327", marginBottom: 12 };
const muteStyle: React.CSSProperties = { color: "#646970" };
const actionsStyle: React.CSSProperties = { display: "flex", gap: 8, flexWrap: "wrap" };
const buttonStyle: React.CSSProperties = { padding: "4px 10px", borderRadius: 3, border: "1px solid #2271b1", background: "#2271b1", color: "#fff", cursor: "pointer", fontSize: 12 };
const buttonSecondaryStyle: React.CSSProperties = { ...buttonStyle, background: "#fff", color: "#2271b1" };
const errorStyle: React.CSSProperties = { ...cardStyle, borderColor: "#d63638", color: "#d63638" };

function isError(r: unknown): r is ErrorShape {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === false;
}

function isData(r: unknown): r is SchemaCoverageData {
  return typeof r === "object" && r !== null && Array.isArray((r as SchemaCoverageData).posts) && typeof (r as SchemaCoverageData).totals === "object";
}

function pct(n: number, total: number): number {
  return total === 0 ? 0 : Math.round((n / total) * 100);
}

function countByType(posts: SchemaCoveragePost[], field: "current" | "candidates"): Record<string, number> {
  const out: Record<string, number> = {};
  for (const p of posts) for (const t of p[field]) out[t] = (out[t] ?? 0) + 1;
  return out;
}

export function SchemaCoverageCard({ result, onSendChat }: { result: unknown; onSendChat?: (text: string) => void }): JSX.Element {
  if (isError(result)) {
    return (
      <div style={errorStyle}>
        <strong>{__("Schema coverage audit failed")}</strong>
        <div style={{ marginTop: 4 }}>{result.message ?? result.error}</div>
      </div>
    );
  }
  if (!isData(result)) {
    return <div style={cardStyle}>{JSON.stringify(result, null, 2)}</div>;
  }

  if (result.totals.total_scanned === 0) {
    return (
      <div style={cardStyle}>
        <strong>{__("Schema coverage")}</strong>
        <div style={{ marginTop: 4, ...muteStyle }}>{__("No posts to scan yet.")}</div>
      </div>
    );
  }

  const missing = result.totals.total_scanned - result.totals.with_any;
  const current = countByType(result.posts, "current");
  const candidates = countByType(result.posts, "candidates");
  const send = onSendChat ?? (() => {});

  return (
    <div style={cardStyle}>
      <strong>
        {__("Schema coverage")} — {result.totals.total_scanned} {__("posts scanned")}
      </strong>
      <div style={{ ...summaryRow, marginTop: 8 }}>
        <span>
          ✓ {result.totals.with_any} {__("posts have schema")} ({pct(result.totals.with_any, result.totals.total_scanned)}%)
        </span>
        <span>
          ✗ {missing} {__("posts missing schema")} ({pct(missing, result.totals.total_scanned)}%)
        </span>
      </div>

      <div style={breakdownStyle}>
        {SUPPORTED.map((t) => (
          <span key={t} style={{ display: "contents" }}>
            <span><strong>{t}</strong></span>
            <span>
              {current[t] ?? 0}/{result.totals.total_scanned}
              {(candidates[t] ?? 0) > 0 && <span style={muteStyle}> · {candidates[t]} {__("candidates")}*</span>}
            </span>
          </span>
        ))}
      </div>
      <div style={{ ...muteStyle, fontSize: 11, marginBottom: 8 }}>* {__("heuristic match on content structure")}</div>

      <div style={actionsStyle}>
        <button
          type="button"
          style={buttonStyle}
          onClick={() => send(__("Generate schema for posts that are missing it (up to 5 at a time). Use audit_schema_coverage to find candidates, then generate_apply_schema in batches."))}
        >
          {__("Generate schema for missing posts")}
        </button>
        {result.next_cursor !== null && (
          <button
            type="button"
            style={buttonSecondaryStyle}
            onClick={() => send(`${__("Scan next 50 posts for schema coverage.")} cursor=${result.next_cursor}`)}
          >
            {__("Scan next 50 posts")}
          </button>
        )}
      </div>
    </div>
  );
}
