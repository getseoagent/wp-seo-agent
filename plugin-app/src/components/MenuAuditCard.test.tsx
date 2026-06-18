import { render, screen, fireEvent, cleanup } from "@testing-library/react";
import { describe, it, expect, vi, afterEach } from "vitest";
import { MenuAuditCard } from "./MenuAuditCard";

afterEach(cleanup);

describe("MenuAuditCard", () => {
  it("renders nothing for an unrecognized payload", () => {
    const { container } = render(<MenuAuditCard result={null} />);
    expect(container.firstChild).toBeNull();
  });

  it("renders error shape", () => {
    render(<MenuAuditCard result={{ ok: false, error: "audit_failed", message: "db boom" }} />);
    expect(screen.getByText("audit_failed")).toBeDefined();
    expect(screen.getByText("db boom")).toBeDefined();
  });

  it("renders empty-state when no menus", () => {
    const result = {
      ok: true,
      summary: {
        total_menus: 0,
        total_items: 0,
        orphan_post_count: 0,
        orphan_term_count: 0,
        chain_url_count: 0,
        broken_url_count: 0,
        duplicate_count: 0,
        warnings: [] as string[],
      },
      samples: [],
      issues: [],
      issues_more_count: 0,
    };
    render(<MenuAuditCard result={result} />);
    expect(screen.getByText(/No nav menus/i)).toBeDefined();
  });

  it("renders summary + 5 samples with action chips", () => {
    const sample = {
      menu_item_id: 42,
      menu_id: 1,
      menu_name: "Primary",
      issue_type: "chain_url",
      item_type: "custom",
      object_id: 0,
      current_url: "https://example.test/old/",
      current_label: "Old",
      suggested_action: "repoint",
      suggested_url: "https://example.test/new/",
      reason: "redirect chain head",
      status_code: 301,
    };
    const result = {
      ok: true,
      summary: {
        total_menus: 1,
        total_items: 6,
        orphan_post_count: 2,
        orphan_term_count: 0,
        chain_url_count: 1,
        broken_url_count: 1,
        duplicate_count: 1,
        warnings: [] as string[],
      },
      samples: [sample],
      issues: [],
      issues_more_count: 0,
    };
    render(<MenuAuditCard result={result} />);
    expect(screen.getByText(/Primary/)).toBeDefined();
    expect(screen.getByText(/repoint/i)).toBeDefined();
    expect(screen.getByText("https://example.test/old/")).toBeDefined();
    expect(screen.getByText("https://example.test/new/")).toBeDefined();
  });

  it("fires onSendChat with apply-all message when button clicked", () => {
    const onSendChat = vi.fn();
    const sample = {
      menu_item_id: 42,
      menu_id: 1,
      menu_name: "Primary",
      issue_type: "chain_url",
      item_type: "custom",
      object_id: 0,
      current_url: "https://example.test/old/",
      current_label: "Old",
      suggested_action: "repoint",
      suggested_url: "https://example.test/new/",
      reason: "redirect chain head",
      status_code: 301,
    };
    const result = {
      ok: true,
      summary: {
        total_menus: 1, total_items: 6,
        orphan_post_count: 2, orphan_term_count: 0,
        chain_url_count: 1, broken_url_count: 0, duplicate_count: 0,
        warnings: [] as string[],
      },
      samples: [sample],
      issues: [],
      issues_more_count: 0,
    };
    render(<MenuAuditCard result={result} onSendChat={onSendChat} />);
    fireEvent.click(screen.getByRole("button", { name: /Apply/i }));
    expect(onSendChat).toHaveBeenCalledWith("apply all menu repairs");
  });

  it("hides apply button when only broken_url and duplicate present", () => {
    const result = {
      ok: true,
      summary: {
        total_menus: 1,
        total_items: 4,
        orphan_post_count: 0,
        orphan_term_count: 0,
        chain_url_count: 0,
        broken_url_count: 2,
        duplicate_count: 1,
        warnings: [] as string[],
      },
      samples: [],
      issues: [],
      issues_more_count: 0,
    };
    render(<MenuAuditCard result={result} />);
    expect(screen.queryByRole("button")).toBeNull();
  });
});
