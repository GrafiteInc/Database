<?php

use Grafite\Database\SearchMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class WhereLikeTest extends TestCase
{
    public function testMacroIsRegistered()
    {
        $this->assertTrue(Builder::hasGlobalMacro('whereLike'));
    }

    public function testDefaultModeIsContains()
    {
        $query = WhereLikePost::query()->whereLike('title', 'apple');

        $this->assertStringContainsString(
            'where ("title" like ? escape \'!\')',
            $query->toSql()
        );
        $this->assertEquals(['%apple%'], $query->getBindings());
    }

    public function testPrefixModeHasNoLeadingWildcard()
    {
        foreach (['prefix', 'PREFIX', SearchMode::Prefix] as $mode) {
            $query = WhereLikePost::query()->whereLike(['title', 'body'], 'apple', $mode);

            $this->assertStringContainsString(
                'where ("title" like ? escape \'!\' or "body" like ? escape \'!\')',
                $query->toSql()
            );
            $this->assertEquals(['apple%', 'apple%'], $query->getBindings());
        }
    }

    public function testWildcardsInTheTermAreEscaped()
    {
        $this->assertEquals(['50!%!_a!!%'], WhereLikePost::query()->whereLike('title', '50%_a!', 'prefix')->getBindings());
        $this->assertEquals(['%50!%!_a!!%'], WhereLikePost::query()->whereLike('title', '50%_a!')->getBindings());
    }

    public function testUnknownModeIsRejected()
    {
        $this->expectException(InvalidArgumentException::class);

        WhereLikePost::query()->whereLike('title', 'apple', 'fuzzy');
    }

    public function testAttributesOfOneRelationShareOneExists()
    {
        $sql = WhereLikePost::query()
            ->whereLike(['title', 'author.name', 'author.email'], 'apple', 'prefix')
            ->toSql();

        $this->assertSame(1, substr_count($sql, 'exists ('));
        $this->assertStringContainsString(
            '("name" like ? escape \'!\' or "email" like ? escape \'!\')',
            $sql
        );
    }

    public function testSearchIsGroupedSoOtherConstraintsStayAnded()
    {
        $query = WhereLikePost::query()
            ->where('published', 1)
            ->whereLike(['title', 'author.name'], 'apple');

        $this->assertMatchesRegularExpression(
            '/where "published" = \? and \("title" like \? escape \'!\' or exists \(.*\)\)$/',
            $query->toSql()
        );
        $this->assertEquals([1, '%apple%', '%apple%'], $query->getBindings());
    }

    public function testFullTextModeUsesMatchAgainst()
    {
        $query = WhereLikeMySqlPost::query()->whereLike(['title', 'body'], 'apple', SearchMode::FullText);

        $this->assertStringContainsString(
            'where (match (`title`, `body`) against (? in natural language mode))',
            $query->toSql()
        );
        $this->assertEquals(['apple'], $query->getBindings());
    }

    public function testFullTextOptionsArePassedThrough()
    {
        $sql = WhereLikeMySqlPost::query()
            ->whereLike('title', '+apple -pie', 'fulltext', ['mode' => 'boolean'])
            ->toSql();

        $this->assertStringContainsString('against (? in boolean mode)', $sql);
    }

    public function testFullTextOnRelationMatchesInsideExists()
    {
        $sql = WhereLikeMySqlPost::query()
            ->whereLike(['title', 'author.name', 'author.email'], 'apple', 'fulltext')
            ->toSql();

        $this->assertSame(1, substr_count($sql, 'exists ('));
        $this->assertMatchesRegularExpression(
            '/exists \(.*match \(`name`, `email`\) against/',
            $sql
        );
    }

    public function testMatchesAgainstRealRows()
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->string('title');
        });

        foreach (['apple', 'pineapple', '50% off', '5000 off'] as $title) {
            WhereLikePost::create(['title' => $title]);
        }

        $titles = fn ($term, $mode = 'contains') => WhereLikePost::query()
            ->whereLike('title', $term, $mode)
            ->orderBy('id')
            ->pluck('title')
            ->all();

        $this->assertEquals(['apple', 'pineapple'], $titles('apple'));
        $this->assertEquals(['apple'], $titles('apple', 'prefix'));
        $this->assertEquals(['50% off'], $titles('%'));
        $this->assertEquals(['50% off'], $titles('50%', 'prefix'));
        $this->assertEquals([], $titles('_pple', 'prefix'));
    }
}

class WhereLikePost extends Model
{
    protected $table = 'posts';
    protected $guarded = [];
    public $timestamps = false;

    public function author()
    {
        return $this->belongsTo(WhereLikeAuthor::class, 'author_id');
    }
}

class WhereLikeAuthor extends Model
{
    protected $table = 'authors';
    protected $guarded = [];
}

class WhereLikeMySqlPost extends WhereLikePost
{
    protected $connection = 'mysql';

    public function author()
    {
        return $this->belongsTo(WhereLikeMySqlAuthor::class, 'author_id');
    }
}

class WhereLikeMySqlAuthor extends WhereLikeAuthor
{
    protected $connection = 'mysql';
}
