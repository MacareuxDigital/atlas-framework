<?php

use Macareux\AtlasAdaptor\Candidate\PageSearchApplier;
use Concrete\Core\Page\PageList;
use Concrete\Core\Application\Application;
use Concrete\Core\Attribute\Category\PageCategory;
use Doctrine\DBAL\Query\QueryBuilder;
use Doctrine\DBAL\Query\Expression\ExpressionBuilder;
test('expandQueryKeywords joins and splits terms for or and and modes', function () {
    $ref = new ReflectionClass(PageSearchApplier::class);
    /** @var PageSearchApplier $applier */
    $applier = $ref->newInstanceWithoutConstructor();

    expect($applier->expandQueryKeywords(['approval', 'workflow'], 'or'))
        ->toBe(['approval', 'workflow']);
    expect($applier->expandQueryKeywords(['Advanced Workflow'], 'or'))
        ->toBe(['Advanced', 'Workflow']);
    expect($applier->expandQueryKeywords(['Advanced Workflow'], 'exact'))
        ->toBe(['Advanced Workflow']);
});

test('filterByKeywords accepts array of keywords', function () {
    if (!class_exists(PageList::class)) {
        test()->markTestSkipped('Concrete CMS is not available in this test environment.');
    }

    $ref = new ReflectionClass(PageSearchApplier::class);
    /** @var PageSearchApplier $applier */
    $applier = $ref->newInstanceWithoutConstructor();

    $qb = $this->createMock(QueryBuilder::class);
    $expr = $this->createMock(ExpressionBuilder::class);

    $list = new class($qb) {
        /** @var QueryBuilder */
        private $qb;

        public function __construct(QueryBuilder $qb)
        {
            $this->qb = $qb;
        }

        public function getQueryObject(): QueryBuilder
        {
            return $this->qb;
        }
    };

    $qb->method('expr')->willReturn($expr);

    $categoryProperty = $ref->getProperty('pageAttributeCategory');
    $categoryProperty->setAccessible(true);
    $categoryProperty->setValue($applier, new class {
        public function getSearchableIndexedList(): array
        {
            return [];
        }
    });

    $qb->expects($this->exactly(2))
       ->method('createNamedParameter')
       ->willReturn(':p1', ':p2');

    $expr->method('like')->willReturn('LIKE_EXPR');
    $expr->method('orX')->willReturn('OR_EXPR');
    $expr->method('andX')->willReturn('AND_EXPR');

    $qb->expects($this->once())->method('andWhere');

    $applier->filterByKeywords($list, ['keyword1', 'keyword2'], 'and');
});
