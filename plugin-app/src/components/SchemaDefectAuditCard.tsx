import { __, sprintf } from "../lib/i18n";

type Defect = { field: string; defect: string; repairable: boolean };
type SchemaRow = { type: string; defects: Defect[] };
type Post = { post_id: number; title: string; schemas: SchemaRow[] };
type Result = {
  summary: { scanned: number; with_defects: number; repairable_posts: number; content_only_posts: number };
  posts: Post[];
  next_cursor: string | null;
};

const box: React.CSSProperties = { border: "1px solid #dcdcde", borderRadius: 6, padding: 12, marginTop: 8 };
const muted: React.CSSProperties = { color: "#646970", fontSize: 12 };
const btn: React.CSSProperties = { background: "#2271b1", color: "#fff", border: 0, borderRadius: 4, padding: "6px 12px", cursor: "pointer", marginTop: 8 };

function asResult(x: unknown): Result | null {
  if (!x || typeof x !== "object") return null;
  const r = x as Record<string, unknown>;
  if (!Array.isArray(r.posts) || typeof r.summary !== "object") return null;
  return x as Result;
}

export function SchemaDefectAuditCard({ result, onSendChat }: { result: unknown; onSendChat?: (text: string) => void }) {
  const r = asResult(result);
  if (!r) return <div style={box}>{__("No schema-audit result.")}</div>;
  const repairableIds = r.posts.filter((p) => p.schemas.some((s) => s.defects.some((d) => d.repairable))).map((p) => p.post_id);
  return (
    <div style={box}>
      {/* Translators: %1$d = posts with defects, %2$d = auto-fixable posts, %3$d = content-only posts */}
      <div>{sprintf(__("%1$d posts with schema defects (%2$d auto-fixable, %3$d content-only)."), r.summary.with_defects, r.summary.repairable_posts, r.summary.content_only_posts)}</div>
      {r.posts.length > 0 && (
        <ul style={{ margin: "6px 0 0 16px" }}>
          {r.posts.map((p) => (
            <li key={p.post_id}>
              {p.title || `#${p.post_id}`}{" "}
              <span style={muted}>
                {p.schemas.map((s) => `${s.type}: ${s.defects.map((d) => d.defect).join(", ")}`).join(" · ")}
              </span>
            </li>
          ))}
        </ul>
      )}
      {onSendChat && repairableIds.length > 0 && (
        <button type="button" style={btn} onClick={() => onSendChat(`Repair schema for posts ${repairableIds.join(", ")}.`)}>
          {__("Repair")}
        </button>
      )}
    </div>
  );
}
