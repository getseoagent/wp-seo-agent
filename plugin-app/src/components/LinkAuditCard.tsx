// plugin-app/src/components/LinkAuditCard.tsx
import { __ } from "../lib/i18n";

type IssueType = "chain_url" | "broken_internal" | "broken_external" | "unprobed";

type Summary = {
  scanned_posts: number;
  unique_urls: number;
  cached_hits: number;
  cold_probes: number;
  probe_cap_hit: boolean;
  issues_by_type: Record<IssueType, number>;
  errors: string[];
};

// Wire shape emitted by Link_Issue::to_array(). `manual_action` is NOT emitted
// by the current backend (Link_Issue only emits the keys below) — it is kept
// optional here so the card stays forward-compatible if a future audit adds it.
type LinkAuditSample = {
  issue_type: IssueType;
  post_id: number;
  post_title: string;
  original_url: string;
  terminal_url: string | null;
  original_status: number | null;
  terminal_status: number | null;
  link_text: string;
  repair_able: boolean;
  manual_action?: string;
};

export type LinkAuditResult = {
  ok: true;
  summary: Summary;
  samples: LinkAuditSample[];
  probe_continuation?: {
    remaining_uncached_urls: number;
    next_offset_hint: string;
  };
};

type ErrorShape = { ok: false; error: string; message?: string };

const cardStyle: React.CSSProperties = { border: "1px solid #c3c4c7", padding: 12, borderRadius: 4, background: "#fff", marginTop: 8 };
const summaryRow: React.CSSProperties = { display: "flex", gap: 16, marginBottom: 12, fontSize: 13, color: "#1d2327", flexWrap: "wrap" };
const sampleStyle: React.CSSProperties = { borderTop: "1px solid #e0e0e0", paddingTop: 8, marginTop: 8 };
const errorStyle: React.CSSProperties = { ...cardStyle, borderColor: "#d63638", color: "#d63638" };
const buttonStyle: React.CSSProperties = { background: "#2271b1", color: "#fff", border: "none", padding: "6px 14px", borderRadius: 4, cursor: "pointer", fontSize: 13 };
const countStyle: React.CSSProperties = { fontWeight: 600 };

function isError(r: unknown): r is ErrorShape {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === false;
}
function isSuccess(r: unknown): r is LinkAuditResult {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === true;
}

const TYPE_LABEL: Record<IssueType, string> = {
  chain_url: "chain URL",
  broken_internal: "broken internal",
  broken_external: "broken external",
  unprobed: "unprobed",
};

const TYPE_COLOR: Record<IssueType, string> = {
  chain_url: "#2271b1",
  broken_internal: "#d63638",
  broken_external: "#d63638",
  unprobed: "#9c6f00",
};

const TYPE_ORDER: IssueType[] = ["chain_url", "broken_internal", "broken_external", "unprobed"];

export function LinkAuditCard({ result, onSendChat }: { result: unknown; onSendChat?: (message: string) => void }) {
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

  const { summary, samples, probe_continuation } = result;
  const byType = summary.issues_by_type;
  const totalIssues = TYPE_ORDER.reduce((acc, t) => acc + (byType[t] ?? 0), 0);

  if (totalIssues === 0) {
    return (
      <div style={cardStyle}>
        <div>{__("No broken links found — scanned {posts} posts, {urls} unique URLs.")
          .replace("{posts}", String(summary.scanned_posts))
          .replace("{urls}", String(summary.unique_urls))}</div>
      </div>
    );
  }

  return (
    <div style={cardStyle}>
      <div style={summaryRow}>
        {TYPE_ORDER.map((t) => (
          <span key={t} style={{ color: TYPE_COLOR[t] }}>
            <span style={countStyle}>{byType[t] ?? 0}</span> {__(TYPE_LABEL[t])}
          </span>
        ))}
      </div>

      {summary.errors.length > 0 && (
        <div style={{ color: "#9c6f00", marginBottom: 8 }}>
          {summary.errors.map((e) => (<div key={e}>⚠ {e}</div>))}
        </div>
      )}

      {samples.slice(0, 5).map((s, idx) => (
        <div key={`${s.post_id}-${s.original_url}-${idx}`} style={sampleStyle}>
          <div>
            <strong>{s.post_title}</strong>
            <span style={{ color: "#646970", marginLeft: 6 }}>· {__(TYPE_LABEL[s.issue_type] ?? s.issue_type)}</span>
          </div>
          <div style={{ fontSize: 12, color: "#1d2327", marginTop: 4 }}>
            <span style={{ textDecoration: s.terminal_url ? "line-through" : "none", color: s.terminal_url ? "#d63638" : "#1d2327" }}>{s.original_url}</span>
            {s.original_status != null && <span style={{ color: "#666", marginLeft: 6 }}>({s.original_status})</span>}
            {s.terminal_url && (
              <>
                {" → "}
                <span style={{ color: "#00a32a" }}>{s.terminal_url}</span>
                {s.terminal_status != null && <span style={{ color: "#666", marginLeft: 6 }}>({s.terminal_status})</span>}
              </>
            )}
          </div>
          {!s.repair_able && s.manual_action && (
            <div style={{ fontSize: 11, color: "#646970", marginTop: 2 }}>{s.manual_action}</div>
          )}
        </div>
      ))}

      {probe_continuation && (
        <div style={{ fontSize: 12, color: "#9c6f00", marginTop: 8 }}>{probe_continuation.next_offset_hint}</div>
      )}

      {byType.chain_url > 0 && (
        <div style={{ marginTop: 12 }}>
          <button style={buttonStyle} onClick={() => onSendChat?.("fix all chain URL broken links")}>
            {__("Fix all chain URL links")} ({byType.chain_url})
          </button>
        </div>
      )}
    </div>
  );
}
