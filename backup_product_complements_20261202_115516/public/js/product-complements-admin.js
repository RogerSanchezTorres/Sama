document.addEventListener('DOMContentLoaded', function () {
    const container = document.getElementById('product-complements-admin');
    if (!container) return;

    const searchInput = document.getElementById('complement-product-search');
    const selector = document.getElementById('available-complement-product');
    const addButton = document.getElementById('add-complement-product');
    const list = document.getElementById('product-complements-list');
    const searchUrl = container.dataset.searchUrl;
    const excludedId = container.dataset.excludedProductId;
    let searchDelay = null;
    let currentRequest = null;

    function updateAvailableOptions() {
        const usedIds = new Set(
            Array.from(list.querySelectorAll('.complement-admin-row'))
                .map(row => row.dataset.productId)
        );
        Array.from(selector.options).forEach(option => {
            if (option.value) option.disabled = usedIds.has(option.value);
        });
    }

    searchInput.addEventListener('input', function () {
        clearTimeout(searchDelay);
        searchDelay = setTimeout(async function () {
            const term = searchInput.value.trim();
            selector.innerHTML = '<option value="">Buscando...</option>';

            if (term.length < 2) {
                selector.innerHTML = '<option value="">Escribe al menos 2 caracteres</option>';
                return;
            }

            if (currentRequest) currentRequest.abort();
            currentRequest = new AbortController();

            try {
                const params = new URLSearchParams({ q: term, exclude_id: excludedId });
                const response = await fetch(`${searchUrl}?${params.toString()}`, {
                    headers: { 'Accept': 'application/json' },
                    signal: currentRequest.signal
                });
                if (!response.ok) throw new Error('No se pudo buscar el producto.');

                const products = await response.json();
                selector.innerHTML = '';

                const placeholder = document.createElement('option');
                placeholder.value = '';
                placeholder.textContent = products.length ? 'Selecciona un producto...' : 'No hay resultados';
                selector.appendChild(placeholder);

                products.forEach(product => {
                    const option = document.createElement('option');
                    option.value = product.id;
                    option.textContent = `#${product.id} — ${product.nombre_es}${product.referencia ? ' (' + product.referencia + ')' : ''}`;
                    selector.appendChild(option);
                });

                updateAvailableOptions();
            } catch (error) {
                if (error.name !== 'AbortError') {
                    selector.innerHTML = '<option value="">Error de búsqueda</option>';
                }
            }
        }, 300);
    });

    function createField(labelText, element) {
        const wrapper = document.createElement('div');
        const label = document.createElement('label');
        label.className = 'form-label';
        label.textContent = labelText;
        wrapper.appendChild(label);
        wrapper.appendChild(element);
        return wrapper;
    }

    addButton.addEventListener('click', function () {
        const id = selector.value;
        const option = selector.options[selector.selectedIndex];
        if (!id || !option || option.disabled) return;

        const row = document.createElement('div');
        row.className = 'complement-admin-row';
        row.dataset.productId = id;

        const name = document.createElement('div');
        name.className = 'complement-admin-name';
        const strong = document.createElement('strong');
        strong.textContent = option.textContent.trim();
        name.appendChild(strong);

        const typeSelect = document.createElement('select');
        typeSelect.className = 'form-select';
        typeSelect.name = `complements[${id}][type]`;
        typeSelect.add(new Option('Obligatorio', 'required'));
        typeSelect.add(new Option('Recomendado', 'recommended'));

        const quantityInput = document.createElement('input');
        quantityInput.type = 'number';
        quantityInput.className = 'form-control';
        quantityInput.name = `complements[${id}][quantity]`;
        quantityInput.value = '1';
        quantityInput.min = '1';
        quantityInput.max = '10000';
        quantityInput.required = true;

        const removeButton = document.createElement('button');
        removeButton.type = 'button';
        removeButton.className = 'btn btn-outline-danger remove-complement-product';
        removeButton.textContent = 'Eliminar';

        row.appendChild(name);
        row.appendChild(createField('Tipo', typeSelect));
        row.appendChild(createField('Unidades', quantityInput));
        row.appendChild(removeButton);
        list.appendChild(row);
        updateAvailableOptions();
    });

    list.addEventListener('click', function (event) {
        if (event.target.classList.contains('remove-complement-product')) {
            event.target.closest('.complement-admin-row')?.remove();
            updateAvailableOptions();
        }
    });

    updateAvailableOptions();
});
