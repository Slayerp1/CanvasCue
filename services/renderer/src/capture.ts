/**
 * Helpers for page thumbnails: a realistic browser identity, and a check that a screenshot actually
 * shows something (sites that build the page with JavaScript or fade content in are often still
 * blank when the HTML has arrived).
 */

/**
 * A normal desktop Chrome user agent for the bundled Chromium version. Headless Chromium announces
 * itself as "HeadlessChrome", which many sites answer with an error page instead of the site.
 */
export function desktopUserAgent(browserVersion: string): string {
  const major = browserVersion.split('.')[0] || '130';
  return `Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/${major}.0.0.0 Safari/537.36`;
}

/**
 * True when a screenshot is (nearly) a single flat colour, e.g. a white page that hasn't rendered yet.
 * `pixels` is RGBA data of a downscaled screenshot. A page counts as blank when fewer than
 * `minDetailShare` of its pixels differ noticeably from the most common colour.
 */
export function looksBlank(pixels: ArrayLike<number>, minDetailShare = 0.015): boolean {
  const count = Math.floor(pixels.length / 4);
  if (count === 0) {
    return true;
  }

  const luminance: number[] = new Array(count);
  const histogram = new Map<number, number>();
  for (let i = 0; i < count; i++) {
    const r = pixels[i * 4];
    const g = pixels[i * 4 + 1];
    const b = pixels[i * 4 + 2];
    const value = Math.round(0.2126 * r + 0.7152 * g + 0.0722 * b);
    luminance[i] = value;
    const bucket = value >> 3;
    histogram.set(bucket, (histogram.get(bucket) ?? 0) + 1);
  }

  let dominantBucket = 0;
  let dominantCount = -1;
  for (const [bucket, total] of histogram) {
    if (total > dominantCount) {
      dominantBucket = bucket;
      dominantCount = total;
    }
  }
  const dominant = dominantBucket * 8 + 4;

  let detailed = 0;
  for (const value of luminance) {
    if (Math.abs(value - dominant) > 24) {
      detailed++;
    }
  }

  return detailed / count < minDetailShare;
}
