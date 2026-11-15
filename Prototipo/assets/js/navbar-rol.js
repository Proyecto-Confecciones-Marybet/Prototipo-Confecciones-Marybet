/**
 * Controlador de Rol, Sesión y Cambio de Vista (Administrador <-> Cliente)
 * Confecciones Marybet
 */
document.addEventListener('DOMContentLoaded', function () {
    const paginasExclusivasAdmin = ['inventario.html', 'dashboard.html', 'clientes.html'];
    const paginaActual = window.location.pathname.split('/').pop() || 'index.html';

    // Si se abre directamente una vista interna del taller en el prototipo, asegura el rol admin
    if (paginasExclusivasAdmin.includes(paginaActual) && !localStorage.getItem('marybet_rol')) {
        localStorage.setItem('marybet_rol', 'admin');
        localStorage.setItem('marybet_vista', 'admin');
    }

    const navAdmin = document.getElementById('navVistaAdmin');
    const navCliente = document.getElementById('navVistaCliente');
    const btnVolverAdmin = document.getElementById('btnVolverVistaAdmin');
    const btnCambiarACliente = document.getElementById('btnCambiarAVistaCliente');
    const btnSalirAdmin = document.getElementById('btnSalirSesionAdmin');
    const btnCerrarCuentaCliente = document.getElementById('btnCerrarCuentaCliente');

    // Función centralizada para cerrar sesión y limpiar el navegador
    function cerrarSesionGlobal(e) {
        if (e) e.preventDefault();
        sessionStorage.removeItem('marybet_token');
        localStorage.removeItem('marybet_token');
        localStorage.removeItem('marybet_rol');
        localStorage.removeItem('marybet_vista');
        localStorage.removeItem('marybet_usuario');
        localStorage.removeItem('marybet_correo');
        localStorage.removeItem('marybet_telefono');
        localStorage.removeItem('marybet_id_usuario');
        window.location.href = 'login.html';
    }

    function actualizarEstadoNavbar() {
        const rolGuardado = localStorage.getItem('marybet_rol'); // 'admin', 'cliente' o null
        const estaLogueado = rolGuardado === 'admin' || rolGuardado === 'cliente';
        const esAdmin = rolGuardado === 'admin';
        const vistaActual = localStorage.getItem('marybet_vista') || (esAdmin ? 'admin' : 'cliente');
        const nombreUsuario = localStorage.getItem('marybet_usuario') || 'Mi Cuenta';

        if (!navAdmin || !navCliente) return;

        // 1. Alternar entre barra de Administrador y barra de Usuario
        if (esAdmin && vistaActual === 'admin') {
            navAdmin.classList.remove('d-none');
            navCliente.classList.add('d-none');
        } else {
            navAdmin.classList.add('d-none');
            navCliente.classList.remove('d-none');

            // Si es administrador en "Vista Cliente", mostrar botón para regresar a Admin
            if (btnVolverAdmin) {
                btnVolverAdmin.classList.toggle('d-none', !esAdmin);
            }
        }

        // 2. Configurar el ícono de persona y el botón "Cerrar cuenta" en el Navbar de Usuario
        const linkIconoPersona = navCliente.querySelector('a[aria-label="Cuenta de Usuario"]');
        if (linkIconoPersona) {
            if (estaLogueado) {
                linkIconoPersona.setAttribute('href', 'cuenta.html');
                linkIconoPersona.setAttribute('title', `Mi Cuenta (${nombreUsuario})`);
                const svg = linkIconoPersona.querySelector('svg');
                if (svg) svg.setAttribute('fill', '#FBE292');
            } else {
                linkIconoPersona.setAttribute('href', 'login.html');
                linkIconoPersona.setAttribute('title', 'Iniciar Sesión / Registrarse');
                const svg = linkIconoPersona.querySelector('svg');
                if (svg) svg.setAttribute('fill', 'currentColor');
            }
        }

        if (btnCerrarCuentaCliente) {
            btnCerrarCuentaCliente.classList.toggle('d-none', !estaLogueado);
        }

        // 3. Marcar como activo el botón de la página actual en el menú de Administrador
        document.querySelectorAll('.admin-nav-pill').forEach(link => {
            const href = link.getAttribute('href');
            link.classList.toggle('active', href === paginaActual);
        });
    }

    // Eventos de cambio de vista y cierre de sesión
    if (btnCambiarACliente) {
        btnCambiarACliente.addEventListener('click', function () {
            localStorage.setItem('marybet_vista', 'cliente');
            actualizarEstadoNavbar();
        });
    }

    if (btnVolverAdmin) {
        btnVolverAdmin.addEventListener('click', function () {
            localStorage.setItem('marybet_vista', 'admin');
            actualizarEstadoNavbar();
        });
    }

    if (btnSalirAdmin) {
        btnSalirAdmin.addEventListener('click', cerrarSesionGlobal);
    }

    if (btnCerrarCuentaCliente) {
        btnCerrarCuentaCliente.addEventListener('click', cerrarSesionGlobal);
    }

    actualizarEstadoNavbar();
});