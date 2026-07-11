<?php

namespace Macareux\AtlasAdaptor\Candidate;

use Concrete\Core\Attribute\Category\PageCategory;
use Concrete\Core\Page\PageList;
use Concrete\Core\Application\Application;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
use Doctrine\DBAL\Query\QueryBuilder;

class PageSearchApplier
{
    /** @var Application */
    protected $app;

    /** @var PageCategory */
    protected $pageAttributeCategory;

    public function __construct(Application $app, PageCategory $pageAttributeCategory)
    {
        $this->app = $app;
        $this->pageAttributeCategory = $pageAttributeCategory;
    }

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
    public function filterByExactPhrases(PageList $list, array $phrases): void
    {
        $phrases = $this->normalizePhrases($phrases);
        if ($phrases === []) {
            return;
        }

        $qb = $list->getQueryObject();
        $expr = $qb->expr();
        $expressions = [];

        foreach ($phrases as $phrase) {
            $expressions[] = $this->buildPhraseMatchExpression($qb, $expr, $phrase);
        }

        $qb->andWhere(call_user_func_array([$expr, 'orX'], $expressions));
    }

    /**
     * @param PageList $list
     * @param string[] $keywords
     * @param string $compositeExpression
     */
    public function filterByKeywords(PageList $list, array $keywords, string $compositeExpression = 'and'): void
    {
        $keywords = $this->normalizePhrases($keywords);
        if ($keywords === []) {
            return;
        }

        $qb = $list->getQueryObject();
        $expr = $qb->expr();
        $expressions = [];
        foreach ($keywords as $keyword) {
            $expressions[] = $this->buildPhraseMatchExpression($qb, $expr, $keyword);
        }

        if ($expressions === []) {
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

    protected function buildPhraseMatchExpression(QueryBuilder $qb, ExpressionBuilder $expr, string $phrase)
    {
        $parameter = $qb->createNamedParameter('%' . $phrase . '%');
        $subExpressions = [
            $expr->like('psi.cName', $parameter),
            $expr->like('psi.cDescription', $parameter),
            $expr->like('psi.content', $parameter),
        ];

        foreach ($this->pageAttributeCategory->getSearchableIndexedList() as $ak) {
            $cnt = $ak->getController();
            $column = 'ak_' . $ak->getAttributeKeyHandle();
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
