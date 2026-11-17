-- ============================================================================
-- BASE DE DATOS OFICIAL: CONFECCIONES MARYBET (ENTORNO LOCAL XAMPP - MYSQL)
-- Incluye: Usuarios/JWT, Inventario (Telas, Hilos, Cierres, Calidad Fluido/Antifluido),
-- Stock de Prendas por Talla (S-XXL), Kardex de Movimientos, Clientes con Carrito y
-- Medidas Diferenciadas, Historial de Ventas Entregadas, Diseños 2D y Auditoría.
-- ============================================================================

CREATE DATABASE IF NOT EXISTS marybet_db
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE marybet_db;

-- ----------------------------------------------------------------------------
-- 1. TABLA DE USUARIOS (Administradores del Taller y Clientes)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS usuarios (
    id_usuario INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    correo VARCHAR(150) NOT NULL UNIQUE,
    telefono VARCHAR(30) DEFAULT '',
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'operario', 'cliente') NOT NULL DEFAULT 'cliente',
    activo TINYINT(1) NOT NULL DEFAULT 1,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO usuarios (id_usuario, nombre, correo, telefono, password_hash, rol, activo) VALUES
(1, 'María Subicueta', 'maria@marybet.cl', '+56999999999', '123456', 'admin', 1),
(2, 'Humberto Taller', 'humberto@marybet.cl', '+56988888888', '123456', 'admin', 1),
(3, 'Administrador General', 'admin@marybet.cl', '+56977777777', '123456', 'admin', 1),
(4, 'Cliente Demo Colegio', 'cliente@gmail.com', '+56966666666', '123456', 'cliente', 1);

