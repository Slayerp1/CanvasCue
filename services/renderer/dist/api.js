"use strict";
Object.defineProperty(exports, "__esModule", { value: true });
exports.getNextJob = getNextJob;
exports.uploadAsset = uploadAsset;
exports.markJobSuccess = markJobSuccess;
exports.markJobFailed = markJobFailed;
const config_1 = require("./config");
const headers = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    'X-Renderer-Token': config_1.config.RENDERER_API_TOKEN,
};
async function getNextJob() {
    const res = await fetch(`${config_1.config.LARAVEL_API_URL}/jobs/next`, { headers });
    if (res.status === 204)
        return null;
    if (!res.ok)
        throw new Error(`Failed to fetch next job: ${res.statusText}`);
    return res.json();
}
async function uploadAsset(jobId, screenshotBuffer) {
    const formData = new FormData();
    formData.append('file', new Blob([new Uint8Array(screenshotBuffer)], { type: 'image/jpeg' }), 'screenshot.jpg');
    const uploadHeaders = {
        'Accept': 'application/json',
        'X-Renderer-Token': config_1.config.RENDERER_API_TOKEN,
    };
    const res = await fetch(`${config_1.config.LARAVEL_API_URL}/jobs/${jobId}/upload-asset`, {
        method: 'POST',
        headers: uploadHeaders,
        body: formData,
    });
    if (!res.ok)
        throw new Error(`Failed to upload asset: ${res.statusText}`);
    const data = await res.json();
    return data.asset;
}
async function markJobSuccess(jobId, result) {
    const res = await fetch(`${config_1.config.LARAVEL_API_URL}/jobs/${jobId}/success`, {
        method: 'POST',
        headers,
        body: JSON.stringify(result),
    });
    if (!res.ok)
        throw new Error(`Failed to mark job as success: ${res.statusText}`);
}
async function markJobFailed(jobId, error) {
    const res = await fetch(`${config_1.config.LARAVEL_API_URL}/jobs/${jobId}/fail`, {
        method: 'POST',
        headers,
        body: JSON.stringify(error),
    });
    if (!res.ok)
        throw new Error(`Failed to mark job as failed: ${res.statusText}`);
}
