<?php

namespace Tests\Feature;

use App\Models\Business;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithBusinessApi;
use Tests\TestCase;

class HighSeveritySecurityRegressionTest extends TestCase
{
    use InteractsWithBusinessApi;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disableJwtMiddleware();
    }

    public function test_permissions_are_evaluated_against_the_requested_business(): void
    {
        $businessA = $this->createBusiness('security-a');
        $businessB = $this->createBusiness('security-b');
        $user = $this->createUser('owner-a@example.test');
        $membershipA = $this->attachUserToBusiness($user, $businessA->id);
        $this->attachUserToBusiness($user, $businessB->id, role: 'staff', isOwner: false);

        $this->actingAsBusinessUser($user);
        app()->instance('jwt_active_membership', $membershipA);
        app()->instance('jwt_business_id', $businessA->id);

        $this->getJson("/api/users?business_id={$businessB->id}")
            ->assertForbidden();
    }

    public function test_a_valid_business_switch_uses_the_target_membership(): void
    {
        $businessA = $this->createBusiness('switch-a');
        $businessB = $this->createBusiness('switch-b');
        $user = $this->createUser('switch@example.test');
        $membershipA = $this->attachUserToBusiness($user, $businessA->id);
        $this->attachUserToBusiness($user, $businessB->id, role: 'manager', isOwner: false);

        $this->actingAsBusinessUser($user);
        app()->instance('jwt_active_membership', $membershipA);
        app()->instance('jwt_business_id', $businessA->id);

        $this->getJson("/api/users?business_id={$businessB->id}")
            ->assertOk();
    }

    public function test_a_fake_business_id_is_rejected(): void
    {
        $business = $this->createBusiness('fake-business');
        $user = $this->createUser('fake-business@example.test');
        $this->attachUserToBusiness($user, $business->id);
        $this->actingAsBusinessUser($user);

        $this->getJson('/api/users?business_id=999999')
            ->assertStatus(422);
    }

    public function test_manager_cannot_assign_owner_through_normal_user_endpoints(): void
    {
        $business = $this->createBusiness('manager-owner');
        $manager = $this->createUser('manager-owner@example.test');
        $this->attachUserToBusiness($manager, $business->id, role: 'manager', isOwner: false);
        $this->actingAsBusinessUser($manager);

        $this->postJson('/api/users', [
            'name' => 'New Owner',
            'email' => 'new-owner@example.test',
            'password' => 'secret123',
            'role' => 'owner',
            'is_owner' => true,
        ])->assertStatus(422);

        $target = $this->createUser('target@example.test');
        $this->attachUserToBusiness($target, $business->id, role: 'staff', isOwner: false);

        $this->putJson("/api/users/{$target->id}", [
            'role' => 'manager',
            'is_owner' => true,
        ])->assertStatus(422);

        $this->assertDatabaseHas('business_users', [
            'business_id' => $business->id,
            'user_id' => $target->id,
            'role' => 'staff',
            'is_owner' => false,
        ]);
    }

    public function test_only_an_owner_can_grant_ownership_and_cannot_revoke_themselves(): void
    {
        $business = $this->createBusiness('ownership-policy');
        $owner = $this->createUser('policy-owner@example.test');
        $manager = $this->createUser('policy-manager@example.test');
        $target = $this->createUser('policy-target@example.test');
        $this->attachUserToBusiness($owner, $business->id);
        $this->attachUserToBusiness($manager, $business->id, role: 'manager', isOwner: false);
        $this->attachUserToBusiness($target, $business->id, role: 'staff', isOwner: false);

        $this->actingAsBusinessUser($manager);
        $this->patchJson("/api/users/{$target->id}/ownership", [
            'is_owner' => true,
        ])->assertForbidden();

        $this->actingAsBusinessUser($owner);
        $this->patchJson("/api/users/{$target->id}/ownership", [
            'is_owner' => true,
        ])->assertOk();

        $this->patchJson("/api/users/{$owner->id}/ownership", [
            'is_owner' => false,
        ])->assertForbidden();

        $this->assertDatabaseHas('business_users', [
            'business_id' => $business->id,
            'user_id' => $target->id,
            'role' => 'owner',
            'is_owner' => true,
        ]);
    }

    public function test_warehouse_document_update_rejects_foreign_references(): void
    {
        $businessA = $this->createBusiness('document-a');
        $businessB = $this->createBusiness('document-b');
        $owner = $this->createUser('document-owner@example.test');
        $this->attachUserToBusiness($owner, $businessA->id);
        $this->actingAsBusinessUser($owner);

        $local = $this->createInventoryBundle($businessA, 'LOCAL');
        $foreign = $this->createInventoryBundle($businessB, 'FOREIGN');
        $foreignApprover = $this->createUser('foreign-approver@example.test');
        $this->attachUserToBusiness($foreignApprover, $businessB->id);

        $document = WarehouseDocument::query()->create([
            'business_id' => $businessA->id,
            'document_type' => WarehouseDocument::TYPE_IMPORT,
            'warehouse_id' => $local['warehouse']->id,
            'document_date' => '2026-12-25',
            'status' => WarehouseDocument::STATUS_DRAFT,
            'created_by' => $owner->id,
        ]);
        $foreignDocument = WarehouseDocument::query()->create([
            'business_id' => $businessB->id,
            'document_type' => WarehouseDocument::TYPE_IMPORT,
            'warehouse_id' => $foreign['warehouse']->id,
            'document_date' => '2026-12-25',
            'status' => WarehouseDocument::STATUS_DRAFT,
            'created_by' => $owner->id,
        ]);

        $this->putJson("/api/warehouse-documents/{$foreignDocument->id}", [
            'warehouse_id' => $local['warehouse']->id,
        ])->assertNotFound();

        $this->postJson('/api/warehouse-documents', [
            'document_type' => WarehouseDocument::TYPE_IMPORT,
            'warehouse_id' => $local['warehouse']->id,
            'document_date' => '2026-12-25',
            'approved_by' => $foreignApprover->id,
        ])->assertStatus(422);

        $base = [
            'document_date' => '2026-12-25',
            'status' => WarehouseDocument::STATUS_DRAFT,
            'details' => [[
                'product_id' => $foreign['product']->id,
                'unit_id' => $local['unit']->id,
                'quantity' => 1,
                'unit_price' => 100,
            ]],
        ];

        $this->putJson("/api/warehouse-documents/{$document->id}", [
            ...$base,
            'warehouse_id' => $foreign['warehouse']->id,
        ])->assertStatus(422);

        $this->putJson("/api/warehouse-documents/{$document->id}", [
            ...$base,
            'warehouse_id' => $local['warehouse']->id,
        ])->assertStatus(422);

        $this->putJson("/api/warehouse-documents/{$document->id}", [
            'warehouse_id' => $local['warehouse']->id,
            'details' => [[
                'product_id' => $local['product']->id,
                'unit_id' => $foreign['unit']->id,
                'quantity' => 1,
                'unit_price' => 100,
            ]],
        ])->assertStatus(422);
    }

    public function test_valid_same_tenant_document_update_still_succeeds(): void
    {
        $business = $this->createBusiness('document-valid');
        $owner = $this->createUser('document-valid@example.test');
        $this->attachUserToBusiness($owner, $business->id);
        $this->actingAsBusinessUser($owner);
        $bundle = $this->createInventoryBundle($business, 'VALID');

        $document = WarehouseDocument::query()->create([
            'business_id' => $business->id,
            'document_type' => WarehouseDocument::TYPE_IMPORT,
            'warehouse_id' => $bundle['warehouse']->id,
            'document_date' => '2026-12-25',
            'status' => WarehouseDocument::STATUS_DRAFT,
            'created_by' => $owner->id,
        ]);

        $this->putJson("/api/warehouse-documents/{$document->id}", [
            'warehouse_id' => $bundle['warehouse']->id,
            'details' => [[
                'product_id' => $bundle['product']->id,
                'product_name' => $bundle['product']->name,
                'unit_id' => $bundle['unit']->id,
                'unit_name' => $bundle['unit']->name,
                'quantity' => 1,
                'unit_price' => 100,
            ]],
        ])->assertOk();
    }

    protected function createBusiness(string $code): Business
    {
        return Business::query()->create([
            'code' => $code,
            'name' => strtoupper($code),
            'email' => "{$code}@example.test",
            'status' => 'active',
            'currency_code' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);
    }

    protected function createUser(string $email): User
    {
        return User::query()->create([
            'name' => $email,
            'email' => $email,
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
    }

    /**
     * @return array{warehouse: Warehouse, unit: Unit, product: Product}
     */
    protected function createInventoryBundle(Business $business, string $suffix): array
    {
        $unit = Unit::query()->create([
            'business_id' => $business->id,
            'name' => "Unit {$suffix}",
            'is_active' => true,
        ]);
        $warehouse = Warehouse::query()->create([
            'business_id' => $business->id,
            'name' => "Warehouse {$suffix}",
            'is_active' => true,
        ]);
        $product = Product::query()->create([
            'business_id' => $business->id,
            'unit_id' => $unit->id,
            'sku' => "SKU-{$suffix}",
            'name' => "Product {$suffix}",
            'product_type' => 'simple',
            'track_inventory' => true,
            'cost_price' => 100,
            'sale_price' => 150,
            'is_active' => true,
        ]);

        return compact('warehouse', 'unit', 'product');
    }
}
