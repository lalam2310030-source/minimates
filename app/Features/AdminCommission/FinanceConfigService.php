<?php

namespace App\Features\AdminCommission;

use App\Features\AdminManagement\ManagementService;
use App\Features\Payments\Money;
use App\Models\PaymentOffer;
use App\Models\PaymentOfferRedemption;
use App\Models\PlatformCommissionSetting;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class FinanceConfigService
{
    public function commission(User $admin, array $data): void
    {
        ManagementService::authorize($admin);
        ManagementService::transaction(function () use ($admin, $data) {
            $current = PlatformCommissionSetting::latest('id')->lockForUpdate()->firstOrFail();
            ManagementService::expect((string) $current->id, (string) $data['expected_version']);
            $rate = Money::cents($data['rate']);
            if ($rate > 10000) {
                throw ValidationException::withMessages(['rate' => 'The demonstration rate must be between 0 and 100 percent.']);
            }
            $policy = new PlatformCommissionSetting;
            $policy->forceFill(['rate_bps' => $rate, 'reason' => $data['reason'], 'created_by' => $admin->id])->save();
            ManagementService::audit($admin, 'commission_policy_created', 'commission_policy', $policy->id, (string) $current->rate_bps, (string) $rate, $data['reason']);
        });
    }

    public function offer(User $admin, ?int $id, string $action, array $data): PaymentOffer
    {
        ManagementService::authorize($admin);

        return ManagementService::transaction(function () use ($admin, $id, $action, $data) {
            $offer = $id ? PaymentOffer::lockForUpdate()->findOrFail($id) : new PaymentOffer;
            if ($id) {
                ManagementService::expect((string) $offer->version, (string) $data['expected_version']);
            }
            $before = $offer->status ?? 'absent';
            $fieldsToAudit = ['title', 'code', 'eligible_method', 'discount_type', 'discount_value', 'maximum_discount', 'minimum_order', 'starts_at', 'ends_at', 'usage_limit', 'per_customer_limit', 'first_payment_only', 'funding_source', 'status', 'version'];
            $previousConfiguration = $id ? $offer->only($fieldsToAudit) : null;
            if (in_array($action, ['activate', 'deactivate'], true)) {
                $next = $action === 'activate' ? 'active' : 'inactive';
                if ($offer->status === $next || ($next === 'active' && ! $offer->ends_at->isFuture())) {
                    throw ValidationException::withMessages(['offer' => 'The offer is already in that state or has expired.']);
                }
                $offer->status = $next;
            } else {
                if ($id && ($offer->status !== 'inactive' || ! $offer->starts_at->isFuture() || PaymentOfferRedemption::where('offer_id', $id)->lockForUpdate()->first())) {
                    throw ValidationException::withMessages(['offer' => 'Only inactive, future, unused offers can be edited. Create a new offer to change published terms.']);
                }
                $value = Money::cents($data['discount_value']);
                $maximum = Money::cents($data['maximum_discount']);
                if ($value <= 0 || $maximum <= 0 || ($data['discount_type'] === 'percentage' && $value > 10000)) {
                    throw ValidationException::withMessages(['discount_value' => 'Use a positive amount or a percentage up to 100, with a positive maximum discount.']);
                }
                $fields = array_intersect_key($data, array_flip(['title', 'eligible_method', 'discount_type', 'starts_at', 'ends_at', 'usage_limit', 'per_customer_limit']));
                $offer->forceFill($fields + ['code' => strtoupper($data['code']), 'discount_value' => Money::decimal($value), 'maximum_discount' => Money::decimal($maximum), 'minimum_order' => Money::decimal(Money::cents($data['minimum_order'])), 'first_payment_only' => (bool) ($data['first_payment_only'] ?? false)]);
                if (! $id) {
                    $offer->forceFill(['status' => 'inactive', 'funding_source' => 'platform', 'created_by' => $admin->id]);
                }
            }
            $offer->version = ($offer->version ?? 0) + 1;
            $offer->save();
            ManagementService::audit($admin, 'offer_'.$action, 'payment_offer', $offer->id, $before, $offer->status, $data['reason'], ['previous_configuration' => $previousConfiguration, 'new_configuration' => $offer->only($fieldsToAudit)]);

            return $offer;
        });
    }
}
