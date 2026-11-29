<?php

namespace Tests\Feature;

use App\Models\Collection;
use Tests\Feature\Mcp\McpTestCase;

/**
 * update_collection re-posts the saved values through the admin controller,
 * which reads an absent meta_sync as false. Every edit from Claude switched
 * the collection's Meta sync off, and the job then deleted its product set.
 */
class Fix2026Nov29CollectionMetaSyncTest extends McpTestCase
{
    public function test_renaming_a_collection_keeps_meta_sync_on(): void
    {
        $c = Collection::create(['name' => 'Gifts', 'slug' => 'gifts', 'type' => 'smart', 'match' => 'all', 'sort' => 'new', 'is_active' => true, 'meta_sync' => true, 'rules' => []]);

        $res = $this->ok('update_collection', ['collection' => $c->id, 'name' => 'Gift ideas']);

        $c->refresh();
        $this->assertSame('Gift ideas', $c->name);
        $this->assertTrue($c->meta_sync, 'an edit that does not mention meta_sync keeps it');
        $this->assertTrue($res['collection']['meta_sync']);
    }

    public function test_meta_sync_can_be_switched_off_and_kept_off(): void
    {
        $c = Collection::create(['name' => 'Gifts', 'slug' => 'gifts', 'type' => 'smart', 'match' => 'all', 'sort' => 'new', 'is_active' => true, 'meta_sync' => true, 'rules' => []]);

        $this->ok('update_collection', ['collection' => 'gifts', 'meta_sync' => false]);
        $this->assertFalse($c->fresh()->meta_sync);

        $this->ok('update_collection', ['collection' => 'gifts', 'description' => 'Small things']);
        $this->assertFalse($c->fresh()->meta_sync, 'an off switch survives later edits too');
    }

    public function test_create_collection_syncs_to_meta_by_default(): void
    {
        $on = $this->ok('create_collection', ['name' => 'Under 2000', 'rules' => [['field' => 'price', 'operator' => 'lte', 'value' => '2000']]]);
        $this->assertTrue($on['collection']['meta_sync']);

        $off = $this->ok('create_collection', ['name' => 'Hidden', 'meta_sync' => false]);
        $this->assertFalse($off['collection']['meta_sync']);
    }
}
