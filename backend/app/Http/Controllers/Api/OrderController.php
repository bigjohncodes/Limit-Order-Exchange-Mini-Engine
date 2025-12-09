<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderMatchingService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    protected $orderMatchingService;

    public function __construct(OrderMatchingService $orderMatchingService)
    {
        $this->orderMatchingService = $orderMatchingService;
    }

    public function index(Request $request)
    {
        $symbol = $request->query('symbol');

        $orders = Order::with('user')
            ->open()
            ->when($symbol, function ($query) use ($symbol) {
                return $query->symbol($symbol);
            })
            ->orderBy('created_at', 'asc')
            ->get();

        $buyOrders = $orders->where('side', 'buy')->values();
        $sellOrders = $orders->where('side', 'sell')->values();

        return response()->json([
            'buy' => $buyOrders,
            'sell' => $sellOrders,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'symbol' => 'required|string|in:BTC,ETH',
            'side' => 'required|string|in:buy,sell',
            'price' => 'required|numeric|min:0.00000001',
            'amount' => 'required|numeric|min:0.00000001',
        ]);

        try {
            $order = $this->orderMatchingService->placeOrder(
                $request->user()->id,
                $request->symbol,
                $request->side,
                $request->price,
                $request->amount
            );

            return response()->json($order->load('user'), 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function cancel(Request $request, $id)
    {
        try {
            $order = $this->orderMatchingService->cancelOrder($id, $request->user()->id);

            return response()->json($order);
        } catch (\Exception $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    public function myOrders(Request $request)
    {
        $orders = Order::where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json($orders);
    }
}
