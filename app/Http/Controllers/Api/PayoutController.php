<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StorePayoutRequest;
use App\Services\Payouts\PayoutService;
use Illuminate\Http\JsonResponse;

class PayoutController extends Controller
{
    public function __invoke(StorePayoutRequest $request, PayoutService $payoutService): JsonResponse
    {
        $result = $payoutService->create(
            $request->validated(),
            $request->header('Authorization')
        );

        return response()->json($result, $result['meta']['http_status']);
    }
}
