import { beforeEach, describe, expect, it, vi } from 'vitest';
import { getNextJob, markJobFailed, markJobSuccess, uploadAsset } from './api';

describe('renderer API contract', () => {
    beforeEach(() => {
        vi.restoreAllMocks();
    });

    it('returns null when the queue is empty', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(null, { status: 204 })));

        await expect(getNextJob()).resolves.toBeNull();
    });

    it('decodes a queued job', async () => {
        const job = { job_id: 'job-1', workspace_id: 'ws-1', canvas_id: 'canvas-1', type: 'thumbnail', url: 'https://example.com', payload: {} };
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json(job)));

        await expect(getNextJob()).resolves.toEqual(job);
    });

    it('uploads an image and returns asset metadata', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(Response.json({ asset: { path: 'thumb.jpg' } })));

        await expect(uploadAsset('job-1', Buffer.from('image'))).resolves.toEqual({ path: 'thumb.jpg' });
        expect(fetch).toHaveBeenCalledWith(expect.stringContaining('/jobs/job-1/upload-asset'), expect.objectContaining({ method: 'POST' }));
    });

    it('acknowledges success and sanitized failure payloads', async () => {
        const fetchMock = vi.fn().mockResolvedValue(new Response(null, { status: 200 }));
        vi.stubGlobal('fetch', fetchMock);

        await markJobSuccess('job-1', { final_url: 'https://example.com/', title: 'Example' });
        await markJobFailed('job-1', { error_code: 'TARGET_BLOCKED', safe_message: 'Target blocked', retryable: false });

        expect(fetchMock).toHaveBeenCalledTimes(2);
        expect(fetchMock.mock.calls[1][1]).toMatchObject({ method: 'POST', body: expect.stringContaining('TARGET_BLOCKED') });
    });
});
