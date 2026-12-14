<?php

namespace Jovian\Fonts\FreeType\Tests\Fixtures;

/**
 * The application's log for a test: it keeps each warning, so a test can tell what was logged.
 */
class RecordingLog
{
    /** @var array<int, string> */
    public array $warnings = [];

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->warnings[] = $message;
    }

    /**
     * Whether a warning was logged with a message that contains $text.
     */
    public function logged(string $text): bool
    {
        $results = false;

        foreach ($this->warnings as $warning) {
            if (str_contains($warning, $text)) {
                $results = true;
                break;
            }
        }

        return $results;
    }
}
