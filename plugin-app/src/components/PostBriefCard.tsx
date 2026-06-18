// plugin-app/src/components/PostBriefCard.tsx
import { __ } from "../lib/i18n";

const box: React.CSSProperties = { border: "1px solid #dcdcde", borderRadius: 6, padding: 12, marginTop: 8 };
const muted: React.CSSProperties = { color: "#646970", fontSize: 12 };

export function PostBriefCard({ result }: { result: unknown }) {
  const r = result as Record<string, unknown> | null;
  if (!r || typeof r !== "object") return <div style={box}>{__("No brief result.")}</div>;
  if (typeof r.error === "string") return <div style={box}>{r.error}</div>;
  if (r.cleared === true) return <div style={box}>{__("Brief cleared for")} #{String(r.post_id)}.</div>;
  if (r.saved === true) {
    return (
      <div style={box}>
        <div><strong>{__("Brief saved")}</strong> — #{String(r.post_id)}</div>
        <div style={muted}>{String(r.instructions ?? "")}</div>
      </div>
    );
  }
  return <div style={box}>{__("No brief result.")}</div>;
}
