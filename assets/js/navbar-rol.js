/**
 * Controlador global de Barra de Navegación Dual (Cliente / Administrador)
 * Ruta: Prototipo/assets/js/navbar-rol.js
 */
document.addEventListener('DOMContentLoaded', function () {
    const navCliente = document.getElementById('navVistaCliente');
    const navAdmin   = document.getElementById('navVistaAdmin');
    const btnCambiarAVistaCliente = document.getElementById('btnCambiarAVistaCliente');
    const btnVolverVistaAdmin     = document.getElementById('btnVolverVistaAdmin');
    const btnSalirSesionAdmin     = document.getElementById('btnSalirSesionAdmin');
    const btnCerrarCuentaCliente  = document.getElementById('btnCerrarCuentaCliente');

    // 1. Asegurar automáticamente que el enlace "Guías y Blog" apunte siempre a "Ver catálogo de prendas" (catalogo.html)
    document.querySelectorAll('#navVistaCliente a.nav-link').forEach(link => {
        const href = link.getAttribute('href') || '';
        const texto = link.textContent.trim().toLowerCase();
        if (href.includes('#como-trabajamos') || texto.includes('guías y blog') || texto.includes('guias y blog')) {
            link.setAttribute('href', 'catalogo.html');
            link.textContent = 'Ver catálogo de prendas';
        }
    });

    // 2. Si el usuario ya inició sesión, el ícono de perfil lleva a cuenta.html en lugar de login.html
    const rolGuardado = localStorage.getItem('marybet_rol');
    if (rolGuardado) {
        document.querySelectorAll('#navVistaCliente a[href="login.html"]').forEach(a => {
            a.setAttribute('href', 'cuenta.html');
            a.setAttribute('title', 'Mi Cuenta (' + (localStorage.getItem('marybet_usuario') || 'Activo') + ')');
        });
    }

    function aplicarEstadoNavbar() {
        const rol   = localStorage.getItem('marybet_rol'); // 'admin' | 'cliente' | null
        const vista = localStorage.getItem('marybet_vista') || rol || 'cliente';

        if (!navCliente || !navAdmin) return;

        if (rol === 'admin' && vista === 'admin') {
            navCliente.classList.add('d-none');
            navAdmin.classList.remove('d-none');
        } else {
            navAdmin.classList.add('d-none');
            navCliente.classList.remove('d-none');

            // Si es administrador viendo la vista cliente, mostrar botón "🔒 Volver a Admin"
            if (btnVolverVistaAdmin) {
                btnVolverVistaAdmin.classList.toggle('d-none', rol !== 'admin');
            }

            // Mostrar botón "Cerrar cuenta" si hay cualquier sesión activa
            if (btnCerrarCuentaCliente) {
                btnCerrarCuentaCliente.classList.toggle('d-none', !rol);
            }
        }
    }

    if (btnCambiarAVistaCliente) {
        btnCambiarAVistaCliente.addEventListener('click', function () {
            localStorage.setItem('marybet_vista', 'cliente');
            aplicarEstadoNavbar();
        });
    }

    if (btnVolverVistaAdmin) {
        btnVolverVistaAdmin.addEventListener('click', function () {
            localStorage.setItem('marybet_vista', 'admin');
            aplicarEstadoNavbar();
        });
    }

    function cerrarSesionGlobal(e) {
        if (e) e.preventDefault();
        localStorage.removeItem('marybet_token');
        localStorage.removeItem('marybet_rol');
        localStorage.removeItem('marybet_vista');
        localStorage.removeItem('marybet_usuario');
        localStorage.removeItem('marybet_correo');
        localStorage.removeItem('marybet_telefono');
        localStorage.removeItem('marybet_id_usuario');
        sessionStorage.removeItem('marybet_token');
        window.location.href = 'index.html';
    }

    if (btnSalirSesionAdmin) {
        btnSalirSesionAdmin.addEventListener('click', cerrarSesionGlobal);
    }

    if (btnCerrarCuentaCliente) {
        btnCerrarCuentaCliente.addEventListener('click', cerrarSesionGlobal);
    }

    aplicarEstadoNavbar();
});