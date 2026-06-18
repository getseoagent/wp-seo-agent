// plugin-app/src/components/AltAuditCard.test.tsx
import { render, screen, cleanup, fireEvent } from "@testing-library/react";
import { describe, it, expect, afterEach, vi } from "vitest";
import { AltAuditCard } from "./AltAuditCard";

afterEach(cleanup);

const result = {
  count: 47,
  sample: [{ attachment_id: 12, filename: "hero.jpg", thumb_url: "" }],
  estimate: { images: 47, est_tokens: 58280, est_usd: 0.0658, est_minutes: 0.5, approximate: true },
  disclosure: { can: ["Generate alt for Media Library images with empty alt."], cannot: ["Inline images in content."] },
};

describe("AltAuditCard", () => {
  it("shows the image count and cost calculation", () => {
    render(<AltAuditCard result={result} />);
    expect(screen.getByText(/47/)).toBeDefined();
    expect(screen.getByText(/\$0\.0?6/)).toBeDefined();
  });

  it("renders the honest-disclosure cannot list", () => {
    render(<AltAuditCard result={result} />);
    expect(screen.getByText(/Inline images/i)).toBeDefined();
  });

  it("run button asks the agent to generate alt for the sample", () => {
    const onSendChat = vi.fn();
    render(<AltAuditCard result={result} onSendChat={onSendChat} />);
    fireEvent.click(screen.getByText(/Generate alt/i));
    expect(onSendChat).toHaveBeenCalled();
  });
});
