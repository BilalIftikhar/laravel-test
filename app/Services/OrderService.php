<?php

namespace App\Services;

use App\Models\Affiliate;
use App\Models\Merchant;
use App\Models\Order;

class OrderService
{
    public function __construct(
        protected AffiliateService $affiliateService
    ) {}

    /**
     * Process an order and log any commissions.
     * This should create a new affiliate if the customer_email is not already associated with one.
     * This method should also ignore duplicates based on order_id.
     *
     * @param  array{order_id: string, subtotal_price: float, merchant_domain: string, discount_code: string, customer_email: string, customer_name: string} $data
     * @return void
     */
    public function processOrder(array $data): void
    {
        // 1) Skip duplicates
        if (Order::where('external_order_id', $data['order_id'])->exists()) {
            return;
        }

        // 2) Resolve merchant
        $merchant = Merchant::where('domain', $data['merchant_domain'])->first();
        if (!$merchant) {
            return;
        }

        // 3) Ensure the customer is registered (SIDE-EFFECT ONLY).
        //    Do not rely on the return value here (it may be a Mockery double in tests).
        $this->affiliateService->register(
            $merchant,
            $data['customer_email'],
            $data['customer_name'],
            0.1
        );

        // 4) Resolve the affiliate used for commission by discount code
        $affiliate = Affiliate::where('merchant_id', $merchant->id)
            ->where('discount_code', $data['discount_code'])
            ->first();

        // 5) Compute commission safely if affiliate exists
        $commissionRate = $affiliate?->commission_rate ?? 0;
        $commissionOwed = $data['subtotal_price'] * $commissionRate;

        // 6) Create the order
        $order = new Order();
        $order->merchant_id = $merchant->id;
        $order->affiliate_id = $affiliate?->id;
        $order->subtotal = $data['subtotal_price'];
        $order->commission_owed = $commissionOwed;
        $order->external_order_id = $data['order_id'];
        $order->customer_email = $data['customer_email'];
        $order->customer_name = $data['customer_name'];
        $order->discount_code = $data['discount_code'];
        $order->save();
    }
}
