# Documentación Técnica Integral del Código — Confecciones Marybet

El presente documento describe de manera estructurada **para qué sirve y qué realiza cada archivo, módulo, controlador y tabla** dentro del proyecto **Confecciones Marybet** (`c:\xampp\htdocs\Prototipo`), ejecutado sobre **XAMPP (Apache + PHP 8 + MySQL/MariaDB)**.

---

## 1. Arquitectura General y Flujo de Comunicación

El sistema sigue una arquitectura modular de tres capas diseñada para operar tanto en computadores de escritorio del taller como en teléfonos celulares conectados a la misma red Wi-Fi local:

1. **Capa de Presentación (`frontend/` y `assets/`)**: Vistas HTML5 responsivas sin dependencias externas en línea, motor gráfico 2D en doble buffer `<canvas>`, iconografía 100% vectorial SVG, Modo Oscuro y Accesibilidad (`A+` y resaltado de controles) persistentes entre todas las vistas, e instalación como acceso directo móvil (PWA).
2. **Capa de Negocio y Seguridad (`backend/config/` y `backend/api/`)**: Controladores REST en PHP 8 protegidos mediante autenticación criptográfica **JWT (`HS256`)**, control de acceso basado en roles (**RBAC**: `admin`, `operario`, `cliente`), sentencias preparadas nativas **PDO** contra inyección SQL y transacciones **ACID**.
3. **Capa de Persistencia y Respaldo (`MySQL` y `backend/backups/`)**: Base de datos relacional en XAMPP con soporte de columnas `JSON` (`utf8mb4`), trazabilidad en Kardex y auditoría, alertas automáticas de falta de stock al celular y motor de respaldos `.sql` programables por periodo y unidad USB.

```mermaid
flowchart LR
    UI["Frontend (8 Vistas HTML + Canvas 2D + PWA)"]
    CORE["navbar-rol.js + styles.css (Tema, Accesibilidad, QR, Alertas)"]
    API["Endpoints REST PHP (auth, clientes, instituciones, inventario, ordenes, 2D, respaldos)"]
    CFG["Seguridad y Servicios (db.php, jwt_helper, notificador_stock, respaldo_automatico)"]
    DB[("MySQL XAMPP (marybet_db)")]
    USB[("Carpeta Local o Pendrive USB (.sql)")]

    UI --> CORE
    UI --> API
    CORE --> API
    API --> CFG
    CFG --> DB
    CFG --> USB
```

---

## 2. Archivos Raíz y Lanzadores del Sistema

| Archivo | Propósito | Qué hace su código |
| :--- | :--- | :--- |
| `index.php` | Enrutador de entrada raíz (`http://IP/Prototipo/`) | Detecta si el acceso proviene del lanzador o código QR móvil (`?modo=admin` o `?panel_movil=1`) y redirige limpiamente hacia `frontend/login.html` o `frontend/index.html` preservando los parámetros de conexión. |
| `Iniciar_Servidor_Movil.bat` | Lanzador automatizado en Windows para el taller | Verifica e inicia el servidor Apache de XAMPP si no está en ejecución, detecta la dirección IPv4 de la red Wi-Fi local y abre el navegador con el asistente QR para conectar celulares en un toque. |
| `README.md` | Guía de instalación y operación en GitHub | Resume los requisitos de despliegue en XAMPP, características funcionales, conexión desde celulares y guía rápida de uso. |
| `Documentacion.md` | Manual técnico maestro del código fuente | Documenta módulo por módulo la arquitectura, funciones, seguridad, base de datos y flujos internos de todo el software. |

*(Nota: Los archivos estáticos `marybet_db.sql` y `backend/sql/marybet_db.sql` son volcados históricos referenciales; el sistema inicializa y migra automáticamente las tablas vivas en MySQL mediante sus controladores PDO).*

---

## 3. Núcleo Visual, Accesibilidad y Utilidades Transversales (`assets/`)

