<?php

namespace Tests\Feature;

use App\Inventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InventoryWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private int $supplier;
    private int $tracked;
    private int $nonExpiring;

    protected function setUp(): void
    {
        parent::setUp();
        $category = DB::table('categories')->insertGetId(['name' => 'Supplies']);
        $this->supplier = DB::table('suppliers')->insertGetId(['name' => 'Test Supplier']);
        foreach (['tracked' => true, 'nonExpiring' => false] as $key => $tracked) {
            $this->{$key} = DB::table('items')->insertGetId([
                'category_id' => $category, 'code' => $key, 'name' => $key,
                'unit' => 'box', 'expiry_tracked' => $tracked, 'reorder_level' => 10,
            ]);
        }
    }

    public function test_fefo_fifo_and_weighted_average_use_posted_batch_allocations(): void
    {
        $this->actingAs(User::factory()->create());
        $earlyExpiry = now('Asia/Manila')->addDays(20)->toDateString();
        $lateExpiry = now('Asia/Manila')->addDays(70)->toDateString();
        $older = now('Asia/Manila')->subDay()->toDateString();
        $today = Inventory::today();

        $this->receive('LATE', $this->tracked, 10, '20', $lateExpiry, $older);
        $this->receive('FIRST-TIE', $this->tracked, 10, '30', $earlyExpiry, $older);
        $this->receive('SECOND-TIE', $this->tracked, 10, '40', $earlyExpiry, $today);
        $this->receive('EXPIRED', $this->tracked, 10, '50', $today, $older);
        $this->receive('NEWER-FIFO', $this->nonExpiring, 8, '15', null, $today);
        $this->receive('OLDER-FIFO', $this->nonExpiring, 8, '10', null, $older);

        $issue = [
            'posted_on' => $today, 'requester' => 'Ward', 'lines' => [
                ['item_id' => $this->tracked, 'quantity' => 12],
                ['item_id' => $this->nonExpiring, 'quantity' => 9],
            ],
        ];
        $this->post('/stock/out', $issue)->assertRedirect();
        $out = DB::table('inventory_transactions')->where('type', 'out')->first();
        $allocations = DB::table('transaction_lines as l')->join('stock_batches as b', 'b.id', '=', 'l.stock_batch_id')
            ->where('l.inventory_transaction_id', $out->id)->orderBy('l.id')->get();

        $this->assertSame(['FIRST-TIE', 'SECOND-TIE', 'OLDER-FIFO', 'NEWER-FIFO'], $allocations->pluck('lot')->all());
        $this->assertSame([-10, -2, -8, -1], $allocations->pluck('quantity')->all());
        $this->assertEquals([35, 35, 12.5, 12.5], $allocations->pluck('unit_cost')->all());
        $this->get('/transactions/'.$out->id)->assertOk()->assertSee('FIRST-TIE');

        $issue['lines'][0]['quantity'] = 19;
        $this->post('/stock/out', $issue)->assertSessionHasErrors('lines');
        $this->assertDatabaseCount('inventory_transactions', 7);
        $this->assertDatabaseHas('stock_batches', ['lot' => 'LATE', 'remaining' => 10]);
    }

    public function test_expiry_date_rules_and_cleanup_are_enforced_server_side(): void
    {
        $staff = User::factory()->create();
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $this->actingAs($staff)->get('/expiry/cleanup')->assertForbidden();
        $this->post('/users', [])->assertForbidden();
        $this->post('/orders', [])->assertForbidden();

        $this->receive('MISSING-EXPIRY', $this->tracked, 2, '10', null, Inventory::today(), false);
        $this->receive('UNEXPECTED-EXPIRY', $this->nonExpiring, 2, '10', Inventory::today(), Inventory::today(), false);
        $this->assertDatabaseCount('inventory_transactions', 0);

        $this->receive('EXPIRED', $this->tracked, 2, '10', Inventory::today(), Inventory::today());
        $this->receive('UNDATED', $this->nonExpiring, 2, '10', null, Inventory::today());
        $this->actingAs($admin)->get('/expiry/cleanup')->assertOk()->assertSee('EXPIRED')->assertDontSee('UNDATED');
        $this->assertDatabaseHas('stock_batches', ['lot' => 'EXPIRED', 'quarantined' => false]);
        $this->post('/expiry/cleanup', ['confirm' => '1', 'preview' => session('expiry_preview.token')])
            ->assertRedirect('/reports/expiry');
        $this->assertDatabaseHas('stock_batches', ['lot' => 'EXPIRED', 'quarantined' => true, 'remaining' => 2]);
        $this->assertDatabaseHas('stock_batches', ['lot' => 'UNDATED', 'quarantined' => false]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'expiry_cleanup']);
    }

    public function test_purchase_order_changes_stock_only_when_received_and_can_be_reversed(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin'])->save();
        $created = $this->actingAs($admin)->post('/orders', [
            'supplier_id' => $this->supplier, 'lines' => [['item_id' => $this->nonExpiring, 'quantity' => 6]],
        ]);
        $orderId = DB::table('purchase_orders')->sole()->id;
        $created->assertRedirect('/orders/'.$orderId);
        $this->post('/orders/'.$orderId.'/status', ['status' => 'ordered'])->assertRedirect();
        $this->assertEquals(0, Inventory::stock()->where('i.id', $this->nonExpiring)->first()->on_hand);
        $this->assertEquals(6, Inventory::stock()->where('i.id', $this->nonExpiring)->first()->on_order);
        $receipt = $this->post('/orders/'.$orderId.'/receive', [
            'posted_on' => Inventory::today(), 'notes' => 'Partial delivery',
            'lines' => [['item_id' => $this->nonExpiring, 'quantity' => 2, 'unit_cost' => '25.00', 'lot' => 'PO-LOT']],
        ]);
        $receiptId = DB::table('inventory_transactions')->sole()->id;
        $receipt->assertRedirect('/transactions/'.$receiptId);
        $this->assertDatabaseHas('purchase_orders', ['status' => 'partial']);
        $this->assertEquals(2, Inventory::stock()->where('i.id', $this->nonExpiring)->first()->on_hand);
        $response = $this->post('/transactions/'.$receiptId.'/reverse', ['reason' => 'Incorrect delivery']);
        $reversalId = DB::table('inventory_transactions')->where('reverses_id', $receiptId)->sole()->id;
        $response->assertRedirect('/transactions/'.$reversalId);
        $this->assertDatabaseHas('purchase_orders', ['status' => 'ordered']);
        $this->assertDatabaseHas('inventory_transactions', ['id' => $reversalId, 'reverses_id' => $receiptId]);
        $this->assertEquals(0, Inventory::stock()->where('i.id', $this->nonExpiring)->first()->on_hand);
    }

    private function receive(string $lot, int $item, int $qty, string $cost, ?string $expiry, string $date, bool $valid = true): void
    {
        $response = $this->post('/stock/in', [
            'posted_on' => $date, 'supplier_id' => $this->supplier, 'lines' => [[
                'item_id' => $item, 'quantity' => $qty, 'unit_cost' => $cost, 'lot' => $lot, 'expiry_date' => $expiry,
            ]],
        ]);
        if ($valid) {
            $response->assertSessionHasNoErrors()->assertRedirect();
        } else {
            $response->assertSessionHasErrors('lines');
        }
    }
}
