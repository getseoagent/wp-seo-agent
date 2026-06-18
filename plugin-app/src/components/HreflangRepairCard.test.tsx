import { render, screen, cleanup, fireEvent } from "@testing-library/react";
import { describe, it, expect, afterEach, vi } from "vitest";
import { HreflangRepairCard } from "./HreflangRepairCard";

afterEach(cleanup);

const result = {
  applied: [{ post_id: 7, url: "https://x/fr", additions: [{ hreflang: "en", href: "https://x/en" }], history_ids: [1] }],
  skipped: [{ url: "https://x/de", reason: "not_singular" }, { locale: "de", reason: "conflict" }],
};

describe("HreflangRepairCard", () => {
  it("lists applied pages and skipped items", () => {
    render(<HreflangRepairCard result={result} />);
    expect(screen.getByText(/https:\/\/x\/fr/)).toBeDefined();
    expect(screen.getByText(/not_singular/)).toBeDefined();
    expect(screen.getByText(/conflict/)).toBeDefined();
  });
  it("re-audit button calls onSendChat", () => {
    const onSendChat = vi.fn();
    render(<HreflangRepairCard result={result} onSendChat={onSendChat} />);
    fireEvent.click(screen.getByText(/Re-audit/i));
    expect(onSendChat).toHaveBeenCalledWith("Re-audit hreflang to confirm the fixes.");
  });
});
