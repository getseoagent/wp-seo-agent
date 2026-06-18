// plugin-app/src/components/SpeedApplyCard.test.tsx
import { render, screen, cleanup, fireEvent } from "@testing-library/react";
import { describe, it, expect, afterEach, vi } from "vitest";
import { SpeedApplyCard } from "./SpeedApplyCard";

afterEach(cleanup);

const result = {
  applied: [
    { scope: "global", id: "head_preconnect", path: "global/preconnect", history_id: 1 },
    { scope: "single", id: "head_preload_lcp", path: "single/preload", history_id: 2 },
  ],
  history_ids: [1, 2],
  skipped: [{ id: "img_dim", reason: "not in v1 (content-rewrite fixes deferred)" }],
};

describe("SpeedApplyCard", () => {
  it("lists applied directives and skipped fixes", () => {
    render(<SpeedApplyCard result={result} />);
    expect(screen.getByText(/head_preconnect/)).toBeDefined();
    expect(screen.getByText(/img_dim/)).toBeDefined();
  });
  it("re-audit button calls onSendChat", () => {
    const onSendChat = vi.fn();
    render(<SpeedApplyCard result={result} onSendChat={onSendChat} />);
    fireEvent.click(screen.getByText(/Re-audit/i));
    expect(onSendChat).toHaveBeenCalled();
  });
});
