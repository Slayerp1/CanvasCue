import { describe, expect, it } from 'vitest';
import { desktopUserAgent, looksBlank } from './capture';

/** RGBA image of width×height filled with `background`, with `paint(x, y)` overriding pixels. */
function image(width: number, height: number, background: number, paint?: (x: number, y: number) => number | null): number[] {
  const pixels: number[] = [];
  for (let y = 0; y < height; y++) {
    for (let x = 0; x < width; x++) {
      const value = paint?.(x, y) ?? background;
      pixels.push(value, value, value, 255);
    }
  }
  return pixels;
}

describe('looksBlank', () => {
  it('flags a plain white page, even with a thin bar at the top', () => {
    expect(looksBlank(image(160, 100, 255))).toBe(true);
    expect(looksBlank(image(160, 100, 255, (_, y) => (y === 0 ? 20 : null)))).toBe(true);
  });

  it('flags a plain dark page too', () => {
    expect(looksBlank(image(160, 100, 12))).toBe(true);
  });

  it('accepts a sparse page with a headline and some text', () => {
    const page = image(160, 100, 255, (x, y) => (y >= 10 && y < 18 && x >= 10 && x < 110 ? 30 : y % 12 === 0 && x > 10 && x < 140 && y > 30 ? 60 : null));
    expect(looksBlank(page)).toBe(false);
  });

  it('accepts a busy photographic page', () => {
    expect(looksBlank(image(160, 100, 0, (x, y) => (x * 7 + y * 13) % 256))).toBe(false);
  });

  it('treats empty data as blank', () => {
    expect(looksBlank([])).toBe(true);
  });
});

describe('desktopUserAgent', () => {
  it('uses the browser major version and never says HeadlessChrome', () => {
    const agent = desktopUserAgent('131.0.6778.33');
    expect(agent).toContain('Chrome/131.0.0.0');
    expect(agent).not.toContain('Headless');
  });
});
