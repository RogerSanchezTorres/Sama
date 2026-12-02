<?php

namespace App\Http\Controllers;

use App\Models\Cart;
use App\Models\Product;
use App\Models\Setting;
use App\Services\ProductComplementCartService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class CartController extends Controller
{
    public function __construct(private ProductComplementCartService $complementCart)
    {
    }

    /** Añade el producto solicitado y calcula sus complementos obligatorios. */
    public function addProduct(Request $request, $productId)
    {
        if (!auth()->check()) {
            return response()->json([
                'success' => false,
                'requires_login' => true,
                'message' => 'Debes iniciar sesión para añadir productos al carrito.',
            ], 401);
        }

        $product = Product::find($productId);

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Producto no encontrado.',
            ], 404);
        }

        $userId = (int) auth()->id();

        try {
            DB::transaction(function () use ($userId, $product) {
                $currentRows = Cart::where('user_id', $userId)
                    ->where('product_id', $product->id)
                    ->lockForUpdate()
                    ->get();

                $manualQuantity = (int) $currentRows->sum(function ($item) {
                    return $item->manual_quantity ?? $item->quantity;
                });

                $this->complementCart->setManualQuantity(
                    $userId,
                    (int) $product->id,
                    $manualQuantity + 1
                );

                $effective = $this->complementCart->calculateEffectiveQuantities($userId);
                $stockError = $this->complementCart->stockError($effective);

                if ($stockError) {
                    throw new RuntimeException($stockError);
                }

                $this->complementCart->persistEffectiveQuantities($userId, $effective);
            });
        } catch (RuntimeException $exception) {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], 422);
        }

        $cartCount = (int) Cart::where('user_id', $userId)->sum('quantity');

        return response()->json([
            'success' => true,
            'message' => 'Producto y complementos obligatorios añadidos al carrito.',
            'cart_count' => $cartCount,
            'product' => [
                'nombre' => $product->nombre_es,
                'precio' => $product->precio_es,
            ],
        ]);
    }

    public function showCart()
    {
        $userId = (int) auth()->id();

        try {
            DB::transaction(function () use ($userId) {
                // Recalcula las dependencias en caso de que hayan cambiado en administración.
                $this->complementCart->recalculateAndPersist($userId);
            });
        } catch (RuntimeException $exception) {
            return redirect()->route('products.index')->with('error', $exception->getMessage());
        }

        $cart = Cart::where('user_id', $userId)
            ->with('product')
            ->get()
            ->filter(fn ($item) => $item->product !== null)
            ->values();

        Cart::where('user_id', $userId)
            ->whereDoesntHave('product')
            ->delete();

        $role = auth()->user()->role ?? null;
        $roleName = $role ? $role->role : null;

        $cartTotal = $cart->sum(function ($item) use ($roleName) {
            $product = $item->product;
            if (!$product) {
                return 0;
            }

            $price = ($roleName === 'profesional' && !is_null($product->precio_oferta_es))
                ? $product->precio_oferta_es
                : ($product->precio_es ?? 0);

            return (int) $item->quantity * (float) $price;
        });

        $shopEnabled = Setting::shopEnabled();

        return view('products.cart', compact('cart', 'cartTotal', 'shopEnabled'));
    }

    /** Quita las unidades manuales; mantiene las unidades aún requeridas por otro producto. */
    public function remove($productId)
    {
        $userId = (int) auth()->id();
        $cartItem = Cart::where('user_id', $userId)
            ->where('product_id', $productId)
            ->first();

        if (!$cartItem) {
            return redirect()->route('cart.show')->with('error', 'El producto no está en el carrito.');
        }

        try {
            DB::transaction(function () use ($userId, $productId) {
                $this->complementCart->setManualQuantity($userId, (int) $productId, 0);
                $effective = $this->complementCart->calculateEffectiveQuantities($userId);
                $this->complementCart->persistEffectiveQuantities($userId, $effective);
            });
        } catch (RuntimeException $exception) {
            return redirect()->route('cart.show')->with('error', $exception->getMessage());
        }

        $remainingQuantity = (int) Cart::where('user_id', $userId)
            ->where('product_id', $productId)
            ->value('quantity');

        if ($remainingQuantity > 0) {
            return redirect()->route('cart.show')->with(
                'success',
                'Se han quitado las unidades añadidas manualmente. El producto permanece porque es obligatorio para otro artículo.'
            );
        }

        return redirect()->route('cart.show')->with('success', 'Producto eliminado del carrito.');
    }

    /** Actualiza exclusivamente las unidades que el cliente ha añadido manualmente. */
    public function updateQuantity(Request $request)
    {
        $validated = $request->validate([
            'cart' => 'required|array',
            'cart.*.manual_quantity' => 'required|integer|min:0|max:10000',
        ]);

        $userId = (int) auth()->id();

        try {
            DB::transaction(function () use ($validated, $userId) {
                foreach ($validated['cart'] as $productId => $productData) {
                    $productId = (int) $productId;

                    $cartItem = Cart::where('user_id', $userId)
                        ->where('product_id', $productId)
                        ->lockForUpdate()
                        ->first();

                    if (!$cartItem) {
                        continue;
                    }

                    $this->complementCart->setManualQuantity(
                        $userId,
                        $productId,
                        (int) $productData['manual_quantity']
                    );
                }

                $effective = $this->complementCart->calculateEffectiveQuantities($userId);
                $stockError = $this->complementCart->stockError($effective);

                if ($stockError) {
                    throw new RuntimeException($stockError);
                }

                $this->complementCart->persistEffectiveQuantities($userId, $effective);
            });
        } catch (RuntimeException $exception) {
            return redirect()->route('cart.show')->with('error', $exception->getMessage());
        }

        return redirect()->route('cart.show')->with('success', 'Cantidades actualizadas.');
    }
}
