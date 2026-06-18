import { render, screen, fireEvent, cleanup } from "@testing-library/react";
import { describe, it, expect, vi, afterEach } from "vitest";
import { LinkAuditCard } from "./LinkAuditCard";

afterEach(cleanup);

const emptyResult = {
  ok: true as const,
  summary: {
    scanned_posts: 12,
    unique_urls: 30,
    cached_hits: 30,
    cold_probes: 0,
    probe_cap_hit: false,
    issues_by_type: {
      chain_url: 0,
      broken_internal: 0,
      broken_external: 0,
      unprobed: 0,
    },
    errors: [] as string[],
  },
  samples: [],
};

const chainSample = {
  issue_type: "chain_url",
  post_id: 5,
  post_title: "About Us",
  original_url: "https://example.test/old/",
  terminal_url: "https://example.test/new/",
  original_status: 301,
  terminal_status: 200,
  link_text: "about page",
  repair_able: true,
};

const brokenInternalSample = {
  issue_type: "broken_internal",
  post_id: 7,
  post_title: "Blog Post",
  original_url: "https://example.test/gone/",
  terminal_url: null,
  original_status: 404,
  terminal_status: null,
  link_text: "missing link",
  repair_able: false,
  manual_action: "remove the link or point it at a live page",
};

const fullResult = {
  ok: true as const,
  summary: {
    scanned_posts: 40,
    unique_urls: 88,
    cached_hits: 50,
    cold_probes: 38,
    probe_cap_hit: false,
    issues_by_type: {
      chain_url: 2,
      broken_internal: 1,
      broken_external: 3,
      unprobed: 4,
    },
    errors: [] as string[],
  },
  samples: [chainSample, brokenInternalSample],
};

describe("LinkAuditCard", () => {
  it("renders empty-state copy when there are zero issues", () => {
    render(<LinkAuditCard result={emptyResult} onSendChat={() => {}} />);
    expect(screen.getByText(/no broken links found/i)).toBeDefined();
  });

  it("renders per-type counts for every issue type", () => {
    render(<LinkAuditCard result={fullResult} onSendChat={() => {}} />);
    expect(screen.getAllByText(/chain URL/i).length).toBeGreaterThan(0);
    expect(screen.getAllByText(/broken internal/i).length).toBeGreaterThan(0);
    expect(screen.getByText(/broken external/i)).toBeDefined();
    expect(screen.getByText(/unprobed/i)).toBeDefined();
    expect(screen.getAllByText("2").length).toBeGreaterThan(0);
    expect(screen.getAllByText("1").length).toBeGreaterThan(0);
    expect(screen.getAllByText("3").length).toBeGreaterThan(0);
    expect(screen.getAllByText("4").length).toBeGreaterThan(0);
  });

  it("shows the fix-all CTA and fires onSendChat once when chain_url > 0", () => {
    const onSendChat = vi.fn();
    render(<LinkAuditCard result={fullResult} onSendChat={onSendChat} />);
    const button = screen.getByRole("button", { name: /fix all chain URL/i });
    fireEvent.click(button);
    expect(onSendChat).toHaveBeenCalledTimes(1);
    expect(onSendChat.mock.calls[0][0]).toMatch(/fix all chain URL broken links/i);
  });

  it("hides the fix-all CTA when chain_url is 0", () => {
    const noChain = {
      ...fullResult,
      summary: {
        ...fullResult.summary,
        issues_by_type: { ...fullResult.summary.issues_by_type, chain_url: 0 },
      },
      samples: [brokenInternalSample],
    };
    render(<LinkAuditCard result={noChain} onSendChat={() => {}} />);
    expect(screen.queryByRole("button", { name: /fix all chain URL/i })).toBeNull();
  });

  it("renders the manual_action hint for a non-repair_able sample", () => {
    render(<LinkAuditCard result={fullResult} onSendChat={() => {}} />);
    expect(screen.getByText(/remove the link or point it at a live page/i)).toBeDefined();
  });

  it("renders the probe_continuation hint when the probe cap was hit", () => {
    const capped = {
      ...fullResult,
      summary: { ...fullResult.summary, probe_cap_hit: true },
      probe_continuation: {
        remaining_uncached_urls: 37,
        next_offset_hint: "call audit_broken_links again — cache is warm now, will cover ~50 more",
      },
    };
    render(<LinkAuditCard result={capped} onSendChat={() => {}} />);
    expect(screen.getByText(/cache is warm now/i)).toBeDefined();
  });
});
