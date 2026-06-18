import { describe, it, expect, afterEach, vi } from "vitest";
import { render, screen, fireEvent, cleanup } from "@testing-library/react";
import { SchemaProposalCard } from "./SchemaProposalCard";

afterEach(cleanup);

const baseData = {
  results: [
    { post_id: 142, status: "applied", type: "Article", adapter: "rank-math", history_id: 142 },
    { post_id: 198, status: "applied", type: "HowTo",   adapter: "rank-math", history_id: 198 },
    { post_id: 211, status: "skipped", reason: "ambiguous_content_type" },
    { post_id: 305, status: "skipped", reason: "insufficient_structure", type: "FAQPage" },
    { post_id: 156, status: "applied", type: "HowTo",   adapter: "rank-math", history_id: 156 },
  ],
};

describe("SchemaProposalCard", () => {
  it("renders one listitem per row", () => {
    render(<SchemaProposalCard result={baseData} />);
    expect(screen.getAllByRole("listitem")).toHaveLength(5);
  });

  it("summary counts applied vs skipped", () => {
    render(<SchemaProposalCard result={baseData} />);
    expect(screen.getByText(/3 applied/i)).toBeDefined();
    expect(screen.getByText(/2 skipped/i)).toBeDefined();
  });

  it("skipped rows show readable reason", () => {
    render(<SchemaProposalCard result={baseData} />);
    expect(screen.getByText(/ambiguous_content_type/)).toBeDefined();
    expect(screen.getByText(/insufficient_structure/)).toBeDefined();
    expect(screen.getByText(/FAQPage/)).toBeDefined();
  });

  it("undo button on applied row emits rollback chat with history_id", () => {
    const send = vi.fn();
    render(<SchemaProposalCard result={baseData} onSendChat={send} />);
    const undoButtons = screen.getAllByRole("button", { name: /undo/i });
    expect(undoButtons).toHaveLength(3);
    fireEvent.click(undoButtons[0]);
    expect(send).toHaveBeenCalledTimes(1);
    expect(send.mock.calls[0][0]).toMatch(/rollback.*142/);
  });

  it("skipped rows have no undo button (only 3 applied have one)", () => {
    render(<SchemaProposalCard result={baseData} />);
    expect(screen.getAllByRole("button", { name: /undo/i })).toHaveLength(3);
  });

  it("shows multi-active SEO banner when ≥2 adapters active", () => {
    render(<SchemaProposalCard result={baseData} multiActive={["rank-math", "yoast"]} />);
    expect(screen.getByText(/yoast/i)).toBeDefined();
    expect(screen.getByText(/also active/i)).toBeDefined();
  });

  it("no banner when only the primary adapter is active", () => {
    render(<SchemaProposalCard result={baseData} multiActive={["rank-math"]} />);
    expect(screen.queryByText(/also active/i)).toBeNull();
  });

  it("renders error card on ok:false", () => {
    render(<SchemaProposalCard result={{ ok: false, error: "scan_failed", message: "boom" }} />);
    expect(screen.getByText(/generation failed/i)).toBeDefined();
    expect(screen.getByText(/boom/)).toBeDefined();
  });
});
