import { render, screen, cleanup } from "@testing-library/react";
import { describe, it, expect, afterEach } from "vitest";
import { GscAttributionCard } from "./GscAttributionCard";

afterEach(cleanup);

const one = { post_id: 5, url: "https://x.com/p", rewrite_date: "2026-04-01",
  before: { pos: 11, ctr: 0.05, clicks: 4, impr: 80 },
  after: { pos: 7, ctr: 0.09, clicks: 12, impr: 130 },
  delta: { pos: -4, ctr: 0.04, clicks: 8, impr: 50 }, maturity: "mature" };

describe("GscAttributionCard", () => {
  it("renders not_connected prompt", () => {
    render(<GscAttributionCard result={{ state: "not_connected" }} />);
    expect(screen.getByText(/connect/i)).toBeDefined();
  });

  it("renders before→after for a single post with a maturity badge", () => {
    render(<GscAttributionCard result={one} />);
    expect(screen.getByText(/x\.com\/p/)).toBeDefined();
    expect(screen.getByText(/mature/i)).toBeDefined();
    expect(screen.getByText(/11/)).toBeDefined();
    expect(screen.getByText(/7/)).toBeDefined();
  });

  it("renders a list for recent results", () => {
    render(<GscAttributionCard result={{ results: [one, { ...one, post_id: 6, maturity: "too_early" }] }} />);
    expect(screen.getByText(/too early/i)).toBeDefined();
  });

  it("renders no_search_data honestly", () => {
    render(<GscAttributionCard result={{ ...one, maturity: "no_search_data" }} />);
    expect(screen.getByText(/no search (traffic|data)/i)).toBeDefined();
  });
});
