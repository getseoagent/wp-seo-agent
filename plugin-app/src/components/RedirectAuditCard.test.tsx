// plugin-app/src/components/RedirectAuditCard.test.tsx
import { render, screen, cleanup, fireEvent } from "@testing-library/react";
import { describe, it, expect, afterEach } from "vitest";
import { RedirectAuditCard } from "./RedirectAuditCard";

afterEach(cleanup);

const emptySources = {
  ok: true as const,
  summary: {
    total_rules: 0,
    active_sources: [],
    chain_count: 0,
    cycle_count: 0,
    dead_target_count: 0,
    apply_blocked_count: 0,
    conflict_count: 0,
    warnings: [],
  },
  samples: [],
  chains: [],
  chains_more_count: 0,
  cycles: [],
  cycles_more_count: 0,
  dead_targets: [],
  dead_targets_more_count: 0,
  conflicts: [],
};

const sampleFull = {
  ok: true as const,
  summary: {
    total_rules: 47,
    active_sources: ["redirection"],
    chain_count: 5,
    cycle_count: 1,
    dead_target_count: 2,
    apply_blocked_count: 0,
    conflict_count: 0,
    warnings: [],
  },
  samples: [
    {
      chain_head: "/old-product",
      hops: ["/old-product", "/product-v2", "/product"],
      terminal: "/product",
      terminal_status: 200,
      head_rule: { plugin_source: "redirection", raw_row_id: 1, source_url: "/old-product", target_url: "/product-v2", status_code: 301 },
      after_target: "/product",
      apply_blocked: false,
    },
  ],
  chains: [],
  chains_more_count: 0,
  cycles: [],
  cycles_more_count: 0,
  dead_targets: [],
  dead_targets_more_count: 0,
  conflicts: [],
};

describe("RedirectAuditCard", () => {
  it("renders error variant when result.ok is false", () => {
    const result = { ok: false, error: "audit_failed", message: "something broke" };
    render(<RedirectAuditCard result={result} onSendChat={() => {}} />);
    expect(screen.getByText("something broke")).toBeDefined();
    expect(screen.getByText("audit_failed")).toBeDefined();
  });

  it("renders 'no sources detected' when audit summary is empty", () => {
    render(<RedirectAuditCard result={emptySources} onSendChat={() => {}} />);
    expect(screen.getByText(/no redirect sources detected/i)).toBeDefined();
  });

  it("renders summary counters when audit has chains", () => {
    render(<RedirectAuditCard result={sampleFull} onSendChat={() => {}} />);
    expect(screen.getByText(/5 chains/i)).toBeDefined();
    expect(screen.getByText(/1 cycle/i)).toBeDefined();
    expect(screen.getByText(/2 dead targets/i)).toBeDefined();
    expect(screen.getAllByText(/old-product/).length).toBeGreaterThan(0);
  });

  it("hides apply CTA when all chains are apply_blocked", () => {
    const allBlocked = {
      ...emptySources,
      summary: {
        ...emptySources.summary,
        total_rules: 4,
        active_sources: ["htaccess"],
        chain_count: 2,
        apply_blocked_count: 2,
      },
      samples: [],  // empty samples == nothing apply-able
    };
    render(<RedirectAuditCard result={allBlocked} onSendChat={() => {}} />);
    expect(screen.queryByRole("button", { name: /apply all/i })).toBeNull();
  });

  it("fires onSendChat when Apply all button clicked", () => {
    let sent = "";
    const result = {
      ...sampleFull,
      summary: { ...sampleFull.summary, chain_count: 3, apply_blocked_count: 0 },
    };
    render(<RedirectAuditCard result={result} onSendChat={(m) => { sent = m; }} />);
    const button = screen.getByRole("button", { name: /apply all/i });
    fireEvent.click(button);
    expect(sent).toContain("apply all chain collapses");
  });
});
