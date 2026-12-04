<?php

namespace Tests\Feature;

use App\Inventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PurchaseOrderBatchReceiptTest extends TestCase
{
    use RefreshDatabase;

    private int $category;
    private int $order;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $this->category = DB::table('categories')->insertGetId(['name' => 'Supplies', 'category_code' => 'SUP']);
        $supplier = DB::table('suppliers')->insertGetId(['name' => 'Test Supplier']);
        $this->order = DB::table('purchase_orders')->insertGetId([
            'reference' => 'PO-TEST', 'supplier_id' => $supplier, 'actor_id' => $admin->id, 'status' => 'ordered',
        ]);
    }

    public function test_expiry_tracked_items_require_both_fields_and_cancel_the_whole_invalid_receipt(): void
    {
        $item = $this->orderItem('EXPIRING', expiryTracked: true, batchTracked: false);
        $expiry = now('Asia/Manila')->addMonth()->toDateString();
        $this->get('/orders/'.$this->order.'/receive')->assertOk()
            ->assertSee('Lot / Batch Number')
            ->assertSee('Enter the batch code printed on the product packaging or delivery document. Don’t make one up.')
            ->assertSee('Add a separate line for every lot number or expiry date, even for the same item.');

        $this->postReceipt([
            $this->line($item, 'VALID-LOT', $expiry),
            $this->line($item, ' ', $expiry),
            $this->line($item, 'MISSING-DATE', null),
        ])->assertSessionHasErrors([
            'lines.1.lot' => 'Line 2 (EXPIRING) requires a Lot / Batch Number.',
            'lines.2.expiry_date' => 'Line 3 (EXPIRING) requires an expiry date.',
        ]);
        $this->assertDatabaseCount('stock_batches', 0);
        $this->assertDatabaseCount('inventory_transactions', 0);
        $this->assertDatabaseCount('transaction_lines', 0);
        $this->assertDatabaseCount('activity_logs', 0);
        $this->assertDatabaseHas('purchase_order_lines', ['purchase_order_id' => $this->order, 'received' => 0]);
        $this->assertDatabaseHas('purchase_orders', ['id' => $this->order, 'status' => 'ordered']);
        $this->assertDatabaseHas('items', ['id' => $item, 'average_cost' => 0]);
    }

    public function test_multiple_lot_numbers_cannot_be_submitted_as_one_field(): void
    {
        $item = $this->orderItem('EXPIRING', expiryTracked: true, batchTracked: true);
        $line = $this->line($item, "LOT-1\nLOT-2", now('Asia/Manila')->addMonth()->toDateString());

        $this->postReceipt([$line])->assertSessionHasErrors([
            'lines.0.lot' => 'Line 1 must have a single Lot / Batch Number. Add a separate line for each batch.',
        ]);
        $this->assertDatabaseCount('stock_batches', 0);
    }

    public function test_non_expiring_items_accept_blank_expiry_and_only_untracked_items_accept_blank_lot(): void
    {
        $tracked = $this->orderItem('TRACKED', expiryTracked: false, batchTracked: true);
        $untracked = $this->orderItem('UNTRACKED', expiryTracked: false, batchTracked: false);

        $this->postReceipt([$this->line($tracked, '', '')])
            ->assertSessionHasErrors('lines.0.lot')
            ->assertSessionDoesntHaveErrors('lines.0.expiry_date');
        $this->postReceipt([$this->line($untracked, null, Inventory::today())])
            ->assertSessionHasErrors('lines.0.expiry_date');
        $this->assertDatabaseCount('stock_batches', 0);

        $this->postReceipt([
            $this->line($tracked, 'PACKAGE-007', ''),
            ['item_id' => $untracked, 'quantity' => 2, 'unit_cost' => '25.00'],
        ], 'The supplier will deliver the balance next week.')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('stock_batches', ['item_id' => $tracked, 'lot' => 'PACKAGE-007', 'expiry_date' => null]);
        $this->assertDatabaseHas('stock_batches', ['item_id' => $untracked, 'lot' => null, 'expiry_date' => null]);
    }

    public function test_multiple_batches_of_one_item_are_saved_separately_and_issued_by_expiry(): void
    {
        $item = $this->orderItem('EXPIRING', expiryTracked: true, batchTracked: true);
        $early = now('Asia/Manila')->addDays(10)->toDateString();
        $middle = now('Asia/Manila')->addDays(20)->toDateString();
        $late = now('Asia/Manila')->addDays(30)->toDateString();
        $this->postReceipt([
            $this->line($item, 'A-LOT', $late),
            $this->line($item, 'Z-LOT', $early),
            $this->line($item, 'Z-LOT', $middle),
        ])->assertSessionHasNoErrors()->assertRedirect();

        foreach ([['A-LOT', $late], ['Z-LOT', $early], ['Z-LOT', $middle]] as [$lot, $expiry]) {
            $this->assertDatabaseHas('stock_batches', ['item_id' => $item, 'lot' => $lot, 'expiry_date' => $expiry, 'remaining' => 2]);
        }
        $this->assertDatabaseCount('stock_batches', 3);
        $this->assertDatabaseCount('transaction_lines', 3);
        $receipt = DB::table('inventory_transactions')->where('type', 'in')->sole();
        $batchIds = DB::table('transaction_lines')->where('inventory_transaction_id', $receipt->id)
            ->pluck('stock_batch_id')->unique();
        $this->assertCount(3, $batchIds);
        $response = $this->get('/transactions/'.$receipt->id)->assertOk()
            ->assertSee('Internal Batch ID')->assertSee('Manufacturer lot / batch number')->assertSee('Z-LOT');
        foreach ($batchIds as $batchId) {
            $response->assertSee('BATCH-'.$batchId);
        }
        $this->assertDatabaseHas('purchase_order_lines', ['purchase_order_id' => $this->order, 'received' => 6]);
        $this->assertDatabaseHas('purchase_orders', ['id' => $this->order, 'status' => 'received']);

        $this->post('/stock/out', [
            'posted_on' => Inventory::today(), 'requester' => 'Treatment Room',
            'lines' => [['item_id' => $item, 'quantity' => 3]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('stock_batches', ['item_id' => $item, 'expiry_date' => $early, 'remaining' => 0]);
        $this->assertDatabaseHas('stock_batches', ['item_id' => $item, 'expiry_date' => $middle, 'remaining' => 1]);
        $this->assertDatabaseHas('stock_batches', ['item_id' => $item, 'expiry_date' => $late, 'remaining' => 2]);
    }

    public function test_partial_delivery_requires_a_note_and_records_it_with_the_receipt_and_audit(): void
    {
        $received = $this->orderItem('DELIVERED', expiryTracked: false, batchTracked: true);
        $omitted = $this->orderItem('OWING', expiryTracked: false, batchTracked: false);
        $lines = [$this->line($received, 'LOT-A', null), $this->line($received, 'LOT-B', null)];
        $this->get('/orders/'.$this->order.'/receive')->assertOk()
            ->assertSee('Required if any outstanding quantity is left undelivered.');
        foreach ([null, '  '] as $note) {
            $this->postReceipt($lines, $note)->assertSessionHasErrors('notes');
        }
        $this->assertDatabaseCount('inventory_transactions', 0);
        $this->assertDatabaseCount('transaction_lines', 0);
        $this->assertDatabaseCount('stock_batches', 0);
        $this->assertDatabaseCount('activity_logs', 0);
        $this->assertDatabaseHas('purchase_orders', ['id' => $this->order, 'status' => 'ordered']);
        $this->assertDatabaseHas('purchase_order_lines', ['item_id' => $received, 'ordered' => 6, 'received' => 0]);

        $note = 'Two units and the second item are still in transit.';
        $this->postReceipt($lines, $note)->assertSessionHasNoErrors()->assertRedirect();
        $receipt = DB::table('inventory_transactions')->sole();
        $this->assertSame($note, $receipt->notes);
        $this->assertDatabaseHas('purchase_orders', ['id' => $this->order, 'status' => 'partial']);
        $this->assertDatabaseHas('purchase_order_lines', ['item_id' => $received, 'ordered' => 6, 'received' => 4]);
        $this->assertDatabaseHas('purchase_order_lines', ['item_id' => $omitted, 'ordered' => 6, 'received' => 0]);
        $audit = DB::table('activity_logs')->where('action', 'delivery_received')->where('subject_id', $this->order)->sole();
        $details = json_decode($audit->details, true, flags: JSON_THROW_ON_ERROR);
        $this->assertEquals($receipt->id, $details['transaction']);
        $this->assertSame($note, $details['notes']);
        $this->assertEquals([$received => 2, $omitted => 6], $details['outstanding']);
        $this->get('/transactions/'.$receipt->id)->assertOk()->assertSee($note);
        $this->get('/orders/'.$this->order)->assertOk()->assertSee($note);

        $this->postReceipt([
            $this->line($received, 'LOT-C', null),
            array_replace($this->line($omitted, null, null), ['quantity' => 6]),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('purchase_orders', ['id' => $this->order, 'status' => 'received']);
        foreach ([$received, $omitted] as $item) {
            $this->assertDatabaseHas('purchase_order_lines', ['item_id' => $item, 'ordered' => 6, 'received' => 6]);
        }
    }

    public function test_an_omitted_item_requires_a_note_even_if_the_other_item_is_received_in_full(): void
    {
        $item = $this->orderItem('DELIVERED', expiryTracked: false, batchTracked: false);
        $this->orderItem('OMITTED', expiryTracked: false, batchTracked: false);
        $this->postReceipt([array_replace($this->line($item, null, null), ['quantity' => 6])])
            ->assertSessionHasErrors('notes');
        $this->assertDatabaseCount('inventory_transactions', 0);
    }

    public function test_a_discrepancy_note_does_not_allow_receiving_more_than_ordered(): void
    {
        $item = $this->orderItem('LIMITED', expiryTracked: false, batchTracked: true);
        $this->postReceipt([
            array_replace($this->line($item, 'LOT-A', null), ['quantity' => 5]),
            $this->line($item, 'LOT-B', null),
        ], 'The supplier sent an extra unit.')->assertSessionHasErrors('lines');
        $this->assertDatabaseCount('stock_batches', 0);
        $this->assertDatabaseHas('purchase_order_lines', ['item_id' => $item, 'received' => 0]);
    }

    private function orderItem(string $code, bool $expiryTracked, bool $batchTracked): int
    {
        $id = DB::table('items')->insertGetId([
            'name' => $code, 'code' => $code, 'unit' => 'box', 'category_id' => $this->category,
            'expiry_tracked' => $expiryTracked, 'batch_tracked' => $batchTracked,
        ]);
        DB::table('purchase_order_lines')->insert([
            'purchase_order_id' => $this->order, 'item_id' => $id, 'ordered' => 6,
        ]);

        return $id;
    }

    private function line(int $item, ?string $lot, ?string $expiry): array
    {
        return ['item_id' => $item, 'quantity' => 2, 'unit_cost' => '25.00', 'lot' => $lot, 'expiry_date' => $expiry];
    }

    private function postReceipt(array $lines, ?string $notes = null)
    {
        return $this->post('/orders/'.$this->order.'/receive', ['posted_on' => Inventory::today(), 'lines' => $lines, 'notes' => $notes]);
    }
}
