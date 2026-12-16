/**
 * Trabajador de Servicio (Service Worker) para Instalación de Acceso Directo Móvil (PWA).
 *
 * El siguiente archivo habilita la capacidad de instalar la plataforma Confecciones Marybet
 * como un acceso directo independiente en la pantalla de inicio de teléfonos Android, iOS y equipos
 * de escritorio, priorizando siempre la respuesta en tiempo real del servidor local XAMPP.
 *
 * Ruta: Prototipo/frontend/sw-marybet.js
 */

const NOMBRE_CACHE_ESTATICO = 'marybet-shell-v10';
const RECURSOS_BASE = [
    './index.html',
    '../assets/css/bootstrap.min.css',
    '../assets/css/styles.css',
    '../assets/js/bootstrap.bundle.min.js',
    '../assets/js/navbar-rol.js',
    '../assets/img/LogoCM.png'
];

/**
 * El siguiente bloque almacena los recursos visuales esenciales durante la instalación inicial
 * y activa inmediatamente la versión vigente del trabajador de servicio.
 */
self.addEventListener('install', function (evento) {
    evento.waitUntil(
        caches.open(NOMBRE_CACHE_ESTATICO)
            .then(function (cache) {
                return cache.addAll(RECURSOS_BASE).catch(function () {});
            })
            .then(function () {
                return self.skipWaiting();
            })
    );
});

/**
 * El siguiente bloque depura almacenes temporales antiguos y toma el control inmediato de las pestañas activas.
 */
self.addEventListener('activate', function (evento) {
    evento.waitUntil(
        caches.keys().then(function (claves) {
            return Promise.all(
                claves
                    .filter(function (c) { return c !== NOMBRE_CACHE_ESTATICO; })
                    .map(function (c) { return caches.delete(c); })
            );
        }).then(function () {
            return self.clients.claim();
        })
    );
});

/**
 * El siguiente bloque intercepta las solicitudes de lectura aplicando una estrategia de red prioritaria
 * (Network-First), garantizando que las consultas a la base de datos MySQL reflejen siempre datos actuales.
 */
self.addEventListener('fetch', function (evento) {
    if (evento.request.method !== 'GET') return;
    if (evento.request.url.indexOf('/backend/') !== -1) return;
    if (/\/(dashboard|inventario|clientes|cuenta)\.html(\?|$)/i.test(evento.request.url)) return;

    evento.respondWith(
        fetch(evento.request)
            .then(function (respuestaRed) {
                return respuestaRed;
            })
            .catch(function () {
                return caches.match(evento.request);
            })
    );
});

/**
 * El siguiente bloque atiende el toque del usuario sobre una notificación móvil de falta
 * de stock, abriendo o enfocando directamente el módulo de Inventario (ERP).
 */
self.addEventListener('notificationclick', function (evento) {
    evento.notification.close();
    const urlDestino = (evento.notification.data && evento.notification.data.url)
        ? evento.notification.data.url
        : './inventario.html';

    evento.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clientes) {
            for (let i = 0; i < clientes.length; i++) {
                const cliente = clientes[i];
                if ('focus' in cliente) {
                    cliente.navigate(urlDestino).catch(function () {});
                    return cliente.focus();
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(urlDestino);
            }
        })
    );
});
