<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Trade;
use App\Models\Asset;
use App\Models\User;
use App\Events\OrderMatched;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderMatchingService
{
    const COMMISSION_RATE = 0.015;

    public function placeOrder($userId, $symbol, $side, $price, $amount)
    {
        return DB::transaction(function () use ($userId, $symbol, $side, $price, $amount) {
            $user = User::lockForUpdate()->findOrFail($userId);

            if ($side === 'buy') {
                $requiredBalance = bcmul($price, $amount, 8);

                if (bccomp($user->balance, $requiredBalance, 8) < 0) {
                    throw new \Exception('Insufficient balance');
                }

                $user->balance = bcsub($user->balance, $requiredBalance, 8);
                $user->save();
            } else {
                $asset = Asset::lockForUpdate()
                    ->where('user_id', $userId)
                    ->where('symbol', $symbol)
                    ->first();

                if (!$asset || bccomp($asset->amount, $amount, 8) < 0) {
                    throw new \Exception('Insufficient asset amount');
                }

                $asset->amount = bcsub($asset->amount, $amount, 8);
                $asset->locked_amount = bcadd($asset->locked_amount, $amount, 8);
                $asset->save();
            }

            $order = Order::create([
                'user_id' => $userId,
                'symbol' => $symbol,
                'side' => $side,
                'price' => $price,
                'amount' => $amount,
                'status' => Order::STATUS_OPEN,
            ]);

            $this->matchOrder($order);

            return $order->fresh();
        });
    }

    public function matchOrder(Order $order)
    {
        DB::transaction(function () use ($order) {
            $order = Order::lockForUpdate()->find($order->id);

            if ($order->status !== Order::STATUS_OPEN) {
                return;
            }

            if ($order->side === 'buy') {
                $matchingOrder = Order::lockForUpdate()
                    ->open()
                    ->symbol($order->symbol)
                    ->sell()
                    ->where('price', '<=', $order->price)
                    ->orderBy('price', 'asc')
                    ->orderBy('created_at', 'asc')
                    ->first();
            } else {
                $matchingOrder = Order::lockForUpdate()
                    ->open()
                    ->symbol($order->symbol)
                    ->buy()
                    ->where('price', '>=', $order->price)
                    ->orderBy('price', 'desc')
                    ->orderBy('created_at', 'asc')
                    ->first();
            }

            if (!$matchingOrder) {
                return;
            }

            $this->executeTrade($order, $matchingOrder);
        });
    }

    protected function executeTrade(Order $order1, Order $order2)
    {
        $buyOrder = $order1->side === 'buy' ? $order1 : $order2;
        $sellOrder = $order1->side === 'sell' ? $order1 : $order2;

        $matchPrice = $sellOrder->price;
        $matchAmount = $buyOrder->amount;

        $total = bcmul($matchPrice, $matchAmount, 8);
        $commission = bcmul($total, self::COMMISSION_RATE, 8);

        $buyer = User::lockForUpdate()->find($buyOrder->user_id);
        $seller = User::lockForUpdate()->find($sellOrder->user_id);

        $sellerAsset = Asset::lockForUpdate()
            ->firstOrCreate(
                ['user_id' => $seller->id, 'symbol' => $sellOrder->symbol],
                ['amount' => '0', 'locked_amount' => '0']
            );

        $buyerAsset = Asset::lockForUpdate()
            ->firstOrCreate(
                ['user_id' => $buyer->id, 'symbol' => $buyOrder->symbol],
                ['amount' => '0', 'locked_amount' => '0']
            );

        $sellerAsset->locked_amount = bcsub($sellerAsset->locked_amount, $matchAmount, 8);
        $sellerAsset->save();

        $sellerReceives = bcsub($total, $commission, 8);
        $seller->balance = bcadd($seller->balance, $sellerReceives, 8);
        $seller->save();

        $buyerAsset->amount = bcadd($buyerAsset->amount, $matchAmount, 8);
        $buyerAsset->save();

        $buyOrder->status = Order::STATUS_FILLED;
        $buyOrder->save();

        $sellOrder->status = Order::STATUS_FILLED;
        $sellOrder->save();

        $trade = Trade::create([
            'buy_order_id' => $buyOrder->id,
            'sell_order_id' => $sellOrder->id,
            'buyer_id' => $buyer->id,
            'seller_id' => $seller->id,
            'symbol' => $buyOrder->symbol,
            'price' => $matchPrice,
            'amount' => $matchAmount,
            'total' => $total,
            'commission' => $commission,
        ]);

        broadcast(new OrderMatched($trade, $buyer->id))->toOthers();
        broadcast(new OrderMatched($trade, $seller->id))->toOthers();
    }

    public function cancelOrder($orderId, $userId)
    {
        return DB::transaction(function () use ($orderId, $userId) {
            $order = Order::lockForUpdate()
                ->where('id', $orderId)
                ->where('user_id', $userId)
                ->where('status', Order::STATUS_OPEN)
                ->firstOrFail();

            $user = User::lockForUpdate()->find($userId);

            if ($order->side === 'buy') {
                $lockedAmount = bcmul($order->price, $order->amount, 8);
                $user->balance = bcadd($user->balance, $lockedAmount, 8);
                $user->save();
            } else {
                $asset = Asset::lockForUpdate()
                    ->where('user_id', $userId)
                    ->where('symbol', $order->symbol)
                    ->firstOrFail();

                $asset->locked_amount = bcsub($asset->locked_amount, $order->amount, 8);
                $asset->amount = bcadd($asset->amount, $order->amount, 8);
                $asset->save();
            }

            $order->status = Order::STATUS_CANCELLED;
            $order->save();

            return $order;
        });
    }
}