### 3.1. `assets/css/styles.css`
Hoja de estilos maestra que implementa la identidad visual de **Confecciones Marybet** (`Crema Dorado #FBE292`, `Café Taller #5B4A30`, `Negro Profundo #060407`) organizada por bloques funcionales:
- **Escalado Tipográfico y Accesibilidad Global**: Reglas `html[data-mb-escala="110"]` (`112%`) y `html[data-mb-escala="120"]` (`124%`) vinculadas a `--bs-body-font-size: 1rem`, junto con `body.acc-highlight-links` y `body.dark-mode.acc-highlight-links` que remarcan con borde discontinuo de alto contraste todos los enlaces, botones, selectores y tarjetas interactivas en todas las páginas.
- **Componentes de Interfaz y Formularios**: Tarjetas estilo Shadcn (`.shadcn-card`), paneles de pago rápido (`.quick-payment-box`), franjas amarillas de edición activa (`.editing-alert-banner`), selectores e inputs contenidos (`min-width: 0; max-width: 100%`) para impedir que textos o botones sobresalgan de sus recuadros (incluyendo `#mbPanelModal_respaldos`).
- **Modo Oscuro Unificado (`body.dark-mode`)**: Adapta de forma consistente fondos (`#0b090e`, `#16131c`, `#211d29`), textos (`#FBE292` títulos, `#F6EFE0` contenido, `#E2C785` subtítulos y `.text-muted`), tablas Bootstrap (`--bs-table-*`), selectores desplegables con flecha clara, botones oscuros con borde dorado para no confundirse con el fondo, lienzo 2D y preservación de texto oscuro `#060407` sobre etiquetas o alertas amarillas (`.bg-warning`, `.editing-alert-banner`).
- **Arquitectura Móvil y Formato de Impresión**: En pantallas móviles (`<= 991.98px` o puntero táctil) oculta el botón hamburguesa (`.navbar-toggler`) mostrando una botonera superior compacta (`.mb-mobile-top-actions`) y manteniendo fija en la parte inferior la barra `.mb-mobile-bottom-nav`. Incluye `@media print` apaisado para impresión limpia del Dashboard.

### 3.2. `assets/js/navbar-rol.js`
Módulo JavaScript transversal cargado en las 8 vistas del sistema para evitar duplicación de código. Se divide en cinco bloques:
1. **Seguridad XSS, Iconografía SVG y Utilidades Globales**:
   - `window.marybetEscaparHTML(valor)`: Codifica `& < > " '` antes de cualquier inserción dinámica en el DOM.
   - `window.marybetIcono(nombre, tamano, clase)`: Renderiza cualquiera de los 69 íconos vectoriales SVG institucionales sin usar emojis en controles de interfaz.
   - `window.marybetCabecerasAuth()`: Construye cabeceras JSON con el token `Bearer JWT` activo.
   - `window.marybetFormatearCLP(monto)`: Centraliza el formato monetario chileno (`$XX.XXX`) e intercepta globalmente clics sobre íconos de ayuda `(?)`.
2. **Persistencia Global de Tema y Accesibilidad en Todas las Vistas**:
   - `window.marybetEstablecerTema()` y `window.marybetAlternarTema()`: Conservan el Modo Oscuro o Claro en toda la sesión y emiten el evento `marybet:tema-cambiado` para que los lienzos `<canvas>` 2D y gráficos del Dashboard se repinten al instante.
   - `window.marybetCiclarTamanoLetra()`, `window.marybetAlternarResaltadoEnlaces()`, `window.marybetRestablecerAccesibilidad()` y `window.marybetAplicarAccesibilidadSesion()`: Guardan en `localStorage` y `sessionStorage` el aumento de letra y el resaltado de controles, aplicándolos de inmediato en las 8 vistas (incluyendo navegación atrás/adelante `pageshow` y sincronización entre pestañas `storage`) hasta que el usuario los desactive, e inyectando el botón flotante `A+` en las vistas internas.
3. **Generador Vectorial Local de Códigos QR (ISO/IEC 18004)**:
   - `window.marybetGenerarQrSVG(url, px)`: Codifica en el navegador cualquier dirección IP local del taller con corrección Reed-Solomon Nivel L sin librerías ni conexión a Internet.
4. **Control de Navegación Dual por Rol (JWT) y Barra Móvil Fija**:
   - Verifica el token contra `backend/api/auth.php`, protege las rutas exclusivas de administración (`dashboard.html`, `inventario.html`, `clientes.html`), inyecta la botonera móvil superior sin menú hamburguesa y construye `#mbBarraInferiorMovil` fija en la base de la pantalla.
