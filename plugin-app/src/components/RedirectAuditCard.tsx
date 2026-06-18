// plugin-app/src/components/RedirectAuditCard.tsx
import { __ } from "../lib/i18n";

type Summary = {
  total_rules: number;
  active_sources: string[];
  chain_count: number;
  cycle_count: number;
  dead_target_count: number;
  apply_blocked_count: number;
  conflict_count: number;
  warnings: string[];
};

type Sample = {
  chain_head: string;
  hops: string[];
  terminal: string;
  terminal_status: number;
  head_rule: {
    plugin_source: string;
    raw_row_id: number;
    source_url: string;
    target_url: string;
    status_code: number;
  };
  after_target: string;
  apply_blocked: boolean;
};

type SuccessShape = {
  ok: true;
  summary: Summary;
  samples: Sample[];
  chains: unknown[];
  chains_more_count: number;
  cycles: unknown[];
  cycles_more_count: number;
  dead_targets: unknown[];
  dead_targets_more_count: number;
  conflicts: unknown[];
};

type ErrorShape = { ok: false; error: string; message?: string };

const cardStyle: React.CSSProperties = { border: "1px solid #c3c4c7", padding: 12, borderRadius: 4, background: "#fff", marginTop: 8 };
const summaryRow: React.CSSProperties = { display: "flex", gap: 16, marginBottom: 12, fontSize: 13, color: "#1d2327", flexWrap: "wrap" };
const sampleStyle: React.CSSProperties = { borderTop: "1px solid #e0e0e0", paddingTop: 8, marginTop: 8 };
const hopsStyle: React.CSSProperties = { fontFamily: "monospace", fontSize: 12, color: "#666" };
const errorStyle: React.CSSProperties = { ...cardStyle, borderColor: "#d63638", color: "#d63638" };
const buttonStyle: React.CSSProperties = { background: "#2271b1", color: "#fff", border: "none", padding: "6px 14px", borderRadius: 4, cursor: "pointer", fontSize: 13 };

function isError(r: unknown): r is ErrorShape {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === false;
}
function isSuccess(r: unknown): r is SuccessShape {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === true;
}

export function RedirectAuditCard({ result, onSendChat }: { result: unknown; onSendChat?: (message: string) => void }) {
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

  const { summary, samples } = result;

  if (summary.total_rules === 0 && summary.active_sources.length === 0) {
    return (
      <div style={cardStyle}>
        <div>{__("No redirect sources detected — install Redirection / Rank Math / AIOSEO or define static redirects in .htaccess.")}</div>
      </div>
    );
  }

  const hasApplyableSamples = samples.length > 0;
  const applyChainCount = summary.chain_count - summary.apply_blocked_count;

  return (
    <div style={cardStyle}>
      <div style={summaryRow}>
        <span>{summary.chain_count} {__("chains")}</span>
        <span>{summary.cycle_count} {summary.cycle_count === 1 ? __("cycle") : __("cycles")}</span>
        <span>{summary.dead_target_count} {__("dead targets")}</span>
        {summary.apply_blocked_count > 0 && (
          <span style={{ color: "#9c6f00" }}>{summary.apply_blocked_count} {__("apply-blocked (.htaccess)")}</span>
        )}
      </div>

      {summary.warnings.length > 0 && (
        <div style={{ color: "#9c6f00", marginBottom: 8 }}>
          {summary.warnings.map((w) => (<div key={w}>⚠ {w}</div>))}
        </div>
      )}

      {samples.map((s) => (
        <div key={s.chain_head} style={sampleStyle}>
          <div style={hopsStyle}>{s.hops.join(" → ")}</div>
          <div style={{ fontSize: 12, color: "#1d2327", marginTop: 2 }}>
            <span style={{ textDecoration: "line-through", color: "#d63638" }}>{s.head_rule.target_url}</span>
            {" → "}
            <span style={{ color: "#00a32a" }}>{s.after_target}</span>
            <span style={{ marginLeft: 8, color: "#666" }}>({s.head_rule.plugin_source}, status {s.terminal_status})</span>
          </div>
        </div>
      ))}

      {hasApplyableSamples && applyChainCount > 0 && (
        <div style={{ marginTop: 12 }}>
          <button style={buttonStyle} onClick={() => onSendChat?.(`apply all chain collapses`)}>
            {__("Apply all {count} chain collapses").replace("{count}", String(applyChainCount))}
          </button>
        </div>
      )}
    </div>
  );
}
