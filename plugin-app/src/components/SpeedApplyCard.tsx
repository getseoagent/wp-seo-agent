// plugin-app/src/components/SpeedApplyCard.tsx
import { __ } from "../lib/i18n";

type Applied = { scope: string; id: string; path: string; history_id: number };
type Skipped = { id: string; reason: string };
type Result = { applied: Applied[]; history_ids: number[]; skipped: Skipped[]; note?: string };

const box: React.CSSProperties = { border: "1px solid #dcdcde", borderRadius: 6, padding: 12, marginTop: 8 };
const muted: React.CSSProperties = { color: "#646970", fontSize: 12 };
const btn: React.CSSProperties = { background: "#2271b1", color: "#fff", border: 0, borderRadius: 4, padding: "6px 12px", cursor: "pointer", marginTop: 8 };

function asResult(x: unknown): Result | null {
  if (!x || typeof x !== "object") return null;
  const r = x as Record<string, unknown>;
  if (!Array.isArray(r.applied) || !Array.isArray(r.skipped)) return null;
  return x as Result;
}

export function SpeedApplyCard({ result, onSendChat }: { result: unknown; onSendChat?: (text: string) => void }) {
  const r = asResult(result);
  if (!r) return <div style={box}>{__("No speed-apply result.")}</div>;
  return (
    <div style={box}>
      <div><strong>{r.applied.length}</strong> {__("speed directives applied.")}</div>
      {r.applied.length > 0 && (
        <ul style={{ margin: "6px 0 0 16px" }}>
          {r.applied.map((a) => <li key={a.history_id}>{a.id} <span style={muted}>({a.scope})</span></li>)}
        </ul>
      )}
      {r.skipped.length > 0 && (
        <div style={{ marginTop: 8 }}>
          <div style={muted}>{__("Skipped:")}</div>
          <ul style={{ margin: "4px 0 0 16px" }}>
            {r.skipped.map((s, i) => <li key={i} style={muted}>{s.id} — {s.reason}</li>)}
          </ul>
        </div>
      )}
      {onSendChat && (
        <button style={btn} onClick={() => onSendChat("Re-audit the same URL with nocache to show the speed impact.")}>
          {__("Re-audit to see impact")}
        </button>
      )}
    </div>
  );
}
