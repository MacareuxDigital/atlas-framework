<?php

namespace Macareux\AtlasAdaptor\Candidate;

use Concrete\Core\Express\EntryList;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use Doctrine\DBAL\Query\QueryBuilder;

class ExpressSearchApplier
{
    /**
     * @param string[] $searchTerms
     * @return string[]
     */
    public function expandQueryKeywords(array $searchTerms, string $match): array
    {
        $normalized = $this->normalizePhrases($searchTerms);
        if ($normalized === []) {
            return [];
        }

        if ($match === 'exact') {
            return $normalized;
        }

        $parts = preg_split('/\s+/u', implode(' ', $normalized), -1, PREG_SPLIT_NO_EMPTY);

        return is_array($parts) ? $parts : [];
    }

    /**
     * @param string[] $phrases
     */
    public function filterByExactPhrases(EntryList $list, array $phrases): void
    {
        $phrases = $this->normalizePhrases($phrases);
        if ($phrases === []) {
            return;
        }

        $qb = $list->getQueryObject();
        $expr = $qb->expr();
        $expressions = [];

        foreach ($phrases as $phrase) {
            $expressions[] = $this->buildPhraseMatchExpression($list, $qb, $expr, $phrase);
        }

        $qb->andWhere(call_user_func_array([$expr, 'orX'], $expressions));
    }

    /**
     * @param string[] $keywords
     */
    public function filterByKeywords(EntryList $list, array $keywords, string $compositeExpression = 'and'): void
    {
        $keywords = $this->normalizePhrases($keywords);
        if ($keywords === []) {
            return;
        }

        $qb = $list->getQueryObject();
        $expr = $qb->expr();
        $expressions = [];

        foreach ($keywords as $keyword) {
            $expressions[] = $this->buildPhraseMatchExpression($list, $qb, $expr, $keyword);
        }

        if ($expressions === []) {
            $qb->andWhere('1 = 0');

            return;
        }

        if (strtolower($compositeExpression) === 'or') {
            $qb->andWhere(call_user_func_array([$expr, 'orX'], $expressions));
        } else {
            $qb->andWhere(call_user_func_array([$expr, 'andX'], $expressions));
        }
    }

    /**
     * @param string[] $phrases
     * @return string[]
     */
    protected function normalizePhrases(array $phrases): array
    {
        $normalized = [];

        foreach ($phrases as $phrase) {
            if (!is_string($phrase)) {
                continue;
            }

            $phrase = trim($phrase);
            if ($phrase !== '') {
                $normalized[] = $phrase;
            }
        }

        return $normalized;
    }

    protected function buildPhraseMatchExpression(
        EntryList $list,
        QueryBuilder $qb,
        ExpressionBuilder $expr,
        string $phrase
    ) {
        $category = $list->getEntity()->getAttributeKeyCategory();
        $keys = $category->getSearchableIndexedList();
        if ($keys === []) {
            return $expr->eq('1', '0');
        }

        $parameter = $qb->createNamedParameter('%' . $phrase . '%');
        $subExpressions = [];

        foreach ($keys as $ak) {
            $cnt = $ak->getController();
            $column = 'ea.ak_' . $ak->getAttributeKeyHandle();
            $definition = $cnt->getSearchIndexFieldDefinition();
            if (is_array($definition) && !isset($definition['type'])) {
                foreach ($definition as $subColumn => $subColumnDefinition) {
                    $subExpressions[] = $expr->like($column . '_' . $subColumn, $parameter);
                }
            } else {
                $subExpressions[] = $expr->like($column, $parameter);
            }
        }

        return call_user_func_array([$expr, 'orX'], $subExpressions);
    }
}
