<?php

namespace Macareux\AtlasAdaptor\Candidate;

use Concrete\Core\Entity\Express\Entry;

class ExpressEntryContentExtractor
{
    public function extractSearchableText(Entry $entry): string
    {
        $parts = [];
        $category = $entry->getEntity()->getAttributeKeyCategory();

        foreach ($category->getSearchableIndexedList() as $attributeKey) {
            $value = $entry->getAttributeValueObject($attributeKey);
            if ($value === null) {
                continue;
            }

            $raw = $value->getValue();
            if ($raw === null || $raw === '') {
                continue;
            }

            if (is_scalar($raw)) {
                $parts[] = strip_tags((string) $raw);
                continue;
            }

            if (is_object($raw) && method_exists($raw, '__toString')) {
                $parts[] = strip_tags((string) $raw);
            }
        }

        return trim(implode("\n\n", array_filter($parts, static function (string $part): bool {
            return trim($part) !== '';
        })));
    }
}