-- ----------------------------------------------------------------------------
-- 2. TABLA DE INSUMOS DE BODEGA (Telas, Hilos, Cierres y Calidad Textil)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS insumos (
    id_insumo INT AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL UNIQUE,
    clase ENUM('tela', 'hilo', 'cierre') NOT NULL DEFAULT 'tela',
    nombre VARCHAR(150) NOT NULL,
    tipo_categoria VARCHAR(100) NOT NULL,
    calidad_tela VARCHAR(80) DEFAULT 'Estándar Escolar / Deportiva',
    color VARCHAR(80) NOT NULL,
    hex_color VARCHAR(20) NOT NULL DEFAULT '#1b2a4a',
    cantidad_actual DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    stock_minimo DECIMAL(10,2) NOT NULL DEFAULT 15.00,
    proveedor VARCHAR(150) DEFAULT 'Textil Independencia (Santiago)',
    rendimiento_estimado VARCHAR(120) DEFAULT '1.80m Polerón/Chaqueta',
    descripcion TEXT,
    sirve_para_json JSON DEFAULT NULL,
    ultimo_movimiento VARCHAR(255) DEFAULT 'Stock inicial de temporada',
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO insumos (id_insumo, codigo, clase, nombre, tipo_categoria, calidad_tela, color, hex_color, cantidad_actual, stock_minimo, proveedor, rendimiento_estimado, descripcion, sirve_para_json, ultimo_movimiento) VALUES
(1, 'TEL-001', 'tela', 'Franela Algodón Cardado', 'Franela', 'Estándar Escolar / Deportiva', 'Azul Marino', '#1b2a4a', 68.00, 20.00, 'Textil Independencia (Santiago)', 'Polerón: 1.80m (M-L) | Pantalón: 1.20m', 'Tela de punto grueso con interior afelpado suave. Gasto promedio: 1.80m por polerón (M-L) y 1.20m por pantalón doble ancho.', '["Polerones con cierre o cerrados (1.80m)", "Pantalón de buzo escolar doble ancho (1.20m)"]', 'Ingreso de 2 rollos traídos desde Santiago.'),
(2, 'TEL-002', 'tela', 'Taslan Engomada Impermeable', 'Taslan engomada (Chaquetas)', 'Impermeable Engomada', 'Azul Marino', '#1b2a4a', 40.00, 15.00, 'Distribuidora Patronato (Santiago)', 'Chaqueta: 1.80m (Completa M-L)', 'Tela especial engomada impermeable y cortaviento para chaquetas. Gasto promedio: 1.80m por chaqueta completa.', '["Chaquetas institucionales con cierre o cerradas (1.80m)", "Chaquetas con gorro o sin gorro"]', 'Stock inicial para temporada de chaquetas.'),
(3, 'TEL-003', 'tela', 'Piqué Algodón Institucional', 'Piqué (Poleras)', 'Estándar Escolar / Deportiva', 'Blanco', '#ffffff', 52.00, 15.00, 'Textil Independencia (Santiago)', 'Polera: 0.80m / 80cm (Completa M-L)', 'Tejido piqué respirable para poleras de colegio con cuello polo. Gasto promedio: 80 cm (0.80m) por polera.', '["Poleras escolares Piqué cuello polo (0.80m)", "Uniformes formales de colegio y liceo"]', 'Stock verificado.'),
(4, 'TEL-004', 'tela', 'Jersey / Panal / Fantasía Deportiva', 'Jersey (Poleras Gimnasia)', 'Fluido', 'Blanco', '#f5f5f5', 12.00, 15.00, 'Textil Independencia (Santiago)', 'Polera Gimnasia: 0.80m / 80cm (M-L)', 'Tela deportiva de calidad Fluido (variedades Jersey, Panal y Fantasía) para educación física. Gasto: 80 cm por polera.', '["Poleras de gimnasia escolares (0.80m)", "Poleras deportivas cuello redondo o V"]', 'Alerta: Stock bajo el mínimo tras corte de colegio.'),
(5, 'TEL-005', 'tela', 'Softshell Térmico Tricapa', 'Softshell', 'Antifluido (Trajes Clínicos)', 'Negro', '#060407', 26.00, 12.00, 'Importadora Textil Bellavista (Stgo)', 'Chaqueta / Polerón: 1.80m (Completa M-L)', 'Tela técnica térmica y repelente al agua, utilizada en chaquetas corporativas y prendas de gimnasia de invierno.', '["Chaquetas Softshell con o sin gorro (1.80m)", "Prendas térmicas de gimnasia"]', 'Stock verificado.'),
(6, 'TEL-006', 'tela', 'Tela Clínica Antifluido Profesional', 'Clínica / Trajes Clínicos', 'Antifluido (Trajes Clínicos)', 'Celeste Clínico', '#2c7da0', 9.00, 15.00, 'Importadora Textil Bellavista (Stgo)', 'Traje Clínico: 1.80m | Pantalón: 1.20m', 'Calidad Antifluido certificada (repelente a líquidos), usada especialmente en trajes clínicos y delantales médicos.', '["Trajes clínicos completos (Antifluido)", "Casacas y pantalones clínicos (1.20m)"]', 'Descuento automático: Orden Centro Médico (-18m).'),
(7, 'CIE-001', 'cierre', 'Cierre Reforzado Separable 65 cm', 'Cierres Confección', 'N/A (Hilo o Cierre)', 'Azul Marino', '#1b2a4a', 34.00, 10.00, 'Distribuidora Patronato (Santiago)', '1 unidad por Polerón o Chaqueta con cierre', 'Cierre diente de perro reforzado para polerones con cierre, chaquetas y composturas.', '["Polerones con cierre", "Chaquetas escolares con cierre", "Cambios de cierre en mostrador"]', 'Ingreso de paquete de cierres (+50 uds).'),
(8, 'HIL-001', 'hilo', 'Hilo Bordado Poliéster Brillante', 'Hilo de Bordado', 'N/A (Hilo o Cierre)', 'Amarillo Crema', '#FBE292', 4.00, 6.00, 'Hilos Cadena / Independencia (Stgo)', '~45 bordados por hilo', 'Hilo de alta resistencia a la tracción y brillo permanente para máquinas bordadoras.', '["Bordado de nombres en espalda", "Insignias doradas de colegios"]', 'Uso en taller: Bordado generación 4° Medio A (-2 hilos).');

-- ----------------------------------------------------------------------------
-- 3. TABLA DE STOCK DE PRENDAS ESCOLARES POR TALLA (S, M, L, XL, XXL)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS prendas_escolares (
    id_prenda_stock INT AUTO_INCREMENT PRIMARY KEY,
    institucion VARCHAR(150) NOT NULL,
    nombre VARCHAR(150) NOT NULL,
    estilo ENUM('Deportiva', 'Formal') NOT NULL DEFAULT 'Deportiva',
    talla_seleccionada VARCHAR(10) NOT NULL DEFAULT 'M',
    stock_tallas_json JSON NOT NULL,
    activa TINYINT(1) NOT NULL DEFAULT 1,
    ultima_merma VARCHAR(255) DEFAULT 'Sin mermas registradas',
    imagen VARCHAR(255) DEFAULT '../assets/img/prenda-colegio.jpg',
    descripcion TEXT,
    fecha_actualizacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO prendas_escolares (id_prenda_stock, institucion, nombre, estilo, talla_seleccionada, stock_tallas_json, activa, ultima_merma, imagen, descripcion) VALUES
(501, 'Liceo San Nicolás (La Calera)', 'Polera Gimnasia Jersey / Panal', 'Deportiva', 'M', '{"S":6,"M":14,"L":9,"XL":4,"XXL":2}', 1, 'Gasto prom: 0.80m (80cm) por polera', '../assets/img/polera-deportiva-01.jpg', 'Polera de gimnasia en tela Jersey/Panal respirable azul marino con vivos amarillos e insignia bordada.'),
(502, 'Colegio Teresa Brown', 'Pantalón Escolar Formal Corte Recto', 'Formal', 'L', '{"S":3,"M":7,"L":8,"XL":5,"XXL":1}', 1, 'Gasto prom: 1.20m doble ancho', '../assets/img/pantalon-formal-01.jpg', 'Pantalón escolar formal corte recto con costuras reforzadas (Consumo: 1.20m doble ancho).'),
(503, 'Liceo Industrial La Calera', 'Polera Piqué Cuello Polo Institucional', 'Formal', 'M', '{"S":3,"M":10,"L":6,"XL":2,"XXL":0}', 1, 'Gasto prom: 0.80m (80cm) por polera', '../assets/img/polera-pique-01.jpg', 'Polera formal de Piqué algodón blanco con cuello tejido burdeo e insignia bordada.'),
(504, 'Colegio Bicentenario Quillota', 'Chaqueta Taslan Engomada Con Cierre y Gorro', 'Deportiva', 'L', '{"S":5,"M":12,"L":10,"XL":11,"XXL":4}', 1, 'Gasto prom: 1.80m por chaqueta (M-L)', '../assets/img/chaqueta-buzo-01.jpg', 'Chaqueta institucional en Taslan engomada impermeable con cierre frontal y gorro.');

-- ----------------------------------------------------------------------------
-- 4. TABLA KARDEX DE MOVIMIENTOS DE INVENTARIO
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS movimientos_inventario (
    id_movimiento INT AUTO_INCREMENT PRIMARY KEY,
    id_insumo INT NOT NULL,
    id_usuario INT DEFAULT NULL,
    tipo_movimiento ENUM('entrada', 'salida_orden', 'ajuste_manual', 'merma') NOT NULL,
    cantidad_delta DECIMAL(10,2) NOT NULL,
    stock_resultante DECIMAL(10,2) NOT NULL,
    motivo VARCHAR(255) NOT NULL,
    fecha_movimiento TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_insumo) REFERENCES insumos(id_insumo) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO movimientos_inventario (id_movimiento, id_insumo, id_usuario, tipo_movimiento, cantidad_delta, stock_resultante, motivo) VALUES
(1, 1, 1, 'entrada', 50.00, 68.00, 'Ingreso de 2 rollos comprados en Santiago'),
(2, 7, 1, 'entrada', 50.00, 34.00, 'Ingreso de lote de cierres para chaquetas y polerones'),
(3, 4, 1, 'merma', -2.40, 12.00, 'Merma en corte de 3 poleras de gimnasia (3 x 0.80m)'),
(4, 6, 1, 'ajuste_manual', -1.80, 9.00, 'Corte Traje Clínico Antifluido (1.80m)');

-- ----------------------------------------------------------------------------
-- 5. TABLA DE CLIENTES CON CARRITO DE PRENDAS Y MEDIDAS DIFERENCIADAS
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS clientes (
    id_cliente INT AUTO_INCREMENT PRIMARY KEY,
    codigo_ficha VARCHAR(30) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    apellido VARCHAR(120) NOT NULL,
    telefono VARCHAR(30) NOT NULL,
    correo VARCHAR(150) DEFAULT '',
    perfil VARCHAR(80) NOT NULL DEFAULT 'Particular',
    tipo_trabajo VARCHAR(255) NOT NULL,
    total_unidades INT NOT NULL DEFAULT 1,
    carrito_json JSON DEFAULT NULL,
    insumo_asociado VARCHAR(120) DEFAULT '',
    descripcion_trabajo TEXT,
    medidas_json JSON DEFAULT NULL,
    fecha_entrega DATE NOT NULL,
    valor_total INT NOT NULL DEFAULT 0,
    abono_pagado INT NOT NULL DEFAULT 0,
    estado_trabajo ENUM('Pendiente', 'En Costura', 'Listo para Entrega', 'Entregado') NOT NULL DEFAULT 'Pendiente',
    fecha_registro TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO clientes (id_cliente, codigo_ficha, nombre, apellido, telefono, correo, perfil, tipo_trabajo, total_unidades, carrito_json, insumo_asociado, descripcion_trabajo, medidas_json, fecha_entrega, valor_total, abono_pagado, estado_trabajo) VALUES
(1, 'CLI-001', 'Liceo San Nicolás', '4° Medio A (La Calera)', '56988776655', 'centroalumnos@sannicolas.cl', 'Institución / Colegio', '32x Polerón Con cierre • Con gorro (Franela)', 32, '[{"prenda":"Polerón Con cierre • Con gorro (Franela)","talla":"M","cantidad":14,"precioUnitario":22880,"gastoTelaUnitario":1.8}]', 'Franela (1.80m Polerón)', 'Polerón generacional en Franela azul marino con cierre frontal y nombres bordados en espalda.', '{"tipoPrendaMedida":"Chaqueta / Polera / Polerón","anchoEspalda":"46","busto":"100","cintura":"88","cadera":"102","largoManga":"63","largoTotal":"70","cuello":"41"}', '2026-11-25', 731000, 400000, 'En Costura'),
(2, 'CLI-002', 'Centro Médico', 'Las Cabritas', '56977665544', 'contacto@centrolascabritas.cl', 'Salud / Clínico', '14x Traje / Delantal Clínico (Antifluido)', 14, '[{"prenda":"Traje / Delantal Clínico (Antifluido)","talla":"M","cantidad":14,"precioUnitario":19500,"gastoTelaUnitario":1.8}]', 'Antifluido Clínico', 'Trajes clínicos calidad Antifluido color celeste con logo institucional bordado.', '{"tipoPrendaMedida":"Chaqueta / Polera / Polerón","anchoEspalda":"44","busto":"98","cintura":"86","cadera":"100","largoManga":"60","largoTotal":"72","cuello":"40"}', '2026-11-18', 273000, 273000, 'Listo para Entrega');

-- ----------------------------------------------------------------------------
-- 6. TABLAS DE ÓRDENES / HISTORIAL DE VENTAS ENTREGADAS Y PAGOS
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ordenes_confeccion (
    id_orden INT AUTO_INCREMENT PRIMARY KEY,
    codigo_orden VARCHAR(30) NOT NULL UNIQUE,
    id_cliente INT DEFAULT NULL,
    id_usuario INT DEFAULT NULL,
    nombre_cliente_institucion VARCHAR(180) NOT NULL,
    telefono_contacto VARCHAR(30) DEFAULT '569',
    descripcion_prenda TEXT NOT NULL,
    cantidad_prendas INT NOT NULL DEFAULT 1,
    aplica_tarifa_volumen TINYINT(1) NOT NULL DEFAULT 0,
    monto_total INT NOT NULL DEFAULT 0,
    anticipo_pagado INT NOT NULL DEFAULT 0,
    medio_pago ENUM('Transferencia', 'Efectivo', 'Terminal POS') NOT NULL DEFAULT 'Transferencia',
    estado_orden ENUM('Pendiente', 'En Corte', 'Confección', 'Terminaciones', 'Terminada', 'Entregado') NOT NULL DEFAULT 'Pendiente',
    fecha_orden TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS detalles_orden (
    id_detalle INT AUTO_INCREMENT PRIMARY KEY,
    id_orden INT NOT NULL,
    talla VARCHAR(50) DEFAULT 'Lote Estándar',
    cantidad INT NOT NULL DEFAULT 1,
    precio_unitario INT NOT NULL DEFAULT 0,
    FOREIGN KEY (id_orden) REFERENCES ordenes_confeccion(id_orden) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS transacciones_pago (
    id_transaccion INT AUTO_INCREMENT PRIMARY KEY,
    id_orden INT NOT NULL,
    monto INT NOT NULL DEFAULT 0,
    tipo_pago ENUM('Anticipo', 'Abono', 'Pago Completo') NOT NULL DEFAULT 'Anticipo',
    medio_pago ENUM('Transferencia', 'Efectivo', 'Terminal POS') NOT NULL DEFAULT 'Transferencia',
    fecha_pago TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (id_orden) REFERENCES ordenes_confeccion(id_orden) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO ordenes_confeccion (id_orden, codigo_orden, nombre_cliente_institucion, telefono_contacto, descripcion_prenda, cantidad_prendas, aplica_tarifa_volumen, monto_total, anticipo_pagado, medio_pago, estado_orden) VALUES
(1, 'VEN-2026-01', '4° Medio B - Colegio Teresa Brown', '56966554433', '28x Polerón Con cierre • Con gorro (Franela Negro / Corte en V)', 28, 1, 616000, 616000, 'Transferencia', 'Entregado'),
(2, 'VEN-2026-02', 'Colegio Bicentenario Quillota', '56933221100', '35x Chaqueta Taslan Engomada Con Cierre y Gorro', 35, 1, 800800, 800800, 'Transferencia', 'Entregado');

-- ----------------------------------------------------------------------------
-- 7. TABLA DE DISEÑOS DEL PREVISUALIZADOR 2D (JSON)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS disenos_previsualizacion (
    id_diseno INT AUTO_INCREMENT PRIMARY KEY,
    codigo_diseno VARCHAR(30) NOT NULL UNIQUE,
    id_usuario INT DEFAULT NULL,
    nombre_cliente_colegio VARCHAR(150) NOT NULL DEFAULT 'Cliente Mostrador',
    telefono_contacto VARCHAR(30) DEFAULT '569',
    categoria_prenda VARCHAR(50) NOT NULL DEFAULT 'poleron',
    modelo_nombre VARCHAR(120) NOT NULL,
    tela_seleccionada VARCHAR(100) NOT NULL,
    variante_cierre VARCHAR(40) NOT NULL DEFAULT 'Con cierre',
    variante_gorro VARCHAR(40) NOT NULL DEFAULT 'Con gorro',
    cantidad_prendas INT NOT NULL DEFAULT 1,
    gasto_unitario_m DECIMAL(6,2) NOT NULL DEFAULT 1.80,
    gasto_total_m DECIMAL(8,2) NOT NULL DEFAULT 1.80,
    monto_total_estimado INT NOT NULL DEFAULT 25000,
    configuracion_json JSON NOT NULL,
    fecha_creacion TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. TABLA DE REGISTRO DE AUDITORÍA Y SEGURIDAD
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS registro_auditoria (
    id_auditoria INT AUTO_INCREMENT PRIMARY KEY,
    id_usuario INT DEFAULT NULL,
    accion VARCHAR(100) NOT NULL,
    modulo VARCHAR(80) NOT NULL,
    detalle TEXT,
    ip_origen VARCHAR(45) DEFAULT '127.0.0.1',
    fecha_evento TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;