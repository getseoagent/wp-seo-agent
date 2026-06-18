import { render, screen, cleanup, fireEvent } from "@testing-library/react";
import { describe, it, expect, afterEach, vi } from "vitest";
import { SchemaDefectAuditCard } from "./SchemaDefectAuditCard";

afterEach(cleanup);

const result = {
  summary: { scanned: 10, with_defects: 2, repairable_posts: 1, content_only_posts: 1 },
  posts: [
    { post_id: 2, title: "Broken", schemas: [{ type: "Article", defects: [{ field: "image", defect: "missing_image", repairable: true }] }] },
    { post_id: 5, title: "FAQ", schemas: [{ type: "FAQPage", defects: [{ field: "mainEntity", defect: "missing_main_entity", repairable: false }] }] },
  ],
  next_cursor: null,
};

describe("SchemaDefectAuditCard", () => {
  it("lists posts with defects", () => {
    render(<SchemaDefectAuditCard result={result} />);
    expect(screen.getByText(/Broken/)).toBeDefined();
    expect(screen.getByText(/missing_image/)).toBeDefined();
  });
  it("repair button calls onSendChat when repairable posts exist", () => {
    const onSendChat = vi.fn();
    render(<SchemaDefectAuditCard result={result} onSendChat={onSendChat} />);
    fireEvent.click(screen.getByText(/Repair/i));
    expect(onSendChat).toHaveBeenCalledWith(expect.stringContaining("2"));
  });
  it("hides the repair button when no defects are repairable", () => {
    const onSendChat = vi.fn();
    const noneRepairable = {
      summary: { scanned: 10, with_defects: 1, repairable_posts: 0, content_only_posts: 1 },
      posts: [
        { post_id: 5, title: "FAQ", schemas: [{ type: "FAQPage", defects: [{ field: "mainEntity", defect: "missing_main_entity", repairable: false }] }] },
      ],
      next_cursor: null,
    };
    render(<SchemaDefectAuditCard result={noneRepairable} onSendChat={onSendChat} />);
    expect(screen.queryByText(/Repair/i)).toBeNull();
  });
});
