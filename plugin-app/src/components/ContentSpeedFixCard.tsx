// plugin-app/src/components/ContentSpeedFixCard.tsx
import { __ } from "../lib/i18n";

type PostResult = {
  post_id: number;
  applied: Array<{ fix: string; history_id: number }>;
  skipped: Array<{ fix: string; reason: string; src?: string }>;
  error?: string;
};
type SyncResult = { posts: PostResult[]; history_ids: number[]; job_id: string };
type JobResult = { job_id: string; status: string; note?: string };

const box: React.CSSProperties = { border: "1px solid #dcdcde", borderRadius: 6, padding: 12, marginTop: 8 };
const muted: React.CSSProperties = { color: "#646970", fontSize: 12 };

function asSync(x: unknown): SyncResult | null {
  if (!x || typeof x !== "object" || !Array.isArray((x as any).posts)) return null;
  return x as SyncResult;
}
function asJob(x: unknown): JobResult | null {
  if (!x || typeof x !== "object" || Array.isArray((x as any).posts)) return null;
  if (typeof (x as any).job_id !== "string" || typeof (x as any).status !== "string") return null;
  return x as JobResult;
}

export function ContentSpeedFixCard({ result }: { result: unknown }) {
  const job = asJob(result);
  if (job) {
    return <div style={box}><strong>{job.status}</strong>{job.note ? <div style={muted}>{job.note}</div> : null}</div>;
  }
  const r = asSync(result);
  if (!r) return <div style={box}>{__("No content-fix result.")}</div>;
  const totalApplied = r.posts.reduce((n, p) => n + p.applied.length, 0);
  return (
    <div style={box}>
      <div><strong>{totalApplied}</strong> {__("image fixes applied.")}</div>
      {r.posts.map((p) => (
        <div key={p.post_id} style={{ marginTop: 8 }}>
          <div>#{p.post_id}: {p.applied.length} {__("applied")}{p.error ? <span style={muted}> — {p.error}</span> : null}</div>
          {p.skipped.length > 0 && (
            <ul style={{ margin: "4px 0 0 16px" }}>
              {p.skipped.map((s, i) => (
                <li key={i} style={muted}>{s.fix} — {s.reason}{s.src ? ` (${s.src})` : ""}</li>
              ))}
            </ul>
          )}
        </div>
      ))}
    </div>
  );
}
