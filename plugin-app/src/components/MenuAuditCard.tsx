// plugin-app/src/components/MenuAuditCard.tsx
import { __ } from "../lib/i18n";

type Summary = {
  total_menus: number;
  total_items: number;
  orphan_post_count: number;
  orphan_term_count: number;
  chain_url_count: number;
  broken_url_count: number;
  duplicate_count: number;
  warnings: string[];
};

type Sample = {
  menu_item_id: number;
  menu_id: number;
  menu_name: string;
  issue_type: string;
  item_type: string;
  object_id: number;
  current_url: string;
  current_label: string;
  suggested_action: string;
  suggested_url: string | null;
  reason: string;
  status_code: number | null;
};

type SuccessShape = {
  ok: true;
  summary: Summary;
  samples: Sample[];
  issues: unknown[];
  issues_more_count: number;
};

type ErrorShape = { ok: false; error: string; message?: string };

const cardStyle: React.CSSProperties = { border: "1px solid #c3c4c7", padding: 12, borderRadius: 4, background: "#fff", marginTop: 8 };
const summaryRow: React.CSSProperties = { display: "flex", gap: 16, marginBottom: 12, fontSize: 13, color: "#1d2327", flexWrap: "wrap" };
const sampleStyle: React.CSSProperties = { borderTop: "1px solid #e0e0e0", paddingTop: 8, marginTop: 8 };
const chipBase: React.CSSProperties = { fontSize: 11, padding: "2px 6px", borderRadius: 4, marginRight: 6, color: "#fff" };
const errorStyle: React.CSSProperties = { ...cardStyle, borderColor: "#d63638", color: "#d63638" };
const buttonStyle: React.CSSProperties = { background: "#2271b1", color: "#fff", border: "none", padding: "6px 14px", borderRadius: 4, cursor: "pointer", fontSize: 13 };

function isError(r: unknown): r is ErrorShape {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === false;
}
function isSuccess(r: unknown): r is SuccessShape {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === true;
}

const ACTION_COLOR: Record<string, string> = {
  repoint: "#2271b1",
  remove: "#9c6f00",
  manual: "#646970",
};

const TYPE_LABEL: Record<string, string> = {
  orphan_post: "orphan post",
  orphan_term: "orphan term",
  chain_url: "chain URL",
  broken_url: "broken URL",
  duplicate: "duplicate",
};

export function MenuAuditCard({ result, onSendChat }: { result: unknown; onSendChat?: (message: string) => void }) {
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

  if (summary.total_menus === 0) {
    return (
      <div style={cardStyle}>
        <div>{__("No nav menus found — set up a menu under Appearance → Menus first.")}</div>
      </div>
    );
  }

  const autoFixable = summary.chain_url_count + summary.orphan_post_count + summary.orphan_term_count;

  return (
    <div style={cardStyle}>
      <div style={summaryRow}>
        <span>{summary.total_menus} {__("menus")}, {summary.total_items} {__("items")}</span>
        {summary.chain_url_count > 0 && <span>{summary.chain_url_count} {__("chain URLs")}</span>}
        {summary.orphan_post_count > 0 && <span>{summary.orphan_post_count} {__("orphan posts")}</span>}
        {summary.orphan_term_count > 0 && <span>{summary.orphan_term_count} {__("orphan terms")}</span>}
        {summary.broken_url_count > 0 && <span style={{ color: "#d63638" }}>{summary.broken_url_count} {__("broken URLs")}</span>}
        {summary.duplicate_count > 0 && <span style={{ color: "#9c6f00" }}>{summary.duplicate_count} {__("duplicates")}</span>}
      </div>

      {summary.warnings.length > 0 && (
        <div style={{ color: "#9c6f00", marginBottom: 8 }}>
          {summary.warnings.map((w) => (<div key={w}>⚠ {w}</div>))}
        </div>
      )}

      {samples.map((s) => (
        <div key={s.menu_item_id} style={sampleStyle}>
          <div>
            <span style={{ ...chipBase, background: ACTION_COLOR[s.suggested_action] ?? "#646970" }}>{s.suggested_action}</span>
            <strong>{s.menu_name}</strong>
            <span style={{ color: "#646970", marginLeft: 6 }}>· {TYPE_LABEL[s.issue_type] ?? s.issue_type}</span>
          </div>
          <div style={{ fontSize: 12, color: "#1d2327", marginTop: 4 }}>
            <span>{s.current_label}</span>
            {" · "}
            <span style={{ textDecoration: s.suggested_url ? "line-through" : "none", color: s.suggested_url ? "#d63638" : "#1d2327" }}>{s.current_url}</span>
            {s.suggested_url && (
              <>
                {" → "}
                <span style={{ color: "#00a32a" }}>{s.suggested_url}</span>
              </>
            )}
          </div>
          <div style={{ fontSize: 11, color: "#646970", marginTop: 2 }}>{s.reason}</div>
        </div>
      ))}

      {autoFixable > 0 && (
        <div style={{ marginTop: 12 }}>
          <button style={buttonStyle} onClick={() => onSendChat?.("apply all menu repairs")}>
            {__("Apply all {count} auto-fixes").replace("{count}", String(autoFixable))}
          </button>
        </div>
      )}
    </div>
  );
}
