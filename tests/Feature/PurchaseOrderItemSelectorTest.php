<?php

namespace Tests\Feature;

use App\Inventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseOrderItemSelectorTest extends TestCase
{
    use RefreshDatabase;

    private int $supplier;
    private int $lowStock;
    private int $tray;
    private int $inactive;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->supplier = DB::table('suppliers')->insertGetId(['name' => 'Test Supplier']);
        $category = DB::table('categories')->insertGetId(['name' => 'Clinical Equipment', 'category_code' => 'CE']);
        foreach ([
            'lowStock' => ['LOW-ITEM', 'Low-stock supply', 5, true],
            'tray' => ['STEEL-TRAY', 'Stainless Steel Tray', 10, true],
            'inactive' => ['INACTIVE-ITEM', 'Inactive supply', 5, false],
        ] as $property => [$code, $name, $reorder, $active]) {
            $this->{$property} = DB::table('items')->insertGetId([
                'code' => $code, 'name' => $name, 'category_id' => $category, 'unit' => 'piece',
                'reorder_level' => $reorder, 'active' => $active, 'expiry_tracked' => false,
            ]);
        }
        DB::table('stock_batches')->insert([
            'item_id' => $this->tray, 'supplier_id' => $this->supplier, 'received_on' => Inventory::today(),
            'receipt_cost' => 20, 'remaining' => 15, 'lot' => 'TRAY-01',
        ]);
        $order = DB::table('purchase_orders')->insertGetId([
            'reference' => 'PO-PARTIAL', 'supplier_id' => $this->supplier, 'actor_id' => $admin->id, 'status' => 'partial',
        ]);
        DB::table('purchase_order_lines')->insert([
            'purchase_order_id' => $order, 'item_id' => $this->tray, 'ordered' => 8, 'received' => 2,
        ]);
    }

    public function test_low_stock_is_the_default_and_all_active_options_include_stock_metrics(): void
    {
        $html = $this->get('/orders/create')->assertOk()
            ->assertSee('Low-stock items')->assertSee('All active items')
            ->assertDontSee('Inactive supply')->getContent();
        $initialOptions = Str::between($html, 'name="lines[0][item_id]"', '</select>');
        $this->assertStringContainsString('Low-stock supply', $initialOptions);
        $this->assertStringNotContainsString('Stainless Steel Tray', $initialOptions);
        $allActiveOptions = Str::between($html, 'data-order-options>', '</template>');
        $this->assertStringContainsString('Stainless Steel Tray', $allActiveOptions);
        $this->assertStringContainsString('Available 15', $allActiveOptions);
        $this->assertStringContainsString('Reorder level 10', $allActiveOptions);
        $this->assertStringContainsString('On order 6', $allActiveOptions);
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertDatabaseHas('stock_batches', ['item_id' => $this->tray, 'remaining' => 15]);
    }

    public function test_a_non_low_stock_item_can_be_ordered_without_changing_stock(): void
    {
        $this->post('/orders', [
            'supplier_id' => $this->supplier,
            'lines' => [['item_id' => $this->tray, 'quantity' => 4]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $order = DB::table('purchase_orders')->where('status', 'draft')->sole();
        $this->assertDatabaseHas('purchase_order_lines', [
            'purchase_order_id' => $order->id, 'item_id' => $this->tray, 'ordered' => 4, 'received' => 0,
        ]);
        $this->assertEquals(6, Inventory::stock()->where('i.id', $this->tray)->first()->on_order);
        $this->post('/orders/'.$order->id.'/status', ['status' => 'ordered'])->assertSessionHasNoErrors();
        $this->assertEquals(10, Inventory::stock()->where('i.id', $this->tray)->first()->on_order);
        $this->assertDatabaseHas('stock_batches', ['item_id' => $this->tray, 'remaining' => 15]);
        $this->assertDatabaseHas('items', ['id' => $this->tray, 'reorder_level' => 10]);
        $this->assertDatabaseCount('inventory_transactions', 0);
    }

    public function test_inactive_items_are_rejected_even_when_submitted_directly(): void
    {
        $this->post('/orders', [
            'supplier_id' => $this->supplier,
            'lines' => [['item_id' => $this->inactive, 'quantity' => 1]],
        ])->assertSessionHasErrors('lines.0.item_id');
        $this->assertDatabaseCount('purchase_orders', 1);
        $this->assertDatabaseMissing('purchase_order_lines', ['item_id' => $this->inactive]);
    }
}
