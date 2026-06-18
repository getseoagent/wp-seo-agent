import { __, sprintf } from "../lib/i18n";

type Applied = { post_id: number; type: string; added_fields: string[]; history_id: number };
type Skipped = { post_id?: number; type?: string; field?: string; reason: string; message?: string };
type Result = { applied: Applied[]; skipped: Skipped[] };

const box: React.CSSProperties = { border: "1px solid #dcdcde", borderRadius: 6, padding: 12, marginTop: 8 };
const muted: React.CSSProperties = { color: "#646970", fontSize: 12 };
const btn: React.CSSProperties = { background: "#2271b1", color: "#fff", border: 0, borderRadius: 4, padding: "6px 12px", cursor: "pointer", marginTop: 8 };

function asResult(x: unknown): Result | null {
  if (!x || typeof x !== "object") return null;
  const r = x as Record<string, unknown>;
  if (!Array.isArray(r.applied) || !Array.isArray(r.skipped)) return null;
  return x as Result;
}

export function SchemaRepairCard({ result, onSendChat }: { result: unknown; onSendChat?: (text: string) => void }) {
  const r = asResult(result);
  if (!r) return <div style={box}>{__("No schema-repair result.")}</div>;
  const fields = r.applied.reduce((n, a) => n + a.added_fields.length, 0);
  return (
    <div style={box}>
      {/* Translators: %1$d = number of fields backfilled, %2$d = number of posts */}
      <div>{sprintf(__("%1$d schema fields backfilled across %2$d posts."), fields, r.applied.length)}</div>
      {r.applied.length > 0 && (
        <ul style={{ margin: "6px 0 0 16px" }}>
          {r.applied.map((a) => (
            <li key={`${a.post_id}:${a.type}`}>#{a.post_id} {a.type} <span style={muted}>(+{a.added_fields.join(", ")})</span></li>
          ))}
        </ul>
      )}
      {r.skipped.length > 0 && (
        <div style={{ marginTop: 8 }}>
          <div style={muted}>{__("Skipped (fix at source / not applicable):")}</div>
          <ul style={{ margin: "4px 0 0 16px" }}>
            {r.skipped.map((s, i) => <li key={i} style={muted}>#{s.post_id ?? "?"} {s.field ?? s.type ?? ""} — {s.reason}{s.message ? ` (${s.message})` : ""}</li>)}
          </ul>
        </div>
      )}
      {onSendChat && (
        <button type="button" style={btn} onClick={() => onSendChat("Re-audit schema to confirm the fixes.")}>{__("Re-audit")}</button>
      )}
    </div>
  );
}
