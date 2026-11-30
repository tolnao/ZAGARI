document.addEventListener('DOMContentLoaded', function () {
    const lista = document.querySelector('.lista-productos');
    const buscador = document.querySelector('.buscador input');

    if (!lista || !buscador) {
        return;
    }

    const botones = document.querySelectorAll('.filtro');
    const parametros = new URLSearchParams(window.location.search);
    const busquedaGlobal = parametros.get('buscar');
    const categoriaInicial = parametros.get('categoria');
    const categorias = ['bolsas', 'carteras', 'belleza'];

    let categoriaActual = categorias.includes(categoriaInicial)
        ? categoriaInicial
        : 'todos';

    if (busquedaGlobal !== null) {
        buscador.value = busquedaGlobal;
        categoriaActual = 'todos';
    }

    function aplicarFiltros() {
        const texto = buscador.value.trim().toLowerCase();

        for (const tarjeta of lista.querySelectorAll('.producto')) {
            const nombre = tarjeta.querySelector('h3').textContent.toLowerCase();
            const coincideCategoria = categoriaActual === 'todos' ||
                tarjeta.dataset.categoria === categoriaActual;

            tarjeta.style.display = nombre.includes(texto) && coincideCategoria
                ? ''
                : 'none';
        }

        for (const boton of botones) {
            boton.classList.toggle(
                'activo-filtro',
                boton.dataset.categoria === categoriaActual
            );
        }
    }

    async function cargarProductos() {
        try {
            const respuesta = await fetch('php/productos-catalogo.php', {
                cache: 'no-store'
            });

            if (!respuesta.ok) {
                throw new Error('No se pudo consultar el catálogo.');
            }

            const productos = await respuesta.json();
            const tarjetasOriginales = [...lista.querySelectorAll('.producto')];
            const modelo = tarjetasOriginales[0];
            const productosPorSlug = new Map(
                productos.map(producto => [producto.slug, producto])
            );

            const productosOrdenados = [];

            for (const tarjeta of tarjetasOriginales) {
                const enlace = tarjeta.querySelector('.boton-producto');
                const slug = new URL(enlace.href).searchParams.get('id');
                const producto = productosPorSlug.get(slug);

                if (producto) {
                    productosOrdenados.push(producto);
                    productosPorSlug.delete(slug);
                }
            }

            productosOrdenados.push(...productosPorSlug.values());

            const contenido = document.createDocumentFragment();

            for (const producto of productosOrdenados) {
                const tarjeta = modelo.cloneNode(true);
                const foto = tarjeta.querySelector('img');
                const enlace = tarjeta.querySelector('.boton-producto');

                tarjeta.removeAttribute('id');
                tarjeta.dataset.categoria = producto.categoria;
                foto.src = producto.imagen;
                foto.alt = producto.nombre;
                tarjeta.querySelector('h3').textContent = producto.nombre;
                tarjeta.querySelector('.producto-info p').textContent =
                    producto.descripcion;
                enlace.href = `producto.html?id=${encodeURIComponent(producto.slug)}`;

                contenido.append(tarjeta);
            }

            lista.replaceChildren(contenido);
            aplicarFiltros();
        } catch (error) {
            console.error(error);
        }
    }

    buscador.addEventListener('input', aplicarFiltros);

    for (const boton of botones) {
        boton.addEventListener('click', function () {
            categoriaActual = boton.dataset.categoria;
            aplicarFiltros();
        });
    }

    aplicarFiltros();
    cargarProductos();

    if (busquedaGlobal) {
        buscador.scrollIntoView({
            behavior: 'smooth',
            block: 'center'
        });
    }
});