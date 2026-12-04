<?php

namespace App;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PermissionGrant
{
    public const REQUEST_TYPE = 'Create Purchase Orders';
    public const CREATE_PURCHASE_ORDERS = 'create-purchase-orders';
    public const VIEW_ADJUSTMENTS = 'view-stock-adjustment-records';

    public static function canCreatePurchaseOrders(User $user): bool
    {
        if (! $user->active) {
            return false;
        }
        if ($user->role === 'admin') {
            return true;
        }

        return $user->role === 'staff' && self::activePurchaseOrderGrants()->where('user_id', $user->id)->exists();
    }

    public static function activePurchaseOrderGrants(): Builder
    {
        return DB::table('permission_grants')->where('permission', self::CREATE_PURCHASE_ORDERS)
            ->whereNull('revoked_at')->whereNull('expires_at');
    }

    public static function grantPurchaseOrderCreation(object $request, int $reviewerId, ?string $note, CarbonInterface $approvedAt): void
    {
        if (! DB::table('users')->where('role', 'staff')->where('active', true)->lockForUpdate()->find($request->requester_id)) {
            throw ValidationException::withMessages(['status' => 'This permission can only be granted to active inventory staff.']);
        }
        if (self::activePurchaseOrderGrants()->where('user_id', $request->requester_id)->lockForUpdate()->first()) {
            throw ValidationException::withMessages(['status' => 'This staff member already has active purchase-order creation access.']);
        }

        DB::table('permission_grants')->insert([
            'request_id' => $request->id,
            'user_id' => $request->requester_id,
            'permission' => self::CREATE_PURCHASE_ORDERS,
            'approved_by' => $reviewerId,
            'approved_at' => $approvedAt,
            'decision_note' => $note,
        ]);
    }
}
