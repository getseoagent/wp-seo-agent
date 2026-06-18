import { describe, it, expect, afterEach } from 'vitest';
import { render, screen, cleanup } from '@testing-library/react';
import { HreflangAuditCard } from './HreflangAuditCard';

afterEach(cleanup);

const emptyResult = {
  ok: true,
  summary: {
    scanned_pages: 12,
    fetched_pages: 12,
    cached_hits: 12,
    cold_fetches: 0,
    fetch_cap_hit: false,
    issues_by_type: {
      invalid_locale: 0,
      missing_return_tag: 0,
      dead_alternate: 0,
      duplicate_hreflang: 0,
      missing_x_default: 0,
      hreflang_on_single_language: 0,
    },
    errors: [],
  },
  samples: [],
};

const mixedResult = {
  ok: true,
  summary: {
    scanned_pages: 80,
    fetched_pages: 30,
    cached_hits: 0,
    cold_fetches: 30,
    fetch_cap_hit: true,
    issues_by_type: {
      invalid_locale: 1,
      missing_return_tag: 4,
      dead_alternate: 2,
      duplicate_hreflang: 1,
      missing_x_default: 3,
      hreflang_on_single_language: 0,
    },
    errors: [],
  },
  samples: [
    {
      issue_type: 'missing_return_tag',
      page_url: 'https://example.com/en/p',
      locale: 'fr',
      alternate_url: 'https://example.com/fr/p',
      detail: 'alternate does not declare a return hreflang back to this page',
    },
  ],
  fetch_continuation: {
    remaining_unfetched: 55,
    next_offset_hint: 'call audit_hreflang again — the cache is warm now',
  },
};

describe('HreflangAuditCard', () => {
  it('shows empty-state copy when no issues', () => {
    render(<HreflangAuditCard result={emptyResult} />);
    expect(screen.getByText(/no hreflang issues found/i)).toBeDefined();
  });

  it('renders per-type counts', () => {
    render(<HreflangAuditCard result={mixedResult} />);
    expect(screen.getAllByText(/missing_return_tag/i).length).toBeGreaterThan(0);
    expect(screen.getAllByText('4').length).toBeGreaterThan(0);
    expect(screen.getByText(/missing_x_default/i)).toBeDefined();
  });

  it('renders sample detail text', () => {
    render(<HreflangAuditCard result={mixedResult} />);
    expect(
      screen.getByText(/alternate does not declare a return hreflang/i)
    ).toBeDefined();
  });

  it('renders fetch_continuation hint when the cap was hit', () => {
    render(<HreflangAuditCard result={mixedResult} />);
    expect(screen.getByText(/call audit_hreflang again/i)).toBeDefined();
  });

  it('renders an error card for a failed audit', () => {
    render(<HreflangAuditCard result={{ ok: false, error: 'audit_failed', message: 'boom' }} />);
    expect(screen.getByText(/boom/i)).toBeDefined();
  });
});
