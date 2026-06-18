import { __ } from "../lib/i18n";

export interface SchemaProposalRow {
  post_id: number;
  status: "applied" | "skipped";
  type?: "Article" | "FAQPage" | "HowTo";
  adapter?: string;
  history_id?: number | string;
  reason?: string;
}

export interface SchemaProposalData {
  results: SchemaProposalRow[];
}

const cardStyle: React.CSSProperties = { border: "1px solid #c3c4c7", padding: 12, borderRadius: 4, background: "#fff", marginTop: 8 };
const summaryStyle: React.CSSProperties = { fontSize: 12, color: "#646970", marginTop: 8 };
const rowAppliedStyle: React.CSSProperties = { padding: "6px 0", borderBottom: "1px solid #f0f0f1", fontSize: 12, display: "flex", alignItems: "center", gap: 8, flexWrap: "wrap" };
const rowSkippedStyle: React.CSSProperties = { ...rowAppliedStyle, color: "#646970" };
const undoButtonStyle: React.CSSProperties = { marginLeft: "auto", padding: "2px 8px", borderRadius: 3, border: "1px solid #2271b1", background: "#fff", color: "#2271b1", cursor: "pointer", fontSize: 11 };
const bannerStyle: React.CSSProperties = { padding: "6px 10px", marginBottom: 8, border: "1px solid #f0b849", background: "#fef8ee", borderRadius: 3, fontSize: 12, color: "#1d2327" };
const errorStyle: React.CSSProperties = { ...cardStyle, borderColor: "#d63638", color: "#d63638" };

function isResults(r: unknown): r is SchemaProposalData {
  return typeof r === "object" && r !== null && Array.isArray((r as SchemaProposalData).results);
}

function isError(r: unknown): r is { ok: false; error?: string; message?: string } {
  return typeof r === "object" && r !== null && (r as { ok?: boolean }).ok === false;
}

export function SchemaProposalCard({ result, onSendChat, multiActive }: {
  result: unknown;
  onSendChat?: (text: string) => void;
  multiActive?: string[];
}): JSX.Element {
  if (isError(result)) {
    return (
      <div style={errorStyle}>
        <strong>{__("Schema generation failed")}</strong>
        <div style={{ marginTop: 4 }}>{result.message ?? result.error}</div>
      </div>
    );
  }
  if (!isResults(result)) {
    return <div style={cardStyle}>{JSON.stringify(result, null, 2)}</div>;
  }

  const rows = result.results;
  const applied = rows.filter((r) => r.status === "applied").length;
  const skipped = rows.length - applied;
  const primary = rows.find((r) => r.adapter)?.adapter ?? "";
  const others = (multiActive ?? []).filter((a) => a !== primary);
  const send = onSendChat ?? (() => {});

  return (
    <div style={cardStyle}>
      <strong>
        {__("Schema applied")} — {rows.length} {__("posts")}
      </strong>
      {others.length > 0 && (
        <div style={{ ...bannerStyle, marginTop: 8 }}>
          {__("Writing to")} <strong>{primary}</strong> ({__("primary")}). {others.join(", ")} {__("also active — their auto-Article schema may coexist.")}
        </div>
      )}
      <ul role="list" style={{ listStyle: "none", padding: 0, margin: "8px 0 0 0" }}>
        {rows.map((r, i) => (
          <li key={`${r.post_id}-${i}`} role="listitem" style={r.status === "applied" ? rowAppliedStyle : rowSkippedStyle}>
            <span>{r.status === "applied" ? "✓" : "⊘"}</span>
            <strong>post #{r.post_id}</strong>
            {r.status === "applied" && r.type && r.adapter && (
              <>
                <span>{r.type} → {r.adapter}</span>
                {r.history_id !== undefined && r.history_id !== null && (
                  <button
                    type="button"
                    aria-label={`Undo post ${r.post_id}`}
                    style={undoButtonStyle}
                    onClick={() => send(`${__("rollback history_id")} ${r.history_id}`)}
                  >
                    {__("undo")}
                  </button>
                )}
              </>
            )}
            {r.status === "skipped" && (
              <span> · {__("skipped")}: {r.reason ?? "unknown"}{r.type ? ` (${r.type})` : ""}</span>
            )}
          </li>
        ))}
      </ul>
      <div style={summaryStyle}>
        {primary && <>{__("Adapter")}: {primary} · </>}
        {applied} {__("applied")} · {skipped} {__("skipped")}
      </div>
    </div>
  );
}
