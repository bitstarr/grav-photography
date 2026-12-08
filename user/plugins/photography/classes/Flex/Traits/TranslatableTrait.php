<?php

declare(strict_types=1);

namespace Grav\Plugin\Photography\Flex\Traits;

use Grav\Common\Grav;

/**
 * Localized field values for flex objects.
 *
 * Translations are stored keyed by language code: `translations.<lang>.<field>`.
 * The untranslated field holds the default-language value and is the fallback.
 */
trait TranslatableTrait
{
    /**
     * Value of a translatable field in the active (or given) language.
     * Falls back to the untranslated field when the translation is empty.
     */
    public function getTranslated(string $field, ?string $lang = null): mixed
    {
        $lang ??= Grav::instance()['language']->getLanguage() ?: null;
        if ($lang) {
            $value = $this->getNestedProperty("translations.{$lang}.{$field}");
            if (is_string($value) ? trim($value) !== '' : !empty($value)) {
                return $value;
            }
        }

        return $this->getProperty($field);
    }
}
