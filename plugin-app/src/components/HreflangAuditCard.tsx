// plugin-app/src/components/HreflangAuditCard.tsx
import { __ } from "../lib/i18n";

type IssueType =
  | "invalid_locale"
  | "missing_return_tag"
  | "dead_alternate"
  | "duplicate_hreflang"
  | "missing_x_default"
  | "hreflang_on_single_language";

type Summary = {
  scanned_pages: number;
  fetched_pages: number;
  cached_hits: number;
  cold_fetches: number;
  fetch_cap_hit: boolean;
  issues_by_type: Record<IssueType, number>;
  errors: string[];
};

type HreflangSample = {
  issue_type: IssueType;
  page_url: string;
  locale: string | null;
  alternate_url: string | null;
  detail: string;
};

type SuccessShape = {
  ok: true;
  summary: Summary;
  samples: HreflangSample[];
  fetch_continuation?: {
    remaining_unfetched: number;
    next_offset_hint: string;
  };
};

type ErrorShape = { ok: false; error: string; message?: string };

const cardStyle: React.CSSProperties = { border: "1px solid #c3c4c7", padding: 12, borderRadius: 4, background: "#fff", marginTop: 8 };
const summaryRow: React.CSSProperties = { display: "flex", gap: 16, marginBottom: 12, fontSize: 13, color: "#1d2327", flexWrap: "wrap" };
const sampleStyle: React.CSSProperties = { borderTop: "1px solid #e0e0e0", paddingTop: 8, marginTop: 8 };
const errorStyle: React.CSSProperties = { ...cardStyle, borderColor: "#d63638", color: "#d63638" };
const countStyle: React.CSSProperties = { fontWeight: 600 };

function isError(r: unknown): r is ErrorShape {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === false;
}
function isSuccess(r: unknown): r is SuccessShape {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === true;
}

const ISSUE_ORDER: IssueType[] = [
  "invalid_locale",
  "missing_return_tag",
  "dead_alternate",
  "duplicate_hreflang",
  "missing_x_default",
  "hreflang_on_single_language",
];

export function HreflangAuditCard({ result }: { result: unknown }): React.ReactElement | null {
  if (isError(result)) {
    return (
      <div style={errorStyle}>
        <div style={{ fontWeight: 600, marginBottom: 4 }}>{result.error}</div>
        {result.message && <div>{result.message}</div>}
      </div>
    );
  }
  if (!isSuccess(result)) {
    return null;
  }

  const { summary, samples, fetch_continuation } = result;
  const byType = summary.issues_by_type;
  const totalIssues = ISSUE_ORDER.reduce((acc, t) => acc + (byType[t] ?? 0), 0);

  if (totalIssues === 0) {
    return (
      <div style={cardStyle}>
        <div>{__("No hreflang issues found across {pages} pages.")
          .replace("{pages}", String(summary.scanned_pages))}</div>
      </div>
    );
  }

  return (
    <div style={cardStyle}>
      <div style={{ fontSize: 13, color: "#1d2327", marginBottom: 8 }}>
        {__("Scanned {pages} pages ({fetched} fetched, {cached} cached).")
          .replace("{pages}", String(summary.scanned_pages))
          .replace("{fetched}", String(summary.fetched_pages))
          .replace("{cached}", String(summary.cached_hits))}
      </div>

      <div style={summaryRow}>
        {ISSUE_ORDER.map((t) => (
          <span key={t}>
            <span style={countStyle}>{byType[t] ?? 0}</span> {t}
          </span>
        ))}
      </div>

      {summary.errors.length > 0 && (
        <div style={{ color: "#9c6f00", marginBottom: 8 }}>
          {summary.errors.map((e) => (<div key={e}>⚠ {e}</div>))}
        </div>
      )}

      {samples.slice(0, 5).map((s, idx) => (
        <div key={`${s.page_url}-${s.issue_type}-${idx}`} style={sampleStyle}>
          <div>
            <strong>{s.page_url}</strong>
            <span style={{ color: "#646970", marginLeft: 6 }}>· {s.issue_type}</span>
          </div>
          {s.alternate_url && (
            <div style={{ fontSize: 12, color: "#1d2327", marginTop: 4 }}>
              {s.locale ? `${s.locale}: ` : ""}{s.alternate_url}
            </div>
          )}
          <div style={{ fontSize: 12, color: "#646970", marginTop: 2 }}>{s.detail}</div>
        </div>
      ))}

      {fetch_continuation && (
        <div style={{ fontSize: 12, color: "#9c6f00", marginTop: 8 }}>
          {fetch_continuation.next_offset_hint}
          {" ("}{fetch_continuation.remaining_unfetched} {__("URLs remaining")}{")"}
        </div>
      )}
    </div>
  );
}
