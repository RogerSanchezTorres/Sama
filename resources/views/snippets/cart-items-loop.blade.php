{{-- Sustituye el foreach actual de los artículos del carrito por este bloque. --}}
@foreach ($cart as $item)
    @php
        $manualQuantity = (int) ($item->manual_quantity ?? $item->quantity);
        $requiredQuantity = max(0, (int) $item->quantity - $manualQuantity);
        $isProfessional = auth()->check()
            && auth()->user()->role
            && auth()->user()->role->role === 'profesional';
        $unitPrice = ($isProfessional && !is_null($item->product->precio_oferta_es))
            ? $item->product->precio_oferta_es
            : $item->product->precio_es;
    @endphp

    <div class="cart-item" data-product-id="{{ $item->product->id }}">
        <div class="item-image">
            <img src="{{ asset($item->product->img) }}" alt="{{ $item->product->nombre_es }}">
        </div>

        <div class="item-details">
            <h3 class="item-name">{{ $item->product->nombre_es }}</h3>
            <p class="item-unit-price">
                {{ number_format($item->quantity * $unitPrice, 2, ',', '.') }} €
            </p>

            @if($requiredQuantity > 0)
                <p class="cart-required-note">
                    {{ $requiredQuantity }} unidad(es) obligatorias para otro producto.
                </p>
            @endif
        </div>

        <div class="item-quantity">
            <form class="update-quantity-form" action="{{ route('cart.update') }}" method="POST">
                @csrf
                <label for="quantity_{{ $item->product_id }}">Unidades añadidas por ti:</label>
                <input
                    type="number"
                    name="cart[{{ $item->product_id }}][manual_quantity]"
                    id="quantity_{{ $item->product_id }}"
                    value="{{ $manualQuantity }}"
                    min="0"
                    max="10000"
                    class="quantity-input"
                    onchange="this.form.submit()">
            </form>
            <small class="cart-total-quantity">
                Total en el carrito: {{ $item->quantity }}
            </small>
        </div>

        <div class="item-actions">
            @if($manualQuantity > 0)
                <a href="{{ route('cart.remove', ['productId' => $item->product_id]) }}"
                   onclick="return confirm('¿Quieres quitar las unidades que has añadido manualmente?')">
                    {{ $requiredQuantity > 0 ? 'Quitar unidades propias' : 'Eliminar' }}
                </a>
            @else
                <span class="cart-required-locked">Necesario para otro producto</span>
            @endif
        </div>
    </div>
@endforeach
