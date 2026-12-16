/**
 * Módulo Central de Seguridad, Iconografía Vectorial SVG, Persistencia de Tema,
 * Navegación Responsiva Móvil y Asistente de Conexión en Red Local (LAN).
 *
 * El siguiente archivo estructura de manera modular las capacidades transversales
 * compartidas por todas las interfaces del sistema Confecciones Marybet:
 *   1. Sanitización contra XSS y catálogo centralizado de iconografía SVG sin emojis.
 *   2. Persistencia automática del Modo Oscuro / Claro en sessionStorage en todas las
 *      páginas mientras el sitio web permanezca abierto.
 *   3. Control de navegación dual (Cliente / Administrador) validado mediante JWT.
 *   4. Barra inferior táctil adaptable para operación cómoda desde teléfonos celulares.
 *   5. Generador vectorial local de códigos QR (ISO/IEC 18004) y asistente de acceso
 *      directo (PWA) para conexión inmediata desde dispositivos móviles en la red Wi-Fi.
 *
 * Ruta: Prototipo/assets/js/navbar-rol.js
 */
(function () {
    /**
     * Las siguientes constantes definen las claves de almacenamiento de sesión utilizadas
     * para conservar el modo visual y las preferencias de accesibilidad en todas las vistas.
     */
    const CLAVE_TEMA_SESION = 'marybet_tema_sesion';
    const CLAVE_ESCALA_SESION = 'marybet_acc_escala';
    const CLAVE_RESALTAR_SESION = 'marybet_acc_resaltar';

    /**
     * El siguiente objeto define el mapa de caracteres especiales HTML que deben
     * ser codificados antes de insertarse dinámicamente en el árbol DOM.
     */
    const MAPA_ESCAPE_HTML = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    };

    /**
     * El siguiente diccionario contiene los trazados vectoriales (viewBox 0 0 24 24)
     * del sistema de iconografía institucional utilizado en toda la plataforma.
     */
    const CATALOGO_ICONOS_SVG = {
        'lock': '<rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'package': '<path d="M16.5 9.4 7.55 4.24"/><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/><polyline points="3.29 7 12 12 20.71 7"/><line x1="12" y1="22" x2="12" y2="12"/>',
        'chart': '<line x1="18" y1="20" x2="18" y2="10"/><line x1="12" y1="20" x2="12" y2="4"/><line x1="6" y1="20" x2="6" y2="14"/><line x1="2" y1="20" x2="22" y2="20"/>',
        'users': '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user': '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'shirt': '<path d="M20.38 3.46 16 2a4 4 0 0 1-8 0L3.62 3.46a2 2 0 0 0-1.34 2.23l.58 3.47a1 1 0 0 0 .99.84H6v10c0 1.1.9 2 2 2h8a2 2 0 0 0 2-2V10h2.15a1 1 0 0 0 .99-.84l.58-3.47a2 2 0 0 0-1.34-2.23z"/>',
        'eye': '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>',
        'eye-off': '<path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" y1="2" x2="22" y2="22"/>',
        'log-out': '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
        'check-circle': '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
        'check': '<polyline points="20 6 9 17 4 12"/>',
        'clock': '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'alert-triangle': '<path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
        'info': '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
        'zap': '<polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/>',
        'ban': '<circle cx="12" cy="12" r="10"/><line x1="4.93" y1="4.93" x2="19.07" y2="19.07"/>',
        'edit': '<path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'trash': '<polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/>',
        'plus': '<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>',
        'minus': '<line x1="5" y1="12" x2="19" y2="12"/>',
        'save': '<path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/>',
        'download': '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
        'upload': '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/>',
        'send': '<line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/>',
        'refresh': '<path d="M21 12a9 9 0 0 0-9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M3 12a9 9 0 0 0 9 9 9.75 9.75 0 0 0 6.74-2.74L21 16"/><path d="M16 16h5v5"/>',
        'search': '<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>',
        'sliders': '<line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/>',
        'bell': '<path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/>',
        'printer': '<polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>',
        'x': '<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>',
        'chevron-down': '<polyline points="6 9 12 15 18 9"/>',
        'chevron-up': '<polyline points="18 15 12 9 6 15"/>',
        'chevron-right': '<polyline points="9 18 15 12 9 6"/>',
        'chevron-left': '<polyline points="15 18 9 12 15 6"/>',
        'cart': '<circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/>',
        'bag': '<path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/>',
        'scissors': '<circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><line x1="20" y1="4" x2="8.12" y2="15.88"/><line x1="14.47" y1="14.48" x2="20" y2="20"/><line x1="8.12" y1="8.12" x2="12" y2="12"/>',
        'layers': '<polygon points="12 2 2 7 12 12 22 7 12 2"/><polyline points="2 17 12 22 22 17"/><polyline points="2 12 12 17 22 12"/>',
        'spool': '<ellipse cx="12" cy="5" rx="7" ry="2.5"/><path d="M7 5v14"/><path d="M17 5v14"/><ellipse cx="12" cy="19" rx="7" ry="2.5"/><line x1="7" y1="9.5" x2="17" y2="9.5"/><line x1="7" y1="14.5" x2="17" y2="14.5"/>',
        'ruler': '<path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.41 2.41 0 0 1 0-3.4l2.6-2.6a2.41 2.41 0 0 1 3.4 0Z"/><path d="m14.5 12.5 2-2"/><path d="m11.5 9.5 2-2"/><path d="m8.5 6.5 2-2"/><path d="m17.5 15.5 2-2"/>',
        'credit-card': '<rect x="1" y="4" width="22" height="16" rx="2" ry="2"/><line x1="1" y1="10" x2="23" y2="10"/>',
        'dollar': '<line x1="12" y1="1" x2="12" y2="23"/><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'phone': '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'mail': '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'calendar': '<rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>',
        'building': '<path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"/><path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"/><path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"/><path d="M10 6h4"/><path d="M10 10h4"/><path d="M10 14h4"/><path d="M10 18h4"/>',
        'message-circle': '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
        'palette': '<circle cx="13.5" cy="6.5" r=".5" fill="currentColor"/><circle cx="17.5" cy="10.5" r=".5" fill="currentColor"/><circle cx="8.5" cy="7.5" r=".5" fill="currentColor"/><circle cx="6.5" cy="12.5" r=".5" fill="currentColor"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.926 0 1.648-.746 1.648-1.688 0-.437-.18-.835-.437-1.125-.29-.289-.438-.652-.438-1.125a1.64 1.64 0 0 1 1.668-1.668h1.996c3.051 0 5.555-2.503 5.555-5.554C21.965 6.012 17.461 2 12 2z"/>',
        'folder': '<path d="M4 20h16a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2h-7.93a2 2 0 0 1-1.66-.9l-.82-1.2A2 2 0 0 0 7.93 3H4a2 2 0 0 0-2 2v13c0 1.1.9 2 2 2Z"/>',
        'activity': '<polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/>',
        'briefcase': '<rect x="2" y="7" width="20" height="14" rx="2" ry="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/>',
        'shield': '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>',
        'graduation': '<path d="M22 10v6M2 10l10-5 10 5-10 5z"/><path d="M6 12v5c3 3 9 3 12 0v-5"/>',
        'star': '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
        'trophy': '<path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>',
        'medical': '<path d="M11 2a2 2 0 0 0-2 2v5H4a2 2 0 0 0-2 2v2c0 1.1.9 2 2 2h5v5c0 1.1.9 2 2 2h2a2 2 0 0 0 2-2v-5h5a2 2 0 0 0 2-2v-2a2 2 0 0 0-2-2h-5V4a2 2 0 0 0-2-2h-2z"/>',
        'crown': '<path d="m2 4 3 12h14l3-12-6 7-4-7-4 7-6-7zm3 16h14"/>',
        'award': '<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>',
        'sun': '<circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
        'moon': '<path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
        'smartphone': '<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/>',
        'wifi': '<path d="M12 20h.01"/><path d="M2 8.82a15 15 0 0 1 20 0"/><path d="M5 12.859a10 10 0 0 1 14 0"/><path d="M8.5 16.429a5 5 0 0 1 7 0"/>',
        'copy': '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
        'home': '<path d="m3 9 9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/>',
        'qr-code': '<rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/>',
        'external-link': '<path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'hard-drive': '<line x1="22" y1="12" x2="2" y2="12"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/><line x1="6" y1="16" x2="6.01" y2="16"/><line x1="10" y1="16" x2="10.01" y2="16"/>',
        'file-text': '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/>',
        'image': '<rect width="18" height="18" x="3" y="3" rx="2" ry="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21"/>'
    };

    window.MARYBET_ICONOS_SVG = CATALOGO_ICONOS_SVG;

    /**
     * La siguiente función retorna el marcado HTML de un ícono vectorial SVG
     * perteneciente al catálogo institucional, con dimensiones y clases configurables.
     */
    window.marybetIcono = function (nombre, tamano = 16, claseExtra = '') {
        const trazado = CATALOGO_ICONOS_SVG[nombre] || CATALOGO_ICONOS_SVG['info'];
        const dim = Number(tamano) || 16;
        const cls = ('mb-icon ' + (claseExtra || '')).trim();
        return `<svg xmlns="http://www.w3.org/2000/svg" width="${dim}" height="${dim}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="${cls}" aria-hidden="true">${trazado}</svg>`;
    };

    /**
     * La siguiente función sanitiza cualquier cadena de texto para impedir
     * ataques de inyección de código HTML o JavaScript (Cross-Site Scripting).
     */
    window.marybetEscaparHTML = function (valor) {
        return String(valor ?? '').replace(/[&<>"']/g, ch => MAPA_ESCAPE_HTML[ch]);
    };

    /**
     * La siguiente función despliega un mensaje informativo o de error en un contenedor
     * de notificación superior, incorporando un ícono vectorial acorde al estado.
     */
    window.marybetMostrarBanner = function (elementoBanner, mensaje, tipo = 'exito', duracionMs = 4200) {
        if (!elementoBanner) return;
        const nombreIcono = tipo === 'exito' ? 'check-circle' : 'alert-triangle';
        elementoBanner.innerHTML = `${window.marybetIcono(nombreIcono, 18, 'me-1')} <span>${window.marybetEscaparHTML(mensaje)}</span>`;
        elementoBanner.className = `auth-status-banner visible ${tipo === 'exito' ? 'banner-success' : 'banner-error'}`;
        setTimeout(() => elementoBanner.classList.remove('visible'), duracionMs);
    };

    /**
     * La siguiente función valida que la ruta de una imagen corresponda únicamente
     * a recursos locales permitidos, direcciones HTTP(S) válidas o imágenes Base64 seguras.
     */
    window.marybetUrlImagenSegura = function (url, fallback = '../assets/img/prenda-colegio.jpg') {
        const limpia = String(url ?? '').trim();
        if (/^(\.\.\/assets\/img\/[a-zA-Z0-9._/\-]+|https?:\/\/[^\s"'<>]+|data:image\/(png|jpeg|jpg|webp|gif);base64,[A-Za-z0-9+/=]+)$/i.test(limpia)) {
            return limpia;
        }
        return fallback;
    };

    /**
     * La siguiente función verifica que un código cromático respete estrictamente
     * la notación hexadecimal estándar antes de aplicarse en estilos en línea.
     */
    window.marybetColorHexSeguro = function (hex, fallback = '#1b2a4a') {
        const limpio = String(hex ?? '').trim();
        return /^#[0-9a-fA-F]{3,6}$/.test(limpio) ? limpio : fallback;
    };

    /**
     * La siguiente función construye el objeto de cabeceras HTTP para peticiones JSON,
     * adjuntando el token Bearer JWT cuando existe una sesión activa.
     */
    window.marybetCabecerasAuth = function () {
        const token = localStorage.getItem('marybet_token') || sessionStorage.getItem('marybet_token') || '';
        const headers = { 'Content-Type': 'application/json' };
        if (token) {
            headers['Authorization'] = 'Bearer ' + token;
        }
        return headers;
    };

    /**
     * La siguiente función centraliza el formato monetario en pesos chilenos (CLP) para todas las vistas.
     */
    window.marybetFormatearCLP = function (monto) {
        return '$' + Number(monto || 0).toLocaleString('es-CL');
    };

    // =========================================================================
    // Bloque: Formateo automático de moneda con separador de miles en inputs ($)
    // =========================================================================

    /**
     * La siguiente función formatea un valor numérico agregando puntos separadores de miles (ej. 15.000, 250.000).
     */
    window.marybetFormatearMiles = function (valor) {
        const soloDigitos = String(valor ?? '').replace(/\D/g, '');
        if (soloDigitos === '') return '';
        const numero = parseInt(soloDigitos, 10) || 0;
        return String(numero).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    };

    /**
     * La siguiente función limpia los puntos separadores de miles de un campo o cadena y retorna el entero puro.
     */
    window.marybetDesformatearMiles = function (valorOElemento) {
        let crudo = valorOElemento;
        if (typeof valorOElemento === 'string' && document.getElementById(valorOElemento)) {
            crudo = document.getElementById(valorOElemento).value;
        } else if (valorOElemento && typeof valorOElemento === 'object' && 'value' in valorOElemento) {
            crudo = valorOElemento.value;
        }
        const limpio = String(crudo ?? '').replace(/\D/g, '');
        return limpio === '' ? 0 : (parseInt(limpio, 10) || 0);
    };

    /**
     * La siguiente función asigna un valor entero a un input monetario mostrando sus puntos separadores de miles.
     */
    window.marybetAsignarMontoInput = function (elementoOId, monto) {
        const el = typeof elementoOId === 'string' ? document.getElementById(elementoOId) : elementoOId;
        if (!el) return;
        const entero = Math.max(0, Math.round(Number(monto) || 0));
        if (el.getAttribute('data-mb-moneda') === '1' || el.type === 'text') {
            el.value = window.marybetFormatearMiles(entero);
        } else {
            el.value = String(entero);
        }
    };

    /**
     * La siguiente función vincula el formateo en tiempo real con puntos de miles a todos los inputs marcados con data-mb-moneda="1".
     */
    window.marybetVincularInputsMoneda = function (raiz = document) {
        if (!raiz || !raiz.querySelectorAll) return;
        raiz.querySelectorAll('input[data-mb-moneda="1"]').forEach(function (inp) {
            if (inp.dataset.mbMonedaListo === '1') return;
            inp.dataset.mbMonedaListo = '1';
            if (inp.type === 'number') {
                inp.type = 'text';
            }
            inp.setAttribute('inputmode', 'numeric');
            inp.setAttribute('autocomplete', 'off');

            if (inp.value !== '') {
                inp.value = window.marybetFormatearMiles(inp.value);
            }

            inp.addEventListener('input', function () {
                const posCursor = inp.selectionStart ?? inp.value.length;
                const digitosDerecha = inp.value.slice(posCursor).replace(/\D/g, '').length;
                const formateado = window.marybetFormatearMiles(inp.value);
                inp.value = formateado;

                if (document.activeElement === inp && typeof inp.setSelectionRange === 'function') {
                    let nuevaPos = formateado.length;
                    if (digitosDerecha > 0) {
                        let contados = 0;
                        for (let i = formateado.length - 1; i >= 0; i--) {
                            if (/\d/.test(formateado[i])) contados++;
                            if (contados === digitosDerecha) {
                                nuevaPos = i;
                                break;
                            }
                        }
                    }
                    try { inp.setSelectionRange(nuevaPos, nuevaPos); } catch (_) {}
                }
            });

            inp.addEventListener('blur', function () {
                if (inp.value.trim() === '' && inp.hasAttribute('data-mb-moneda-default')) {
                    inp.value = window.marybetFormatearMiles(inp.getAttribute('data-mb-moneda-default'));
                } else if (inp.value.trim() !== '') {
                    inp.value = window.marybetFormatearMiles(inp.value);
                }
            });
        });
    };

    // =========================================================================
    // Bloque: Formateo automático global de números telefónicos (+56 9 1234 5678)
    // =========================================================================

    /**
     * La siguiente función normaliza números telefónicos aplicando por defecto el prefijo +56 9,
     * permitiendo editar el prefijo libremente y agrupando hasta 8 dígitos locales en bloques de 4.
     */
    window.marybetFormatearTelefono = function (valor, opciones = {}) {
        const esBorrado = Boolean(opciones && opciones.esBorrado);
        let limpio = String(valor ?? '')
            .replace(/[^\d+\s]/g, '')
            .replace(/(?!^)\+/g, '')
            .replace(/\s+/g, ' ');

        const recortado = limpio.trim();

        if (!esBorrado && (recortado === '' || recortado === '569' || recortado === '+569' || recortado === '+56 9')) {
            return '+56 9 ';
        }

        if (esBorrado && recortado.length <= 5 && /^\+?\d{0,3}(\s\d)?$/.test(recortado)) {
            return limpio;
        }

        // Caso 1: Prefijo chileno (+56 9 o +56 X editable) con máximo 8 dígitos locales.
        const matchChile = recortado.match(/^\+?56\s*([2-9])(.*)$/);
        if (matchChile) {
            const prefijo = '+56 ' + matchChile[1];
            const local = matchChile[2].replace(/\D/g, '').slice(0, 8);
            if (local.length === 0) return esBorrado ? prefijo : (prefijo + ' ');
            if (local.length <= 4) return prefijo + ' ' + local;
            return prefijo + ' ' + local.slice(0, 4) + ' ' + local.slice(4);
        }

        // Caso 2: Prefijo internacional personalizado iniciado con "+" (ej. +54 9 1234 5678 o +34 1234 5678).
        if (recortado.startsWith('+')) {
            const partes = recortado.split(' ').filter(Boolean);
            if (partes.length === 1) {
                const digitos = partes[0].replace(/\D/g, '');
                if (digitos.length <= 3) {
                    return '+' + digitos + (limpio.endsWith(' ') ? ' ' : '');
                }
                const pref = '+' + digitos.slice(0, 2);
                const loc = digitos.slice(2, 10);
                return loc.length <= 4 ? `${pref} ${loc}` : `${pref} ${loc.slice(0, 4)} ${loc.slice(4)}`;
            }
            let prefijoCustom = partes[0];
            let inicioLocal = 1;
            if (partes.length >= 3 && partes[1].length === 1) {
                prefijoCustom = partes[0] + ' ' + partes[1];
                inicioLocal = 2;
            } else if (partes.length === 2 && partes[1].length === 1 && limpio.endsWith(' ')) {
                return partes[0] + ' ' + partes[1] + ' ';
            }
            const localCustom = partes.slice(inicioLocal).join('').replace(/\D/g, '').slice(0, 8);
            if (localCustom.length === 0) return esBorrado ? prefijoCustom : (prefijoCustom + ' ');
            if (localCustom.length <= 4) return `${prefijoCustom} ${localCustom}`;
            return `${prefijoCustom} ${localCustom.slice(0, 4)} ${localCustom.slice(4)}`;
        }

        // Caso 3: Dígitos locales ingresados directamente sin prefijo -> antepone +56 9 automáticamente.
        let soloDig = recortado.replace(/\D/g, '');
        if (soloDig.length === 9 && soloDig.startsWith('9')) {
            soloDig = soloDig.slice(1);
        }
        soloDig = soloDig.slice(0, 8);
        if (soloDig.length === 0) return esBorrado ? '' : '+56 9 ';
        if (soloDig.length <= 4) return '+56 9 ' + soloDig;
        return '+56 9 ' + soloDig.slice(0, 4) + ' ' + soloDig.slice(4);
    };

    /**
     * La siguiente función enlaza el formateo telefónico en tiempo real a todos los campos input[type="tel"] del documento.
     */
    window.marybetInicializarTelefonos = function (raiz = document) {
        if (!raiz || !raiz.querySelectorAll) return;
        raiz.querySelectorAll('input[type="tel"], input[data-mb-telefono="1"]').forEach(function (inp) {
            inp.setAttribute('placeholder', '+56 9 1234 5678');
            inp.setAttribute('maxlength', '20');
            if (!inp.value || inp.value.trim() === '' || inp.value.trim() === '569' || inp.value.trim() === '+569') {
                inp.value = '+56 9 ';
            } else {
                inp.value = window.marybetFormatearTelefono(inp.value);
            }

            if (inp.dataset.mbTelefonoListo === '1') return;
            inp.dataset.mbTelefonoListo = '1';

            inp.addEventListener('focus', function () {
                if (inp.value.trim() === '') {
                    inp.value = '+56 9 ';
                }
            });

            inp.addEventListener('input', function (ev) {
                const tipoEntrada = (ev && ev.inputType) ? String(ev.inputType) : '';
                const esBorrado = tipoEntrada.startsWith('delete');
                inp.value = window.marybetFormatearTelefono(inp.value, { esBorrado });
            });

            inp.addEventListener('blur', function () {
                if (inp.value.trim() === '' || inp.value.trim() === '+' || inp.value.trim() === '+56') {
                    inp.value = '+56 9 ';
                } else {
                    inp.value = window.marybetFormatearTelefono(inp.value, { esBorrado: false });
                }
            });
        });
    };

    document.addEventListener('DOMContentLoaded', function () {
        window.marybetInicializarTelefonos(document);
        window.marybetVincularInputsMoneda(document);
    });

    // El siguiente escuchador global impide que los íconos de ayuda contextual (?) activen botones contenedores.
    document.addEventListener('click', function (e) {
        if (e.target && e.target.classList && e.target.classList.contains('help-q-mark')) {
            e.preventDefault();
            e.stopPropagation();
        }
    });

    /**
     * La siguiente función elimina las credenciales y metadatos de sesión almacenados
     * en el navegador al cerrar la cuenta o detectarse un token inválido.
     */
    window.marybetLimpiarSesion = function () {
        const claves = [
            'marybet_token',
            'marybet_rol',
            'marybet_vista',
            'marybet_usuario',
            'marybet_correo',
            'marybet_telefono',
            'marybet_id_usuario'
        ];
        claves.forEach(k => localStorage.removeItem(k));
        sessionStorage.removeItem('marybet_token');
        return fetch('../backend/api/auth.php', {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ accion: 'logout' })
        }).catch(function () {});
    };

    // =========================================================================
    // MÓDULO 2: GESTOR DE TEMA PERSISTENTE EN SESIÓN (MODO OSCURO / CLARO)
    // El siguiente bloque conserva el tema elegido en todas las páginas mientras
    // la pestaña o ventana del sitio web permanezca abierta (sessionStorage).
    // =========================================================================

    /**
     * La siguiente función consulta el modo visual vigente almacenado en la sesión actual.
     */
    window.marybetObtenerTemaSesion = function () {
        try {
            return sessionStorage.getItem(CLAVE_TEMA_SESION) === 'oscuro' ? 'oscuro' : 'claro';
        } catch (_) {
            return 'claro';
        }
    };

    /**
     * La siguiente función consulta el estado completo de accesibilidad vigente
     * (escala tipográfica, resaltado de enlaces/botones y modo oscuro), priorizando
     * almacenamiento persistente para conservar los ajustes al cambiar entre todas las vistas.
     */
    window.marybetObtenerEstadoAccesibilidad = function () {
        let escala = 100;
        let resaltar = false;
        try {
            const rawEscala = localStorage.getItem(CLAVE_ESCALA_SESION) || sessionStorage.getItem(CLAVE_ESCALA_SESION) || '100';
            const guardada = parseInt(rawEscala, 10);
            if (guardada === 110 || guardada === 120) escala = guardada;

            const rawResaltar = localStorage.getItem(CLAVE_RESALTAR_SESION) ?? sessionStorage.getItem(CLAVE_RESALTAR_SESION);
            resaltar = (rawResaltar === '1');
        } catch (_) {}
        return {
            escala,
            resaltar,
            oscuro: window.marybetObtenerTemaSesion() === 'oscuro'
        };
    };

    /**
     * La siguiente función sincroniza el estado visual activo de los botones de accesibilidad
     * en todas las barras, paneles flotantes y menús globales del sitio.
     */
    function sincronizarControlesAccesibilidadDOM() {
        const est = window.marybetObtenerEstadoAccesibilidad();
        const textoEscala = est.escala === 120 ? 'Tamaño de letra (124%)' : (est.escala === 110 ? 'Tamaño de letra (112%)' : 'Aumentar tamaño de texto');

        document.querySelectorAll('#btnAccAumentarTexto, [data-mb-acc-accion="texto"]').forEach(btn => {
            btn.classList.toggle('active', est.escala > 100);
            btn.setAttribute('aria-pressed', est.escala > 100 ? 'true' : 'false');
            const spanEtiqueta = btn.querySelector('[data-mb-acc-label="texto"]');
            if (spanEtiqueta) {
                spanEtiqueta.textContent = textoEscala;
            }
        });

        document.querySelectorAll('#btnAccModoOscuro, [data-mb-acc-accion="oscuro"]').forEach(btn => {
            btn.classList.toggle('active', est.oscuro);
            btn.setAttribute('aria-pressed', est.oscuro ? 'true' : 'false');
        });

        document.querySelectorAll('#btnAccResaltarBotones, [data-mb-acc-accion="resaltar"]').forEach(btn => {
            btn.classList.toggle('active', est.resaltar);
            btn.setAttribute('aria-pressed', est.resaltar ? 'true' : 'false');
        });

        document.querySelectorAll('[data-mb-toggle-acc="1"], .mb-floating-acc-universal').forEach(btn => {
            const hayOpcionActiva = (est.escala > 100 || est.resaltar);
            btn.style.backgroundColor = hayOpcionActiva ? 'var(--color-crema)' : '';
            btn.style.color = hayOpcionActiva ? 'var(--color-negro)' : '';
        });
    }

    /**
     * La siguiente función aplica en el documento HTML actual todas las opciones de
     * accesibilidad activas para que se reflejen y mantengan en todas las vistas.
     */
    window.marybetAplicarAccesibilidadSesion = function () {
        const est = window.marybetObtenerEstadoAccesibilidad();
        if (document.documentElement) {
            document.documentElement.setAttribute('data-mb-escala', String(est.escala));
            const pctCss = est.escala === 120 ? '124%' : (est.escala === 110 ? '112%' : '100%');
            document.documentElement.style.setProperty('font-size', pctCss, 'important');
        }
        if (document.body) {
            document.body.classList.toggle('acc-highlight-links', est.resaltar);
            document.body.classList.toggle('dark-mode', est.oscuro);
            sincronizarBotonesTemaDOM(est.oscuro);
            sincronizarControlesAccesibilidadDOM();
        }
        return est;
    };

    /**
     * La siguiente función incrementa cíclicamente el tamaño de fuente global (100% -> 112% -> 124% -> 100%)
     * y lo guarda de forma persistente hasta que el usuario lo desactive o restablezca.
     */
    window.marybetCiclarTamanoLetra = function () {
        const actual = window.marybetObtenerEstadoAccesibilidad().escala;
        const nueva = actual >= 120 ? 100 : actual + 10;
        try {
            localStorage.setItem(CLAVE_ESCALA_SESION, String(nueva));
            sessionStorage.setItem(CLAVE_ESCALA_SESION, String(nueva));
        } catch (_) {}
        window.marybetAplicarAccesibilidadSesion();
        return nueva;
    };

    /**
     * La siguiente función activa o desactiva el resaltado de alto contraste en enlaces,
     * botones y selectores, conservándolo en todas las páginas hasta que el usuario lo quite.
     */
    window.marybetAlternarResaltadoEnlaces = function () {
        const nuevo = !window.marybetObtenerEstadoAccesibilidad().resaltar;
        try {
            const val = nuevo ? '1' : '0';
            localStorage.setItem(CLAVE_RESALTAR_SESION, val);
            sessionStorage.setItem(CLAVE_RESALTAR_SESION, val);
        } catch (_) {}
        window.marybetAplicarAccesibilidadSesion();
        return nuevo;
    };

    /**
     * La siguiente función restablece todas las preferencias de accesibilidad y tema visual
     * a sus valores originales en todas las vistas.
     */
    window.marybetRestablecerAccesibilidad = function () {
        try {
            localStorage.setItem(CLAVE_ESCALA_SESION, '100');
            sessionStorage.setItem(CLAVE_ESCALA_SESION, '100');
            localStorage.setItem(CLAVE_RESALTAR_SESION, '0');
            sessionStorage.setItem(CLAVE_RESALTAR_SESION, '0');
        } catch (_) {}
        window.marybetEstablecerTema('claro', true);
        window.marybetAplicarAccesibilidadSesion();
    };

    /**
     * La siguiente función despliega u oculta el menú global de accesibilidad desde
     * cualquier página de la aplicación para modificar o mantener preferencias visuales.
     */
    window.marybetAlternarMenuAccesibilidadGlobal = function (ev) {
        if (ev) ev.stopPropagation();
        let pop = document.getElementById('mbPopoverAccesibilidadGlobal');
        if (!pop) {
            pop = document.createElement('div');
            pop.id = 'mbPopoverAccesibilidadGlobal';
            pop.className = 'mb-acc-global-popover d-none';
            pop.setAttribute('role', 'dialog');
            pop.setAttribute('aria-label', 'Opciones de Accesibilidad');
            pop.innerHTML = `
                <div class="d-flex justify-content-between align-items-center pb-2 mb-2 border-bottom">
                    <strong class="small text-uppercase">Accesibilidad Global</strong>
                    <button type="button" class="btn-close btn-sm" id="mbCerrarAccGlobal" aria-label="Cerrar"></button>
                </div>
                <div class="d-grid gap-2">
                    <button type="button" class="btn-acc-option" data-mb-acc-accion="texto">
                        <span class="fw-bold me-1">A+</span> <span data-mb-acc-label="texto">Aumentar tamaño de texto</span>
                    </button>
                    <button type="button" class="btn-acc-option" data-mb-acc-accion="oscuro">
                        ${window.marybetIcono('moon', 15, 'me-1')} <span>Modo Oscuro / Contraste</span>
                    </button>
                    <button type="button" class="btn-acc-option" data-mb-acc-accion="resaltar">
                        ${window.marybetIcono('search', 15, 'me-1')} <span>Resaltar enlaces y botones</span>
                    </button>
                    <button type="button" class="btn-acc-option btn-acc-reset" data-mb-acc-accion="reset">
                        ${window.marybetIcono('refresh', 15, 'me-1')} <span>Restablecer vista</span>
                    </button>
                </div>
            `;
            document.body.appendChild(pop);

            pop.querySelector('#mbCerrarAccGlobal').addEventListener('click', () => pop.classList.add('d-none'));
            pop.querySelector('[data-mb-acc-accion="texto"]').addEventListener('click', () => window.marybetCiclarTamanoLetra());
            pop.querySelector('[data-mb-acc-accion="oscuro"]').addEventListener('click', () => {
                window.marybetAlternarTema();
                sincronizarControlesAccesibilidadDOM();
            });
            pop.querySelector('[data-mb-acc-accion="resaltar"]').addEventListener('click', () => window.marybetAlternarResaltadoEnlaces());
            pop.querySelector('[data-mb-acc-accion="reset"]').addEventListener('click', () => window.marybetRestablecerAccesibilidad());

            document.addEventListener('click', function (e) {
                if (!pop.classList.contains('d-none') && !pop.contains(e.target) && !e.target.closest('[data-mb-toggle-acc="1"]')) {
                    pop.classList.add('d-none');
                }
            });
        }

        sincronizarControlesAccesibilidadDOM();
        pop.classList.toggle('d-none');
    };

    /**
     * La siguiente función actualiza el ícono y los atributos de accesibilidad de todos
     * los controles conmutadores de tema presentes en la interfaz activa.
     */
    function sincronizarBotonesTemaDOM(esOscuro) {
        const icono = esOscuro ? window.marybetIcono('sun', 20) : window.marybetIcono('moon', 20);
        const etiqueta = esOscuro ? 'Cambiar a modo claro' : 'Cambiar a modo oscuro';

        document.querySelectorAll('#btnModoOscuro, [data-mb-toggle-tema="1"]').forEach(btn => {
            btn.innerHTML = icono;
            btn.setAttribute('title', etiqueta);
            btn.setAttribute('aria-label', etiqueta);
            btn.setAttribute('aria-pressed', esOscuro ? 'true' : 'false');
        });

        document.querySelectorAll('#btnAccModoOscuro, [data-mb-acc-accion="oscuro"]').forEach(btn => {
            btn.classList.toggle('active', esOscuro);
        });
    }

    /**
     * La siguiente función aplica el modo oscuro o claro sobre el documento, guarda la
     * preferencia en sessionStorage y notifica a los componentes gráficos suscritos.
     */
    window.marybetEstablecerTema = function (modo, emitirEvento = true) {
        const esOscuro = (modo === 'oscuro' || modo === true);
        try {
            sessionStorage.setItem(CLAVE_TEMA_SESION, esOscuro ? 'oscuro' : 'claro');
        } catch (_) {}

        if (document.body) {
            document.body.classList.toggle('dark-mode', esOscuro);
            sincronizarBotonesTemaDOM(esOscuro);
        }

        if (emitirEvento) {
            window.dispatchEvent(new CustomEvent('marybet:tema-cambiado', {
                detail: { oscuro: esOscuro, modo: esOscuro ? 'oscuro' : 'claro' }
            }));
        }
        return esOscuro;
    };

    /**
     * La siguiente función alterna entre el modo oscuro y el modo claro en toda la sesión.
     */
    window.marybetAlternarTema = function () {
        const actualmenteOscuro = document.body
            ? document.body.classList.contains('dark-mode')
            : (window.marybetObtenerTemaSesion() === 'oscuro');
        return window.marybetEstablecerTema(!actualmenteOscuro, true);
    };

    /**
     * El siguiente bloque restaura de forma síncrona la escala tipográfica y el modo visual
     * al cargar el script y ante eventos de historial (pageshow) o cambios entre pestañas (storage).
     */
    if (document.documentElement) {
        const estInicial = window.marybetObtenerEstadoAccesibilidad();
        document.documentElement.setAttribute('data-mb-escala', String(estInicial.escala));
        const pctInicial = estInicial.escala === 120 ? '124%' : (estInicial.escala === 110 ? '112%' : '100%');
        document.documentElement.style.setProperty('font-size', pctInicial, 'important');
    }
    if (document.body) {
        window.marybetAplicarAccesibilidadSesion();
    }
    window.addEventListener('pageshow', function () {
        window.marybetAplicarAccesibilidadSesion();
    });
    window.addEventListener('storage', function () {
        window.marybetAplicarAccesibilidadSesion();
    });

    // =========================================================================
    // MÓDULO 3: GENERADOR VECTORIAL LOCAL DE CÓDIGOS QR (ISO/IEC 18004)
    // El siguiente bloque codifica cualquier dirección URL de la red local en un
    // código QR SVG estándar (Versiones 1 a 4, Nivel L) sin librerías externas.
    // =========================================================================

    /**
     * La siguiente función genera el marcado SVG de un código QR escaneable por cámaras
     * de teléfonos celulares para abrir directamente el enlace local del taller.
     */
    window.marybetGenerarQrSVG = function (texto, dimensionPx = 196) {
        const bytes = Array.from(new TextEncoder().encode(String(texto || '')));
        const TABLA_VERSIONES = [
            null,
            { v: 1, n: 21, datos: 19, ec: 7, align: [] },
            { v: 2, n: 25, datos: 34, ec: 10, align: [6, 18] },
            { v: 3, n: 29, datos: 55, ec: 15, align: [6, 22] },
            { v: 4, n: 33, datos: 80, ec: 20, align: [6, 26] }
        ];

        let cfg = TABLA_VERSIONES[4];
        for (let v = 1; v <= 4; v++) {
            if (bytes.length + 2 <= TABLA_VERSIONES[v].datos) {
                cfg = TABLA_VERSIONES[v];
                break;
            }
        }

        const bytesRecortados = bytes.slice(0, cfg.datos - 2);
        const bits = [];
        const agregarBits = (val, len) => {
            for (let i = len - 1; i >= 0; i--) bits.push((val >>> i) & 1);
        };

        // Indicador de modo Byte (0100) y longitud de carga útil
        agregarBits(0b0100, 4);
        agregarBits(bytesRecortados.length, 8);
        bytesRecortados.forEach(b => agregarBits(b, 8));

        const maxBits = cfg.datos * 8;
        agregarBits(0, Math.min(4, maxBits - bits.length));
        while (bits.length % 8 !== 0) bits.push(0);

        const codewordsDatos = [];
        for (let i = 0; i < bits.length; i += 8) {
            let byteVal = 0;
            for (let b = 0; b < 8; b++) byteVal = (byteVal << 1) | bits[i + b];
            codewordsDatos.push(byteVal);
        }
        const rellenos = [0xEC, 0x11];
        let idxRelleno = 0;
        while (codewordsDatos.length < cfg.datos) {
            codewordsDatos.push(rellenos[idxRelleno++ % 2]);
        }

        // Aritmética en Cuerpo de Galois GF(256) con polinomio primitivo 0x11D para Reed-Solomon
        const gfExp = new Uint8Array(512);
        const gfLog = new Uint8Array(256);
        let x = 1;
        for (let i = 0; i < 255; i++) {
            gfExp[i] = x;
            gfLog[x] = i;
            x <<= 1;
            if (x & 0x100) x ^= 0x11D;
        }
        for (let i = 255; i < 512; i++) gfExp[i] = gfExp[i - 255];
        const gfMul = (a, b) => (a === 0 || b === 0) ? 0 : gfExp[gfLog[a] + gfLog[b]];

        let gen = [1];
        for (let i = 0; i < cfg.ec; i++) {
            const sig = new Array(gen.length + 1).fill(0);
            for (let j = 0; j < gen.length; j++) {
                sig[j] ^= gen[j];
                sig[j + 1] ^= gfMul(gen[j], gfExp[i]);
            }
            gen = sig;
        }

        const resto = new Array(cfg.ec).fill(0);
        codewordsDatos.forEach(dato => {
            const factor = dato ^ resto[0];
            resto.shift();
            resto.push(0);
            for (let j = 0; j < cfg.ec; j++) {
                resto[j] ^= gfMul(gen[j + 1], factor);
            }
        });

        const totalCodewords = codewordsDatos.concat(resto);
        const N = cfg.n;
        const matriz = Array.from({ length: N }, () => new Array(N).fill(0));
        const reservado = Array.from({ length: N }, () => new Array(N).fill(false));

        const fijarModulo = (f, c, valor) => {
            if (f >= 0 && f < N && c >= 0 && c < N) {
                matriz[f][c] = valor ? 1 : 0;
                reservado[f][c] = true;
            }
        };

        const trazarBuscador = (filaBase, colBase) => {
            for (let df = -1; df <= 7; df++) {
                for (let dc = -1; dc <= 7; dc++) {
                    const f = filaBase + df, c = colBase + dc;
                    if (f < 0 || f >= N || c < 0 || c >= N) continue;
                    const enBordeExt = (df >= 0 && df <= 6 && (dc === 0 || dc === 6)) || (dc >= 0 && dc <= 6 && (df === 0 || df === 6));
                    const enCentro = (df >= 2 && df <= 4 && dc >= 2 && dc <= 4);
                    fijarModulo(f, c, enBordeExt || enCentro);
                }
            }
        };

        trazarBuscador(0, 0);
        trazarBuscador(0, N - 7);
        trazarBuscador(N - 7, 0);

        for (let i = 8; i < N - 8; i++) {
            if (!reservado[6][i]) fijarModulo(6, i, i % 2 === 0);
            if (!reservado[i][6]) fijarModulo(i, 6, i % 2 === 0);
        }

        if (cfg.align.length > 0) {
            const pos = cfg.align[1];
            for (let df = -2; df <= 2; df++) {
                for (let dc = -2; dc <= 2; dc++) {
                    const oscuro = Math.max(Math.abs(df), Math.abs(dc)) !== 1;
                    fijarModulo(pos + df, pos + dc, oscuro);
                }
            }
        }

        // Módulo oscuro fijo y reserva de áreas de información de formato (Nivel L = 01, Máscara 0 = 000)
        fijarModulo(N - 8, 8, 1);
        for (let i = 0; i < 9; i++) {
            if (!reservado[8][i]) reservado[8][i] = true;
            if (!reservado[i][8]) reservado[i][8] = true;
        }
        for (let i = 0; i < 8; i++) {
            reservado[8][N - 1 - i] = true;
            reservado[N - 1 - i][8] = true;
        }

        // Recorrido en zigzag de dos columnas desde el extremo derecho hacia la izquierda
        const flujoFinal = [];
        totalCodewords.forEach(cw => {
            for (let b = 7; b >= 0; b--) flujoFinal.push((cw >>> b) & 1);
        });

        let ptr = 0;
        let haciaArriba = true;
        for (let col = N - 1; col >= 1; col -= 2) {
            if (col === 6) col--;
            for (let paso = 0; paso < N; paso++) {
                const fila = haciaArriba ? (N - 1 - paso) : paso;
                for (let dc = 0; dc < 2; dc++) {
                    const c = col - dc;
                    if (!reservado[fila][c]) {
                        const bitDato = ptr < flujoFinal.length ? flujoFinal[ptr++] : 0;
                        const mascara = ((fila + c) % 2 === 0) ? 1 : 0;
                        matriz[fila][c] = bitDato ^ mascara;
                    }
                }
            }
            haciaArriba = !haciaArriba;
        }

        // Inserción de los 15 bits BCH de formato (Nivel L + Máscara 0 -> 0x77C4)
        const FORMATO_L_M0 = 0x77C4;
        const coordsFormato1 = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8]
        ];
        const coordsFormato2 = [
            [N - 1, 8], [N - 2, 8], [N - 3, 8], [N - 4, 8], [N - 5, 8], [N - 6, 8], [N - 7, 8],
            [8, N - 8], [8, N - 7], [8, N - 6], [8, N - 5], [8, N - 4], [8, N - 3], [8, N - 2], [8, N - 1]
        ];
        for (let i = 0; i < 15; i++) {
            const bitFmt = (FORMATO_L_M0 >>> (14 - i)) & 1;
            matriz[coordsFormato1[i][0]][coordsFormato1[i][1]] = bitFmt;
            matriz[coordsFormato2[i][0]][coordsFormato2[i][1]] = bitFmt;
        }

        const margen = 2;
        const totalUnidades = N + margen * 2;
        let rutas = '';
        for (let f = 0; f < N; f++) {
            for (let c = 0; c < N; c++) {
                if (matriz[f][c]) {
                    rutas += `M${c + margen},${f + margen}h1v1h-1z`;
                }
            }
        }

        return `<svg xmlns="http://www.w3.org/2000/svg" width="${dimensionPx}" height="${dimensionPx}" viewBox="0 0 ${totalUnidades} ${totalUnidades}" shape-rendering="crispEdges" role="img" aria-label="Código QR de conexión móvil"><rect width="${totalUnidades}" height="${totalUnidades}" fill="#ffffff"/><path d="${rutas}" fill="#060407"/></svg>`;
    };

    /**
     * La siguiente función desplaza suavemente la vista hacia un panel lateral de edición
     * cuando el usuario opera desde la pantalla reducida de un teléfono celular.
     */
    window.marybetEnfocarPanelMovil = function (elementoPanel) {
        const panel = typeof elementoPanel === 'string'
            ? document.getElementById(elementoPanel)
            : elementoPanel;
        if (!panel || window.innerWidth >= 992) return;
        setTimeout(() => {
            panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }, 90);
    };
})();

