// plugin-app/src/components/AltAuditCard.tsx
import { __ } from "../lib/i18n";

type AltEstimate = { images: number; est_tokens: number; est_usd: number; est_minutes: number; approximate: boolean };
type AltAuditResult = {
  count: number;
  sample: Array<{ attachment_id: number; filename: string; thumb_url: string }>;
  estimate: AltEstimate;
  disclosure: { can: string[]; cannot: string[] };
};

const box: React.CSSProperties = { border: "1px solid #dcdcde", borderRadius: 6, padding: 12, marginTop: 8 };
const muted: React.CSSProperties = { color: "#646970" };
const btn: React.CSSProperties = { background: "#2271b1", color: "#fff", border: 0, borderRadius: 4, padding: "6px 12px", cursor: "pointer", marginTop: 8 };

function asResult(x: unknown): AltAuditResult | null {
  if (!x || typeof x !== "object") return null;
  const r = x as Record<string, unknown>;
  if (typeof r.count !== "number" || typeof r.estimate !== "object") return null;
  return x as AltAuditResult;
}

export function AltAuditCard({ result, onSendChat }: { result: unknown; onSendChat?: (text: string) => void }) {
  const r = asResult(result);
  if (!r) return <div style={box}>{__("No alt-text audit data.")}</div>;
  const e = r.estimate;
  return (
    <div style={box}>
      <div><strong>{r.count}</strong> {__("images are missing alt text.")}</div>
      <div style={{ marginTop: 6 }}>
        {__("Estimated to generate")}: <strong>≈ ${e.est_usd.toFixed(4)}</strong>
        {", "}≈ {e.est_minutes} {__("min")}
        {" "}<span style={muted}>({(e.est_tokens / 1000).toFixed(1)}k {__("tokens, approximate")})</span>
      </div>
      {r.disclosure?.cannot?.length > 0 && (
        <div style={{ ...muted, marginTop: 8, fontSize: 12 }}>
          <div>{__("Not covered:")}</div>
          <ul style={{ margin: "4px 0 0 16px" }}>
            {r.disclosure.cannot.map((c, i) => <li key={i}>{c}</li>)}
          </ul>
        </div>
      )}
      {r.count > 0 && onSendChat && (
        <button style={btn} onClick={() => onSendChat("Generate alt text for the images missing alt (apply_image_alt).")}>
          {__("Generate alt text")}
        </button>
      )}
    </div>
  );
}
