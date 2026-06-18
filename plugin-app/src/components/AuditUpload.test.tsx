// plugin-app/src/components/AuditUpload.test.tsx
import { render, screen, cleanup, fireEvent, waitFor } from "@testing-library/react";
import { describe, it, expect, afterEach, vi } from "vitest";
import { AuditUpload } from "./AuditUpload";

afterEach(cleanup);

describe("AuditUpload", () => {
  it("posts the file multipart with the nonce and shows a chip on success", async () => {
    const fetchMock = vi.fn().mockResolvedValue({
      ok: true, json: async () => ({ upload_id: 1, tool: "screaming_frog", row_count: 42 }),
    });
    vi.stubGlobal("fetch", fetchMock);

    render(<AuditUpload restUrl="https://x/wp-json/seoagent/v1" nonce="N" sessionId="sess-1" onUploaded={() => {}} />);
    const input = screen.getByTestId("audit-file-input") as HTMLInputElement;
    const file = new File(["Address,Status Code,Indexability\nhttps://x,200,Indexable\n"], "crawl.csv", { type: "text/csv" });
    fireEvent.change(input, { target: { files: [file] } });

    await waitFor(() => expect(screen.getByText(/42/)).toBeDefined());
    const [url, opts] = fetchMock.mock.calls[0];
    expect(String(url)).toContain("/audit/upload");
    expect((opts as any).headers["X-WP-Nonce"]).toBe("N");
    expect((opts as any).body).toBeInstanceOf(FormData);

    vi.unstubAllGlobals();
  });

  it("shows an error message when the upload is rejected", async () => {
    vi.stubGlobal("fetch", vi.fn().mockResolvedValue({ ok: false, status: 413, json: async () => ({ error: "file_too_large", message: "CSV exceeds the 10 MB limit." }) }));
    render(<AuditUpload restUrl="https://x/wp-json/seoagent/v1" nonce="N" sessionId="sess-1" onUploaded={() => {}} />);
    const file = new File(["x"], "crawl.csv", { type: "text/csv" });
    fireEvent.change(screen.getByTestId("audit-file-input"), { target: { files: [file] } });
    await waitFor(() => expect(screen.getByText(/10 MB/)).toBeDefined());
    vi.unstubAllGlobals();
  });
});
