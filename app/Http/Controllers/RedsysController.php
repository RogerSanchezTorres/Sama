<?php

namespace App\Http\Controllers;

use App\Mail\OrderAdminNotification;
use App\Mail\OrderConfirmed;
use App\Models\Cart;
use App\Models\Order;
use App\Models\OrderProduct;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductComplementCartService;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Ssheduardo\Redsys\Facades\Redsys;

class RedsysController extends Controller
{
    public function index(ProductComplementCartService $complementCart)
    {
        $user = Auth::user();
        $orderDb = null;

        try {
            // Recalcula complementos y reserva stock dentro de una transacción.
            // Así el importe y las líneas del pedido quedan fijados antes de ir al TPV.
            $checkout = DB::transaction(function () use ($user, $complementCart) {
                $effective = $complementCart->recalculateAndPersist((int) $user->id);

                if (empty($effective)) {
                    throw new RuntimeException('El carrito está vacío.');
                }

                $productIds = array_map('intval', array_keys($effective));
                sort($productIds);

                // Bloqueo de filas de producto para impedir dos reservas simultáneas
                // que lean el mismo stock disponible.
                $products = Product::whereIn('id', $productIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id');

                foreach ($effective as $productId => $quantity) {
                    $product = $products->get((int) $productId);

                    if (!$product) {
                        throw new RuntimeException('Uno de los productos del carrito ya no existe.');
                    }

                    $available = (int) ($product->stock ?? 0);
                    if ($available < (int) $quantity) {
                        throw new RuntimeException(
                            'No hay stock suficiente de "' . $product->nombre_es . '". Disponible: '
                            . $available . '; necesario: ' . (int) $quantity . '.'
                        );
                    }
                }

                $cartRows = Cart::where('user_id', $user->id)
                    ->with('product')
                    ->orderBy('product_id')
                    ->lockForUpdate()
                    ->get();

                $cartRows = $cartRows->filter(fn ($row) => $row->product !== null)->values();
                if ($cartRows->isEmpty()) {
                    throw new RuntimeException('El carrito está vacío.');
                }

                $total = 0.0;
                $descriptionParts = [];
                $lines = [];
                $isProfessional = (int) $user->role_id === 2;

                foreach ($cartRows as $item) {
                    $product = $products->get((int) $item->product_id);
                    if (!$product) {
                        throw new RuntimeException('Uno de los productos del carrito ya no está disponible.');
                    }

                    $unitPrice = ($isProfessional && !is_null($product->precio_oferta_es))
                        ? (float) $product->precio_oferta_es
                        : (float) $product->precio_es;

                    $quantity = (int) $item->quantity;
                    $lineTotal = round($unitPrice * $quantity, 2);
                    $total += $lineTotal;
                    $descriptionParts[] = $product->nombre_es;

                    $lines[] = [
                        'product_id' => (int) $product->id,
                        'quantity' => $quantity,
                        'manual_quantity' => (int) ($item->manual_quantity ?? $item->quantity),
                        'price' => round($unitPrice, 2),
                    ];
                }

                $total = round($total, 2);
                if ($total <= 0) {
                    throw new RuntimeException('El importe del carrito no es válido.');
                }

                $order = Order::create([
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'status' => 'pending',
                    'total' => $total,
                ]);

                // Guardamos una fotografía del contenido y de los precios cobrados.
                // No se reconstruirá el pedido desde el carrito durante la notificación.
                foreach ($lines as $lineData) {
                    $line = new OrderProduct();
                    $line->order_id = $order->id;
                    $line->product_id = $lineData['product_id'];
                    $line->quantity = $lineData['quantity'];
                    $line->manual_quantity = $lineData['manual_quantity'];
                    $line->price = $lineData['price'];
                    $line->save();
                }

                // Reserva las existencias ahora. En un pago confirmado no se volverán
                // a descontar; si el TPV lo rechaza, se devolverán en notify().
                foreach ($effective as $productId => $quantity) {
                    $product = $products->get((int) $productId);
                    $product->stock = (int) $product->stock - (int) $quantity;
                    $product->save();
                }

                $order->stock_reserved = true;
                $order->save();

                return [
                    'order' => $order,
                    'total' => $total,
                    'description' => implode(', ', array_unique($descriptionParts)),
                ];
            });

            $orderDb = $checkout['order'];
            $total = $checkout['total'];
            $description = mb_substr($checkout['description'], 0, 120);

            $key = config('redsys.key');
            $code = config('redsys.merchantcode');
            $terminal = config('redsys.terminal');
            $environment = config('redsys.enviroment');
            $tradeName = config('redsys.tradename');

            $redsysOrder = str_pad($orderDb->id . time(), 12, '0', STR_PAD_LEFT);

            Redsys::setAmount($total);
            Redsys::setOrder($redsysOrder);
            Redsys::setMerchantcode($code);
            Redsys::setCurrency('978');
            Redsys::setTransactiontype('0');
            Redsys::setTerminal($terminal);
            Redsys::setMethod('T');
            Redsys::setNotification(config('redsys.url_notification'));
            Redsys::setUrlOk(config('redsys.url_ok'));
            Redsys::setUrlKo(config('redsys.url_ko'));
            Redsys::setVersion('HMAC_SHA256_V1');
            Redsys::setTradeName($tradeName);
            Redsys::setTitular($user->name);
            Redsys::setProductDescription($description);
            Redsys::setEnviroment($environment);
            Redsys::setMerchantData($orderDb->id);

            $signature = Redsys::generateMerchantSignature($key);
            Redsys::setMerchantSignature($signature);

            $form = Redsys::createForm();

            return view('payment.redsys', compact('form', 'total', 'user', 'description'));
        } catch (Exception $e) {
            // Si el pedido ya se creó pero falló la generación del formulario,
            // liberamos su reserva para no dejar stock bloqueado.
            if ($orderDb) {
                $this->releasePendingReservation((int) $orderDb->id, 'failed');
            }

            Log::error('No se pudo iniciar el pago Redsys', [
                'error' => $e->getMessage(),
                'user_id' => $user?->id,
            ]);

            return redirect()->route('cart.show')->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            if ($orderDb) {
                $this->releasePendingReservation((int) $orderDb->id, 'failed');
            }

            Log::error('Error inesperado iniciando Redsys', [
                'error' => $e->getMessage(),
                'user_id' => $user?->id,
            ]);

            return redirect()->route('cart.show')->with('error', 'No se ha podido iniciar el pago. Comprueba el carrito e inténtalo de nuevo.');
        }
    }

    public function responseMethod(Request $request)
    {
        return view('redsys.response');
    }

    public function notify(Request $request, ProductComplementCartService $complementCart)
    {
        try {
            $tpv = new \Sermepa\Tpv\Tpv();
            $postData = $request->all();

            Log::info('Notificación Redsys recibida');

            $signatureOk = $tpv->check(config('redsys.key'), $postData);
            if (!$signatureOk) {
                Log::error('Firma Redsys inválida');
                return response('OK', 200);
            }

            $params = $tpv->getMerchantParameters($postData['Ds_MerchantParameters'] ?? '');
            Log::info('Parámetros Redsys decodificados', [
                'merchant_data' => $params['Ds_MerchantData'] ?? null,
                'response' => $params['Ds_Response'] ?? null,
            ]);

            $orderId = (int) ($params['Ds_MerchantData'] ?? 0);
            $responseCode = (int) ($params['Ds_Response'] ?? 9999);
            $amountCents = (int) ($params['Ds_Amount'] ?? -1);

            if ($orderId <= 0 || $amountCents < 0) {
                Log::error('Notificación Redsys sin identificador o importe válido', $params);
                return response('OK', 200);
            }

            $outcome = DB::transaction(function () use (
                $orderId,
                $responseCode,
                $amountCents,
                $params,
                $complementCart
            ) {
                $order = Order::whereKey($orderId)->lockForUpdate()->first();

                if (!$order) {
                    Log::error('Pedido Redsys no encontrado', ['order_id' => $orderId]);
                    return 'missing';
                }

                $expectedCents = (int) round((float) $order->total * 100);
                if ($amountCents !== $expectedCents) {
                    Log::critical('El importe notificado por Redsys no coincide con el pedido', [
                        'order_id' => $orderId,
                        'expected_cents' => $expectedCents,
                        'received_cents' => $amountCents,
                    ]);
                    return 'amount_mismatch';
                }

                // Redsys puede reenviar la notificación. El estado pagado evita
                // procesar dos veces el mismo cobro.
                if ($order->status === 'paid') {
                    return 'already_paid';
                }

                if ($order->status === 'paid_stock_issue') {
                    return 'stock_issue_already_logged';
                }

                if ($responseCode > 99) {
                    if ($order->status === 'pending' && (bool) $order->stock_reserved) {
                        $this->restoreOrderStock($order);
                    }

                    if ($order->status === 'pending') {
                        $order->status = 'failed';
                        $order->stock_reserved = false;
                        $order->ds_response = $params['Ds_Response'] ?? null;
                        $order->save();
                    }

                    return 'failed';
                }

                // Si la reserva caducó o fue liberada, no se puede confirmar
                // automáticamente el pedido: el pago podría haberse recibido tarde.
                if ($order->status !== 'pending' || !(bool) $order->stock_reserved) {
                    $order->status = 'paid_stock_issue';
                    $order->ds_response = $params['Ds_Response'] ?? null;
                    $order->authorization_code = $params['Ds_AuthorisationCode'] ?? null;
                    $order->stock_reserved = false;
                    $order->save();

                    Log::critical('Pago Redsys recibido sin reserva de stock activa; requiere revisión manual', [
                        'order_id' => $orderId,
                    ]);

                    return 'stock_issue';
                }

                $order->status = 'paid';
                $order->ds_response = $params['Ds_Response'] ?? null;
                $order->authorization_code = $params['Ds_AuthorisationCode'] ?? null;
                $order->stock_reserved = false; // El stock ya se descontó al iniciar el pago.
                $order->save();

                // Descontamos del carrito solo las unidades manuales incluidas en
                // este pedido. Así no se borran artículos que el cliente añadiera
                // mientras estaba en la pasarela de pago.
                foreach ($order->orderProducts as $line) {
                    $cartItem = Cart::where('user_id', $order->user_id)
                        ->where('product_id', $line->product_id)
                        ->lockForUpdate()
                        ->first();

                    if (!$cartItem) {
                        continue;
                    }

                    $alreadyAddedManually = (int) ($cartItem->manual_quantity ?? $cartItem->quantity);
                    $purchasedManually = (int) ($line->manual_quantity ?? 0);
                    $cartItem->manual_quantity = max(0, $alreadyAddedManually - $purchasedManually);
                    $cartItem->save();
                }

                try {
                    $complementCart->recalculateAndPersist((int) $order->user_id);
                } catch (RuntimeException $exception) {
                    // El pedido ya está pagado; un cambio posterior en asociaciones
                    // no debe impedir confirmar el callback bancario.
                    Log::error('No se pudo recalcular el carrito restante tras el pago', [
                        'order_id' => $orderId,
                        'error' => $exception->getMessage(),
                    ]);
                }

                return 'paid';
            });

            if (in_array($outcome, ['paid', 'stock_issue'], true)) {
                try {
                    $order = Order::with('orderProducts.product')->find($orderId);

                    if ($order) {
                        Mail::to(config('mail.from.address'))
                            ->send(new OrderAdminNotification($order));

                        // Solo enviamos confirmación automática al cliente cuando
                        // el pedido tiene inventario reservado y estado pagado normal.
                        if ($outcome === 'paid') {
                            $buyer = User::find($order->user_id);
                            if ($buyer && $buyer->email) {
                                Mail::to($buyer->email)->send(new OrderConfirmed($order));
                            }
                        }
                    }
                } catch (\Throwable $mailError) {
                    Log::error('Error enviando emails del pedido Redsys', [
                        'order_id' => $orderId,
                        'error' => $mailError->getMessage(),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Error procesando notify Redsys', [
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);
        }

        return response('OK', 200);
    }

    public function ok()
    {
        return view('order.confirmation');
    }

    public function ko()
    {
        return view('payment.failure');
    }

    /** Devuelve el stock reservado a un pedido que no llegó a pagarse. */
    private function restoreOrderStock(Order $order): void
    {
        if (!(bool) $order->stock_reserved) {
            return;
        }

        foreach ($order->orderProducts as $line) {
            $product = Product::whereKey($line->product_id)->lockForUpdate()->first();
            if ($product) {
                $product->stock = (int) ($product->stock ?? 0) + (int) $line->quantity;
                $product->save();
            }
        }

        $order->stock_reserved = false;
    }

    /** Libera una reserva si la creación del formulario TPV falla. */
    private function releasePendingReservation(int $orderId, string $newStatus): void
    {
        DB::transaction(function () use ($orderId, $newStatus) {
            $order = Order::whereKey($orderId)->lockForUpdate()->first();
            if (!$order || $order->status !== 'pending' || !(bool) $order->stock_reserved) {
                return;
            }

            $order->load('orderProducts');
            $this->restoreOrderStock($order);
            $order->status = $newStatus;
            $order->save();
        });
    }
}
