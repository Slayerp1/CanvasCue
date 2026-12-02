export type CanvasType = 'website' | 'image' | 'pdf' | 'email' | 'site';

/** Short source label for a canvas card: the website's host, or the file kind for image/PDF canvases. */
export function canvasDomain(canvas: { normalizedUrl?: string | null; canvasType?: string | null }): string {
    if (canvas.canvasType === 'image') return 'Image';
    if (canvas.canvasType === 'pdf') return 'PDF';
    if (canvas.canvasType === 'email') return 'Email';
    if (canvas.canvasType === 'site') return 'Uploaded site';
    try {
        return new URL(canvas.normalizedUrl ?? '').hostname;
    } catch {
        return canvas.normalizedUrl ?? '';
    }
}

export function isAssetCanvasType(type: string | null | undefined): type is 'image' | 'pdf' | 'email' {
    return type === 'image' || type === 'pdf' || type === 'email';
}
