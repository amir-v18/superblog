<?php

namespace App\Exceptions;

use Illuminate\Http\Client\Response;

/**
 * The AI provider refuses every request until an admin acts: the key is missing or rejected, or the account's
 * quota/rate limit is reached. Recorded as one service-wide warning instead of one per article.
 */
class ArticleRewriteServiceUnavailableException extends ArticleRewriteException
{
    public function __construct(string $message, public readonly string $warningMessage)
    {
        parent::__construct($message);
    }

    public static function notConfigured(): self
    {
        return new self('AI rewriting is not configured.', 'AI-omskrivning är inte konfigurerad: API-nyckeln saknas i serverns inställningar.');
    }

    public static function fromResponse(Response $response): ?self
    {
        $invalidKey = $response->status() === 400 && str_contains($response->body(), 'API_KEY_INVALID');

        return match (true) {
            $response->status() === 429 => new self(
                'The AI provider quota or rate limit was reached.',
                'AI-tjänsten tar inte emot fler anrop: kvoten eller anropsgränsen är nådd. Kontrollera kontot hos AI-leverantören.',
            ),
            in_array($response->status(), [401, 403], true) || $invalidKey => new self(
                'The AI provider rejected the API key.',
                'AI-tjänsten avvisade API-nyckeln. Kontrollera nyckeln i serverns inställningar.',
            ),
            default => null,
        };
    }
}