5. **Monitor de Stock Crítico y Centro Modal de Celular / Respaldos**:
   - Vigila cada 35 segundos `backend/api/alertas_stock.php` para disparar alertas visuales, sonoras, vibración y notificaciones del sistema cuando falta tela, hilo, cierres o prendas.
   - `window.marybetAbrirModalMovil()`: Administra las pestañas de **Celular / QR**, **Alertas Push (`ntfy`)** y **Respaldo BD** (ajuste del periodo en horas/días/semanas/meses/años y selección de carpeta o pendrive USB).

### 3.3. `assets/img/texturas/`
Colección de 9 micro-tramas textiles (`franela`, `taslan`, `softshell`, `pique`, `jersey`, `fantasia`, `panal`, `antifluido`, `fluido`) comprimidas a `64x64 px` en formato **WebP** (`< 350 bytes` cada una) con respaldo **PNG-8 indexado**, diseñadas para proyectarse mediante `CanvasPattern` con mínimo consumo de memoria RAM.

---

## 4. Configuración, Seguridad y Servicios Automáticos (`backend/config/`)

| Archivo | Propósito | Qué hace su código |
| :--- | :--- | :--- |
| `backend/config/db.php` | Conexión segura PDO, CORS LAN y auditoría | Implementa `obtenerConexionPDO()` con `PDO::ATTR_EMULATE_PREPARES => false` (protección nativa contra SQL Injection), habilita CORS para dispositivos móviles en rangos privados LAN (`192.168.x.x`, `10.x.x.x`, `172.16-31.x.x`), provee `responderJSON()`, registra eventos en `auditoria_sistema` mediante `registrarAuditoria()` y dispara en segundo plano la verificación de respaldo programado al cerrar peticiones. |
| `backend/config/jwt_helper.php` | Autenticación JWT y autorización RBAC | Implementa `generarTokenJWT()`, `verificarTokenJWT()` (firma HMAC-SHA256 `HS256` con comparación en tiempo constante `hash_equals`) y el middleware `requerirRol(['admin', 'operario'])` que bloquea con `HTTP 401/403` cualquier acceso no autorizado. |
| `backend/config/notificador_stock.php` | Motor de alertas automáticas de stock al celular | Recorre `insumos` y las tallas `S..XXL` de `stock_prendas` (`recolectarAlertasCriticasStock()`), compara contra una huella de estado para no repetir avisos idénticos y envía notificaciones push HTTP hacia el canal configurado en la app móvil `ntfy` (`evaluarYNotificarFaltaStock()`). |
| `backend/config/respaldo_automatico.php` | Motor de respaldo SQL configurable y detección USB | Permite configurar la frecuencia (`cadaCantidad` + `horas | dias | semanas | meses | anos`) y la ruta de destino (`validarRutaDestinoRespaldo()`), detecta discos y memorias USB extraíbles en Windows vía `Win32_LogicalDisk` (`detectarUnidadesAlmacenamiento()`), genera volcados completos `CREATE TABLE` + `INSERT` transaccionales (`generarVolcadoSQLCompleto()`) y usa `backend/backups/` como contingencia automática si el USB está desconectado. |

---

## 5. Controladores de la API REST (`backend/api/`)

### 5.1. `backend/api/auth.php`
- **Para qué es**: Registro de clientes, inicio de sesión, verificación de token activo, actualización de datos de perfil y eliminación segura de cuenta.
- **Qué hace**:
  - `GET`: Valida el token JWT vigente y devuelve los datos actualizados del usuario desde la tabla `usuarios`.
  - `POST (login / registro)`: Verifica credenciales con `password_verify()` o almacena contraseñas cifradas con **Bcrypt (`PASSWORD_BCRYPT`)**, emitiendo el token JWT firmado.
  - `POST (actualizar_perfil / eliminar_cuenta)`: Permite modificar nombre, teléfono, correo o clave (exigiendo clave actual) y eliminar la cuenta propia previa validación de contraseña, impidiendo dejar al sistema sin su último administrador.

