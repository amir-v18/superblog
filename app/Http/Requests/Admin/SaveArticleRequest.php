<?php

namespace App\Http\Requests\Admin;

use App\Models\Article;
use App\Models\Media;
use App\Models\Superblog;
use App\Support\CustomerUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class SaveArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $superblog = $this->route('superblog');
        $article = $this->route('article');

        if (! ($superblog instanceof Superblog) || ! $this->user()->can('manageArticles', $superblog)) {
            return false;
        }

        if ($article === null) {
            return $this->routeIs('admin.superblogs.articles.store');
        }

        return $article instanceof Article
            && (int) $article->superblog_id === (int) $superblog->getKey()
            && in_array($article->status, ['draft', 'published'], true);
    }

    /** "vaning18.se" and "www.vaning18.se" are accepted in the customer link fields and saved with https://. */
    protected function prepareForValidation(): void
    {
        $links = $this->input('links');
        if (! is_array($links)) {
            return;
        }

        foreach (['brand'] as $key) {
            if (is_array($links[$key] ?? null) && is_string($links[$key]['url'] ?? null)) {
                $links[$key]['url'] = CustomerUrl::withScheme($links[$key]['url']);
            }
        }

        $this->merge(['links' => $links]);
    }

    public function rules(): array
    {
        $superblog = $this->route('superblog');
        $article = $this->route('article');
        $requiresDocument = $article === null || $article->content_format->value === 'blocks_v1';
        $hasImage = $this->hasFile('image')
            || ($article instanceof Article && $article->image()->exists() && ! $this->boolean('remove_image'));
        $requiresAltText = $hasImage && ! $this->boolean('image_decorative');

        return [
            'title' => ['required', 'string', 'max:255'],
            'author_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:'.Article::META_TITLE_MAX],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:'.Article::META_DESCRIPTION_MAX],
            'document' => [
                $requiresDocument ? 'required' : 'sometimes',
                'string',
                'max:2097152',
            ],
            'content' => [
                $article === null || $article->content_format->value === 'blocks_v1'
                    ? 'prohibited'
                    : 'sometimes',
                'string',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && strlen($value) > 2_097_152) {
                        $fail('Article content may not exceed 2 MB.');
                    }
                },
            ],
            'image' => [
                'sometimes', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! $value instanceof UploadedFile) {
                        return;
                    }

                    $extensions = [
                        'image/jpeg' => ['jpg', 'jpeg'],
                        'image/png' => ['png'],
                        'image/webp' => ['webp'],
                    ];
                    $mime = $value->getMimeType();
                    $extension = strtolower($value->getClientOriginalExtension());

                    if (! in_array($extension, $extensions[$mime] ?? [], true)) {
                        $fail('Filändelsen måste stämma överens med bildens faktiska format.');
                    }
                },
            ],
            'image_alt_text' => [
                $requiresAltText ? 'required' : 'nullable',
                'string',
                'max:255',
            ],
            'image_decorative' => ['sometimes', 'boolean'],
            'image_ai_generated' => ['sometimes', 'boolean'],
            // The credit of a royalty-free photo from "Hitta fri bild".
            'image_source_name' => ['sometimes', 'nullable', 'string', Rule::in(Media::PHOTO_SOURCES)],
            'image_source_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'image_credit_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'image_credit_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url:http,https'],
            'remove_image' => ['sometimes', 'boolean'],
            // Customer links in the text are read from the article itself (ArticleController::customerLinksIn), so
            // only the brand link has fields.
            'links' => ['sometimes', 'array:brand'],
            'links.brand' => ['sometimes', 'array:url,anchor_text'],
            'links.brand.url' => ['nullable', 'required_with:links.brand.anchor_text', 'url:http,https', 'max:2048'],
            'links.brand.anchor_text' => ['nullable', 'required_with:links.brand.url', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Ange en rubrik för artikeln.',
            'title.string' => 'Artikeltiteln måste vara text.',
            'title.max' => 'Artikeltiteln får innehålla högst 255 tecken.',
            'author_name.string' => 'Författarnamnet måste vara text.',
            'author_name.max' => 'Författarnamnet får innehålla högst 255 tecken.',
            'slug.required' => 'Ange en URL-slug för artikeln.',
            'slug.string' => 'URL-sluggen måste vara text.',
            'slug.max' => 'URL-sluggen får innehålla högst 255 tecken.',
            'slug.regex' => 'Använd små bokstäver, siffror och bindestreck i URL-sluggen.',
            'slug.unique' => 'Den här sluggen används redan av en annan artikel i magasinet.',
            'document.required' => 'Skriv artikelns innehåll innan du sparar.',
            'document.string' => 'Artikelns innehåll har ett ogiltigt format.',
            'document.max' => 'Artikelns innehåll får vara högst 2 MB.',
            'content.prohibited' => 'Artikelinnehållet kunde inte sparas. Ladda om sidan och försök igen.',
            'content.string' => 'Artikelns innehåll har ett ogiltigt format.',
            'image.file' => 'Välj en giltig bildfil.',
            'image.image' => 'Den valda filen måste vara en bild.',
            'image.mimes' => 'Bilden måste vara i formatet JPEG, PNG eller WebP.',
            'image.max' => 'Bilden får vara högst 5 MB.',
            'image_alt_text.required' => 'Ange en beskrivande alternativtext eller markera bilden som dekorativ.',
            'image_alt_text.string' => 'Alternativtexten måste vara text.',
            'image_alt_text.max' => 'Alternativtexten får innehålla högst 255 tecken.',
            'image_decorative.boolean' => 'Valet för dekorativ bild är ogiltigt.',
            'remove_image.boolean' => 'Valet för att ta bort bilden är ogiltigt.',
            'links.array' => 'Länkuppgifterna har ett ogiltigt format.',
            'links.brand.array' => 'Varumärkeslänken har ett ogiltigt format.',
            'links.brand.url.required_with' => 'Ange webbadressen till varumärket.',
            'links.brand.url.url' => 'Ange en giltig webbadress som börjar med http eller https.',
            'links.brand.url.max' => 'Varumärkets webbadress får innehålla högst 2 048 tecken.',
            'links.brand.anchor_text.required_with' => 'Ange länktext för varumärket.',
            'links.brand.anchor_text.string' => 'Varumärkets länktext måste vara text.',
            'links.brand.anchor_text.max' => 'Varumärkets länktext får innehålla högst 255 tecken.',
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => 'artikeltitel',
            'author_name' => 'författarnamn',
            'meta_title' => 'metatitel',
            'meta_description' => 'metabeskrivning',
            'document' => 'artikelinnehåll',
            'content' => 'artikelinnehåll',
            'image' => 'artikelbild',
            'image_alt_text' => 'alternativtext',
            'image_decorative' => 'dekorativ bild',
            'remove_image' => 'ta bort bild',
        ];
    }
}
