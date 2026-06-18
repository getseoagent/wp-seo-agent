import { describe, it, expect, afterEach, vi } from "vitest";
import { render, screen, fireEvent, cleanup } from "@testing-library/react";
import { SchemaCoverageCard } from "./SchemaCoverageCard";

afterEach(cleanup);

const baseData = {
  posts: [
    { post_id: 1, url: "https://x/p1", title: "Post 1", current: ["Article"], candidates: [] },
    { post_id: 2, url: "https://x/p2", title: "Post 2", current: [],          candidates: ["Article", "FAQPage"] },
  ],
  next_cursor: null,
  totals: { total_scanned: 2, with_any: 1, with_recommended: 1, gaps_total: 2 },
};

describe("SchemaCoverageCard", () => {
  it("renders totals summary line", () => {
    render(<SchemaCoverageCard result={baseData} onSendChat={() => {}} />);
    expect(screen.getByText(/2 posts scanned/i)).toBeDefined();
    expect(screen.getByText(/1 posts have schema/i)).toBeDefined();
    expect(screen.getByText(/1 posts missing schema/i)).toBeDefined();
  });

  it("renders per-type breakdown with candidates", () => {
    render(<SchemaCoverageCard result={baseData} onSendChat={() => {}} />);
    expect(screen.getByText("Article")).toBeDefined();
    expect(screen.getByText("FAQPage")).toBeDefined();
    expect(screen.getByText("HowTo")).toBeDefined();
    expect(screen.getAllByText(/1 candidates/i).length).toBeGreaterThanOrEqual(2);
  });

  it("Generate button emits chat message", () => {
    const send = vi.fn();
    render(<SchemaCoverageCard result={baseData} onSendChat={send} />);
    fireEvent.click(screen.getByRole("button", { name: /Generate schema/i }));
    expect(send).toHaveBeenCalledTimes(1);
    expect(send.mock.calls[0][0]).toMatch(/generate.*schema/i);
  });

  it("Scan-next button only when next_cursor is present", () => {
    const send = vi.fn();
    const { rerender } = render(<SchemaCoverageCard result={baseData} onSendChat={send} />);
    expect(screen.queryByRole("button", { name: /scan next/i })).toBeNull();
    rerender(<SchemaCoverageCard result={{ ...baseData, next_cursor: "50" }} onSendChat={send} />);
    const btn = screen.getByRole("button", { name: /scan next/i });
    fireEvent.click(btn);
    expect(send.mock.calls[0][0]).toMatch(/cursor=50/);
  });

  it("empty state when totals.total_scanned is 0", () => {
    render(<SchemaCoverageCard result={{ posts: [], next_cursor: null, totals: { total_scanned: 0, with_any: 0, with_recommended: 0, gaps_total: 0 } }} />);
    expect(screen.getByText(/no posts to scan/i)).toBeDefined();
  });

  it("renders error card on ok:false", () => {
    render(<SchemaCoverageCard result={{ ok: false, error: "scan_failed", message: "boom" }} />);
    expect(screen.getByText(/audit failed/i)).toBeDefined();
    expect(screen.getByText(/boom/)).toBeDefined();
  });
});
