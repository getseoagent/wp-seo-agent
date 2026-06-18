import { useState } from "react";
import { RewriteCard } from "./RewriteCard";
import { BulkSummaryCard } from "./BulkSummaryCard";
import { SpeedAuditCard } from "./SpeedAuditCard";
import { RedirectAuditCard } from "./RedirectAuditCard";
import { MenuAuditCard } from "./MenuAuditCard";
import { LinkAuditCard } from "./LinkAuditCard";
import { HreflangAuditCard } from "./HreflangAuditCard";
import { SchemaCoverageCard } from "./SchemaCoverageCard";
import { SchemaProposalCard } from "./SchemaProposalCard";
import { GscAttributionCard } from "./GscAttributionCard";
import { AltAuditCard } from "./AltAuditCard";
import { SpeedApplyCard } from "./SpeedApplyCard";
import { HreflangRepairCard } from "./HreflangRepairCard";
import { SchemaDefectAuditCard } from "./SchemaDefectAuditCard";
import { SchemaRepairCard } from "./SchemaRepairCard";
import { ContentSpeedFixCard } from "./ContentSpeedFixCard";
import { PostBriefCard } from "./PostBriefCard";

/**
 * Plan 4-B: apply_style_to_batch returns immediately with {status:"running"}
 * — the per-job summary card is rendered separately by Chat.tsx via
 * useJobPolling on terminal status. Inside ToolCallCard we just acknowledge
 * the kick-off so the chat history shows what happened.
 */
function renderApplyResult(result: unknown): JSX.Element {
  const r = (result ?? {}) as { job_id?: string; status?: string; total?: number };
  if (r.status === "running" && r.job_id) {
    return (
      <div style={{ padding: "4px 0", fontSize: 12 }}>
        <strong>Job {r.job_id} started</strong> — running over {r.total ?? "?"} post(s). Watch progress below.
      </div>
    );
  }
  // Fallback for any other shape (e.g. early validation error from dispatchTool)
  return <div>{JSON.stringify(result, null, 2)}</div>;
}

export type ToolCall = {
  id: string;
  name: string;
  args: unknown;
  result?: unknown;
};

const cardStyle: React.CSSProperties = {
  alignSelf: "flex-start",
  maxWidth: "78%",
  background: "#f6f7f7",
  border: "1px solid #dbe4ec",
  borderRadius: 8,
  fontSize: 12,
  fontFamily: "ui-monospace, SFMono-Regular, monospace",
  color: "#1d2327",
};

const headerStyle: React.CSSProperties = {
  padding: "6px 10px",
  display: "flex",
  alignItems: "center",
  gap: 8,
  cursor: "pointer",
  userSelect: "none",
};

const bodyStyle: React.CSSProperties = {
  borderTop: "1px solid #dbe4ec",
  padding: "8px 10px",
  whiteSpace: "pre-wrap",
  maxHeight: 200,
  overflow: "auto",
};

function summarize(args: unknown): string {
  if (args === null || typeof args !== "object") return "";
  const entries = Object.entries(args as Record<string, unknown>);
  if (entries.length === 0) return "()";
  const inside = entries.map(([k, v]) => `${k}=${JSON.stringify(v)}`).join(", ");
  return `(${inside.length > 60 ? inside.slice(0, 57) + "…" : inside})`;
}

export function ToolCallCard({ call, onSendChat }: { call: ToolCall; onSendChat?: (text: string) => void }) {
  const [open, setOpen] = useState(false);
  const status = call.result === undefined ? "…" : "✓";
  return (
    <div style={cardStyle}>
      <div style={headerStyle} onClick={() => setOpen(o => !o)}>
        <span>{status}</span>
        <strong>{call.name}</strong>
        <span>{summarize(call.args)}</span>
        <span style={{ marginLeft: "auto", color: "#646970" }}>{open ? "▾" : "▸"}</span>
      </div>
      {open && (
        <div style={bodyStyle}>
          <div><strong>args</strong></div>
          <div>{JSON.stringify(call.args, null, 2)}</div>
          {call.result !== undefined && (
            <>
              <div style={{ marginTop: 8 }}><strong>result</strong></div>
              {call.name === "propose_seo_rewrites"
                ? <RewriteCard result={call.result} onSendChat={onSendChat} />
                : call.name === "rollback"
                  ? <BulkSummaryCard result={call.result} onSendChat={onSendChat} />
                  : call.name === "apply_style_to_batch"
                    ? renderApplyResult(call.result)
                    : call.name === "audit_url_speed"
                      ? <SpeedAuditCard result={call.result} />
                      : call.name === "audit_redirects"
                        ? <RedirectAuditCard result={call.result} onSendChat={onSendChat} />
                        : call.name === "audit_menu"
                          ? <MenuAuditCard result={call.result} onSendChat={onSendChat} />
                          : call.name === "audit_broken_links"
                            ? <LinkAuditCard result={call.result} onSendChat={onSendChat} />
                            : call.name === "audit_hreflang"
                              ? <HreflangAuditCard result={call.result} />
                              : call.name === "audit_schema_coverage"
                                ? <SchemaCoverageCard result={call.result} onSendChat={onSendChat} />
                                : call.name === "generate_apply_schema"
                                  ? <SchemaProposalCard result={call.result} onSendChat={onSendChat} />
                                  : call.name === "gsc_attribution" || call.name === "gsc_query"
                                    ? <GscAttributionCard result={call.result} />
                                    : call.name === "audit_image_alt"
                                      ? <AltAuditCard result={call.result} onSendChat={onSendChat} />
                                      : call.name === "apply_speed_fixes"
                                        ? <SpeedApplyCard result={call.result} onSendChat={onSendChat} />
                                        : call.name === "apply_hreflang_repair"
                                          ? <HreflangRepairCard result={call.result} onSendChat={onSendChat} />
                                          : call.name === "audit_schema"
                                            ? <SchemaDefectAuditCard result={call.result} onSendChat={onSendChat} />
                                            : call.name === "apply_schema_repair"
                                              ? <SchemaRepairCard result={call.result} onSendChat={onSendChat} />
                                              : call.name === "apply_content_speed_fixes"
                                                ? <ContentSpeedFixCard result={call.result} />
                                                : call.name === "set_post_brief" || call.name === "clear_post_brief"
                                                  ? <PostBriefCard result={call.result} />
                                                  : <div>{JSON.stringify(call.result, null, 2)}</div>}
            </>
          )}
        </div>
      )}
    </div>
  );
}