### 5.2. `backend/api/clientes.php`
- **Para qué es**: Gestión integral de cuentas permanentes de clientes individuales, historial de pedidos recurrentes y descuento exacto por tipo y color de tela.
- **Qué hace**:
  - Inicializa y migra automáticamente la tabla `clientes` (`codigo_orden_activa`, `carrito_json` con referencia exacta al rollo `idInsumo` y `colorTela`, `medidas_json` con 7 medidas superiores o 6 de pantalón + emoji opcional, `estado_trabajo` y `historial_pedidos_json`).
  - `GET`: Filtra cuentas de clientes por estado, perfil y búsqueda textual con consultas preparadas, retornando su pedido activo y todos sus pedidos históricos.
  - `POST (guardar_cliente)`: Soporta tres flujos transaccionales ACID: alta de nueva cuenta, edición del pedido activo y **agregado de nuevos pedidos futuros a una cuenta ya registrada** (`esNuevoPedidoCuenta: true`), archivando los encargos previos bajo códigos correlativos (`CLI-XXX-P2`, `CLI-XXX-P3`...) sin sobrescribir las ventas históricas en `ordenes_confeccion`. En `descontarCarritoInventario()`, descuenta tanto metraje de rollos textiles exactos en `insumos` (con asiento en Kardex) como unidades por talla (`S..XXL`) de **prendas listas en stock** (`prendas_escolares`), registrando el vínculo relacional en `detalles_orden` (`id_prenda_stock`).
  - `POST (actualizar_estado / actualizar_pago / actualizar_pedido_historial / eliminar_cliente)`: Actualiza etapas productivas del pedido activo o de pedidos anteriores en la cuenta, abonos rápidos y bajas auditadas.

### 5.3. `backend/api/instituciones.php`
- **Para qué es**: Controlador especializado para **Gestión de Instituciones**, colegios, cursos (ej. 3ro y 4to Medio) y chaquetas generacionales conectadas al Previsualizador 2D.
- **Qué hace**:
  - Inicializa la tabla `instituciones_generacionales` con datos del establecimiento, curso, cantidad de alumnos, profesor jefe, modelo y tela de chaqueta, emblema común de espalda (`logo_espalda_comun`), boceto vectorial (`boceto_base_json`), precio base total, recargos acumulados por cambios y nómina detallada (`alumnos_json`).
  - `GET`: Entrega el listado completo de instituciones o una institución específica (`?id=X`) junto con el catálogo oficial de los 8 procesos de desarrollo y las secciones anatómicas 2D para emojis.
  - `POST (guardar_institucion)`: Registra o edita la institución, genera o preserva automáticamente las fichas individuales de los alumnos según la cantidad indicada, sincroniza el emblema común de espalda en el boceto 2D y actualiza `ordenes_confeccion`.
  - `POST (actualizar_alumno / agregar_alumno_extra / eliminar_alumno)`: Guarda por cada alumno sus **7 medidas físicas en cm**, talla, **chaqueta que desea**, **emoji y sección/coordenadas 2D**, etapa actual del desarrollo (`Toma de Medidas`, `Molde Cortado`, `Bordado / Estampado`, `Confeccionado`, `Control y Planchado`, `Listo para Entrega`, `Entregado`, `Modificación`), reversión de entrega y **recargos adicionales por cambios** (sumándolos automáticamente al valor final del curso).
  - `POST (actualizar_precio_total)`: Permite modificar directamente el precio base total de todas las chaquetas y el abono grupal.
  - `POST (marcar_todas_entregadas)`: Coloca con un clic todas las chaquetas de la nómina en estado `Entregado` y marca la orden como `Terminada`.
  - `POST (vincular_boceto_2d)`: Recibe directamente desde `previsualizador.html` el boceto base actualizado del curso o la ubicación personalizada del emoji de un alumno específico.

### 5.4. `backend/api/previsualizador.php`
- **Para qué es**: Persistencia y consulta de propuestas gráficas creadas en el diseñador 2D (`disenos_previsualizacion`).
- **Qué hace**:
  - `GET`: Devuelve todos los diseños enviados a cotización para administradores/operarios, o únicamente los diseños propios cuando consulta un cliente autenticado.
  - `POST (guardar_diseno / eliminar_diseno)`: Serializa colores, piezas, tela, simulación de nombres en espalda y elementos gráficos en `configuracion_json`, calculando metraje estimado y permitiendo derivar órdenes a producción.

