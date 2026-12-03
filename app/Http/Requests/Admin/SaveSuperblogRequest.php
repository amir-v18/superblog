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
        $slug = $this->input('slug');
        $name = $this->input('name');
        $domain = $this->input('domain');
        $routeSuperblog = $this->route('superblog');
        $isCreating = ! ($routeSuperblog instanceof Superblog);

        if ($slug === null && $isCreating && is_string($name)) {
            $slug = Str::slug($name);
        } elseif (is_string($slug)) {
            $slug = Str::slug($slug);
        }

        $this->merge([
            'slug' => $slug,
            'domain' => is_string($domain) ? strtolower(rtrim(trim($domain), '.')) : $domain,
        ]);
    }

    public function rules(): array
    {
        $superblog = $this->route('superblog');

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('superblogs')->ignore($superblog)],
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

    public function messages(): array
    {
        return [
            'slug.unique' => 'Ett magasin med samma namn eller slug finns redan.',
            'slug.regex' => 'Använd små bokstäver, siffror och bindestreck i sluggen.',
            'domain.regex' => 'Ange en giltig webbadress utan https://, till exempel exempel.se.',
            'domain.unique' => 'Webbadressen används redan av ett annat magasin.',
        ];
    }
}
