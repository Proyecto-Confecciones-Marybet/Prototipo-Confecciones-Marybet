# Plataforma Modular de Gestión Textil y Previsualización 2D — Confecciones Marybet

![Estado del Proyecto](https://img.shields.io/badge/Estado-Prototipo%20Funcional%20(MVP)-198754?style=for-the-badge)
![Backend](https://img.shields.io/badge/Backend-PHP%208%2B%20%7C%20PDO%20REST-5B4A30?style=for-the-badge)
![Base de Datos](https://img.shields.io/badge/Base%20de%20Datos-MySQL%20InnoDB%20(XAMPP)-060407?style=for-the-badge)
![Diseño](https://img.shields.io/badge/Interfaz-Mobile--First%20%7C%20PWA-FBE292?style=for-the-badge&labelColor=060407)
![Seguridad](https://img.shields.io/badge/Seguridad-OWASP%20%7C%20JWT%20HS256%20%7C%20Bcrypt-1b2a4a?style=for-the-badge)

Plataforma web modular **100 % local (On-Premise sobre XAMPP)** orientada a la transformación digital del taller textil **Confecciones Marybet** (La Calera, Región de Valparaíso, Chile). El sistema centraliza el control en tiempo real del inventario de telas, hilos, cierres y uniformes por talla, la personalización interactiva de prendas en un lienzo 2D, la administración de fichas de clientes con medidas antropométricas dinámicas y el análisis financiero de ventas, permitiendo operar tanto desde el computador del mostrador como desde los **teléfonos celulares de los administradores** conectados a la red Wi-Fi del taller.

---

## Tabla de Contenidos

1. [Contexto y Propósito del Proyecto](#1-contexto-y-propósito-del-proyecto)
2. [Características Principales](#2-características-principales)
3. [Arquitectura del Sistema](#3-arquitectura-del-sistema)
4. [Tecnologías y Estándares Aplicados](#4-tecnologías-y-estándares-aplicados)
5. [Estructura del Proyecto](#5-estructura-del-proyecto)
6. [Requisitos e Instalación en XAMPP](#6-requisitos-e-instalación-en-xampp)
7. [Conexión desde Celulares y Acceso Directo (PWA)](#7-conexión-desde-celulares-y-acceso-directo-pwa)
8. [Documentación de Endpoints API REST](#8-documentación-de-endpoints-api-rest)
9. [Seguridad, Notificaciones Móviles y Respaldos Automáticos](#9-seguridad-notificaciones-móviles-y-respaldos-automáticos)
10. [Autores y Créditos Académicos](#10-autores-y-créditos-académicos)

---

## 1. Contexto y Propósito del Proyecto

En su operación tradicional, **Confecciones Marybet** gestionaba el control de rollos de tela, bocetos de polerones generacionales, abonos y toma de medidas en terreno mediante cuadernos físicos. Esta modalidad generaba quiebres imprevistos de stock, tiempos extensos de cotización presencial y riesgos de extravío de información.

Esta solución reemplaza dichos procesos manuales mediante un ecosistema integrado de **costo cero en licencias y servidores externos**, ejecutándose directamente en la red local del taller sin depender de conectividad continua a internet.

---

## 2. Características Principales

### A. ERP Ligero de Inventario y Catálogo Público
- **Control técnico de materias primas**: administración en tiempo real de los 7 tejidos principales del taller (*Franela, Taslan engomada, Softshell, Piqué, Jersey, Panal y Fantasía*), clasificación de calidad clínica (*Fluido / Antifluido*) y conteo unitario de hilos y cierres.
- **Stock de uniformes por talla**: control independiente para tallas `S`, `M`, `L`, `XL` y `XXL`, sincronizado con la vitrina pública de prendas activas (`catalogo.html`).
- **Descuento automático transaccional (ACID) y Kardex**: deducción exacta de metraje al registrar órdenes de confección según recetas estándar del taller (`1.80 m` para polerones, chaquetas y trajes clínicos; `1.20 m` para pantalones doble ancho; `0.80 m` para poleras), manteniendo historial auditable de ingresos, cortes y mermas.
- **Notificaciones automáticas al celular por falta de stock**: vigilancia continua que emite alertas visuales, sonoras, vibración táctil, notificaciones del sistema (vía *Service Worker*) y notificaciones *push* opcionales a pantalla bloqueada mediante el servicio gratuito `ntfy`.

### B. Previsualizador 2D Interactivo de Prendas
- **Renderizado optimizado de bajo consumo de RAM**: motor gráfico en HTML5 Canvas 2D con doble búfer fuera de pantalla (`requestAnimationFrame`) y texturas textiles comprimidas en formatos **WebP** y **PNG-8** (`64x64 px`), diseñado para equipos locales de bajas prestaciones y dispositivos móviles.
- **Personalización modular**: combinación de moldes (polerones/chaquetas en 5 variantes, poleras manga corta, pantalones escolares y delantales clínicos), cierres, capuchas, bolsillos, cortes geométricos, colores independientes por pieza y simulación de nombres de generación en la espalda (circular, arcos o columnas).
- **Soporte táctil e insignias**: manipulación directa con el dedo en pantallas de celular (`touchstart`, `touchmove`, `touchend`), carga optimizada de escudos institucionales (`ImageBitmap` hasta `256x256 px`), selector categorizado de emojis compatibles con Android y Windows, y exportación limpia en **PNG** o **WebP**.

### C. Gestión de Clientes, Abonos y Medidas Antropométricas
- **Fichas integrales de trabajo**: registro correlativo de colegios, instituciones de salud y clientes particulares con carrito multi-prenda y aplicación opcional de tarifa mayorista ($\ge 15$ unidades).
- **Medidas dinámicas en terreno**: captura diferenciada de **7 medidas superiores** (chaquetas, polerones, poleras, casacas) y **6 medidas inferiores** (pantalones y buzos), operable desde teléfonos móviles durante visitas a colegios.
- **Control financiero y aviso por WhatsApp**: actualización rápida de anticipos (50 %, pago total o abono libre), cálculo automático de saldos pendientes y enlace directo a WhatsApp al marcar el pedido como *"Listo para Entrega"*.

### D. Dashboard de Ventas y Experiencia Modular Mobile-First
- **Analítica comercial**: indicadores KPI en tiempo real e historial auditable de ventas entregadas con gráficos interactivos en Canvas (evolución de ingresos frente a metas por día, semana, mes o año, y distribución porcentual por categoría).
- **Adaptabilidad móvil integral**: botones y etiquetas con ajuste multilínea automático, barra de navegación inferior táctil para operación con una mano y desplazamiento automático hacia paneles de edición en pantallas compactas.
- **Modo Oscuro / Claro persistente por sesión**: conmutador global sincronizado mediante `sessionStorage` que conserva la preferencia cromática entre todas las páginas hasta cerrar el sitio web.

---

## 3. Arquitectura del Sistema

La plataforma implementa una **arquitectura cliente-servidor de tres capas en red de área local (LAN)** sobre XAMPP:

```mermaid
flowchart LR
    subgraph Dispositivos["Clientes en Red Local Wi-Fi"]
        PC["PC Mostrador\nhttp://localhost/Prototipo"]
        MOV["Celulares Administradores / Clientes\nhttp://192.168.x.x/Prototipo (PWA)"]
    end

    subgraph ServidorXAMPP["Servidor Local XAMPP (Apache + PHP 8+)"]
        UI["Vistas Modulares HTML5 / CSS3 / JS\n+ Service Worker + Generador QR"]
        API["API REST PHP (PDO + JWT HS256)\nauth | clientes | inventario | ordenes\nprevisualizador | alertas | respaldos | red_local"]
    end

    subgraph Persistencia["Capa de Datos y Seguridad"]
        DB[("MySQL InnoDB\nmarybet_db (3FN + JSON)")]
        BKP["Respaldos Mensuales .SQL\nbackend/backups/"]
    end

    PC --> UI
    MOV --> UI
    UI <-->|"JSON + Bearer JWT"| API
    API <-->|"Consultas Preparadas ACID"| DB
    API -->|"Copia Automática YYYY_MM"| BKP
```

---

## 4. Tecnologías y Estándares Aplicados

| Capa / Ámbito | Tecnologías y Estándares |
| :--- | :--- |
| **Frontend** | HTML5 Semántico, CSS3 Modular Responsivo, Bootstrap 5 (local), JavaScript ES6+, HTML5 Canvas 2D, Iconografía Vectorial SVG |
| **Movilidad (PWA)** | Web App Manifest (`manifest.webmanifest`), Service Worker (`sw-marybet.js`), Eventos Táctiles, Generador QR Vectorial ISO/IEC 18004 |
| **Backend** | PHP 8.x sobre Apache HTTP Server, arquitectura API REST sin estado (*stateless*) |
| **Base de Datos** | MySQL / MariaDB (motor transaccional InnoDB, modelo relacional en 3FN + columnas nativas JSON) |
| **Seguridad** | Lineamientos OWASP Top 10: sentencias preparadas PDO, contraseñas con Bcrypt (`password_hash`), tokens JWT (`HS256`), control de roles RBAC, mitigación XSS y CORS LAN |
| **Calidad y UX** | Diseño centrado en el usuario ISO 9241-210 (*Mobile-First*) y criterios de mantenibilidad/eficiencia ISO/IEC 25010 |

---

## 5. Estructura del Proyecto

```text
Prototipo/
├── index.php                        # Enrutador raíz para acceso rápido local y móvil (?modo=admin)
├── Iniciar_Servidor_Movil.bat       # Lanzador automático de Apache/MySQL, tarea de respaldo y código QR
├── README.md                        # Documentación general del repositorio
├── assets/
│   ├── css/
│   │   ├── bootstrap.min.css        # Marco base de maquetación local
│   │   └── styles.css               # Sistema de diseño modular, modo oscuro y reglas responsivas móviles
│   ├── img/
│   │   ├── LogoCM.png               # Identidad gráfica institucional
│   │   └── texturas/                # Capas textiles optimizadas 64x64 en WebP y PNG-8
│   └── js/
│       ├── bootstrap.bundle.min.js  # Componentes interactivos locales
│       └── navbar-rol.js            # Seguridad XSS/JWT, íconos SVG, tema de sesión, barra móvil, QR y alertas
├── backend/
│   ├── api/
│   │   ├── alertas_stock.php        # Monitoreo de stock crítico y despacho de notificaciones móviles
│   │   ├── auth.php                 # Autenticación Bcrypt/JWT, registro y gestión segura de perfil
│   │   ├── clientes.php             # CRUD transaccional de clientes, medidas, abonos y descuento de tela
│   │   ├── inventario.php           # Gestión de telas, hilos, cierres, prendas por talla y Kardex
│   │   ├── ordenes.php              # Registro y edición de ventas entregadas vinculadas a bodega
│   │   ├── previsualizador.php      # Persistencia de diseños 2D y derivación a cotización
│   │   ├── red_local.php            # Detección automática de IPv4 Wi-Fi real del servidor local
│   │   └── respaldos.php            # Generación, consulta y descarga autenticada de respaldos .SQL
│   ├── backups/
│   │   └── .htaccess                # Bloqueo estricto de acceso público directo a copias SQL
│   └── config/
│       ├── db.php                   # Conexión centralizada PDO, cabeceras de seguridad y CORS LAN
│       ├── jwt_helper.php           # Firma y verificación criptográfica HMAC-SHA256 (JWT) y RBAC
│       ├── notificador_stock.php    # Motor de detección de quiebres de stock y canal push externo
│       └── respaldo_automatico.php  # Motor de volcado automático mensual de MySQL (DDL + DML)
└── frontend/
    ├── manifest.webmanifest         # Manifiesto de instalación de acceso directo móvil (PWA)
    ├── sw-marybet.js                # Service Worker para instalación móvil y clic en notificaciones
    ├── index.html                   # Portada institucional, proceso de trabajo y accesibilidad
    ├── catalogo.html                # Vitrina pública filtrable de uniformes disponibles por talla
    ├── previsualizador.html         # Diseñador interactivo 2D con soporte táctil y selector de emojis
    ├── login.html                   # Inicio de sesión y creación de cuentas de clientes
    ├── cuenta.html                  # Administración de perfil, cambio de contraseña y baja segura
    ├── dashboard.html               # Panel administrativo de KPIs, gráficos y ventas entregadas
    ├── clientes.html                # Gestión operativa de clientes, carrito, medidas y pagos
    └── inventario.html              # Módulo ERP de insumos textiles, stock por talla y Kardex
```

---

## 6. Requisitos e Instalación en XAMPP

### Requisitos Previos
- **XAMPP** con **PHP 8.0 o superior** y **MySQL / MariaDB** (en sistemas Windows, Linux o macOS).
- Navegador web moderno (Chrome, Edge, Safari o Firefox).

### Pasos de Despliegue Local
1. **Clonar o copiar el repositorio** dentro del directorio público `htdocs` de XAMPP:
   ```bash
   cd C:/xampp/htdocs
   git clone <URL_DEL_REPOSITORIO> Prototipo
   ```
2. **Verificar la base de datos en XAMPP**:
   - Iniciar los módulos **Apache** y **MySQL** desde el Panel de Control de XAMPP (o ejecutar directamente `Iniciar_Servidor_Movil.bat` en Windows).
   - Asegurarse de contar con el esquema `marybet_db` en `http://localhost/phpmyadmin` (los parámetros de conexión local se encuentran centralizados en `backend/config/db.php`).
3. **Abrir la plataforma**:
   - En el computador anfitrión: `http://localhost/Prototipo/`
   - Acceso directo al entorno administrativo: `http://localhost/Prototipo/?modo=admin`

---

## 7. Conexión desde Celulares y Acceso Directo (PWA)

Para que los administradores utilicen el sistema desde sus teléfonos celulares dentro del taller:

1. **Iniciar el servidor con un clic**: ejecutar `Iniciar_Servidor_Movil.bat` en el computador principal. El script verifica/inicia Apache y MySQL, detecta la dirección IPv4 de la red Wi-Fi activa (descartando adaptadores virtuales como VPN o Hamachi), crea un acceso directo en el Escritorio y abre el navegador con el asistente móvil desplegado.
2. **Conectar el teléfono celular**:
   - Conectar el celular a la **misma red Wi-Fi** que el computador del taller.
   - Pulsar el botón de **teléfono móvil** en la barra superior de la página y escanear el **código QR** en pantalla (o ingresar la dirección mostrada, por ejemplo `http://192.168.1.XX/Prototipo/?modo=admin`).
3. **Instalar el Acceso Directo de 1 toque**:
   - **Android (Chrome / Edge)**: pulsar el botón *"Instalar Acceso Directo"* dentro de la ventana móvil o abrir el menú del navegador y elegir **"Agregar a la pantalla principal"**.
   - **iPhone (Safari)**: pulsar el botón **Compartir** y seleccionar **"Agregar a inicio"**.

---

## 8. Documentación de Endpoints API REST

Todos los módulos de administración exigen cabecera `Authorization: Bearer <token_jwt>` con rol `admin` u `operario`.

| Endpoint | Métodos | Acceso | Descripción Funcional |
| :--- | :---: | :---: | :--- |
| `backend/api/auth.php` | `GET, POST` | Público / JWT | Inicio de sesión con Bcrypt, emisión de token JWT, registro de clientes y edición de perfil. |
| `backend/api/inventario.php` | `GET, POST` | Público parcial / Admin | Consulta pública de prendas activas (`?solo_activas=1`) y gestión completa ERP de telas, hilos, cierres, tallas y Kardex. |
| `backend/api/clientes.php` | `GET, POST` | Admin / Operario | Gestión transaccional de fichas de clientes, medidas antropométricas, abonos, estados y descuento automático de metraje. |
| `backend/api/ordenes.php` | `GET, POST` | Admin / Operario | Registro de ventas entregadas, edición del historial financiero y deducción en inventario. |
| `backend/api/previsualizador.php` | `GET, POST` | Mixto / JWT | Almacenamiento de diseños personalizados 2D y derivación opcional a órdenes del taller. |
| `backend/api/alertas_stock.php` | `GET, POST` | Admin / Operario | Consulta en tiempo real de quiebres de stock y configuración/prueba de alertas móviles. |
| `backend/api/respaldos.php` | `GET, POST, CLI` | Admin / Operario | Verificación del respaldo mensual automático, generación manual y descarga segura de archivos `.sql`. |
| `backend/api/red_local.php` | `GET` | Local | Detección automática de interfaces IPv4 privadas para generar enlaces y códigos QR de conexión móvil. |

---

## 9. Seguridad, Notificaciones Móviles y Respaldos Automáticos

- **Blindaje contra Inyección SQL y XSS**: el 100 % de las consultas SQL utiliza sentencias preparadas nativas vía PDO (`PDO::ATTR_EMULATE_PREPARES => false`), complementado con escape estricto de entidades HTML (`marybetEscaparHTML`) y validación de rutas gráficas/colores en el cliente.
- **Autenticación y Control de Roles**: contraseñas almacenadas exclusivamente con `password_hash(..., PASSWORD_BCRYPT)` y sesiones verificadas mediante tokens firmados con `HMAC-SHA256`.
- **Alertas Automáticas de Falta de Stock**: tras cada corte o venta en bodega, el servidor evalúa umbrales mínimos y notifica en los dispositivos administrativos mediante avisos visuales/sonoros integrados, notificaciones nativas del navegador y soporte de notificaciones *push* externas vía **ntfy** (configurables desde el ícono de celular -> pestaña *Alertas Stock*).
- **Respaldo Configurable Automático de Base de Datos**: el sistema genera automáticamente volcados completos `.sql` según el intervalo programado (horas, días, semanas, meses o años) en la carpeta local protegida (`backend/backups/`) o en una unidad **USB** extraíble, permitiendo además descargar copias bajo demanda desde la pestaña *Respaldo BD*.
- **Optimización con Índices Compuestos B-Tree (MySQL InnoDB)**: para asegurar tiempos de respuesta `< 1.0 s` en el Previsualizador 2D y `< 2.0 s` en los filtros del ERP y Dashboard sobre XAMPP, el esquema incorpora automáticamente los índices `idx_diseno_prenda_estado`, `idx_orden_estado_fecha`, `idx_insumo_clase_stock` e `idx_mov_insumo_tipo_fecha` (detallados en `Documentacion.md` y `backend/sql/marybet_db_sqlworkbench.sql`).

---

## 10. Autores y Créditos Académicos

Proyecto de Título desarrollado para la carrera de **Ingeniería en Informática** en **INACAP Sede Valparaíso**:

- **Equipo Desarrollador**:
  - Mitchel Bustamante
  - Alexis Meneses
  - Matías Ramírez
- **Docente Guía**: Dragustín Fernández
- **Contraparte Institucional**: Confecciones Marybet (La Calera, Región de Valparaíso).