### 5.5. `backend/api/inventario.php`
- **Para qué es**: ERP de bodega textil (telas, hilos y cierres) y catálogo de prendas escolares confeccionadas por talla y precio.
- **Qué hace**:
  - `GET`: Entrega insumos (`insumos`), prendas por talla `S..XXL` (`prendas_escolares`) con esquema de precios flexible (`precios_tallas_json`: modo `unico` para todas las tallas o `por_talla` diferenciado y `color` principal opcional), historial Kardex (`movimientos_inventario`) y conteo de alertas críticas.
  - `POST`: Ejecuta entradas y salidas rápidas de stock, registro de mermas, creación/edición/eliminación de insumos y prendas (incluyendo configuración de precio general o específico por talla y fotografías en miniatura), ajuste de cantidades por talla, activación/ocultamiento en catálogo público y actualización masiva de umbrales mínimos de alerta.

### 5.6. `backend/api/ordenes.php`
- **Para qué es**: Motor consolidado de ventas entregadas, órdenes de stock para instituciones/mostrador e indicadores KPI en tiempo real del Dashboard.
- **Qué hace**:
  - `GET`: Unifica todas las fuentes reales de ingresos desde `marybet_db` (`ordenes_confeccion` finalizadas, fichas de `clientes` en estado `Entregado` y entregas totales o parciales de chaquetas por alumno desde `instituciones_generacionales`), retornando `ventasEntregadas` con perfil comercial y fechas ISO junto a los `kpis` vivos de taller, prendas y bodega.
  - `POST (crear_orden / cambiar_estado / editar_venta / eliminar_orden)`: Registra ventas entregadas u órdenes directas de **prendas en stock** (`idPrendaStock`, `tallaStock` o lote `itemsStock`), descontando automáticamente el metraje textil en `insumos` o las unidades exactas de la talla vendida en `prendas_escolares`, insertando las líneas relacionales en `detalles_orden` y sincronizando ediciones o bajas con las fichas asociadas.

### 5.7. `backend/api/alertas_stock.php`, `red_local.php` y `respaldos.php`
- **`alertas_stock.php`**: Entrega al monitor móvil la lista activa de materiales/prendas en nivel crítico y permite guardar o probar al instante el canal push `ntfy`.
- **`red_local.php`**: Inspecciona las interfaces de red del equipo anfitrión (ignorando VPNs virtuales como Hamachi `25.x.x.x`) para obtener la IPv4 Wi-Fi real y construir las URLs exactas del código QR móvil.
- **`respaldos.php`**: Expone a administradores la configuración de periodicidad y ruta/USB de respaldos, abre el selector nativo de carpetas de Windows (`System.Windows.Forms.FolderBrowserDialog` vía PowerShell STA), ejecuta respaldos inmediatos y descarga archivos `.sql`.

---

## 6. Interfaces de Usuario y PWA (`frontend/`)

