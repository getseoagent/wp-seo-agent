import { render, screen, cleanup } from "@testing-library/react";
import { describe, it, expect, afterEach } from "vitest";
import { ContentSpeedFixCard } from "./ContentSpeedFixCard";

afterEach(cleanup);

const result = {
  posts: [
    {
      post_id: 7,
      applied: [{ fix: "img_lazy", history_id: 1 }, { fix: "img_dim", history_id: 2 }],
      skipped: [{ fix: "img_picture_webp", reason: "no_webp_sibling", src: "https://x/a.jpg" }],
    },
    { post_id: 9, applied: [], skipped: [], error: "update_failed" },
  ],
  history_ids: [1, 2],
  job_id: "j1",
};

describe("ContentSpeedFixCard", () => {
  it("renders per-post applied/skipped counts and reasons", () => {
    render(<ContentSpeedFixCard result={result} />);
    expect(screen.getByText(/image fixes applied/i)).toBeTruthy();
    expect(screen.getByText("2", { selector: "strong" })).toBeTruthy();
    expect(screen.getByText(/no_webp_sibling/)).toBeTruthy();
    expect(screen.getByText(/update_failed/)).toBeTruthy();
  });

  it("renders job summary shape (site-wide) too", () => {
    render(<ContentSpeedFixCard result={{ job_id: "j2", status: "running", note: "site-wide image fixes started" }} />);
    expect(screen.getByText(/site-wide image fixes started/i)).toBeTruthy();
  });

  it("renders fallback on malformed result", () => {
    render(<ContentSpeedFixCard result={null} />);
    expect(screen.getByText(/no content-fix result/i)).toBeTruthy();
  });
});
