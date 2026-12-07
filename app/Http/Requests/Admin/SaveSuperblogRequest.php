<?php

namespace App\Http\Requests\Admin;

use App\Models\Superblog;
use App\Models\Template;
use App\Support\PublicSite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaveSuperblogRequest extends FormRequest
{
    public function authorize(): bool
    {
        $superblog = $this->route('superblog');

        return $superblog instanceof Superblog
            ? $this->user()->can('update', $superblog)
            : $this->user()->can('create', Superblog::class);
    }

    protected function prepareForValidation(): void
    {
        $domain = $this->input('domain');

        $this->merge([
            'domain' => is_string($domain) ? strtolower(rtrim(trim($domain), '.')) : $domain,
        ]);
    }

    public function rules(): array
    {
        $superblog = $this->route('superblog');

        return [
            // Staff never see the slug; it is made from the name (superblogAttributes()). Its unique index is what keeps
            // names unique, so "Teknikbyn" and "teknikbyn!" count as the same name.
            'name' => ['required', 'string', 'max:255', function ($attribute, $value, $fail) use ($superblog) {
                $slug = is_string($value) ? Str::slug($value) : '';

                if ($slug === '') {
                    $fail('Namnet måste innehålla minst en bokstav eller siffra.');
                } elseif (Superblog::query()->where('slug', $slug)->when($superblog instanceof Superblog, fn ($query) => $query->whereKeyNot($superblog->getKey()))->exists()) {
                    $fail('Det finns redan ett magasin med det namnet.');
                }
            }],
            'domain' => ['nullable', 'string', 'max:253', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z](?:[a-z0-9-]{0,61}[a-z0-9])?$/', Rule::unique('superblogs')->ignore($superblog),
                // The central host serves the admin, so it (or its www twin) can never be a magazine's public site.
                function ($attribute, $value, $fail) {
                    if (is_string($value) && PublicSite::isCentralHost($value)) {
                        $fail('Den adressen används av Pressverkets admin och kan inte vara ett magasins webbadress.');
                    }
                }],
            'description' => ['bail', 'nullable', 'string', function ($attribute, $value, $fail) {
                // MySQL TEXT is limited by bytes, not the number of Unicode characters.
                if (strlen($value) > 65535) {
                    $fail('Beskrivningen är för lång.');
                }
            }],
            'template_id' => [
                'bail',
                $superblog instanceof Superblog ? 'sometimes' : 'required',
                'integer',
                function ($attribute, $value, $fail) use ($superblog) {
                    if ($superblog instanceof Superblog) {
                        if ((int) $superblog->template_id !== (int) $value) {
                            $fail('Mallen kan inte bytas efter att magasinet har skapats.');
                        }

                        return;
                    }

                    $template = Template::find($value);

                    if (! $template || ! $template->is_active) {
                        $fail('Välj en aktiv mall.');
                    }
                },
            ],
        ];
    }

    /** The validated fields plus the internal slug, which always follows the name. */
    public function superblogAttributes(): array
    {
        return [...$this->validated(), 'slug' => Str::slug($this->validated('name'))];
    }

    public function messages(): array
    {
        return [
            'domain.regex' => 'Ange en giltig webbadress utan https://, till exempel exempel.se.',
            'domain.unique' => 'Webbadressen används redan av ett annat magasin.',
        ];
    }
}
