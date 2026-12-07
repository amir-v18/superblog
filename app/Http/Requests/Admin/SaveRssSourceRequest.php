<?php

namespace App\Http\Requests\Admin;

use App\Models\RssSource;
use App\Models\Superblog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveRssSourceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $superblog = $this->route('superblog');
        $rssSource = $this->route('rssSource');
        $user = $this->user();

        return $superblog instanceof Superblog
            && $user !== null
            && $user->can('update', $superblog)
            && (! $rssSource instanceof RssSource
                || (int) $rssSource->superblog_id === (int) $superblog->getKey());
    }

    public function rules(): array
    {
        $superblog = $this->route('superblog');
        $rssSource = $this->route('rssSource');
        $uniqueUrl = Rule::unique('rss_sources', 'url')
            ->where(fn ($query) => $query->where('superblog_id', $superblog->getKey()));

        if ($rssSource instanceof RssSource) {
            $uniqueUrl->ignore($rssSource);
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'url' => [
                'bail',
                'required',
                'string',
                'url:http,https',
                $uniqueUrl,
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 65535) {
                        $fail('Flödets adress får vara högst 65 535 byte.');
                    }
                },
            ],
            'is_active' => ['required', 'boolean'],
            // Optional so the builder's on/off switch can post without it; new sources default to 5.
            'daily_limit' => ['sometimes', 'required', 'integer', 'min:1', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'daily_limit.required' => 'Ange en dagsgräns för automatisk hämtning.',
            'daily_limit.integer' => 'Dagsgränsen måste vara ett heltal.',
            'daily_limit.min' => 'Dagsgränsen måste vara minst 1.',
            'daily_limit.max' => 'Dagsgränsen får vara högst 500.',
        ];
    }
}
