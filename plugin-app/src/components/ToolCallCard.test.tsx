import { render, screen, fireEvent, cleanup } from "@testing-library/react";
import { describe, it, expect, afterEach } from "vitest";
import { ToolCallCard } from "./ToolCallCard";

afterEach(cleanup);

describe("ToolCallCard routing", () => {
  it("routes audit_broken_links result to LinkAuditCard", () => {
    const result = {
      ok: true,
      summary: {
        scanned_posts: 0,
        unique_urls: 0,
        cached_hits: 0,
        cold_probes: 0,
        probe_cap_hit: false,
        issues_by_type: {
          chain_url: 0,
          broken_internal: 0,
          broken_external: 0,
          unprobed: 0,
        },
        errors: [],
      },
      samples: [],
    };
    render(
      <ToolCallCard
        call={{ id: "1", name: "audit_broken_links", args: {}, result }}
      />,
    );
    // Result card lives in the collapsible body — expand it first.
    fireEvent.click(screen.getByText("audit_broken_links"));
    expect(screen.getByText(/no broken links found/i)).toBeDefined();
  });

  it("routes audit_hreflang result to HreflangAuditCard", () => {
    const result = {
      ok: true,
      summary: {
        scanned_pages: 0,
        fetched_pages: 0,
        cached_hits: 0,
        cold_fetches: 0,
        fetch_cap_hit: false,
        issues_by_type: {
          invalid_locale: 0,
          missing_return_tag: 0,
          dead_alternate: 0,
          duplicate_hreflang: 0,
          missing_x_default: 0,
          hreflang_on_single_language: 0,
        },
        errors: [],
      },
      samples: [],
    };
    render(
      <ToolCallCard
        call={{ id: "tc-hr", name: "audit_hreflang", args: {}, result }}
      />,
    );
    // Result card lives in the collapsible body — expand it first.
    fireEvent.click(screen.getByText("audit_hreflang"));
    expect(screen.getByText(/no hreflang issues found/i)).toBeDefined();
  });
});
