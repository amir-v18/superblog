<?php

namespace App\Exceptions;

use RuntimeException;

/** Image generation failed. The message is safe to show to staff; provider responses are never included. */
class ArticleImageException extends RuntimeException
{
    public static function unavailable(): self
    {
        return new self('AI-tjänsten nekade bildgenerering (API-nyckel, behörighet för bildmodellen eller kvot). Kontakta en admin.');
    }

    public static function notConfigured(): self
    {
        return new self('Bildgenerering är inte konfigurerad: API-nyckeln saknas i serverns inställningar.');
    }

    public static function modelMissing(string $setting): self
    {
        return new self("Bildmodellen finns inte hos AI-tjänsten. En admin behöver ändra {$setting} i serverns inställningar.");
    }

    public static function failed(): self
    {
        return new self('Bilden kunde inte genereras. Försök igen om en stund.');
    }

    public static function declined(): self
    {
        return new self('AI-tjänsten avböjde att skapa en bild för den här artikeln.');
    }
}
