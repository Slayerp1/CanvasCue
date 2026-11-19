export interface Box {
  x: number;
  y: number;
  width: number;
  height: number;
}

/**
 * Where to scroll so a document point sits mid-viewport, and the screenshot clip (in viewport
 * coordinates) centred on it. The clip is kept inside the viewport and never exceeds it.
 */
export function commentScreenshotFrame(
  point: { x: number; y: number },
  viewport: { width: number; height: number },
  documentSize: { width: number; height: number },
  clipSize = { width: 720, height: 480 },
): { scroll: { x: number; y: number }; clip: Box; marker: { x: number; y: number } } {
  const maxScrollX = Math.max(0, documentSize.width - viewport.width);
  const maxScrollY = Math.max(0, documentSize.height - viewport.height);
  const scroll = {
    x: clamp(Math.round(point.x - viewport.width / 2), 0, maxScrollX),
    y: clamp(Math.round(point.y - viewport.height / 2), 0, maxScrollY),
  };
  const marker = { x: point.x - scroll.x, y: point.y - scroll.y };
  const width = Math.min(clipSize.width, viewport.width);
  const height = Math.min(clipSize.height, viewport.height);

  return {
    scroll,
    marker,
    clip: {
      x: clamp(Math.round(marker.x - width / 2), 0, viewport.width - width),
      y: clamp(Math.round(marker.y - height / 2), 0, viewport.height - height),
      width,
      height,
    },
  };
}

function clamp(value: number, min: number, max: number): number {
  return Math.min(Math.max(value, min), max);
}
