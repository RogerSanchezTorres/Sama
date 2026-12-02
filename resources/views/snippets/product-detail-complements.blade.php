{{-- Inserta este bloque dentro de .product-info, después de la descripción del producto. --}}
@php
    $requiredComplements = $product->complements->filter(fn ($item) => $item->pivot->type === 'required');
    $recommendedComplements = $product->complements->filter(fn ($item) => $item->pivot->type === 'recommended');
@endphp

@if($requiredComplements->isNotEmpty() || $recommendedComplements->isNotEmpty())
    <section class="product-complements-section">
        <h3>Productos complementarios</h3>

        @if($requiredComplements->isNotEmpty())
            <div class="complements-group">
                <h4>Productos necesarios</h4>
                <p class="complements-help">Estos productos se añadirán automáticamente al carrito.</p>

                @foreach($requiredComplements as $complement)
                    <article class="complement-product-card">
                        <a href="{{ route('products.showDetail', $complement->id) }}" class="complement-product-image">
                            @if($complement->img)
                                <img src="{{ asset($complement->img) }}" alt="{{ $complement->nombre_es }}" loading="lazy">
                            @endif
                        </a>
                        <div class="complement-product-info">
                            <a href="{{ route('products.showDetail', $complement->id) }}">
                                <strong>{{ $complement->nombre_es }}</strong>
                            </a>
                            @if($complement->referencia)
                                <small>Ref. {{ $complement->referencia }}</small>
                            @endif
                            <small>{{ $complement->pivot->quantity }} unidad(es) por cada unidad del producto principal</small>
                        </div>
                        <span class="complement-type-required">Obligatorio</span>
                    </article>
                @endforeach
            </div>
        @endif

        @if($recommendedComplements->isNotEmpty())
            <div class="complements-group">
                <h4>También te puede interesar</h4>

                @foreach($recommendedComplements as $complement)
                    <article class="complement-product-card">
                        <a href="{{ route('products.showDetail', $complement->id) }}" class="complement-product-image">
                            @if($complement->img)
                                <img src="{{ asset($complement->img) }}" alt="{{ $complement->nombre_es }}" loading="lazy">
                            @endif
                        </a>
                        <div class="complement-product-info">
                            <a href="{{ route('products.showDetail', $complement->id) }}">
                                <strong>{{ $complement->nombre_es }}</strong>
                            </a>
                            @if($complement->referencia)
                                <small>Ref. {{ $complement->referencia }}</small>
                            @endif
                        </div>
                        <div class="complement-product-actions">
                            @if(auth()->check() && $shopEnabled && (int) $complement->stock > 0)
                                <button type="button" class="comprar-btn" data-product-id="{{ $complement->id }}">
                                    Añadir
                                </button>
                            @elseif(auth()->guest() && $shopEnabled)
                                <a href="{{ route('login') }}">Iniciar sesión</a>
                            @elseif((int) $complement->stock <= 0)
                                <span class="complement-out-of-stock">Agotado</span>
                            @else
                                <span class="complement-out-of-stock">Modo catálogo</span>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @endif
    </section>
@endif
