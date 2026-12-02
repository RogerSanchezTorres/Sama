<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReleaseExpiredRedsysReservations extends Command
{
    protected $signature = 'redsys:release-expired-reservations';
    protected $description = 'Libera el stock de pedidos Redsys pendientes con más de 60 minutos.';

    public function handle(): int
    {
        $expiredIds = Order::where('status', 'pending')
            ->where('stock_reserved', true)
            ->where('created_at', '<=', now()->subMinutes(15))
            ->orderBy('id')
            ->pluck('id');

        foreach ($expiredIds as $orderId) {
            DB::transaction(function () use ($orderId) {
                $order = Order::whereKey($orderId)->lockForUpdate()->first();

                // Revalidar dentro del bloqueo: un callback puede haber pagado ya.
                if (!$order || $order->status !== 'pending' || !(bool) $order->stock_reserved) {
                    return;
                }

                $order->load('orderProducts');

                foreach ($order->orderProducts as $line) {
                    $product = Product::whereKey($line->product_id)->lockForUpdate()->first();
                    if ($product) {
                        $product->stock = (int) ($product->stock ?? 0) + (int) $line->quantity;
                        $product->save();
                    }
                }

                $order->stock_reserved = false;
                $order->status = 'expired';
                $order->save();

                Log::warning('Reserva de stock Redsys caducada y liberada', [
                    'order_id' => $order->id,
                ]);
            });
        }

        $this->info('Reservas Redsys caducadas procesadas: ' . $expiredIds->count());
        return self::SUCCESS;
    }
}
