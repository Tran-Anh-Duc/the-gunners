<?php

namespace Tests\Feature;

use App\Helpers\JwtHelper;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\InteractsWithBusinessApi;
use Tests\TestCase;

class JwtTenantContextRegressionTest extends TestCase
{
    use InteractsWithBusinessApi;
    use RefreshDatabase;

    public function test_jwt_business_a_cannot_supply_business_b_and_keep_a_owner_permissions(): void
    {
        $businessA = Business::query()->create([
            'code' => 'jwt-context-a',
            'name' => 'JWT Context A',
            'email' => 'jwt-context-a@example.test',
            'status' => 'active',
            'currency_code' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);
        $businessB = Business::query()->create([
            'code' => 'jwt-context-b',
            'name' => 'JWT Context B',
            'email' => 'jwt-context-b@example.test',
            'status' => 'active',
            'currency_code' => 'VND',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ]);
        $user = User::query()->create([
            'name' => 'JWT Context User',
            'email' => 'jwt-context@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $this->attachUserToBusiness($user, $businessA->id);
        $this->attachUserToBusiness($user, $businessB->id, role: 'staff', isOwner: false);

        $token = JwtHelper::generateToken($user->fresh('businessMemberships'));

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson("/api/users?business_id={$businessB->id}")
            ->assertForbidden();
    }
}
