<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class WhereInLargeTest extends TestCase
{
    public function testMacroIsRegistered()
    {
        $this->assertTrue(Builder::hasGlobalMacro('whereInLarge'));
    }

    public function testSmallSetFallsBackToWhereIn()
    {
        $query = WhereInLargeModel::query()->whereInLarge('id', [1, 2, 3]);

        $sql = $query->toSql();

        // Under the threshold: a plain IN clause, no derived-table join.
        $this->assertStringContainsString('in (?, ?, ?)', $sql);
        $this->assertStringNotContainsString('json_table', $sql);
        $this->assertEquals([1, 2, 3], $query->getBindings());
    }

    public function testSmallSetDedupesAndDropsNulls()
    {
        $query = WhereInLargeModel::query()->whereInLarge('id', [1, 1, null, 2]);

        $this->assertEquals([1, 2], array_values($query->getBindings()));
    }

    public function testThresholdIsConfigurable()
    {
        $query = WhereInLargeModel::query()->whereInLarge('id', [1, 2], 1);

        $sql = $query->toSql();

        $this->assertStringContainsString('json_table(?', $sql);
        $this->assertStringNotContainsString(' in (', $sql);
        $this->assertEquals(['[1,2]'], $query->getBindings());
    }

    public function testBuildingQueryRunsNoStatements()
    {
        // The old implementation created (and never dropped) a temporary
        // table while building the query. Building must not touch the DB.
        DB::enableQueryLog();

        WhereInLargeModel::query()->whereInLarge('id', range(1, 50), 10)->toSql();

        $this->assertSame([], DB::getQueryLog());
        $this->assertSame([], array_filter(
            $this->tables(),
            fn ($table) => str_contains($table, 'grafite_temp_ids_')
        ));
    }

    public function testColumnIsQualifiedAndBaseColumnsSelected()
    {
        $sql = WhereInLargeModel::query()->whereInLarge('id', [1, 2], 1)->toSql();

        $this->assertStringContainsString('select "documents".* from "documents"', $sql);
        $this->assertStringContainsString(
            'as "grafite_in_ids_0" on "documents"."id" = "grafite_in_ids_0"."grafite_id"',
            $sql
        );
    }

    public function testQualifiedColumnIsLeftAlone()
    {
        $sql = WhereInLargeModel::query()->whereInLarge('documents.user_id', [1, 2], 1)->toSql();

        $this->assertStringContainsString('on "documents"."user_id" = "grafite_in_ids_0"."grafite_id"', $sql);
    }

    public function testExistingSelectIsKept()
    {
        $sql = WhereInLargeModel::query()->select('documents.id')->whereInLarge('id', [1, 2], 1)->toSql();

        $this->assertStringStartsWith('select "documents"."id" from', $sql);
    }

    public function testRepeatedCallsUseDistinctAliasesAndOrderedBindings()
    {
        $query = WhereInLargeModel::query()
            ->whereInLarge('id', [1, 2], 1)
            ->whereInLarge('user_id', [3, 4], 1);

        $sql = $query->toSql();

        $this->assertStringContainsString('"grafite_in_ids_0"', $sql);
        $this->assertStringContainsString('"grafite_in_ids_1"', $sql);
        $this->assertEquals(['[1,2]', '[3,4]'], $query->getBindings());
    }

    public function testJoinBindingPrecedesWhereBindings()
    {
        $query = WhereInLargeModel::query()
            ->where('name', 'foo')
            ->whereInLarge('id', [1, 2], 1);

        $this->assertEquals(['[1,2]', 'foo'], $query->getBindings());
    }

    public function testNumericStringIdsAreNormalised()
    {
        $query = WhereInLargeModel::query()->whereInLarge('id', ['1', 2, '2', '3'], 1);

        $this->assertEquals(['[1,2,3]'], $query->getBindings());
    }

    public function testNonIntegerIdsAreRejected()
    {
        $this->expectException(InvalidArgumentException::class);

        WhereInLargeModel::query()->whereInLarge('id', [1, 'abc'], 1);
    }

    public function testTablePrefixIsAppliedConsistently()
    {
        DB::connection()->setTablePrefix('gr_');

        $sql = WhereInLargeModel::query()->whereInLarge('id', [1, 2], 1)->toSql();

        $this->assertStringContainsString(
            'as "gr_grafite_in_ids_0" on "gr_documents"."id" = "gr_grafite_in_ids_0"."grafite_id"',
            $sql
        );
    }

    protected function tables(): array
    {
        return array_column(
            DB::select("select name from sqlite_temp_master where type = 'table'"),
            'name'
        );
    }
}

class WhereInLargeModel extends Model
{
    protected $table = 'documents';
    protected $guarded = [];
}
