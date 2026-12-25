<?php

namespace App\Support;

use App\Models\BusinessUser;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class BusinessContext
{
    /**
     * Resolve người dùng hiện tại từ request context.
     *
     * @return User|null
     *
     * Thứ tự ưu tiên:
     * 1. `jwt_user` do `JwtMiddleware` bind vào container;
     * 2. `auth()->user()` cho các trường hợp test hoặc script nội bộ.
     */
    public function currentUser(): ?User
    {
        // Ưu tiên user lấy từ JWT vì đây là nguồn đã đi qua xác thực token của API.
        if (app()->bound('jwt_user')) {
            /** @var User $user */
            $user = app('jwt_user');

            return $user;
        }

        return auth()->user();
    }

    /**
     * Resolve membership đang dùng trong request hiện tại.
     */
    public function currentMembership(): ?BusinessUser
    {
        $resolvedBusinessId = $this->requestBusinessId();

        if ($resolvedBusinessId !== null) {
            $user = $this->currentUser();

            if (! $user) {
                return null;
            }

            return $user->activeBusinessMemberships()
                ->where('business_id', $resolvedBusinessId)
                ->first();
        }

        if (app()->bound('jwt_active_membership')) {
            /** @var BusinessUser $membership */
            $membership = app('jwt_active_membership');

            return $membership;
        }

        $user = $this->currentUser();
        if (! $user) {
            return null;
        }

        if ($user->relationLoaded('activeBusinessMemberships')) {
            /** @var BusinessUser|null $membership */
            $membership = $user->activeBusinessMemberships->first();

            return $membership;
        }

        /** @var BusinessUser|null $membership */
        $membership = $user->activeBusinessMemberships()
            ->orderByDesc('is_owner')
            ->orderBy('id')
            ->first();

        return $membership;
    }

    /**
     * Resolve `business_id` dùng cho toàn bộ service layer.
     *
     * @param  int|null  $requestedBusinessId  `business_id` client gửi lên nếu có
     * @return int
     *
     * Luồng xử lý:
     * 1. Nếu đã đăng nhập và có gửi `business_id`, kiểm tra user có membership đang hoạt động hay không.
     * 2. Nếu đã đăng nhập nhưng không gửi `business_id`, lấy business đang hoạt động đầu tiên.
     * 3. Nếu không có user nhưng có `requestedBusinessId`, cho phép dùng trong test hoặc script nội bộ.
     * 4. Nếu vẫn không xác định được, ném `ValidationException`.
     */
    public function resolveBusinessId(?int $requestedBusinessId = null): int
    {
        $cachedBusinessId = $this->requestBusinessId();

        if ($cachedBusinessId !== null) {
            if ($requestedBusinessId !== null && $requestedBusinessId !== $cachedBusinessId) {
                throw ValidationException::withMessages([
                    'business_id' => 'Business context cannot change during a request.',
                ]);
            }

            return $cachedBusinessId;
        }

        /**
         * Đây là điểm trung tâm của cơ chế multi-tenant.
         *
         * Mọi request business-scoped đều nên đi qua đây để:
         * - xác nhận user hiện tại thực sự thuộc business được yêu cầu;
         * - hoặc tự suy ra business mặc định khi client không truyền lên.
         *
         * Cách gom logic này giúp controller, request và service không phải
         * tự lặp lại cùng một đoạn kiểm tra tenant ở nhiều nơi.
         */
        $user = $this->currentUser();
        $membership = $this->currentMembership();

        if ($membership) {
            $membershipBusinessId = (int) $membership->business_id;

            if ($requestedBusinessId === null || $requestedBusinessId === $membershipBusinessId) {
                return $this->setRequestBusinessId($membershipBusinessId);
            }
        }

        if ($user) {
            // Nếu client gửi rõ business_id thì bắt buộc user phải có quyền trong business đó.
            if ($requestedBusinessId !== null) {
                $hasAccess = $user->activeBusinessMemberships()
                    ->where('business_id', $requestedBusinessId)
                    ->exists();

                if (! $hasAccess) {
                    throw ValidationException::withMessages([
                        'business_id' => 'Business not found or inaccessible.',
                    ]);
                }

                return $this->setRequestBusinessId($requestedBusinessId);
            }

            // Không gửi business_id thì tự rơi về business active đầu tiên của user.
            $defaultBusinessId = $user->activeBusinessMemberships()->value('business_id');

            if ($defaultBusinessId !== null) {
                return $this->setRequestBusinessId((int) $defaultBusinessId);
            }
        }

        if ($requestedBusinessId !== null) {
            // Cho phép test hoặc script nội bộ đẩy business_id trực tiếp mà không cần user đăng nhập.
            return $this->setRequestBusinessId($requestedBusinessId);
        }

        throw ValidationException::withMessages([
            'business_id' => 'Business context is required.',
        ]);
    }

    protected function requestBusinessId(): ?int
    {
        if (! app()->bound('request')) {
            return null;
        }

        $request = app('request');
        $businessId = $request->attributes->get('business_context_id');

        return $businessId === null ? null : (int) $businessId;
    }

    protected function setRequestBusinessId(int $businessId): int
    {
        if (app()->bound('request')) {
            app('request')->attributes->set('business_context_id', $businessId);
        }

        return $businessId;
    }
}