/**
 * El siguiente bloque inicializa al cargar el DOM los controladores de navegación por rol,
 * el enlace global del modo oscuro/claro, la barra inferior táctil, el registro del
 * trabajador de servicio PWA y el asistente interactivo de conexión móvil en red local.
 */
document.addEventListener('DOMContentLoaded', async function () {
    const navCliente = document.getElementById('navVistaCliente');
    const navAdmin   = document.getElementById('navVistaAdmin');
    const btnCambiarAVistaCliente = document.getElementById('btnCambiarAVistaCliente');
    const btnVolverVistaAdmin     = document.getElementById('btnVolverVistaAdmin');
    const btnSalirSesionAdmin     = document.getElementById('btnSalirSesionAdmin');
    const btnCerrarCuentaCliente  = document.getElementById('btnCerrarCuentaCliente');

    const PAGINAS_SOLO_ADMIN = ['dashboard.html', 'inventario.html', 'clientes.html'];
    const PAGINAS_CON_SESION = ['cuenta.html'];
    const paginaActual = (window.location.pathname.split('/').pop() || 'index.html').toLowerCase();

    let rolVerificado = null;
    let eventoInstalacionPWA = null;
    let temporizadorMonitorStock = null;
    let conteoAlertasCriticasActual = 0;

    // Registro del Service Worker para habilitar "Agregar a pantalla de inicio" y notificaciones móviles
    if ('serviceWorker' in navigator && (window.location.protocol === 'http:' || window.location.protocol === 'https:')) {
        navigator.serviceWorker.register('./sw-marybet.js').catch(function () {});
    }

    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        eventoInstalacionPWA = e;
        const btnInstalar = document.getElementById('mbBtnInstalarPWA');
        if (btnInstalar) btnInstalar.classList.remove('d-none');
    });

    /**
     * La siguiente función reproduce un aviso acústico breve y vibración táctil en el teléfono
     * cuando se detecta automáticamente una nueva alerta crítica de falta de stock.
     */
    function emitirAvisoSensorialMovil() {
        try {
            if (navigator.vibrate) {
                navigator.vibrate([220, 100, 220]);
            }
            const CtxAudio = window.AudioContext || window.webkitAudioContext;
            if (CtxAudio) {
                const ctx = new CtxAudio();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.type = 'sine';
                osc.frequency.setValueAtTime(660, ctx.currentTime);
                osc.frequency.setValueAtTime(880, ctx.currentTime + 0.14);
                gain.gain.setValueAtTime(0.08, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.38);
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.start();
                osc.stop(ctx.currentTime + 0.4);
            }
        } catch (_) {}
    }

    /**
     * La siguiente función despliega una notificación nativa en la barra del teléfono (vía Service Worker
     * o API Notification) acompañada de una tarjeta flotante superior visible en cualquier navegador móvil.
     */
    async function mostrarAlertaMovilFaltaStock(titulo, detalle, totalCriticos) {
        emitirAvisoSensorialMovil();

        // Intento de notificación nativa del sistema operativo (Android / Windows)
        if ('Notification' in window && Notification.permission === 'granted') {
            const opcionesNotif = {
                body: detalle,
                icon: '../assets/img/LogoCM.png',
                badge: '../assets/img/LogoCM.png',
                tag: 'marybet-alerta-stock',
                renotify: true,
                vibrate: [220, 100, 220],
                data: { url: './inventario.html' }
            };
            try {
                if ('serviceWorker' in navigator) {
                    const reg = await navigator.serviceWorker.getRegistration();
                    if (reg && reg.showNotification) {
                        await reg.showNotification(titulo, opcionesNotif);
                    } else {
                        new Notification(titulo, opcionesNotif);
                    }
                } else {
                    new Notification(titulo, opcionesNotif);
                }
            } catch (_) {}
        }

        // Tarjeta flotante móvil garantizada incluso en conexiones HTTP locales (Android / iPhone)
        let toast = document.getElementById('mbToastAlertaStock');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'mbToastAlertaStock';
            toast.className = 'mb-stock-push-toast';
            document.body.appendChild(toast);
        }

        toast.innerHTML = `
            <div class="d-flex align-items-start justify-content-between gap-2">
                <div class="d-flex align-items-start gap-2">
                    <span class="badge bg-danger rounded-circle p-2 flex-shrink-0">
                        ${window.marybetIcono('bell', 16)}
                    </span>
                    <div>
                        <strong class="d-block small text-warning">${window.marybetEscaparHTML(titulo)}</strong>
                        <span class="small d-block text-white">${window.marybetEscaparHTML(detalle)}</span>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <a href="inventario.html" class="btn btn-sm btn-marybet-crema rounded-pill px-3 py-1">
                                Revisar Bodega (${Number(totalCriticos) || 1})
                            </a>
                            <button type="button" class="btn btn-sm btn-outline-light rounded-pill px-3 py-1" data-mb-cerrar-toast="1">
                                Entendido
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        `;
        toast.classList.add('visible');
        const btnCerrarToast = toast.querySelector('[data-mb-cerrar-toast="1"]');
        if (btnCerrarToast) {
            btnCerrarToast.onclick = () => toast.classList.remove('visible');
        }
        setTimeout(() => {
            if (toast) toast.classList.remove('visible');
        }, 9500);
    }

    /**
     * La siguiente función actualiza el globo rojo contador de alertas de stock sobre los
     * botones de acceso móvil en la barra superior y en la barra inferior táctil.
     */
    function actualizarInsigniasConteoStock(cantidad) {
        conteoAlertasCriticasActual = Number(cantidad) || 0;
        document.querySelectorAll('.btn-abrir-conexion-movil, [data-mb-abrir-movil="1"]').forEach(btn => {
            btn.classList.add('position-relative');
            let badge = btn.querySelector('.mb-nav-stock-badge');
            if (conteoAlertasCriticasActual > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'mb-nav-stock-badge';
                    btn.appendChild(badge);
                }
                badge.textContent = String(conteoAlertasCriticasActual);
            } else if (badge) {
                badge.remove();
            }
        });
    }

    /**
     * La siguiente función consulta periódicamente el endpoint de alertas críticas de bodega
     * cuando hay un administrador autenticado y dispara notificaciones automáticas ante nuevos quiebres.
     */
    async function verificarStockCriticoEnSegundoPlano(forzarAviso = false) {
        if (rolVerificado !== 'admin') return;
        try {
            const resp = await fetch('../backend/api/alertas_stock.php?_t=' + Date.now(), {
                method: 'GET',
                headers: window.marybetCabecerasAuth(),
                cache: 'no-store'
            });
            if (!resp.ok) return;
            const data = await resp.json();
            if (!data || !data.exito) return;

            const alertas = Array.isArray(data.alertas) ? data.alertas : [];
            actualizarInsigniasConteoStock(alertas.length);

            let vistasPrevias = {};
            try {
                vistasPrevias = JSON.parse(localStorage.getItem('marybet_alertas_stock_vistas') || '{}') || {};
            } catch (_) {}

            const nuevasDetectadas = alertas.filter(a => {
                return !(a.clave in vistasPrevias) || Number(a.actual) < Number(vistasPrevias[a.clave]);
            });

            const nuevoMapa = {};
            alertas.forEach(a => { nuevoMapa[a.clave] = a.actual; });
            localStorage.setItem('marybet_alertas_stock_vistas', JSON.stringify(nuevoMapa));

            if ((nuevasDetectadas.length > 0 || forzarAviso) && alertas.length > 0) {
                const primera = nuevasDetectadas[0] || alertas[0];
                const textoExtra = alertas.length > 1 ? ` (+${alertas.length - 1} más en nivel crítico)` : '';
                await mostrarAlertaMovilFaltaStock(
                    'Alerta Automática: Falta de Stock',
                    `${primera.titulo}: ${primera.detalle}${textoExtra}`,
                    alertas.length
                );
            }
        } catch (_) {}
    }

    /**
     * La siguiente función activa el ciclo automático de vigilancia de existencias para administradores.
     */
    function iniciarMonitorStockMovil() {
        if (temporizadorMonitorStock || rolVerificado !== 'admin') return;
        verificarStockCriticoEnSegundoPlano(false);
        temporizadorMonitorStock = setInterval(() => {
            verificarStockCriticoEnSegundoPlano(false);
        }, 35000);

        document.addEventListener('visibilitychange', function () {
            if (!document.hidden && rolVerificado === 'admin') {
                verificarStockCriticoEnSegundoPlano(false);
            }
        });
    }

    /**
     * El siguiente bloque inyecta en ambas barras superiores los botones modulares de
     * accesibilidad, conexión móvil (QR / alertas / respaldos), modo oscuro y barra compacta
     * móvil sin botón hamburguesa de tres rayitas.
     */
    function inicializarControlesModularesSuperiores() {
        [navCliente, navAdmin].forEach(nav => {
            if (!nav) return;
            const contenedorAcciones = nav.querySelector('.collapse > div.d-flex:last-child') || nav.querySelector('.mb-nav-actions');
            if (contenedorAcciones) {
                contenedorAcciones.classList.add('mb-nav-actions');
                contenedorAcciones.style.removeProperty('gap');

                if (!contenedorAcciones.querySelector('.btn-abrir-conexion-movil')) {
                    const btnMovil = document.createElement('button');
                    btnMovil.type = 'button';
                    btnMovil.className = 'btn-navbar-utility btn-abrir-conexion-movil position-relative';
                    btnMovil.setAttribute('title', 'Celular, Alertas de Stock y Respaldo Automático');
                    btnMovil.setAttribute('aria-label', 'Celular, Alertas de Stock y Respaldo Automático');
                    btnMovil.innerHTML = window.marybetIcono('smartphone', 19);
                    btnMovil.addEventListener('click', () => window.marybetAbrirModalMovil());
                    contenedorAcciones.insertBefore(btnMovil, contenedorAcciones.firstChild);
                }

                if (!contenedorAcciones.querySelector('[data-mb-toggle-tema="1"]')) {
                    const btnTemaNav = document.createElement('button');
                    btnTemaNav.type = 'button';
                    btnTemaNav.className = 'btn-navbar-utility';
                    btnTemaNav.setAttribute('data-mb-toggle-tema', '1');
                    btnTemaNav.addEventListener('click', () => window.marybetAlternarTema());
                    contenedorAcciones.insertBefore(btnTemaNav, contenedorAcciones.firstChild);
                }

                if (!contenedorAcciones.querySelector('[data-mb-toggle-acc="1"]')) {
                    const btnAccNav = document.createElement('button');
                    btnAccNav.type = 'button';
                    btnAccNav.className = 'btn-navbar-utility fw-bold';
                    btnAccNav.style.fontSize = '0.82rem';
                    btnAccNav.setAttribute('data-mb-toggle-acc', '1');
                    btnAccNav.setAttribute('title', 'Opciones de Accesibilidad');
                    btnAccNav.setAttribute('aria-label', 'Opciones de Accesibilidad');
                    btnAccNav.textContent = 'A+';
                    btnAccNav.addEventListener('click', (ev) => window.marybetAlternarMenuAccesibilidadGlobal(ev));
                    contenedorAcciones.insertBefore(btnAccNav, contenedorAcciones.firstChild);
                }
            }

            // Creación de la botonera superior compacta exclusiva para modo celular (reemplaza las 3 rayitas)
            const contenedorFluido = nav.querySelector('.container-fluid');
            if (contenedorFluido && !contenedorFluido.querySelector('.mb-mobile-top-actions')) {
                const esBarraAdmin = (nav.id === 'navVistaAdmin');
                const barraMovilSup = document.createElement('div');
                barraMovilSup.className = 'mb-mobile-top-actions';
                barraMovilSup.innerHTML = `
                    <button type="button" class="btn-navbar-utility fw-bold" data-mb-toggle-acc="1" style="font-size: 0.78rem;" title="Accesibilidad" aria-label="Accesibilidad">A+</button>
                    <button type="button" class="btn-navbar-utility" data-mb-toggle-tema="1" title="Modo oscuro o claro" aria-label="Modo oscuro o claro">${window.marybetIcono('moon', 18)}</button>
                    <button type="button" class="btn-navbar-utility btn-abrir-conexion-movil position-relative" title="Celular, Alertas y Respaldos" aria-label="Celular, Alertas y Respaldos">${window.marybetIcono('smartphone', 18)}</button>
                    <button type="button" class="btn-navbar-utility d-none" data-mb-cambiar-vista-movil="${esBarraAdmin ? 'cliente' : 'admin'}" title="${esBarraAdmin ? 'Ver como Cliente' : 'Volver a Modo Admin'}" aria-label="${esBarraAdmin ? 'Ver como Cliente' : 'Volver a Modo Admin'}">${window.marybetIcono(esBarraAdmin ? 'eye' : 'lock', 17)}</button>
                    <button type="button" class="btn-navbar-utility d-none" data-mb-salir-movil="1" title="Cerrar Sesión" aria-label="Cerrar Sesión" style="border-color: rgba(255, 110, 110, 0.7); color: #ff9c9c;">${window.marybetIcono('log-out', 17)}</button>
                `;
                contenedorFluido.appendChild(barraMovilSup);

                barraMovilSup.querySelector('[data-mb-toggle-acc="1"]').addEventListener('click', (ev) => window.marybetAlternarMenuAccesibilidadGlobal(ev));
                barraMovilSup.querySelector('[data-mb-toggle-tema="1"]').addEventListener('click', () => window.marybetAlternarTema());
                barraMovilSup.querySelector('.btn-abrir-conexion-movil').addEventListener('click', () => window.marybetAbrirModalMovil());
                barraMovilSup.querySelector('[data-mb-cambiar-vista-movil]').addEventListener('click', function () {
                    if (rolVerificado !== 'admin') return;
                    const destinoVista = this.getAttribute('data-mb-cambiar-vista-movil');
                    localStorage.setItem('marybet_vista', destinoVista);
                    aplicarEstadoNavbar();
                });
                barraMovilSup.querySelector('[data-mb-salir-movil="1"]').addEventListener('click', cerrarSesionGlobal);
            }
        });

        const btnTemaPagina = document.getElementById('btnModoOscuro');
        if (btnTemaPagina && !btnTemaPagina.hasAttribute('data-mb-bound')) {
            btnTemaPagina.setAttribute('data-mb-bound', '1');
            btnTemaPagina.addEventListener('click', function (e) {
                e.preventDefault();
                window.marybetAlternarTema();
            });
        }

        // Vinculación centralizada del panel de accesibilidad de portada o inyección del botón flotante en vistas internas
        const btnAccHero = document.getElementById('btnAccesibilidadFlotante');
        const panelAccHero = document.getElementById('panelMenuAccesibilidad');
        if (btnAccHero && panelAccHero && !btnAccHero.hasAttribute('data-mb-acc-bound')) {
            btnAccHero.setAttribute('data-mb-acc-bound', '1');
            btnAccHero.addEventListener('click', function (e) {
                e.stopPropagation();
                window.marybetAplicarAccesibilidadSesion();
                panelAccHero.classList.toggle('d-none');
            });
            const btnCerrarHero = document.getElementById('btnCerrarAccesibilidad');
            if (btnCerrarHero) {
                btnCerrarHero.addEventListener('click', () => panelAccHero.classList.add('d-none'));
            }
            document.addEventListener('click', function (e) {
                if (!panelAccHero.contains(e.target) && !btnAccHero.contains(e.target)) {
                    panelAccHero.classList.add('d-none');
                }
            });
            const btnTxt = document.getElementById('btnAccAumentarTexto');
            if (btnTxt) btnTxt.addEventListener('click', () => window.marybetCiclarTamanoLetra());
            const btnOsc = document.getElementById('btnAccModoOscuro');
            if (btnOsc) btnOsc.addEventListener('click', () => window.marybetAlternarTema());
            const btnRes = document.getElementById('btnAccResaltarBotones');
            if (btnRes) btnRes.addEventListener('click', () => window.marybetAlternarResaltadoEnlaces());
            const btnRst = document.getElementById('btnAccRestablecer');
            if (btnRst) btnRst.addEventListener('click', () => window.marybetRestablecerAccesibilidad());
        } else if (!btnAccHero && !document.getElementById('mbBtnFlotanteAccUniversal')) {
            const btnFlotante = document.createElement('button');
            btnFlotante.type = 'button';
            btnFlotante.id = 'mbBtnFlotanteAccUniversal';
            btnFlotante.className = 'mb-floating-acc-universal';
            btnFlotante.setAttribute('data-mb-toggle-acc', '1');
            btnFlotante.setAttribute('title', 'Opciones de Accesibilidad (Tamaño de texto, Contraste y Resaltado)');
            btnFlotante.setAttribute('aria-label', 'Opciones de Accesibilidad');
            btnFlotante.textContent = 'A+';
            btnFlotante.addEventListener('click', (ev) => window.marybetAlternarMenuAccesibilidadGlobal(ev));
            document.body.appendChild(btnFlotante);
        }

        window.marybetAplicarAccesibilidadSesion();
    }

    /**
     * El siguiente bloque construye y mantiene siempre visible en la parte inferior de la
     * pantalla móvil el panel de navegación rápida para administradores y clientes.
     */
    function renderizarBarraInferiorMovil() {
        let barra = document.getElementById('mbBarraInferiorMovil');
        if (!barra) {
            barra = document.createElement('nav');
            barra.id = 'mbBarraInferiorMovil';
            barra.className = 'mb-mobile-bottom-nav';
            barra.setAttribute('aria-label', 'Navegación rápida móvil');
            document.body.appendChild(barra);
        }

        const vista = localStorage.getItem('marybet_vista') || rolVerificado || 'cliente';
        const modoAdminActivo = (rolVerificado === 'admin' && vista === 'admin');

        const items = modoAdminActivo
            ? [
                { etiqueta: 'Ventas', icono: 'chart', href: 'dashboard.html', activo: paginaActual === 'dashboard.html' },
                { etiqueta: 'Clientes', icono: 'users', href: 'clientes.html', activo: paginaActual === 'clientes.html' },
                { etiqueta: 'Bodega', icono: 'package', href: 'inventario.html', activo: paginaActual === 'inventario.html' },
                { etiqueta: 'Diseño 2D', icono: 'shirt', href: 'previsualizador.html', activo: paginaActual === 'previsualizador.html' },
                { etiqueta: 'Cuenta', icono: 'user', href: 'cuenta.html', activo: paginaActual === 'cuenta.html' }
            ]
            : [
                { etiqueta: 'Inicio', icono: 'home', href: 'index.html', activo: paginaActual === 'index.html' },
                { etiqueta: 'Catálogo', icono: 'bag', href: 'catalogo.html', activo: paginaActual === 'catalogo.html' },
                { etiqueta: 'Diseño 2D', icono: 'shirt', href: 'previsualizador.html', activo: paginaActual === 'previsualizador.html' },
                { etiqueta: 'Celular', icono: 'smartphone', accion: 'movil', activo: false },
                {
                    etiqueta: rolVerificado ? 'Cuenta' : 'Ingresar',
                    icono: 'user',
                    href: rolVerificado ? 'cuenta.html' : 'login.html',
                    activo: paginaActual === 'cuenta.html' || paginaActual === 'login.html'
                }
            ];

        barra.innerHTML = items.map(it => {
            const cls = 'mb-mobile-nav-item' + (it.activo ? ' active' : '');
            if (it.accion === 'movil') {
                return `<button type="button" class="${cls} position-relative" data-mb-abrir-movil="1">${window.marybetIcono(it.icono, 20)}<span>${window.marybetEscaparHTML(it.etiqueta)}</span></button>`;
            }
            return `<a href="${it.href}" class="${cls}">${window.marybetIcono(it.icono, 20)}<span>${window.marybetEscaparHTML(it.etiqueta)}</span></a>`;
        }).join('');

        const btnMovilBarra = barra.querySelector('[data-mb-abrir-movil="1"]');
        if (btnMovilBarra) {
            btnMovilBarra.addEventListener('click', () => window.marybetAbrirModalMovil());
        }
        actualizarInsigniasConteoStock(conteoAlertasCriticasActual);
    }

    /**
     * La siguiente función despliega el centro modular de conexión móvil (QR y acceso directo),
     * configuración de notificaciones automáticas de stock al celular y respaldos mensuales SQL.
     */
    window.marybetAbrirModalMovil = async function (pestanaInicial = 'conexion') {
        let modal = document.getElementById('mbModalConexionMovil');
        if (!modal) {
            modal = document.createElement('div');
            modal.id = 'mbModalConexionMovil';
            modal.className = 'mb-lan-modal-backdrop d-none';
            modal.innerHTML = `
                <div class="mb-lan-modal-card" role="dialog" aria-modal="true" aria-labelledby="mbTituloModalMovil">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <span class="badge bg-dark text-warning rounded-pill px-3 py-1 mb-1">
                                ${window.marybetIcono('wifi', 13, 'me-1')} Centro Móvil y Seguridad del Taller
                            </span>
                            <h2 id="mbTituloModalMovil" class="h5 fw-bold mb-0" style="font-family: Georgia, serif;">
                                Celular, Alertas y Respaldo Automático
                            </h2>
                        </div>
                        <button type="button" id="mbCerrarModalMovil" class="btn btn-sm btn-outline-secondary rounded-circle p-2 flex-shrink-0" aria-label="Cerrar ventana">
                            ${window.marybetIcono('x', 16)}
                        </button>
                    </div>

                    <div id="mbBarraPestanasAdminModal" class="shadcn-tabs-group p-1 rounded-3 d-flex flex-wrap gap-1 mb-3 d-none">
                        <button type="button" class="shadcn-tab-btn rounded-3 flex-fill active py-1 px-2" data-mb-sec-modal="conexion">
                            ${window.marybetIcono('smartphone', 14, 'me-1')} Celular / QR
                        </button>
                        <button type="button" class="shadcn-tab-btn rounded-3 flex-fill py-1 px-2" data-mb-sec-modal="alertas">
                            ${window.marybetIcono('bell', 14, 'me-1')} Alertas Stock
                        </button>
                        <button type="button" class="shadcn-tab-btn rounded-3 flex-fill py-1 px-2" data-mb-sec-modal="respaldos">
                            ${window.marybetIcono('save', 14, 'me-1')} Respaldo BD
                        </button>
                    </div>

                    <!-- SECCIÓN 1: CONEXIÓN CELULAR Y ACCESO DIRECTO -->
                    <div id="mbPanelModal_conexion">
                        <p class="small subtitle-adaptive mb-2">
                            Conecta el celular al <strong>mismo Wi-Fi</strong> que este computador y escanea el código QR o copia el enlace directo.
                        </p>

                        <div class="shadcn-tabs-group p-1 rounded-3 d-flex flex-wrap gap-1 mb-3">
                            <button type="button" class="shadcn-tab-btn rounded-3 flex-fill active py-1 px-2" data-mb-qr-modo="taller">
                                ${window.marybetIcono('lock', 14, 'me-1')} Acceso Taller (Admin)
                            </button>
                            <button type="button" class="shadcn-tab-btn rounded-3 flex-fill py-1 px-2" data-mb-qr-modo="inicio">
                                ${window.marybetIcono('home', 14, 'me-1')} Vista General
                            </button>
                        </div>

                        <div class="text-center mb-3">
                            <div id="mbContenedorQr" class="mb-qr-frame mb-2"></div>
                            <div id="mbEstadoRedTexto" class="small fw-bold" style="color: #198754;">Detectando dirección IPv4 de tu red Wi-Fi...</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-bold mb-1">Enlace directo para abrir en el celular:</label>
                            <div class="d-flex flex-column flex-sm-row gap-2 align-items-stretch">
                                <div id="mbTextoUrlMovil" class="mb-url-copy-box flex-grow-1 d-flex align-items-center">Cargando...</div>
                                <button type="button" id="mbBtnCopiarUrlMovil" class="btn btn-marybet-primary rounded-3 px-3 fw-bold flex-shrink-0">
                                    ${window.marybetIcono('copy', 15, 'me-1')} Copiar
                                </button>
                            </div>
                        </div>

                        <div class="p-3 rounded-3 border bg-light-adaptive mb-2">
                            <div class="fw-bold small mb-2">
                                ${window.marybetIcono('smartphone', 15, 'me-1')} Crear Acceso Directo de 1 toque en el celular:
                            </div>
                            <button type="button" id="mbBtnInstalarPWA" class="btn btn-finish-editing-green w-100 rounded-pill py-2 mb-2 d-none">
                                ${window.marybetIcono('download', 16, 'me-1')} Instalar Acceso Directo en este dispositivo
                            </button>
                            <ol class="small mb-0 ps-3">
                                <li class="mb-1">Abre el enlace superior en Chrome (Android) o Safari (iPhone).</li>
                                <li class="mb-1">En <strong>Android</strong>: menú de tres puntos y pulsa <strong>"Agregar a pantalla principal"</strong>.</li>
                                <li>En <strong>iPhone</strong>: botón <strong>Compartir</strong> y pulsa <strong>"Agregar a inicio"</strong>.</li>
                            </ol>
                        </div>
                    </div>

                    <!-- SECCIÓN 2: NOTIFICACIONES AUTOMÁTICAS AL CELULAR POR FALTA DE STOCK -->
                    <div id="mbPanelModal_alertas" class="d-none">
                        <p class="small subtitle-adaptive mb-3">
                            El sistema vigila automáticamente el inventario cada vez que se descuentan telas, hilos, cierres o prendas y alerta de inmediato cuando falta stock.
                        </p>

                        <div class="p-3 rounded-3 border bg-light-adaptive mb-3">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <strong class="small">${window.marybetIcono('bell', 15, 'me-1')} Avisos en el Navegador / App Móvil</strong>
                                <span id="mbEstadoPermisoNotif" class="badge bg-secondary">Verificando...</span>
                            </div>
                            <p class="small subtitle-adaptive mb-2">
                                Recibe sonido, vibración y aviso automático mientras usas la plataforma en tu celular o computador.
                            </p>
                            <button type="button" id="mbBtnActivarNotifNavegador" class="btn btn-sm btn-marybet-primary rounded-pill px-3 py-2 w-100">
                                ${window.marybetIcono('bell', 15, 'me-1')} Permitir notificaciones en este dispositivo
                            </button>
                        </div>

                        <div class="p-3 rounded-3 border bg-light-adaptive mb-3">
                            <strong class="small d-block mb-1">
                                ${window.marybetIcono('smartphone', 15, 'me-1')} Push Directo a Pantalla Bloqueada (App gratuita ntfy)
                            </strong>
                            <p class="small subtitle-adaptive mb-2">
                                Para recibir alertas en tu celular incluso fuera del taller o con el navegador cerrado, instala la app gratuita <strong>ntfy</strong> (Android / iOS), suscríbete al mismo nombre de canal y actívalo aquí:
                            </p>
                            <div class="mb-2">
                                <input type="text" id="mbInputCanalNtfy" class="form-control form-control-sm" placeholder="Ej: marybet-alertas-calera">
                            </div>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" id="mbCheckActivoNtfy">
                                <label class="form-check-label small fw-bold" for="mbCheckActivoNtfy">
                                    Enviar push automático al celular cuando falte stock
                                </label>
                            </div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" id="mbBtnGuardarCanalPush" class="btn btn-sm btn-marybet-primary rounded-pill px-3 flex-fill">
                                    ${window.marybetIcono('save', 14, 'me-1')} Guardar canal
                                </button>
                                <button type="button" id="mbBtnProbarAlertaMovil" class="btn btn-sm btn-finish-editing-green rounded-pill px-3 flex-fill">
                                    ${window.marybetIcono('send', 14, 'me-1')} Probar alerta ahora
                                </button>
                            </div>
                            <div id="mbMensajeEstadoPush" class="small fw-bold mt-2"></div>
                        </div>
                    </div>

                    <!-- SECCIÓN 3: RESPALDO AUTOMÁTICO CONFIGURABLE (PERIODO + CARPETA O USB) -->
                    <div id="mbPanelModal_respaldos" class="d-none">
                        <p class="small subtitle-adaptive mb-2">
                            Programa cada cuánto tiempo se respalda automáticamente la base de datos MySQL y elige dónde guardarla (carpeta local o pendrive <strong>USB</strong> conectado al computador).
                        </p>

                        <div class="p-3 rounded-3 border bg-light-adaptive mb-3">
                            <label class="form-label small fw-bold mb-1">
                                ${window.marybetIcono('clock', 14, 'me-1')} Periodo de espera del respaldo automático:
                            </label>
                            <div class="row g-2 align-items-center mb-3">
                                <div class="col-auto">
                                    <span class="small fw-semibold">Cada</span>
                                </div>
                                <div class="col-4 col-sm-3">
                                    <input type="number" id="mbInputCadaCantidad" class="form-control form-control-sm text-center" min="1" max="365" value="1">
                                </div>
                                <div class="col">
                                    <select id="mbSelectUnidadTiempo" class="form-select form-select-sm">
                                        <option value="horas">Hora(s)</option>
                                        <option value="dias">Día(s)</option>
                                        <option value="semanas">Semana(s)</option>
                                        <option value="meses" selected>Mes(es)</option>
                                        <option value="anos">Año(s)</option>
                                    </select>
                                </div>
                            </div>

                            <label class="form-label small fw-bold mb-1">
                                ${window.marybetIcono('hard-drive', 14, 'me-1')} Unidad o USB detectado en el computador:
                            </label>
                            <div class="row g-2 mb-2">
                                <div class="col-12 col-sm-8">
                                    <select id="mbSelectUnidadUsb" class="form-select form-select-sm">
                                        <option value="">Carpeta interna por defecto (backend/backups)</option>
                                    </select>
                                </div>
                                <div class="col-12 col-sm-4">
                                    <button type="button" id="mbBtnRefrescarUsb" class="btn btn-sm btn-marybet-crema rounded-3 px-2 w-100" title="Volver a detectar pendrives USB conectados">
                                        ${window.marybetIcono('refresh', 14, 'me-1')} Detectar USB
                                    </button>
                                </div>
                            </div>

                            <label class="form-label small fw-bold mb-1">
                                ${window.marybetIcono('folder', 14, 'me-1')} Ruta exacta de destino (PC o USB):
                            </label>
                            <div class="row g-2 mb-2">
                                <div class="col-12 col-sm-8">
                                    <input type="text" id="mbInputRutaRespaldo" class="form-control form-control-sm" placeholder="Vacío = backend/backups | Ej: E:\Respaldos_Marybet">
                                </div>
                                <div class="col-12 col-sm-4">
                                    <button type="button" id="mbBtnExplorarCarpetaPc" class="btn btn-sm btn-outline-dark rounded-3 px-2 w-100">
                                        ${window.marybetIcono('folder', 14, 'me-1')} Elegir carpeta
                                    </button>
                                </div>
                            </div>

                            <button type="button" id="mbBtnGuardarConfigRespaldo" class="btn btn-sm btn-marybet-primary rounded-pill px-3 py-2 w-100 mt-1">
                                ${window.marybetIcono('save', 14, 'me-1')} Guardar periodo y ubicación de respaldo
                            </button>
                            <div id="mbMensajeConfigRespaldo" class="small fw-bold mt-2"></div>
                        </div>

                        <div class="p-3 rounded-3 border bg-light-adaptive mb-3">
                            <div id="mbResumenRespaldoMensual" class="small fw-bold mb-2">Consultando estado de respaldos...</div>
                            <div class="row g-2">
                                <div class="col-12 col-sm-6">
                                    <button type="button" id="mbBtnCrearRespaldoAhora" class="btn btn-sm btn-marybet-primary rounded-pill px-3 py-2 w-100">
                                        ${window.marybetIcono('save', 14, 'me-1')} Respaldar ahora
                                    </button>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <button type="button" id="mbBtnDescargarUltimoSql" class="btn btn-sm btn-finish-editing-green rounded-pill px-3 py-2 w-100">
                                        ${window.marybetIcono('download', 14, 'me-1')} Descargar último .SQL
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div id="mbListaRespaldosSql" class="d-flex flex-column gap-2 mb-2" style="max-height: 165px; overflow-y: auto;"></div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 border-top small subtitle-adaptive">
                        <span id="mbTextoLocalhostPc">PC: http://localhost/Prototipo/</span>
                        <button type="button" id="mbBtnCerrarInferiorMovil" class="btn btn-sm btn-marybet-crema rounded-pill px-3">Listo</button>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);

            const cerrar = () => modal.classList.add('d-none');
            modal.querySelector('#mbCerrarModalMovil').addEventListener('click', cerrar);
            modal.querySelector('#mbBtnCerrarInferiorMovil').addEventListener('click', cerrar);
            modal.addEventListener('click', function (ev) {
                if (ev.target === modal) cerrar();
            });

            modal.querySelectorAll('[data-mb-sec-modal]').forEach(btnSec => {
                btnSec.addEventListener('click', function () {
                    const destino = this.getAttribute('data-mb-sec-modal');
                    modal.querySelectorAll('[data-mb-sec-modal]').forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    ['conexion', 'alertas', 'respaldos'].forEach(clave => {
                        const p = modal.querySelector('#mbPanelModal_' + clave);
                        if (p) p.classList.toggle('d-none', clave !== destino);
                    });
                });
            });

            modal.querySelector('#mbBtnInstalarPWA').addEventListener('click', async function () {
                if (!eventoInstalacionPWA) return;
                eventoInstalacionPWA.prompt();
                await eventoInstalacionPWA.userChoice.catch(() => {});
                eventoInstalacionPWA = null;
                this.classList.add('d-none');
            });

            modal.querySelector('#mbBtnCopiarUrlMovil').addEventListener('click', async function () {
                const textoCopiar = modal.querySelector('#mbTextoUrlMovil').textContent.trim();
                try {
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        await navigator.clipboard.writeText(textoCopiar);
                    } else {
                        const area = document.createElement('textarea');
                        area.value = textoCopiar;
                        document.body.appendChild(area);
                        area.select();
                        document.execCommand('copy');
                        area.remove();
                    }
                    this.innerHTML = `${window.marybetIcono('check', 15, 'me-1')} Copiado`;
                    setTimeout(() => {
                        this.innerHTML = `${window.marybetIcono('copy', 15, 'me-1')} Copiar`;
                    }, 2000);
                } catch (_) {}
            });

            modal.querySelector('#mbBtnActivarNotifNavegador').addEventListener('click', async function () {
                if (!('Notification' in window)) {
                    modal.querySelector('#mbMensajeEstadoPush').textContent = 'Este navegador móvil usa la alerta visual y sonora integrada (o activa el canal ntfy abajo).';
                    return;
                }
                const permiso = await Notification.requestPermission();
                actualizarEstadoPermisoUI(modal);
                if (permiso === 'granted') {
                    await mostrarAlertaMovilFaltaStock('Notificaciones Activadas', 'Tu dispositivo avisará automáticamente cuando falte stock en bodega.', conteoAlertasCriticasActual || 1);
                }
            });

            modal.querySelector('#mbBtnGuardarCanalPush').addEventListener('click', async function () {
                const canal = modal.querySelector('#mbInputCanalNtfy').value.trim();
                const activo = modal.querySelector('#mbCheckActivoNtfy').checked;
                const msgEl = modal.querySelector('#mbMensajeEstadoPush');
                try {
                    const r = await fetch('../backend/api/alertas_stock.php', {
                        method: 'POST',
                        headers: window.marybetCabecerasAuth(),
                        body: JSON.stringify({ accion: 'guardar_config_push', canalNtfy: canal, activoPushExterno: activo })
                    });
                    const j = await r.json();
                    msgEl.style.color = '#198754';
                    msgEl.textContent = (j && j.mensaje) ? j.mensaje : 'Configuración guardada.';
                } catch (_) {
                    msgEl.style.color = '#dc3545';
                    msgEl.textContent = 'No se pudo conectar con el servidor local.';
                }
            });

            modal.querySelector('#mbBtnProbarAlertaMovil').addEventListener('click', async function () {
                const msgEl = modal.querySelector('#mbMensajeEstadoPush');
                msgEl.textContent = 'Enviando alerta de prueba...';
                try {
                    const r = await fetch('../backend/api/alertas_stock.php', {
                        method: 'POST',
                        headers: window.marybetCabecerasAuth(),
                        body: JSON.stringify({ accion: 'probar_notificacion' })
                    });
                    const j = await r.json();
                    await mostrarAlertaMovilFaltaStock(
                        'Prueba de Alerta de Stock',
                        (j && j.resumenPrueba) ? j.resumenPrueba : 'El monitor automático de stock está operativo.',
                        (j && j.totalCriticos) ? j.totalCriticos : 1
                    );
                    msgEl.style.color = '#198754';
                    msgEl.textContent = (j && j.enviadoExterno)
                        ? 'Alerta mostrada en pantalla y enviada por push a tu celular.'
                        : 'Alerta de prueba activada en pantalla y sonido.';
                } catch (_) {
                    await mostrarAlertaMovilFaltaStock('Prueba Local de Alerta', 'Aviso móvil operativo en pantalla.', 1);
                }
            });

            modal.querySelector('#mbSelectUnidadUsb').addEventListener('change', function () {
                modal.querySelector('#mbInputRutaRespaldo').value = this.value || '';
            });

            modal.querySelector('#mbBtnRefrescarUsb').addEventListener('click', async function () {
                this.disabled = true;
                await cargarDatosRespaldosEnModal(modal, true);
                this.disabled = false;
            });

            modal.querySelector('#mbBtnExplorarCarpetaPc').addEventListener('click', async function () {
                const msgEl = modal.querySelector('#mbMensajeConfigRespaldo');
                this.disabled = true;
                msgEl.style.color = '#b58500';
                msgEl.textContent = 'Abriendo selector de carpetas en el computador anfitrión...';
                try {
                    const r = await fetch('../backend/api/respaldos.php', {
                        method: 'POST',
                        headers: window.marybetCabecerasAuth(),
                        body: JSON.stringify({ accion: 'explorar_carpeta_pc' })
                    });
                    const j = await r.json();
                    if (j && j.exito && j.rutaSeleccionada) {
                        modal.querySelector('#mbInputRutaRespaldo').value = j.rutaSeleccionada;
                        msgEl.style.color = '#198754';
                        msgEl.textContent = 'Carpeta seleccionada: ' + j.rutaSeleccionada + ' (pulsa Guardar para aplicarla).';
                    } else {
                        msgEl.style.color = '#6c757d';
                        msgEl.textContent = (j && j.mensaje) ? j.mensaje : 'Selección cancelada o escribe la unidad USB arriba.';
                    }
                } catch (_) {
                    msgEl.style.color = '#dc3545';
                    msgEl.textContent = 'No fue posible abrir el explorador remoto; elige la unidad USB en la lista o escribe la ruta.';
                }
                this.disabled = false;
            });

            /**
             * La siguiente función construye la etiqueta legible en español del intervalo de respaldo
             * a partir del número y la unidad temporal seleccionados en el modal.
             */
            const formatearFrecuenciaRespaldoUI = (cantidadRaw, unidadRaw) => {
                const cant = Math.max(1, parseInt(cantidadRaw, 10) || 1);
                const mapa = {
                    horas: cant === 1 ? 'hora' : 'horas',
                    dias: cant === 1 ? 'día' : 'días',
                    semanas: cant === 1 ? 'semana' : 'semanas',
                    meses: cant === 1 ? 'mes' : 'meses',
                    anos: cant === 1 ? 'año' : 'años'
                };
                const palabra = mapa[unidadRaw] || (cant === 1 ? 'mes' : 'meses');
                return `Cada ${cant} ${palabra}`;
            };

            const actualizarVistaPreviaFrecuencia = () => {
                const nodoFrecuencia = modal.querySelector('#mbTextoFrecuenciaActiva');
                if (!nodoFrecuencia) return;
                const cant = modal.querySelector('#mbInputCadaCantidad').value;
                const unid = modal.querySelector('#mbSelectUnidadTiempo').value;
                nodoFrecuencia.textContent = formatearFrecuenciaRespaldoUI(cant, unid);
            };

            modal.querySelector('#mbInputCadaCantidad').addEventListener('input', actualizarVistaPreviaFrecuencia);
            modal.querySelector('#mbSelectUnidadTiempo').addEventListener('change', actualizarVistaPreviaFrecuencia);

            modal.querySelector('#mbBtnGuardarConfigRespaldo').addEventListener('click', async function () {
                const msgEl = modal.querySelector('#mbMensajeConfigRespaldo');
                const cadaCantidad = parseInt(modal.querySelector('#mbInputCadaCantidad').value || '1', 10) || 1;
                const unidadTiempo = modal.querySelector('#mbSelectUnidadTiempo').value || 'meses';
                const rutaPersonalizada = modal.querySelector('#mbInputRutaRespaldo').value.trim();

                this.disabled = true;
                msgEl.style.color = '#b58500';
                msgEl.textContent = 'Validando destino y guardando programación...';
                try {
                    const r = await fetch('../backend/api/respaldos.php', {
                        method: 'POST',
                        headers: window.marybetCabecerasAuth(),
                        body: JSON.stringify({
                            accion: 'guardar_config_respaldo',
                            cadaCantidad,
                            unidadTiempo,
                            rutaPersonalizada,
                            rutaDestino: rutaPersonalizada
                        })
                    });
                    const j = await r.json();
                    if (r.ok && j && j.exito) {
                        msgEl.style.color = '#198754';
                        msgEl.textContent = j.mensaje || 'Configuración de respaldo actualizada.';
                        await cargarDatosRespaldosEnModal(modal, true);
                    } else {
                        msgEl.style.color = '#dc3545';
                        msgEl.textContent = (j && (j.error || j.mensaje)) ? (j.error || j.mensaje) : 'No se pudo guardar la ruta indicada.';
                    }
                } catch (_) {
                    msgEl.style.color = '#dc3545';
                    msgEl.textContent = 'Error de conexión al guardar la configuración.';
                }
                this.disabled = false;
            });

            modal.querySelector('#mbBtnCrearRespaldoAhora').addEventListener('click', async function () {
                const msgEl = modal.querySelector('#mbMensajeConfigRespaldo');
                this.disabled = true;
                try {
                    const r = await fetch('../backend/api/respaldos.php', {
                        method: 'POST',
                        headers: window.marybetCabecerasAuth(),
                        body: JSON.stringify({ accion: 'generar_respaldo_ahora' })
                    });
                    const j = await r.json();
                    if (j && j.mensaje) {
                        msgEl.style.color = j.exito ? '#198754' : '#dc3545';
                        msgEl.textContent = j.mensaje + (j.directorio ? ' (' + j.directorio + ')' : '');
                    }
                    await cargarDatosRespaldosEnModal(modal, true);
                } catch (_) {}
                this.disabled = false;
            });

            modal.querySelector('#mbBtnDescargarUltimoSql').addEventListener('click', async function () {
                const nombreArchivo = this.getAttribute('data-archivo') || '';
                if (!nombreArchivo) return;
                await descargarArchivoRespaldoSQL(nombreArchivo);
            });
        }

        function actualizarEstadoPermisoUI(m) {
            const badge = m.querySelector('#mbEstadoPermisoNotif');
            if (!('Notification' in window)) {
                badge.className = 'badge bg-warning text-dark';
                badge.textContent = 'Alerta integrada activa';
            } else if (Notification.permission === 'granted') {
                badge.className = 'badge bg-success';
                badge.textContent = 'Activas en este equipo';
            } else if (Notification.permission === 'denied') {
                badge.className = 'badge bg-danger';
                badge.textContent = 'Bloqueadas en navegador';
            } else {
                badge.className = 'badge bg-secondary';
                badge.textContent = 'Pendiente de activar';
            }
        }

        async function descargarArchivoRespaldoSQL(nombreArchivo) {
            try {
                const r = await fetch('../backend/api/respaldos.php?descargar=' + encodeURIComponent(nombreArchivo), {
                    method: 'GET',
                    headers: window.marybetCabecerasAuth()
                });
                if (!r.ok) return;
                const blob = await r.blob();
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = nombreArchivo;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1500);
            } catch (_) {}
        }

        async function cargarDatosRespaldosEnModal(m, sincronizarCampos = true) {
            const resumenEl = m.querySelector('#mbResumenRespaldoMensual');
            const listaEl = m.querySelector('#mbListaRespaldosSql');
            const btnDesc = m.querySelector('#mbBtnDescargarUltimoSql');
            const selectUsb = m.querySelector('#mbSelectUnidadUsb');
            try {
                const r = await fetch('../backend/api/respaldos.php?_t=' + Date.now(), {
                    method: 'GET',
                    headers: window.marybetCabecerasAuth(),
                    cache: 'no-store'
                });
                if (!r.ok) return;
                const j = await r.json();
                if (!j || !j.exito) return;

                if (selectUsb) {
                    const unidades = Array.isArray(j.unidades) ? j.unidades : [];
                    const rutaConfig = (j.config && (j.config.rutaPersonalizada || j.config.rutaDestino)) ? String(j.config.rutaPersonalizada || j.config.rutaDestino) : '';
                    let opcionesHtml = '';
                    unidades.forEach(u => {
                        const esInterno = u.tipo === 'interno';
                        const valorOpt = esInterno ? '' : String(u.rutaSugerida || '');
                        const textoOpt = u.etiqueta
                            ? String(u.etiqueta)
                            : ((u.esUsb || u.tipo === 'usb' ? '[USB Extraíble] ' : '[Disco PC] ') + (u.unidad || valorOpt));
                        const coincide = esInterno
                            ? (!j.config?.rutaPersonalizada)
                            : (rutaConfig && rutaConfig.toLowerCase() === valorOpt.toLowerCase());
                        const sel = coincide ? ' selected' : '';
                        opcionesHtml += `<option value="${window.marybetEscaparHTML(valorOpt)}"${sel}>${window.marybetEscaparHTML(textoOpt)}</option>`;
                    });
                    if (!opcionesHtml) {
                        opcionesHtml = '<option value="">Carpeta interna por defecto (backend/backups)</option>';
                    }
                    selectUsb.innerHTML = opcionesHtml;
                }

                if (sincronizarCampos && j.config) {
                    m.querySelector('#mbInputCadaCantidad').value = Number(j.config.cadaCantidad) || 1;
                    m.querySelector('#mbSelectUnidadTiempo').value = j.config.unidadTiempo || 'meses';
                    m.querySelector('#mbInputRutaRespaldo').value = j.config.rutaPersonalizada || '';
                }

                const iconoEstado = j.enContingencia
                    ? window.marybetIcono('alert-triangle', 15, 'me-1 text-warning')
                    : window.marybetIcono('check-circle', 15, 'me-1 text-success');

                const cantCfg = Math.max(1, Number(j.config?.cadaCantidad) || Number(m.querySelector('#mbInputCadaCantidad')?.value) || 1);
                const unidCfg = j.config?.unidadTiempo || m.querySelector('#mbSelectUnidadTiempo')?.value || 'meses';
                const mapUnid = {
                    horas: cantCfg === 1 ? 'hora' : 'horas',
                    dias: cantCfg === 1 ? 'día' : 'días',
                    semanas: cantCfg === 1 ? 'semana' : 'semanas',
                    meses: cantCfg === 1 ? 'mes' : 'meses',
                    anos: cantCfg === 1 ? 'año' : 'años'
                };
                const textoFrecuenciaReal = j.frecuenciaTexto || `Cada ${cantCfg} ${mapUnid[unidCfg] || 'mes'}`;

                resumenEl.innerHTML = `
                    <div>${iconoEstado} Frecuencia: <strong id="mbTextoFrecuenciaActiva">${window.marybetEscaparHTML(textoFrecuenciaReal)}</strong> • Próximo: ${window.marybetEscaparHTML(j.proximoRespaldo || '-')}</div>
                    <div class="small subtitle-adaptive mt-1">Destino activo: <code>${window.marybetEscaparHTML(j.destinoEfectivo || 'backend/backups')}</code>${j.enContingencia ? ' (USB desconectado: usando respaldo local seguro)' : ''}</div>
                `;

                const respaldos = Array.isArray(j.respaldos) ? j.respaldos : [];
                if (respaldos.length > 0) {
                    btnDesc.setAttribute('data-archivo', respaldos[0].archivo);
                    listaEl.innerHTML = respaldos.slice(0, 8).map(item => `
                        <div class="d-flex justify-content-between align-items-center gap-2 p-2 rounded-3 border">
                            <div class="small min-w-0">
                                <strong class="d-block font-monospace text-break">${window.marybetEscaparHTML(item.archivo)}</strong>
                                <span class="subtitle-adaptive d-block">${window.marybetEscaparHTML(item.fecha)} • ${Number(item.tamanoKb) || 0} KB</span>
                                <span class="subtitle-adaptive d-block text-break" style="font-size: 0.72rem;">${window.marybetEscaparHTML(item.ubicacion || '')}</span>
                            </div>
                            <button type="button" class="btn btn-sm btn-marybet-crema rounded-pill px-2 py-1 flex-shrink-0" data-mb-dl-sql="${window.marybetEscaparHTML(item.archivo)}" title="Descargar archivo SQL">
                                ${window.marybetIcono('download', 14)}
                            </button>
                        </div>
                    `).join('');
                    listaEl.querySelectorAll('[data-mb-dl-sql]').forEach(b => {
                        b.onclick = () => descargarArchivoRespaldoSQL(b.getAttribute('data-mb-dl-sql'));
                    });
                } else {
                    listaEl.innerHTML = '<div class="small subtitle-adaptive">Aún no hay respaldos registrados en esta ruta.</div>';
                }
            } catch (_) {}
        }

        const esAdminModal = (rolVerificado === 'admin');
        modal.querySelector('#mbBarraPestanasAdminModal').classList.toggle('d-none', !esAdminModal);
        const secActiva = esAdminModal ? pestanaInicial : 'conexion';
        modal.querySelectorAll('[data-mb-sec-modal]').forEach(b => {
            b.classList.toggle('active', b.getAttribute('data-mb-sec-modal') === secActiva);
        });
        ['conexion', 'alertas', 'respaldos'].forEach(c => {
            modal.querySelector('#mbPanelModal_' + c).classList.toggle('d-none', c !== secActiva);
        });

        if (eventoInstalacionPWA) {
            modal.querySelector('#mbBtnInstalarPWA').classList.remove('d-none');
        }
        actualizarEstadoPermisoUI(modal);
        modal.classList.remove('d-none');

        if (esAdminModal) {
            fetch('../backend/api/alertas_stock.php?_t=' + Date.now(), { headers: window.marybetCabecerasAuth() })
                .then(r => r.ok ? r.json() : null)
                .then(j => {
                    if (j && j.exito && j.configPush) {
                        modal.querySelector('#mbInputCanalNtfy').value = j.configPush.canalNtfy || '';
                        modal.querySelector('#mbCheckActivoNtfy').checked = !!j.configPush.activoPushExterno;
                    }
                }).catch(() => {});
            cargarDatosRespaldosEnModal(modal);
        }

        const origenActual = window.location.origin + window.location.pathname.replace(/\/frontend\/[^/]*$/i, '');
        let datosRed = {
            urlMovilTaller: origenActual + '/?modo=admin',
            urlMovilInicio: origenActual + '/',
            urlLocalhost: 'http://localhost/Prototipo/',
            ipPrincipal: window.location.hostname,
            conectadoEnLan: window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1'
        };

        try {
            const resp = await fetch('../backend/api/red_local.php?_t=' + Date.now(), { cache: 'no-store' });
            if (resp.ok) {
                const json = await resp.json();
                if (json && json.exito) {
                    datosRed = json;
                }
            }
        } catch (_) {}

        let modoSeleccionado = 'taller';
        const actualizarVistaQr = () => {
            const urlActiva = modoSeleccionado === 'taller' ? datosRed.urlMovilTaller : datosRed.urlMovilInicio;
            modal.querySelector('#mbTextoUrlMovil').textContent = urlActiva;
            modal.querySelector('#mbContenedorQr').innerHTML = window.marybetGenerarQrSVG(urlActiva, 192);
            modal.querySelector('#mbTextoLocalhostPc').textContent = 'PC: ' + (datosRed.urlLocalhost || 'http://localhost/Prototipo/');

            const estadoEl = modal.querySelector('#mbEstadoRedTexto');
            if (datosRed.conectadoEnLan && datosRed.ipPrincipal) {
                estadoEl.style.color = '#198754';
                estadoEl.innerHTML = `${window.marybetIcono('check-circle', 15, 'me-1')} Red Wi-Fi activa detectada (${window.marybetEscaparHTML(datosRed.ipPrincipal)})`;
            } else {
                estadoEl.style.color = '#b58500';
                estadoEl.innerHTML = `${window.marybetIcono('alert-triangle', 15, 'me-1')} Verifica que este PC esté conectado a Wi-Fi y Apache activo en XAMPP`;
            }
        };

        modal.querySelectorAll('[data-mb-qr-modo]').forEach(btnModo => {
            btnModo.onclick = function () {
                modal.querySelectorAll('[data-mb-qr-modo]').forEach(b => b.classList.remove('active'));
                this.classList.add('active');
                modoSeleccionado = this.getAttribute('data-mb-qr-modo');
                actualizarVistaQr();
            };
        });

        actualizarVistaQr();
    };

    /**
     * El siguiente bloque normaliza los enlaces heredados de la barra de cliente
     * para garantizar que dirijan siempre hacia el catálogo público de prendas.
     */
    document.querySelectorAll('#navVistaCliente a.nav-link').forEach(link => {
        const href = link.getAttribute('href') || '';
        const texto = link.textContent.trim().toLowerCase();
        if (href.includes('#como-trabajamos') || texto.includes('guías y blog') || texto.includes('guias y blog')) {
            link.setAttribute('href', 'catalogo.html');
            link.textContent = 'Ver catálogo de prendas';
        }
    });

    /**
     * El siguiente bloque normaliza los contenedores de contacto del pie de página
     * asignando la clase responsiva modular para pantallas verticales.
     */
    document.querySelectorAll('footer div.d-flex').forEach(div => {
        if ((div.getAttribute('style') || '').includes('0.6cm')) {
            div.classList.add('mb-footer-contacts');
            div.style.removeProperty('gap');
        }
    });

    inicializarControlesModularesSuperiores();

    /**
     * La siguiente función actualiza el destino y la descripción emergente del ícono
     * de perfil según exista o no una sesión autenticada.
     */
    function actualizarEnlacePerfil() {
        const nombreSeguro = String(localStorage.getItem('marybet_usuario') || 'Activo').replace(/[<>"]/g, '');
        document.querySelectorAll('#navVistaCliente a[href="login.html"], #navVistaCliente a[href="cuenta.html"]').forEach(a => {
            if (rolVerificado) {
                a.setAttribute('href', 'cuenta.html');
                a.setAttribute('title', 'Mi Cuenta (' + nombreSeguro + ')');
            } else {
                a.setAttribute('href', 'login.html');
                a.setAttribute('title', 'Iniciar Sesión');
            }
        });
    }

    /**
     * La siguiente función alterna la visibilidad entre la barra pública y la barra
     * administrativa de acuerdo con el rol verificado y actualiza la barra móvil inferior.
     */
    function aplicarEstadoNavbar() {
        const vista = localStorage.getItem('marybet_vista') || rolVerificado || 'cliente';

        actualizarEnlacePerfil();
        renderizarBarraInferiorMovil();
        if (rolVerificado === 'admin') {
            iniciarMonitorStockMovil();
        }

        if (!navCliente || !navAdmin) return;

        document.querySelectorAll('[data-mb-cambiar-vista-movil]').forEach(btn => {
            btn.classList.toggle('d-none', rolVerificado !== 'admin');
        });
        document.querySelectorAll('[data-mb-salir-movil="1"]').forEach(btn => {
            btn.classList.toggle('d-none', !rolVerificado);
        });

        if (rolVerificado === 'admin' && vista === 'admin') {
            navCliente.classList.add('d-none');
            navAdmin.classList.remove('d-none');
        } else {
            navAdmin.classList.add('d-none');
            navCliente.classList.remove('d-none');

            if (btnVolverVistaAdmin) {
                btnVolverVistaAdmin.classList.toggle('d-none', rolVerificado !== 'admin');
            }

            if (btnCerrarCuentaCliente) {
                btnCerrarCuentaCliente.classList.toggle('d-none', !rolVerificado);
            }
        }
    }

    /**
     * La siguiente función gestiona el cierre global de la sesión activa y redirige
     * al usuario hacia la página de inicio.
     */
    async function cerrarSesionGlobal(e) {
        if (e) e.preventDefault();
        await window.marybetLimpiarSesion();
        window.location.href = 'index.html';
    }

    /**
     * El siguiente bloque verifica la validez del token JWT contra el endpoint de
     * autenticación para impedir accesos no autorizados por manipulación local.
     */
    const token = localStorage.getItem('marybet_token') || sessionStorage.getItem('marybet_token') || '';

    if (!token) {
        if (localStorage.getItem('marybet_rol')) {
            window.marybetLimpiarSesion();
        }
        rolVerificado = null;
        aplicarEstadoNavbar();

        if (PAGINAS_SOLO_ADMIN.includes(paginaActual) || PAGINAS_CON_SESION.includes(paginaActual)) {
            window.location.replace('login.html');
            return;
        }
    } else {
        const rolLocal = localStorage.getItem('marybet_rol');
        rolVerificado = (rolLocal === 'admin' || rolLocal === 'cliente') ? rolLocal : null;
        aplicarEstadoNavbar();

        try {
            const resp = await fetch('../backend/api/auth.php', {
                method: 'GET',
                headers: window.marybetCabecerasAuth(),
                cache: 'no-store'
            });

            if (resp.status === 401 || resp.status === 403) {
                window.marybetLimpiarSesion();
                rolVerificado = null;
                aplicarEstadoNavbar();
                if (PAGINAS_SOLO_ADMIN.includes(paginaActual) || PAGINAS_CON_SESION.includes(paginaActual)) {
                    window.location.replace('login.html');
                    return;
                }
            } else if (resp.ok) {
                const data = await resp.json();
                if (data && data.exito && data.usuario) {
                    const rolServidor = (data.usuario.rol === 'admin' || data.usuario.rol === 'operario') ? 'admin' : 'cliente';
                    rolVerificado = rolServidor;
                    localStorage.setItem('marybet_rol', rolServidor);
                    localStorage.setItem('marybet_usuario', data.usuario.nombre || '');
                    localStorage.setItem('marybet_correo', data.usuario.correo || '');
                    localStorage.setItem('marybet_telefono', data.usuario.telefono || '');
                    localStorage.setItem('marybet_id_usuario', String(data.usuario.id_usuario));

                    if (PAGINAS_SOLO_ADMIN.includes(paginaActual) && rolServidor !== 'admin') {
                        window.location.replace('index.html');
                        return;
                    }
                    aplicarEstadoNavbar();
                }
            }
        } catch (err) {
            if (PAGINAS_SOLO_ADMIN.includes(paginaActual) && rolVerificado !== 'admin') {
                window.location.replace('login.html');
                return;
            }
        }
    }

    /**
     * El siguiente conjunto de escuchadores asocia los controles de cambio de vista
     * y cierre de sesión presentes en ambas barras de navegación.
     */
    if (btnCambiarAVistaCliente) {
        btnCambiarAVistaCliente.addEventListener('click', function () {
            localStorage.setItem('marybet_vista', 'cliente');
            aplicarEstadoNavbar();
        });
    }

    if (btnVolverVistaAdmin) {
        btnVolverVistaAdmin.addEventListener('click', function () {
            if (rolVerificado !== 'admin') return;
            localStorage.setItem('marybet_vista', 'admin');
            aplicarEstadoNavbar();
        });
    }

    if (btnSalirSesionAdmin) {
        btnSalirSesionAdmin.addEventListener('click', cerrarSesionGlobal);
    }

    if (btnCerrarCuentaCliente) {
        btnCerrarCuentaCliente.addEventListener('click', cerrarSesionGlobal);
    }

    /**
     * Si el usuario ingresó desde el lanzador o acceso directo con ?panel_movil=1,
     * el siguiente bloque despliega automáticamente el asistente con el código QR.
     */
    const paramsUrl = new URLSearchParams(window.location.search);
    if (paramsUrl.get('panel_movil') === '1') {
        window.marybetAbrirModalMovil();
    }
});