| Archivo | Propósito | Bloques principales y funcionamiento |
| :--- | :--- | :--- |
| `frontend/index.html` | Portada pública institucional | Carrusel principal con controles suaves, franja de atributos diferenciales, sección *Quiénes Somos*, carrusel documental de 6 especialidades textiles, flujo de trabajo en 3 pasos y panel flotante de accesibilidad enlazado al gestor persistente de `navbar-rol.js`. |
| `frontend/catalogo.html` | Catálogo público de prendas listas | Consulta en tiempo real las prendas activas desde `inventario.php`, permite filtrar por colegio/institución, categoría y texto, muestra existencias por talla (`S` a `XXL`) en ventana modal y genera enlaces de reserva directa por WhatsApp. |
| `frontend/previsualizador.html` | Diseñador interactivo 2D de prendas | Renderizador vectorial HTML5 en doble buffer (`lienzoCapaBase` + `ctxPantalla`) con texturas WebP/PNG-8, fondo adaptable a Modo Oscuro, moldes modulares (polerón/chaqueta, polera, pantalón, delantal clínico), selector completo de emojis Android/Windows, carga optimizada de logotipos (`<= 256px`), **nombres de alumnos en espalda que se mueven dinámicamente junto con el emoji o imagen**, exportación en PNG/WebP y **conexión directa con Gestión de Instituciones** (`?inst_id=X&alumno_id=Y`). |
| `frontend/clientes.html` | Gestión de Clientes y Gestión de Instituciones | Integra dos vistas conmutables conectadas al stock real: **1) Gestión de Clientes**: cuentas permanentes con botón **+ Nuevo Pedido**; constructor dual con pestañas **Confección a Pedido** (selector en vivo de color de tela desde Inventario) y **Comprar Prenda en Stock** (selector de prenda con **recuadro de foto en miniatura**, talla `S..XXL` con precio automático, color opcional, cantidad y total); descuento mayorista (12% desde 15 uds.), control de abonos, estados y WhatsApp. **2) Gestión de Instituciones**: alta de colegios/cursos, conexión con bocetos 2D, entrega masiva o por alumno con recargos, y panel **Agregar Orden de Prendas en Stock a esta Institución** con miniatura fotográfica, carrito multi-talla y descuento directo de existencias. |
| `frontend/inventario.html` | Sistema ERP de Bodega y Stock de Prendas | Dos módulos internos (*Insumos de Taller* y *Stock de Prendas por Talla*), configuración de **precio de venta general para todas las tallas o específico por talla (`S` a `XXL`)** y color principal, campana de alertas críticas, panel lateral de ajuste rápido, umbrales mínimos y modal Kardex. |
| `frontend/dashboard.html` | Inteligencia de Negocios y Finanzas | Selector temporal por **Semana, Mes y Año**; 4 tarjetas KPI y gráficos HTML5 Canvas dinámicos en tiempo real; modal **Registrar Venta Entregada** conectado directamente a **Comprar Prenda en Stock** (con vista previa fotográfica en miniatura, talla, color opcional, cantidad, cálculo automático de total y descuento de stock); tabla editable de ventas; y **triple exportación ejecutiva** (PDF, PNG e Impresión). |
| `frontend/login.html` | Acceso y registro de usuarios | Pestañas de inicio de sesión y creación de cuenta cliente, botón "mantener presionado para ver contraseña", validaciones contextuales animadas, asistente de recuperación y redirección inteligente según rol (`admin` o `cliente`). |
| `frontend/cuenta.html` | Administración del perfil autenticado | Resumen de identidad e iniciales, actualización de datos de contacto y cambio de contraseña con verificación de clave actual, cierre de sesión y baja definitiva protegida con confirmación de credenciales. |
| `frontend/manifest.webmanifest` y `sw-marybet.js` | Aplicación Web Progresiva (PWA) | Definen metadatos de instalación en pantalla de inicio para Android/iOS/Windows, almacenamiento de carcasa visual con estrategia *Network-First* para datos vivos y apertura directa de `inventario.html` al tocar una notificación móvil de falta de stock. |

---

## 7. Esquema Relacional de Base de Datos en XAMPP (`marybet_db`)

| Tabla MySQL | Propósito y columnas principales |
| :--- | :--- |
| `usuarios` | Cuentas de administradores, operarios y clientes (`id_usuario`, `nombre`, `correo` único, `telefono`, `password_hash` Bcrypt, `rol`, `activo`). |
| `insumos` | Inventario físico de telas en metros, conos de hilo y cierres (`id_insumo`, `codigo`, `clase`, `tipo_categoria`, `calidad`, `nombre`, `color`, `hex_color`, `cantidad_actual`, `stock_minimo`, `proveedor`, `rendimiento`, `sirve_para`, `ultimo_movimiento`). |
| `movimientos_inventario` | Libro Kardex inmutable de entradas, salidas por órdenes y mermas (`id_movimiento`, `id_insumo`, `id_usuario`, `tipo_movimiento`, `cantidad_delta`, `stock_resultante`, `motivo`, `fecha_movimiento`). |
| `prendas_escolares` | Catálogo de uniformes confeccionados listos para venta por talla (`id_prenda_stock`, `institucion`, `nombre`, `estilo`, `talla_seleccionada`, `stock_tallas_json`, `precios_tallas_json` con modo único/por talla y color opcional, `activa`, `ultima_merma`, `imagen`, `descripcion`). |
| `clientes` | Cuentas permanentes de clientes y pedidos activos/históricos (`id_cliente`, `codigo_ficha`, `codigo_orden_activa`, `nombre`, `apellido`, `telefono`, `correo`, `perfil`, `tipo_trabajo`, `total_unidades`, `carrito_json`, `insumo_asociado`, `descripcion_trabajo`, `medidas_json`, `fecha_entrega`, `valor_total`, `abono_pagado`, `estado_trabajo`, `historial_pedidos_json`). |
| `instituciones_generacionales` | Contratos por colegio/curso conectados al diseñador 2D (`id_institucion`, `codigo_institucion`, `nombre_institucion`, `curso`, `cantidad_alumnos`, `nombre_profesor`, `telefono_contacto`, `fecha_entrega`, `chaqueta_modelo`, `tela_base`, `variante_cierre`, `variante_gorro`, `logo_espalda_comun`, `mantener_logo_espalda`, `id_diseno_2d`, `boceto_base_json`, `precio_base_total`, `recargos_cambios_total`, `valor_final_total`, `abono_pagado`, `alumnos_json`, `estado_general`). |
| `ordenes_confeccion` | Registro financiero y productivo consolidado en el Dashboard (`id_orden`, `codigo_orden`, `id_cliente`, `id_usuario`, `nombre_cliente_institucion`, `perfil_venta`, `telefono_contacto`, `descripcion_prenda`, `cantidad_prendas`, `aplica_tarifa_volumen`, `monto_total`, `anticipo_pagado`, `medio_pago`, `estado_orden`, `fecha_orden`). |
| `detalles_orden` | Desglose de ítems por orden vinculado opcionalmente al stock de prendas (`id_detalle`, `id_orden`, `id_prenda_stock` FK a `prendas_escolares`, `talla`, `cantidad`, `precio_unitario`). |
| `transacciones_pago` | Historial financiero de anticipos, abonos y pagos completos por orden (`id_transaccion`, `id_orden`, `monto`, `tipo_pago`, `medio_pago`, `fecha_pago`). |
| `disenos_previsualizacion` | Bocetos y cotizaciones guardadas desde el Previsualizador 2D (`id_diseno`, `codigo_diseno`, `id_usuario`, `nombre_cliente_colegio`, `categoria_prenda`, `modelo_nombre`, `tela_seleccionada`, `variante_cierre`, `variante_gorro`, `cantidad_prendas`, `gasto_total_m`, `monto_total_estimado`, `aprobado_cliente`, `configuracion_json`). |
| `auditoria_sistema` | Trazabilidad de seguridad de acciones administrativas (`id_auditoria`, `id_usuario`, `accion`, `modulo`, `detalle`, `ip_origen`, `fecha_evento`). |

