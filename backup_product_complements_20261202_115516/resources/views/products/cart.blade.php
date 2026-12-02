<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <link rel="shortcut icon" href="{{ asset('img/logos sama/logosama.jpg') }}">
    <title>Cesta | {{ config('app.name', 'Laravel') }}</title>
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,600&display=swap" rel="stylesheet" />
    <link rel="stylesheet" href="{{ asset('/style/products/cart.css') }}">
</head>

<body>
    <x-header />
    <x-headersama />
    <x-nav />

    @php($shopEnabled = \App\Models\Setting::enabled())

    @if($shopEnabled)
    <h1>Carrito de Compra</h1>

    <div class="cart-container">
        @if(session('success'))
            <p class="cart-message cart-message-success">{{ session('success') }}</p>
        @endif
        @if(session('error'))
            <p class="cart-message cart-message-error">{{ session('error') }}</p>
        @endif

        @if ($cart->count() > 0)
        <div class="cart-items">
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
        </div>

        <div class="cart-summary">
            <p class="total">Total: <span id="cart-total">{{ number_format($cartTotal, 2, ',', '.') }}</span>€</p>
            <div class="actions">
                <form action="{{ route('redsys.pay') }}" method="POST">
                    @csrf
                    <button type="submit" class="pay-button">Pagar con Tarjeta</button>
                </form>
            </div>
        </div>
        @else
            <p class="empty">El carrito está vacío.</p>
        @endif
    </div>
    @else
    <div class="catalogo-cart-container">
        <div class="catalogo-cart-box">
            <div class="catalogo-header">
                <span class="catalogo-badge">CATÁLOGO</span>
            </div>

            <h2>La tienda está temporalmente desactivada</h2>
            <p class="catalogo-text">
                Actualmente la web está únicamente como
                <strong>catálogo de productos</strong>.
            </p>
            <p class="catalogo-text">
                Para pedidos o información comercial,
                <strong>contacta con nosotros</strong>.
            </p>
            <a href="{{ route('index') }}" class="catalogo-btn">Volver al Inicio</a>
        </div>
    </div>
    @endif

    <x-footer />
    <script src="{{ asset('js/desplegable.js') }}"></script>
</body>

</html>
