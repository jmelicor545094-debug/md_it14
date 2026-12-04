<?php

namespace Tests\Feature;

use App\Inventory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardChartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_chart_data_matches_posted_movements_physical_valuation_and_manila_expiry(): void
    {
        $this->travelTo(Carbon::parse('2026-12-02 16:10:00', 'UTC'));
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $today = Carbon::parse(Inventory::today(), 'Asia/Manila');
        $supplier = DB::table('suppliers')->insertGetId(['name' => 'Chart Supplies']);
        $tracked = $this->item('Medical', 'MED', true);
        $untracked = $this->item('Equipment', 'EQ', false);
        DB::table('inventory_settings')->insert(['id' => 1, 'near_expiry_days' => 45]);

        $lines = [];
        foreach ([[5, '10', 0], [3, '20', 30], [4, '30', 45], [2, '40', 46]] as [$qty, $cost, $days]) {
            $lines[] = ['item_id' => $tracked, 'quantity' => $qty, 'unit_cost' => $cost,
                'lot' => 'LOT-'.$days, 'expiry_date' => $today->copy()->addDays($days)->toDateString()];
        }
        $this->post('/stock/in', [
            'supplier_id' => $supplier, 'posted_on' => $today->copy()->subDays(2)->toDateString(), 'lines' => $lines,
        ])->assertSessionHasNoErrors()->assertRedirect();
        DB::table('inventory_transactions')->where('type', 'in')->update(['archived_at' => now()]);
        DB::table('stock_batches')->where('lot', 'LOT-0')->update(['quarantined' => true]);
        DB::table('stock_batches')->insert([
            'item_id' => $tracked, 'supplier_id' => $supplier, 'lot' => 'EMPTY',
            'expiry_date' => $today->toDateString(), 'received_on' => $today->toDateString(),
            'receipt_cost' => '20', 'remaining' => 0,
        ]);
        $this->post('/stock/in', [
            'supplier_id' => $supplier, 'posted_on' => $today->copy()->subDay()->toDateString(),
            'lines' => [['item_id' => $untracked, 'quantity' => 6, 'unit_cost' => '100']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        DB::table('items')->where('id', $untracked)->update(['active' => false]);
        $this->post('/stock/out', [
            'requester' => 'Clinic', 'posted_on' => $today->toDateString(),
            'lines' => [['item_id' => $tracked, 'quantity' => 1]],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $history = $this->get('/')->assertOk()->viewData('history');
        $this->assertCount(30, $history);
        $this->assertSame('887.86', number_format($history[29]['value'], 2, '.', ''));
        $this->ledgerLine($admin, 'adjustment', 2, $tracked, $today->toDateString());
        $this->ledgerLine($admin, 'reversal', -2, $tracked, $today->toDateString());
        $this->ledgerLine($admin, 'in', 4, $tracked, $today->copy()->subDays(7)->toDateString());

        $dashboard = $this->get('/')->assertOk()
            ->assertSee('Inventory value by category')->assertSee('Expiry risk')
            ->assertSee('₱287.86')->assertSee('31–45 days');
        $movements = $dashboard->viewData('movements');
        $this->assertSame(20, $dashboard->viewData('months')[11]['in']);
        $this->assertSame(1, $dashboard->viewData('months')[11]['out']);
        $this->assertSame([5, 2, 4, 2], array_column($dashboard->viewData('riskUnits'), 'count'));
        $previous = $this->get('/?year=2025')->assertOk();
        $this->assertSame(0, array_sum(array_column($previous->viewData('months'), 'in')));
        $this->assertSame($dashboard->viewData('value'), $previous->viewData('value'));
        $this->assertCount(7, $movements);
        $this->assertSame('2026-11-27', $movements[0]['date']);
        $this->assertSame([0, 0, 0, 0, 14, 6, 0], array_column($movements, 'received'));
        $this->assertSame([0, 0, 0, 0, 0, 0, 1], array_column($movements, 'issued'));
        $this->assertSame(2, $dashboard->viewData('near'));
        $this->assertSame(1, $dashboard->viewData('expired'));
        $this->assertSame([1, 1, 1, 1], array_column($dashboard->viewData('expiryRisk'), 'count'));
        $this->assertSame(['Equipment' => '₱600.00', 'Medical' => '₱287.86'],
            array_column($dashboard->viewData('categoryValues'), 'formatted', 'label'));

        $this->get('/reports/stock')->assertOk()->assertViewHas('movements', $movements)
            ->assertViewHas('categoryValues', $dashboard->viewData('categoryValues'))
            ->assertViewHas('expiryRisk', $dashboard->viewData('expiryRisk'))
            ->assertSee('data-inventory-chart="category-value"', false)
            ->assertSee('data-inventory-chart="expiry-risk"', false)
            ->assertSee('aria-label="Daily stock movements in units"', false);

        DB::table('inventory_settings')->where('id', 1)->update(['near_expiry_days' => 15]);
        $shortWindow = $this->get('/')->assertOk()->assertSee('Warning window: 15 days.');
        $this->assertSame([1, 1, 0, 2], array_column($shortWindow->viewData('expiryRisk'), 'count'));
    }

    public function test_chart_data_requires_sign_in_and_preserves_role_access(): void
    {
        $this->get('/')->assertRedirect('/login')->assertDontSee('data-inventory-chart');
        $this->get('/reports/stock')->assertRedirect('/login')->assertDontSee('data-inventory-chart');
        $admin = User::factory()->create(['role' => 'admin']);
        $staff = User::factory()->create();
        $supplier = DB::table('suppliers')->insertGetId(['name' => 'Chart Supplies']);
        DB::table('purchase_orders')->insert([
            'reference' => 'PRIVATE-ORDER', 'supplier_id' => $supplier, 'actor_id' => $admin->id, 'status' => 'draft',
        ]);
        foreach ([$staff, User::factory()->create()] as $requester) {
            DB::table('permission_requests')->insert([
                'requester_id' => $requester->id, 'request_type' => 'Create Purchase Orders', 'details' => 'Restock',
            ]);
        }

        $adminView = $this->actingAs($admin)->get('/')->assertOk()->assertSee('Open purchase orders')
            ->assertViewHas('orders', 1)->assertViewHas('requests', 2);
        $staffView = $this->actingAs($staff)->get('/')->assertOk()->assertDontSee('Open purchase orders')
            ->assertDontSee('PRIVATE-ORDER')->assertViewHas('requests', 1);
        $this->assertNull($staffView->viewData('orders'));
        $this->assertSame([], $staffView->viewData('annualOrders'));
        foreach (['movements', 'categoryValues', 'expiryRisk'] as $name) {
            $this->assertSame($adminView->viewData($name), $staffView->viewData($name));
        }
        $staffView->assertSee('No data yet.')->assertDontSee('data-inventory-chart');
        $this->get('/reports/stock')->assertOk()->assertViewHas('movements', $staffView->viewData('movements'));
        $this->get('/orders')->assertForbidden();
    }

    private function item(string $name, string $code, bool $tracked): int
    {
        $category = DB::table('categories')->insertGetId(['name' => $name, 'category_code' => $code]);

        return DB::table('items')->insertGetId([
            'category_id' => $category, 'code' => $code, 'name' => $name, 'unit' => 'piece',
            'expiry_tracked' => $tracked, 'batch_tracked' => $tracked,
        ]);
    }

    private function ledgerLine(User $actor, string $type, int $quantity, int $item, string $date): void
    {
        $transaction = DB::table('inventory_transactions')->insertGetId([
            'type' => $type, 'reference' => 'CHART-'.$type, 'actor_id' => $actor->id, 'posted_on' => $date,
        ]);
        DB::table('transaction_lines')->insert([
            'inventory_transaction_id' => $transaction, 'item_id' => $item, 'quantity' => $quantity,
            'stock_batch_id' => DB::table('stock_batches')->where('item_id', $item)->first()->id, 'unit_cost' => '10',
        ]);
    }
}