---

## 8. Definición de Índices Compuestos y Optimización de Consultas (MySQL InnoDB)

Para garantizar tiempos de respuesta inferiores a **1.0 s** en la carga de configuraciones del **Previsualizador 2D** y menores a **2.0 s** en los filtros del **ERP** y el **Dashboard** dentro del equipo servidor local (XAMPP), el esquema físico en MySQL incorpora índices compuestos (**B-Tree**) sobre las columnas de mayor frecuencia de filtrado y ordenamiento, verificados y creados automáticamente desde `backend/config/db.php`:

| Tabla | Nombre del Índice | Columnas Indexadas (Orden) | Propósito y Consulta Optimizada |
| :--- | :--- | :--- | :--- |
| `disenos_previsualizacion` | `idx_diseno_prenda_estado` | `(id_usuario, modelo_nombre, aprobado_cliente)` | Acelera la recuperación de diseños 2D guardados por usuario/cliente y el filtrado de bocetos aprobados para el Previsualizador 2D y el módulo de Gestión de Instituciones. |
| `ordenes_confeccion` | `idx_orden_estado_fecha` | `(estado_orden, fecha_orden)` | Optimiza el tablero de seguimiento productivo por etapa y los cálculos agregados por período (**Semana, Mes, Año**) del Dashboard de KPIs. |
| `insumos` | `idx_insumo_clase_stock` | `(clase, cantidad_actual, stock_minimo)` | Agiliza los filtros por categoría textil/unitaria y la detección inmediata mediante lectura cubriente (*Covering Index*) de stock crítico para alertas en pantalla y vía `ntfy`. |
| `movimientos_inventario` | `idx_mov_insumo_tipo_fecha` | `(id_insumo, tipo_movimiento, fecha_movimiento)` | Mejora el rendimiento del historial Kardex por insumo y el consolidado de mermas textiles por rango de fechas. |

```sql
CREATE INDEX idx_diseno_prenda_estado ON disenos_previsualizacion (id_usuario, modelo_nombre, aprobado_cliente);
CREATE INDEX idx_orden_estado_fecha ON ordenes_confeccion (estado_orden, fecha_orden);
CREATE INDEX idx_insumo_clase_stock ON insumos (clase, cantidad_actual, stock_minimo);
CREATE INDEX idx_mov_insumo_tipo_fecha ON movimientos_inventario (id_insumo, tipo_movimiento, fecha_movimiento);
```
