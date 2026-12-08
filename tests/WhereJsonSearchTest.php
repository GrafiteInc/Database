<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class WhereJsonSearchTest extends TestCase
{
    public function testMacroIsRegistered()
    {
        $this->assertTrue(Builder::hasGlobalMacro('whereJsonSearch'));
    }

    public function testTermIsBoundAndColumnIsWrapped()
    {
        $query = WhereJsonSearchModel::query()->whereJsonSearch('data', 'apple');

        $this->assertSame(
            'select * from "documents" where json_search("data", \'all\', ?) is not null',
            $query->toSql()
        );
        $this->assertSame(['apple'], $query->getBindings());
    }

    public function testHostileTermsOnlyEverAppearAsBindings()
    {
        $baseline = WhereJsonSearchModel::query()->whereJsonSearch('data', 'apple')->toSql();

        $terms = [
            "x') OR 1=1 -- ",
            "'; DROP TABLE documents; --",
            'a"b',
            '/* c */',
            "\\' OR ''='",
            '%_',
        ];

        foreach ($terms as $term) {
            $query = WhereJsonSearchModel::query()->whereJsonSearch('data', $term);

            $this->assertSame($baseline, $query->toSql(), "SQL changed for term [{$term}]");
            $this->assertSame([$term], $query->getBindings());
        }
    }

    public function testQualifiedColumnIsWrapped()
    {
        $sql = WhereJsonSearchModel::query()->whereJsonSearch('documents.data', 'apple')->toSql();

        $this->assertStringContainsString('json_search("documents"."data", \'all\', ?) is not null', $sql);
    }

    public function testInvalidAttributesAreRejected()
    {
        $attributes = [
            "data') OR 1=1 -- ",
            'data"',
            'data as x',
            'data->tags',
            'a.b.c',
            '',
        ];

        foreach ($attributes as $attribute) {
            try {
                WhereJsonSearchModel::query()->whereJsonSearch($attribute, 'apple');
                $this->fail("Attribute [{$attribute}] should have been rejected.");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('whereJsonSearch expects a column name', $e->getMessage());
            }
        }
    }

    public function testChainsWithOtherWheres()
    {
        $query = WhereJsonSearchModel::query()->where('id', 1)->whereJsonSearch('data', 'apple');

        $this->assertStringContainsString(
            'where "id" = ? and json_search("data", \'all\', ?) is not null',
            $query->toSql()
        );
        $this->assertSame([1, 'apple'], $query->getBindings());
    }
}

class WhereJsonSearchModel extends Model
{
    protected $table = 'documents';
}
