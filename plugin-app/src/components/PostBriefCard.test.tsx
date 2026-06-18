import { render, screen, cleanup } from "@testing-library/react";
import { describe, it, expect, afterEach } from "vitest";
import { PostBriefCard } from "./PostBriefCard";

afterEach(cleanup);

describe("PostBriefCard", () => {
  it("renders saved brief", () => {
    render(<PostBriefCard result={{ post_id: 7, instructions: "emphasize lab testing", saved: true }} />);
    expect(screen.getByText(/#7/)).toBeTruthy();
    expect(screen.getByText(/emphasize lab testing/)).toBeTruthy();
  });

  it("renders cleared state", () => {
    render(<PostBriefCard result={{ post_id: 9, cleared: true }} />);
    expect(screen.getByText(/cleared/i)).toBeTruthy();
  });

  it("renders error state", () => {
    render(<PostBriefCard result={{ error: "brief too long (max 1500 characters)" }} />);
    expect(screen.getByText(/too long/i)).toBeTruthy();
  });

  it("renders fallback on malformed result", () => {
    render(<PostBriefCard result={null} />);
    expect(screen.getByText(/no brief result/i)).toBeTruthy();
  });
});
