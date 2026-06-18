import { render, screen, cleanup } from "@testing-library/react";
import { describe, it, expect, afterEach } from "vitest";
import { RewriteCard } from "./RewriteCard";

afterEach(cleanup);

describe("RewriteCard banned_phrase reason", () => {
  it("renders a human-readable banned-phrase label with detail", () => {
    const result = {
      proposals: [],
      failures: [
        { post_id: 12, reason: "banned_phrase", detail: 'title:"miracle"' },
      ],
    };
    render(<RewriteCard result={result} />);
    expect(screen.getByText(/banned phrase/i)).toBeDefined();
    expect(screen.getByText(/miracle/)).toBeDefined();
  });
});
