<?php

namespace App\Http\Requests\Canvases;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCanvasAccessSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'guest_access_mode' => ['required', 'string', 'in:disabled,link,invited'],
            // "Only me": private to the canvas owner (and workspace owners/admins).
            'private' => ['nullable', 'boolean'],
            'guest_commenting_enabled' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:6'],
            'feedback_deadline_at' => ['nullable', 'date'],
            'timezone_name' => ['nullable', 'string'],
            'timezone_identifier' => ['nullable', 'string'],
            'reminders_updated' => ['nullable', 'boolean'],
        ];
    }
}
