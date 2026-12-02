document.addEventListener('DOMContentLoaded', function () {
    const comprarButtons = document.querySelectorAll('.comprar-btn');

    comprarButtons.forEach(button => {
        button.addEventListener('click', async function () {
            if (button.disabled) return;

            const productId = button.getAttribute('data-product-id');
            button.disabled = true;

            try {
                const response = await fetch(`/cart/add/${productId}`, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    }
                });

                const data = await response.json();

                if (!response.ok || !data.success) {
                    if (data.requires_login) {
                        window.location.href = '/login';
                        return;
                    }

                    throw new Error(data.message || 'No se pudo agregar el producto al carrito.');
                }

                updateCartCount(data.cart_count);
                alert(data.message || 'Producto agregado al carrito.');
            } catch (error) {
                alert(error.message || 'Se ha producido un error al añadir el producto.');
            } finally {
                button.disabled = false;
            }
        });
    });
});

function updateCartCount(count) {
    const cartCountEl = document.getElementById('cart-count');
    if (cartCountEl) {
        cartCountEl.textContent = count;
    }
}
