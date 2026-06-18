import { render, screen, cleanup, fireEvent } from "@testing-library/react";
import { describe, it, expect, afterEach, vi } from "vitest";
import { SchemaRepairCard } from "./SchemaRepairCard";

afterEach(cleanup);

const result = {
  applied: [{ post_id: 2, type: "Article", added_fields: ["image", "datePublished"], history_id: 9 }],
  skipped: [{ post_id: 5, type: "FAQPage", reason: "unsupported_type" }, { post_id: 7, type: "Article", field: "publisher", reason: "no_site_logo" }],
};

describe("SchemaRepairCard", () => {
  it("lists applied and skipped", () => {
    render(<SchemaRepairCard result={result} />);
    expect(screen.getByText(/Article/)).toBeDefined();
    expect(screen.getByText(/unsupported_type/)).toBeDefined();
  });
  it("re-audit button calls onSendChat", () => {
    const onSendChat = vi.fn();
    render(<SchemaRepairCard result={result} onSendChat={onSendChat} />);
    fireEvent.click(screen.getByText(/Re-audit/i));
    expect(onSendChat).toHaveBeenCalled();
  });
});
