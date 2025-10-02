<?php

namespace App\Services;

use App\Exceptions\AffiliateCreateException;
use App\Mail\AffiliateCreated;
use App\Models\Affiliate;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class AffiliateService
{
    public function __construct(
        protected ApiService $apiService
    ) {}

    /**
     * Create a new affiliate for the merchant with the given commission rate.
     *
     * @param  Merchant $merchant
     * @param  string $email
     * @param  string $name
     * @param  float $commissionRate
     * @return Affiliate
     */
    public function register(Merchant $merchant, string $email, string $name, float $commissionRate): Affiliate
    {
        // Check if email is already in use as merchant
        if (User::where('email', $email)->where('type', User::TYPE_MERCHANT)->exists()) {
            throw new AffiliateCreateException();
        }

        // Check if email is already in use as affiliate for this merchant
        $existingAffiliate = User::where('email', $email)->where('type', User::TYPE_AFFILIATE)
            ->whereHas('affiliate', function ($query) use ($merchant) {
                $query->where('merchant_id', $merchant->id);
            })->first();
            
        if ($existingAffiliate) {
            return $existingAffiliate->affiliate;
        }

        // Create or get user
        $user = User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'type' => User::TYPE_AFFILIATE
            ]
        );

        // Create discount code
        $discountData = $this->apiService->createDiscountCode($merchant);

        // Create affiliate
        $affiliate = $user->affiliate()->create([
            'merchant_id' => $merchant->id,
            'commission_rate' => $commissionRate,
            'discount_code' => $discountData['code']
        ]);

        // Send email
        Mail::send(new AffiliateCreated($affiliate));

        return $affiliate;
    }
}
