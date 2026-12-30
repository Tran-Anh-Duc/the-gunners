<?php

namespace Tests\Feature;

use App\Jobs\ProcessWarehouseDocumentInventory;
use App\Models\Business;
use App\Models\InventoryOpening;
use App\Models\InventoryStock;
use App\Models\InventoryStockMovement;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseDocument;
use App\Repositories\InventoryOpeningRepository;
use App\Repositories\InventoryStockMovementRepository;
use App\Repositories\InventoryStockRepository;
use App\Repositories\WarehouseDocumentRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithBusinessApi;
use Tests\TestCase;

class InventoryOpeningModuleTest extends TestCase
{
    use InteractsWithBusinessApi;
    use RefreshDatabase;

    protected Business $business;

    protected User $owner;

    protected Unit $unit;

    protected Warehouse $warehouse;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->disableJwtMiddleware();

        $this->business = Business::query()->create([
            'code' => 'inventory-opening-test',
            'name' => 'Inventory Opening Test',
            'email' => 'owner@inventory-opening.local',
            'status' => 'active',
            'currency_code' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        $this->owner = User::query()->create([
            'name' => 'Owner Inventory Opening',
            'email' => 'owner-inventory-opening@test.local',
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
            'name' => 'Kho test',
            'is_active' => true,
        ]);

        $this->product = Product::query()->create([
            'business_id' => $this->business->id,
            'unit_id' => $this->unit->id,
            'sku' => 'SKU-IO-001',
            'name' => 'San pham test',
            'product_type' => 'simple',
            'track_inventory' => true,
            'cost_price' => 10000,
            'sale_price' => 15000,
            'is_active' => true,
        ]);
    }

    public function test_store_creates_inventory_opening_successfully_with_valid_payload(): void
    {
        $response = $this->postJson('/api/inventory-openings', $this->baseStorePayload());

        $response->assertOk()
            ->assertJsonPath('data.business_id', $this->business->id)
            ->assertJsonPath('data.warehouse_id', $this->warehouse->id)
            ->assertJsonPath('data.product_id', $this->product->id);

        $this->assertDatabaseHas('inventory_openings', [
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'quantity' => 2,
            'unit_cost' => 100,
            'total_cost' => 200,
            'created_by' => $this->owner->id,
            'updated_by' => null,
        ]);
    }

    public function test_destroy_returns_conflict_without_mutating_inventory_opening_or_inventory_state(): void
    {
        $opening = $this->createInventoryOpening();
        $openingBefore = $opening->fresh()->toArray();
        $movementsBefore = InventoryStockMovement::query()
            ->where('business_id', $this->business->id)
            ->get()
            ->toArray();
        $stocksBefore = InventoryStock::query()
            ->where('business_id', $this->business->id)
            ->get()
            ->toArray();

        $this->deleteJson("/api/inventory-openings/{$opening->id}")
            ->assertStatus(409)
            ->assertJsonPath('code', 'inventory_opening_delete_not_supported');

        $this->assertSame($openingBefore, $opening->fresh()->toArray());
        $this->assertSame($movementsBefore, InventoryStockMovement::query()
            ->where('business_id', $this->business->id)
            ->get()
            ->toArray());
        $this->assertSame($stocksBefore, InventoryStock::query()
            ->where('business_id', $this->business->id)
            ->get()
            ->toArray());
    }

    public function test_destroy_returns_not_found_for_missing_inventory_opening(): void
    {
        $this->deleteJson('/api/inventory-openings/999999')
            ->assertStatus(404);
    }

    public function test_destroy_returns_not_found_for_inventory_opening_in_another_business(): void
    {
        $foreign = $this->createForeignBusinessBundle();
        $foreignOpening = InventoryOpening::query()->create([
            'business_id' => $foreign['business']->id,
            'warehouse_id' => $foreign['warehouse']->id,
            'product_id' => $foreign['product']->id,
            'product_name' => $foreign['product']->name,
            'unit_id' => $foreign['unit']->id,
            'unit_name' => $foreign['unit']->name,
            'opening_date' => '2026-04-22',
            'quantity' => 1,
            'unit_cost' => 50,
            'total_cost' => 50,
            'created_by' => $this->owner->id,
        ]);

        $this->deleteJson("/api/inventory-openings/{$foreignOpening->id}")
            ->assertStatus(404);
    }

    public function test_store_resolves_snapshots_without_legacy_fields(): void
    {
        $response = $this->postJson('/api/inventory-openings', [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'opening_date' => '2026-04-22',
            'quantity' => 2,
            'unit_cost' => 100,
            'note' => 'Ton dau ky',
        ]);

        $response->assertOk();

        $this->assertDatabaseHas('inventory_openings', [
            'business_id' => $this->business->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
        ]);
    }

    public function test_store_ignores_legacy_snapshot_fields_from_client(): void
    {
        $wrongUnit = Unit::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Wrong unit',
            'is_active' => true,
        ]);

        $response = $this->postJson('/api/inventory-openings', $this->baseStorePayload([
            'product_name' => 'Fake product',
            'unit_id' => $wrongUnit->id,
            'unit_name' => 'Fake unit',
        ]));

        $response->assertOk();

