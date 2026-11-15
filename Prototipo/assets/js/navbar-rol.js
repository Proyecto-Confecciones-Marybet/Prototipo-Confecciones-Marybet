/**
 * Controlador de Rol y Cambio de Vista (Administrador <-> Cliente)
 * Confecciones Marybet
 */
document.addEventListener('DOMContentLoaded', function () {
    const paginasExclusivasAdmin = ['inventario.html', 'dashboard.html', 'clientes.html'];
    const paginaActual = window.location.pathname.split('/').pop() || 'index.html';

    // Si estamos en una página exclusiva del taller, aseguramos el rol de admin en el prototipo
    if (paginasExclusivasAdmin.includes(paginaActual)) {
        localStorage.setItem('marybet_rol', 'admin');
        if (!localStorage.getItem('marybet_vista')) {
            localStorage.setItem('marybet_vista', 'admin');
        }
    }

    const navAdmin = document.getElementById('navVistaAdmin');
    const navCliente = document.getElementById('navVistaCliente');
    const btnVolverAdmin = document.getElementById('btnVolverVistaAdmin');
    const btnCambiarACliente = document.getElementById('btnCambiarAVistaCliente');
    const btnSalirAdmin = document.getElementById('btnSalirSesionAdmin');

    function actualizarEstadoNavbar() {
        const esAdmin = localStorage.getItem('marybet_rol') === 'admin';
        const vistaActual = localStorage.getItem('marybet_vista') || 'admin';

        if (!navAdmin || !navCliente) return;

        if (esAdmin && vistaActual === 'admin') {
            // Mostrar Navbar de Administrador
            navAdmin.classList.remove('d-none');
            navCliente.classList.add('d-none');
        } else {
            // Mostrar Navbar de Cliente
            navAdmin.classList.add('d-none');
            navCliente.classList.remove('d-none');

            // Si es administrador pero está previsualizando la "Vista Cliente", mostrar botón para volver
            if (btnVolverAdmin) {
                btnVolverAdmin.classList.toggle('d-none', !esAdmin);
            }
        }

        // Marcar automáticamente como 'active' el botón de la página actual en el menú Admin
        document.querySelectorAll('.admin-nav-pill').forEach(link => {
            const href = link.getAttribute('href');
            link.classList.toggle('active', href === paginaActual);
        });
    }

    // Evento: Pasar de Vista Admin -> Vista Cliente
    if (btnCambiarACliente) {
        btnCambiarACliente.addEventListener('click', function () {
            localStorage.setItem('marybet_vista', 'cliente');
            actualizarEstadoNavbar();
        });
    }

    // Evento: Volver de Vista Cliente -> Vista Admin
    if (btnVolverAdmin) {
        btnVolverAdmin.addEventListener('click', function () {
            localStorage.setItem('marybet_vista', 'admin');
            actualizarEstadoNavbar();
        });
    }

    // Evento: Cerrar sesión de administrador ("Salir")
    if (btnSalirAdmin) {
        btnSalirAdmin.addEventListener('click', function (e) {
            e.preventDefault();
            localStorage.removeItem('marybet_rol');
            localStorage.removeItem('marybet_vista');
            window.location.href = 'login.html';
        });
    }

    actualizarEstadoNavbar();
});