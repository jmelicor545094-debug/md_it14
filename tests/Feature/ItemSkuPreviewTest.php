<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ItemSkuPreviewTest extends TestCase
{
    use RefreshDatabase;

    private int $ppe;
    private int $mc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->ppe = DB::table('categories')->insertGetId(['name' => 'Personal Protective Equipment', 'category_code' => 'PPE']);
        $this->mc = DB::table('categories')->insertGetId(['name' => 'Medical Consumables', 'category_code' => 'MC']);
    }

    public function test_the_empty_form_has_no_preview_and_selecting_categories_reserves_distinct_codes(): void
    {
        $this->get('/catalog/items/edit')->assertOk()
            ->assertSee('Select a category to preview the SKU.')
            ->assertSee('name="code" value=""', false)
            ->assertSee('Custom SKU')
            ->assertDontSee('DMC-PPE-');
        $this->postJson('/catalog/items/sku-preview', [])->assertUnprocessable()->assertJsonValidationErrors('category_id');
        $this->assertDatabaseCount('item_sku_reservations', 0);

        $first = $this->preview($this->ppe);
        $second = $this->preview($this->mc);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $other = $this->preview($this->ppe);
        $this->assertSame(['DMC-PPE-000001', 'DMC-MC-000002', 'DMC-PPE-000003'], [$first['code'], $second['code'], $other['code']]);
        $this->assertCount(3, array_unique([$first['reservation'], $second['reservation'], $other['reservation']]));
        $this->assertDatabaseCount('items', 0);
    }

    public function test_the_exact_preview_survives_validation_and_is_saved_once(): void
    {
        $preview = $this->preview($this->ppe);
        $this->preview($this->mc);
        $data = $this->item($this->ppe) + [
            'sku_mode' => 'auto', 'code' => $preview['code'], 'sku_reservation' => $preview['reservation'],
        ];
        $this->from('/catalog/items/edit')->post('/catalog/items', array_replace($data, ['name' => '']))
            ->assertSessionHasErrors('name');
        $this->get('/catalog/items/edit')->assertOk()
            ->assertSee('name="code" value="'.$preview['code'].'"', false)
            ->assertSee($preview['reservation']);

        $this->post('/catalog/items', array_replace($data, ['category_id' => $this->mc]))->assertSessionHasErrors('code');
        $this->post('/catalog/items', array_replace($data, ['code' => 'ALTERED']))->assertSessionHasErrors('code');
        $this->post('/catalog/items', $data)->assertSessionHasNoErrors()->assertRedirect('/catalog/items');
        $this->assertDatabaseHas('items', ['name' => 'Test Item', 'code' => $preview['code']]);
        $this->assertDatabaseMissing('item_sku_reservations', ['id' => $preview['reservation']]);
        $this->post('/catalog/items', $data)->assertSessionHasErrors('code');
        $this->assertDatabaseCount('items', 1);
    }

    public function test_custom_skus_cannot_claim_active_previews_or_duplicate_an_item(): void
    {
        $preview = $this->preview($this->ppe);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post('/catalog/items', $this->item($this->ppe) + [
            'sku_mode' => 'auto', 'code' => $preview['code'], 'sku_reservation' => $preview['reservation'],
        ])->assertSessionHasErrors('code');
        $this->post('/catalog/items', $this->item($this->mc) + ['sku_mode' => 'custom', 'code' => $preview['code']])
            ->assertSessionHasErrors('code');

        $custom = ['sku_mode' => 'custom', 'code' => 'INTERNAL-001'];
        $this->post('/catalog/items', $this->item($this->mc) + $custom)
            ->assertSessionHasNoErrors()->assertRedirect('/catalog/items');
        $this->assertDatabaseHas('items', ['code' => $custom['code'], 'category_id' => $this->mc]);
        $this->post('/catalog/items', $this->item($this->ppe) + $custom)->assertSessionHasErrors('code');
        $this->assertDatabaseCount('items', 1);
    }

    public function test_an_expired_preview_requires_a_new_preview_before_save(): void
    {
        $expired = $this->preview($this->ppe);
        $this->travel(25)->hours();
        $this->post('/catalog/items', $this->item($this->ppe) + [
            'sku_mode' => 'auto', 'code' => $expired['code'], 'sku_reservation' => $expired['reservation'],
        ])->assertSessionHasErrors('code');
        $this->assertDatabaseCount('items', 0);

        $fresh = $this->preview($this->ppe);
        $this->assertNotSame($expired['code'], $fresh['code']);
        $this->post('/catalog/items', $this->item($this->ppe) + [
            'sku_mode' => 'auto', 'code' => $fresh['code'], 'sku_reservation' => $fresh['reservation'],
        ])->assertSessionHasNoErrors()->assertRedirect('/catalog/items');
        $this->assertDatabaseHas('items', ['code' => $fresh['code']]);
    }

    private function preview(int $category): array
    {
        return $this->postJson('/catalog/items/sku-preview', ['category_id' => $category])
            ->assertOk()->assertJsonStructure(['code', 'reservation'])->json();
    }

    private function item(int $category): array
    {
        return [
            'name' => 'Test Item', 'category_id' => $category, 'active' => '1',
            'unit' => 'box', 'reorder_level' => 10, 'expiry_tracked' => '1',
        ];
    }
}
