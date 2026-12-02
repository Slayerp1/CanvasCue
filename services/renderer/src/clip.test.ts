import { describe, expect, it } from 'vitest';
import { commentScreenshotFrame } from './clip';

const viewport = { width: 1280, height: 800 };

describe('commentScreenshotFrame', () => {
  it('centres a point in the middle of a long page', () => {
    const frame = commentScreenshotFrame({ x: 640, y: 3000 }, viewport, { width: 1280, height: 9000 });
    expect(frame.scroll).toEqual({ x: 0, y: 2600 });
    expect(frame.marker).toEqual({ x: 640, y: 400 });
    expect(frame.clip).toEqual({ x: 0, y: 0, width: 1280, height: 800 });
  });

  it('centres a smaller clip on the point when one is asked for', () => {
    const frame = commentScreenshotFrame({ x: 640, y: 3000 }, viewport, { width: 1280, height: 9000 }, { width: 720, height: 480 });
    expect(frame.clip).toEqual({ x: 280, y: 160, width: 720, height: 480 });
  });

  it('keeps the clip inside the viewport near the top-left corner', () => {
    const frame = commentScreenshotFrame({ x: 20, y: 30 }, viewport, { width: 1280, height: 9000 }, { width: 720, height: 480 });
    expect(frame.scroll).toEqual({ x: 0, y: 0 });
    expect(frame.clip).toEqual({ x: 0, y: 0, width: 720, height: 480 });
  });

  it('clamps scrolling at the end of the page', () => {
    const frame = commentScreenshotFrame({ x: 1200, y: 1950 }, viewport, { width: 1280, height: 2000 }, { width: 720, height: 480 });
    expect(frame.scroll).toEqual({ x: 0, y: 1200 });
    expect(frame.marker).toEqual({ x: 1200, y: 750 });
    expect(frame.clip).toEqual({ x: 560, y: 320, width: 720, height: 480 });
  });

  it('never exceeds a small viewport', () => {
    const frame = commentScreenshotFrame({ x: 100, y: 100 }, { width: 375, height: 667 }, { width: 375, height: 3000 }, { width: 720, height: 480 });
    expect(frame.clip.width).toBe(375);
    expect(frame.clip.x).toBe(0);
  });
});
