<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the REST intake payload (FR-1.3, §6.5):
 * { subject, message, requester: { name, email } }.
 */
final class StoreTicketRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The route is already guarded by auth:sanctum.
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'requester' => ['required', 'array'],
            'requester.name' => ['required', 'string', 'max:255'],
            'requester.email' => ['required', 'string', 'email', 'max:255'],
        ];
    }
}