        $this->assertDatabaseHas('inventory_openings', [
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
        ]);
        $this->assertDatabaseMissing('inventory_openings', [
            'product_id' => $this->product->id,
            'product_name' => 'Fake product',
            'unit_name' => 'Fake unit',
        ]);
    }

    public function test_store_rejects_soft_deleted_product(): void
    {
        $this->product->delete();

        $this->postJson('/api/inventory-openings', [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'opening_date' => '2026-04-22',
            'quantity' => 2,
            'unit_cost' => 100,
        ])->assertStatus(422);

        $this->assertDatabaseMissing('inventory_openings', [
            'business_id' => $this->business->id,
            'product_id' => $this->product->id,
        ]);
    }

    public function test_store_rejects_product_without_a_valid_default_unit_without_writes(): void
    {
        $this->unit->delete();

        $response = $this->postJson('/api/inventory-openings', [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'opening_date' => '2026-04-22',
            'quantity' => 2,
            'unit_cost' => 100,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('data.product_id.0', 'The selected product does not have a valid default unit.');

        $this->assertDatabaseMissing('inventory_openings', [
            'business_id' => $this->business->id,
            'product_id' => $this->product->id,
        ]);
        $this->assertDatabaseMissing('inventory_stock_movements', [
            'business_id' => $this->business->id,
            'product_id' => $this->product->id,
        ]);
        $this->assertDatabaseMissing('inventory_stocks', [
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
        ]);
    }

    public function test_store_rejects_product_with_a_default_unit_from_another_business(): void
    {
        $foreign = $this->createForeignBusinessBundle();
        $this->product->unit_id = $foreign['unit']->id;
        $this->product->save();

        $response = $this->postJson('/api/inventory-openings', [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'opening_date' => '2026-04-22',
            'quantity' => 2,
            'unit_cost' => 100,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('data.product_id.0', 'The selected product does not have a valid default unit.');

        $this->assertDatabaseMissing('inventory_openings', [
            'business_id' => $this->business->id,
            'product_id' => $this->product->id,
        ]);
    }

    public function test_store_rejects_duplicate_opening_for_same_business_warehouse_product(): void
    {
        $payload = $this->baseStorePayload();
        $this->postJson('/api/inventory-openings', $payload)->assertOk();

        $this->postJson('/api/inventory-openings', $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 'error_failed');
    }

    public function test_store_allows_confirmed_warehouse_document_when_no_inventory_movement_exists(): void
    {
        $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: 'confirmed',
            documentDate: '2026-04-20',
        );

        $this->postJson('/api/inventory-openings', $this->baseStorePayload())
            ->assertOk();
    }

    public function test_store_allows_when_warehouse_document_is_draft(): void
    {
        $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: 'draft',
            documentDate: '2026-04-20',
        );

        $this->postJson('/api/inventory-openings', $this->baseStorePayload())
            ->assertOk();
    }

    public function test_store_allows_when_warehouse_document_is_cancelled(): void
    {
        $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: 'cancelled',
            documentDate: '2026-04-20',
        );

        $this->postJson('/api/inventory-openings', $this->baseStorePayload())
            ->assertOk();
    }

    public function test_update_recalculates_total_cost_sets_updated_by_and_keeps_created_by_when_no_related_movement(): void
    {
        $opening = $this->createInventoryOpening();

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'opening_date' => '2026-04-23',
            'quantity' => 3,
            'unit_cost' => 150,
            'note' => 'Cap nhat',
        ])->assertOk();

        $this->assertDatabaseHas('inventory_openings', [
            'id' => $opening->id,
            'quantity' => 3,
            'unit_cost' => 150,
            'total_cost' => 450,
            'created_by' => $this->owner->id,
            'updated_by' => $this->owner->id,
            'note' => 'Cap nhat',
        ]);
    }

    public function test_update_without_product_change_preserves_existing_snapshots(): void
    {
        $opening = $this->createInventoryOpening();
        $newUnit = Unit::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Thung',
            'is_active' => true,
        ]);

        $this->product->name = 'Product renamed';
        $this->product->unit_id = $newUnit->id;
        $this->product->save();

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'quantity' => 3,
            'unit_cost' => 150,
            'note' => 'Cap nhat',
            'product_name' => 'Fake product',
            'unit_id' => $newUnit->id,
            'unit_name' => 'Fake unit',
        ])->assertOk();

        $this->assertDatabaseHas('inventory_openings', [
            'id' => $opening->id,
            'product_name' => $opening->product_name,
            'unit_id' => $opening->unit_id,
            'unit_name' => $opening->unit_name,
            'quantity' => 3,
            'unit_cost' => 150,
        ]);
    }

    public function test_update_rebuilds_a_missing_stock_snapshot_from_the_ledger(): void
    {
        $opening = $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);

        InventoryStock::query()
            ->where([
                'business_id' => $this->business->id,
                'warehouse_id' => $opening->warehouse_id,
                'product_id' => $opening->product_id,
            ])
            ->delete();

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'quantity' => 12,
            'unit_cost' => 60,
            'note' => 'Rebuild snapshot',
        ])->assertOk();

        $stock = InventoryStock::query()
            ->where([
                'business_id' => $this->business->id,
                'warehouse_id' => $opening->warehouse_id,
                'product_id' => $opening->product_id,
            ])
            ->firstOrFail();

        $this->assertSame(12.0, (float) $stock->quantity_on_hand);
        $this->assertSame(720.0, (float) $stock->inventory_value);
    }

    public function test_update_rebuilds_a_missing_opening_movement_and_snapshot(): void
    {
        $opening = $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);

        InventoryStockMovement::query()
            ->where('business_id', $this->business->id)
            ->where('source_type', InventoryStockMovement::SOURCE_INVENTORY_OPENING)
            ->where('source_id', $opening->id)
            ->delete();
        InventoryStock::query()
            ->where([
                'business_id' => $this->business->id,
                'warehouse_id' => $opening->warehouse_id,
                'product_id' => $opening->product_id,
            ])
            ->delete();

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'quantity' => 100,
            'unit_cost' => 25000,
            'note' => 'Repair missing ledger',
        ])->assertOk();

        $this->assertDatabaseHas('inventory_stock_movements', [
            'business_id' => $this->business->id,
            'source_type' => InventoryStockMovement::SOURCE_INVENTORY_OPENING,
            'source_id' => $opening->id,
            'quantity_delta' => 100,
            'unit_cost' => 25000,
        ]);
        $this->assertDatabaseHas('inventory_stocks', [
            'business_id' => $this->business->id,
            'warehouse_id' => $opening->warehouse_id,
            'product_id' => $opening->product_id,
            'quantity_on_hand' => 100,
            'inventory_value' => 2500000,
        ]);
    }

    public function test_update_with_product_change_resolves_new_product_snapshot_and_unit(): void
    {
        $opening = $this->createInventoryOpening();
        $newUnit = Unit::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Thung',
            'is_active' => true,
        ]);
        $newProduct = Product::query()->create([
            'business_id' => $this->business->id,
            'unit_id' => $newUnit->id,
            'sku' => 'SKU-IO-NEW',
            'name' => 'San pham moi',
            'product_type' => 'simple',
            'track_inventory' => true,
            'cost_price' => 10000,
            'sale_price' => 15000,
            'is_active' => true,
        ]);

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $newProduct->id,
            'opening_date' => '2026-04-23',
            'quantity' => 3,
            'unit_cost' => 150,
            'product_name' => 'Fake product',
            'unit_id' => $this->unit->id,
            'unit_name' => 'Fake unit',
        ])->assertOk();

        $this->assertDatabaseHas('inventory_openings', [
            'id' => $opening->id,
            'product_id' => $newProduct->id,
            'product_name' => $newProduct->name,
            'unit_id' => $newUnit->id,
            'unit_name' => $newUnit->name,
        ]);
        $this->assertDatabaseHas('inventory_stock_movements', [
            'source_type' => InventoryStockMovement::SOURCE_INVENTORY_OPENING,
            'source_id' => $opening->id,
            'product_id' => $newProduct->id,
            'unit_id' => $newUnit->id,
        ]);
    }

    public function test_update_to_product_without_valid_unit_rolls_back_opening_movement_and_stock(): void
    {
        $opening = $this->createInventoryOpening();
        $newUnit = Unit::query()->create([
            'business_id' => $this->business->id,
            'name' => 'Thung',
            'is_active' => true,
        ]);
        $newProduct = Product::query()->create([
            'business_id' => $this->business->id,
            'unit_id' => $newUnit->id,
            'sku' => 'SKU-IO-INVALID',
            'name' => 'San pham invalid',
            'product_type' => 'simple',
            'track_inventory' => true,
            'cost_price' => 10000,
            'sale_price' => 15000,
            'is_active' => true,
        ]);
        $newUnit->delete();

        $movementCount = InventoryStockMovement::query()->count();
        $stockBefore = InventoryStock::query()
            ->where('business_id', $this->business->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->firstOrFail();

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $newProduct->id,
            'quantity' => 3,
            'unit_cost' => 150,
        ])->assertStatus(422);

        $this->assertDatabaseHas('inventory_openings', [
            'id' => $opening->id,
            'product_id' => $this->product->id,
            'product_name' => $opening->product_name,
            'unit_id' => $opening->unit_id,
            'unit_name' => $opening->unit_name,
        ]);
        $this->assertSame($movementCount, InventoryStockMovement::query()->count());
        $this->assertDatabaseHas('inventory_stocks', [
            'id' => $stockBefore->id,
            'quantity_on_hand' => $stockBefore->quantity_on_hand,
            'inventory_value' => $stockBefore->inventory_value,
        ]);
    }

    public function test_update_allows_confirmed_warehouse_document_when_no_inventory_movement_exists(): void
    {
        $opening = $this->createInventoryOpening();

        $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: 'confirmed',
            documentDate: '2026-04-24',
        );

        $response = $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'opening_date' => '2026-04-23',
            'quantity' => 4,
            'unit_cost' => 100,
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('inventory_openings', [
            'id' => $opening->id,
            'quantity' => 4,
            'unit_cost' => 100,
            'total_cost' => 400,
            'updated_by' => $this->owner->id,
        ]);
    }

    public function test_update_is_not_blocked_when_confirmed_document_is_for_different_product(): void
    {
        $opening = $this->createInventoryOpening();
        $anotherProduct = $this->createProduct('SKU-IO-002', 'San pham khac');

        $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $anotherProduct,
            unit: $this->unit,
            user: $this->owner,
            status: 'confirmed',
            documentDate: '2026-04-24',
        );

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'opening_date' => '2026-04-23',
            'quantity' => 5,
            'unit_cost' => 100,
        ])->assertOk();
    }

    public function test_update_is_not_blocked_when_confirmed_document_is_for_different_warehouse(): void
    {
        $opening = $this->createInventoryOpening();
        $anotherWarehouse = $this->createWarehouse('Kho khac');

        $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $anotherWarehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: 'confirmed',
            documentDate: '2026-04-24',
        );

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'opening_date' => '2026-04-23',
            'quantity' => 5,
            'unit_cost' => 100,
        ])->assertOk();
    }

    public function test_update_is_not_blocked_when_confirmed_document_is_for_different_business(): void
    {
        $opening = $this->createInventoryOpening();

        $foreignBusiness = $this->createForeignBusinessBundle();
        $this->createWarehouseDocumentWithSingleDetail(
            business: $foreignBusiness['business'],
            warehouse: $foreignBusiness['warehouse'],
            product: $foreignBusiness['product'],
            unit: $foreignBusiness['unit'],
            user: $this->owner,
            status: 'confirmed',
            documentDate: '2026-04-24',
        );

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'opening_date' => '2026-04-23',
            'quantity' => 5,
            'unit_cost' => 100,
        ])->assertOk();
    }

    public function test_store_validates_client_owned_required_fields_without_snapshot_fields(): void
    {
        $payload = $this->baseStorePayload();
        unset(
            $payload['warehouse_id'],
            $payload['product_id'],

            $payload['opening_date'],
            $payload['quantity'],
        );

        $response = $this->postJson('/api/inventory-openings', $payload);

        $response->assertStatus(422)->assertJsonPath('code', 'error_failed');
        $errors = $response->json('data');

        $this->assertArrayHasKey('warehouse_id', $errors);
        $this->assertArrayHasKey('product_id', $errors);
        $this->assertArrayHasKey('opening_date', $errors);
        $this->assertArrayHasKey('quantity', $errors);
    }

    public function test_store_validates_numeric_constraints_for_quantity_and_unit_cost(): void
    {
        $response = $this->postJson('/api/inventory-openings', $this->baseStorePayload([
            'quantity' => -1,
            'unit_cost' => -100,
        ]));

        $response->assertStatus(422)->assertJsonPath('code', 'error_failed');
        $errors = $response->json('data');

        $this->assertArrayHasKey('quantity', $errors);
        $this->assertArrayHasKey('unit_cost', $errors);
    }

    public function test_store_validates_exists_constraints_for_foreign_keys(): void
    {
        $response = $this->postJson('/api/inventory-openings', $this->baseStorePayload([
            'warehouse_id' => 999999,
            'product_id' => 999999,
            'unit_id' => 999999,
        ]));

        $response->assertStatus(422)->assertJsonPath('code', 'error_failed');
        $errors = $response->json('data');

        $this->assertArrayHasKey('warehouse_id', $errors);
        $this->assertArrayHasKey('product_id', $errors);
    }

    public function test_update_unique_check_allows_updating_same_record_without_conflict(): void
    {
        $opening = $this->createInventoryOpening();

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $opening->warehouse_id,
            'product_id' => $opening->product_id,
            'product_name' => $opening->product_name,
            'unit_id' => $opening->unit_id,
            'unit_name' => $opening->unit_name,
            'opening_date' => '2026-04-24',
            'quantity' => 2,
            'unit_cost' => 100,
        ])->assertOk();
    }

    public function test_update_unique_check_rejects_when_switching_to_existing_opening_combination(): void
    {
        $firstOpening = $this->createInventoryOpening([
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
        ]);

        $anotherProduct = $this->createProduct('SKU-IO-003', 'San pham 3');
        $secondOpening = $this->createInventoryOpening([
            'product_id' => $anotherProduct->id,
            'product_name' => $anotherProduct->name,
        ]);

        $this->putJson("/api/inventory-openings/{$secondOpening->id}", [
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'opening_date' => '2026-04-25',
            'quantity' => 1,
            'unit_cost' => 10,
        ])->assertStatus(422);
    }

    public function test_failed_inventory_job_recovers_and_reprocessing_after_commit_is_idempotent(): void
    {
        $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);
        $document = $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: WarehouseDocument::STATUS_CONFIRMED,
            documentDate: '2026-04-24',
        );
        $document->approved_by = $this->owner->id;
        $document->inventory_status = 'failed';
        $document->inventory_error = 'previous attempt failed';
        $document->save();

        $job = new ProcessWarehouseDocumentInventory($document->id);
        $job->handle(
            app(WarehouseDocumentRepository::class),
            app(InventoryOpeningRepository::class),
            app(InventoryStockRepository::class),
            app(InventoryStockMovementRepository::class),
        );

        $this->assertDatabaseHas('warehouse_documents', [
            'id' => $document->id,
            'inventory_status' => 'completed',
            'inventory_processing_token' => null,
        ]);
        $this->assertDatabaseCount('inventory_stock_movements', 2);

        $job->handle(
            app(WarehouseDocumentRepository::class),
            app(InventoryOpeningRepository::class),
            app(InventoryStockRepository::class),
            app(InventoryStockMovementRepository::class),
        );

        $this->assertDatabaseCount('inventory_stock_movements', 2);
    }

    public function test_import_processing_bootstraps_missing_stock_before_creating_movement(): void
    {
        $document = $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: WarehouseDocument::STATUS_CONFIRMED,
            documentDate: '2026-04-24',
        );
        $document->inventory_status = 'pending';
        $document->save();

        (new ProcessWarehouseDocumentInventory($document->id))->handle(
            app(WarehouseDocumentRepository::class),
            app(InventoryOpeningRepository::class),
            app(InventoryStockRepository::class),
            app(InventoryStockMovementRepository::class),
        );

        $stock = InventoryStock::query()->where([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
        ])->firstOrFail();
        $movement = InventoryStockMovement::query()->where([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
        ])->firstOrFail();

        $this->assertEqualsWithDelta(
            (float) $movement->quantity_delta,
            (float) $stock->quantity_on_hand,
            0.0001,
        );
        $this->assertEqualsWithDelta(
            (float) $movement->value_delta,
            (float) $stock->inventory_value,
            0.0001,
        );
    }

    public function test_stale_processing_inventory_job_can_be_reclaimed(): void
    {
        $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);
        $document = $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: WarehouseDocument::STATUS_CONFIRMED,
            documentDate: '2026-04-24',
        );
        $document->approved_by = $this->owner->id;
        $document->inventory_status = 'processing';
        $document->inventory_processing_started_at = now()->subMinutes(30);
        $document->save();

        (new ProcessWarehouseDocumentInventory($document->id))->handle(
            app(WarehouseDocumentRepository::class),
            app(InventoryOpeningRepository::class),
            app(InventoryStockRepository::class),
            app(InventoryStockMovementRepository::class),
        );

        $this->assertDatabaseHas('warehouse_documents', [
            'id' => $document->id,
            'inventory_status' => 'completed',
        ]);
    }

    public function test_reclaimed_worker_token_cannot_complete_or_mark_failed_for_new_worker(): void
    {
        $document = $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: WarehouseDocument::STATUS_CONFIRMED,
            documentDate: '2026-04-24',
        );
        $document->inventory_status = 'pending';
        $document->save();

        $repository = app(WarehouseDocumentRepository::class);
        $workerAToken = $repository->claimInventoryProcessing($document->id);
        $this->assertNotNull($workerAToken);

        WarehouseDocument::query()
            ->whereKey($document->id)
            ->update(['inventory_processing_started_at' => now()->subMinutes(30)]);

        $workerBToken = $repository->claimInventoryProcessing($document->id);
        $this->assertNotNull($workerBToken);
        $this->assertNotSame($workerAToken, $workerBToken);

        $this->assertFalse(
            $repository->markInventoryProcessingFailed($document->id, $workerAToken)
        );
        $this->assertDatabaseHas('warehouse_documents', [
            'id' => $document->id,
            'inventory_status' => 'processing',
            'inventory_processing_token' => $workerBToken,
        ]);
    }

    public function test_failed_export_rolls_back_movement_and_can_be_recovered_after_stock_is_repaired(): void
    {
        $document = $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: WarehouseDocument::STATUS_CONFIRMED,
            documentDate: '2026-04-24',
        );
        $document->document_type = WarehouseDocument::TYPE_EXPORT;
        $document->approved_by = $this->owner->id;
        $document->inventory_status = 'pending';
        $document->save();

        $job = new ProcessWarehouseDocumentInventory($document->id);
        try {
            $job->handle(
                app(WarehouseDocumentRepository::class),
                app(InventoryOpeningRepository::class),
                app(InventoryStockRepository::class),
                app(InventoryStockMovementRepository::class),
            );
            $this->fail('Expected missing stock failure.');
        } catch (\LogicException) {
            // Expected: movement and status transition must be rolled back.
        }

        $this->assertDatabaseCount('inventory_stock_movements', 0);
        $this->assertDatabaseHas('warehouse_documents', [
            'id' => $document->id,
            'inventory_status' => 'failed',
        ]);

        InventoryStock::query()->create([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'quantity_on_hand' => 2,
            'inventory_value' => 200,
            'avg_unit_cost' => 100,
        ]);
        InventoryStockMovement::query()->create([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'unit_id' => $this->unit->id,
            'source_type' => InventoryStockMovement::SOURCE_INVENTORY_OPENING,
            'source_id' => 999999,
            'source_line_id' => 999999,
            'movement_type' => InventoryStockMovement::TYPE_OPENING,
            'movement_date' => '2026-04-23',
            'posted_at' => now(),
            'quantity_delta' => 2,
            'unit_cost' => 100,
            'value_delta' => 200,
            'created_by' => $this->owner->id,
        ]);
        $document->refresh();

        $job->handle(
            app(WarehouseDocumentRepository::class),
            app(InventoryOpeningRepository::class),
            app(InventoryStockRepository::class),
            app(InventoryStockMovementRepository::class),
        );

        $this->assertDatabaseHas('warehouse_documents', [
            'id' => $document->id,
            'inventory_status' => 'completed',
        ]);
        $this->assertDatabaseCount('inventory_stock_movements', 2);
    }

    public function test_cancellation_reverses_multiple_products_and_rebuilds_each_snapshot(): void
    {
        $secondProduct = $this->createProduct('SKU-IO-CANCEL-2', 'San pham cancel 2');
        $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);
        $this->createInventoryOpening([
            'product_id' => $secondProduct->id,
            'product_name' => $secondProduct->name,
            'quantity' => 8,
            'unit_cost' => 25,
        ]);

        $document = $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: WarehouseDocument::STATUS_CONFIRMED,
            documentDate: '2026-04-24',
        );
        $document->details()->create([
            'product_id' => $secondProduct->id,
            'product_name' => $secondProduct->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'quantity' => 2,
            'unit_price' => 40,
            'subtotal' => 80,
            'tax_rate' => 0,
            'tax_price' => 0,
            'total_price' => 80,
        ]);
        $document->approved_by = $this->owner->id;
        $document->inventory_status = 'pending';
        $document->save();

        (new ProcessWarehouseDocumentInventory($document->id))->handle(
            app(WarehouseDocumentRepository::class),
            app(InventoryOpeningRepository::class),
            app(InventoryStockRepository::class),
            app(InventoryStockMovementRepository::class),
        );

        $this->postJson("/api/warehouse-documents/{$document->id}/cancel")
            ->assertOk();

        $this->assertDatabaseCount('inventory_stock_movements', 6);
        foreach ([$this->product, $secondProduct] as $product) {
            $stock = InventoryStock::query()->where([
                'business_id' => $this->business->id,
                'warehouse_id' => $this->warehouse->id,
                'product_id' => $product->id,
            ])->firstOrFail();
            $aggregate = InventoryStockMovement::query()->where([
                'business_id' => $this->business->id,
                'warehouse_id' => $this->warehouse->id,
                'product_id' => $product->id,
            ]);

            $this->assertEqualsWithDelta(
                (float) $aggregate->sum('quantity_delta'),
                (float) $stock->quantity_on_hand,
                0.0001,
            );
            $this->assertEqualsWithDelta(
                (float) $aggregate->sum('value_delta'),
                (float) $stock->inventory_value,
                0.0001,
            );
        }
    }

    public function test_update_is_blocked_after_completed_warehouse_import_movement(): void
    {
        $opening = $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);
        $document = $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: WarehouseDocument::STATUS_CONFIRMED,
            documentDate: '2026-04-24',
        );
        $document->approved_by = $this->owner->id;
        $document->inventory_status = 'pending';
        $document->save();

        (new ProcessWarehouseDocumentInventory($document->id))->handle(
            app(WarehouseDocumentRepository::class),
            app(InventoryOpeningRepository::class),
            app(InventoryStockRepository::class),
            app(InventoryStockMovementRepository::class),
        );

        $this->assertDatabaseHas('inventory_stock_movements', [
            'source_type' => InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT,
            'source_id' => $document->id,
        ]);
        $this->putJson("/api/inventory-openings/{$opening->id}", $this->baseStorePayload([
            'quantity' => 11,
        ]))->assertStatus(422);
    }

    public function test_update_creates_compensating_and_replacement_movements_and_rebuilds_snapshot(): void
    {
        $opening = $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);

        $this->putJson("/api/inventory-openings/{$opening->id}", $this->baseStorePayload([
            'quantity' => 12,
            'unit_cost' => 60,
        ]))->assertOk();

        $movements = InventoryStockMovement::query()
            ->where('business_id', $this->business->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->orderBy('id')
            ->get();

        $this->assertCount(3, $movements);
        $this->assertSame([
            InventoryStockMovement::SOURCE_INVENTORY_OPENING,
            InventoryStockMovement::SOURCE_INVENTORY_OPENING_REVERSAL,
            InventoryStockMovement::SOURCE_INVENTORY_OPENING,
        ], $movements->pluck('source_type')->all());
        $this->assertEqualsWithDelta(12, (float) $movements->sum('quantity_delta'), 0.0001);
        $this->assertEqualsWithDelta(720, (float) $movements->sum('value_delta'), 0.0001);

        $stock = InventoryStock::query()
            ->where('business_id', $this->business->id)
            ->where('warehouse_id', $this->warehouse->id)
            ->where('product_id', $this->product->id)
            ->firstOrFail();

        $this->assertEqualsWithDelta(12, (float) $stock->quantity_on_hand, 0.0001);
        $this->assertEqualsWithDelta(720, (float) $stock->inventory_value, 0.0001);
        $this->assertEqualsWithDelta(60, (float) $stock->avg_unit_cost, 0.0001);
    }

    public function test_multiple_updates_are_idempotent_against_the_current_opening_movement(): void
    {
        $opening = $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);

        $payload = $this->baseStorePayload([
            'quantity' => 12,
            'unit_cost' => 60,
        ]);
        $this->putJson("/api/inventory-openings/{$opening->id}", $payload)->assertOk();
        $secondPayload = $this->baseStorePayload([
            'quantity' => 14,
            'unit_cost' => 70,
        ]);
        $this->putJson("/api/inventory-openings/{$opening->id}", $secondPayload)->assertOk();
        $this->putJson("/api/inventory-openings/{$opening->id}", $secondPayload)->assertOk();

        $this->assertDatabaseCount('inventory_stock_movements', 5);
        $this->assertDatabaseHas('inventory_stock_movements', [
            'source_type' => InventoryStockMovement::SOURCE_INVENTORY_OPENING_REVERSAL,
            'source_id' => $opening->id,
            'source_line_id' => 3,
        ]);

        $stock = InventoryStock::query()->where([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
        ])->firstOrFail();
        $this->assertEqualsWithDelta(
            (float) InventoryStockMovement::query()->where([
                'business_id' => $this->business->id,
                'warehouse_id' => $this->warehouse->id,
                'product_id' => $this->product->id,
            ])->sum('quantity_delta'),
            (float) $stock->quantity_on_hand,
            0.0001,
        );
    }

    public function test_update_can_move_opening_to_an_unused_stock_key_without_breaking_ledger(): void
    {
        $opening = $this->createInventoryOpening([
            'quantity' => 10,
            'unit_cost' => 50,
        ]);
        $newWarehouse = $this->createWarehouse('Kho moi');
        $newProduct = $this->createProduct('SKU-IO-MOVED', 'San pham moi');

        $this->putJson("/api/inventory-openings/{$opening->id}", [
            'warehouse_id' => $newWarehouse->id,
            'product_id' => $newProduct->id,
            'product_name' => $newProduct->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'opening_date' => '2026-04-24',
            'quantity' => 4,
            'unit_cost' => 75,
        ])->assertOk();

        $oldStock = InventoryStock::query()->where([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
        ])->firstOrFail();
        $newStock = InventoryStock::query()->where([
            'business_id' => $this->business->id,
            'warehouse_id' => $newWarehouse->id,
            'product_id' => $newProduct->id,
        ])->firstOrFail();

        $this->assertEqualsWithDelta(0, (float) $oldStock->quantity_on_hand, 0.0001);
        $this->assertEqualsWithDelta(0, (float) $oldStock->inventory_value, 0.0001);
        $this->assertEqualsWithDelta(4, (float) $newStock->quantity_on_hand, 0.0001);
        $this->assertEqualsWithDelta(300, (float) $newStock->inventory_value, 0.0001);
    }

    public function test_update_is_blocked_by_any_warehouse_movement_even_if_document_is_cancelled(): void
    {
        $opening = $this->createInventoryOpening();
        $document = $this->createWarehouseDocumentWithSingleDetail(
            business: $this->business,
            warehouse: $this->warehouse,
            product: $this->product,
            unit: $this->unit,
            user: $this->owner,
            status: WarehouseDocument::STATUS_CANCELLED,
            documentDate: '2026-04-24',
        );

        InventoryStockMovement::query()->create([
            'business_id' => $this->business->id,
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'unit_id' => $this->unit->id,
            'source_type' => InventoryStockMovement::SOURCE_WAREHOUSE_DOCUMENT,
            'source_id' => $document->id,
            'source_line_id' => $document->details()->first()->id,
            'movement_type' => InventoryStockMovement::TYPE_IMPORT,
            'movement_date' => '2026-04-24',
            'posted_at' => now(),
            'quantity_delta' => 1,
            'unit_cost' => 100,
            'value_delta' => 100,
            'created_by' => $this->owner->id,
        ]);

        $this->putJson("/api/inventory-openings/{$opening->id}", $this->baseStorePayload([
            'quantity' => 3,
        ]))->assertStatus(422);
    }

    public function test_pending_and_processing_documents_without_movements_do_not_block_update(): void
    {
        foreach (['pending', 'processing'] as $status) {
            $opening = $this->createInventoryOpening([
                'product_id' => $this->createProduct('SKU-IO-'.$status, 'Product '.$status)->id,
                'product_name' => 'Product '.$status,
            ]);
            $document = $this->createWarehouseDocumentWithSingleDetail(
                business: $this->business,
                warehouse: $this->warehouse,
                product: $opening->product,
                unit: $this->unit,
                user: $this->owner,
                status: WarehouseDocument::STATUS_CONFIRMED,
                documentDate: '2026-04-24',
            );
            $document->inventory_status = $status;
            $document->save();
            $this->assertDatabaseHas('warehouse_documents', [
                'id' => $document->id,
                'inventory_status' => $status,
            ]);

            $this->putJson("/api/inventory-openings/{$opening->id}", [
                'warehouse_id' => $this->warehouse->id,
                'product_id' => $opening->product_id,
                'product_name' => $opening->product_name,
                'unit_id' => $this->unit->id,
                'unit_name' => $this->unit->name,
                'opening_date' => '2026-04-23',
                'quantity' => 3,
                'unit_cost' => 100,
            ])->assertOk();
        }
    }

    public function test_index_supports_filters_and_groups_by_warehouse(): void
    {
        $warehouse2 = $this->createWarehouse('Kho 2');
        $product2 = $this->createProduct('SKU-IO-004', 'San pham 4');

        $first = $this->createInventoryOpening([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'opening_date' => '2026-04-10',
        ]);
        $second = $this->createInventoryOpening([
            'warehouse_id' => $warehouse2->id,
            'product_id' => $product2->id,
            'product_name' => $product2->name,
            'opening_date' => '2026-04-20',
        ]);
        $third = $this->createInventoryOpening([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $product2->id,
            'product_name' => $product2->name,
            'opening_date' => '2026-04-30',
        ]);

        $this->getJson('/api/inventory-openings')
            ->assertOk()
            ->assertJsonPath('data.items.0.warehouse_id', $this->warehouse->id)
            ->assertJsonPath('data.items.1.warehouse_id', $warehouse2->id)
            ->assertJsonPath('data.items.0.details.0.id', $first->id)
            ->assertJsonPath('data.items.1.details.0.id', $second->id);

        $this->getJson('/api/inventory-openings?warehouse_id='.$this->warehouse->id)
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $this->getJson('/api/inventory-openings?product_id='.$product2->id)
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        $this->getJson('/api/inventory-openings?keyword=San%20pham%204')
            ->assertOk()
            ->assertJsonPath('data.total', 2);

        $this->getJson('/api/inventory-openings?opening_date_from=2026-04-15&opening_date_to=2026-04-25')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.items.0.details.0.id', $second->id);
    }

    public function test_show_returns_record_for_current_business(): void
    {
        $opening = $this->createInventoryOpening();

        $this->getJson('/api/inventory-openings/'.$opening->id)
            ->assertOk()
            ->assertJsonPath('data.id', $opening->id)
            ->assertJsonPath('data.business_id', $this->business->id);
    }

    public function test_show_does_not_return_record_of_other_business(): void
    {
        $foreignBusiness = $this->createForeignBusinessBundle();
        $foreignOpening = InventoryOpening::query()->create([
            'business_id' => $foreignBusiness['business']->id,
            'warehouse_id' => $foreignBusiness['warehouse']->id,
            'product_id' => $foreignBusiness['product']->id,
            'product_name' => $foreignBusiness['product']->name,
            'unit_id' => $foreignBusiness['unit']->id,
            'unit_name' => $foreignBusiness['unit']->name,
            'opening_date' => '2026-04-22',
            'quantity' => 1,
            'unit_cost' => 10,
            'total_cost' => 10,
            'created_by' => $this->owner->id,
        ]);

        $this->getJson('/api/inventory-openings/'.$foreignOpening->id)
            ->assertStatus(404);
    }

    public function test_show_response_contains_expected_transformer_fields(): void
    {
        $opening = $this->createInventoryOpening();

        $response = $this->getJson('/api/inventory-openings/'.$opening->id);
        $response->assertOk();

        $data = $response->json('data');
        $this->assertIsArray($data);

        foreach ([
            'id',
            'business_id',
            'warehouse_id',
            'product_id',
            'product_name',
            'unit_id',
            'unit_name',
            'opening_date',
            'quantity',
            'unit_cost',
            'total_cost',
            'note',
            'created_by',
            'updated_by',
            'created_at',
            'updated_at',
        ] as $key) {
            $this->assertArrayHasKey($key, $data);
        }
    }

    protected function baseStorePayload(array $overrides = []): array
    {
        return array_replace_recursive([
            'warehouse_id' => $this->warehouse->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'unit_id' => $this->unit->id,
            'unit_name' => $this->unit->name,
            'opening_date' => '2026-04-22',
            'quantity' => 2,
            'unit_cost' => 100,
            'note' => 'Ton dau ky',
        ], $overrides);
    }

    protected function createInventoryOpening(array $overrides = []): InventoryOpening
    {
        $payload = $this->baseStorePayload($overrides);

        $this->postJson('/api/inventory-openings', $payload)->assertOk();

        return InventoryOpening::query()
            ->where('business_id', $this->business->id)
            ->where('warehouse_id', $payload['warehouse_id'])
            ->where('product_id', $payload['product_id'])
            ->firstOrFail();
    }

    protected function createWarehouse(string $name): Warehouse
    {
        return Warehouse::query()->create([
            'business_id' => $this->business->id,
            'name' => $name,
            'is_active' => true,
        ]);
    }

    protected function createProduct(string $sku, string $name): Product
    {
        return Product::query()->create([
            'business_id' => $this->business->id,
            'unit_id' => $this->unit->id,
            'sku' => $sku,
            'name' => $name,
            'product_type' => 'simple',
            'track_inventory' => true,
            'cost_price' => 10000,
            'sale_price' => 15000,
            'is_active' => true,
        ]);
    }

    protected function createWarehouseDocumentWithSingleDetail(
        Business $business,
        Warehouse $warehouse,
        Product $product,
        Unit $unit,
        User $user,
        string $status,
        string $documentDate,
    ): WarehouseDocument {
        $document = WarehouseDocument::query()->create([
            'business_id' => $business->id,
            'document_type' => 'import',
            'warehouse_id' => $warehouse->id,
            'document_date' => $documentDate,
            'status' => $status,
            'reference_code' => null,
            'subtotal_amount' => 100,
            'tax_amount' => 0,
            'total_amount' => 100,
            'created_by' => $user->id,
        ]);

        $document->details()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'unit_id' => $unit->id,
            'unit_name' => $unit->name,
            'quantity' => 1,
            'unit_price' => 100,
            'subtotal' => 100,
            'tax_rate' => 0,
            'tax_price' => 0,
            'total_price' => 100,
            'note' => null,
        ]);

        return $document;
    }

    /**
     * @return array{business: Business, warehouse: Warehouse, unit: Unit, product: Product}
     */
    protected function createForeignBusinessBundle(): array
    {
        $foreignBusiness = Business::query()->create([
            'code' => 'inventory-opening-foreign',
            'name' => 'Inventory Opening Foreign',
            'email' => 'owner@inventory-opening-foreign.local',
            'status' => 'active',
            'currency_code' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        $foreignUnit = Unit::query()->create([
            'business_id' => $foreignBusiness->id,
            'name' => 'Foreign Unit',
            'is_active' => true,
        ]);

        $foreignWarehouse = Warehouse::query()->create([
            'business_id' => $foreignBusiness->id,
            'name' => 'Foreign Warehouse',
            'is_active' => true,
        ]);

        $foreignProduct = Product::query()->create([
            'business_id' => $foreignBusiness->id,
            'unit_id' => $foreignUnit->id,
            'sku' => 'SKU-IO-FOREIGN',
            'name' => 'Foreign Product',
            'product_type' => 'simple',
            'track_inventory' => true,
            'cost_price' => 8000,
            'sale_price' => 12000,
            'is_active' => true,
        ]);

        return [
            'business' => $foreignBusiness,
            'warehouse' => $foreignWarehouse,
            'unit' => $foreignUnit,
            'product' => $foreignProduct,
        ];
    }
}
