import { config } from './config';

export interface RenderJob {
  job_id: string;
  workspace_id: string;
  canvas_id: string;
  type: string;
  url: string;
  payload: Record<string, any>;
}

const headers = {
  'Content-Type': 'application/json',
  'Accept': 'application/json',
  'X-Renderer-Token': config.RENDERER_API_TOKEN,
};

export async function getNextJob(): Promise<RenderJob | null> {
  const res = await fetch(`${config.LARAVEL_API_URL}/jobs/next`, { headers });
  if (res.status === 204) return null;
  if (!res.ok) throw new Error(`Failed to fetch next job: ${res.statusText}`);
  return res.json();
}

export async function uploadAsset(jobId: string, screenshotBuffer: Buffer): Promise<any> {
  const formData = new FormData();
  formData.append('file', new Blob([new Uint8Array(screenshotBuffer)], { type: 'image/jpeg' }), 'screenshot.jpg');

  const uploadHeaders = {
    'Accept': 'application/json',
    'X-Renderer-Token': config.RENDERER_API_TOKEN,
  };

  const res = await fetch(`${config.LARAVEL_API_URL}/jobs/${jobId}/upload-asset`, {
    method: 'POST',
    headers: uploadHeaders,
    body: formData,
  });

  if (!res.ok) throw new Error(`Failed to upload asset: ${res.statusText}`);
  
  const data = await res.json();
  return data.asset;
}

export async function markJobSuccess(jobId: string, result: {
  final_url: string;
  title?: string;
  timing_ms?: number;
  asset?: any;
}) {
  const res = await fetch(`${config.LARAVEL_API_URL}/jobs/${jobId}/success`, {
    method: 'POST',
    headers,
    body: JSON.stringify(result),
  });
  if (!res.ok) throw new Error(`Failed to mark job as success: ${res.statusText}`);
}

export async function markJobFailed(jobId: string, error: {
  error_code: string;
  safe_message: string;
  retryable: boolean;
}) {
  const res = await fetch(`${config.LARAVEL_API_URL}/jobs/${jobId}/fail`, {
    method: 'POST',
    headers,
    body: JSON.stringify(error),
  });
  if (!res.ok) throw new Error(`Failed to mark job as failed: ${res.statusText}`);
}
