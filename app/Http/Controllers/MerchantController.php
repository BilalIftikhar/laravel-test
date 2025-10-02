<?php

namespace App\Http\Controllers;

use App\Models\Merchant;
use App\Models\Order;
use App\Services\MerchantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class MerchantController extends Controller
{
    public function __construct(
        MerchantService $merchantService
    ) {}

    /**
     * Useful order statistics for the merchant API.
     *
     * @param Request $request Will include a from and to date
     * @return JsonResponse {count, commissions_owed, revenue}
     */
    public function orderStats(Request $request): JsonResponse
    {
        // Resolve the merchant for the authenticated user
        $user = $request->user();
        $merchant = Merchant::where('user_id', $user->id)->firstOrFail();

        // Parse the requested date range
        $from = $request->input('from');
        $to   = $request->input('to');

        $from = $from ? Carbon::parse($from) : Carbon::minValue();
        $to   = $to   ? Carbon::parse($to)   : Carbon::now();

        // Base query for the merchant within the date window (inclusive)
        $base = Order::query()
            ->where('merchant_id', $merchant->id)
            ->whereBetween('created_at', [$from, $to]);

        $count = (clone $base)->count();
        $revenue = (clone $base)->sum('subtotal');
        $commissionsOwed = (clone $base)
            ->whereNotNull('affiliate_id')
            ->sum('commission_owed');

        return response()->json([
            'count' => $count,
            'revenue' => $revenue,
            'commissions_owed' => $commissionsOwed,
        ]);
    }
}
