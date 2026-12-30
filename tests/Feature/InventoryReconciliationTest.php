<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\InventoryStock;
use App\Models\InventoryStockMovement;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithBusinessApi;
use Tests\TestCase;

class InventoryReconciliationTest extends TestCase
{
    use InteractsWithBusinessApi;
    use RefreshDatabase;

    private Business $business;

    private User $owner;

    private Unit $unit;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableJwtMiddleware();

        $this->business = Business::query()->create([
            'code' => 'reconciliation-test',
            'name' => 'Reconciliation Test',
            'email' => 'reconciliation@test.local',
            'status' => 'active',
            'currency_code' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);
        $this->owner = User::query()->create([
            'name' => 'Reconciliation Owner',
            'email' => 'reconciliation-owner@test.local',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $this->attachUserToBusiness($this->owner, $this->business->id);
        $this->actingAsBusinessUser($this->owner);
        $this->unit = Unit::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Cai',
            'is_active' => true,
        ]);
        $this->warehouse = Warehouse::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Reconciliation Warehouse',
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'business_id' => $this->business->id,
            'unit_id' => $this->unit->id,
            'sku' => 'RECONCILIATION-SKU',
            'name' => 'Reconciliation Product',
            'product_type' => 'simple',
            'track_inventory' => true,
            'cost_price' => 100,
            'sale_price' => 100,
            'is_active' => true,
        ]);
    }

    public function test_report_matches_ledger_and_snapshot_without_writes(): void
    {
        $this->createMovementAndSnapshot();
        $before = InventoryStock::query()->firstOrFail()->toArray();

        $response = $this->getJson('/api/inventory/reconciliation?limit=10');

        $response->assertOk()
            ->assertJsonPath('data.read_only', true)
            ->assertJsonPath('data.summary.checked', 1)
            ->assertJsonPath('data.summary.matches', 1)
            ->assertJsonPath('data.summary.mismatches', 0)
            ->assertJsonPath('data.items.0.status', 'MATCH');
        $this->assertSame($before, InventoryStock::query()->firstOrFail()->toArray());
    }

    public function test_report_detects_snapshot_mismatch_and_respects_tenant_scope(): void
    {
        $this->createMovementAndSnapshot();
        InventoryStock::query()->update(['quantity_on_hand' => 9]);

        $response = $this->getJson('/api/inventory/reconciliation?limit=10');

        $response->assertOk()
            ->assertJsonPath('data.summary.mismatches', 1)
            ->assertJsonPath('data.items.0.status', 'MISMATCH')
            ->assertJsonPath('data.items.0.severity', 'high');

        $foreign = Business::query()->create([
            'code' => 'reconciliation-foreign',
            'name' => 'Foreign',
            'email' => 'foreign-reconciliation@test.local',
            'status' => 'active',
            'currency_code' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);
        $foreignResponse = $this->getJson('/api/inventory/reconciliation?business_id='.$foreign->id);
        $foreignResponse->assertStatus(422);
    }

    public function test_date_filter_does_not_compare_partial_ledger_to_current_snapshot(): void
    {
        $this->createMovementAndSnapshot();

        $response = $this->getJson('/api/inventory/reconciliation?movement_date_from=2026-05-01&limit=10');

        $response->assertOk()
            ->assertJsonPath('data.summary.checked', 1)
            ->assertJsonPath('data.summary.matches', 1)
            ->assertJsonPath('data.summary.mismatches', 0);
    }

    private function createMovementAndSnapshot(): void
    {
        $stock = InventoryStock::query()->create([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity_on_hand' => 5,
            'avg_unit_cost' => 100,
            'inventory_value' => 500,
        ]);
        $movement = InventoryStockMovement::query()->create([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'unit_id' => $this->unit->id,
            'source_type' => InventoryStockMovement::SOURCE_INVENTORY_OPENING,
            'source_id' => 1,
            'source_line_id' => 1,
            'movement_type' => InventoryStockMovement::TYPE_IMPORT,
            'movement_date' => '2026-04-22',
            'posted_at' => now(),
            'quantity_delta' => 5,
            'unit_cost' => 100,
            'value_delta' => 500,
            'created_by' => $this->owner->id,
        ]);
        $stock->update([
            'last_movement_id' => $movement->id,
            'last_movement_at' => $movement->posted_at,
        ]);
    }
}
