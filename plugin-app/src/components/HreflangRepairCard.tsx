import { __, sprintf } from "../lib/i18n";

type Applied = { post_id: number; url: string; additions: Array<{ hreflang: string; href: string }>; history_ids: number[] };
type Skipped = { url?: string; locale?: string; reason: string };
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

export function HreflangRepairCard({ result, onSendChat }: { result: unknown; onSendChat?: (text: string) => void }) {
  const r = asResult(result);
  if (!r) return <div style={box}>{__("No hreflang-repair result.")}</div>;
  const addedCount = r.applied.reduce((n, a) => n + a.additions.length, 0);
  return (
    <div style={box}>
      {/* Translators: %1$d = number of tags added, %2$d = number of pages */}
      <div>{sprintf(__("%1$d hreflang tags added across %2$d pages."), addedCount, r.applied.length)}</div>
      {r.applied.length > 0 && (
        <ul style={{ margin: "6px 0 0 16px" }}>
          {r.applied.map((a) => (
            <li key={a.post_id}>{a.url} <span style={muted}>(+{a.additions.length})</span></li>
          ))}
        </ul>
      )}
      {r.skipped.length > 0 && (
        <div style={{ marginTop: 8 }}>
          <div style={muted}>{__("Skipped (fix at source / not applicable):")}</div>
          <ul style={{ margin: "4px 0 0 16px" }}>
            {r.skipped.map((s, i) => <li key={i} style={muted}>{s.url ?? s.locale ?? __("(unknown)")} — {s.reason}</li>)}
          </ul>
        </div>
      )}
      {onSendChat && (
        <button style={btn} onClick={() => onSendChat("Re-audit hreflang to confirm the fixes.")}>
          {__("Re-audit")}
        </button>
      )}
    </div>
  );
}
