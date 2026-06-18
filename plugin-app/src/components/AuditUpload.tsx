// plugin-app/src/components/AuditUpload.tsx
import { useRef, useState } from "react";
import { __ } from "../lib/i18n";
import { BULK_COLORS } from "./bulk-styles";

type Result = { tool: string; row_count: number };

export function AuditUpload({ restUrl, nonce, sessionId, onUploaded }: {
  restUrl: string; nonce: string; sessionId: string; onUploaded: (r: Result) => void;
}) {
  const ref = useRef<HTMLInputElement>(null);
  const [status, setStatus] = useState<{ kind: "idle" | "busy" | "done" | "error"; text?: string; result?: Result }>({ kind: "idle" });

  async function onChange(e: React.ChangeEvent<HTMLInputElement>) {
    const file = e.target.files?.[0];
    if (!file) return;
    setStatus({ kind: "busy" });
    try {
      const fd = new FormData();
      fd.append("file", file);
      const res = await fetch(`${restUrl}/audit/upload?session_id=${encodeURIComponent(sessionId)}`, {
        method: "POST", headers: { "X-WP-Nonce": nonce }, credentials: "same-origin", body: fd,
      });
      const json = await res.json() as Result & { message?: string };
      if (!res.ok) { setStatus({ kind: "error", text: json.message ?? __("Upload failed.") }); return; }
      setStatus({ kind: "done", result: json });
      onUploaded(json);
    } catch {
      setStatus({ kind: "error", text: __("Upload failed.") });
    } finally {
      if (ref.current) ref.current.value = "";
    }
  }

  return (
    <div style={{ fontSize: 12 }}>
      <input ref={ref} data-testid="audit-file-input" type="file" accept=".csv" style={{ display: "none" }} onChange={onChange} />
      <button type="button" onClick={() => ref.current?.click()}
        style={{ background: "transparent", border: `1px solid ${BULK_COLORS.borderGray}`, borderRadius: 4, padding: "4px 8px", cursor: "pointer", color: BULK_COLORS.primaryBlue }}>
        {__("Attach crawl CSV")}
      </button>
      {status.kind === "busy" && <span style={{ marginLeft: 8 }}>{__("Uploading…")}</span>}
      {status.kind === "done" && status.result && (
        <span style={{ marginLeft: 8, color: BULK_COLORS.applyGreen }}>
          {__("Uploaded crawl")} — {status.result.row_count} {__("rows")}
        </span>
      )}
      {status.kind === "error" && <span style={{ marginLeft: 8, color: BULK_COLORS.destructiveRed }}>{status.text}</span>}
    </div>
  );
}
