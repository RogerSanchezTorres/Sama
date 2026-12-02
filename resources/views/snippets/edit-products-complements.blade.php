{{-- Inserta este bloque DENTRO del formulario principal de edit-products.blade.php,
     antes del botón "Guardar Cambios". --}}
<div class="product-complements-admin mt-4"
     id="product-complements-admin"
     data-search-url="{{ route('admin.search-complement-products') }}"
     data-excluded-product-id="{{ $product->id }}">
    <h4>Productos complementarios</h4>
    <p class="text-muted">Asocia productos que se añadirán obligatoriamente o que se mostrarán como recomendación.</p>

    <input type="hidden" name="complements_present" value="1">

    <div class="row g-2 align-items-end mb-3">
        <div class="col-md-6">
            <label for="complement-product-search" class="form-label">Buscar por nombre o referencia</label>
            <input type="search" id="complement-product-search" class="form-control"
                   placeholder="Escribe al menos 2 caracteres" autocomplete="off">
        </div>
        <div class="col-md-4">
            <label for="available-complement-product" class="form-label">Resultados</label>
            <select id="available-complement-product" class="form-select">
                <option value="">Selecciona un producto...</option>
            </select>
        </div>
        <div class="col-md-2">
            <button type="button" id="add-complement-product" class="btn btn-primary w-100">Añadir</button>
        </div>
    </div>

    <div id="product-complements-list">
        @foreach($product->complements as $complement)
            <div class="complement-admin-row" data-product-id="{{ $complement->id }}">
                <div class="complement-admin-name">
                    <strong>{{ $complement->nombre_es }}</strong>
                    @if($complement->referencia)
                        <small class="text-muted">Ref. {{ $complement->referencia }}</small>
                    @endif
                </div>

                <div>
                    <label class="form-label">Tipo</label>
                    <select class="form-select" name="complements[{{ $complement->id }}][type]">
                        <option value="required" {{ $complement->pivot->type === 'required' ? 'selected' : '' }}>Obligatorio</option>
                        <option value="recommended" {{ $complement->pivot->type === 'recommended' ? 'selected' : '' }}>Recomendado</option>
                    </select>
                </div>

                <div>
                    <label class="form-label">Unidades</label>
                    <input type="number" class="form-control"
                           name="complements[{{ $complement->id }}][quantity]"
                           value="{{ $complement->pivot->quantity }}" min="1" max="10000" required>
                </div>

                <button type="button" class="btn btn-outline-danger remove-complement-product">Eliminar</button>
            </div>
        @endforeach
    </div>
    <small class="text-muted d-block mt-2">La cantidad indica cuántas unidades del complemento corresponden a una unidad del producto principal.</small>
</div>
