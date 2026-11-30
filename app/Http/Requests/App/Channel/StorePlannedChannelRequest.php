<?php

declare(strict_types=1);

namespace App\Http\Requests\App\Channel;

use App\Enums\SocialAccount\Platform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePlannedChannelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageAccounts', $this->user()->currentWorkspace);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'platform' => ['required', 'string', Rule::enum(Platform::class)],
            'name' => ['required', 'string', 'max:100'],
            'username' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'platform' => __('channels.planned.fields.network'),
            'name' => __('channels.planned.fields.name'),
            'username' => __('channels.planned.fields.username'),
        ];
    }
}
