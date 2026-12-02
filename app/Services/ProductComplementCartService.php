<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ProductComplementCartService
{
    /**
     * Calcula las cantidades finales del carrito a partir de las cantidades
     * manuales y de todos los complementos obligatorios, incluidos los encadenados.
     * $manualOverrides permite calcular temporalmente una cantidad manual distinta.
     */
    public function calculateEffectiveQuantities(int $userId, array $manualOverrides = []): array
    {
        $itemsByProduct = Cart::where('user_id', $userId)->get()->groupBy('product_id');
        $manual = [];

        foreach ($itemsByProduct as $productId => $items) {
            $manual[$productId] = (int) $items->sum(function ($item) {
                return $item->manual_quantity ?? $item->quantity;
            });
        }

        foreach ($manualOverrides as $productId => $quantity) {
            $manual[(int) $productId] = max(0, (int) $quantity);
        }

        $dependencies = DB::table('product_complements')
            ->where('type', 'required')
            ->get()
            ->groupBy('product_id');

        $effective = [];
        $queue = [];

        foreach ($manual as $productId => $quantity) {
            if ($quantity > 0) {
                $effective[(int) $productId] = (int) $quantity;
                $queue[] = [(int) $productId, (int) $quantity, [(int) $productId]];
            }
        }

        // Cola iterativa para evitar desbordamiento de pila en dependencias encadenadas.
        $cursor = 0;
        while ($cursor < count($queue)) {
            [$parentId, $parentQuantity, $path] = $queue[$cursor++];

            foreach ($dependencies->get($parentId, collect()) as $dependency) {
                $childId = (int) $dependency->complement_product_id;
                $childQuantity = $parentQuantity * (int) $dependency->quantity;

                // Protección adicional ante ciclos que pudieran existir en la BD.
                if (in_array($childId, $path, true)) {
                    throw new RuntimeException(
                        'Hay una relación circular de complementos obligatorios. Revisa las asociaciones de productos.'
                    );
                }

                if ($childQuantity < 1) {
                    continue;
                }

                $effective[$childId] = ($effective[$childId] ?? 0) + $childQuantity;
                $nextPath = $path;
                $nextPath[] = $childId;
                $queue[] = [$childId, $childQuantity, $nextPath];

                if (count($queue) > 10000) {
                    throw new RuntimeException('Hay demasiadas relaciones encadenadas entre productos.');
                }
            }
        }

        return $effective;
    }

    /** Devuelve cuántas unidades de un artículo exige el resto del carrito. */
    public function requiredQuantityForProduct(int $userId, int $productId): int
    {
        $effectiveWithoutManualUnits = $this->calculateEffectiveQuantities($userId, [
            $productId => 0,
        ]);

        return (int) ($effectiveWithoutManualUnits[$productId] ?? 0);
    }

    /** Establece la cantidad manual de un producto y consolida filas duplicadas. */
    public function setManualQuantity(int $userId, int $productId, int $quantity): void
    {
        $rows = Cart::where('user_id', $userId)
            ->where('product_id', $productId)
            ->lockForUpdate()
            ->get();

        $row = $rows->first();
        $row = $row ?: new Cart();

        $row->user_id = $userId;
        $row->product_id = $productId;
        $row->manual_quantity = max(0, $quantity);
        $row->quantity = max(0, $quantity);
        $row->save();

        if ($rows->count() > 1) {
            Cart::where('user_id', $userId)
                ->where('product_id', $productId)
                ->where('id', '!=', $row->id)
                ->delete();
        }
    }

    /**
     * Persiste las cantidades efectivas sin perder el origen manual de cada fila.
     * Los artículos que ya no se necesitan se eliminan del carrito.
     */
    public function persistEffectiveQuantities(int $userId, array $effective): void
    {
        $itemsByProduct = Cart::where('user_id', $userId)->get()->groupBy('product_id');
        $manual = [];

        foreach ($itemsByProduct as $productId => $items) {
            $manual[$productId] = (int) $items->sum(function ($item) {
                return $item->manual_quantity ?? $item->quantity;
            });
        }

        $allProductIds = array_unique(array_merge(
            array_map('intval', array_keys($manual)),
            array_map('intval', array_keys($effective))
        ));

        foreach ($allProductIds as $productId) {
            $quantity = (int) ($effective[$productId] ?? 0);
            $manualQuantity = (int) ($manual[$productId] ?? 0);
            $rows = Cart::where('user_id', $userId)
                ->where('product_id', $productId)
                ->lockForUpdate()
                ->get();

            if ($quantity <= 0) {
                Cart::where('user_id', $userId)->where('product_id', $productId)->delete();
                continue;
            }

            $row = $rows->first();

            if (!$row) {
                Cart::create([
                    'user_id' => $userId,
                    'product_id' => $productId,
                    'quantity' => $quantity,
                    'manual_quantity' => $manualQuantity,
                ]);
                continue;
            }

            $row->quantity = $quantity;
            $row->manual_quantity = $manualQuantity;
            $row->save();

            if ($rows->count() > 1) {
                Cart::where('user_id', $userId)
                    ->where('product_id', $productId)
                    ->where('id', '!=', $row->id)
                    ->delete();
            }
        }
    }

    public function recalculateAndPersist(int $userId): array
    {
        $effective = $this->calculateEffectiveQuantities($userId);
        $this->persistEffectiveQuantities($userId, $effective);

        return $effective;
    }

    /** Devuelve un mensaje cuando falta stock para alguna cantidad efectiva. */
    public function stockError(array $effective): ?string
    {
        if (empty($effective)) {
            return null;
        }

        $products = Product::whereIn('id', array_keys($effective))->get()->keyBy('id');

        foreach ($effective as $productId => $quantity) {
            $product = $products->get($productId);

            if (!$product) {
                return 'Uno de los productos del carrito ya no está disponible.';
            }

            $available = (int) ($product->stock ?? 0);

            if ($available < (int) $quantity) {
                return 'No hay stock suficiente de "' . $product->nombre_es . '". Disponible: '
                    . $available . '; necesario: ' . (int) $quantity . '.';
            }
        }

        return null;
    }
}
